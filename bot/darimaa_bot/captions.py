"""Captions of lecture videos: takes jobs from Moodle, turns the speech into text, sends drafts back.

Run it every few minutes (deploy/darimaa-captions.timer):

    python -m darimaa_bot.captions

For each video a teacher asked captions for, the worker downloads the video into a temporary folder,
cuts its sound at the pauses into pieces of at most 20 seconds with ffmpeg, sends each piece to the
OpenAI speech-to-text API and sends the captions back to Moodle. The pieces are short because the
model gives no times: a caption gets its time from the place of its piece in the video. The captions
are a draft: students see nothing until the teacher has checked and published them. Nothing about
students is sent to the AI service, only the sound.
"""

from __future__ import annotations

import asyncio
import json
import logging
import re
import subprocess
import tempfile
import wave
from dataclasses import dataclass
from pathlib import Path
from typing import Any

import httpx

from .config import Settings
from .moodle import MoodleClient, MoodleError

log = logging.getLogger("darimaa_bot.captions")

MAX_JOBS_PER_RUN = 5
PIECE_SECONDS = 20.0  # the longest piece: short enough for good times, long enough for a whole sentence
PAUSE_SECONDS = 0.35  # a silence at least this long is a pause, where the sound may be cut
LONG_PAUSE_SECONDS = 1.5  # after a pause this long a new piece always starts
PIECE_MARGIN = 0.15  # sound kept around the speech of a piece, so that no word loses its edge
CAPTION_CHARS = 84  # the longest caption: two lines of text
PEAK_DB = -3.0  # quiet recordings are made louder, up to this peak
MAX_GAIN_DB = 30.0
PARALLEL_REQUESTS = 4
ATTEMPTS = 4  # how often a piece is sent when the AI service is busy
RETRY_SECONDS = 2.0  # the first wait; each next one is twice as long

# Sent in place of the language when the model does not take its code.
PROMPTS = {
    "mn": "Их сургуулийн багшийн монгол хэлээр ярьсан лекц.",
    "en": "A university lecture in English.",
    "ru": "Университетская лекция на русском языке.",
}


class CaptionError(Exception):
    """A job failed. The code is what the teacher is told, such as toolong (see the plugin's captions_error_ strings)."""

    def __init__(self, code: str, detail: str = "") -> None:
        super().__init__(f"{code}: {detail}" if detail else code)
        self.code = code


