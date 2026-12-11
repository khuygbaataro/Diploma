import json
import re

import pytest
from fastapi.testclient import TestClient

from darimaa_sis.admin import COOKIE, Auth, class_id_for, parse_codes, parse_schedule
from darimaa_sis.app import create_app
from darimaa_sis.config import DEFAULT_DATA, Settings
from darimaa_sis.data import Catalogue
from darimaa_sis.store import Store

TOKEN = "test-token"
PASSWORD = "test-password"
AUTH = {"Authorization": f"Bearer {TOKEN}"}


def make_client(tmp_path, **extra) -> TestClient:
    settings = Settings(api_token=TOKEN, admin_password=PASSWORD, save_file=tmp_path / "data.json", **extra)
    return TestClient(create_app(settings), follow_redirects=False)


@pytest.fixture
def client(tmp_path):
    return make_client(tmp_path)


def login(client: TestClient) -> None:
    response = client.post("/admin/login", data={"username": "admin", "password": PASSWORD})
    assert response.status_code == 303
    assert COOKIE in response.cookies


def csrf(client: TestClient, path: str) -> str:
    match = re.search(r"name=csrf value='([0-9a-f]+)'", client.get(path).text)
    assert match, path
    return match.group(1)


def saved(tmp_path) -> dict:
    return json.loads((tmp_path / "data.json").read_text(encoding="utf-8"))


def test_admin_needs_a_login(client):
    for path in ("/admin", "/admin/classes", "/admin/students", "/admin/classes/new"):
        response = client.get(path)
        assert response.status_code == 303
        assert response.headers["location"] == "/admin/login"
    assert client.post("/admin/students/new", data={"code": "x"}).headers["location"] == "/admin/login"
    assert "Сургалтын албанд нэвтрэх" in client.get("/admin/login").text


def test_admin_closed_without_a_password(tmp_path):
    client = TestClient(create_app(Settings(api_token=TOKEN)), follow_redirects=False)
    assert "SIS_ADMIN_PASSWORD" in client.get("/admin/login").text
    assert client.post("/admin/login", data={"username": "admin", "password": ""}).status_code == 403


def test_wrong_password_and_lock_out(client):
    response = client.post("/admin/login", data={"username": "admin", "password": "wrong"})
    assert response.status_code == 401
    assert "буруу" in response.text
    for _ in range(9):
        client.post("/admin/login", data={"username": "admin", "password": "wrong"})
    # Even the right password is refused while the address is locked out.
    assert client.post("/admin/login", data={"username": "admin", "password": PASSWORD}).status_code == 429


def test_login_dashboard_and_logout(client):
    login(client)
    page = client.get("/admin").text
    assert "Сургалтын алба" in page and "Ангиуд" in page and "Гарах" in page
    token = csrf(client, "/admin")
    response = client.post("/admin/logout", data={"csrf": token})
    assert response.status_code == 303
    assert client.get("/admin").status_code == 303


def test_forms_need_the_token(client, tmp_path):
    login(client)
    response = client.post("/admin/students/new", data={"code": "B270910099", "lastname": "A", "firstname": "B"})
    assert response.status_code == 403
    assert not (tmp_path / "data.json").exists()


