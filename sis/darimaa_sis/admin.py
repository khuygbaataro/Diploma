"""The admin pages: log in, then add, change and delete semesters, subjects, teachers, students and
classes. Every change is checked and saved at once (see Store).

One account, from the settings (SIS_ADMIN_USERNAME and SIS_ADMIN_PASSWORD). Without a password the
admin pages are closed. The login is kept in a signed cookie for 8 hours; every form carries a token
tied to that cookie, so another site cannot send a form in the admin's name. Ten wrong passwords from
one address lock that address out for 15 minutes.
"""

from __future__ import annotations

import base64
import csv
import hashlib
import hmac
import io
import json
import re
import time
from datetime import date
from html import escape
from typing import Callable
from urllib.parse import parse_qs, quote

from fastapi import FastAPI, HTTPException, Request
from fastapi.responses import HTMLResponse, RedirectResponse, Response

from .config import Settings, clean_base_path
from .data import CODE, DAYS, TIME, DataError
from . import planner
from .store import Store
from .ui import Admin, card

COOKIE = "sis_session"
SESSION_SECONDS = 8 * 3600
MAX_FAILURES = 10
FAILURE_WINDOW = 15 * 60
MAX_BODY = 200_000
MAX_TEXT = 200

NOTICES = {"saved": "Хадгаллаа.", "deleted": "Устгалаа.", "in": "Нэвтэрлээ."}

# The simple lists: (key, label, kind, help). The code is the key and cannot be changed later.
ENTITIES: dict[str, dict] = {
    "majors": {
        "title": "Мэргэжил, төлөвлөгөө",
        "one": "мэргэжил",
        "fields": [
            ("code", "Мэргэжлийн код", "code", "Оюутны кодын мэргэжлийн хэсэг, жишээ нь 09 (B270910001)."),
            ("name", "Нэр", "text", ""),
            ("short", "Товчлол", "optional", "Ангийн нэрэнд орно, жишээ нь ПХ (ПХ27-1)."),
            ("department", "Тэнхим", "optional", ""),
            ("school", "Сургууль", "optional", ""),
            ("plan", "Сургалтын төлөвлөгөө", "plan",
             "Мөр бүрт нэг улирал: «1A: S.MTM131, S.PHM101». Хичээлүүд «Хичээлүүд» хэсэгт бүртгэлтэй байна."),
        ],
    },
    "semesters": {
        "title": "Улирлууд",
        "one": "улирал",
        "fields": [
            ("code", "Код", "code", "Жишээ нь 2026-1. Moodle-д улирлын ангиллын ID болно."),
            ("name", "Нэр", "text", ""),
            ("startdate", "Эхлэх огноо", "date", ""),
            ("enddate", "Дуусах огноо", "date", ""),
            ("current", "Одоогийн улирал", "bool", "Moodle энэ улирлыг түрүүлж санал болгоно."),
        ],
    },
    "subjects": {
        "title": "Хичээлүүд",
        "one": "хичээл",
        "fields": [
            ("code", "Хичээлийн код", "code", "Жишээ нь F.CSM203."),
            ("name", "Нэр", "text", ""),
            ("credits", "Кредит", "int", ""),
        ],
    },
    "teachers": {
        "title": "Багш нар",
        "one": "багш",
        "fields": [
            ("code", "Багшийн код", "code",
             "Тэнхимийн угтвартай, жишээ нь F.CS01. Moodle-д багшийн кодын талбартай таарна (анхдагчаар нэвтрэх нэр)."),
            ("lastname", "Овог", "text", ""),
            ("firstname", "Нэр", "text", ""),
        ],
    },
    "students": {
        "title": "Оюутнууд",
        "one": "оюутан",
        "fields": [
            ("code", "Оюутны код", "code",
             "Жишээ нь B270910001: B, он (27), мэргэжил (09), анги (10), дугаар (001). "
             "Moodle-д оюутны кодын талбартай таарна (анхдагчаар нэвтрэх нэр)."),
            ("lastname", "Овог", "text", ""),
            ("firstname", "Нэр", "text", ""),
            ("major", "Мэргэжил", "major", ""),
            ("group", "Анги (бүлэг)", "optional", "Жишээ нь ПХ27-1. Хоосон бол мэргэжлийн товчлол ба оноор (ПХ27)."),
        ],
    },
}

# Which key of a class points to an item of each list.
CLASS_LINK = {"semesters": "semester", "subjects": "subject", "teachers": "teacher", "students": "students"}

DAY_NUMBERS = {name.lower(): number for number, name in DAYS.items()}
LESSON = re.compile(r"^(\S+)\s+(\d{1,2}:\d{2})\s*[-–—]\s*(\d{1,2}:\d{2})\s*(.*)$")


class Auth:
    """The admin account, the signed login cookie and the lock-out after wrong passwords."""

    def __init__(self, settings: Settings) -> None:
        self.username = settings.admin_username
        self.password = settings.admin_password
        secret = settings.secret_key or hashlib.sha256(
            f"darimaa-sis|{settings.admin_password}|{settings.api_token}".encode()
        ).hexdigest()
        self._key = secret.encode()
        self._failures: dict[str, list[float]] = {}

    @property
    def enabled(self) -> bool:
        return bool(self.password)

    def check(self, username: str, password: str) -> bool:
        if not self.enabled:
            return False
        same_user = hmac.compare_digest(username.encode(), self.username.encode())
        same_password = hmac.compare_digest(password.encode(), self.password.encode())
        return same_user and same_password

    def make_cookie(self, now: float | None = None) -> str:
        expires = int((time.time() if now is None else now) + SESSION_SECONDS)
        body = base64.urlsafe_b64encode(json.dumps({"u": self.username, "e": expires}).encode()).decode().rstrip("=")
        return f"{body}.{self._sign(body)}"

    def valid(self, cookie: str, now: float | None = None) -> bool:
        if not self.enabled or cookie.count(".") != 1:
            return False
        body, signature = cookie.split(".")
        if not hmac.compare_digest(signature, self._sign(body)):
            return False
        try:
            data = json.loads(base64.urlsafe_b64decode(body + "=" * (-len(body) % 4)))
        except ValueError:
            return False
        return data.get("u") == self.username and int(data.get("e", 0)) > (time.time() if now is None else now)

    def csrf(self, cookie: str) -> str:
        return self._sign(f"csrf|{cookie}")[:32]

    def blocked(self, address: str) -> bool:
        now = time.time()
        recent = [t for t in self._failures.get(address, []) if now - t < FAILURE_WINDOW]
        self._failures[address] = recent
        return len(recent) >= MAX_FAILURES

    def failed(self, address: str) -> None:
        self._failures.setdefault(address, []).append(time.time())

    def succeeded(self, address: str) -> None:
        self._failures.pop(address, None)

    def _sign(self, text: str) -> str:
        return hmac.new(self._key, text.encode(), hashlib.sha256).hexdigest()


