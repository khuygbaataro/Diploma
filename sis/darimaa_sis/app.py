"""The web pages and the API of the demo student information system.

Pages (Mongolian, read only): the semesters, the classes of a semester, a weekly timetable and one
class with its students. API (JSON, for Moodle): the semesters and the classes of a semester, with a
Bearer token from the settings.

Run: uvicorn --factory darimaa_sis.app:create_app --host 127.0.0.1 --port 8200
"""

from __future__ import annotations

import hmac
from html import escape
from urllib.parse import quote

from fastapi import FastAPI, Header, HTTPException, Request
from fastapi.responses import HTMLResponse, JSONResponse

from . import __version__
from .config import Settings, clean_base_path
from .data import DAYS, Catalogue, SchoolClass, Semester

API_PREFIX = "/api/v1"


def create_app(settings: Settings | None = None, catalogue: Catalogue | None = None) -> FastAPI:
    settings = settings or Settings.load()
    catalogue = catalogue or Catalogue.from_file(settings.data_file)
    app = FastAPI(title="Darimaa SIS demo", version=__version__, docs_url=None, redoc_url=None, openapi_url=None)
    # Links in the pages start with this, so they work behind a proxy path such as /darimaa-sis/.
    base = escape(quote(clean_base_path(settings.base_path)))

    def page(title: str, body: str, back: tuple[str, str] | None = None) -> str:
        return render_page(base, title, body, back)

    def check_token(authorization: str | None) -> None:
        if not settings.api_token:
            raise HTTPException(503, "The API token is not set (SIS_API_TOKEN).")
        expected = f"Bearer {settings.api_token}"
        if not authorization or not hmac.compare_digest(authorization.encode(), expected.encode()):
            raise HTTPException(401, "Wrong or missing token.", headers={"WWW-Authenticate": "Bearer"})

    @app.get("/healthz")
    def healthz() -> dict:
        return {"ok": True}

    # API for Moodle.

    @app.get(f"{API_PREFIX}/semesters")
    def api_semesters(authorization: str | None = Header(default=None)) -> dict:
        check_token(authorization)
        return {"semesters": [semester_json(s) for s in catalogue.semesters]}

    @app.get(f"{API_PREFIX}/semesters/{{code}}/classes")
    def api_classes(code: str, authorization: str | None = Header(default=None)) -> dict:
        check_token(authorization)
        semester = catalogue.semester(code)
        if not semester:
            raise HTTPException(404, "No such semester.")
        return {"semester": semester_json(semester), "classes": [class_json(c) for c in catalogue.classes_of(code)]}

    @app.exception_handler(HTTPException)
    async def http_error(request: Request, exc: HTTPException):
        if request.url.path.startswith(API_PREFIX) or request.url.path == "/healthz":
            return JSONResponse({"error": exc.detail}, status_code=exc.status_code, headers=exc.headers)
        return HTMLResponse(page("Олдсонгүй", "<p>Ийм хуудас алга.</p>"), status_code=exc.status_code)

    # Pages.

    @app.get("/", response_class=HTMLResponse)
    def home() -> str:
        rows = "".join(
            f"<li><a href='{base}/semesters/{quote(s.code)}'>{escape(s.name)}</a>"
            f"{' <span class=tag>Одоогийн</span>' if s.current else ''}"
            f" <span class=muted>({escape(s.startdate)} – {escape(s.enddate)})</span></li>"
            for s in catalogue.semesters
        )
        return page("Улирлууд", f"<ul class=list>{rows}</ul>")

    @app.get("/semesters/{code}", response_class=HTMLResponse)
    def semester_page(code: str) -> str:
        semester = found(catalogue.semester(code))
        classes = catalogue.classes_of(code)
        rows = "".join(
            "<tr>"
            f"<td>{escape(c.subject.code)}</td>"
            f"<td><a href='{base}/classes/{quote(c.id)}'>{escape(c.subject.name)}</a></td>"
            f"<td>{escape(c.teacher.short_name)}</td>"
            f"<td>{escape(c.group)}</td>"
            f"<td>{lessons_text(c)}</td>"
            f"<td class=num>{len(c.students)}</td>"
            "</tr>"
            for c in classes
        )
        body = (
            f"<p><a href='{base}/semesters/{quote(code)}/schedule'>Долоо хоногийн хуваарь</a></p>"
            "<table><thead><tr><th>Код</th><th>Хичээл</th><th>Багш</th><th>Анги</th><th>Хуваарь</th>"
            f"<th>Оюутан</th></tr></thead><tbody>{rows}</tbody></table>"
        )
        return page(semester.name, body, back=(f"{base}/", "Улирлууд"))

    @app.get("/semesters/{code}/schedule", response_class=HTMLResponse)
    def schedule_page(code: str, group: str = "") -> str:
        semester = found(catalogue.semester(code))
        groups = catalogue.groups_of(code)
        classes = [c for c in catalogue.classes_of(code) if not group or c.group == group]
        links = " · ".join(
            f"<a href='{base}/semesters/{quote(code)}/schedule?group={quote(g)}'"
            f"{' class=current' if g == group else ''}>{escape(g)}</a>"
            for g in groups
        )
        everyone = f"<a href='{base}/semesters/{quote(code)}/schedule'{'' if group else ' class=current'}>Бүгд</a>"
        days = []
        for day, name in DAYS.items():
            lessons = sorted(
                ((lesson, c) for c in classes for lesson in c.schedule if lesson.day == day),
                key=lambda pair: (pair[0].start, pair[1].group),
            )
            if not lessons:
                continue
            items = "".join(
                f"<li><b>{escape(lesson.start)}–{escape(lesson.end)}</b> "
                f"<a href='{base}/classes/{quote(c.id)}'>{escape(c.subject.name)}</a> "
                f"<span class=muted>{escape(c.group)} · {escape(c.teacher.short_name)}"
                f"{' · ' + escape(lesson.room) if lesson.room else ''}</span></li>"
                for lesson, c in lessons
            )
            days.append(f"<h3>{escape(name)}</h3><ul class=list>{items}</ul>")
        body = f"<p>Анги: {everyone} · {links}</p>" + ("".join(days) or "<p>Хичээл алга.</p>")
        return page(f"Хуваарь — {semester.name}", body, back=(f"{base}/semesters/{quote(code)}", semester.name))

    @app.get("/classes/{class_id}", response_class=HTMLResponse)
    def class_page(class_id: str) -> str:
        cls = found(catalogue.class_by_id(class_id))
        semester = catalogue.semester(cls.semester)
        students = "".join(
            f"<tr><td class=num>{n}</td><td>{escape(s.code)}</td><td>{escape(s.lastname)}</td>"
            f"<td>{escape(s.firstname)}</td></tr>"
            for n, s in enumerate(cls.students, start=1)
        )
        body = (
            "<dl>"
            f"<dt>Хичээл</dt><dd>{escape(cls.subject.code)} {escape(cls.subject.name)}"
            f" ({cls.subject.credits} кредит)</dd>"
            f"<dt>Багш</dt><dd>{escape(cls.teacher.lastname)} {escape(cls.teacher.firstname)}"
            f" <span class=muted>({escape(cls.teacher.code)})</span></dd>"
            f"<dt>Анги</dt><dd>{escape(cls.group)}</dd>"
            f"<dt>Хуваарь</dt><dd>{lessons_text(cls)}</dd>"
            "</dl>"
            f"<h3>Оюутнууд ({len(cls.students)})</h3>"
            "<table><thead><tr><th>№</th><th>Код</th><th>Овог</th><th>Нэр</th></tr></thead>"
            f"<tbody>{students}</tbody></table>"
        )
        return page(f"{cls.subject.name} — {cls.group}", body, back=(f"{base}/semesters/{quote(cls.semester)}", semester.name))

    return app


