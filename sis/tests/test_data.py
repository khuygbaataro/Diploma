import copy
import json

import pytest

from darimaa_sis.config import DEFAULT_DATA, Settings, load_env_file
from darimaa_sis.data import Catalogue, DataError


@pytest.fixture
def raw():
    return json.loads(DEFAULT_DATA.read_text(encoding="utf-8"))


def test_demo_data_is_valid_and_invented(raw):
    catalogue = Catalogue(raw)
    assert [s.code for s in catalogue.semesters] == ["2026-1", "2026-2"]
    assert len(catalogue.classes_of("2026-1")) == 6
    # Only demo codes: they match the demo accounts of tools/demo and no real person.
    codes = [p["code"] for p in raw["students"] + raw["teachers"]]
    assert all(code.startswith("demo26") for code in codes)


def test_one_teacher_with_two_groups_of_a_subject(raw):
    catalogue = Catalogue(raw)
    sw101 = [c for c in catalogue.classes_of("2026-1") if c.subject.code == "SW101"]
    assert {c.teacher.code for c in sw101} == {"demo26teacher"}
    assert [c.group for c in sw101] == ["SW-1A", "SW-1B"]


def test_lookups(raw):
    catalogue = Catalogue(raw)
    cls = catalogue.class_by_id("2026-1-SW201-2A")
    assert cls.subject.name == "Өгөгдлийн сан"
    assert cls.teacher.short_name == "Б.Сарангэрэл"
    assert cls.schedule[0].day_name == "Мягмар"
    assert catalogue.class_by_id("nope") is None
    assert catalogue.semester("2030-1") is None
    assert "SW-1A" in catalogue.groups_of("2026-1")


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
    assert str(settings.data_file).replace("\\", "/").endswith("/data/x.json")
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
