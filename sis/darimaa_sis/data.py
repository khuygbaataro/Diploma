"""The semesters, subjects, teachers, students and classes of the student information system.

Everything comes from one JSON file. The file is checked when it is read: every class must name a
known semester, subject, teacher and students, so the API never publishes a broken class.
"""

from __future__ import annotations

import json
import re
from dataclasses import dataclass
from pathlib import Path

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

    @property
    def short_name(self) -> str:
        """The usual Mongolian short form: the first letter of the last name, then the first name."""
        return f"{self.lastname[:1]}.{self.firstname}" if self.lastname else self.firstname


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
        self.semesters = [self._semester(item) for item in self._list(raw, "semesters")]
        subjects = {s.code: s for s in (self._subject(item) for item in self._list(raw, "subjects"))}
        teachers = {p.code: p for p in (self._person(item, "teacher") for item in self._list(raw, "teachers"))}
        students = {p.code: p for p in (self._person(item, "student") for item in self._list(raw, "students"))}
        semester_codes = {s.code for s in self.semesters}
        if len(semester_codes) != len(self.semesters):
            raise DataError("Two semesters have the same code.")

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
        return Person(
            cls._code(item, "code", what),
            cls._text(item, "lastname", what),
            cls._text(item, "firstname", what),
        )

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
