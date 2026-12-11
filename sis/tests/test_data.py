import copy
import json
import re

import pytest

from darimaa_sis.config import DEFAULT_DATA, Settings, load_env_file
from darimaa_sis.data import Catalogue, DataError


@pytest.fixture
def raw():
    return json.loads(DEFAULT_DATA.read_text(encoding="utf-8"))


def test_demo_data_is_valid_and_invented(raw):
    catalogue = Catalogue(raw)
    assert [s.code for s in catalogue.semesters] == ["2026-1", "2026-2"]
    assert len(catalogue.classes_of("2026-1")) == 31
    # Student codes: B, the year, the major, the class and a number, as in B270910001.
    assert all(re.fullmatch(r"B2[67](09|08|07|06)10\d{3}", p["code"]) for p in raw["students"])
    assert "B270910001" in [p.code for p in catalogue.students]
    # Teacher codes start with a department, as in F.CS01.
    assert all(re.fullmatch(r"[FS]\.[A-Z]{2}\d{2}", p["code"]) for p in raw["teachers"])
    assert [m.code for m in catalogue.majors] == ["09", "08", "07", "06"]


def test_curriculum(raw):
    catalogue = Catalogue(raw)
    software = catalogue.major("09")
    assert software.name == "Программ хангамжийн инженерчлэл"
    assert [t.label for t in software.plan] == ["1A", "1B", "2A", "2B", "3A", "3B", "4A", "4B"]
    assert software.plan[0].subjects[2].code == "S.CFM100"
    assert software.plan[0].credits == 14
    assert catalogue.student("B270910001").major == "09"
    assert catalogue.major("99") is None


def test_one_teacher_with_two_groups_of_a_subject(raw):
    catalogue = Catalogue(raw)
    math = [c for c in catalogue.classes_of("2026-1") if c.subject.code == "S.MTM131" and c.teacher.code == "S.MT01"]
    assert [c.group for c in math] == ["ПХ27-1", "ПХ27-2"]


def test_timetables_do_not_clash(raw):
    catalogue = Catalogue(raw)
    for semester in catalogue.semesters:
        seen = set()
        for cls in catalogue.classes_of(semester.code):
            for lesson in cls.schedule:
                for who in (cls.group, cls.teacher.code):
                    key = (who, lesson.day, lesson.start)
                    assert key not in seen, (semester.code, key)
                    seen.add(key)


def test_lookups(raw):
    catalogue = Catalogue(raw)
    cls = catalogue.class_by_id("2026-1-S.CFM100-PH27-1")
    assert cls.subject.name == "Программчлалын үндэс"
    assert cls.teacher.short_name == "Б.Сарангэрэл"
    assert cls.schedule[0].day_name == "Даваа"
    assert len(cls.students) == 15
    assert catalogue.class_by_id("nope") is None
    assert catalogue.semester("2030-1") is None
    assert "ПХ27-1" in catalogue.groups_of("2026-1")
    assert catalogue.current_semester().code == "2026-1"
    assert len(catalogue.classes_of_student("B270910001", "2026-1")) == 5
    assert len(catalogue.classes_of_teacher("F.CS01", "2026-1")) == 2
    assert catalogue.teacher("F.CS01").lastname == "Болд"

@pytest.mark.parametrize(
    "change, message",
    [
        (lambda r: r["classes"][0].update(semester="1999-1"), "unknown semester"),
        (lambda r: r["classes"][0].update(teacher="nobody"), "unknown subject or teacher"),
        (lambda r: r["classes"][0]["students"].append("nobody"), "unknown student"),
        (lambda r: r["classes"][0]["students"].append(r["classes"][0]["students"][0]), "twice"),
        (lambda r: r["classes"][1].update(id=r["classes"][0]["id"]), "Two classes"),
        (lambda r: r["classes"][0]["schedule"][0].update(day=9), "wrong day"),
        (lambda r: r["classes"][0]["schedule"][0].update(end="07:00"), "wrong time"),
        (lambda r: r["students"][0].update(code="bad code!"), "may only have"),
        (lambda r: r["semesters"][0].update(enddate="2000-01-01"), "dates"),
        (lambda r: r.pop("classes"), '"classes" must be a list'),
        (lambda r: r["students"][0].update(major="99"), "unknown major"),
        (lambda r: r["majors"][1].update(code="09"), "Two majors"),
        (lambda r: r["majors"][0]["plan"][0]["subjects"].append("NOPE"), "unknown subject"),
        (lambda r: r["majors"][0]["plan"][1].update(label="1A"), "a term twice"),
    ],
)
def test_broken_data_is_refused(raw, change, message):
    broken = copy.deepcopy(raw)
    change(broken)
    with pytest.raises(DataError, match=message):
        Catalogue(broken)


def test_missing_and_bad_files(tmp_path):
    with pytest.raises(DataError, match="does not exist"):
        Catalogue.from_file(tmp_path / "none.json")
    bad = tmp_path / "bad.json"
    bad.write_text("{", encoding="utf-8")
    with pytest.raises(DataError, match="not valid JSON"):
        Catalogue.from_file(bad)


def test_settings(tmp_path, monkeypatch):
    env = tmp_path / ".env"
    env.write_text("# comment\nSIS_API_TOKEN='from-file'\nSIS_DATA_FILE=/data/x.json\n", encoding="utf-8")
    monkeypatch.delenv("SIS_API_TOKEN", raising=False)
    monkeypatch.delenv("SIS_DATA_FILE", raising=False)
    assert load_env_file(env)["SIS_API_TOKEN"] == "from-file"
    settings = Settings.load(env)
    assert settings.api_token == "from-file"
    # The file does not exist yet: the demo data is read, and the admin pages save there.
    assert str(settings.save_file).replace("\\", "/").endswith("/data/x.json")
    assert settings.data_file == DEFAULT_DATA
    monkeypatch.setenv("SIS_API_TOKEN", "from-env")
    assert Settings.load(env).api_token == "from-env"
    assert Settings.load(tmp_path / "missing.env").data_file == DEFAULT_DATA


def test_base_path_setting(tmp_path, monkeypatch):
    from darimaa_sis.config import Settings, clean_base_path

    for name in ("SIS_API_TOKEN", "SIS_DATA_FILE", "SIS_BASE_PATH"):
        monkeypatch.delenv(name, raising=False)
    env = tmp_path / ".env"
    env.write_text("SIS_BASE_PATH=/darimaa-sis/\n", encoding="utf-8")
    assert Settings.load(env).base_path == "/darimaa-sis"
    assert clean_base_path("/") == ""
    assert clean_base_path(" darimaa-sis ") == "/darimaa-sis"


def test_data_without_majors_still_loads(raw):
    raw = copy.deepcopy(raw)
    del raw["majors"]
    for student in raw["students"]:
        del student["major"]
    catalogue = Catalogue(raw)
    assert catalogue.majors == []
    assert catalogue.student("B270910001").major == ""
