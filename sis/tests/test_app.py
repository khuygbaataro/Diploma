import pytest
from fastapi.testclient import TestClient

from darimaa_sis.app import create_app
from darimaa_sis.config import Settings

TOKEN = "test-token"
AUTH = {"Authorization": f"Bearer {TOKEN}"}


@pytest.fixture
def client():
    return TestClient(create_app(Settings(api_token=TOKEN)))


def test_health(client):
    assert client.get("/healthz").json() == {"ok": True}


def test_api_needs_the_token(client):
    assert client.get("/api/v1/semesters").status_code == 401
    assert client.get("/api/v1/semesters", headers={"Authorization": "Bearer wrong"}).status_code == 401
    assert client.get("/api/v1/semesters", headers={"Authorization": TOKEN}).status_code == 401


def test_api_is_closed_without_a_token_setting():
    client = TestClient(create_app(Settings(api_token="")))
    response = client.get("/api/v1/semesters", headers={"Authorization": "Bearer "})
    assert response.status_code == 503
    assert "SIS_API_TOKEN" in response.json()["error"]


def test_api_semesters(client):
    semesters = client.get("/api/v1/semesters", headers=AUTH).json()["semesters"]
    assert semesters[0] == {
        "code": "2026-1",
        "name": "2026–2027 оны хичээлийн жил, намар",
        "startdate": "2026-09-01",
        "enddate": "2026-12-25",
        "current": True,
    }


def test_api_classes(client):
    body = client.get("/api/v1/semesters/2026-1/classes", headers=AUTH).json()
    assert body["semester"]["code"] == "2026-1"
    first = body["classes"][0]
    assert set(first) == {"id", "subject", "teacher", "group", "schedule", "students"}
    assert set(first["teacher"]) == {"code", "lastname", "firstname"}
    assert set(first["students"][0]) == {"code", "lastname", "firstname"}
    assert set(first["schedule"][0]) == {"day", "start", "end", "room"}
    assert [c["id"] for c in body["classes"]] == sorted(
        [c["id"] for c in body["classes"]], key=lambda i: (i.split("-")[2], i)
    )


def test_api_unknown_semester(client):
    response = client.get("/api/v1/semesters/1999-1/classes", headers=AUTH)
    assert response.status_code == 404
    assert response.json() == {"error": "No such semester."}


def test_pages(client):
    home = client.get("/")
    assert home.status_code == 200
    assert "Оюутны веб" in home.text and "демо" in home.text
    assert "зохиомол" in home.text
    assert "Сургалтын төлөвлөгөө" in home.text
    semester = client.get("/semesters/2026-1").text
    assert "Программчлалын үндэс" in semester
    assert "Б.Сарангэрэл" in semester
    schedule = client.get("/semesters/2026-1/schedule?group=ПХ27-1").text
    assert "Даваа" in schedule and "Программчлалын үндэс" in schedule
    assert "Мэдээллийн технологийн удиртгал" not in schedule
    cls = client.get("/classes/2026-1-S.CFM100-PH27-1").text
    assert "B270910001" in cls
    assert "Оюутнууд (15)" in cls


def test_plan_page(client):
    page = client.get("/plan").text
    assert "Программ хангамжийн инженерчлэл" in page
    assert "1A улирал" in page and "4B улирал" in page
    assert "S.CFM100" in page and "Нийт кредит" in page
    other = client.get("/plan?major=06").text
    assert "Кибер аюулгүй байдлын удиртгал" in other
    assert "Бакалаврын дипломын төсөл" not in other
    # An unknown major shows the first one.
    assert "Программ хангамжийн инженерчлэл" in client.get("/plan?major=99").text


def test_student_and_teacher_pages(client):
    student = client.get("/students/B270910001").text
    assert "ПРОГРАММ ХАНГАМЖИЙН ИНЖЕНЕРЧЛЭЛ" in student
    assert "5 хичээл, 14 кредит" in student
    assert "Программчлалын үндэс" in student
    spring = client.get("/students/B270910001?semester=2026-2").text
    assert "Объект хандлагат программчлал" in spring
    teacher = client.get("/teachers/F.CS01").text
    assert "Ангиуд (2)" in teacher and "Өгөгдлийн бүтэц ба алгоритм" in teacher
    assert "F.CS01" in client.get("/teachers").text
    assert client.get("/students/B000000000").status_code == 404
    assert client.get("/teachers/nobody").status_code == 404


def test_student_search(client):
    assert "B270610001" in client.get("/students?q=b2706").text
    assert "/students/B270910001" not in client.get("/students?q=b2706").text
    everyone = client.get("/students").text
    assert "эхний 50" in everyone
    assert "Олдсонгүй" in client.get("/students?q=zzzz").text
    assert "&lt;b&gt;" in client.get("/students?q=<b>").text


def test_pages_need_no_token_and_escape_text(client):
    assert client.get("/classes/2026-1-S.CFM100-PH27-1").status_code == 200
    missing = client.get("/classes/%3Cscript%3E")
    assert missing.status_code == 404
    assert "<script>" not in missing.text


def test_ui_helpers():
    from datetime import date

    from darimaa_sis.data import Semester
    from darimaa_sis.ui import mongolian_date, roman, week_of

    assert mongolian_date(date(2026, 12, 11)) == "2026 оны арван хоёрдугаар сарын 11, Баасан гараг"
    assert [roman(n) for n in (1, 4, 9, 15, 16)] == ["I", "IV", "IX", "XV", "XVI"]
    semester = Semester("2026-1", "Намар", "2026-09-01", "2026-12-25", True)
    assert week_of(semester, date(2026, 9, 1)) == 1
    assert week_of(semester, date(2026, 12, 11)) == 15
    assert week_of(semester, date(2027, 1, 5)) is None
    assert week_of(None, date(2026, 9, 1)) is None


def test_pages_behind_a_proxy_path():
    client = TestClient(create_app(Settings(api_token=TOKEN, base_path="darimaa-sis/")))
    home = client.get("/").text
    assert "href='/darimaa-sis/semesters/2026-1'" in home
    assert "href='/darimaa-sis/'" in home
    semester = client.get("/semesters/2026-1").text
    assert "href='/darimaa-sis/classes/" in semester
    assert "href='/darimaa-sis/semesters/2026-1/schedule'" in semester
    assert "href='/semesters/" not in semester
    # The API does not change: the proxy takes the path off before the request arrives.
    assert client.get("/api/v1/semesters", headers=AUTH).status_code == 200


def test_pages_at_the_root(client):
    assert "href='/semesters/2026-1'" in client.get("/").text
