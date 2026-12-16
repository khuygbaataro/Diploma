"""Tests for the captions worker: jobs from Moodle, the download, the speech-to-text API and the draft sent back."""

import asyncio
import json
import re
import shutil
import subprocess
from pathlib import Path
from urllib.parse import parse_qs

import httpx
import pytest

from darimaa_bot import captions
from darimaa_bot.captions import AudioTools, CaptionError, make_cues, plan_pieces, run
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


@pytest.fixture(autouse=True)
def no_waiting(monkeypatch):
    monkeypatch.setattr(captions, "RETRY_SECONDS", 0.0)


class FakeAudio(AudioTools):
    """Pretends the video is 15 minutes long, with speech in two places."""

    def __init__(self, seconds: float = 900.0) -> None:
        super().__init__()
        self.seconds = seconds
        self.videos: list[bytes] = []

    def duration(self, path: Path) -> float:
        self.videos.append(path.read_bytes())
        return self.seconds

    def split(self, path: Path, folder: Path) -> list[tuple[Path, float, float]]:
        pieces = []
        for index, (start, end) in enumerate([(1.0, 4.5), (601.0, 604.5)]):
            piece = folder / f"piece{index:04d}.wav"
            piece.write_bytes(b"sound %d" % index)
            pieces.append((piece, start, end))
        return pieces


class FakeServers:
    """Moodle's web service, its file download and the OpenAI speech-to-text API."""

    def __init__(self, jobs: list[dict], video: httpx.Response | None = None,
                 refusals: list[httpx.Response] | None = None, takes_language: bool = True) -> None:
        self.jobs = list(jobs)
        self.video = video or httpx.Response(200, content=b"video bytes", headers={"content-type": "video/mp4"})
        self.refusals = list(refusals or [])
        self.takes_language = takes_language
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
            if self.refusals:
                return self.refusals.pop(0)
            if not self.takes_language and b'name="language' in request.content:
                return httpx.Response(400, json={"error": {
                    "code": "unsupported_language", "param": "language", "message": "Language 'mn' is not supported."}})
            piece = 0 if b"sound 0" in request.content else 1
            return httpx.Response(200, json={"text": f" Сайн байна уу  {piece} "})
        raise AssertionError(f"Unexpected request: {url}")


def job(**changes) -> dict:
    values = {"id": 42, "filename": "lecture.mp4", "filesize": 11, "mimetype": "video/mp4", "language": "mn",
              "url": DOWNLOAD}
    values.update(changes)
    return values


def fields(request: httpx.Request) -> dict[str, str]:
    """The text fields of a multipart request, without the file."""
    body = request.content.decode(errors="replace")
    return dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', body, re.DOTALL))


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

    # Each piece goes to the speech-to-text API with the language.
    assert len(servers.transcriptions) == 2
    request = servers.transcriptions[0]
    assert request.headers["authorization"] == "Bearer openai-key"
    assert fields(request) == {"model": "gpt-transcribe", "languages[]": "mn", "response_format": "json"}

    # The captions get the times of their pieces; nothing else is sent.
    assert len(servers.saved) == 1
    saved = servers.saved[0]
    assert saved["id"] == "42" and saved["error"] == ""
    assert json.loads(saved["cues"]) == [
        {"start": 1.0, "end": 4.5, "text": "Сайн байна уу 0"},
        {"start": 601.0, "end": 604.5, "text": "Сайн байна уу 1"},
    ]


@pytest.mark.parametrize("model", ["whisper-1", "gpt-transcribe"])
def test_a_refused_language_is_replaced_by_a_description(model):
    servers = FakeServers([job()], takes_language=False)
    run_worker(servers, transcribe_model=model)
    sent = [fields(request) for request in servers.transcriptions]
    assert sent[0]["language" if model == "whisper-1" else "languages[]"] == "mn"
    # The language is tried once; then every piece goes with the description.
    assert len(sent) == 3
    assert all(row["prompt"] == captions.PROMPTS["mn"] and "language" not in row and "languages[]" not in row
               for row in sent[1:])
    assert len(json.loads(servers.saved[0]["cues"])) == 2


def test_any_bad_request_is_tried_without_the_language(caplog):
    unclear = httpx.Response(400, json={"error": {"type": "invalid_request_error", "message": "Bad language"}})
    servers = FakeServers([job()], refusals=[unclear])
    run_worker(servers)
    assert "languages[]" not in fields(servers.transcriptions[1])
    assert servers.saved[0]["error"] == ""
    assert "400 invalid_request_error Bad language" in caplog.text


def test_a_bad_request_without_the_language_fails():
    servers = FakeServers([job()], refusals=[httpx.Response(400), httpx.Response(400)])
    run_worker(servers)
    assert len(servers.transcriptions) == 2
    assert servers.saved[0]["error"] == "aifailed"