class AudioTools:
    """ffmpeg and ffprobe, run as separate programs."""

    def __init__(self, ffmpeg: str = "ffmpeg", ffprobe: str = "ffprobe") -> None:
        self.ffmpeg = ffmpeg
        self.ffprobe = ffprobe

    def duration(self, path: Path) -> float:
        """The length of a video or sound file in seconds."""
        result = self._run([self.ffprobe, "-v", "error", "-show_entries", "format=duration", "-of", "csv=p=0", str(path)])
        try:
            seconds = float(result.stdout.strip())
        except ValueError:
            raise CaptionError("badfile", "no duration") from None
        if seconds <= 0:
            raise CaptionError("badfile", "no duration")
        return seconds

    def split(self, path: Path, folder: Path) -> list[tuple[Path, float, float]]:
        """Cuts the sound at its pauses into WAV pieces. Returns each piece with its start and end in seconds."""
        original, sound = folder / "original.wav", folder / "sound.wav"
        self._run([
            self.ffmpeg, "-nostdin", "-v", "error", "-i", str(path),
            "-vn", "-ac", "1", "-ar", "16000", "-c:a", "pcm_s16le", str(original),
        ])
        # A far or quiet microphone is hard for the model to hear.
        gain = min(max(PEAK_DB - self.volume(original)[1], 0.0), MAX_GAIN_DB)
        self._run([self.ffmpeg, "-nostdin", "-v", "error", "-i", str(original), "-af", f"volume={gain:.1f}dB", str(sound)])
        original.unlink()
        result = []
        with wave.open(str(sound), "rb") as source:
            rate = source.getframerate()
            length = source.getnframes() / rate
            for index, (start, end) in enumerate(plan_pieces(self.silences(sound), length)):
                source.setpos(int(start * rate))
                piece = folder / f"piece{index:04d}.wav"
                with wave.open(str(piece), "wb") as target:
                    target.setparams(source.getparams())
                    target.writeframes(source.readframes(int((end - start) * rate)))
                result.append((piece, start, end))
        sound.unlink()
        return result

    def volume(self, sound: Path) -> tuple[float, float]:
        """The mean and the highest volume in dB."""
        report = self._run([self.ffmpeg, "-nostdin", "-nostats", "-i", str(sound), "-af", "volumedetect", "-f", "null", "-"])
        values = [re.search(name + r"_volume: (-?[\d.]+) dB", report.stderr) for name in ("mean", "max")]
        mean, highest = [float(value.group(1)) if value else 0.0 for value in values]
        return mean, highest

    def silences(self, sound: Path) -> list[tuple[float, float]]:
        """The pauses in the sound, measured against its own loudness, as microphones differ."""
        limit = min(max(self.volume(sound)[0] - 12, -60.0), -25.0)
        report = self._run([
            self.ffmpeg, "-nostdin", "-nostats", "-i", str(sound),
            "-af", f"silencedetect=noise={limit:.1f}dB:d={PAUSE_SECONDS}", "-f", "null", "-",
        ])
        starts = [max(0.0, float(value)) for value in re.findall(r"silence_start: (-?[\d.]+)", report.stderr)]
        ends = [float(value) for value in re.findall(r"silence_end: (-?[\d.]+)", report.stderr)]
        # A silence that lasts to the end of the sound may have no end in the report.
        return list(zip(starts, ends + [float("inf")] * (len(starts) - len(ends))))

    @staticmethod
    def _run(command: list[str]) -> subprocess.CompletedProcess[str]:
        try:
            result = subprocess.run(command, capture_output=True, text=True, timeout=3600, check=False)
        except (OSError, subprocess.TimeoutExpired) as error:
            raise CaptionError("badfile", f"{Path(command[0]).name}: {type(error).__name__}") from None
        if result.returncode != 0:
            raise CaptionError("badfile", f"{Path(command[0]).name} failed: {result.stderr.strip()[-300:]}")
        return result


def plan_pieces(silences: list[tuple[float, float]], length: float) -> list[tuple[float, float]]:
    """Where to cut the sound: pieces of speech of at most PIECE_SECONDS, without the long silences."""
    speech = []
    position = 0.0
    for start, end in silences:
        if start > position:
            speech.append((position, min(start, length)))
        position = max(position, end)
    if position < length:
        speech.append((position, length))

    pieces: list[tuple[float, float]] = []
    for start, end in speech:
        if pieces and start - pieces[-1][1] < LONG_PAUSE_SECONDS and end - pieces[-1][0] <= PIECE_SECONDS:
            pieces[-1] = (pieces[-1][0], end)
            continue
        # Speech without a pause for too long is cut anyway.
        while end - start > PIECE_SECONDS:
            pieces.append((start, start + PIECE_SECONDS))
            start += PIECE_SECONDS
        pieces.append((start, end))

    result = []
    for index, (start, end) in enumerate(pieces):
        if end - start < 0.2:
            continue  # a click, not a word
        # The margin goes at most to the middle of the pause, so that no sound is in two pieces.
        before = pieces[index - 1][1] if index else 0.0
        after = pieces[index + 1][0] if index + 1 < len(pieces) else length
        result.append((
            max(start - PIECE_MARGIN, (before + start) / 2 if index else 0.0),
            min(end + PIECE_MARGIN, (end + after) / 2 if index + 1 < len(pieces) else length),
        ))
    return result


def make_cues(text: str, start: float, end: float) -> list[dict[str, Any]]:
    """Cuts the text of a piece into captions of at most two lines. Each gets time by its length."""
    words = text.split()
    parts: list[str] = []
    for index, word in enumerate(words):
        sentence_ended = bool(parts) and parts[-1].endswith((".", "?", "!", "…")) and len(parts[-1]) >= CAPTION_CHARS // 3
        if index and not sentence_ended and len(parts[-1]) + 1 + len(word) <= CAPTION_CHARS:
            parts[-1] += " " + word
        else:
            parts.append(word)
    total = sum(len(part) for part in parts)
    cues = []
    done = 0
    for part in parts:
        begin = start + (end - start) * done / total
        done += len(part)
        cues.append({"start": round(begin, 3), "end": round(start + (end - start) * done / total, 3), "text": part})
    return cues