# Reading the forms.


def parse_schedule(text: str) -> tuple[list[dict], list[str]]:
    """Reads one lesson per line, such as "Даваа 08:00-09:30 301" or "1 8:00-9:30 Лаб 2"."""
    lessons: list[dict] = []
    errors: list[str] = []
    for number, line in enumerate(text.splitlines(), start=1):
        line = line.strip()
        if not line:
            continue
        match = LESSON.match(line)
        day = None
        start = end = ""
        if match:
            token = match.group(1).lower()
            day = int(token) if token.isdigit() and int(token) in DAYS else DAY_NUMBERS.get(token)
            start, end = match.group(2).zfill(5), match.group(3).zfill(5)
        if not match or day is None or not TIME.match(start) or not TIME.match(end) or end <= start:
            errors.append(f"Хуваарийн {number}-р мөр буруу: «{line}»")
            continue
        lessons.append({"day": day, "start": start, "end": end, "room": match.group(4).strip()[:50]})
    return lessons, errors


def parse_plan(text: str, known: set[str]) -> tuple[list[dict], list[str]]:
    """Reads one term per line, such as "1A: S.MTM131, S.PHM101"."""
    plan: list[dict] = []
    errors: list[str] = []
    labels: set[str] = set()
    for number, line in enumerate(text.splitlines(), start=1):
        line = line.strip()
        if not line:
            continue
        label, _sep, rest = line.partition(":")
        label = label.strip()
        codes = [c for c in re.split(r"[\s,;]+", rest) if c]
        unknown = [c for c in codes if c not in known]
        if not _sep or not label or len(label) > 10 or label in labels:
            errors.append(f"Төлөвлөгөөний {number}-р мөр буруу: «{line}»")
        elif unknown:
            errors.append(f"{label}: ийм хичээл алга: {', '.join(unknown)}")
        else:
            labels.add(label)
            plan.append({"label": label, "subjects": list(dict.fromkeys(codes))})
    return plan, errors


def plan_text(plan: list[dict]) -> str:
    return "\n".join(f"{term.get('label', '')}: {', '.join(term.get('subjects', []))}" for term in plan)


def schedule_text(lessons: list[dict]) -> str:
    return "\n".join(
        f"{DAYS.get(l.get('day'), l.get('day'))} {l.get('start')}-{l.get('end')} {l.get('room', '')}".rstrip()
        for l in lessons
    )


def parse_codes(text: str, known: list[str]) -> tuple[list[str], list[str]]:
    """Reads student codes, one per line or separated by commas or spaces, without regard to capitals.

    Returns the known codes as they are written in the data, without repeats, and the unknown ones.
    """
    by_lower = {code.lower(): code for code in known}
    codes: list[str] = []
    unknown: list[str] = []
    for token in re.split(r"[\s,;]+", text):
        if not token:
            continue
        code = by_lower.get(token.lower())
        if code is None:
            unknown.append(token)
        elif code not in codes:
            codes.append(code)
    return codes, unknown


def check_fields(fields: list[tuple], form: dict[str, str], taken: set[str], editing: str | None) -> tuple[dict, dict]:
    """Checks the fields of a simple list. Returns the values and the errors, by key."""
    values: dict = {}
    errors: dict[str, str] = {}
    for key, _label, kind, _help in fields:
        raw = form.get(key, "").strip()
        if kind == "bool":
            values[key] = key in form
            continue
        if key == "code" and editing is not None:
            values[key] = editing
            continue
        values[key] = raw
        if kind in ("plan", "major"):
            continue
        if kind == "optional":
            if len(raw) > MAX_TEXT:
                errors[key] = f"{MAX_TEXT} тэмдэгтээс урт байж болохгүй."
            continue
        if not raw:
            errors[key] = "Заавал бөглөнө."
        elif kind == "code" and not CODE.match(raw):
            errors[key] = "Зөвхөн латин үсэг, тоо, «.», «_», «-» байна (100 хүртэл тэмдэгт)."
        elif kind == "code" and raw.lower() in taken:
            errors[key] = "Ийм код аль хэдийн байна."
        elif kind == "date":
            try:
                date.fromisoformat(raw)
            except ValueError:
                errors[key] = "Огноо буруу байна (ЖЖЖЖ-СС-ӨӨ)."
        elif kind == "int":
            if not raw.isdigit() or int(raw) > 60:
                errors[key] = "0-ээс 60 хүртэл бүхэл тоо оруулна."
            else:
                values[key] = int(raw)
        elif len(raw) > MAX_TEXT:
            errors[key] = f"{MAX_TEXT} тэмдэгтээс урт байж болохгүй."
    if "startdate" in values and "enddate" in values and not errors.get("startdate") and not errors.get("enddate"):
        if values["enddate"] < values["startdate"]:
            errors["enddate"] = "Дуусах огноо эхлэх огнооноос өмнө байна."
    return values, errors


LATIN = dict(zip("абвгдеёжзийклмноөпрстуүфхцчшщъыьэюя",
                 ["a", "b", "v", "g", "d", "e", "yo", "j", "z", "i", "i", "k", "l", "m", "n", "o", "u", "p", "r", "s",
                  "t", "u", "u", "f", "h", "ts", "ch", "sh", "sh", "", "y", "i", "e", "yu", "ya"]))


def latin(text: str) -> str:
    """Mongolian Cyrillic in Latin letters, keeping capitals: ПХ27-1 -> PH27-1."""
    out = []
    for char in text:
        low = char.lower()
        if low in LATIN:
            letters = LATIN[low]
            out.append(letters[:1].upper() + letters[1:] if char != low else letters)
        else:
            out.append(char)
    return "".join(out)


def class_id_for(semester: str, subject: str, group: str, taken: set[str]) -> str:
    """Makes a free class id such as 2026-1-F.CSM203-PH26-1 from the semester, subject and group."""
    slug = re.sub(r"[^A-Za-z0-9._-]+", "-", latin(group)).strip("-")
    stem = "-".join(part for part in (semester, subject, slug) if part)[:90]
    candidate, number = stem, 1
    while candidate.lower() in taken or not CODE.match(candidate):
        number += 1
        candidate = f"{stem}-{number}"
    return candidate