def test_a_description_given_back_is_not_a_caption():
    echo = httpx.Response(200, json={"text": captions.PROMPTS["mn"]})
    refused = httpx.Response(400, json={"error": {"code": "unsupported_language"}})
    servers = FakeServers([job()], refusals=[refused, echo])
    run_worker(servers)
    assert [cue["text"] for cue in json.loads(servers.saved[0]["cues"])] == ["Сайн байна уу 1"]


def test_a_busy_service_is_asked_again():
    servers = FakeServers([job()], refusals=[httpx.Response(429, json={"error": {"code": "rate_limit_exceeded"}}),
                                             httpx.Response(503)])
    run_worker(servers)
    assert len(servers.transcriptions) == 4
    assert servers.saved[0]["error"] == ""


def test_a_refusal_is_logged_with_its_code_but_not_its_message(caplog):
    body = {"error": {"code": "insufficient_quota", "type": "insufficient_quota", "message": "secret part"}}
    servers = FakeServers([job()], refusals=[httpx.Response(429, json=body)])
    run_worker(servers)
    assert len(servers.transcriptions) == 1
    assert servers.saved[0]["error"] == "aifailed"
    assert "429 insufficient_quota" in caplog.text and "secret part" not in caplog.text


def test_pieces_are_cut_at_pauses():
    # A short pause keeps a piece together, a long one ends it; the margin stays inside the pause.
    assert plan_pieces([(5.0, 5.5), (10.0, 13.0)], 15.0) == pytest.approx([(0.0, 10.15), (12.85, 15.0)])
    # No piece is longer than allowed, also when nobody stops for breath.
    pieces = plan_pieces([], 50.0)
    assert pieces == pytest.approx([(0.0, 20.0), (20.0, 40.0), (40.0, 50.0)])
    # Nothing but silence.
    assert plan_pieces([(0.0, float("inf"))], 15.0) == []


def test_long_text_becomes_several_captions():
    text = "Өнөөдөр бид хувьсагчийн тухай үзнэ. " + "Хувьсагч бол санах ойн нэрлэсэн хэсэг юм " * 4
    cues = make_cues(text, 10.0, 20.0)
    assert len(cues) > 2
    assert " ".join(cue["text"] for cue in cues) == " ".join(text.split())
    assert all(len(cue["text"]) <= captions.CAPTION_CHARS for cue in cues)
    assert cues[0]["text"] == "Өнөөдөр бид хувьсагчийн тухай үзнэ."
    assert (cues[0]["start"], cues[-1]["end"]) == (10.0, 20.0)
    assert all(one["end"] == two["start"] for one, two in zip(cues, cues[1:]))
    assert make_cues("", 1.0, 2.0) == []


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
        (FakeServers([job()], refusals=[httpx.Response(500)] * 4), None, {}, "aifailed"),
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
    assert (loaded.transcribe_model, loaded.caption_max_mb, loaded.caption_max_hours) == ("gpt-transcribe", 2000.0, 4.0)
    loaded = Settings.from_env(env | {"OPENAI_TRANSCRIBE_MODEL": "whisper-2", "CAPTION_MAX_MB": "500", "CAPTION_MAX_HOURS": "2"})
    assert (loaded.transcribe_model, loaded.caption_max_mb, loaded.caption_max_hours) == ("whisper-2", 500.0, 2.0)
    with pytest.raises(RuntimeError):
        Settings.from_env(env | {"CAPTION_MAX_HOURS": "0"})


@pytest.mark.skipif(not (shutil.which("ffmpeg") and shutil.which("ffprobe")), reason="ffmpeg is not installed")
def test_real_ffmpeg_cuts_the_sound_at_the_pauses(tmp_path):
    # Two seconds of sound, two of silence, one of sound; quiet, as from a far microphone.
    video = tmp_path / "tone.wav"
    subprocess.run(
        ["ffmpeg", "-nostdin", "-v", "error", "-f", "lavfi", "-i", "sine=frequency=440:duration=5",
         "-af", "volume=0.05,volume=0:enable='between(t,2,4)'", str(video)],
        check=True,
    )
    tools = AudioTools()
    assert tools.duration(video) == pytest.approx(5.0, abs=0.1)
    folder = tmp_path / "pieces"
    folder.mkdir()
    pieces = tools.split(video, folder)
    assert [(start, end) for _, start, end in pieces] == [
        pytest.approx((0.0, 2.15), abs=0.1), pytest.approx((3.85, 5.0), abs=0.1)]
    assert [tools.duration(path) for path, _, _ in pieces] == pytest.approx([2.15, 1.15], abs=0.1)
    assert sorted(folder.iterdir()) == [path for path, _, _ in pieces]
    # The quiet sound was made louder.
    assert tools.volume(video)[1] < -40
    assert tools.volume(pieces[0][0])[1] > tools.volume(video)[1] + 20

    broken = tmp_path / "broken.mp4"
    broken.write_bytes(b"not a video")
    with pytest.raises(CaptionError) as error:
        tools.duration(broken)
    assert error.value.code == "badfile"
