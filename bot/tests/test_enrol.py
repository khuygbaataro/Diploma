"""Tests for enrolling students by code from the chat. All students are invented."""

import asyncio

from darimaa_bot import texts
from darimaa_bot.conversation import ENROL_TTL, Bot, intent, split_codes
from darimaa_bot.messenger import Incoming
from darimaa_bot.moodle import MoodleError

from .fakes import FakeMessenger, FakeMoodle, course

NOW = 1790000000.0
TEACHER = "tg-teacher"
STUDENT = "tg-student"


class Clock:
    def __init__(self) -> None:
        self.now = NOW

    def __call__(self) -> float:
        return self.now


def school(courses: int = 2) -> tuple[Bot, FakeMoodle, FakeMessenger, Clock]:
    moodle, messenger, clock = FakeMoodle(), FakeMessenger(), Clock()
    moodle.links[TEACHER] = 9
    moodle.links[STUDENT] = 7
    moodle.courses[9] = [course(12, "Биологи 101", students=25), course(13, "Хими", students=30)][:courses]
    moodle.accounts = {
        "sw26b001": {"fullname": "Anu Bold"},
        "sw26b002": {"fullname": "Bat Dorj", "courses": [12]},
        "sw26b003": {"fullname": "Saruul Od"},
        "ab23cd45": {"fullname": "Temuulen Gan"},  # looks like a link code
        "sw26b009": {"fullname": "Old Account", "nologin": True},
    }
    return Bot(moodle, messenger, clock=clock), moodle, messenger, clock


def say(bot: Bot, sender: str, words: str, key: str) -> None:
    asyncio.run(bot.handle(Incoming(sender, "text", text=words, key=key)))


def tap(bot: Bot, sender: str, payload: str, key: str) -> None:
    asyncio.run(bot.handle(Incoming(sender, "postback", payload=payload, key=key)))


def test_the_teacher_picks_a_course_pastes_codes_sees_the_preview_and_confirms():
    bot, moodle, messenger, _ = school()

    say(bot, TEACHER, texts.MENU_ENROL, "k1")
    reply = messenger.last()
    assert texts.COURSE_PICK_ENROL in reply.text
    assert [payload for _, payload in reply.quick_replies] == ["ENROL_COURSE:12", "ENROL_COURSE:13", "CANCEL"]

    tap(bot, TEACHER, "ENROL_COURSE:12", "k2")
    assert messenger.last().text == texts.ENROL_ASK.format(course="Биологи 101")

    # A column from Excel; one code looks like a link code, and must not link the chat.
    say(bot, TEACHER, "SW26B001\r\nsw26b002\nsw26b404\tAB23CD45\nsw26b009\nsw26b001", "k3")
    reply = messenger.last()
    assert "link_account" not in moodle.calls
    assert reply.text.splitlines()[:4] == [
        "«Биологи 101»: 6 код шалгалаа.",
        "✅ Элсүүлэх: 2",
        "• SW26B001 Anu Bold",
        "• AB23CD45 Temuulen Gan",
    ]
    assert "Аль хэдийн элссэн: 1" in reply.text
    assert "Давхар бичигдсэн код: 1" in reply.text
    assert "❓ Олдоогүй код (1): sw26b404" in reply.text
    assert "Бүртгэл нь хаагдсан, элсүүлэхгүй (1): sw26b009" in reply.text
    assert reply.text.endswith(texts.ENROL_CONFIRM.format(count=2))
    (yes, yes_payload), (no, no_payload) = reply.buttons
    assert (yes, no, no_payload) == (texts.YES_ENROL, texts.NO, "CANCEL")
    # Shown, not enrolled.
    assert moodle.enrolled == []

    tap(bot, TEACHER, yes_payload, "k4")
    assert moodle.enrolled == [(9, 12, ["SW26B001", "AB23CD45"])]
    assert messenger.last().text == texts.ENROL_DONE.format(count=2, course="Биологи 101")
    assert messenger.last().menu == bot.menu({"isteacher": True})

    # A second tap enrols nobody, and later text is no longer taken as codes.
    tap(bot, TEACHER, yes_payload, "k5")
    assert messenger.last().text == texts.ENROL_GONE
    assert len(moodle.enrolled) == 1
    say(bot, TEACHER, "sw26b003", "k6")
    assert moodle.calls.count("preview_enrolment") == 1