# HTML pieces.


def field_html(name: str, label: str, kind: str, value, error: str = "", help_text: str = "",
               options: list[tuple[str, str]] | None = None, readonly: bool = False) -> str:
    error_html = f"<div class=error>{escape(error)}</div>" if error else ""
    help_html = f"<div class=muted>{escape(help_text)}</div>" if help_text else ""
    if kind == "bool":
        checked = " checked" if value else ""
        return (f"<label class=check><input type=checkbox name='{name}' value=1{checked}> {escape(label)}</label>"
                f"{help_html}{error_html}")
    control: str
    if kind == "select":
        choices = "".join(
            f"<option value='{escape(v)}'{' selected' if v == value else ''}>{escape(text)}</option>"
            for v, text in options or []
        )
        control = f"<select name='{name}' id='f-{name}'>{choices}</select>"
    elif kind == "textarea":
        control = f"<textarea name='{name}' id='f-{name}'>{escape(str(value or ''))}</textarea>"
    else:
        types = {"date": "date", "int": "number", "password": "password"}
        extra = " readonly" if readonly else ""
        control = (f"<input type={types.get(kind, 'text')} name='{name}' id='f-{name}' "
                   f"value='{escape(str(value if value is not None else ''))}'{extra}>")
    return f"<label for='f-{name}'>{escape(label)}</label>{control}{help_html}{error_html}"


# Moodle needs an email address for every account. The demo has none, so the addresses are made up
# on a domain that is reserved and never delivers mail, the same as Moodle's sync uses.
EMAIL_DOMAIN = "example.invalid"


def moodle_users_csv(catalogue) -> str:
    """Teachers, then students, in the columns of Moodle's Upload users page.

    The username is the code in small letters, as Moodle keeps usernames; the plugin finds people by
    username, without minding capitals. The idnumber keeps the code as it is.
    """
    out = io.StringIO()
    writer = csv.writer(out, lineterminator="\n")
    writer.writerow(["username", "firstname", "lastname", "email", "idnumber"])
    for person in list(catalogue.teachers) + list(catalogue.students):
        username = person.code.lower()
        writer.writerow([username, person.firstname, person.lastname, f"{username}@{EMAIL_DOMAIN}", person.code])
    return out.getvalue()


def cell_html(item: dict, key: str, kind: str) -> str:
    value = item.get(key, "")
    if kind == "bool":
        return "✓" if value else ""
    if kind == "plan":
        terms = value if isinstance(value, list) else []
        return f"{len(terms)} улирал, {sum(len(t.get('subjects', [])) for t in terms)} хичээл"
    return escape(str(value))


