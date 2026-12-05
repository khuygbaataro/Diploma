<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_darimaa\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for matching pasted student codes to accounts.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(enrol_by_code::class)]
final class enrol_by_code_test extends \advanced_testcase {
    /**
     * Returns the codes of each category.
     *
     * @param array $result A result of enrol_by_code::match().
     * @return array Codes keyed by category.
     */
    private function codes(array $result): array {
        return array_map(static fn(array $rows): array => array_column($rows, 'code'), $result);
    }

    /**
     * Makes a course with invented students in every state that matters.
     *
     * @return array The course and the users keyed by username.
     */
    private function create_students(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $users = [];
        foreach (['sw26b001', 'sw26b002', 'sw26b003', 'sw26b006'] as $username) {
            $users[$username] = $generator->create_user(['username' => $username, 'firstname' => 'Anu', 'lastname' => $username]);
        }
        $users['sw26b004'] = $generator->create_user(['username' => 'sw26b004', 'suspended' => 1]);
        $users['sw26b005'] = $generator->create_user(['username' => 'sw26b005', 'auth' => 'nologin']);
        $generator->enrol_user($users['sw26b002']->id, $course->id, 'student');
        $generator->enrol_user($users['sw26b003']->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        // Enrolled once, but the enrolment ended yesterday.
        $generator->enrol_user($users['sw26b006']->id, $course->id, 'student', 'manual', time() - 10 * DAYSECS, time() - DAYSECS);
        return [$course, $users];
    }

    /**
     * Every code lands in its category, without regard to capital letters, and nobody is enrolled.
     */
    public function test_every_category(): void {
        $this->resetAfterTest();
        [$course, $users] = $this->create_students();

        $result = enrol_by_code::match($course, "SW26B001\nsw26b002\nsw26b003\nsw26b404\nsw26b004\nsw26b005\nsw26b006\nsw26b001");

        $this->assertSame([
            enrol_by_code::TOENROL => ['SW26B001'],
            enrol_by_code::ENROLLED => ['sw26b002'],
            enrol_by_code::SUSPENDED => ['sw26b003', 'sw26b006'],
            enrol_by_code::NOTFOUND => ['sw26b404'],
            enrol_by_code::NOLOGIN => ['sw26b004', 'sw26b005'],
            enrol_by_code::MULTIPLE => [],
            enrol_by_code::REPEATED => ['sw26b001'],
        ], $this->codes($result));
        $this->assertSame((int) $users['sw26b001']->id, $result[enrol_by_code::TOENROL][0]['userid']);
        $this->assertSame('Anu sw26b001', $result[enrol_by_code::TOENROL][0]['fullname']);
        $this->assertFalse(is_enrolled(\core\context\course::instance($course->id), $users['sw26b001']));
    }

    /**
     * A column copied from Excel: tabs, Windows line ends, blank lines, commas and spaces.
     */
    public function test_excel_style_input(): void {
        $this->resetAfterTest();
        [$course] = $this->create_students();

        $this->assertSame(['a1', 'B2', 'c3', 'd4', 'e5'], enrol_by_code::split_codes("a1\tB2\r\n\r\n  c3 ,d4;\r\ne5\t\n"));
        $result = enrol_by_code::match($course, "sw26b001\t\r\n\r\n\r\nsw26b404\r\n");
        $this->assertSame(['sw26b001'], $this->codes($result)[enrol_by_code::TOENROL]);
        $this->assertSame(['sw26b404'], $this->codes($result)[enrol_by_code::NOTFOUND]);
        $this->assertSame(array_fill_keys(enrol_by_code::CATEGORIES, []), enrol_by_code::match($course, " \n\t "));
    }

    /**
     * A code shared by two accounts enrols nobody. The ID number and a profile field can hold the code.
     */
    public function test_other_code_fields_and_multiple_accounts(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $one = $generator->create_user(['idnumber' => 'ID-7']);
        $generator->create_user(['idnumber' => 'id-8']);
        $generator->create_user(['idnumber' => 'ID-8']);

        set_config('studentcodefield', 'idnumber', 'local_darimaa');
        $codes = $this->codes(enrol_by_code::match($course, "id-7 ID-8 {$one->username}"));
        $this->assertSame(['id-7'], $codes[enrol_by_code::TOENROL]);
        $this->assertSame(['ID-8'], $codes[enrol_by_code::MULTIPLE]);
        $this->assertSame([$one->username], $codes[enrol_by_code::NOTFOUND]);

        $field = $generator->create_custom_profile_field([
            'shortname' => 'studentno',
            'name' => 'Student number',
            'datatype' => 'text',
        ]);
        $DB->insert_record('user_info_data', [
            'userid' => $one->id,
            'fieldid' => $field->id,
            'data' => 'BIO-501',
            'dataformat' => 0,
        ]);
        set_config('studentcodefield', student_code::PROFILE_PREFIX . 'studentno', 'local_darimaa');
        $result = enrol_by_code::match($course, 'bio-501 ID-7');
        $this->assertSame(['bio-501'], $this->codes($result)[enrol_by_code::TOENROL]);
        $this->assertSame((int) $one->id, $result[enrol_by_code::TOENROL][0]['userid']);
        $this->assertSame(['ID-7'], $this->codes($result)[enrol_by_code::NOTFOUND]);
    }

    /**
     * Only the students to enrol are enrolled, as students, with manual enrolment and into the group.
     * Other enrolments stay as they were, and the events are triggered.
     */
    public function test_enrol_into_group(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $users] = $this->create_students();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $context = \core\context\course::instance($course->id);
        $this->setUser($teacher);

        $sink = $this->redirectEvents();
        $done = enrol_by_code::enrol($course, $teacher, "sw26b001\nsw26b002\nsw26b003\nsw26b404\nsw26b004", 1, (int) $group->id);
        $events = $sink->get_events();
        $sink->close();

        $this->assertFalse($done['changed']);
        $this->assertSame(1, $done['enrolled']);
        $this->assertTrue(is_enrolled($context, $users['sw26b001'], '', true));
        $this->assertTrue(groups_is_member($group->id, $users['sw26b001']->id));
        $studentrole = enrol_by_code::get_student_role();
        $this->assertTrue(user_has_role_assignment($users['sw26b001']->id, $studentrole->id, $context->id));
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('user_enrolments', ['enrolid' => $manual->id, 'userid' => $users['sw26b001']->id]));