class Transcriber:
    """Calls the OpenAI speech-to-text API."""

    def __init__(self, api_url: str, api_key: str, model: str, http: httpx.AsyncClient) -> None:
        self.endpoint = f"{api_url.rstrip('/')}/audio/transcriptions"
        self.api_key = api_key
        self.model = model
        self.http = http
        self.refused_languages: set[str] = set()

    async def transcribe(self, path: Path, language: str) -> str:
        """The text of one sound file, empty when nothing is said."""
        sound = path.read_bytes()
        if language not in self.refused_languages:
            response = await self._post(path.name, sound, self._hint(language))
            # The API does not always name the language as the reason, so any bad request is tried without it.
            if response.status_code != 400:
                return self._text(response, "")
            log.warning("The model %s does not take the language %s (%s): sending a description instead",
                        self.model, language, self._details(response))
            self.refused_languages.add(language)
        prompt = PROMPTS.get(language, "")
        return self._text(await self._post(path.name, sound, {"prompt": prompt} if prompt else {}), prompt)

    def _hint(self, language: str) -> dict[str, str]:
        """The older models take one language, gpt-transcribe a list."""
        older = self.model.startswith(("whisper", "gpt-4o"))
        return {"language" if older else "languages[]": language}

    async def _post(self, name: str, sound: bytes, fields: dict[str, str]) -> httpx.Response:
        """Sends the sound; waits and sends it again when the service is busy or cannot be reached."""
        problem = ""
        for attempt in range(ATTEMPTS):
            if attempt:
                await asyncio.sleep(RETRY_SECONDS * 2 ** (attempt - 1))
            try:
                response = await self.http.post(
                    self.endpoint,
                    headers={"Authorization": f"Bearer {self.api_key}"},
                    data={"model": self.model, "response_format": "json", **fields},
                    files={"file": (name, sound, "audio/wav")},
                    timeout=120,
                )
            except httpx.HTTPError as error:
                problem = f"OpenAI could not be reached: {type(error).__name__}"
                continue
            if response.status_code < 429 or self._error(response).get("code") == "insufficient_quota":
                return response
            problem = f"OpenAI is busy: {response.status_code}"
        raise CaptionError("aifailed", problem)

    @staticmethod
    def _error(response: httpx.Response) -> dict[str, Any]:
        try:
            error = response.json().get("error")
        except (ValueError, AttributeError):
            return {}
        return error if isinstance(error, dict) else {}

    def _details(self, response: httpx.Response) -> str:
        """Why OpenAI refused, for the log."""
        error = self._error(response)
        # For a wrong key the message holds a part of the key, so it is kept for bad requests only.
        names = ("code", "type", "param", "message") if response.status_code == 400 else ("code", "type", "param")
        return " ".join([str(response.status_code), *(str(error[name])[:200] for name in names if error.get(name))])

    def _text(self, response: httpx.Response, prompt: str) -> str:
        if response.status_code >= 400:
            raise CaptionError("aifailed", f"OpenAI refused: {self._details(response)}")
        try:
            text = " ".join(str(response.json().get("text") or "").split())
        except (ValueError, AttributeError):
            raise CaptionError("aifailed", "OpenAI sent no JSON") from None
        # For a piece without words a model may give the description back.
        return "" if prompt and text.strip(" .") == prompt.strip(" .") else text


