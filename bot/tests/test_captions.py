"""Tests for the captions worker: jobs from Moodle, the download, the speech-to-text API and the draft sent back."""

import asyncio
import json
import shutil
import subprocess
from pathlib import Path
from urllib.parse import parse_qs

import httpx
import pytest

from darimaa_bot.captions import AudioTools, CaptionError, run
from darimaa_bot.config import Settings

DOWNLOAD = "https://moodle.test/webservice/pluginfile.php/1/local_darimaa/captionsource/42/lecture.mp4"


def settings(**changes) -> Settings:
    values = {
        "moodle_url": "https://moodle.test",
        "moodle_token": "moodle-token",
        "telegram_token": "telegram-token",
        "openai_api_key": "openai-key",
        "openai_url": "https://openai.test/v1",
    }
    values.update(changes)
    return Settings(**values)


class FakeAudio(AudioTools):
    """Pretends the video is 15 minutes long and cuts it into a 10-minute and a 5-minute piece."""

    def __init__(self, seconds: float = 900.0) -> None:
        super().__init__()
        self.seconds = seconds
        self.videos: list[bytes] = []

    def duration(self, path: Path) -> float:
        self.videos.append(path.read_bytes())
        return self.seconds

    def split(self, path: Path, folder: Path, seconds: int = 600) -> list[tuple[Path, float]]:
        pieces = []
        for index, start in enumerate([0.0, 600.0]):
            piece = folder / f"piece{index:04d}.mp3"
            piece.write_bytes(b"sound %d" % index)
            pieces.append((piece, start))
        return pieces


class FakeServers:
    """Moodle's web service, its file download and the OpenAI speech-to-text API."""

    def __init__(self, jobs: list[dict], video: httpx.Response | None = None, openai_status: int = 200) -> None:
        self.jobs = list(jobs)
        self.video = video or httpx.Response(200, content=b"video bytes", headers={"content-type": "video/mp4"})
        self.openai_status = openai_status
        self.saved: list[dict] = []
        self.downloads: list[httpx.Request] = []
        self.transcriptions: list[httpx.Request] = []

    def handler(self, request: httpx.Request) -> httpx.Response:
        url = str(request.url)
        if url == "https://moodle.test/webservice/rest/server.php":
            form = {key: value[0] for key, value in parse_qs(request.content.decode(), keep_blank_values=True).items()}
            assert form["wstoken"] == "moodle-token"
            if form["wsfunction"] == "local_darimaa_get_caption_jobs":
                jobs, self.jobs = self.jobs[:1], self.jobs[1:]
                return httpx.Response(200, json={"jobs": jobs})
            assert form["wsfunction"] == "local_darimaa_save_caption"
            self.saved.append(form)
            return httpx.Response(200, json={"status": "failed" if form["error"] else "draft", "cues": 0})
        if url.startswith(DOWNLOAD):
            self.downloads.append(request)
            return self.video
        if url == "https://openai.test/v1/audio/transcriptions":
            self.transcriptions.append(request)
            if self.openai_status != 200:
                return httpx.Response(self.openai_status, json={"error": {"code": "server_error"}})
            piece = 0 if b"sound 0" in request.content else 1
            segments = [
                {"start": 1.0, "end": 4.5, "text": f" Сайн байна уу  {piece} ", "no_speech_prob": 0.01, "avg_logprob": -0.2},
                # Silence that Whisper filled with text.
                {"start": 5.0, "end": 9.0, "text": "Баярлалаа", "no_speech_prob": 0.9, "avg_logprob": -1.5},
                {"start": 9.0, "end": 9.0, "text": "empty", "no_speech_prob": 0.0, "avg_logprob": 0.0},
            ]
            return httpx.Response(200, json={"text": "...", "segments": segments})
        raise AssertionError(f"Unexpected request: {url}")


def job(**changes) -> dict:
    values = {"id": 42, "filename": "lecture.mp4", "filesize": 11, "mimetype": "video/mp4", "language": "mn",
              "url": DOWNLOAD}
    values.update(changes)
    return values


def run_worker(servers: FakeServers, audio: AudioTools | None = None, **changes) -> int:
    return asyncio.run(run(settings(**changes), httpx.MockTransport(servers.handler), audio or FakeAudio()))


