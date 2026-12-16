"""Captions of lecture videos: takes jobs from Moodle, turns the speech into text, sends drafts back.

Run it every few minutes (deploy/darimaa-captions.timer):

    python -m darimaa_bot.captions

For each video a teacher asked captions for, the worker downloads the video into a temporary folder,
cuts its sound into ten-minute pieces with ffmpeg, sends each piece to the OpenAI speech-to-text API
and sends the captions back to Moodle. They are a draft: students see nothing until the teacher has
checked and published them. Nothing about students is sent to the AI service, only the sound.
"""

from __future__ import annotations

import asyncio
import json
import logging
import subprocess
import tempfile
from dataclasses import dataclass
from pathlib import Path
from typing import Any

import httpx

from .config import Settings
from .moodle import MoodleClient, MoodleError

log = logging.getLogger("darimaa_bot.captions")

PIECE_SECONDS = 600  # ten minutes of mono 16 kHz sound at 32 kbit/s is about 2.4 MB, far below the API limit
MAX_JOBS_PER_RUN = 5
# Whisper writes text even for silence; OpenAI's own rule for spotting it.
NO_SPEECH_ABOVE = 0.6
LOW_CONFIDENCE_BELOW = -1.0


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

    def split(self, path: Path, folder: Path, seconds: int = PIECE_SECONDS) -> list[tuple[Path, float]]:
        """Cuts the sound into pieces of mono 16 kHz MP3. Returns each piece with the time it starts at."""
        self._run([
            self.ffmpeg, "-nostdin", "-v", "error", "-i", str(path),
            "-vn", "-ac", "1", "-ar", "16000", "-c:a", "libmp3lame", "-b:a", "32k",
            "-f", "segment", "-segment_time", str(seconds), "-reset_timestamps", "1",
            str(folder / "piece%04d.mp3"),
        ])
        pieces = sorted(folder.glob("piece*.mp3"))
        if not pieces:
            raise CaptionError("badfile", "no sound")
        result = []
        start = 0.0
        for piece in pieces:
            result.append((piece, start))
            start += self.duration(piece)
        return result

    @staticmethod
    def _run(command: list[str]) -> subprocess.CompletedProcess[str]:
        try:
            result = subprocess.run(command, capture_output=True, text=True, timeout=3600, check=False)
        except (OSError, subprocess.TimeoutExpired) as error:
            raise CaptionError("badfile", f"{Path(command[0]).name}: {type(error).__name__}") from None
        if result.returncode != 0:
            raise CaptionError("badfile", f"{Path(command[0]).name} failed: {result.stderr.strip()[-300:]}")
        return result


class Transcriber:
    """Calls the OpenAI speech-to-text API, asking for the times of each piece of text."""

    def __init__(self, api_url: str, api_key: str, model: str, http: httpx.AsyncClient) -> None:
        self.endpoint = f"{api_url.rstrip('/')}/audio/transcriptions"
        self.api_key = api_key
        self.model = model
        self.http = http

    async def transcribe(self, path: Path, language: str) -> list[dict[str, Any]]:
        """The captions of one sound file: start and end in seconds from its beginning, and the text."""
        data = {
            "model": self.model,
            "language": language,
            "response_format": "verbose_json",
            "timestamp_granularities[]": "segment",
        }
        try:
            response = await self.http.post(
                self.endpoint,
                headers={"Authorization": f"Bearer {self.api_key}"},
                data=data,
                files={"file": (path.name, path.read_bytes(), "audio/mpeg")},
                timeout=600,
            )
        except httpx.HTTPError as error:
            raise CaptionError("aifailed", f"OpenAI could not be reached: {type(error).__name__}") from None
        try:
            body = response.json()
        except ValueError:
            body = {}
        if response.status_code >= 400 or not isinstance(body, dict):
            error = body.get("error") if isinstance(body, dict) else None
            code = error.get("code") if isinstance(error, dict) else None
            raise CaptionError("aifailed", f"OpenAI refused: {response.status_code} {code or ''}".strip())

        cues = []
        for segment in body.get("segments") or []:
            if not isinstance(segment, dict):
                continue
            text = " ".join(str(segment.get("text", "")).split())
            silent = (
                float(segment.get("no_speech_prob", 0)) > NO_SPEECH_ABOVE
                and float(segment.get("avg_logprob", 0)) < LOW_CONFIDENCE_BELOW
            )
            try:
                start, end = float(segment["start"]), float(segment["end"])
            except (KeyError, TypeError, ValueError):
                continue
            if text and not silent and end > start >= 0:
                cues.append({"start": start, "end": end, "text": text})
        return cues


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
            cues: list[dict[str, Any]] = []
            for piece, start in pieces:
                for cue in await self.transcriber.transcribe(piece, language):
                    cues.append({
                        "start": round(start + cue["start"], 3),
                        "end": round(min(start + cue["end"], duration), 3),
                        "text": cue["text"],
                    })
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
