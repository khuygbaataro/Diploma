"""The look of the pages: a left menu, a top bar with the date, cards and tables.

The layout follows what students and teachers know from university student portals, with its own
plain style and no logo. Everything is in one stylesheet in this file, with no outside files.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import date, datetime, timedelta, timezone
from html import escape

from .data import DAYS, Catalogue, SchoolClass, Semester

# Mongolia has one time zone, UTC+8, without summer time.
ULAANBAATAR = timezone(timedelta(hours=8))

MONTHS = ["нэгдүгээр", "хоёрдугаар", "гуравдугаар", "дөрөвдүгээр", "тавдугаар", "зургаадугаар", "долдугаар",
          "наймдугаар", "есдүгээр", "аравдугаар", "арван нэгдүгээр", "арван хоёрдугаар"]

ICONS = {
    "home": "M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z",
    "book": "M5 4h10a4 4 0 0 1 4 4v12H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11",
    "calendar": "M4 6h16v14H4zM4 10h16M8 3v5M16 3v5",
    "list": "M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01",
    "user": "M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0",
    "users": "M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 7M18 14a6 6 0 0 1 4 7",
    "settings": "M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M14 4v4M8 10v4M16 16v4",
    "search": "M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5",
}


def icon(name: str) -> str:
    return (f"<svg class=ico viewBox='0 0 24 24' fill=none stroke=currentColor stroke-width=1.8 "
            f"stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d='{ICONS[name]}'/></svg>")


def today() -> date:
    return datetime.now(ULAANBAATAR).date()


def mongolian_date(day: date) -> str:
    """2026 оны арван хоёрдугаар сарын 11, Баасан гараг."""
    return f"{day.year} оны {MONTHS[day.month - 1]} сарын {day.day}, {DAYS[day.isoweekday()]} гараг"


def roman(number: int) -> str:
    values = [(10, "X"), (9, "IX"), (5, "V"), (4, "IV"), (1, "I")]
    out = ""
    for value, letters in values:
        while number >= value:
            out += letters
            number -= value
    return out


def week_of(semester: Semester | None, day: date) -> int | None:
    """The week of the semester the day falls in, from 1; None outside the semester."""
    if semester is None:
        return None
    start, end = date.fromisoformat(semester.startdate), date.fromisoformat(semester.enddate)
    if not start <= day <= end:
        return None
    return (day - start).days // 7 + 1


@dataclass
class Admin:
    """The logged-in admin, for the menu and the top bar."""

    username: str
    logout_form: str


def layout(base: str, catalogue: Catalogue, title: str, body: str, active: str = "",
           back: tuple[str, str] | None = None, admin: Admin | None = None) -> str:
    """A whole page. base is the escaped path prefix; body is HTML."""

    def item(key: str, label: str, href: str, icon_name: str) -> str:
        current = " active" if key == active else ""
        return f"<a class='menu-link{current}' href='{base}{href}'>{icon(icon_name)}<span>{escape(label)}</span></a>"

    def sub(key: str, label: str, href: str) -> str:
        current = " active" if key == active else ""
        return f"<a class='menu-sub{current}' href='{base}{href}'><span class=bullet></span>{escape(label)}</a>"

    semester = catalogue.current_semester()
    now = today()
    week = week_of(semester, now)
    code = semester.code if semester else ""
    admin_items = (
        sub("admin", "Удирдлагын нүүр", "/admin") + sub("admin-planner", "Хичээл сонгох", "/admin/planner")
        + sub("admin-classes", "Ангиуд", "/admin/classes")
        + sub("admin-majors", "Мэргэжил, төлөвлөгөө", "/admin/majors") + sub("admin-subjects", "Хичээлүүд", "/admin/subjects")
        + sub("admin-teachers", "Багш нар", "/admin/teachers") + sub("admin-students", "Оюутнууд", "/admin/students")
        + sub("admin-semesters", "Улирлууд", "/admin/semesters")
        if admin else sub("login", "Нэвтрэх", "/admin/login")
    )
    menu = (
        item("home", "Нүүр", "/", "home")
        + f"<div class=menu-group>{icon('user')}<span>Оюутан</span></div>"
        + sub("plan", "Сургалтын төлөвлөгөө", "/plan")
        + sub("students", "Оюутны мэдээлэл", "/students")
        + f"<div class=menu-group>{icon('book')}<span>Хичээл</span></div>"
        + sub("classes", "Улирлын хичээлүүд", f"/semesters/{code}")
        + sub("schedule", "Хичээлийн хуваарь", f"/semesters/{code}/schedule")
        + sub("teachers", "Багш нар", "/teachers")
        + f"<div class=menu-group>{icon('settings')}<span>Сургалтын алба</span></div>"
        + admin_items
    )
    if semester:
        season = semester.name.rsplit(",", 1)[-1].strip().capitalize()
        years = semester.name.split(" оны")[0]
        footer = (f"<div class=side-foot><div class=foot-box>{icon('book')}<div><b>{escape(years)} "
                  f"<span>{escape(season)}</span></b><small>Хичээлийн жил</small></div></div>")
        footer += (f"<div class=foot-box>{icon('calendar')}<div><b class=week>{roman(week)}</b>"
                   f"<small>/долоо хоног</small></div></div></div>" if week else "</div>")
    else:
        footer = ""
    user = (f"<div class=user>{icon('user')}<span>{escape(admin.username)}</span>{admin.logout_form}</div>"
            if admin else f"<a class=user href='{base}/admin/login'>{icon('user')}<span>Нэвтрэх</span></a>")
    crumb = f"<a class=back href='{back[0]}'>← {escape(back[1])}</a>" if back else ""
    bottom = (
        f"<nav class=bottom><a href='{base}/'>{icon('home')}<span>Нүүр</span></a>"
        f"<a href='{base}/plan'>{icon('list')}<span>Төлөвлөгөө</span></a>"
        f"<a href='{base}/semesters/{code}'>{icon('book')}<span>Хичээл</span></a>"
        f"<a href='{base}/semesters/{code}/schedule'>{icon('calendar')}<span>Хуваарь</span></a>"
        f"<a href='{base}/admin'>{icon('settings')}<span>Алба</span></a></nav>"
    )
    return (
        "<!DOCTYPE html><html lang=mn><head><meta charset=utf-8>"
        "<meta name=viewport content='width=device-width,initial-scale=1'>"
        "<meta name=robots content='noindex,nofollow'>"
        f"<title>{escape(title)} · Оюутны веб</title><style>{STYLE}</style></head><body>"
        f"<aside class=side><a class=brand href='{base}/'>Оюутны веб <em>демо</em></a>"
        f"<nav class=menu>{menu}</nav>{footer}</aside>"
        f"<header class=top><span class=top-title>Оюутны веб</span>{user}</header>"
        "<main class=main>"
        f"<div class=toolbar><div>{crumb}<h1>{escape(title)}</h1></div>"
        f"<div class=today>{icon('calendar')} {escape(mongolian_date(now))}</div></div>"
        "<p class=demo>Туршилтын сайт: бүх нэр, код, анги, хуваарь зохиомол.</p>"
        f"{body}</main>{bottom}</body></html>"
    )


def card(title: str, body: str, extra: str = "", wide: bool = False) -> str:
    return (f"<section class='card{' wide' if wide else ''}'><div class=card-head><h4>{escape(title)}</h4>{extra}</div>"
            f"<div class=card-body>{body}</div></section>")


def schedule_grid(base: str, classes: list[SchoolClass], show_group: bool = True) -> str:
    """A week table: the pairs of the day down, the days across."""
    from urllib.parse import quote

    slots = sorted({(l.start, l.end) for c in classes for l in c.schedule})
    days = [d for d in DAYS if any(l.day == d for c in classes for l in c.schedule)]
    if not slots:
        return "<p class=muted>Хичээл алга.</p>"
    if not days:
        days = [1, 2, 3, 4, 5]
    days = [d for d in range(1, max(max(days), 5) + 1)]
    head = "".join(f"<th>{escape(DAYS[d])}</th>" for d in days)
    rows = []
    for number, (start, end) in enumerate(slots, start=1):
        cells = []
        for day in days:
            items = [
                f"<div class=lesson><a href='{base}/classes/{quote(c.id)}'>{escape(c.subject.name)}</a>"
                f"<small>{escape(c.subject.code)}{' · ' + escape(c.group) if show_group else ''}"
                f"{' · ' + escape(l.room) if l.room else ''}</small><small>{escape(c.teacher.short_name)}</small></div>"
                for c in classes for l in c.schedule if l.day == day and (l.start, l.end) == (start, end)
            ]
            cells.append(f"<td>{''.join(items)}</td>")
        rows.append(f"<tr><th class=slot>{roman(number)}<small>{escape(start)}–{escape(end)}</small></th>"
                    f"{''.join(cells)}</tr>")
    return (f"<div class=scroll><table class='table grid'><thead><tr><th></th>{head}</tr></thead>"
            f"<tbody>{''.join(rows)}</tbody></table></div>")


STYLE = """
:root{--primary:#1b4f9c;--primary-light:#eef3fb;--text:#1e2129;--muted:#78829d;--border:#ebedf3;--bg:#f6f7fb}
*{box-sizing:border-box}body{margin:0;font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
color:var(--text);background:var(--bg)}a{color:var(--primary);text-decoration:none}a:hover{text-decoration:underline}
.ico{width:20px;height:20px;flex:none}
.side{position:fixed;top:0;bottom:0;left:0;width:256px;background:#fff;border-right:1px solid var(--border);
display:flex;flex-direction:column;z-index:20}
.brand{display:block;height:64px;line-height:64px;padding:0 22px;font-weight:800;font-size:18px;color:var(--primary);
border-bottom:1px solid var(--border);letter-spacing:.2px}.brand:hover{text-decoration:none}
.brand em{font-style:normal;font-size:11px;font-weight:700;color:#b54708;background:#fff4e5;border-radius:4px;
padding:2px 6px;vertical-align:middle;margin-left:4px}
.menu{flex:1;overflow-y:auto;padding:12px 10px}
.menu-link,.menu-group{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:6px;color:#4b5675;
font-weight:600}.menu-group{margin-top:10px;color:var(--text)}
.menu-sub{display:flex;align-items:center;gap:10px;padding:7px 12px 7px 22px;border-radius:6px;color:#4b5675;
font-weight:500}.bullet{width:5px;height:5px;border-radius:50%;background:#c4cada;flex:none;margin-right:6px}
.menu-link:hover,.menu-sub:hover{background:var(--bg);text-decoration:none;color:var(--primary)}
.menu-link.active,.menu-sub.active{background:var(--primary-light);color:var(--primary)}
.menu-sub.active .bullet{background:var(--primary)}
.side-foot{border-top:1px solid var(--border);padding:12px 18px 18px}
.foot-box{display:flex;align-items:center;gap:12px;margin-top:10px}.foot-box .ico{width:38px;height:38px;padding:9px;
border-radius:8px;background:var(--primary-light);color:var(--primary)}.foot-box b{display:block}
.foot-box b span{font-weight:600}.foot-box small{color:var(--muted);font-weight:600}.foot-box .week{font-size:24px;line-height:1.1}
.top{position:fixed;top:0;left:256px;right:0;height:64px;background:#fff;border-bottom:1px solid var(--border);
display:flex;align-items:center;justify-content:space-between;padding:0 28px;z-index:10}
.top-title{font-weight:700;color:var(--muted)}.user{display:flex;align-items:center;gap:8px;color:#4b5675;font-weight:600}
.user form{display:inline;margin-left:8px}
.main{margin-left:256px;padding:88px 28px 40px;max-width:1500px}
.toolbar{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.toolbar h1{font-size:20px;margin:2px 0 0}.back{font-size:13px;font-weight:600}
.today{display:flex;align-items:center;gap:6px;font-weight:600;color:#4b5675}
.demo{background:#fff8e6;border:1px dashed #f5c26b;color:#7a4b00;padding:7px 12px;border-radius:6px;font-size:13px;margin:0 0 16px}
.row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;align-items:start}
.row.three{grid-template-columns:repeat(3,minmax(0,1fr))}
.card{background:#fff;border:1px solid var(--border);border-radius:10px;box-shadow:0 3px 4px rgba(0,0,0,.03);overflow:hidden}
.card.wide{grid-column:1/-1}.card+.card{margin-top:0}.stack>*+*{margin-top:20px}
.card-head{display:flex;justify-content:space-between;align-items:center;gap:10px;background:#f9fafc;
border-bottom:1px solid var(--border);padding:10px 16px}.card-head h4{margin:0;font-size:15px}
.card-body{padding:12px 16px}
.table{width:100%;border-collapse:collapse}.table th,.table td{border:1px solid var(--border);padding:7px 10px;
text-align:left;vertical-align:top}.table th{background:#f9fafc;font-weight:600;color:#4b5675}
.table tr.total td{font-weight:700;background:#fcfcfd}.num{text-align:right;white-space:nowrap}
.scroll{overflow-x:auto}.grid td{min-width:130px}.grid th.slot{width:110px;text-align:center}
.grid th.slot small{display:block;font-weight:500;color:var(--muted)}
.lesson{background:var(--primary-light);border-left:3px solid var(--primary);border-radius:4px;padding:5px 7px;margin:2px 0}
.lesson a{font-weight:600}.lesson small{display:block;color:#4b5675;font-size:12px}
.muted{color:var(--muted)}.tag{background:#e8f5e9;color:#1b5e20;border-radius:4px;padding:1px 7px;font-size:12px;font-weight:600}
.chips{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px}.chips a{border:1px solid var(--border);background:#fff;
border-radius:16px;padding:3px 12px;font-weight:600;color:#4b5675}.chips a.current{background:var(--primary);color:#fff;
border-color:var(--primary)}.chips a:hover{text-decoration:none}
.info{display:grid;grid-template-columns:max-content 1fr;gap:6px 18px;margin:0}.info dt{color:var(--muted);font-weight:600}
.info dd{margin:0;font-weight:600}.big{font-size:26px;font-weight:800;color:var(--primary)}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.stats div{background:var(--bg);border-radius:8px;padding:10px 12px}
.stats small{display:block;color:var(--muted);font-weight:600}
.notice{border-bottom:1px solid var(--border);padding:10px 0}.notice:last-child{border:0}
.notice b{display:block}.notice small{color:var(--muted)}
form.search{display:flex;gap:8px}form.search input{flex:1}
form.edit{max-width:620px}form.edit label{display:block;margin:12px 0 4px;font-weight:600}form.edit label.check{font-weight:500}
input[type=text],input[type=date],input[type=number],input[type=password],input[type=search],select,textarea{
width:100%;padding:8px 10px;border:1px solid #dbdfe9;border-radius:6px;font:inherit;background:#fff}
input:focus,select:focus,textarea:focus{outline:2px solid #c9d8f2;border-color:var(--primary)}
input[readonly]{background:var(--bg)}textarea{min-height:130px}
.btn{display:inline-block;background:var(--primary);color:#fff;border:0;border-radius:6px;padding:8px 16px;font:inherit;
font-weight:600;cursor:pointer}.btn:hover{text-decoration:none;background:#163f7d}.btn.danger{background:#c62828}
.btn.light{background:var(--primary-light);color:var(--primary)}
button.link{background:none;border:0;color:var(--primary);font:inherit;font-weight:600;cursor:pointer;padding:0}
.error{color:#c62828}.ok{background:#e8f5e9;border:1px solid #b9dfbc;padding:8px 12px;border-radius:6px}
.steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px;margin-top:4px}
.step .card-body{padding:22px;position:relative}.step h3{margin:0 0 6px;font-size:17px}
.step-no{display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--primary-light);color:var(--primary);
align-items:center;justify-content:center;font-weight:800;margin-bottom:10px}
.step.primary{border-color:#bcd0f0;box-shadow:0 6px 18px rgba(27,79,156,.10)}.step.primary .step-no{background:var(--primary);color:#fff}
.step-num{font-size:15px}.step-num b{font-size:22px;color:var(--primary)}
.big-btn{padding:11px 22px;font-size:15px}
.tiles{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin-bottom:10px}
.tile{display:block;background:var(--bg);border-radius:8px;padding:12px 14px;color:var(--text)}.tile:hover{text-decoration:none;
background:var(--primary-light)}.tile small{display:block;color:var(--muted);font-weight:600}.tile b{font-size:24px;color:var(--primary)}
.table.plan td{vertical-align:middle}.table.plan select{min-width:190px;padding:5px 8px}.center{text-align:center}
.table.plan input[type=checkbox]{width:18px;height:18px}.table tr.off td{color:var(--muted);background:#fcfcfd}.small{font-size:13px}
.savebar{position:sticky;bottom:0;z-index:5;display:flex;justify-content:space-between;align-items:center;gap:16px;
background:#fff;border:1px solid var(--border);border-radius:10px;padding:12px 16px;margin-top:16px;
box-shadow:0 -4px 14px rgba(0,0,0,.06)}
.bottom{display:none}
@media (max-width:900px){.side{display:none}.top{left:0;padding:0 16px}.main{margin-left:0;padding:80px 14px 96px}
.row,.row.three,.steps{grid-template-columns:1fr}.stats,.tiles{grid-template-columns:repeat(2,1fr)}
.savebar{bottom:64px;flex-direction:column;align-items:stretch}
.bottom{display:flex;position:fixed;left:0;right:0;bottom:0;background:#fff;border-top:1px solid var(--border);
box-shadow:0 -4px 14px rgba(0,0,0,.08);z-index:30}.bottom a{flex:1;display:flex;flex-direction:column;align-items:center;
padding:8px 2px;font-size:11px;font-weight:600;color:var(--muted)}.bottom a:hover{text-decoration:none;color:var(--primary)}}
"""