def test_makes_a_draft_from_the_pieces_of_a_video():
    servers = FakeServers([job()])
    audio = FakeAudio()
    assert run_worker(servers, audio) == 1

    # The video is downloaded with the bot's token.
    assert len(servers.downloads) == 1
    assert servers.downloads[0].url.params["token"] == "moodle-token"
    assert audio.videos == [b"video bytes"]

    # Each piece goes to the speech-to-text API with the language, asking for times.
    assert len(servers.transcriptions) == 2
    request = servers.transcriptions[0]
    assert request.headers["authorization"] == "Bearer openai-key"
    body = request.content.decode(errors="replace")
    for field, value in [("model", "whisper-1"), ("language", "mn"), ("response_format", "verbose_json")]:
        assert f'name="{field}"\r\n\r\n{value}\r\n' in body

    # The captions of the second piece start ten minutes later; silence is dropped; nothing else is sent.
    assert len(servers.saved) == 1
    saved = servers.saved[0]
    assert saved["id"] == "42" and saved["error"] == ""
    assert json.loads(saved["cues"]) == [
        {"start": 1.0, "end": 4.5, "text": "Сайн байна уу 0"},
        {"start": 601.0, "end": 604.5, "text": "Сайн байна уу 1"},
    ]


def test_several_jobs_in_one_run():
    servers = FakeServers([job(id=1), job(id=2)])
    assert run_worker(servers) == 2
    assert [form["id"] for form in servers.saved] == ["1", "2"]


def test_no_jobs():
    servers = FakeServers([])
    assert run_worker(servers) == 0
    assert servers.saved == [] and servers.downloads == []


@pytest.mark.parametrize(
    ("servers", "audio", "changes", "code"),
    [
        (FakeServers([job()]), None, {"openai_api_key": ""}, "noai"),
        (FakeServers([job(filesize=3 * 1024 * 1024)]), None, {"caption_max_mb": 2.0}, "toolarge"),
        (FakeServers([job()], video=httpx.Response(200, json={"error": "nope"})), None, {}, "downloadfailed"),
        (FakeServers([job()], video=httpx.Response(404)), None, {}, "downloadfailed"),
        (FakeServers([job()], video=httpx.Response(200, content=b"")), None, {}, "downloadfailed"),
        (FakeServers([job()]), FakeAudio(seconds=5 * 3600), {}, "toolong"),
        (FakeServers([job()], openai_status=500), None, {}, "aifailed"),
    ],
)
def test_failures_are_sent_to_moodle_with_their_reason(servers, audio, changes, code):
    assert run_worker(servers, audio, **changes) == 1
    assert len(servers.saved) == 1
    assert servers.saved[0]["error"] == code
    assert servers.saved[0]["cues"] == ""


def test_a_download_larger_than_allowed_is_stopped():
    big = httpx.Response(200, content=b"x" * (1024 * 1024 + 1), headers={"content-type": "video/mp4"})
    servers = FakeServers([job(filesize=10)], video=big)
    run_worker(servers, caption_max_mb=1.0)
    assert servers.saved[0]["error"] == "toolarge"


def test_settings_for_captions(monkeypatch):
    monkeypatch.setenv("DARIMAA_ENV_FILE", "no-such-file.env")
    env = {"MOODLE_URL": "https://moodle.test", "MOODLE_TOKEN": "t", "TELEGRAM_BOT_TOKEN": "b",
           "TELEGRAM_SECRET": "s" * 20}
    loaded = Settings.from_env(env)
    assert (loaded.transcribe_model, loaded.caption_max_mb, loaded.caption_max_hours) == ("whisper-1", 2000.0, 4.0)
    loaded = Settings.from_env(env | {"OPENAI_TRANSCRIBE_MODEL": "whisper-2", "CAPTION_MAX_MB": "500", "CAPTION_MAX_HOURS": "2"})
    assert (loaded.transcribe_model, loaded.caption_max_mb, loaded.caption_max_hours) == ("whisper-2", 500.0, 2.0)
    with pytest.raises(RuntimeError):
        Settings.from_env(env | {"CAPTION_MAX_HOURS": "0"})


@pytest.mark.skipif(not (shutil.which("ffmpeg") and shutil.which("ffprobe")), reason="ffmpeg is not installed")
def test_real_ffmpeg_cuts_the_sound_into_pieces(tmp_path):
    video = tmp_path / "tone.wav"
    subprocess.run(
        ["ffmpeg", "-nostdin", "-v", "error", "-f", "lavfi", "-i", "sine=frequency=440:duration=5", str(video)],
        check=True,
    )
    tools = AudioTools()
    assert tools.duration(video) == pytest.approx(5.0, abs=0.1)
    folder = tmp_path / "pieces"
    folder.mkdir()
    pieces = tools.split(video, folder, seconds=2)
    assert len(pieces) == 3
    assert [start for _, start in pieces] == pytest.approx([0.0, 2.0, 4.0], abs=0.1)

    broken = tmp_path / "broken.mp4"
    broken.write_bytes(b"not a video")
    with pytest.raises(CaptionError) as error:
        tools.duration(broken)
    assert error.value.code == "badfile"