def found(item):
    if item is None:
        raise HTTPException(404, "Not found.")
    return item


def semester_json(semester: Semester) -> dict:
    return {
        "code": semester.code,
        "name": semester.name,
        "startdate": semester.startdate,
        "enddate": semester.enddate,
        "current": semester.current,
    }


def class_json(cls: SchoolClass) -> dict:
    return {
        "id": cls.id,
        "subject": {"code": cls.subject.code, "name": cls.subject.name, "credits": cls.subject.credits},
        "teacher": {"code": cls.teacher.code, "lastname": cls.teacher.lastname, "firstname": cls.teacher.firstname},
        "group": cls.group,
        "schedule": [{"day": l.day, "start": l.start, "end": l.end, "room": l.room} for l in cls.schedule],
        "students": [{"code": s.code, "lastname": s.lastname, "firstname": s.firstname} for s in cls.students],
    }


def lessons_text(cls: SchoolClass) -> str:
    return "<br>".join(
        f"{escape(l.day_name)} {escape(l.start)}–{escape(l.end)}{' · ' + escape(l.room) if l.room else ''}"
        for l in cls.schedule
    ) or "—"


STYLE = """
body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;color:#1f2933;background:#f5f7fa}
header{background:#1d4e89;color:#fff;padding:14px 24px}header a{color:#fff;text-decoration:none;font-weight:600}
main{max-width:960px;margin:0 auto;padding:16px 24px 40px}
.demo{background:#fff4d6;border:1px solid #f0d58a;padding:8px 12px;border-radius:6px;font-size:14px}
table{border-collapse:collapse;width:100%;background:#fff}th,td{border-bottom:1px solid #e4e7eb;padding:8px;text-align:left;vertical-align:top}
th{background:#eef2f7;font-weight:600}.num{text-align:right}.muted{color:#616e7c}
.tag{background:#e3f2e1;color:#256029;border-radius:4px;padding:1px 6px;font-size:13px}
.list{line-height:1.9}a{color:#1d4e89}a.current{font-weight:700;text-decoration:none;color:#1f2933}
dt{font-weight:600;margin-top:8px}dd{margin:2px 0 0 0}
"""


def render_page(base: str, title: str, body: str, back: tuple[str, str] | None = None) -> str:
    crumb = f"<p><a href='{back[0]}'>← {escape(back[1])}</a></p>" if back else ""
    return (
        "<!DOCTYPE html><html lang=mn><head><meta charset=utf-8>"
        "<meta name=viewport content='width=device-width,initial-scale=1'>"
        "<meta name=robots content='noindex,nofollow'>"
        f"<title>{escape(title)} · Оюутны веб (демо)</title><style>{STYLE}</style></head><body>"
        f"<header><a href='{base}/'>Оюутны веб (демо)</a></header><main>"
        "<p class=demo>Энэ бол туршилтын сайт. Бүх нэр, анги, хуваарь зохиомол.</p>"
        f"{crumb}<h1>{escape(title)}</h1>{body}</main></body></html>"
    )
