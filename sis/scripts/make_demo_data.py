"""Makes darimaa_sis/demo_data.json: invented majors, a curriculum, teachers, students and classes.

Run from sis/:  python scripts/make_demo_data.py

Everybody is invented. Student codes follow the usual pattern: B, the year (27), the major (09
software, 08, 07, 06), the class (10) and a number (001), as in B270910001. Teacher codes start with
the department, as in F.CS01. The course codes and names follow a typical software engineering
curriculum. The output is the same on every run.
"""

from __future__ import annotations

import json
import random
from pathlib import Path

OUT = Path(__file__).resolve().parent.parent / "darimaa_sis" / "demo_data.json"
SEED = 20261211
SCHOOL = "Мэдээлэл, холбооны технологийн сургууль"

SEMESTERS = [
    {"code": "2026-1", "name": "2026–2027 оны хичээлийн жил, намар", "startdate": "2026-09-01",
     "enddate": "2026-12-25", "current": True},
    {"code": "2026-2", "name": "2026–2027 оны хичээлийн жил, хавар", "startdate": "2027-01-26",
     "enddate": "2027-05-28", "current": False},
]

SUBJECTS = {
    # First year, shared by every major.
    "S.MTM131": ("Математик 1C", 3), "S.PHM101": ("Физик I", 3), "S.CFM100": ("Программчлалын үндэс", 3),
    "S.MLM101": ("Хэл ярианы соёл", 3), "S.MTM132": ("Математик 2C", 3), "S.PHM102": ("Физик II", 3),
    "S.CEM101": ("Харилцааны англи хэл", 3), "S.MHM101": ("Монголын түүх", 3),
    # Software engineering.
    "F.CSA101": ("Мэргэжлийн удиртгал", 2), "F.CSM202": ("Объект хандлагат программчлал", 3),
    "F.CSM101": ("Программчлалын үндсэн аргууд", 3), "F.CSM360": ("Программчлалын дадлага", 2),
    "F.CSM203": ("Өгөгдлийн бүтэц ба алгоритм", 3), "F.CSM201": ("Программ хангамжийн инженерчлэлийн үндэс", 3),
    "S.EEM101": ("Инженерчлэлийн эдийн засаг", 3), "S.DSM201": ("Дискрет бүтэц", 3),
    "F.ITM204": ("Өгөгдлийн сангийн систем", 3), "F.ITM202": ("Веб зохиомж", 3),
    "S.PSM201": ("Магадлалын онол ба математик статистик", 3),
    "F.EEM200": ("Цахилгаан ба электрон техникийн үндэс", 3),
    "F.ITM207": ("Хүн ба компьютерийн харилцааны зохиомж", 3), "F.CSA311": ("Программ хангамжийн бүтээлт", 3),
    "F.CSM302": ("Үйлдлийн систем", 3), "F.CSA312": ("Программ хангамжийн шаардлага ба шинжилгээ", 3),
    "S.EPM301": ("Тусгай зориулалтын англи хэл", 2), "F.ITM237": ("Өгөгдлийн сангийн удирдлага", 3),
    "F.CSM314": ("Программ хангамжийн зохиомж ба архитектур", 3),
    "F.CSM306": ("Параллел ба хуваарилагдсан тооцоолол", 3), "F.CSM303": ("Хиймэл оюуны орчин үеийн аргууд", 3),
    "F.CSA361": ("Программ хангамжийн инженерчлэлийн дадлага", 2),
    "F.CSA313": ("Программ хангамжийн чанарын баталгаа ба туршилт", 3),
    "F.CSA316": ("Программ хангамж хөгжүүлэлтийн процесс", 3),
    "F.CSA350": ("Программ хангамжийн инженерчлэлийн төсөл", 3),
    "F.CSA315": ("Программ хангамжийн төслийн менежмент", 3), "F.CSA370": ("Бакалаврын дипломын төсөл", 5),
    # Introductions of the other majors.
    "F.ITA101": ("Мэдээллийн технологийн удиртгал", 2), "F.CSA102": ("Компьютерийн ухааны удиртгал", 2),
    "F.NSA101": ("Кибер аюулгүй байдлын удиртгал", 2),
}

SHARED_1A = ["S.MTM131", "S.PHM101", "S.CFM100", "S.MLM101"]
SHARED_1B = ["S.MTM132", "S.PHM102", "S.CEM101"]