def test_add_edit_and_delete_a_class(client, tmp_path):
    login(client)
    token = csrf(client, "/admin/classes/new")
    response = client.post("/admin/classes/new", data={
        "csrf": token, "id": "", "semester": "2026-1", "subject": "F.CSM101", "teacher": "F.CS01",
        "group": "SW-1C", "schedule": "Даваа 8:00-9:30 301\n5 14:00-15:30", "students": "b270910001, B270910002\nB270910001",
    })
    assert response.status_code == 303
    assert response.headers["location"] == "/admin/classes?semester=2026-1&done=saved"

    item = next(c for c in saved(tmp_path)["classes"] if c["id"] == "2026-1-F.CSM101-SW-1C")
    assert item["students"] == ["B270910001", "B270910002"]
    assert item["schedule"] == [{"day": 1, "start": "08:00", "end": "09:30", "room": "301"},
                                {"day": 5, "start": "14:00", "end": "15:30", "room": ""}]
    # The API gives the new class to Moodle at once.
    classes = client.get("/api/v1/semesters/2026-1/classes", headers=AUTH).json()["classes"]
    assert "2026-1-F.CSM101-SW-1C" in [c["id"] for c in classes]

    form = client.get("/admin/classes/2026-1-F.CSM101-SW-1C/edit").text
    assert "Даваа 08:00-09:30 301" in form
    token = csrf(client, "/admin/classes/2026-1-F.CSM101-SW-1C/edit")
    response = client.post("/admin/classes/2026-1-F.CSM101-SW-1C/edit", data={
        "csrf": token, "id": "ignored", "semester": "2026-1", "subject": "F.CSM101", "teacher": "F.CS02",
        "group": "SW-1C", "schedule": "", "students": "B270910003",
    })
    assert response.status_code == 303
    item = next(c for c in saved(tmp_path)["classes"] if c["id"] == "2026-1-F.CSM101-SW-1C")
    assert item["teacher"] == "F.CS02"
    assert item["students"] == ["B270910003"]

    token = csrf(client, "/admin/classes/2026-1-F.CSM101-SW-1C/delete")
    assert client.post("/admin/classes/2026-1-F.CSM101-SW-1C/delete", data={"csrf": token}).status_code == 303
    assert "2026-1-F.CSM101-SW-1C" not in [c["id"] for c in saved(tmp_path)["classes"]]


def test_class_form_errors(client, tmp_path):
    login(client)
    token = csrf(client, "/admin/classes/new")
    response = client.post("/admin/classes/new", data={
        "csrf": token, "id": "bad id", "semester": "2026-1", "subject": "NOPE", "teacher": "F.CS01",
        "group": "", "schedule": "Someday 8-9", "students": "B270910001 B270910404",
    })
    assert response.status_code == 400
    text = response.text
    for message in ("латин үсэг", "Хичээл сонгоно уу.", "Заавал бөглөнө.", "Хуваарийн 1-р мөр буруу",
                    "Ийм оюутан алга: B270910404"):
        assert message in text
    assert not (tmp_path / "data.json").exists()


def test_add_and_edit_a_student_and_a_subject(client, tmp_path):
    login(client)
    token = csrf(client, "/admin/students/new")
    response = client.post("/admin/students/new",
                           data={"csrf": token, "code": "B270910099", "lastname": "Дорж", "firstname": "Ану",
                                 "major": "09"})
    assert response.status_code == 303
    assert {"code": "B270910099", "lastname": "Дорж", "firstname": "Ану", "major": "09", "group": ""} in saved(tmp_path)["students"]

    # A code that exists, in other capitals, is refused.
    token = csrf(client, "/admin/students/new")
    response = client.post("/admin/students/new",
                           data={"csrf": token, "code": "b270910099", "lastname": "A", "firstname": "B"})
    assert response.status_code == 400
    assert "аль хэдийн" in response.text

    token = csrf(client, "/admin/subjects/S.CFM100/edit")
    response = client.post("/admin/subjects/S.CFM100/edit",
                           data={"csrf": token, "code": "CHANGED", "name": "Шинэ нэр", "credits": "5"})
    assert response.status_code == 303
    subject = next(s for s in saved(tmp_path)["subjects"] if s["code"] == "S.CFM100")
    assert subject == {"code": "S.CFM100", "name": "Шинэ нэр", "credits": 5}
    assert "Шинэ нэр" in client.get("/semesters/2026-1").text


