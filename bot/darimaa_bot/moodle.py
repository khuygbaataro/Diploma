"""Talks to Moodle through the web service functions of the local_darimaa plugin."""

from __future__ import annotations

from typing import Any

import httpx


class MoodleError(Exception):
    """Moodle answered with an error, for example a missing permission."""

    def __init__(self, errorcode: str, message: str) -> None:
        super().__init__(f"{errorcode}: {message}")
        self.errorcode = errorcode
        self.message = message


class MoodleClient:
    """Calls Moodle's REST API with the bot's token, always naming the chat account."""

    def __init__(self, base_url: str, token: str, channel: str, http: httpx.AsyncClient) -> None:
        self.endpoint = f"{base_url.rstrip('/')}/webservice/rest/server.php"
        self.token = token
        self.channel = channel
        self.http = http

    async def call(self, function: str, **params: Any) -> Any:
        data = {"wstoken": self.token, "wsfunction": function, "moodlewsrestformat": "json"}
        for key, value in params.items():
            data[key] = str(int(value)) if isinstance(value, bool) else str(value)
        response = await self.http.post(self.endpoint, data=data, timeout=30)
        response.raise_for_status()
        result = response.json()
        if isinstance(result, dict) and "exception" in result:
            raise MoodleError(str(result.get("errorcode", "")), str(result.get("message", "")))
        return result

    async def get_user(self, externalid: str) -> dict[str, Any]:
        return await self.call("local_darimaa_get_user", channel=self.channel, externalid=externalid)

    async def link_account(self, externalid: str, code: str) -> dict[str, Any]:
        return await self.call("local_darimaa_link_account", channel=self.channel, externalid=externalid, code=code)

    async def unlink_account(self, externalid: str) -> dict[str, Any]:
        return await self.call("local_darimaa_unlink_account", channel=self.channel, externalid=externalid)

    async def get_deadlines(self, externalid: str, days: int = 7, overduedays: int = 14) -> dict[str, Any]:
        return await self.call(
            "local_darimaa_get_deadlines",
            channel=self.channel,
            externalid=externalid,
            days=days,
            overduedays=overduedays,
        )

    async def get_missing(self, externalid: str, pastdays: int = 30, days: int = 7) -> dict[str, Any]:
        return await self.call(
            "local_darimaa_get_missing",
            channel=self.channel,
            externalid=externalid,
            pastdays=pastdays,
            days=days,
        )

    async def send_reminders(self, externalid: str, cmid: int) -> dict[str, Any]:
        return await self.call(
            "local_darimaa_send_reminders",
            channel=self.channel,
            externalid=externalid,
            cmid=cmid,
        )

    # The three functions below need plugin 0.3.0 or later. They only read data.

    async def get_courses(self, externalid: str) -> dict[str, Any]:
        """A teacher's courses with their quizzes."""
        return await self.call("local_darimaa_get_courses", channel=self.channel, externalid=externalid)

    async def get_inactive_students(self, externalid: str, courseid: int, days: int = 7) -> dict[str, Any]:
        """Last access, time spent and missing work of the students of one course."""
        return await self.call(
            "local_darimaa_get_inactive_students",
            channel=self.channel,
            externalid=externalid,
            courseid=courseid,
            days=days,
        )

    async def get_quiz_topic_results(self, externalid: str, cmid: int) -> dict[str, Any]:
        """The results of one quiz by topic."""
        return await self.call(
            "local_darimaa_get_quiz_topic_results",
            channel=self.channel,
            externalid=externalid,
            cmid=cmid,
        )

    # Needs plugin 0.4.1 or later. It only reads data.

    async def get_attention(self, externalid: str, courseid: int, days: int = 7) -> dict[str, Any]:
        """The students of one course who need attention, with the reasons."""
        return await self.call(
            "local_darimaa_get_attention",
            channel=self.channel,
            externalid=externalid,
            courseid=courseid,
            days=days,
        )

    # The two functions below need plugin 0.6.0 or later.

    async def find_students(self, externalid: str, query: str) -> dict[str, Any]:
        """Students of the teacher's courses whose name or code contains the text."""
        return await self.call("local_darimaa_find_students", channel=self.channel, externalid=externalid, query=query)

    async def send_message(self, externalid: str, courseid: int, userid: int, message: str) -> dict[str, Any]:
        """A Moodle chat message from the teacher to a student. Only after the teacher confirmed it."""
        return await self.call(
            "local_darimaa_send_message",
            channel=self.channel,
            externalid=externalid,
            courseid=courseid,
            userid=userid,
            message=message,
        )

    # The two functions below need plugin 0.10.0 or later.

    async def preview_enrolment(self, externalid: str, courseid: int, codes: str) -> dict[str, Any]:
        """Who of a list of student codes would be enrolled in the course. Nothing changes."""
        return await self.call(
            "local_darimaa_preview_enrolment",
            channel=self.channel,
            externalid=externalid,
            courseid=courseid,
            codes=codes,
        )

    async def enrol_students(self, externalid: str, courseid: int, codes: str, expected: int) -> dict[str, Any]:
        """Enrols the students of the list, only after the teacher confirmed the preview of `expected` students."""
        return await self.call(
            "local_darimaa_enrol_students",
            channel=self.channel,
            externalid=externalid,
            courseid=courseid,
            codes=codes,
            expected=expected,
        )

    # Captions of lecture videos. These calls are made by the captions worker, not for a chat account.

    async def get_caption_jobs(self, limit: int = 1) -> list[dict[str, Any]]:
        """Takes the next videos teachers asked captions for, each with a download address."""
        result = await self.call("local_darimaa_get_caption_jobs", limit=limit)
        return list(result.get("jobs", [])) if isinstance(result, dict) else []

    async def save_caption(self, jobid: int, cues: str = "", error: str = "") -> dict[str, Any]:
        """Sends the captions of a job (JSON: start, end, text) as a draft for the teacher, or why they failed."""
        return await self.call("local_darimaa_save_caption", id=jobid, cues=cues, error=error)