        // Nobody else changed: the suspended enrolment stays suspended, the suspended account is not enrolled.
        $this->assertFalse(is_enrolled($context, $users['sw26b003'], '', true));
        $this->assertFalse(is_enrolled($context, $users['sw26b004']));
        $this->assertFalse(groups_is_member($group->id, $users['sw26b002']->id));

        $names = array_map(static fn($event): string => get_class($event), $events);
        $this->assertContains(\core\event\user_enrolment_created::class, $names);
        $ours = array_values(array_filter(
            $events,
            static fn($event): bool => $event instanceof \local_darimaa\event\students_enrolled
        ));
        $this->assertCount(1, $ours);
        $this->assertSame(1, $ours[0]->other['count']);
        $this->assertEquals($teacher->id, $ours[0]->userid);
    }

    /**
     * Moodle sends the course welcome message after the enrolment is saved. When the message cannot
     * be sent, here by email to a student without an email address, the students stay enrolled and
     * the result says so.
     */
    public function test_a_failed_welcome_message_does_not_hide_the_enrolment(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $users] = $this->create_students();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = \core\context\course::instance($course->id);
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $DB->set_field('enrol', 'customint1', ENROL_SEND_EMAIL_FROM_COURSE_CONTACT, ['id' => $manual->id]);
        $DB->set_field('user', 'email', '', ['id' => $users['sw26b001']->id]);
        $this->setUser($teacher);

        $done = enrol_by_code::enrol($course, $teacher, 'sw26b001', 1);

        $this->assertFalse($done['changed']);
        $this->assertSame(1, $done['enrolled']);
        $this->assertTrue(is_enrolled($context, $users['sw26b001'], '', true));
        $messages = array_column($this->getDebuggingMessages(), 'message');
        $failed = preg_grep('/^Error calling message processor/', $messages);
        $ours = preg_grep('/^The students were enrolled, but a message/', $messages);
        // In the PostgreSQL test runs Moodle does not get as far as sending the message, so nothing fails there.
        if ($DB->get_dbfamily() === 'mysql') {
            $this->assertNotEmpty($failed);
        }
        $this->assertCount($failed ? 1 : 0, $ours);
        $this->resetDebugging();
    }

    /**
     * When the list no longer gives the number the teacher saw, nobody is enrolled.
     */
    public function test_expected_mismatch_enrols_nobody(): void {
        $this->resetAfterTest();
        [$course, $users] = $this->create_students();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $done = enrol_by_code::enrol($course, $teacher, 'sw26b001 sw26b404', 2);

        $this->assertTrue($done['changed']);
        $this->assertSame(0, $done['enrolled']);
        $this->assertSame(['sw26b001'], $this->codes($done['result'])[enrol_by_code::TOENROL]);
        $this->assertFalse(is_enrolled(\core\context\course::instance($course->id), $users['sw26b001']));
    }

    /**
     * Without an active manual enrolment method nobody is enrolled. Students and teachers of other
     * courses may not enrol, and a group of another course is refused.
     */
    public function test_refusals(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        [$course, $users] = $this->create_students();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_course();
        $otherteacher = $generator->create_and_enrol($other, 'editingteacher');
        $othergroup = $generator->create_group(['courseid' => $other->id]);

        foreach ([$student, $otherteacher] as $caller) {
            $this->setUser($caller);
            $this->assertFalse(enrol_by_code::can_enrol($course, $caller));
            try {
                enrol_by_code::enrol($course, $caller, 'sw26b001', 1);
                $this->fail('A user without the right enrolled a student');
            } catch (\core\exception\required_capability_exception $exception) {
                $this->assertSame('nopermissions', $exception->errorcode);
            }
        }

        $this->setUser($teacher);
        $this->assertTrue(enrol_by_code::can_enrol($course, $teacher));
        try {
            enrol_by_code::enrol($course, $teacher, 'sw26b001', 1, (int) $othergroup->id);
            $this->fail('A group of another course was used');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertSame('invalidparameter', $exception->errorcode);
        }

        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['courseid' => $course->id, 'enrol' => 'manual']);
        $this->assertNull(enrol_by_code::get_manual_instance($course));
        try {
            enrol_by_code::enrol($course, $teacher, 'sw26b001', 1);
            $this->fail('A student was enrolled without manual enrolment');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertSame('enrol_nomanual', $exception->errorcode);
        }
        $this->assertFalse(is_enrolled(\core\context\course::instance($course->id), $users['sw26b001']));
    }

    /**
     * A list of 500 codes is matched, a longer one is refused. The guest account is never found.
     */
    public function test_limit_and_guest(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $codes = array_map(static fn(int $n): string => sprintf('x%04d', $n), range(1, enrol_by_code::MAX_CODES));
        $result = enrol_by_code::match($course, implode("\n", $codes));
        $this->assertCount(enrol_by_code::MAX_CODES, $result[enrol_by_code::NOTFOUND]);

        try {
            enrol_by_code::match($course, implode("\n", $codes) . "\nx9999");
            $this->fail('More than 500 codes were matched');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertSame('enrol_toomany', $exception->errorcode);
        }

        $this->assertSame(['guest'], $this->codes(enrol_by_code::match($course, 'guest'))[enrol_by_code::NOTFOUND]);
    }
}
