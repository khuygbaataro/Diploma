"""The semesters, subjects, teachers, students and classes of the student information system.

Everything comes from one JSON file. The file is checked when it is read: every class must name a
known semester, subject, teacher and students, so the API never publishes a broken class.
"""

from __future__ import annotations

import json
import re
from dataclasses import dataclass
from pathlib import Path

# The longest group name.
MAX_GROUP = 40

DAYS = {1: "Даваа", 2: "Мягмар", 3: "Лхагва", 4: "Пүрэв", 5: "Баасан", 6: "Бямба", 7: "Ням"}
TIME = re.compile(r"^([01]\d|2[0-3]):[0-5]\d$")
DATE = re.compile(r"^\d{4}-\d{2}-\d{2}$")
CODE = re.compile(r"^[A-Za-z0-9._-]{1,100}$")


class DataError(ValueError):
    """The data file is missing or does not look right."""


@dataclass(frozen=True)
class Semester:
    code: str
    name: str
    startdate: str
    enddate: str
    current: bool


@dataclass(frozen=True)
class Subject:
    code: str
    name: str
    credits: int


@dataclass(frozen=True)
class Person:
    code: str
    lastname: str
    firstname: str
    # The code of the major, for students. Empty for teachers.
    major: str = ""
    # The class group of a student, such as ПХ27-1. Empty: the planner makes one from the major.
    group: str = ""

    @property
    def short_name(self) -> str:
        """The usual Mongolian short form: the first letter of the last name, then the first name."""
        return f"{self.lastname[:1]}.{self.firstname}" if self.lastname else self.firstname


@dataclass(frozen=True)
class Term:
    """One semester of a curriculum, such as 1A, with its subjects."""

    label: str
    subjects: tuple[Subject, ...]

    @property
    def credits(self) -> int:
        return sum(s.credits for s in self.subjects)


@dataclass(frozen=True)
class Major:
    """A major (programme) with its curriculum."""

    code: str
    name: str
    department: str
    school: str
    plan: tuple[Term, ...]
    # A short name for group names, such as ПХ. Empty: the code.
    short: str = ""


@dataclass(frozen=True)
class Lesson:
    day: int
    start: str
    end: str
    room: str

    @property
    def day_name(self) -> str:
        return DAYS[self.day]


@dataclass(frozen=True)
class SchoolClass:
    """One class of a subject in a semester: a teacher, a group name, a timetable and students."""

    id: str
    semester: str
    subject: Subject
    teacher: Person
    group: str
    schedule: tuple[Lesson, ...]
    students: tuple[Person, ...]


