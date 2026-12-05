"""Decides what to answer. Rules for now: an AI model can later take over `intent`."""

from __future__ import annotations

import logging
import re
import secrets
import time
from dataclasses import dataclass, field
from datetime import datetime, timedelta
from typing import Any, Callable
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

import httpx

from . import texts
from .ai import AIError, Assistant, Draft
from .memory import RateLimiter, TTLSet
from .messenger import Incoming, MessengerClient, Reply, account_ref
from .moodle import MoodleClient, MoodleError

log = logging.getLogger(__name__)

CODE_ALPHABET = set("ABCDEFGHJKLMNPQRSTUVWXYZ23456789")
CODE_PATTERN = re.compile(r"(?<![A-Za-z0-9])([A-Za-z0-9]{4})[-\s]?([A-Za-z0-9]{4})(?![A-Za-z0-9])")
MAX_ITEMS = 8
MAX_ASSIGNMENTS = 10
MAX_STUDENTS = 15
MAX_CHOICES = 10
INACTIVE_DAYS = 7
ATTENTION_DAYS = 7
AI_MIN_WORDS = 5  # with the assistant on, messages this long go to it before the keyword rules
DRAFT_TTL = 1800  # seconds a message draft waits for the teacher's confirmation
ENROL_TTL = 1800  # seconds a list of student codes waits for more codes or the teacher's confirmation
MAX_NOT_FOUND = 30  # codes not found that the preview lists
CODE_SEPARATORS = re.compile(r"[\s,;]+")
CANCEL_WORDS = {"болих", "болиулах", "цуцлах", "bolih", "boli", "cancel", "stop"}

# The teacher reports start with a course. Each one continues with this payload plus the course id.
COURSE_STEPS = {
    "ATTENTION": "ATTENTION_COURSE",
    "INACTIVE": "INACTIVE_COURSE",
    "QUIZ": "QUIZ_COURSE",
    "ENROL": "ENROL_COURSE",
}

# Checked in this order. Short words must match as whole words, longer ones anywhere.
KEYWORDS: list[tuple[str, list[str]]] = [
    ("UNLINK", ["салгах", "салга", "salgah", "unlink"]),
    ("ENROL", ["элсүүлэх", "элсүүл", "оюутан нэмэх", "elsuuleh", "elsuul", "oyutan nemeh", "enrol"]),
    ("OVERDUE", ["хоцорсон", "хоцорч", "хэтэрсэн", "hotsorson", "hocorson", "overdue"]),
    ("MISSING", ["илгээгээгүй", "сануулга", "ilgeegeegui", "sanuulga", "missing"]),
    # The teacher reports come before PLAN, so that «Сорилын хугацаа» asks about a quiz.
    ("ATTENTION", ["анхаарах", "анхаарал", "асуудалтай", "anhaarah", "anhaaral", "asuudaltai", "attention"]),
    ("INACTIVE", ["идэвхгүй", "идэвхигүй", "idevhgui", "idewhgui", "inactive"]),
    ("QUIZ", ["сорил", "сул сэдэв", "soril", "sul sedev", "quiz"]),
    ("PLAN", [
        "7 хоног", "долоо хоног", "төлөвлөгөө", "хугацаа", "даалгавар", "юу хийх", "хийх ажил", "миний ажил",
        "7 honog", "doloo honog", "tolovlogoo", "hugatsaa", "daalgavar", "yu hiih", "minii ajil", "deadline", "plan",
    ]),
    ("HELP", [
        "тусламж", "туслаач", "цэс", "сайн уу", "сайн байна", "sain uu", "sain baina", "sain bn",
        "help", "menu", "hi", "hello",
    ]),
]

ERROR_TEXTS = {
    "nopermissions": texts.NO_PERMISSION,
    "unsupportedanonymous": texts.ANONYMOUS,
    # The function is not in the bot's service yet: the plugin is older than the bot.
    "accessexception": texts.PLUGIN_TOO_OLD,
    # A teacher's message to a student (plugin 0.6.0).
    "notyourstudent": texts.MSG_NOT_YOUR_STUDENT,
    "chatnotpossible": texts.MSG_CHAT_OFF,
    "messagerefused": texts.MSG_REFUSED,
    "messagelength": texts.MSG_LENGTH,
    # Enrolling students by code (plugin 0.10.0).
    "enrol_toomany": texts.ENROL_TOO_MANY,
    "enrol_nomanual": texts.ENROL_NO_MANUAL,
}


def error_text(error: MoodleError) -> str:
    """What the user is told when Moodle refuses a request."""
    # Moodle does not know the function at all: the plugin is older than the bot.
    if error.errorcode == "invalidrecord" and "external_functions" in error.message:
        return texts.PLUGIN_TOO_OLD
    return ERROR_TEXTS.get(error.errorcode, texts.ERROR)


