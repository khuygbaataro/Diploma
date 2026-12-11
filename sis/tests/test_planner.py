import copy
import json
import re

import pytest
from fastapi.testclient import TestClient

from darimaa_sis import planner
from darimaa_sis.admin import class_id_for
from darimaa_sis.app import create_app
from darimaa_sis.config import DEFAULT_DATA, Settings, clean_moodle_url
from darimaa_sis.data import Catalogue, Semester

PASSWORD = "test-password"


@pytest.fixture
def raw():
    return json.loads(DEFAULT_DATA.read_text(encoding="utf-8"))


@pytest.fixture
def client(tmp_path):
    settings = Settings(api_token="t", admin_password=PASSWORD, save_file=tmp_path / "data.json",
                        moodle_url="https://moodle.example.edu.mn")
    client = TestClient(create_app(settings), follow_redirects=False)
    assert client.post("/admin/login", data={"username": "admin", "password": PASSWORD}).status_code == 303
    return client


def csrf(client, path):
    return re.search(r"name=csrf value='([0-9a-f]+)'", client.get(path).text).group(1)


def saved(tmp_path):
    return json.loads((tmp_path / "data.json").read_text(encoding="utf-8"))


def test_season_and_cohort():
    autumn = Semester("2026-1", "Намар", "2026-09-01", "2026-12-25", True)
    spring = Semester("2026-2", "Хавар", "2027-01-26", "2027-05-28", False)
    assert planner.season(autumn) == (2026, "A")
    assert planner.season(spring) == (2026, "B")
    assert planner.course_year("2A", "A") == 2
    assert planner.course_year("2B", "A") is None
    assert planner.course_year("x", "A") is None
    assert planner.cohort(2026, 1) == "27"
    assert planner.cohort(2026, 2) == "26"


def test_rows_of_the_autumn(raw):
    rows = planner.rows(Catalogue(raw), "2026-1")
    by_code = {r.subject.code: r for r in rows}
    # Shared first-year maths: every first-year group of the four majors, and its two teachers.
    maths = by_code["S.MTM131"]
    assert maths.label == "1A"
    assert maths.terms == ["09 · 1A", "08 · 1A", "07 · 1A", "06 · 1A"]
    assert list(maths.groups) == ["КА27-1", "КУ27-1", "МТ27-1", "ПХ27-1", "ПХ27-2"]
    assert maths.students == 60
    assert maths.teachers == ["S.MT01", "S.MT02"]
    assert maths.planned
    # Second year: the 26 students.
    assert list(by_code["F.CSM203"].groups) == ["ПХ26-1"]
    # Third year has no students in the demo.
    assert by_code["F.CSM302"].groups == {}
    assert not by_code["F.CSM302"].planned
    assert [r.label for r in rows] == sorted(r.label for r in rows)
    # Spring gets the B terms.
    assert {r.label for r in planner.rows(Catalogue(raw), "2026-2")} == {"1B", "2B", "3B", "4B"}
    assert planner.rows(Catalogue(raw), "1999-1") == []


def test_group_from_the_major_when_students_have_none(raw):
    for student in raw["students"]:
        student.pop("group", None)
    rows = {r.subject.code: r for r in planner.rows(Catalogue(raw), "2026-1")}
    assert list(rows["F.CSA101"].groups) == ["ПХ27"]
    assert len(rows["F.CSA101"].groups["ПХ27"]) == 30