def test_codes_can_come_in_several_messages_and_one_course_needs_no_choice():
    bot, moodle, messenger, _ = school(courses=1)

    say(bot, TEACHER, "оюутан нэмэх", "k1")
    assert messenger.last().text == texts.ENROL_ASK.format(course="Биологи 101")

    say(bot, TEACHER, "sw26b001", "k2")
    assert "✅ Элсүүлэх: 1" in messenger.last().text
    say(bot, TEACHER, "sw26b003, sw26b404", "k3")
    reply = messenger.last()
    assert "«Биологи 101»: 3 код шалгалаа." in reply.text
    assert "✅ Элсүүлэх: 2" in reply.text

    tap(bot, TEACHER, reply.buttons[0][1], "k4")
    assert moodle.enrolled == [(9, 12, ["sw26b001", "sw26b003"])]


def test_the_preview_shows_at_most_fifteen_names():
    bot, moodle, messenger, _ = school(courses=1)
    for number in range(20):
        moodle.accounts[f"x{number:03d}"] = {"fullname": f"Student {number:03d}"}

    say(bot, TEACHER, "элсүүлэх", "k1")
    say(bot, TEACHER, " ".join(f"x{number:03d}" for number in range(20)), "k2")
    lines = messenger.last().text.splitlines()
    assert lines[1] == "✅ Элсүүлэх: 20"
    assert lines[2:17] == [f"• x{number:03d} Student {number:03d}" for number in range(15)]
    assert lines[17] == texts.ENROL_MORE.format(count=5)


def test_a_changed_course_enrols_nobody_and_shows_the_list_again():
    bot, moodle, messenger, _ = school(courses=1)
    say(bot, TEACHER, "элсүүлэх", "k1")
    say(bot, TEACHER, "sw26b001 sw26b003", "k2")
    old_yes = messenger.last().buttons[0][1]

    # Somebody enrolled one of them in Moodle meanwhile.
    moodle.accounts["sw26b003"]["courses"] = [12]
    tap(bot, TEACHER, old_yes, "k3")
    reply = messenger.last()
    assert moodle.enrolled == []
    assert reply.text.startswith(texts.ENROL_CHANGED)
    assert "✅ Элсүүлэх: 1" in reply.text

    # The old button does nothing; the new one enrols the one student left.
    tap(bot, TEACHER, old_yes, "k4")
    assert messenger.last().text == texts.ENROL_GONE
    say(bot, TEACHER, "элсүүлэх", "k5")
    say(bot, TEACHER, "sw26b001 sw26b003", "k6")
    tap(bot, TEACHER, messenger.last().buttons[0][1], "k7")
    assert moodle.enrolled == [(9, 12, ["sw26b001"])]


def test_cancel_too_many_codes_and_a_list_nobody_can_join():
    bot, moodle, messenger, clock = school(courses=1)

    say(bot, TEACHER, "элсүүлэх", "k1")
    say(bot, TEACHER, "sw26b002 sw26b404", "k2")
    reply = messenger.last()
    assert texts.ENROL_NOTHING in reply.text
    assert reply.buttons == [(texts.NO, "CANCEL")]

    say(bot, TEACHER, " ".join(f"c{number}" for number in range(501)), "k3")
    assert messenger.last().text == texts.ENROL_TOO_MANY
    assert moodle.calls.count("preview_enrolment") == 1

    say(bot, TEACHER, "болих", "k4")
    assert messenger.last().text == texts.CANCELLED
    say(bot, TEACHER, "sw26b001", "k5")
    assert moodle.calls.count("preview_enrolment") == 1

    # A list left alone for too long is forgotten.
    say(bot, TEACHER, "элсүүлэх", "k6")
    clock.now += ENROL_TTL + 1
    say(bot, TEACHER, "sw26b001", "k7")
    assert moodle.calls.count("preview_enrolment") == 1


def test_a_menu_tap_leaves_the_list():
    bot, moodle, messenger, _ = school(courses=1)
    say(bot, TEACHER, "элсүүлэх", "k1")
    say(bot, TEACHER, texts.MENU_HELP, "k2")
    assert messenger.last().text.startswith("Доорх цэснээс сонгоорой")
    say(bot, TEACHER, "sw26b001", "k3")
    assert "preview_enrolment" not in moodle.calls