MAJORS = [
    {"code": "09", "name": "Программ хангамжийн инженерчлэл", "short": "ПХ", "department": "Компьютерийн ухааны тэнхим",
     "plan": {
         "1A": SHARED_1A + ["F.CSA101"],
         "1B": ["S.MTM132", "F.CSM202", "S.PHM102", "S.CEM101", "F.CSM101", "F.CSM360", "S.MHM101"],
         "2A": ["F.CSM203", "F.CSM201", "S.EEM101", "S.DSM201", "F.ITM204", "F.ITM202"],
         "2B": ["S.PSM201", "F.EEM200", "F.ITM207", "F.CSA311"],
         "3A": ["F.CSM302", "F.CSA312", "S.EPM301", "F.ITM237"],
         "3B": ["F.CSM314", "F.CSM306", "F.CSM303", "F.CSA361"],
         "4A": ["F.CSA313", "F.CSA316", "F.CSA350"],
         "4B": ["F.CSA315", "F.CSA370"],
     }},
    {"code": "08", "name": "Мэдээллийн технологи", "short": "МТ", "department": "Мэдээллийн технологийн тэнхим",
     "plan": {"1A": SHARED_1A + ["F.ITA101"], "1B": SHARED_1B + ["S.MHM101"]}},
    {"code": "07", "name": "Компьютерийн ухаан", "short": "КУ", "department": "Компьютерийн ухааны тэнхим",
     "plan": {"1A": SHARED_1A + ["F.CSA102"], "1B": SHARED_1B + ["S.MHM101"]}},
    {"code": "06", "name": "Кибер аюулгүй байдал", "short": "КА", "department": "Кибер аюулгүй байдлын тэнхим",
     "plan": {"1A": SHARED_1A + ["F.NSA101"], "1B": SHARED_1B + ["S.MHM101"]}},
]

TEACHERS = [
    ("F.CS01", "Болд", "Сарангэрэл"), ("F.CS02", "Ганзориг", "Тэмүүжин"), ("F.CS03", "Мөнх", "Оюунчимэг"),
    ("F.CS04", "Батбаяр", "Энхжаргал"), ("F.IT01", "Цэрэн", "Нарантуяа"), ("F.IT02", "Дорж", "Билгүүн"),
    ("F.NS01", "Пүрэв", "Ганболд"), ("F.EL01", "Сүх", "Мөнхзул"), ("S.MT01", "Очир", "Алтанцэцэг"),
    ("S.MT02", "Баатар", "Төмөрбаатар"), ("S.PH01", "Жамъян", "Дэлгэрмаа"), ("S.ML01", "Лхагва", "Сувд"),
    ("S.EN01", "Даваа", "Номин"), ("S.MH01", "Нямаа", "Эрдэнэбат"), ("S.EE01", "Самдан", "Уянга"),
]

FIRSTNAMES = [
    "Анударь", "Билгүүн", "Ганчимэг", "Дөлгөөн", "Есүй", "Жаргалсайхан", "Золбоо", "Индра", "Мөнх-Эрдэнэ",
    "Мишээл", "Номин", "Оргил", "Өлзий", "Пүрэвсүрэн", "Сарнай", "Тэмүүлэн", "Төгөлдөр", "Ундрах", "Халиун",
    "Хонгор", "Цэлмэг", "Чингүүн", "Энхжин", "Эрхэс", "Ариунаа", "Батхүү", "Гэрэлмаа", "Дэлгэрсайхан",
    "Мандах", "Нандин", "Отгонбаяр", "Солонго", "Тэнгис", "Хулан", "Чимгээ", "Шинэбаяр",
]
FATHERS = [
    "Батболд", "Ганбаатар", "Дашдорж", "Жаргал", "Лхагвасүрэн", "Мөнхбат", "Нямдорж", "Отгон", "Пүрэвдорж",
    "Сүхбаатар", "Төмөр", "Улам", "Хүрэлбаатар", "Цогт", "Энхбаяр", "Эрдэнэ", "Алтангэрэл", "Баярсайхан",
]

# Pairs of the day (start, end) and rooms.
SLOTS = [("07:40", "09:10"), ("09:20", "10:50"), ("11:00", "12:30"), ("13:20", "14:50"), ("15:00", "16:30")]
ROOMS = ["1-201", "1-305", "2-104", "2-410", "3-208", "3-301", "4-112", "Лаб 6-301", "Лаб 6-302", "Лаб 6-404"]

# Groups: name, year, major, numbers.
GROUPS = {
    "ПХ27-1": ("27", "09", range(1, 16)),
    "ПХ27-2": ("27", "09", range(16, 31)),
    "МТ27-1": ("27", "08", range(1, 11)),
    "КУ27-1": ("27", "07", range(1, 11)),
    "КА27-1": ("27", "06", range(1, 11)),
    "ПХ26-1": ("26", "09", range(1, 21)),
}