class Catalogue:
    """All the data, checked, with the lookups the pages and the API need."""

    def __init__(self, raw: dict) -> None:
        if not isinstance(raw, dict):
            raise DataError("The data must be a JSON object.")
        # The data as read, for the admin pages. Do not change it: Store changes a copy.
        self.raw = raw
        self.semesters = [self._semester(item) for item in self._list(raw, "semesters")]
        self.subjects = [self._subject(item) for item in self._list(raw, "subjects")]
        self.teachers = [self._person(item, "teacher") for item in self._list(raw, "teachers")]
        self.students = [self._person(item, "student") for item in self._list(raw, "students")]
        subjects = {s.code: s for s in self.subjects}
        teachers = {p.code: p for p in self.teachers}
        students = {p.code: p for p in self.students}
        for what, items, unique in (("subjects", self.subjects, subjects), ("teachers", self.teachers, teachers),
                                    ("students", self.students, students)):
            if len(items) != len(unique):
                raise DataError(f"Two {what} have the same code.")
        semester_codes = {s.code for s in self.semesters}
        if len(semester_codes) != len(self.semesters):
            raise DataError("Two semesters have the same code.")

        # Majors are optional, for data written before they existed.
        self.majors = [self._major(item, subjects) for item in raw.get("majors", [])]
        major_codes = {m.code for m in self.majors}
        if len(major_codes) != len(self.majors):
            raise DataError("Two majors have the same code.")
        for student in self.students:
            if student.major and student.major not in major_codes:
                raise DataError(f"The student {student.code} names an unknown major.")

        self.classes: list[SchoolClass] = []
        seen: set[str] = set()
        for item in self._list(raw, "classes"):
            cls = self._class(item, semester_codes, subjects, teachers, students)
            if cls.id in seen:
                raise DataError(f"Two classes have the id {cls.id}.")
            seen.add(cls.id)
            self.classes.append(cls)

    @classmethod
    def from_file(cls, path: str | Path) -> "Catalogue":
        file = Path(path)
        try:
            raw = json.loads(file.read_text(encoding="utf-8"))
        except FileNotFoundError as exc:
            raise DataError(f"The data file {file} does not exist.") from exc
        except json.JSONDecodeError as exc:
            raise DataError(f"The data file {file} is not valid JSON: {exc}") from exc
        return cls(raw)

    def major(self, code: str) -> Major | None:
        return next((m for m in self.majors if m.code == code), None)

    def student(self, code: str) -> Person | None:
        return next((p for p in self.students if p.code == code), None)

    def teacher(self, code: str) -> Person | None:
        return next((p for p in self.teachers if p.code == code), None)

    def current_semester(self) -> Semester | None:
        return next((s for s in self.semesters if s.current), self.semesters[0] if self.semesters else None)

    def classes_of_student(self, code: str, semester: str) -> list[SchoolClass]:
        return [c for c in self.classes_of(semester) if any(s.code == code for s in c.students)]

    def classes_of_teacher(self, code: str, semester: str) -> list[SchoolClass]:
        return [c for c in self.classes_of(semester) if c.teacher.code == code]

    def semester(self, code: str) -> Semester | None:
        return next((s for s in self.semesters if s.code == code), None)

    def classes_of(self, semester: str) -> list[SchoolClass]:
        """The classes of a semester, by subject code and then group."""
        return sorted(
            (c for c in self.classes if c.semester == semester),
            key=lambda c: (c.subject.code, c.group, c.id),
        )

    def class_by_id(self, class_id: str) -> SchoolClass | None:
        return next((c for c in self.classes if c.id == class_id), None)

    def groups_of(self, semester: str) -> list[str]:
        return sorted({c.group for c in self.classes_of(semester)})

    # Checks of the single items.

    @staticmethod
    def _list(raw: dict, key: str) -> list:
        value = raw.get(key)
        if not isinstance(value, list):
            raise DataError(f'"{key}" must be a list.')
        return value

    @staticmethod
    def _text(item: dict, key: str, what: str) -> str:
        value = item.get(key) if isinstance(item, dict) else None
        if not isinstance(value, str) or not value.strip():
            raise DataError(f'A {what} has no "{key}".')
        return value.strip()

    @classmethod
    def _code(cls, item: dict, key: str, what: str) -> str:
        code = cls._text(item, key, what)
        if not CODE.match(code):
            raise DataError(f'The {what} code "{code}" may only have letters, digits, ".", "_" and "-".')
        return code

    @classmethod
    def _semester(cls, item: dict) -> Semester:
        code = cls._code(item, "code", "semester")
        start = cls._text(item, "startdate", "semester")
        end = cls._text(item, "enddate", "semester")
        if not DATE.match(start) or not DATE.match(end) or end < start:
            raise DataError(f"The dates of the semester {code} are wrong.")
        return Semester(code, cls._text(item, "name", "semester"), start, end, bool(item.get("current", False)))

    @classmethod
    def _subject(cls, item: dict) -> Subject:
        credits = item.get("credits", 0) if isinstance(item, dict) else 0
        if not isinstance(credits, int) or credits < 0:
            raise DataError("The credits of a subject must be a whole number.")
        return Subject(cls._code(item, "code", "subject"), cls._text(item, "name", "subject"), credits)

    @classmethod
    def _person(cls, item: dict, what: str) -> Person:
        def optional(key: str) -> str:
            value = item.get(key, "") if isinstance(item, dict) else ""
            return value.strip()[:MAX_GROUP] if isinstance(value, str) else ""

        return Person(
            cls._code(item, "code", what),
            cls._text(item, "lastname", what),
            cls._text(item, "firstname", what),
            optional("major"),
            optional("group"),
        )

    @classmethod
    def _major(cls, item: dict, subjects: dict) -> Major:
        code = cls._code(item, "code", "major")
        plan = item.get("plan", [])
        if not isinstance(plan, list):
            raise DataError(f"The plan of the major {code} must be a list.")
        terms = []
        for term in plan:
            label = cls._text(term, "label", "term")
            codes = term.get("subjects", [])
            if len(label) > 10 or not isinstance(codes, list) or any(c not in subjects for c in codes):
                raise DataError(f"The term {label} of the major {code} names an unknown subject.")
            terms.append(Term(label, tuple(subjects[c] for c in codes)))
        if len({t.label for t in terms}) != len(terms):
            raise DataError(f"The plan of the major {code} has a term twice.")

        def optional(key: str) -> str:
            value = item.get(key, "")
            return value.strip() if isinstance(value, str) else ""

        return Major(code, cls._text(item, "name", "major"), optional("department"), optional("school"), tuple(terms),
                     optional("short")[:MAX_GROUP])

    @classmethod
    def _lesson(cls, item: dict, class_id: str) -> Lesson:
        day = item.get("day") if isinstance(item, dict) else None
        start = item.get("start") if isinstance(item, dict) else None
        end = item.get("end") if isinstance(item, dict) else None
        if day not in DAYS or not isinstance(start, str) or not isinstance(end, str):
            raise DataError(f"A lesson of the class {class_id} has a wrong day or time.")
        if not TIME.match(start) or not TIME.match(end) or end <= start:
            raise DataError(f"A lesson of the class {class_id} has a wrong time.")
        room = item.get("room", "")
        return Lesson(day, start, end, room.strip() if isinstance(room, str) else "")

    @classmethod
    def _class(cls, item, semesters, subjects, teachers, students) -> SchoolClass:
        class_id = cls._code(item, "id", "class")
        semester = cls._text(item, "semester", "class")
        if semester not in semesters:
            raise DataError(f"The class {class_id} names an unknown semester.")
        subject = subjects.get(cls._text(item, "subject", "class"))
        teacher = teachers.get(cls._text(item, "teacher", "class"))
        if not subject or not teacher:
            raise DataError(f"The class {class_id} names an unknown subject or teacher.")
        codes = item.get("students", [])
        if not isinstance(codes, list) or any(c not in students for c in codes):
            raise DataError(f"The class {class_id} names an unknown student.")
        if len(set(codes)) != len(codes):
            raise DataError(f"The class {class_id} names a student twice.")
        schedule = item.get("schedule", [])
        if not isinstance(schedule, list):
            raise DataError(f"The timetable of the class {class_id} must be a list.")
        return SchoolClass(
            id=class_id,
            semester=semester,
            subject=subject,
            teacher=teacher,
            group=cls._text(item, "group", "class"),
            schedule=tuple(cls._lesson(lesson, class_id) for lesson in schedule),
            students=tuple(students[c] for c in codes),
        )
