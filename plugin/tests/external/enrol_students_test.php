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

namespace local_darimaa\external;

use core_external\external_api;
use local_darimaa\local\link_manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for enrolling students by code through the bot.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(preview_enrolment::class)]
#[CoversClass(enrol_students::class)]
final class enrol_students_test extends \advanced_testcase {
    /**
     * Makes a course with a teacher, invented accounts, and the bot's service account as the current user.
     *
     * @return array The course, the teacher and the users keyed by username.
     */
    private function setup_course(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Biology 101']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $users = [];
        foreach (['sw26b001', 'sw26b002', 'sw26b003'] as $username) {
            $users[$username] = $generator->create_user(['username' => $username, 'firstname' => 'Anu', 'lastname' => $username]);
        }
        $generator->enrol_user($users['sw26b002']->id, $course->id, 'student');
        link_manager::link('telegram', link_manager::create_code($teacher->id, 'telegram'), 'tg-teacher');

        $bot = $generator->create_user(['username' => 'darimaabot']);
        $roleid = $generator->create_role(['shortname' => 'darimaabot']);
        $syscontext = \core\context\system::instance();
        assign_capability('local/darimaa:botaccess', CAP_ALLOW, $roleid, $syscontext->id);
        role_assign($roleid, $bot->id, $syscontext->id);
        $this->setUser($bot);
        return [$course, $teacher, $users];
    }

    /**
     * Calls preview_enrolment and checks the result against the declared structure.
     *
     * @param string $externalid The chat account.
     * @param int $courseid The course.
     * @param string $codes The codes.
     * @return array
     */
    private function preview(string $externalid, int $courseid, string $codes): array {
        $result = preview_enrolment::execute('telegram', $externalid, $courseid, $codes);
        return external_api::clean_returnvalue(preview_enrolment::execute_returns(), $result);
    }

    /**
     * Calls enrol_students and checks the result against the declared structure.
     *
     * @param string $externalid The chat account.
     * @param int $courseid The course.
     * @param string $codes The codes.
     * @param int $expected The number seen in the preview.
     * @return array
     */
    private function enrol(string $externalid, int $courseid, string $codes, int $expected): array {
        $result = enrol_students::execute('telegram', $externalid, $courseid, $codes, $expected);
        return external_api::clean_returnvalue(enrol_students::execute_returns(), $result);
    }

    /**
     * The preview names only the students to enrol, enrols nobody, and the confirmed list enrols them.
     */
    public function test_preview_then_enrol(): void {
        $this->resetAfterTest();
        [$course, , $users] = $this->setup_course();
        $context = \core\context\course::instance($course->id);
        $codes = "SW26B001\tsw26b002\r\nsw26b404\nsw26b003\nsw26b001";

        $preview = $this->preview('tg-teacher', $course->id, $codes);
        $this->assertTrue($preview['linked']);
        $this->assertSame('Biology 101', $preview['coursename']);
        $this->assertSame([
            ['code' => 'SW26B001', 'fullname' => 'Anu sw26b001'],
            ['code' => 'sw26b003', 'fullname' => 'Anu sw26b003'],
        ], $preview['categories']['toenrol']);
        $this->assertSame(['sw26b002'], $preview['categories']['enrolled']);
        $this->assertSame(['sw26b404'], $preview['categories']['notfound']);
        $this->assertSame(['sw26b001'], $preview['categories']['repeated']);
        $this->assertFalse(is_enrolled($context, $users['sw26b001']));

        // Somebody else enrolled one of them meanwhile: the number changed, nobody is enrolled.
        $this->getDataGenerator()->enrol_user($users['sw26b003']->id, $course->id, 'student');
        $changed = $this->enrol('tg-teacher', $course->id, $codes, 2);
        $this->assertTrue($changed['changed']);
        $this->assertSame(0, $changed['enrolled']);
        $this->assertSame(1, $changed['toenrol']);
        $this->assertFalse(is_enrolled($context, $users['sw26b001']));

        $done = $this->enrol('tg-teacher', $course->id, $codes, 1);
        $this->assertFalse($done['changed']);
        $this->assertSame(1, $done['enrolled']);
        $this->assertTrue(is_enrolled($context, $users['sw26b001'], '', true));
    }

    /**
     * Students, teachers of other courses and unlinked accounts get nothing, and no list is too long.
     */
    public function test_refusals(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $users] = $this->setup_course();
        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($course, 'student');
        link_manager::link('telegram', link_manager::create_code($student->id, 'telegram'), 'tg-student');
        $other = $generator->create_course();
        $otherteacher = $generator->create_and_enrol($other, 'editingteacher');
        link_manager::link('telegram', link_manager::create_code($otherteacher->id, 'telegram'), 'tg-other');

        $this->assertFalse($this->preview('tg-nobody', $course->id, 'sw26b001')['linked']);
        $this->assertFalse($this->enrol('tg-nobody', $course->id, 'sw26b001', 1)['linked']);

        foreach (['tg-student', 'tg-other'] as $externalid) {
            foreach (['preview', 'enrol'] as $call) {
                try {
                    $call === 'preview'
                        ? $this->preview($externalid, $course->id, 'sw26b001')
                        : $this->enrol($externalid, $course->id, 'sw26b001', 1);
                    $this->fail("$externalid could $call");
                } catch (\core\exception\required_capability_exception $exception) {
                    $this->assertSame('nopermissions', $exception->errorcode);
                }
            }
        }

        $codes = implode(' ', array_map(static fn(int $n): string => "x$n", range(1, 501)));
        try {
            $this->preview('tg-teacher', $course->id, $codes);
            $this->fail('More than 500 codes were matched');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertSame('enrol_toomany', $exception->errorcode);
        }

        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['courseid' => $course->id, 'enrol' => 'manual']);
        try {
            $this->enrol('tg-teacher', $course->id, 'sw26b001', 1);
            $this->fail('A student was enrolled without manual enrolment');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertSame('enrol_nomanual', $exception->errorcode);
        }
        $this->assertFalse(is_enrolled(\core\context\course::instance($course->id), $users['sw26b001']));
    }

    /**
     * The bot's account itself needs the bot capability.
     */
    public function test_only_the_bot(): void {
        $this->resetAfterTest();
        [$course, $teacher] = $this->setup_course();
        $this->setUser($teacher);
        $this->expectException(\core\exception\required_capability_exception::class);
        preview_enrolment::execute('telegram', 'tg-teacher', $course->id, 'sw26b001');
    }
}
