"""The semester planner: which subjects of the curriculum run this semester, and who teaches them.

The training office ticks the subjects of the semester and picks a teacher for each. The planner
then makes one class for every group that studies the subject, with all the students of the group:
in this demo the students do not choose, they are put into the classes of their curriculum.

Which subjects: a semester that starts from August on is the autumn (A) of an academic year, any
other the spring (B). Its terms are 1A, 2A, 3A, 4A (or the B ones). The students of term nA are the
ones whose code has the year of that course: in 2026–2027 the first year is 27, the second 26 and so
on, as in B270910001 (year 27, major 09).
"""

from __future__ import annotations

import re
from dataclasses import dataclass, field
from datetime import date

from .data import Catalogue, Semester, Subject


@dataclass
class Row:
    """One subject of the semester."""

    subject: Subject
    # Where the curriculum has it, such as ["09 · 1A", "08 · 1A"].
    terms: list[str] = field(default_factory=list)
    # The groups that study it, with their student codes.
    groups: dict[str, list[str]] = field(default_factory=dict)
    # Teachers of the classes the subject already has in the semester, for those groups.
    teachers: list[str] = field(default_factory=list)
    # Whether the subject already has a class in the semester.
    planned: bool = False
    # The first term label, for sorting and headings.
    label: str = ""

    @property
    def students(self) -> int:
        return sum(len(codes) for codes in self.groups.values())


def season(semester: Semester) -> tuple[int, str]:
    """The first year of the academic year, and A (autumn) or B (spring)."""
    start = date.fromisoformat(semester.startdate)
    if start.month >= 8:
        return start.year, "A"
    return start.year - 1, "B"


def course_year(label: str, letter: str) -> int | None:
    """The course year of a term label such as 2A, or None when the label is not of this season."""
    match = re.fullmatch(r"([1-9])([AB])", label.strip().upper())
    if not match or match.group(2) != letter:
        return None
    return int(match.group(1))


def cohort(first_year: int, year_of_course: int) -> str:
    """The two digits in the student codes of a course year: 2026, first year -> 27."""
    return f"{(first_year + 1 - (year_of_course - 1)) % 100:02d}"


def rows(catalogue: Catalogue, semester_code: str) -> list[Row]:
    """The subjects of the semester's terms, in curriculum order, with groups and current classes."""
    semester = catalogue.semester(semester_code)
    if semester is None:
        return []
    first_year, letter = season(semester)
    found: dict[str, Row] = {}
    for major in catalogue.majors:
        for term in major.plan:
            year = course_year(term.label, letter)
            if year is None:
                continue
            digits = cohort(first_year, year)
            groups: dict[str, list[str]] = {}
            for student in catalogue.students:
                if student.major == major.code and student.code[1:3] == digits:
                    name = student.group or f"{major.short or major.code}{digits}"
                    groups.setdefault(name, []).append(student.code)
            for subject in term.subjects:
                row = found.setdefault(subject.code, Row(subject, label=term.label))
                row.terms.append(f"{major.code} · {term.label}")
                for name, codes in groups.items():
                    row.groups.setdefault(name, []).extend(codes)

    classes = catalogue.classes_of(semester_code)
    for row in found.values():
        mine = [c for c in classes if c.subject.code == row.subject.code]
        row.planned = bool(mine)
        row.teachers = sorted({c.teacher.code for c in mine if c.group in row.groups})
        row.groups = dict(sorted(row.groups.items()))
    order = {label: n for n, label in enumerate(sorted({r.label for r in found.values()}))}
    return sorted(found.values(), key=lambda r: order[r.label])


@dataclass
class Result:
    created: int = 0
    updated: int = 0
    removed: int = 0
    errors: list[str] = field(default_factory=list)


def apply(raw: dict, semester_code: str, plan: list[Row], chosen: dict[str, str], new_id) -> Result:
    """Changes raw (the data file as a dict) to match the choices.

    chosen maps each ticked subject code to a teacher code, or to "" to keep the teachers it has.
    A subject that is not ticked loses its classes for the planner's groups. new_id(subject, group,
    taken) makes a free class id. Nothing is changed when there are errors.
    """
    result = Result()
    teachers = {t["code"] for t in raw["teachers"]}
    for row in plan:
        if row.subject.code in chosen and chosen[row.subject.code] and chosen[row.subject.code] not in teachers:
            result.errors.append(f"{row.subject.code}: ийм багш алга.")
        if row.subject.code in chosen and not chosen[row.subject.code] and not row.teachers:
            result.errors.append(f"{row.subject.code} {row.subject.name}: багш сонгоно уу.")
        if row.subject.code in chosen and not row.groups:
            result.errors.append(f"{row.subject.code} {row.subject.name}: энэ курст оюутан алга.")
    if result.errors:
        return result

    taken = {c["id"].lower() for c in raw["classes"]}
    for row in plan:
        mine = [c for c in raw["classes"]
                if c.get("semester") == semester_code and c.get("subject") == row.subject.code
                and c.get("group") in row.groups]
        if row.subject.code not in chosen:
            if mine:
                ids = {c["id"] for c in mine}
                raw["classes"] = [c for c in raw["classes"] if c["id"] not in ids]
                result.removed += len(mine)
            continue
        teacher = chosen[row.subject.code]
        by_group = {c["group"]: c for c in mine}
        for group, codes in row.groups.items():
            item = by_group.get(group)
            if item is None:
                class_id = new_id(row.subject.code, group, taken)
                taken.add(class_id.lower())
                raw["classes"].append({
                    "id": class_id, "semester": semester_code, "subject": row.subject.code,
                    "teacher": teacher or row.teachers[0], "group": group, "schedule": [], "students": list(codes),
                })
                result.created += 1
                continue
            students = list(dict.fromkeys(item.get("students", []) + codes))
            if (teacher and item["teacher"] != teacher) or students != item.get("students", []):
                if teacher:
                    item["teacher"] = teacher
                item["students"] = students
                result.updated += 1
    return result