def test_one_current_semester(client, tmp_path):
    login(client)
    token = csrf(client, "/admin/semesters/2026-2/edit")
    response = client.post("/admin/semesters/2026-2/edit", data={
        "csrf": token, "name": "Хавар", "startdate": "2027-01-26", "enddate": "2027-05-28", "current": "1",
    })
    assert response.status_code == 303
    current = {s["code"]: s["current"] for s in saved(tmp_path)["semesters"]}
    assert current == {"2026-1": False, "2026-2": True}

    token = csrf(client, "/admin/semesters/new")
    response = client.post("/admin/semesters/new", data={
        "csrf": token, "code": "2027-1", "name": "Намар", "startdate": "2027-09-01", "enddate": "2027-08-01",
    })
    assert response.status_code == 400
    assert "Дуусах огноо эхлэх огнооноос өмнө" in response.text


def test_delete_rules(client, tmp_path):
    login(client)
    # A teacher with classes cannot be deleted.
    assert "устгах боломжгүй" in client.get("/admin/teachers/F.CS01/delete").text
    token = csrf(client, "/admin")
    response = client.post("/admin/teachers/F.CS01/delete", data={"csrf": token})
    assert response.headers["location"] == "/admin/teachers/F.CS01/delete"
    assert not (tmp_path / "data.json").exists()

    # A student is taken off the class lists too.
    assert "ангийн жагсаалтаас хасагдана" in client.get("/admin/students/B270910001/delete").text
    token = csrf(client, "/admin/students/B270910001/delete")
    assert client.post("/admin/students/B270910001/delete", data={"csrf": token}).status_code == 303
    data = saved(tmp_path)
    assert "B270910001" not in [s["code"] for s in data["students"]]
    assert all("B270910001" not in c["students"] for c in data["classes"])


def test_admin_links_behind_a_proxy_path(tmp_path):
    client = make_client(tmp_path, base_path="/darimaa-sis")
    assert client.get("/admin").headers["location"] == "/darimaa-sis/admin/login"
    response = client.post("/admin/login", data={"username": "admin", "password": PASSWORD})
    assert response.headers["location"] == "/darimaa-sis/admin?done=in"
    assert "Path=/darimaa-sis/" in response.headers["set-cookie"]
    assert "HttpOnly" in response.headers["set-cookie"]
    assert "href='/darimaa-sis/admin'" in client.get("/").text


def test_saved_data_is_read_on_start(tmp_path, monkeypatch):
    client = make_client(tmp_path)
    login(client)
    token = csrf(client, "/admin/subjects/new")
    client.post("/admin/subjects/new", data={"csrf": token, "code": "XX101", "name": "Шинэ", "credits": "2"})
    monkeypatch.chdir(tmp_path)
    for name in ("SIS_DATA_FILE", "SIS_API_TOKEN"):
        monkeypatch.delenv(name, raising=False)
    settings = Settings.load(tmp_path / "missing.env")
    assert settings.data_file == tmp_path / "data.json"
    assert "XX101" in [s.code for s in Catalogue.from_file(settings.data_file).subjects]


def test_helpers():
    lessons, errors = parse_schedule("Пүрэв 10:00-11:30 Лаб 2\n\n2 9:40 – 11:10")
    assert errors == []
    assert lessons == [{"day": 4, "start": "10:00", "end": "11:30", "room": "Лаб 2"},
                       {"day": 2, "start": "09:40", "end": "11:10", "room": ""}]
    assert parse_schedule("Даваа 10:00-09:00")[1]
    assert parse_codes("A1, b2\nzz", ["a1", "B2"]) == (["a1", "B2"], ["zz"])
    assert class_id_for("2026-1", "SW101", "Япон 1", set()) == "2026-1-SW101-Yapon-1"
    assert class_id_for("2026-1", "S.MTM131", "ПХ27-1", set()) == "2026-1-S.MTM131-PH27-1"
    assert class_id_for("2026-1", "SW101", "1A", {"2026-1-sw101-1a"}) == "2026-1-SW101-1A-2"


