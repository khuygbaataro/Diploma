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
    assert "Оюутны веб (демо)" in home.text
    assert "зохиомол" in home.text
    semester = client.get("/semesters/2026-1").text
    assert "Программчлалын үндэс" in semester
    assert "Б.Сарангэрэл" in semester
    schedule = client.get("/semesters/2026-1/schedule?group=SW-1A").text
    assert "Даваа" in schedule and "Программчлалын үндэс" in schedule
    assert "Япон хэл I" not in schedule
    cls = client.get("/classes/2026-1-SW101-1A").text
    assert "demo26b001" in cls
    assert "Оюутнууд (10)" in cls


def test_pages_need_no_token_and_escape_text(client):
    assert client.get("/classes/2026-1-SW101-1A").status_code == 200
    missing = client.get("/classes/%3Cscript%3E")
    assert missing.status_code == 404
    assert "<script>" not in missing.text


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