def test_apply(raw):
    catalogue = Catalogue(raw)
    rows = planner.rows(catalogue, "2026-1")
    data = copy.deepcopy(raw)
    new_id = lambda subject, group, taken: class_id_for("2026-1", subject, group, taken)  # noqa: E731
    chosen = {r.subject.code: "" for r in rows if r.planned}
    chosen["S.MTM131"] = "S.MT02"          # One teacher for all groups now.
    chosen["F.CSM302"] = "F.CS01"          # No students: refused.
    result = planner.apply(data, "2026-1", rows, chosen, new_id)
    assert result.errors == ["F.CSM302 Үйлдлийн систем: энэ курст оюутан алга."]

    del chosen["F.CSM302"]
    del chosen["S.MLM101"]                 # Not ticked: its classes go.
    chosen["F.CSA101"] = ""
    result = planner.apply(data, "2026-1", rows, chosen, new_id)
    assert result.errors == []
    assert result.removed == 5
    assert result.updated == 2
    assert result.created == 0
    classes = [c for c in data["classes"] if c["semester"] == "2026-1"]
    assert {c["teacher"] for c in classes if c["subject"] == "S.MTM131"} == {"S.MT02"}
    assert not any(c["subject"] == "S.MLM101" for c in classes)
    Catalogue(data)

    # A new subject for a group gets a class with all the group's students.
    data2 = copy.deepcopy(raw)
    data2["classes"] = [c for c in data2["classes"] if c["subject"] != "F.CSM203"]
    rows2 = planner.rows(Catalogue(data2), "2026-1")
    chosen2 = {r.subject.code: "" for r in rows2 if r.planned}
    chosen2["F.CSM203"] = ""
    assert planner.apply(copy.deepcopy(data2), "2026-1", rows2, chosen2, new_id).errors == [
        "F.CSM203 Өгөгдлийн бүтэц ба алгоритм: багш сонгоно уу."]
    chosen2["F.CSM203"] = "F.CS01"
    result = planner.apply(data2, "2026-1", rows2, chosen2, new_id)
    assert result.created == 1
    new = next(c for c in data2["classes"] if c["subject"] == "F.CSM203")
    assert new["id"] == "2026-1-F.CSM203-PH26-1"
    assert new["group"] == "ПХ26-1" and new["teacher"] == "F.CS01" and len(new["students"]) == 20
    Catalogue(data2)


def test_planner_page_and_save(client, tmp_path):
    page = client.get("/admin/planner?semester=2026-1").text
    assert "1A улирал" in page and "2A улирал" in page
    assert "name='on:S.MTM131' value=1 checked" in page
    assert "Одоогийн багш нар (S.MT01, S.MT02)" in page
    assert "Энэ курст оюутан алга" in page
    assert "https://moodle.example.edu.mn/local/darimaa/sis.php?semester=2026-1&amp;action=check" in page

    token = csrf(client, "/admin/planner?semester=2026-1")
    form = {"csrf": token, "on:S.MTM131": "1", "teacher:S.MTM131": "S.MT01", "on:F.CSM203": "1",
            "teacher:F.CSM203": ""}
    response = client.post("/admin/planner?semester=2026-1", data=form)
    assert response.status_code == 303
    assert response.headers["location"].startswith("/admin/planner?semester=2026-1&done=planned&c=0&u=")
    data = saved(tmp_path)
    autumn = [c for c in data["classes"] if c["semester"] == "2026-1"]
    assert {c["subject"] for c in autumn} == {"S.MTM131", "F.CSM203"}
    assert {c["teacher"] for c in autumn if c["subject"] == "S.MTM131"} == {"S.MT01"}
    # The spring is not touched.
    assert len([c for c in data["classes"] if c["semester"] == "2026-2"]) == 30
    assert "Хадгаллаа" in client.get(response.headers["location"]).text

    # A ticked subject without a teacher and without classes is refused, and the choices stay.
    token = csrf(client, "/admin/planner?semester=2026-1")
    response = client.post("/admin/planner?semester=2026-1",
                           data={"csrf": token, "on:S.MTM131": "1", "teacher:S.MTM131": "", "on:F.CSA101": "1"})
    assert response.status_code == 400
    assert "F.CSA101 Мэргэжлийн удиртгал: багш сонгоно уу." in response.text
    assert "name='on:F.CSA101' value=1 checked" in response.text

    assert client.post("/admin/planner?semester=2026-1", data={"on:S.MTM131": "1"}).status_code == 403


def test_dashboard_steps(client):
    page = client.get("/admin").text
    for text in ("Хичээл сонгох", "Moodle руу илгээх", "<b>14</b> / 14 хичээл сонгогдсон", "31</b> анги"):
        assert text in page
    assert "target=_blank rel=noopener" in page
    spring = client.get("/admin?semester=2026-2").text
    assert "semester=2026-2&amp;action=check" in spring


def test_no_moodle_button_without_the_address(tmp_path):
    client = TestClient(create_app(Settings(api_token="t", admin_password=PASSWORD)), follow_redirects=False)
    client.post("/admin/login", data={"username": "admin", "password": PASSWORD})
    page = client.get("/admin").text
    assert "SIS_MOODLE_URL" in page
    assert "local/darimaa/sis.php" not in page


def test_clean_moodle_url():
    assert clean_moodle_url(" https://moodle.example.edu.mn/ ") == "https://moodle.example.edu.mn"
    assert clean_moodle_url("javascript:alert(1)") == ""
    assert clean_moodle_url("https://x'onmouseover") == ""
    assert clean_moodle_url("") == ""