def extract_code(text: str) -> str:
    """Finds a link code (8 letters and digits, maybe with a dash) in what the user typed."""
    for match in CODE_PATTERN.finditer(text or ""):
        code = (match.group(1) + match.group(2)).upper()
        if set(code) <= CODE_ALPHABET and any(c.isdigit() for c in code) and any(c.isalpha() for c in code):
            return code
    return ""


def intent(text: str) -> str:
    """Guesses what the user wants from free text."""
    words = (text or "").strip().lower()
    if not words:
        return ""
    if words in {"?", "??"}:
        return "HELP"
    for action, keywords in KEYWORDS:
        for keyword in keywords:
            if len(keyword) >= 4 or " " in keyword:
                if keyword in words:
                    return action
            elif re.search(rf"(?<!\w){re.escape(keyword)}(?!\w)", words):
                return action
    return ""


@dataclass
class Enrolment:
    """A teacher's list of student codes for one course, waiting for more codes or for «Тийм, элсүүл»."""

    courseid: int
    course: str
    expires: float
    codes: list[str] = field(default_factory=list)
    expected: int = -1  # the number of students to enrol in the last preview
    token: str = ""  # names the last preview, so an old «Тийм, элсүүл» does nothing


def split_codes(text: str) -> list[str]:
    """Student codes in what the teacher pasted: new lines, commas, spaces and tabs separate them."""
    return [code for code in CODE_SEPARATORS.split(text or "") if code]