@dataclass
class Worker:
    """Takes caption jobs from Moodle and does them one by one."""

    settings: Settings
    moodle: MoodleClient
    http: httpx.AsyncClient
    transcriber: Transcriber | None
    audio: AudioTools

    async def run_once(self) -> int:
        """Does the jobs waiting now, at most MAX_JOBS_PER_RUN. Returns how many it did."""
        done = 0
        while done < MAX_JOBS_PER_RUN:
            jobs = await self.moodle.get_caption_jobs(limit=1)
            if not jobs:
                break
            for job in jobs:
                await self.do_job(job)
                done += 1
        return done

    async def do_job(self, job: dict[str, Any]) -> None:
        """Makes the captions of one video and sends them to Moodle, or tells Moodle why it could not."""
        jobid = int(job["id"])
        try:
            cues = await self.make_captions(job)
        except CaptionError as error:
            log.warning("Captions job %s failed: %s", jobid, error)
            await self.moodle.save_caption(jobid, error=error.code)
            return
        except Exception:
            log.exception("Captions job %s failed", jobid)
            await self.moodle.save_caption(jobid, error="unknown")
            return
        result = await self.moodle.save_caption(jobid, cues=json.dumps(cues, ensure_ascii=False))
        log.info("Captions job %s: %s captions, %s", jobid, len(cues), result.get("status"))

    async def make_captions(self, job: dict[str, Any]) -> list[dict[str, Any]]:
        if self.transcriber is None:
            raise CaptionError("noai")
        if float(job.get("filesize", 0)) > self.settings.caption_max_mb * 1024 * 1024:
            raise CaptionError("toolarge")
        with tempfile.TemporaryDirectory(prefix="darimaa-captions-") as folder:
            video = Path(folder) / "video"
            await self.download(str(job["url"]), video)
            duration = await asyncio.to_thread(self.audio.duration, video)
            if duration > self.settings.caption_max_hours * 3600:
                raise CaptionError("toolong")
            pieces_folder = Path(folder) / "pieces"
            pieces_folder.mkdir()
            pieces = await asyncio.to_thread(self.audio.split, video, pieces_folder)
            video.unlink()

            language = str(job.get("language") or "mn")
            if not pieces:
                return []
            # The first piece goes alone: it shows whether the model takes the language.
            texts = [await self.transcriber.transcribe(pieces[0][0], language)]
            limit = asyncio.Semaphore(PARALLEL_REQUESTS)

            async def transcribe(path: Path) -> str:
                async with limit:
                    return await self.transcriber.transcribe(path, language)

            texts += await asyncio.gather(*(transcribe(path) for path, _, _ in pieces[1:]))
            cues = []
            for (_, start, end), text in zip(pieces, texts):
                cues += make_cues(text, start, min(end, duration))
            return [cue for cue in cues if cue["end"] > cue["start"]]

    async def download(self, url: str, target: Path) -> None:
        """Downloads the video with the bot's token, stopping when it is larger than allowed."""
        limit = self.settings.caption_max_mb * 1024 * 1024
        size = 0
        try:
            async with self.http.stream("GET", url, params={"token": self.moodle.token}, timeout=600) as response:
                if response.status_code != 200 or response.headers.get("content-type", "").startswith("application/json"):
                    raise CaptionError("downloadfailed", f"HTTP {response.status_code}")
                with target.open("wb") as file:
                    async for chunk in response.aiter_bytes():
                        size += len(chunk)
                        if size > limit:
                            raise CaptionError("toolarge")
                        file.write(chunk)
        except httpx.HTTPError as error:
            raise CaptionError("downloadfailed", type(error).__name__) from None
        if size == 0:
            raise CaptionError("downloadfailed", "empty file")


async def run(settings: Settings, transport: httpx.AsyncBaseTransport | None = None, audio: AudioTools | None = None) -> int:
    """Does the waiting jobs once. Tests pass a fake HTTP transport and fake audio tools."""
    async with httpx.AsyncClient(transport=transport) as http:
        moodle = MoodleClient(settings.moodle_url, settings.moodle_token, "", http)
        transcriber = None
        if settings.openai_api_key:
            transcriber = Transcriber(settings.openai_url, settings.openai_api_key, settings.transcribe_model, http)
        worker = Worker(settings, moodle, http, transcriber, audio or AudioTools(settings.ffmpeg, settings.ffprobe))
        return await worker.run_once()


def main() -> None:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    # httpx logs the address of every request, and a download address holds the bot's Moodle token.
    logging.getLogger("httpx").setLevel(logging.WARNING)
    try:
        done = asyncio.run(run(Settings.from_env()))
    except MoodleError as error:
        log.error("Moodle refused: %s", error)
        raise SystemExit(1)
    if done:
        log.info("Did %s captions jobs", done)


if __name__ == "__main__":
    main()
