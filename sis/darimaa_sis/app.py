"""The web pages and the API of the demo student information system.

Pages (Mongolian, read only): the start page, the curriculum of each major, the classes and the
weekly timetable of a semester, one class, the students and the teachers. API (JSON, for Moodle):
the semesters and the classes of a semester, with a Bearer token from the settings. The admin pages
(admin.py) change the data.

Run: uvicorn --factory darimaa_sis.app:create_app --host 127.0.0.1 --port 8200
"""

from __future__ import annotations

import hmac
from html import escape
from urllib.parse import quote

from fastapi import FastAPI, Header, HTTPException, Request
from fastapi.responses import HTMLResponse, JSONResponse

from . import __version__
from .admin import add_admin_routes
from .config import Settings, clean_base_path
from .data import Catalogue, Person, SchoolClass, Semester
from .store import Store
from .ui import Admin, card, layout, roman, schedule_grid, today, week_of

API_PREFIX = "/api/v1"
MAX_RESULTS = 50


def create_app(settings: Settings | None = None, catalogue: Catalogue | None = None) -> FastAPI:
    settings = settings or Settings.load()
    if catalogue is not None:
        store = Store(catalogue.raw, settings.save_file)
    else:
        store = Store.from_file(settings.data_file, settings.save_file)
    app = FastAPI(title="Darimaa SIS demo", version=__version__, docs_url=None, redoc_url=None, openapi_url=None)
    # Links in the pages start with this, so they work behind a proxy path such as /darimaa-sis/.
    base = escape(quote(clean_base_path(settings.base_path)))

    def page(title: str, body: str, back: tuple[str, str] | None = None, active: str = "",
             admin: Admin | None = None) -> str:
        return layout(base, store.catalogue, title, body, active, back, admin)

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
        return {"semesters": [semester_json(s) for s in store.catalogue.semesters]}

    @app.get(f"{API_PREFIX}/semesters/{{code}}/classes")
    def api_classes(code: str, authorization: str | None = Header(default=None)) -> dict:
        check_token(authorization)
        catalogue = store.catalogue
        semester = catalogue.semester(code)
        if not semester:
            raise HTTPException(404, "No such semester.")
        return {"semester": semester_json(semester), "classes": [class_json(c) for c in catalogue.classes_of(code)]}

    @app.exception_handler(HTTPException)
    async def http_error(request: Request, exc: HTTPException):
        if request.url.path.startswith(API_PREFIX) or request.url.path == "/healthz":
            return JSONResponse({"error": exc.detail}, status_code=exc.status_code, headers=exc.headers)
        return HTMLResponse(page("Олдсонгүй", card("Олдсонгүй", "<p>Ийм хуудас алга.</p>")),
                            status_code=exc.status_code)

    # The admin pages, under /admin. Added before the public pages; their paths do not overlap.
    add_admin_routes(app, store, settings, base, page)

    # Pages.

    def chips(items: list[tuple[str, str, bool]]) -> str:
        """Links in a row, the chosen one marked: (href after base, label, chosen)."""
        return "<div class=chips>" + "".join(
            f"<a href='{base}{href}'{' class=current' if chosen else ''}>{escape(label)}</a>"
            for href, label, chosen in items
        ) + "</div>"

    def semester_chips(path: str, current: str) -> str:
        return chips([(path.format(code=quote(s.code)), s.name, s.code == current) for s in store.catalogue.semesters])

    def class_table(classes: list[SchoolClass], show_teacher: bool = True, compact: bool = False) -> str:
        if compact:
            rows = "".join(
                f"<tr><td>{escape(c.subject.code)}</td>"
                f"<td><a href='{base}/classes/{quote(c.id)}'>{escape(c.subject.name)}</a></td>"
                f"<td class=num>{c.subject.credits}</td>"
                f"<td><a href='{base}/teachers/{quote(c.teacher.code)}'>{escape(c.teacher.short_name)}</a></td></tr>"
                for c in classes
            )
            return ("<table class=table><thead><tr><th>Код</th><th>Хичээлийн нэр</th><th>Кр</th><th>Багш</th></tr>"
                    f"</thead><tbody>{rows or '<tr><td colspan=4>Хичээл алга.</td></tr>'}</tbody></table>")
        rows = "".join(
            "<tr>"
            f"<td>{escape(c.subject.code)}</td>"
            f"<td><a href='{base}/classes/{quote(c.id)}'>{escape(c.subject.name)}</a></td>"
            f"<td class=num>{c.subject.credits}</td>"
            + (f"<td><a href='{base}/teachers/{quote(c.teacher.code)}'>{escape(c.teacher.short_name)}</a></td>"
               if show_teacher else "")
            + f"<td>{escape(c.group)}</td><td>{lessons_text(c)}</td><td class=num>{len(c.students)}</td></tr>"
            for c in classes
        )
        head = ("<tr><th>Код</th><th>Хичээлийн нэр</th><th>Кр</th>" + ("<th>Багш</th>" if show_teacher else "")
                + "<th>Анги</th><th>Хуваарь</th><th>Оюутан</th></tr>")
        empty = f"<tr><td colspan={7 if show_teacher else 6}>Хичээл алга.</td></tr>"
        return f"<div class=scroll><table class=table><thead>{head}</thead><tbody>{rows or empty}</tbody></table></div>"

    def search_form(value: str = "") -> str:
        return (f"<form class=search method=get action='{base}/students'>"
                f"<input type=search name=q value='{escape(value)}' "
                "placeholder='Оюутны код эсвэл нэр, жишээ нь B270910001' aria-label='Оюутан хайх'>"
                "<button class=btn>Хайх</button></form>")

    @app.get("/", response_class=HTMLResponse)
    def home() -> str:
        catalogue = store.catalogue
        semester = catalogue.current_semester()
        week = week_of(semester, today())
        classes = catalogue.classes_of(semester.code) if semester else []
        stats = (
            "<div class=stats>"
            f"<div><small>Хичээл</small><span class=big>{len({c.subject.code for c in classes})}</span></div>"
            f"<div><small>Анги</small><span class=big>{len(classes)}</span></div>"
            f"<div><small>Багш</small><span class=big>{len({c.teacher.code for c in classes})}</span></div>"
            f"<div><small>Оюутан</small><span class=big>{len({s.code for c in classes for s in c.students})}</span></div>"
            "</div>"
        )
        summary = (
            f"<dl class=info><dt>Улирал</dt><dd>{escape(semester.name) if semester else '—'}</dd>"
            f"<dt>Хугацаа</dt><dd>{escape(semester.startdate) + ' – ' + escape(semester.enddate) if semester else '—'}</dd>"
            f"<dt>Долоо хоног</dt><dd>{roman(week) if week else '—'}</dd></dl><br>{stats}"
        )
        notices = (
            "<div class=notice><b>Туршилтын оюутны веб</b><small>Сургалтын алба · Мэдээлэл</small>"
            "<p>Энэ сайт Moodle-ийн «Teacher &amp; Student Assistant»-ийг туршихад зориулсан. Сургалтын алба "
            "улирлын хичээл, багш, ангийг энд оруулахад Moodle-д хичээл, бүлэг, элсэлт нэг товчоор үүснэ.</p></div>"
            "<div class=notice><b>Хичээлийн хуваарь</b><small>Сургалтын алба · Зар</small>"
            "<p>Улирлын ангиуд бүрдсэн. Ангийнхаа хуваарийг «Хичээлийн хуваарь» цэснээс, өөрийн хуваарийг "
            "оюутны кодоороо хайж харна уу.</p></div>"
        )
        semesters = "".join(
            f"<tr><td><a href='{base}/semesters/{quote(s.code)}'>{escape(s.name)}</a>"
            f"{' <span class=tag>Одоогийн</span>' if s.current else ''}</td>"
            f"<td>{escape(s.startdate)} – {escape(s.enddate)}</td>"
            f"<td class=num>{len(catalogue.classes_of(s.code))}</td></tr>"
            for s in catalogue.semesters
        )
        body = (
            "<div class=row>"
            + card("Зар мэдээ", notices)
            + "<div class=stack>" + card("Улирлын товч мэдээлэл", summary) + card("Оюутан хайх", search_form()) + "</div>"
            + card("Улирлууд", "<table class=table><thead><tr><th>Улирал</th><th>Хугацаа</th><th>Анги</th></tr>"
                   f"</thead><tbody>{semesters}</tbody></table>", wide=True)
            + "</div>"
        )
        return page("Нүүр", body, active="home")

    @app.get("/plan", response_class=HTMLResponse)
    def plan_page(major: str = "") -> str:
        catalogue = store.catalogue
        if not catalogue.majors:
            return page("Сургалтын төлөвлөгөө", card("Сургалтын төлөвлөгөө", "<p>Мэргэжил бүртгээгүй байна.</p>"),
                        active="plan")
        chosen = catalogue.major(major) or catalogue.majors[0]
        tabs = chips([(f"/plan?major={quote(m.code)}", f"{m.code} · {m.name}", m.code == chosen.code)
                      for m in catalogue.majors])
        cards = "".join(
            card(f"{term.label} улирал", (
                "<table class=table><thead><tr><th>№</th><th>Хичээлийн код</th><th>Хичээлийн нэр</th>"
                "<th>Кредит</th></tr></thead><tbody>"
                + "".join(f"<tr><td>{n}</td><td>{escape(s.code)}</td><td>{escape(s.name)}</td>"
                          f"<td class=num>{s.credits}</td></tr>" for n, s in enumerate(term.subjects, start=1))
                + f"<tr class=total><td colspan=3>Нийт кредит:</td><td class=num>{term.credits}</td></tr>"
                "</tbody></table>"
            ))
            for term in chosen.plan
        )
        where = " · ".join(escape(part) for part in (chosen.school, chosen.department) if part)
        intro = f"<p class=muted>{where}{' · ' if where else ''}нийт {sum(t.credits for t in chosen.plan)} кредит</p>"
        return page(f"Сургалтын төлөвлөгөө — {chosen.name}",
                    tabs + intro + f"<div class=row>{cards or card('Төлөвлөгөө', '<p>Хоосон.</p>')}</div>",
                    active="plan")

    @app.get("/semesters/{code}", response_class=HTMLResponse)
    def semester_page(code: str) -> str:
        catalogue = store.catalogue
        semester = found(catalogue.semester(code))
        classes = catalogue.classes_of(code)
        action = f"<a class='btn light' href='{base}/semesters/{quote(code)}/schedule'>Долоо хоногийн хуваарь</a>"
        body = semester_chips("/semesters/{code}", code) + card(f"{semester.name} — {len(classes)} анги",
                                                                  class_table(classes), action)
        return page("Улирлын хичээлүүд", body, active="classes")

    @app.get("/semesters/{code}/schedule", response_class=HTMLResponse)
    def schedule_page(code: str, group: str = "") -> str:
        catalogue = store.catalogue
        semester = found(catalogue.semester(code))
        groups = catalogue.groups_of(code)
        chosen = group if group in groups else (groups[0] if groups else "")
        classes = [c for c in catalogue.classes_of(code) if c.group == chosen]
        group_tabs = chips([(f"/semesters/{quote(code)}/schedule?group={quote(g)}", g, g == chosen) for g in groups])
        body = (semester_chips("/semesters/{code}/schedule", code) + group_tabs
                + card(f"{chosen} анги — {semester.name}" if chosen else semester.name,
                       schedule_grid(base, classes, show_group=False)))
        return page("Хичээлийн хуваарь", body, active="schedule")

    @app.get("/classes/{class_id}", response_class=HTMLResponse)
    def class_page(class_id: str) -> str:
        catalogue = store.catalogue
        cls = found(catalogue.class_by_id(class_id))
        semester = catalogue.semester(cls.semester)
        students = "".join(
            f"<tr><td class=num>{n}</td><td><a href='{base}/students/{quote(s.code)}'>{escape(s.code)}</a></td>"
            f"<td>{escape(s.lastname)}</td><td>{escape(s.firstname)}</td></tr>"
            for n, s in enumerate(cls.students, start=1)
        )
        info = (
            "<dl class=info>"
            f"<dt>Хичээл</dt><dd>{escape(cls.subject.code)} {escape(cls.subject.name)}</dd>"
            f"<dt>Кредит</dt><dd>{cls.subject.credits}</dd>"
            f"<dt>Багш</dt><dd><a href='{base}/teachers/{quote(cls.teacher.code)}'>{escape(cls.teacher.lastname)} "
            f"{escape(cls.teacher.firstname)}</a> <span class=muted>({escape(cls.teacher.code)})</span></dd>"
            f"<dt>Анги</dt><dd>{escape(cls.group)}</dd>"
            f"<dt>Улирал</dt><dd>{escape(semester.name)}</dd>"
            f"<dt>Хуваарь</dt><dd>{lessons_text(cls)}</dd></dl>"
        )
        body = ("<div class=row>" + card("Хичээлийн мэдээлэл", info)
                + card(f"Оюутнууд ({len(cls.students)})", "<table class=table><thead><tr><th>№</th><th>Код</th>"
                       f"<th>Овог</th><th>Нэр</th></tr></thead><tbody>{students}</tbody></table>") + "</div>")
        return page(f"{cls.subject.name} — {cls.group}", body,
                    back=(f"{base}/semesters/{quote(cls.semester)}", semester.name), active="classes")

    @app.get("/students", response_class=HTMLResponse)
    def students_page(q: str = "") -> str:
        catalogue = store.catalogue
        query = q.strip().lower()[:100]
        matches = [p for p in catalogue.students
                   if not query or query in p.code.lower() or query in f"{p.lastname} {p.firstname}".lower()]
        rows = "".join(
            f"<tr><td><a href='{base}/students/{quote(p.code)}'>{escape(p.code)}</a></td><td>{escape(p.lastname)}</td>"
            f"<td>{escape(p.firstname)}</td><td>{escape(major_name(catalogue, p))}</td></tr>"
            for p in matches[:MAX_RESULTS]
        )
        more = (f"<p class=muted>{len(matches)} оюутнаас эхний {MAX_RESULTS}-ийг харууллаа. Хайлтаа нарийсгана уу.</p>"
                if len(matches) > MAX_RESULTS else "")
        body = card("Оюутны мэдээлэл", search_form(q) + "<br><table class=table><thead><tr><th>Оюутны код</th>"
                    "<th>Овог</th><th>Нэр</th><th>Мэргэжил</th></tr></thead><tbody>"
                    f"{rows or '<tr><td colspan=4>Олдсонгүй.</td></tr>'}</tbody></table>{more}")
        return page("Оюутны мэдээлэл", body, active="students")

    @app.get("/students/{code}", response_class=HTMLResponse)
    def student_page(code: str, semester: str = "") -> str:
        catalogue = store.catalogue
        student = found(catalogue.student(code))
        chosen = catalogue.semester(semester) or catalogue.current_semester()
        classes = catalogue.classes_of_student(code, chosen.code) if chosen else []
        major = catalogue.major(student.major)
        info = (
            "<dl class=info>"
            f"<dt>Оюутны код</dt><dd>{escape(student.code)}</dd>"
            f"<dt>Овог, нэр</dt><dd>{escape(student.lastname)} {escape(student.firstname)}</dd>"
            f"<dt>Сургууль</dt><dd>{escape(major.school) if major and major.school else '—'}</dd>"
            f"<dt>Тэнхим</dt><dd>{escape(major.department) if major and major.department else '—'}</dd>"
            f"<dt>Мэргэжил</dt><dd>{escape(major.name.upper()) if major else '—'}</dd>"
            f"<dt>Анги</dt><dd>{escape(', '.join(sorted({c.group for c in classes}))) or '—'}</dd>"
            f"<dt>Энэ улирал</dt><dd>{len(classes)} хичээл, {sum(c.subject.credits for c in classes)} кредит</dd></dl>"
        )
        tabs = chips([(f"/students/{quote(code)}?semester={quote(s.code)}", s.name, bool(chosen) and s.code == chosen.code)
                      for s in catalogue.semesters])
        body = ("<div class=row>" + card("Оюутны товч мэдээлэл", info) + card("Сонгосон хичээлүүд", class_table(classes, compact=True))
                + "</div><br>" + tabs + card("Хичээлийн хуваарь", schedule_grid(base, classes)))
        return page(f"{student.lastname[:1]}.{student.firstname} — {student.code}", body,
                    back=(f"{base}/students", "Оюутнууд"), active="students")

    @app.get("/teachers", response_class=HTMLResponse)
    def teachers_page() -> str:
        catalogue = store.catalogue
        semester = catalogue.current_semester()
        rows = "".join(
            f"<tr><td><a href='{base}/teachers/{quote(p.code)}'>{escape(p.code)}</a></td><td>{escape(p.lastname)}</td>"
            f"<td>{escape(p.firstname)}</td>"
            f"<td class=num>{len(catalogue.classes_of_teacher(p.code, semester.code)) if semester else 0}</td></tr>"
            for p in sorted(catalogue.teachers, key=lambda p: p.code)
        )
        body = card("Багш нар", "<table class=table><thead><tr><th>Багшийн код</th><th>Овог</th><th>Нэр</th>"
                    f"<th>Энэ улирлын анги</th></tr></thead><tbody>{rows}</tbody></table>")
        return page("Багш нар", body, active="teachers")

    @app.get("/teachers/{code}", response_class=HTMLResponse)
    def teacher_page(code: str, semester: str = "") -> str:
        catalogue = store.catalogue
        teacher = found(catalogue.teacher(code))
        chosen = catalogue.semester(semester) or catalogue.current_semester()
        classes = catalogue.classes_of_teacher(code, chosen.code) if chosen else []
        tabs = chips([(f"/teachers/{quote(code)}?semester={quote(s.code)}", s.name, bool(chosen) and s.code == chosen.code)
                      for s in catalogue.semesters])
        body = (tabs + card(f"Ангиуд ({len(classes)})", class_table(classes, show_teacher=False)) + "<br>"
                + card("Хичээлийн хуваарь", schedule_grid(base, classes)))
        return page(f"{teacher.lastname} {teacher.firstname} — {teacher.code}", body,
                    back=(f"{base}/teachers", "Багш нар"), active="teachers")

    return app


def found(item):
    if item is None:
        raise HTTPException(404, "Not found.")
    return item


def major_name(catalogue: Catalogue, person: Person) -> str:
    major = catalogue.major(person.major)
    return major.name if major else ""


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