def test_a_student_gets_nothing():
    bot, moodle, messenger, _ = school()

    say(bot, STUDENT, "оюутан нэмэх", "k1")
    assert "Элсүүлэх" not in messenger.last().text
    tap(bot, STUDENT, "ENROL_COURSE:12", "k2")
    assert messenger.last().text == texts.NO_PERMISSION
    tap(bot, STUDENT, "ENROL_YES:abcd1234", "k3")
    assert messenger.last().text == texts.NO_PERMISSION
    assert "preview_enrolment" not in moodle.calls and moodle.enrolled == []
    assert ("Оюутан нэмэх", "ENROL") not in bot.menu({"isteacher": False})


def test_moodle_refusals_and_an_old_plugin_end_the_list():
    bot, moodle, messenger, _ = school(courses=1)

    moodle.manual_off.add(12)
    say(bot, TEACHER, "элсүүлэх", "k1")
    say(bot, TEACHER, "sw26b001", "k2")
    assert messenger.last().text == texts.ENROL_NO_MANUAL
    say(bot, TEACHER, "sw26b001", "k3")
    assert moodle.calls.count("preview_enrolment") == 1

    async def old_plugin(*args, **kwargs):
        raise MoodleError("invalidrecord", "Can't find data record in database table external_functions.")

    moodle.manual_off.clear()
    moodle.preview_enrolment = old_plugin
    say(bot, TEACHER, "элсүүлэх", "k4")
    say(bot, TEACHER, "sw26b001", "k5")
    assert messenger.last().text == texts.PLUGIN_TOO_OLD


def test_a_teacher_with_many_courses_pages_through_them():
    bot, moodle, messenger, _ = school()
    moodle.courses[9] = [course(100 + number, f"Хичээл {number}", students=number) for number in range(1, 24)]

    say(bot, TEACHER, texts.MENU_ENROL, "k1")
    reply = messenger.last()
    assert reply.text.splitlines()[0] == "Таны хичээлүүд (1–10, нийт 23):"
    assert texts.COURSE_MORE.format(count=13) in reply.text
    payloads = [payload for _, payload in reply.quick_replies]
    assert payloads[:10] == [f"ENROL_COURSE:{100 + number}" for number in range(1, 11)]
    assert payloads[10:] == ["COURSES:ENROL:1", "CANCEL"]

    tap(bot, TEACHER, "COURSES:ENROL:1", "k2")
    reply = messenger.last()
    assert reply.text.splitlines()[:2] == ["Таны хичээлүүд (11–20, нийт 23):", "11. Хичээл 11 (11 оюутан)"]
    titles = [title for title, _ in reply.quick_replies]
    assert titles[0] == "11. Хичээл 11"
    assert titles[10:] == [texts.COURSE_PREV, texts.COURSE_NEXT, texts.NO]
    # Messenger shows at most 13 quick replies.
    assert len(reply.quick_replies) == 13

    tap(bot, TEACHER, "COURSES:ENROL:2", "k3")
    reply = messenger.last()
    assert reply.text.splitlines()[0] == "Таны хичээлүүд (21–23, нийт 23):"
    assert "Дараах" not in reply.text
    assert [payload for _, payload in reply.quick_replies] == [
        "ENROL_COURSE:121", "ENROL_COURSE:122", "ENROL_COURSE:123", "COURSES:ENROL:1", "CANCEL"]

    # A course on the last page can be chosen, and a page past the end shows the last one.
    tap(bot, TEACHER, "ENROL_COURSE:123", "k4")
    assert messenger.last().text == texts.ENROL_ASK.format(course="Хичээл 23")
    tap(bot, TEACHER, "COURSES:ATTENTION:9", "k5")
    assert messenger.last().quick_replies[0] == ("21. Хичээл 21", "ATTENTION_COURSE:121")

    # Ten courses or fewer need no pages, and students get no course list.
    moodle.courses[9] = moodle.courses[9][:10]
    say(bot, TEACHER, texts.MENU_ENROL, "k6")
    assert messenger.last().text.splitlines()[0] == texts.COURSE_PICK_HEADER
    assert "COURSES:ENROL:1" not in [payload for _, payload in messenger.last().quick_replies]
    tap(bot, STUDENT, "COURSES:ENROL:1", "k7")
    assert "Хичээл" not in messenger.last().text


def test_words_and_codes():
    assert intent("оюутан нэмэх") == "ENROL"
    assert intent("Elsuuleh") == "ENROL"
    assert intent(texts.MENU_ENROL) == "ENROL"
    assert split_codes("a1\tB2\r\n\r\n c3 ,d4;e5") == ["a1", "B2", "c3", "d4", "e5"]
    assert all(len(title) <= 20 for title in (texts.MENU_ENROL, texts.YES_ENROL))