def add_admin_routes(app: FastAPI, store: Store, settings: Settings, base: str,
                     page: Callable[..., str]) -> None:
    """Adds the admin pages under /admin."""
    auth = Auth(settings)
    cookie_path = clean_base_path(settings.base_path) + "/"

    def html(content: str, status: int = 200) -> HTMLResponse:
        return HTMLResponse(content, status_code=status, headers={"Cache-Control": "no-store"})

    def go(path: str) -> RedirectResponse:
        return RedirectResponse(f"{base}{path}", status_code=303, headers={"Cache-Control": "no-store"})

    def session(request: Request) -> str | None:
        cookie = request.cookies.get(COOKIE, "")
        return cookie if cookie and auth.valid(cookie) else None

    def csrf_input(cookie: str) -> str:
        return f"<input type=hidden name=csrf value='{auth.csrf(cookie)}'>"

    def admin_page(request: Request, cookie: str, title: str, body: str,
                   back: tuple[str, str] | None = None, status: int = 200, active: str = "admin") -> HTMLResponse:
        logout = (f"<form method=post action='{base}/admin/logout'>{csrf_input(cookie)}"
                  "<button class=link>Гарах</button></form>")
        notice = NOTICES.get(request.query_params.get("done", ""))
        notice_html = f"<p class=ok>{escape(notice)}</p><br>" if notice else ""
        return html(page(title, notice_html + body, back, active, Admin(auth.username, logout)), status)

    async def read_form(request: Request) -> dict[str, str]:
        body = await request.body()
        if len(body) > MAX_BODY:
            raise HTTPException(413, "Too large.")
        parsed = parse_qs(body.decode("utf-8", "replace"), keep_blank_values=True)
        return {key: values[0] for key, values in parsed.items()}

    async def posted(request: Request) -> tuple[str, dict[str, str]] | Response:
        """The login and the form of a POST, or the answer to send when it may not go on."""
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        form = await read_form(request)
        if not hmac.compare_digest(form.get("csrf", ""), auth.csrf(cookie)):
            return html(page("Хуудасны хугацаа дууссан",
                             f"<p>Хуудсыг дахин нээгээд оролдоно уу.</p><p><a href='{base}/admin'>Удирдлага</a></p>"),
                        403)
        return cookie, form

    # Logging in and out.

    @app.get("/admin/login", response_class=HTMLResponse)
    def login_page(request: Request):
        if session(request):
            return go("/admin")
        return html(login_html())

    def login_html(error: str = "", username: str = "") -> str:
        if not auth.enabled:
            return page("Сургалтын алба", card("Удирдлага хаалттай", "<p>Серверийн <code>.env</code> файлд "
                                               "<code>SIS_ADMIN_PASSWORD</code>-ийг тохируулна уу.</p>"), active="login")
        error_html = f"<p class=error>{escape(error)}</p>" if error else ""
        form = (
            f"{error_html}<form method=post action='{base}/admin/login' class=edit>"
            + field_html("username", "Нэвтрэх нэр", "text", username)
            + field_html("password", "Нууц үг", "password", "")
            + "<p><button class=btn>Нэвтрэх</button></p></form>"
            "<p class=muted>Сургалтын албаны ажилтан нэвтэрч улирал, мэргэжил, хичээл, анги, багш, оюутныг засна.</p>"
        )
        return page("Сургалтын албанд нэвтрэх", f"<div class=row>{card('Нэвтрэх', form)}</div>", active="login")

    @app.post("/admin/login", response_class=HTMLResponse)
    async def login(request: Request):
        form = await read_form(request)
        address = request.client.host if request.client else "?"
        username = form.get("username", "").strip()
        if not auth.enabled:
            return html(login_html(), 403)
        if auth.blocked(address):
            return html(login_html("Хэт олон буруу оролдлого. 15 минутын дараа дахин оролдоно уу.", username), 429)
        if not auth.check(username, form.get("password", "")):
            auth.failed(address)
            return html(login_html("Нэвтрэх нэр эсвэл нууц үг буруу.", username), 401)
        auth.succeeded(address)
        response = go("/admin?done=in")
        response.set_cookie(COOKIE, auth.make_cookie(), max_age=SESSION_SECONDS, path=cookie_path,
                            httponly=True, samesite="lax", secure=settings.cookie_secure)
        return response

    @app.post("/admin/logout")
    async def logout(request: Request):
        result = await posted(request)
        if isinstance(result, Response):
            return result
        response = go("/")
        response.delete_cookie(COOKIE, path=cookie_path)
        return response

    # The start page.

    def chosen_semester(request: Request):
        catalogue = store.catalogue
        return catalogue.semester(request.query_params.get("semester", "")) or catalogue.current_semester()

    def semester_tabs(path: str, current: str) -> str:
        return "<div class=chips>" + "".join(
            f"<a href='{base}{path}?semester={quote(s.code)}'{' class=current' if s.code == current else ''}>"
            f"{escape(s.name)}</a>"
            for s in store.catalogue.semesters
        ) + "</div>"

    def moodle_button(code: str, label: str = "Moodle руу илгээх") -> str:
        if not settings.moodle_url:
            return ("<p class=muted>Товч гаргахын тулд серверийн <code>.env</code>-д <code>SIS_MOODLE_URL</code>-д "
                    "Moodle-ийн хаягийг бичнэ. Эсвэл Moodle-ийн <b>Site administration › Courses › Оюутны вебээс "
                    "хичээл үүсгэх</b> хуудсыг нээнэ.</p>")
        href = f"{settings.moodle_url}/local/darimaa/sis.php?semester={quote(code)}&action=check"
        return f"<a class='btn big-btn' href='{escape(href)}' target=_blank rel=noopener>{escape(label)} ↗</a>"

    @app.get("/admin", response_class=HTMLResponse)
    def dashboard(request: Request):
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        catalogue = store.catalogue
        semester = chosen_semester(request)
        if semester is None:
            body = card("Улирал алга", f"<p><a class=btn href='{base}/admin/semesters/new'>+ Улирал нэмэх</a></p>")
            return admin_page(request, cookie, "Сургалтын алба", body)
        rows = planner.rows(catalogue, semester.code)
        offered = [r for r in rows if r.groups]
        classes = catalogue.classes_of(semester.code)
        teachers = {c.teacher.code for c in classes}
        students = {s.code for c in classes for s in c.students}
        planned = sum(1 for r in offered if r.planned)
        code = quote(semester.code)
        steps = (
            "<div class=steps>"
            "<section class='card step'><div class=card-body><span class=step-no>1</span>"
            "<h3>Хичээл сонгох</h3>"
            f"<p class=muted>Сургалтын төлөвлөгөөнөөс энэ улиралд орох хичээлээ чагтлаад багшийг нь сонгоно.</p>"
            f"<p class=step-num><b>{planned}</b> / {len(offered)} хичээл сонгогдсон</p>"
            f"<a class='btn big-btn' href='{base}/admin/planner?semester={code}'>Хичээл сонгох</a></div></section>"
            "<section class='card step'><div class=card-body><span class=step-no>2</span>"
            "<h3>Анги, оюутан</h3>"
            "<p class=muted>Сонгосон хичээл бүрт ангиуд үүсэж, тухайн курсын оюутнууд автоматаар элсэнэ.</p>"
            f"<p class=step-num><b>{len(classes)}</b> анги · <b>{len(teachers)}</b> багш · <b>{len(students)}</b> оюутан</p>"
            f"<a class='btn light' href='{base}/admin/classes?semester={code}'>Ангиудыг харах</a></div></section>"
            "<section class='card step primary'><div class=card-body><span class=step-no>3</span>"
            "<h3>Moodle руу илгээх</h3>"
            "<p class=muted>Moodle-д урьдчилан харж баталгаажуулахад хичээл бүр «F.CSA316 - 26/27A (Ж.Алимаа)» "
            "нэртэй, «Намрын улирал» ангилалд үүсэж, багш, оюутан элсэнэ. Данс байхгүй хүнд данс үүснэ "
            "(Moodle-ийн «Дутуу дансыг үүсгэх» тохиргоо асаалттай бол).</p>"
            f"{moodle_button(semester.code)}</div></section>"
            "</div>"
        )
        counts = [("classes", "Анги", len(catalogue.classes)), ("majors", "Мэргэжил", len(catalogue.majors)),
                  ("subjects", "Хичээл", len(catalogue.subjects)), ("teachers", "Багш", len(catalogue.teachers)),
                  ("students", "Оюутан", len(catalogue.students)), ("semesters", "Улирал", len(catalogue.semesters))]
        tiles = "<div class=tiles>" + "".join(
            f"<a class=tile href='{base}/admin/{kind}'><small>{escape(label)}</small><b>{count}</b></a>"
            for kind, label, count in counts
        ) + "</div>"
        extra = (f"<p class=muted>Moodle-д дансыг гараар оруулах бол: <a href='{base}/admin/moodle-users.csv'>"
                 "дансны CSV татах</a> → Site administration › Users › Upload users.</p>")
        body = semester_tabs("/admin", semester.code) + steps + "<br>" + card("Бүртгэл", tiles + extra)
        return admin_page(request, cookie, "Сургалтын алба", body)

    def planner_page(request: Request, cookie: str, semester, chosen: dict[str, str] | None = None,
                     errors: list[str] | None = None, status: int = 200) -> HTMLResponse:
        catalogue = store.catalogue
        rows = planner.rows(catalogue, semester.code)
        teachers = sorted(catalogue.teachers, key=lambda p: p.code)
        params = request.query_params
        notice = ""
        if params.get("done") == "planned":
            numbers = [int(params.get(k, "0")) if params.get(k, "0").isdigit() else 0 for k in ("c", "u", "r")]
            notice = (f"<p class=ok>Хадгаллаа: {numbers[0]} анги нэмэгдэж, {numbers[1]} анги шинэчлэгдэж, "
                      f"{numbers[2]} анги хасагдлаа. Одоо Moodle руу илгээж болно.</p><br>")
        error_html = "".join(f"<p class=error>{escape(e)}</p>" for e in errors or [])

        def teacher_select(row) -> str:
            name = f"teacher:{row.subject.code}"
            current = (chosen or {}).get(row.subject.code)
            if current is None:
                current = row.teachers[0] if len(row.teachers) == 1 else ""
            if len(row.teachers) > 1:
                first = f"Одоогийн багш нар ({', '.join(row.teachers)})"
            else:
                first = "— Багш сонгох —"
            options = f"<option value=''{' selected' if not current else ''}>{escape(first)}</option>" + "".join(
                f"<option value='{escape(p.code)}'{' selected' if p.code == current else ''}>"
                f"{escape(p.code)} · {escape(p.short_name)}</option>"
                for p in teachers
            )
            return f"<select name='{escape(name)}' aria-label='Багш'>{options}</select>"

        cards = []
        for label in dict.fromkeys(r.label for r in rows):
            lines = []
            for row in (r for r in rows if r.label == label):
                on = row.subject.code in chosen if chosen is not None else row.planned
                disabled = not row.groups
                box = (f"<input type=checkbox name='on:{escape(row.subject.code)}' value=1"
                       f"{' checked' if on and not disabled else ''}{' disabled' if disabled else ''} "
                       f"aria-label='{escape(row.subject.name)}'>")
                groups = ", ".join(row.groups) or "<span class=muted>Энэ курст оюутан алга</span>"
                lines.append(
                    f"<tr class='{'off' if disabled else ''}'><td class=center>{box}</td>"
                    f"<td>{escape(row.subject.code)}</td><td>{escape(row.subject.name)}</td>"
                    f"<td class=num>{row.subject.credits}</td><td class=small>{escape(', '.join(row.terms))}</td>"
                    f"<td class=small>{groups if not row.groups else escape(groups)}</td>"
                    f"<td class=num>{row.students}</td>"
                    f"<td>{'' if disabled else teacher_select(row)}</td></tr>"
                )
            table = ("<div class=scroll><table class='table plan'><thead><tr>"
                     "<th class=center><input type=checkbox data-all aria-label='Бүгдийг сонгох'></th>"
                     "<th>Код</th><th>Хичээлийн нэр</th><th>Кр</th><th>Төлөвлөгөө</th><th>Анги</th><th>Оюутан</th>"
                     f"<th>Багш</th></tr></thead><tbody>{''.join(lines)}</tbody></table></div>")
            cards.append(card(f"{label} улирал", table))
        if not rows:
            cards.append(card("Хичээл алга", "<p>Энэ улирлын сургалтын төлөвлөгөөнд хичээл алга. "
                                           f"<a href='{base}/admin/majors'>Мэргэжил, төлөвлөгөө</a>-д нэмнэ үү.</p>"))
        form = (
            f"<form method=post action='{base}/admin/planner?semester={quote(semester.code)}'>{csrf_input(cookie)}"
            f"<div class=stack>{''.join(cards)}</div>"
            "<div class=savebar><span class=muted>Чагталсан хичээлийн анги бүрт тухайн курсын оюутнууд элсэнэ. "
            "Чагтыг авбал тэр хичээлийн ангиуд энэ улирлаас хасагдана (Moodle-оос хасагдахгүй).</span>"
            "<button class='btn big-btn'>Хадгалах</button></div></form>"
            "<script>document.querySelectorAll('input[data-all]').forEach(function(all){"
            "all.addEventListener('change',function(){all.closest('table')"
            ".querySelectorAll('input[name^=\"on:\"]:not(:disabled)').forEach(function(box){box.checked=all.checked;});});"
            "});</script>"
        )
        intro = (f"<p class=muted>{escape(semester.name)}: сургалтын төлөвлөгөөний "
                 f"{', '.join(dict.fromkeys(r.label for r in rows)) or '—'} улирлын хичээлүүд.</p>")
        body = (semester_tabs("/admin/planner", semester.code) + notice + error_html + intro + form
                + f"<br>{card('Дараа нь', moodle_button(semester.code))}")
        return admin_page(request, cookie, "Хичээл сонгох", body, back=(f"{base}/admin", "Сургалтын алба"),
                          status=status, active="admin-planner")

    @app.get("/admin/planner", response_class=HTMLResponse)
    def planner_get(request: Request):
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        semester = chosen_semester(request)
        if semester is None:
            return go("/admin")
        return planner_page(request, cookie, semester)

    @app.post("/admin/planner")
    async def planner_post(request: Request):
        result = await posted(request)
        if isinstance(result, Response):
            return result
        cookie, form = result
        semester = chosen_semester(request)
        if semester is None:
            return go("/admin")
        rows = planner.rows(store.catalogue, semester.code)
        chosen = {r.subject.code: form.get(f"teacher:{r.subject.code}", "").strip()
                  for r in rows if form.get(f"on:{r.subject.code}") and r.groups}
        outcome: list[planner.Result] = []

        def edit(raw: dict) -> None:
            done = planner.apply(raw, semester.code, rows, chosen,
                                 lambda subject, group, taken: class_id_for(semester.code, subject, group, taken))
            outcome.append(done)
            if done.errors:
                raise DataError("; ".join(done.errors))

        try:
            store.change(edit)
        except DataError as exc:
            errors = outcome[0].errors if outcome and outcome[0].errors else [str(exc)]
            return planner_page(request, cookie, semester, chosen, errors, status=400)
        done = outcome[0]
        return go(f"/admin/planner?semester={quote(semester.code)}&done=planned"
                  f"&c={done.created}&u={done.updated}&r={done.removed}")

    @app.get("/admin/moodle-users.csv")
    def moodle_users(request: Request):
        """Every teacher and student as a file for Moodle's Upload users page."""
        if not session(request):
            return go("/admin/login")
        return Response(moodle_users_csv(store.catalogue), media_type="text/csv; charset=utf-8", headers={
            "Content-Disposition": "attachment; filename=moodle-users.csv", "Cache-Control": "no-store"})

    # Classes.

    def class_options() -> dict[str, list[tuple[str, str]]]:
        catalogue = store.catalogue
        return {
            "semester": [(s.code, f"{s.name} ({s.code})") for s in catalogue.semesters],
            "subject": [(s.code, f"{s.code} — {s.name}") for s in sorted(catalogue.subjects, key=lambda s: s.code)],
            "teacher": [(p.code, f"{p.lastname} {p.firstname} ({p.code})")
                        for p in sorted(catalogue.teachers, key=lambda p: (p.lastname, p.firstname))],
        }

    def class_form(request: Request, cookie: str, title: str, action: str, values: dict, errors: dict,
                   editing: bool, status: int = 200) -> HTMLResponse:
        options = class_options()
        top = "".join(f"<p class=error>{escape(e)}</p>" for e in errors.get("_", []))
        body = (
            f"{top}<form method=post action='{base}{action}' class=edit>{csrf_input(cookie)}"
            + field_html("id", "Ангийн ID", "text", values.get("id", ""), errors.get("id", ""),
                         "Хоосон орхивол улирал, хичээл, ангийн нэрээс үүснэ." if not editing else
                         "ID-г өөрчлөх боломжгүй: Moodle бүлгийг үүгээр таньдаг.", readonly=editing)
            + field_html("semester", "Улирал", "select", values.get("semester", ""), errors.get("semester", ""),
                         options=options["semester"])
            + field_html("subject", "Хичээл", "select", values.get("subject", ""), errors.get("subject", ""),
                         options=options["subject"])
            + field_html("teacher", "Багш", "select", values.get("teacher", ""), errors.get("teacher", ""),
                         options=options["teacher"])
            + field_html("group", "Ангийн нэр (бүлэг)", "text", values.get("group", ""), errors.get("group", ""),
                         "Жишээ нь ПХ27-1. Moodle-д хичээл доторх бүлгийн нэр болно.")
            + field_html("schedule", "Хуваарь", "textarea", values.get("schedule", ""), errors.get("schedule", ""),
                         "Мөр бүрт нэг хичээл: «Даваа 08:00-09:30 301». Өдрийг тоогоор (1 = Даваа) бичиж болно.")
            + field_html("students", "Оюутны кодууд", "textarea", values.get("students", ""),
                         errors.get("students", ""), "Мөр бүрт нэг код, эсвэл таслалаар. Excel-ээс хуулж болно.")
            + f"<p><button class=btn>Хадгалах</button> <a href='{base}/admin/classes'>Болих</a></p></form>"
        )
        return admin_page(request, cookie, title, card(title, body), back=(f"{base}/admin/classes", "Ангиуд"),
                          status=status, active="admin-classes")

    def class_values(item: dict) -> dict:
        return {
            "id": item.get("id", ""),
            "semester": item.get("semester", ""),
            "subject": item.get("subject", ""),
            "teacher": item.get("teacher", ""),
            "group": item.get("group", ""),
            "schedule": schedule_text(item.get("schedule", [])),
            "students": "\n".join(item.get("students", [])),
        }

    def check_class(form: dict[str, str], editing: str | None) -> tuple[dict, dict, dict]:
        catalogue = store.catalogue
        values = {key: form.get(key, "").strip() for key in ("id", "semester", "subject", "teacher", "group")}
        values["schedule"] = form.get("schedule", "")
        values["students"] = form.get("students", "")
        errors: dict = {}
        taken = {c.id.lower() for c in catalogue.classes if c.id != editing}
        if editing is not None:
            values["id"] = editing
        elif values["id"] and not CODE.match(values["id"]):
            errors["id"] = "Зөвхөн латин үсэг, тоо, «.», «_», «-» байна."
        elif values["id"] and values["id"].lower() in taken:
            errors["id"] = "Ийм ID-тай анги аль хэдийн байна."
        if not catalogue.semester(values["semester"]):
            errors["semester"] = "Улирал сонгоно уу."
        if values["subject"] not in {s.code for s in catalogue.subjects}:
            errors["subject"] = "Хичээл сонгоно уу."
        if values["teacher"] not in {p.code for p in catalogue.teachers}:
            errors["teacher"] = "Багш сонгоно уу."
        if not values["group"]:
            errors["group"] = "Заавал бөглөнө."
        elif len(values["group"]) > 50:
            errors["group"] = "50 тэмдэгтээс урт байж болохгүй."
        lessons, lesson_errors = parse_schedule(values["schedule"])
        if lesson_errors:
            errors["schedule"] = " ".join(lesson_errors)
        codes, unknown = parse_codes(values["students"], [p.code for p in catalogue.students])
        if unknown:
            errors["students"] = "Ийм оюутан алга: " + ", ".join(unknown[:20]) + (" …" if len(unknown) > 20 else "")
        if not errors and editing is None and not values["id"]:
            values["id"] = class_id_for(values["semester"], values["subject"], values["group"], taken)
        record = {"id": values["id"], "semester": values["semester"], "subject": values["subject"],
                  "teacher": values["teacher"], "group": values["group"], "schedule": lessons, "students": codes}
        return values, errors, record

    @app.get("/admin/classes", response_class=HTMLResponse)
    def classes_list(request: Request, semester: str = ""):
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        catalogue = store.catalogue
        current = next((s.code for s in catalogue.semesters if s.current), catalogue.semesters[0].code
                       if catalogue.semesters else "")
        chosen = semester if catalogue.semester(semester) else current
        tabs = "".join(
            f"<a href='{base}/admin/classes?semester={quote(s.code)}'{' class=current' if s.code == chosen else ''}>"
            f"{escape(s.name)}</a>"
            for s in catalogue.semesters
        )
        rows = "".join(
            "<tr>"
            f"<td>{escape(c.id)}</td><td>{escape(c.subject.code)} {escape(c.subject.name)}</td>"
            f"<td>{escape(c.teacher.short_name)}</td><td>{escape(c.group)}</td><td class=num>{len(c.students)}</td>"
            f"<td><a href='{base}/admin/classes/{quote(c.id)}/edit'>Засах</a> · "
            f"<a href='{base}/admin/classes/{quote(c.id)}/delete'>Устгах</a></td>"
            "</tr>"
            for c in catalogue.classes_of(chosen)
        )
        add = f"<a class=btn href='{base}/admin/classes/new?semester={quote(chosen)}'>+ Анги нэмэх</a>"
        table = ("<div class=scroll><table class=table><thead><tr><th>ID</th><th>Хичээл</th><th>Багш</th><th>Анги</th>"
                 "<th>Оюутан</th><th></th></tr></thead>"
                 f"<tbody>{rows or '<tr><td colspan=6>Энэ улиралд анги алга.</td></tr>'}</tbody></table></div>")
        body = f"<div class=chips>{tabs}</div>" + card("Ангиуд", table, add)
        return admin_page(request, cookie, "Ангиуд", body, back=(f"{base}/admin", "Сургалтын алба"),
                          active="admin-classes")

    @app.get("/admin/classes/new", response_class=HTMLResponse)
    def class_new_page(request: Request, semester: str = ""):
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        catalogue = store.catalogue
        if not catalogue.semesters or not catalogue.subjects or not catalogue.teachers:
            body = card("Анги нэмэх", "<p>Эхлээд дор хаяж нэг улирал, хичээл, багш нэмнэ үү.</p>")
            return admin_page(request, cookie, "Анги нэмэх", body, back=(f"{base}/admin", "Сургалтын алба"),
                              active="admin-classes")
        values = {"semester": semester if catalogue.semester(semester) else
                  next((s.code for s in catalogue.semesters if s.current), catalogue.semesters[0].code)}
        return class_form(request, cookie, "Анги нэмэх", "/admin/classes/new", values, {}, editing=False)

    @app.post("/admin/classes/new", response_class=HTMLResponse)
    async def class_new(request: Request):
        result = await posted(request)
        if isinstance(result, Response):
            return result
        cookie, form = result
        values, errors, record = check_class(form, None)
        if errors:
            return class_form(request, cookie, "Анги нэмэх", "/admin/classes/new", values, errors, False, 400)
        try:
            store.change(lambda raw: raw["classes"].append(record))
        except DataError as exc:
            return class_form(request, cookie, "Анги нэмэх", "/admin/classes/new", values,
                              {"_": [f"Хадгалж чадсангүй: {exc}"]}, False, 400)
        return go(f"/admin/classes?semester={quote(record['semester'])}&done=saved")

    def find_class(class_id: str) -> dict:
        item = next((c for c in store.raw["classes"] if c.get("id") == class_id), None)
        if item is None:
            raise HTTPException(404, "Not found.")
        return item

    @app.get("/admin/classes/{class_id}/edit", response_class=HTMLResponse)
    def class_edit_page(request: Request, class_id: str):
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        item = find_class(class_id)
        action = f"/admin/classes/{quote(class_id)}/edit"
        return class_form(request, cookie, f"Анги засах — {class_id}", action, class_values(item), {}, editing=True)

    @app.post("/admin/classes/{class_id}/edit", response_class=HTMLResponse)
    async def class_edit(request: Request, class_id: str):
        result = await posted(request)
        if isinstance(result, Response):
            return result
        cookie, form = result
        find_class(class_id)
        action = f"/admin/classes/{quote(class_id)}/edit"
        values, errors, record = check_class(form, class_id)
        if errors:
            return class_form(request, cookie, f"Анги засах — {class_id}", action, values, errors, True, 400)

        def edit(raw: dict) -> None:
            for item in raw["classes"]:
                if item.get("id") == class_id:
                    item.update(record)

        try:
            store.change(edit)
        except DataError as exc:
            return class_form(request, cookie, f"Анги засах — {class_id}", action, values,
                              {"_": [f"Хадгалж чадсангүй: {exc}"]}, True, 400)
        return go(f"/admin/classes?semester={quote(record['semester'])}&done=saved")

    @app.get("/admin/classes/{class_id}/delete", response_class=HTMLResponse)
    def class_delete_page(request: Request, class_id: str):
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        item = find_class(class_id)
        body = (
            f"<p><b>{escape(class_id)}</b> ангийг ({escape(item.get('group', ''))}, "
            f"{len(item.get('students', []))} оюутан) устгах уу?</p>"
            "<p class=muted>Moodle дахь хичээл, бүлэг, элсэлт хэвээр үлдэнэ.</p>"
            f"<form method=post action='{base}/admin/classes/{quote(class_id)}/delete'>{csrf_input(cookie)}"
            f"<button class='btn danger'>Тийм, устгах</button> <a href='{base}/admin/classes'>Болих</a></form>"
        )
        return admin_page(request, cookie, "Анги устгах", card("Анги устгах", body),
                          back=(f"{base}/admin/classes", "Ангиуд"), active="admin-classes")

    @app.post("/admin/classes/{class_id}/delete")
    async def class_delete(request: Request, class_id: str):
        result = await posted(request)
        if isinstance(result, Response):
            return result
        item = find_class(class_id)
        store.change(lambda raw: raw.__setitem__("classes", [c for c in raw["classes"] if c.get("id") != class_id]))
        return go(f"/admin/classes?semester={quote(item.get('semester', ''))}&done=deleted")

    # Semesters, subjects, teachers and students.

    def entity(kind: str) -> dict:
        info = ENTITIES.get(kind)
        if info is None:
            raise HTTPException(404, "Not found.")
        return info

    def find_item(kind: str, code: str) -> dict:
        item = next((i for i in store.raw.get(kind, []) if i.get("code") == code), None)
        if item is None:
            raise HTTPException(404, "Not found.")
        return item

    def users_of(kind: str, code: str) -> list[str]:
        """What uses an item: the ids of classes, or for a major the codes of its students."""
        if kind == "majors":
            return [s["code"] for s in store.raw["students"] if s.get("major") == code]
        link = CLASS_LINK[kind]
        if link == "students":
            return [c["id"] for c in store.raw["classes"] if code in c.get("students", [])]
        return [c["id"] for c in store.raw["classes"] if c.get(link) == code]

    def entity_form(request: Request, cookie: str, kind: str, values: dict, errors: dict, editing: str | None,
                    status: int = 200) -> HTMLResponse:
        info = entity(kind)
        action = f"/admin/{kind}/{quote(editing)}/edit" if editing else f"/admin/{kind}/new"
        title = f"{info['one'].capitalize()} засах — {editing}" if editing else f"{info['one'].capitalize()} нэмэх"
        top = "".join(f"<p class=error>{escape(e)}</p>" for e in errors.get("_", []))
        majors = [("", "—")] + [(m.code, f"{m.code} · {m.name}") for m in store.catalogue.majors]

        def one(key: str, label: str, kind_: str, help_text: str) -> str:
            value = values.get(key, False if kind_ == "bool" else "")
            if kind_ == "plan" and isinstance(value, list):
                value = plan_text(value)
            shown = {"plan": "textarea", "major": "select", "optional": "text"}.get(kind_, kind_)
            return field_html(key, label, shown, value, errors.get(key, ""),
                              help_text if not (key == "code" and editing) else "Кодыг өөрчлөх боломжгүй.",
                              options=majors if kind_ == "major" else None,
                              readonly=key == "code" and editing is not None)

        fields = "".join(one(*field) for field in info["fields"])
        body = (f"{top}<form method=post action='{base}{action}' class=edit>{csrf_input(cookie)}{fields}"
                f"<p><button class=btn>Хадгалах</button> <a href='{base}/admin/{kind}'>Болих</a></p></form>")
        return admin_page(request, cookie, title, card(title, body), back=(f"{base}/admin/{kind}", info["title"]),
                          status=status, active=f"admin-{kind}")

    @app.get("/admin/{kind}", response_class=HTMLResponse)
    def entity_list(request: Request, kind: str):
        info = entity(kind)
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        fields = info["fields"]
        head = "".join(f"<th>{escape(label)}</th>" for _key, label, _kind, _help in fields)
        rows = []
        for item in sorted(store.raw.get(kind, []), key=lambda i: str(i.get("code", "")).lower()):
            cells = "".join(f"<td>{cell_html(item, key, kind_)}</td>" for key, _label, kind_, _help in fields)
            code = quote(str(item.get("code", "")))
            rows.append(f"<tr>{cells}<td><a href='{base}/admin/{kind}/{code}/edit'>Засах</a> · "
                        f"<a href='{base}/admin/{kind}/{code}/delete'>Устгах</a></td></tr>")
        add = f"<a class=btn href='{base}/admin/{kind}/new'>+ {escape(info['one'].capitalize())} нэмэх</a>"
        table = (f"<div class=scroll><table class=table><thead><tr>{head}<th></th></tr></thead>"
                 f"<tbody>{''.join(rows)}</tbody></table></div>")
        return admin_page(request, cookie, info["title"], card(f"{info['title']} ({len(rows)})", table, add),
                          back=(f"{base}/admin", "Сургалтын алба"), active=f"admin-{kind}")

    @app.get("/admin/{kind}/new", response_class=HTMLResponse)
    def entity_new_page(request: Request, kind: str):
        entity(kind)
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        return entity_form(request, cookie, kind, {}, {}, None)

    def save_entity(kind: str, values: dict, editing: str | None) -> None:
        record = {key: values[key] for key, _label, _kind, _help in ENTITIES[kind]["fields"]}

        def edit(raw: dict) -> None:
            items = raw.setdefault(kind, [])
            if editing is None:
                items.append(record)
            else:
                next(i for i in items if i.get("code") == editing).update(record)
            if kind == "semesters" and record.get("current"):
                for other in items:
                    if other.get("code") != record["code"]:
                        other["current"] = False

        store.change(edit)

    async def entity_submit(request: Request, kind: str, editing: str | None):
        info = entity(kind)
        result = await posted(request)
        if isinstance(result, Response):
            return result
        cookie, form = result
        if editing is not None:
            find_item(kind, editing)
        taken = {str(i.get("code", "")).lower() for i in store.raw.get(kind, [])}
        values, errors = check_fields(info["fields"], form, taken, editing)
        if kind == "majors":
            plan, plan_errors = parse_plan(form.get("plan", ""), {s.code for s in store.catalogue.subjects})
            values["plan"] = plan if not plan_errors else form.get("plan", "")
            if plan_errors:
                errors["plan"] = " ".join(plan_errors)
        if kind == "students" and values.get("major") and not store.catalogue.major(values["major"]):
            errors["major"] = "Мэргэжил сонгоно уу."
        if errors:
            return entity_form(request, cookie, kind, values, errors, editing, 400)
        try:
            save_entity(kind, values, editing)
        except DataError as exc:
            return entity_form(request, cookie, kind, values, {"_": [f"Хадгалж чадсангүй: {exc}"]}, editing, 400)
        return go(f"/admin/{kind}?done=saved")

    @app.post("/admin/{kind}/new", response_class=HTMLResponse)
    async def entity_new(request: Request, kind: str):
        return await entity_submit(request, kind, None)

    @app.get("/admin/{kind}/{code}/edit", response_class=HTMLResponse)
    def entity_edit_page(request: Request, kind: str, code: str):
        entity(kind)
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        return entity_form(request, cookie, kind, find_item(kind, code), {}, code)

    @app.post("/admin/{kind}/{code}/edit", response_class=HTMLResponse)
    async def entity_edit(request: Request, kind: str, code: str):
        return await entity_submit(request, kind, code)

    @app.get("/admin/{kind}/{code}/delete", response_class=HTMLResponse)
    def entity_delete_page(request: Request, kind: str, code: str):
        info = entity(kind)
        cookie = session(request)
        if not cookie:
            return go("/admin/login")
        find_item(kind, code)
        used = users_of(kind, code)
        back = (f"{base}/admin/{kind}", info["title"])
        title = f"{info['one'].capitalize()} устгах"
        if used and kind != "students":
            what = "оюутан" if kind == "majors" else "анги"
            shown = ", ".join(used[:20]) + (" …" if len(used) > 20 else "")
            body = (f"<p><b>{escape(code)}</b>-г {len(used)} {what} ашиглаж байгаа тул устгах боломжгүй: "
                    f"{escape(shown)}.</p><p>Эхлээд тэдгээрийг засах эсвэл устгана уу.</p>")
            return admin_page(request, cookie, title, card(title, body), back=back, active=f"admin-{kind}")
        note = (f"<p class=muted>{len(used)} ангийн жагсаалтаас хасагдана. Moodle дахь элсэлт хэвээр үлдэнэ.</p>"
                if used else "")
        body = (
            f"<p><b>{escape(code)}</b> {escape(info['one'])}-г устгах уу?</p>{note}"
            f"<form method=post action='{base}/admin/{kind}/{quote(code)}/delete'>{csrf_input(cookie)}"
            f"<button class='btn danger'>Тийм, устгах</button> <a href='{base}/admin/{kind}'>Болих</a></form>"
        )
        return admin_page(request, cookie, title, card(title, body), back=back, active=f"admin-{kind}")

    @app.post("/admin/{kind}/{code}/delete")
    async def entity_delete(request: Request, kind: str, code: str):
        entity(kind)
        result = await posted(request)
        if isinstance(result, Response):
            return result
        find_item(kind, code)
        if users_of(kind, code) and kind != "students":
            return go(f"/admin/{kind}/{quote(code)}/delete")

        def edit(raw: dict) -> None:
            raw[kind] = [i for i in raw.get(kind, []) if i.get("code") != code]
            if kind == "students":
                for item in raw["classes"]:
                    item["students"] = [s for s in item.get("students", []) if s != code]

        store.change(edit)
        return go(f"/admin/{kind}?done=deleted")