# The classes of each semester: subject, teacher, groups. One class per group.
OTHERS = ["МТ27-1", "КУ27-1", "КА27-1"]
CLASSES = {
    "2026-1": [
        ("S.MTM131", "S.MT01", ["ПХ27-1", "ПХ27-2"]), ("S.MTM131", "S.MT02", OTHERS),
        ("S.PHM101", "S.PH01", ["ПХ27-1", "ПХ27-2"] + OTHERS),
        ("S.CFM100", "F.CS01", ["ПХ27-1"]), ("S.CFM100", "F.CS02", ["ПХ27-2"] + OTHERS),
        ("S.MLM101", "S.ML01", ["ПХ27-1", "ПХ27-2"] + OTHERS),
        ("F.CSA101", "F.CS03", ["ПХ27-1", "ПХ27-2"]),
        ("F.ITA101", "F.IT01", ["МТ27-1"]), ("F.CSA102", "F.CS03", ["КУ27-1"]), ("F.NSA101", "F.NS01", ["КА27-1"]),
        ("F.CSM203", "F.CS01", ["ПХ26-1"]), ("F.CSM201", "F.CS04", ["ПХ26-1"]), ("S.EEM101", "S.EE01", ["ПХ26-1"]),
        ("S.DSM201", "S.MT01", ["ПХ26-1"]), ("F.ITM204", "F.IT01", ["ПХ26-1"]), ("F.ITM202", "F.IT02", ["ПХ26-1"]),
    ],
    "2026-2": [
        ("S.MTM132", "S.MT01", ["ПХ27-1", "ПХ27-2"]), ("S.MTM132", "S.MT02", OTHERS),
        ("F.CSM202", "F.CS01", ["ПХ27-1"]), ("F.CSM202", "F.CS02", ["ПХ27-2"]),
        ("S.PHM102", "S.PH01", ["ПХ27-1", "ПХ27-2"] + OTHERS),
        ("S.CEM101", "S.EN01", ["ПХ27-1", "ПХ27-2"] + OTHERS),
        ("F.CSM101", "F.CS03", ["ПХ27-1", "ПХ27-2"]), ("F.CSM360", "F.CS04", ["ПХ27-1", "ПХ27-2"]),
        ("S.MHM101", "S.MH01", ["ПХ27-1", "ПХ27-2"] + OTHERS),
        ("S.PSM201", "S.MT02", ["ПХ26-1"]), ("F.EEM200", "F.EL01", ["ПХ26-1"]), ("F.ITM207", "F.IT02", ["ПХ26-1"]),
        ("F.CSA311", "F.CS04", ["ПХ26-1"]),
    ],
}


def main() -> None:
    rng = random.Random(SEED)
    students = []
    members: dict[str, list[str]] = {}
    for group, (year, major, numbers) in GROUPS.items():
        members[group] = []
        for number in numbers:
            code = f"B{year}{major}10{number:03d}"
            students.append({"code": code, "lastname": rng.choice(FATHERS), "firstname": rng.choice(FIRSTNAMES),
                             "major": major, "group": group})
            members[group].append(code)

    classes = []
    for semester, rows in CLASSES.items():
        busy_group: dict[str, set] = {g: set() for g in GROUPS}
        busy_teacher: dict[str, set] = {}
        cells = [(day, slot) for slot in range(len(SLOTS)) for day in range(1, 6)]
        for subject, teacher, groups in rows:
            credits = SUBJECTS[subject][1]
            for group in groups:
                lessons = []
                taken_days = set()
                for day, slot in cells:
                    if len(lessons) == (2 if credits >= 3 else 1):
                        break
                    if (day, slot) in busy_group[group] or (day, slot) in busy_teacher.setdefault(teacher, set()):
                        continue
                    if day in taken_days:
                        continue
                    busy_group[group].add((day, slot))
                    busy_teacher[teacher].add((day, slot))
                    taken_days.add(day)
                    room = ROOMS[(len(classes) + slot) % len(ROOMS)]
                    lessons.append({"day": day, "start": SLOTS[slot][0], "end": SLOTS[slot][1], "room": room})
                lessons.sort(key=lambda l: (l["day"], l["start"]))
                classes.append({
                    "id": f"{semester}-{subject}-{group_code(group)}",
                    "semester": semester, "subject": subject, "teacher": teacher, "group": group,
                    "schedule": lessons, "students": members[group],
                })

    data = {
        "majors": [
            {"code": m["code"], "name": m["name"], "short": m["short"], "department": m["department"], "school": SCHOOL,
             "plan": [{"label": label, "subjects": codes} for label, codes in m["plan"].items()]}
            for m in MAJORS
        ],
        "semesters": SEMESTERS,
        "subjects": [{"code": code, "name": name, "credits": credits} for code, (name, credits) in SUBJECTS.items()],
        "teachers": [{"code": c, "lastname": l, "firstname": f} for c, l, f in TEACHERS],
        "students": students,
        "classes": classes,
    }
    OUT.write_text(json.dumps(data, ensure_ascii=False, indent=1) + "\n", encoding="utf-8", newline="\n")
    print(f"{OUT}: {len(students)} students, {len(classes)} classes")


def group_code(group: str) -> str:
    """ПХ27-1 -> PH27-1: class ids are Latin."""
    table = {"ПХ": "PH", "МТ": "MT", "КУ": "KU", "КА": "KA"}
    return table[group[:2]] + group[2:]


if __name__ == "__main__":
    main()