def test_cookie_signature():
    auth = Auth(Settings(admin_password=PASSWORD, api_token=TOKEN))
    cookie = auth.make_cookie()
    assert auth.valid(cookie)
    assert not auth.valid(cookie[:-1] + ("0" if cookie[-1] != "0" else "1"))
    assert not auth.valid(auth.make_cookie(now=0))
    # A new password ends every login.
    assert not Auth(Settings(admin_password="other", api_token=TOKEN)).valid(cookie)


def test_store_refuses_broken_changes(tmp_path):
    store = Store(json.loads(DEFAULT_DATA.read_text(encoding="utf-8")), tmp_path / "data.json")
    with pytest.raises(Exception):
        store.change(lambda raw: raw["classes"][0].__setitem__("teacher", "nobody"))
    assert not (tmp_path / "data.json").exists()
    assert store.catalogue.classes[0].teacher.code != "nobody"


def test_add_and_edit_a_major_with_its_plan(client, tmp_path):
    login(client)
    token = csrf(client, "/admin/majors/new")
    response = client.post("/admin/majors/new", data={
        "csrf": token, "code": "05", "name": "Электроник", "department": "", "school": "",
        "plan": "1A: S.MTM131, S.PHM101\n1B: S.MTM132 NOPE\n1A: S.MLM101",
    })
    assert response.status_code == 400
    assert "ийм хичээл алга: NOPE" in response.text
    assert "Төлөвлөгөөний 3-р мөр буруу" in response.text

    response = client.post("/admin/majors/new", data={
        "csrf": token, "code": "05", "name": "Электроник", "department": "Электроникийн тэнхим", "school": "",
        "plan": "1A: S.MTM131, S.PHM101\n\n1B: S.MTM132;S.PHM102",
    })
    assert response.status_code == 303
    major = next(m for m in saved(tmp_path)["majors"] if m["code"] == "05")
    assert major["plan"] == [{"label": "1A", "subjects": ["S.MTM131", "S.PHM101"]},
                             {"label": "1B", "subjects": ["S.MTM132", "S.PHM102"]}]
    assert "1A: S.MTM131, S.PHM101" in client.get("/admin/majors/05/edit").text
    assert "Электроник" in client.get("/plan?major=05").text

    # A student of an unknown major is refused; a major with students cannot be deleted.
    token = csrf(client, "/admin/students/new")
    response = client.post("/admin/students/new", data={
        "csrf": token, "code": "B270510001", "lastname": "А", "firstname": "Б", "major": "99"})
    assert response.status_code == 400
    assert "Мэргэжил сонгоно уу." in response.text
    assert "оюутан ашиглаж байгаа" in client.get("/admin/majors/09/delete").text
    token = csrf(client, "/admin/majors/05/delete")
    assert client.post("/admin/majors/05/delete", data={"csrf": token}).status_code == 303
    assert "05" not in [m["code"] for m in saved(tmp_path)["majors"]]


def test_admin_pages_use_the_menu(client):
    login(client)
    page = client.get("/admin/teachers").text
    assert "class='menu-sub active' href='/admin/teachers'" in page
    assert "Гарах" in page and "admin" in page
    assert "F.CS01" in page


def test_moodle_users_csv(client):
    assert client.get("/admin/moodle-users.csv").headers["location"] == "/admin/login"
    login(client)
    assert "/admin/moodle-users.csv" in client.get("/admin").text
    response = client.get("/admin/moodle-users.csv")
    assert response.status_code == 200
    assert response.headers["content-type"].startswith("text/csv")
    assert "attachment" in response.headers["content-disposition"]
    lines = response.text.splitlines()
    assert lines[0] == "username,firstname,lastname,email,idnumber"
    assert "f.cs01,Сарангэрэл,Болд,f.cs01@example.invalid,F.CS01" in lines
    assert any(line.startswith("b270910001,") and line.endswith(",b270910001@example.invalid,B270910001")
               for line in lines)
    # 15 teachers and 80 students, each once.
    assert len(lines) == 1 + 15 + 80