class Bot:
    """Answers one chat event at a time, in one chat app."""

    def __init__(
        self,
        moodle: MoodleClient,
        messenger: MessengerClient,
        default_timezone: str = "Asia/Ulaanbaatar",
        clock: Callable[[], float] = time.time,
        weak_topic_below: float = 60.0,
        exam_points: float = 30.0,
        app_name: str = "Messenger",
        ai: Assistant | None = None,
    ) -> None:
        self.moodle = moodle
        self.messenger = messenger
        self.default_timezone = default_timezone
        self.clock = clock
        self.weak_topic_below = weak_topic_below
        self.exam_points = exam_points
        self.app_name = app_name
        self.ai = ai
        self.drafts: dict[str, tuple[str, Draft, float]] = {}  # id -> (sender, draft, expires)
        self.handled = TTLSet(ttl=3600)
        self.code_attempts = RateLimiter(limit=5, window=3600)
        self.recent_sends = TTLSet(ttl=600)
        self.enrolments: dict[str, Enrolment] = {}  # sender -> the list being enrolled

    async def handle(self, event: Incoming) -> None:
        """Answers an event, unless it was already answered (Meta can deliver an event twice)."""
        if self.handled.seen(event.key):
            return
        try:
            replies = await self.respond(event)
        except MoodleError as error:
            log.warning("Moodle refused a request for account %s: %s", account_ref(event.sender_id), error)
            replies = [Reply(error_text(error))]
        except httpx.HTTPError as error:
            log.error("Could not reach Moodle: %s", error)
            replies = [Reply(texts.ERROR)]
        except Exception:
            # Anything else is a bug or an answer we did not expect. The user still gets a reply.
            log.exception("Unexpected error while answering account %s", account_ref(event.sender_id))
            replies = [Reply(texts.ERROR)]

        for reply in replies:
            try:
                await self.messenger.send(event.sender_id, reply)
            except httpx.HTTPError as error:
                log.error("Could not send a reply to %s: %s", self.app_name, error)
                return

    async def respond(self, event: Incoming) -> list[Reply]:
        sender = event.sender_id
        enrolment = self.enrolment(sender)
        # While a teacher pastes student codes, a code that looks like a link code is a student code.
        pasting = enrolment is not None and event.kind == "text"

        code = event.ref.strip() or (extract_code(event.text) if event.kind == "text" and not pasting else "")
        if code:
            return await self.link(sender, code)

        user = await self.moodle.get_user(sender)
        if not user.get("linked"):
            return [Reply(texts.not_linked(user.get("linkurl", ""), self.app_name))]

        if event.kind == "other":
            return [Reply(texts.NON_TEXT, menu=self.menu(user))]

        # A tap on a key of the Telegram menu arrives as its title.
        if event.kind == "text" and not event.payload:
            event.payload = self.menu_action(user, event.text)

        if enrolment is not None:
            if pasting and not event.payload:
                if event.text.strip().lower() in CANCEL_WORDS:
                    self.enrolments.pop(sender, None)
                    return [Reply(texts.CANCELLED, menu=self.menu(user))]
                return await self.enrol_codes(sender, user, event.text)
            if not event.payload.startswith("ENROL_YES:"):
                # The teacher went on to something else.
                self.enrolments.pop(sender, None)

        # «Оюутан нэмэх» in a sentence, as in "Биологи хичээлд шинэ оюутнууд элсүүлэх гэсэн юм", is not a question.
        if event.kind == "text" and not event.payload and intent(event.text) == "ENROL":
            event.payload = "ENROL"

        # A full sentence is a question for the assistant, even when it has a word the rules know:
        # "Who is most behind in Biology?" is not the teacher's own overdue work.
        if self.ai and event.kind == "text" and not event.payload and len(event.text.split()) >= AI_MIN_WORDS:
            return await self.ask_ai(sender, user, event.text)

        action = event.payload or intent(event.text)
        name, _, argument = action.partition(":")

        if name == "GET_STARTED":
            return [Reply(f"{texts.GREETING.format(firstname=user.get('firstname', ''))}\n\n{self.help_text(user)}",
                          menu=self.menu(user))]
        if name == "HELP":
            return [Reply(self.help_text(user), menu=self.menu(user))]
        if name == "PLAN":
            return await self.plan(sender, user)
        if name == "OVERDUE":
            return await self.plan(sender, user, overdue_only=True)
        if name == "MISSING":
            if not user.get("isteacher"):
                return await self.plan(sender, user)
            return await self.missing(sender, user)
        if name == "SEND_ASK" and argument.isdigit():
            return await self.confirm_send(sender, user, int(argument))
        if name == "SEND" and argument.isdigit():
            return await self.send(sender, user, int(argument))
        if name in COURSE_STEPS:
            # The reports are for teachers. Anybody else gets their own plan, as for "PLAN".
            if not user.get("isteacher"):
                return await self.plan(sender, user)
            return await self.choose_course(sender, user, name)
        if name == "COURSES":
            # Another page of the course list: "COURSES:<report>:<page>".
            report, _, page = argument.partition(":")
            if report in COURSE_STEPS and page.isdigit():
                if not user.get("isteacher"):
                    return await self.plan(sender, user)
                return await self.choose_course(sender, user, report, int(page))
        if name == "ATTENTION_COURSE" and argument.isdigit():
            return await self.attention(sender, user, int(argument))
        if name == "INACTIVE_COURSE" and argument.isdigit():
            return await self.inactive(sender, user, int(argument))
        if name == "QUIZ_COURSE" and argument.isdigit():
            return await self.choose_quiz(sender, user, int(argument))
        if name == "QUIZ_SHOW" and argument.isdigit():
            return await self.quiz_results(sender, user, int(argument))
        if name == "ENROL_COURSE" and argument.isdigit():
            return await self.enrol_ask(sender, user, int(argument))
        if name == "ENROL_YES" and argument:
            return await self.enrol_confirm(sender, user, argument)
        if name == "MSG" and argument:
            return await self.send_draft(sender, user, argument)
        if name == "UNLINK":
            return [Reply(texts.UNLINK_CONFIRM, buttons=[(texts.YES_UNLINK, "UNLINK_YES"), (texts.NO, "CANCEL")])]
        if name == "UNLINK_YES":
            await self.moodle.unlink_account(sender)
            return [Reply(texts.UNLINK_DONE)]
        if name == "CANCEL":
            return [Reply(texts.CANCELLED, menu=self.menu(user))]
        if self.ai and event.kind == "text" and not event.payload:
            return await self.ask_ai(sender, user, event.text)
        return [Reply(texts.UNKNOWN, menu=self.menu(user))]

    async def ask_ai(self, sender: str, user: dict[str, Any], question: str) -> list[Reply]:
        """Answers a free question with the AI assistant. It only reads; nothing is sent to students."""
        assert self.ai is not None
        if not self.ai.allow(sender):
            return [Reply(texts.AI_TOO_MANY, menu=self.menu(user))]
        typing = getattr(self.messenger, "typing", None)
        if typing:
            await typing(sender)
        try:
            answer = await self.ai.answer(question, user, self.moodle, sender, self.zone(user.get("timezone")),
                                          self.clock())
        except (AIError, httpx.HTTPError) as error:
            log.warning("The AI assistant could not answer account %s: %s", account_ref(sender), error)
            return [Reply(texts.AI_ERROR, menu=self.menu(user))]
        drafts = answer.drafts if user.get("isteacher") else []
        if drafts:
            # The draft speaks for itself: one message per draft, with its buttons.
            replies = []
            for draft in drafts:
                draftid = self.keep_draft(sender, draft)
                text = texts.MSG_CONFIRM.format(student=draft.student, course=draft.course, text=draft.text)
                replies.append(Reply(text, buttons=[(texts.YES_SEND, f"MSG:{draftid}"), (texts.NO, "CANCEL")]))
            return replies
        # The note goes only under answers built on Moodle data, where a wrong number would matter.
        text = f"{answer.text}\n\n{texts.AI_NOTE}" if answer.used_data else answer.text
        return [Reply(text, menu=self.menu(user))]

    def keep_draft(self, sender: str, draft: Draft) -> str:
        now = self.clock()
        self.drafts = {key: value for key, value in self.drafts.items() if value[2] > now}
        draftid = secrets.token_hex(4)
        self.drafts[draftid] = (sender, draft, now + DRAFT_TTL)
        return draftid

    async def send_draft(self, sender: str, user: dict[str, Any], draftid: str) -> list[Reply]:
        """Sends a message the teacher has just confirmed. A second tap finds nothing to send."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        kept = self.drafts.get(draftid)
        if not kept or kept[0] != sender or kept[2] <= self.clock():
            return [Reply(texts.MSG_GONE, menu=self.menu(user))]
        del self.drafts[draftid]
        draft = kept[1]
        result = await self.moodle.send_message(sender, draft.courseid, draft.userid, draft.text)
        if not result.get("sent"):
            return [Reply(texts.MSG_GONE, menu=self.menu(user))]
        return [Reply(texts.MSG_SENT.format(student=draft.student), menu=self.menu(user))]

    async def link(self, sender: str, code: str) -> list[Reply]:
        if not self.code_attempts.allow(sender):
            return [Reply(texts.LINK_TOO_MANY)]

        result = await self.moodle.link_account(sender, code)
        user = await self.moodle.get_user(sender)
        if result.get("linked"):
            return [
                Reply(texts.LINK_OK.format(firstname=result.get("firstname", ""), app=self.app_name)),
                Reply(self.help_text(user), menu=self.menu(user)),
            ]
        if user.get("linked"):
            # An old code, for example from opening the m.me link again: the account is already linked.
            return [Reply(f"{texts.GREETING.format(firstname=user.get('firstname', ''))}\n\n{self.help_text(user)}",
                          menu=self.menu(user))]
        return [Reply(texts.LINK_FAILED.format(linkurl=user.get("linkurl", "")))]

    async def plan(self, sender: str, user: dict[str, Any], overdue_only: bool = False) -> list[Reply]:
        if overdue_only:
            data = await self.moodle.get_deadlines(sender, days=1, overduedays=30)
        else:
            data = await self.moodle.get_deadlines(sender, days=7, overduedays=14)
        if not data.get("linked"):
            return [Reply(texts.not_linked(user.get("linkurl", ""), self.app_name))]

        zone = self.zone(user.get("timezone"))
        items = data.get("items", [])
        overdue = [item for item in items if item.get("overdue")]
        upcoming = [item for item in items if not item.get("overdue")]

        lines: list[str] = []
        if overdue_only:
            if not overdue:
                return [Reply(texts.OVERDUE_EMPTY, menu=self.menu(user))]
            lines.append(texts.OVERDUE_HEADER)
            lines += self.item_lines(overdue, zone)
        else:
            if not items:
                return [Reply(texts.PLAN_EMPTY, menu=self.menu(user))]
            if overdue:
                lines.append(texts.OVERDUE_HEADER)
                lines += self.item_lines(overdue, zone)
                lines.append("")
            if upcoming:
                lines.append(texts.PLAN_HEADER)
                lines += self.item_lines(upcoming, zone)
            else:
                lines.append(texts.PLAN_EMPTY)
        return [Reply("\n".join(lines), menu=self.menu(user))]

    async def missing(self, sender: str, user: dict[str, Any]) -> list[Reply]:
        rows = (await self.moodle.get_missing(sender)).get("assignments", [])
        if not rows:
            return [Reply(texts.MISSING_EMPTY, menu=self.menu(user))]

        zone = self.zone(user.get("timezone"))
        lines = [texts.MISSING_HEADER]
        choices: list[tuple[str, str]] = []
        for number, row in enumerate(rows[:MAX_ASSIGNMENTS], start=1):
            lines.append(texts.MISSING_LINE.format(
                n=number,
                name=row["name"],
                course=row["coursename"],
                missing=row["missing"],
                when=self.when(row["duedate"], zone),
            ))
            choices.append((f"{number}. {row['name']}", f"SEND_ASK:{row['cmid']}"))
        lines += ["", texts.MISSING_PICK]
        return [Reply("\n".join(lines), choices + [(texts.NO, "CANCEL")])]

    async def confirm_send(self, sender: str, user: dict[str, Any], cmid: int) -> list[Reply]:
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        rows = (await self.moodle.get_missing(sender)).get("assignments", [])
        row = next((r for r in rows if int(r["cmid"]) == cmid), None)
        if not row:
            return [Reply(texts.SEND_GONE, menu=self.menu(user))]
        text = texts.SEND_CONFIRM.format(name=row["name"], missing=row["missing"])
        return [Reply(text, buttons=[(texts.YES_SEND, f"SEND:{cmid}"), (texts.NO, "CANCEL")])]

    async def send(self, sender: str, user: dict[str, Any], cmid: int) -> list[Reply]:
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        key = f"{sender}:{cmid}"
        if key in self.recent_sends:
            return [Reply(texts.SEND_RECENT, menu=self.menu(user))]
        # Remember before sending, so a double tap cannot send twice.
        self.recent_sends.add(key)
        try:
            result = await self.moodle.send_reminders(sender, cmid)
        except Exception:
            self.recent_sends.discard(key)
            raise
        if not result.get("sent"):
            return [Reply(texts.SEND_NONE, menu=self.menu(user))]
        return [Reply(texts.SEND_DONE.format(sent=result["sent"]), menu=self.menu(user))]

    async def choose_course(self, sender: str, user: dict[str, Any], report: str, page: int = 0) -> list[Reply]:
        """Asks a teacher which course a report is about. With one course there is nothing to ask.

        The courses come ten at a time, with buttons to the next and the previous ten.
        """
        courses = (await self.moodle.get_courses(sender)).get("courses", [])
        if not courses:
            return [Reply(texts.COURSES_NONE, menu=self.menu(user))]
        if len(courses) == 1:
            courseid = int(courses[0]["id"])
            if report == "ATTENTION":
                return await self.attention(sender, user, courseid)
            if report == "INACTIVE":
                return await self.inactive(sender, user, courseid)
            if report == "ENROL":
                return await self.enrol_ask(sender, user, courseid, courses)
            return await self.choose_quiz(sender, user, courseid)

        total = len(courses)
        pages = (total + MAX_CHOICES - 1) // MAX_CHOICES
        page = min(page, pages - 1)
        first = page * MAX_CHOICES
        shown = courses[first:first + MAX_CHOICES]
        if pages == 1:
            lines = [texts.COURSE_PICK_HEADER]
        else:
            lines = [texts.COURSE_PICK_PAGE.format(first=first + 1, last=first + len(shown), total=total)]
        choices: list[tuple[str, str]] = []
        for number, course in enumerate(shown, start=first + 1):
            lines.append(texts.COURSE_PICK_LINE.format(n=number, name=course["fullname"], students=course["students"]))
            choices.append((f"{number}. {course['fullname']}", f"{COURSE_STEPS[report]}:{course['id']}"))
        if page + 1 < pages:
            lines.append(texts.COURSE_MORE.format(count=total - first - len(shown)))
        lines += ["", texts.COURSE_PICK_ENROL if report == "ENROL" else texts.COURSE_PICK]
        if page > 0:
            choices.append((texts.COURSE_PREV, f"COURSES:{report}:{page - 1}"))
        if page + 1 < pages:
            choices.append((texts.COURSE_NEXT, f"COURSES:{report}:{page + 1}"))
        return [Reply("\n".join(lines), choices + [(texts.NO, "CANCEL")])]

    def enrolment(self, sender: str) -> Enrolment | None:
        """The list of student codes the sender is enrolling, unless it is too old."""
        enrolment = self.enrolments.get(sender)
        if enrolment and enrolment.expires <= self.clock():
            del self.enrolments[sender]
            return None
        return enrolment

    async def enrol_ask(self, sender: str, user: dict[str, Any], courseid: int,
                        courses: list[dict[str, Any]] | None = None) -> list[Reply]:
        """Starts a list of student codes for a course, and asks for the codes."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        if courses is None:
            courses = (await self.moodle.get_courses(sender)).get("courses", [])
        course = next((row for row in courses if int(row["id"]) == courseid), None)
        if not course:
            return [Reply(texts.COURSE_GONE, menu=self.menu(user))]
        self.enrolments[sender] = Enrolment(courseid, str(course["fullname"]), self.clock() + ENROL_TTL)
        return [Reply(texts.ENROL_ASK.format(course=course["fullname"]), buttons=[(texts.NO, "CANCEL")])]

    async def enrol_codes(self, sender: str, user: dict[str, Any], text: str) -> list[Reply]:
        """Adds the pasted codes to the list and shows who would be enrolled. Nobody is enrolled yet."""
        enrolment = self.enrolments[sender]
        codes = enrolment.codes + split_codes(text)
        if not codes:
            return [Reply(texts.ENROL_ASK.format(course=enrolment.course), buttons=[(texts.NO, "CANCEL")])]
        if len(codes) > texts.ENROL_MAX:
            return [Reply(texts.ENROL_TOO_MANY, buttons=[(texts.NO, "CANCEL")])]
        enrolment.codes = codes
        enrolment.expires = self.clock() + ENROL_TTL
        return await self.enrol_preview(sender, enrolment)

    async def enrol_preview(self, sender: str, enrolment: Enrolment, notice: str = "") -> list[Reply]:
        try:
            data = await self.moodle.preview_enrolment(sender, enrolment.courseid, "\n".join(enrolment.codes))
        except MoodleError:
            # An old plugin, no right or no manual enrolment: the list cannot go on.
            self.enrolments.pop(sender, None)
            raise
        if not data.get("linked"):
            self.enrolments.pop(sender, None)
            return [Reply(texts.ERROR)]

        categories = data.get("categories", {})
        toenrol = categories.get("toenrol", [])
        lines = [notice] if notice else []
        lines.append(texts.ENROL_HEADER.format(course=data.get("coursename") or enrolment.course,
                                               total=len(enrolment.codes)))
        lines.append(texts.ENROL_TOENROL.format(count=len(toenrol)))
        lines += [texts.ENROL_LINE.format(code=row["code"], name=row["fullname"]) for row in toenrol[:MAX_STUDENTS]]
        if len(toenrol) > MAX_STUDENTS:
            lines.append(texts.ENROL_MORE.format(count=len(toenrol) - MAX_STUDENTS))
        for key, template in (("enrolled", texts.ENROL_ENROLLED), ("suspended", texts.ENROL_SUSPENDED),
                              ("repeated", texts.ENROL_REPEATED)):
            if categories.get(key):
                lines.append(template.format(count=len(categories[key])))
        for key, template in (("notfound", texts.ENROL_NOTFOUND), ("nologin", texts.ENROL_NOLOGIN),
                              ("multiple", texts.ENROL_MULTIPLE)):
            codes = categories.get(key) or []
            if codes:
                shown = ", ".join(codes[:MAX_NOT_FOUND]) + (" …" if len(codes) > MAX_NOT_FOUND else "")
                lines.append(template.format(count=len(codes), codes=shown))
        lines += ["", texts.ENROL_ADD_MORE]

        enrolment.expected = len(toenrol)
        enrolment.token = secrets.token_hex(4)
        if not toenrol:
            lines.append(texts.ENROL_NOTHING)
            return [Reply("\n".join(lines), buttons=[(texts.NO, "CANCEL")])]
        lines.append(texts.ENROL_CONFIRM.format(count=len(toenrol)))
        return [Reply("\n".join(lines), buttons=[(texts.YES_ENROL, f"ENROL_YES:{enrolment.token}"), (texts.NO, "CANCEL")])]

    async def enrol_confirm(self, sender: str, user: dict[str, Any], token: str) -> list[Reply]:
        """Enrols the list the teacher has just confirmed. A second tap finds nothing to enrol."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        enrolment = self.enrolment(sender)
        if not enrolment or enrolment.token != token or enrolment.expected <= 0:
            return [Reply(texts.ENROL_GONE, menu=self.menu(user))]
        # Taken out before the call, so that a double tap cannot enrol twice.
        del self.enrolments[sender]
        result = await self.moodle.enrol_students(sender, enrolment.courseid, "\n".join(enrolment.codes),
                                                  enrolment.expected)
        if not result.get("linked"):
            return [Reply(texts.ERROR)]
        if result.get("changed"):
            # Somebody changed the course meanwhile: show the list again, nobody is enrolled.
            self.enrolments[sender] = enrolment
            return await self.enrol_preview(sender, enrolment, texts.ENROL_CHANGED)
        course = result.get("coursename") or enrolment.course
        return [Reply(texts.ENROL_DONE.format(count=result.get("enrolled", 0), course=course), menu=self.menu(user))]

    async def attention(self, sender: str, user: dict[str, Any], courseid: int) -> list[Reply]:
        """Shows a teacher the students of one course who need attention, and why. Nothing is sent to them."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        data = await self.moodle.get_attention(sender, courseid, days=ATTENTION_DAYS)
        if not data.get("linked"):
            return [Reply(texts.not_linked(user.get("linkurl", ""), self.app_name))]

        course = data.get("coursename", "")
        total = int(data.get("total", 0))
        students = data.get("students", [])
        if not students:
            lines = [texts.ATTENTION_EMPTY.format(course=course, total=total)]
        else:
            lines = [texts.ATTENTION_HEADER.format(course=course, count=len(students), total=total)]
            for student in students[:MAX_STUDENTS]:
                lines.append(texts.ATTENTION_LINE.format(
                    student=self.student_label(student),
                    reasons="; ".join(self.reasons(student)),
                ))
            if len(students) > MAX_STUDENTS:
                lines.append(texts.ATTENTION_MORE.format(count=len(students) - MAX_STUDENTS))
            lines += ["", texts.ATTENTION_NOTE]
        if not data.get("lastaccessavailable", True):
            lines.append(texts.ATTENTION_HIDDEN)
        return [Reply("\n".join(lines), menu=self.menu(user))]

    def reasons(self, student: dict[str, Any]) -> list[str]:
        """The warning signs of one student in words, in the order Moodle gave them."""
        words: list[str] = []
        for signal in student.get("signals", []):
            if signal == "never":
                words.append(texts.REASON_NEVER)
            elif signal == "inactive":
                words.append(texts.REASON_INACTIVE.format(days=student.get("dayssince", 0)))
            elif signal == "missing":
                words.append(texts.REASON_MISSING.format(count=student.get("missing", 0)))
            elif signal == "notattempted":
                words.append(texts.REASON_NOTATTEMPTED.format(count=student.get("notattempted", 0)))
            elif signal == "lowquiz":
                words.append(texts.REASON_LOWQUIZ.format(percent=self.number(student.get("quizaverage", 0))))
            elif signal == "weaktopic":
                topics = sorted(student.get("weaktopics", []), key=lambda topic: (float(topic["percent"]), topic["name"]))
                words.append(texts.REASON_WEAKTOPIC.format(topics=", ".join(
                    texts.QUIZ_WEAK_TOPIC.format(name=topic["name"], percent=self.number(topic["percent"]))
                    for topic in topics
                )))
        return words

    async def inactive(self, sender: str, user: dict[str, Any], courseid: int) -> list[Reply]:
        """Shows a teacher the inactive students of one course. Nothing is sent to the students."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        data = await self.moodle.get_inactive_students(sender, courseid, days=INACTIVE_DAYS)
        if not data.get("linked"):
            return [Reply(texts.not_linked(user.get("linkurl", ""), self.app_name))]
        if not data.get("lastaccessavailable", True):
            return [Reply(texts.INACTIVE_HIDDEN, menu=self.menu(user))]

        course = data.get("coursename", "")
        days = data.get("days", INACTIVE_DAYS)
        students = [student for student in data.get("students", []) if student.get("inactive")]
        if not students:
            return [Reply(texts.INACTIVE_EMPTY.format(course=course, days=days), menu=self.menu(user))]

        with_hours = bool(data.get("timeavailable"))
        lines = [texts.INACTIVE_HEADER.format(course=course, count=len(students), days=days)]
        for student in students[:MAX_STUDENTS]:
            dayssince = int(student.get("dayssince", -1))
            template = texts.INACTIVE_LINE if with_hours else texts.INACTIVE_LINE_NO_HOURS
            lines.append(template.format(
                student=self.student_label(student),
                last=texts.INACTIVE_NEVER if dayssince < 0 else texts.INACTIVE_DAYS_AGO.format(days=dayssince),
                hours=f"{max(0, int(student.get('minutes', 0))) / 60:.1f}",
                missing=student.get("missing", 0),
            ))
        if len(students) > MAX_STUDENTS:
            lines.append(texts.INACTIVE_MORE.format(count=len(students) - MAX_STUDENTS))
        if with_hours:
            lines += ["", texts.INACTIVE_HOURS_NOTE]
        return [Reply("\n".join(lines), menu=self.menu(user))]

    async def choose_quiz(self, sender: str, user: dict[str, Any], courseid: int) -> list[Reply]:
        """Lets a teacher pick a quiz of a course. Only quizzes that students have finished are offered."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        courses = (await self.moodle.get_courses(sender)).get("courses", [])
        course = next((row for row in courses if int(row["id"]) == courseid), None)
        if not course:
            return [Reply(texts.COURSE_GONE, menu=self.menu(user))]

        quizzes = [quiz for quiz in course.get("quizzes", []) if int(quiz.get("finished", 0)) > 0]
        if not quizzes:
            return [Reply(texts.QUIZ_NONE.format(course=course["fullname"]), menu=self.menu(user))]
        if len(quizzes) == 1:
            return await self.quiz_results(sender, user, int(quizzes[0]["cmid"]))

        lines = [texts.QUIZ_PICK_HEADER.format(course=course["fullname"])]
        choices: list[tuple[str, str]] = []
        for number, quiz in enumerate(quizzes[:MAX_CHOICES], start=1):
            lines.append(texts.QUIZ_PICK_LINE.format(n=number, name=quiz["name"], finished=quiz["finished"]))
            choices.append((f"{number}. {quiz['name']}", f"QUIZ_SHOW:{quiz['cmid']}"))
        lines += ["", texts.QUIZ_PICK]
        return [Reply("\n".join(lines), choices + [(texts.NO, "CANCEL")])]

    async def quiz_results(self, sender: str, user: dict[str, Any], cmid: int) -> list[Reply]:
        """Shows a teacher the results of one quiz by topic. Nothing is sent to the students."""
        if not user.get("isteacher"):
            return [Reply(texts.NO_PERMISSION, menu=self.menu(user))]
        data = await self.moodle.get_quiz_topic_results(sender, cmid)
        if not data.get("linked"):
            return [Reply(texts.not_linked(user.get("linkurl", ""), self.app_name))]

        names = {"quiz": data.get("quizname", ""), "course": data.get("coursename", "")}
        students = data.get("students", [])
        if not students:
            return [Reply(texts.QUIZ_NO_ATTEMPTS.format(**names), menu=self.menu(user))]

        lines = [texts.QUIZ_HEADER.format(attempted=len(students), notattempted=data.get("notattempted", 0), **names)]

        topics = sorted(data.get("topics", []), key=lambda topic: (float(topic["average"]), topic["name"]))
        if topics:
            lines += ["", texts.QUIZ_TOPICS_HEADER]
            lines += [texts.QUIZ_TOPIC_LINE.format(name=topic["name"], average=self.number(topic["average"]))
                      for topic in topics]

        # A topic counts as weak only when it has marked questions: an essay that waits for a mark is not weak.
        weak: list[tuple[dict[str, Any], list[dict[str, Any]]]] = []
        for student in students:
            low = [topic for topic in student.get("topics", [])
                   if float(topic.get("maxmark", 0)) > 0 and float(topic["percent"]) < self.weak_topic_below]
            if low:
                weak.append((student, sorted(low, key=lambda topic: (float(topic["percent"]), topic["name"]))))
        weak.sort(key=lambda pair: (float(pair[0]["percent"]), str(pair[0].get("fullname", ""))))

        threshold = self.number(self.weak_topic_below)
        lines.append("")
        if not weak:
            lines.append(texts.QUIZ_NO_WEAK.format(threshold=threshold))
        else:
            lines.append(texts.QUIZ_WEAK_HEADER.format(threshold=threshold))
            for student, low in weak[:MAX_STUDENTS]:
                lines.append(texts.QUIZ_WEAK_LINE.format(
                    student=self.student_label(student),
                    percent=self.number(student["percent"]),
                    estimate=f"{float(student['percent']) * self.exam_points / 100:.1f}",
                    points=self.number(self.exam_points),
                    topics=", ".join(texts.QUIZ_WEAK_TOPIC.format(name=topic["name"], percent=self.number(topic["percent"]))
                                     for topic in low),
                ))
            if len(weak) > MAX_STUDENTS:
                lines.append(texts.QUIZ_MORE.format(count=len(weak) - MAX_STUDENTS))
            lines += ["", texts.QUIZ_ESTIMATE_NOTE]
        if any(int(student.get("ungraded", 0)) > 0 for student in students):
            lines.append(texts.QUIZ_UNGRADED_NOTE)
        return [Reply("\n".join(lines), menu=self.menu(user))]

    @staticmethod
    def number(value: Any) -> str:
        """A number without a needless ".0": 70.0 becomes 70, 71.5 stays 71.5."""
        return f"{float(value):g}"

    @staticmethod
    def student_label(student: dict[str, Any]) -> str:
        """The student code and name, as teachers know the student."""
        return " ".join(part for part in (str(student.get("code", "")), str(student.get("fullname", ""))) if part)

    def menu(self, user: dict[str, Any]) -> list[tuple[str, str]]:
        """The main menu, two keys a row. Teachers get their reports first; their own work comes last."""
        if user.get("isteacher"):
            return [
                (texts.MENU_ATTENTION, "ATTENTION"),
                (texts.MENU_ENROL, "ENROL"),
                (texts.MENU_MISSING, "MISSING"),
                (texts.MENU_QUIZ, "QUIZ"),
                (texts.MENU_PLAN, "PLAN"),
                (texts.MENU_HELP, "HELP"),
            ]
        return [(texts.MENU_PLAN, "PLAN"), (texts.MENU_OVERDUE, "OVERDUE"), (texts.MENU_HELP, "HELP")]

    def menu_action(self, user: dict[str, Any], text: str) -> str:
        """The action of a menu key whose title the user sent, or an empty text."""
        title = (text or "").strip()
        return next((payload for name, payload in self.menu(user) if name == title), "")

    def help_text(self, user: dict[str, Any]) -> str:
        if user.get("isteacher"):
            return texts.HELP_TEACHER_HEADER + texts.HELP_TEACHER
        return texts.HELP_STUDENT

    def zone(self, name: str | None) -> ZoneInfo:
        for candidate in (name, self.default_timezone, "UTC"):
            if candidate:
                try:
                    return ZoneInfo(candidate)
                except (ZoneInfoNotFoundError, ValueError):
                    continue
        return ZoneInfo("UTC")

    def when(self, timestamp: int, zone: ZoneInfo) -> str:
        moment = datetime.fromtimestamp(int(timestamp), zone)
        today = datetime.fromtimestamp(self.clock(), zone).date()
        if moment.date() == today:
            day = texts.TODAY
        elif moment.date() == today + timedelta(days=1):
            day = texts.TOMORROW
        elif moment.date() == today - timedelta(days=1):
            day = texts.YESTERDAY
        else:
            day = f"{texts.WEEKDAYS[moment.weekday()]} {moment:%m/%d}"
        return f"{day} {moment:%H:%M}"

    def item_lines(self, items: list[dict[str, Any]], zone: ZoneInfo) -> list[str]:
        lines = []
        for item in items[:MAX_ITEMS]:
            course = f" ({item['coursename']})" if item.get("coursename") else ""
            lines.append(f"• {self.when(item['timedue'], zone)}: {item['name']}{course}")
            if item.get("url"):
                lines.append(f"  {item['url']}")
        if len(items) > MAX_ITEMS:
            lines.append(texts.MORE_ITEMS.format(count=len(items) - MAX_ITEMS))
        return lines
