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
 * Tests for marking the students who are shown captions.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(caption_access::class)]
final class caption_access_test extends \advanced_testcase {
    /**
     * Forgets the answers kept between tests.
     */
    protected function tearDown(): void {
        caption_access::reset_cache();
        parent::tearDown();
    }

    /**
     * A teacher marks and unmarks students of the course; nobody else is touched.
     */
    public function test_save_and_read(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $anu = $generator->create_and_enrol($course, 'student', ['firstname' => 'Anu', 'lastname' => 'Bat']);
        $bold = $generator->create_and_enrol($course, 'student', ['firstname' => 'Bold', 'lastname' => 'Dorj']);
        $outsider = $generator->create_and_enrol($other, 'student');
        $context = \core\context\course::instance($course->id);

        $changed = caption_access::save($context, [
            $anu->id => true,
            $bold->id => false,
            $outsider->id => true,
            $teacher->id => true,
        ], (int) $teacher->id);
        $this->assertSame(1, $changed);
        $this->assertTrue(caption_access::needs_captions((int) $anu->id));
        $this->assertFalse(caption_access::needs_captions((int) $bold->id));
        $this->assertFalse(caption_access::needs_captions((int) $outsider->id));
        $this->assertFalse(caption_access::needs_captions((int) $teacher->id));
        $this->assertEquals($teacher->id, $DB->get_field(caption_access::TABLE, 'setby', ['userid' => $anu->id]));
        $this->assertSame(1, caption_access::count_marked($context));

        $students = caption_access::get_students($context);
        $this->assertSame([(int) $anu->id, (int) $bold->id], array_map('intval', array_keys($students)));
        $this->assertTrue($students[$anu->id]->captions);
        $this->assertFalse($students[$bold->id]->captions);

        // The mark holds in the student's other courses.
        $generator->enrol_user($anu->id, $other->id, 'student');
        $this->assertSame(1, caption_access::count_marked(\core\context\course::instance($other->id)));

        // Saving the same marks changes nothing; unmarking removes the record.
        $this->assertSame(0, caption_access::save($context, [$anu->id => true, $bold->id => false], (int) $teacher->id));
        $this->assertSame(1, caption_access::save($context, [$anu->id => false], (int) $teacher->id));
        $this->assertFalse(caption_access::needs_captions((int) $anu->id));
        $this->assertSame(0, $DB->count_records(caption_access::TABLE));
    }

    /**
     * A teacher limited to a group marks only the students of that group.
     */
    public function test_groups(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $inside = $generator->create_and_enrol($course, 'student');
        $outside = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $teacher->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $inside->id]);
        $context = \core\context\course::instance($course->id);

        $groupids = course_students::get_course_scope($course, $teacher);
        $this->assertSame([(int) $group->id], $groupids);
        $this->assertSame([(int) $inside->id], array_map('intval', array_keys(caption_access::get_students($context, $groupids))));
        $marks = [$inside->id => true, $outside->id => true];
        $this->assertSame(1, caption_access::save($context, $marks, (int) $teacher->id, $groupids));
        $this->assertFalse(caption_access::needs_captions((int) $outside->id));
    }

    /**
     * A deleted user loses their mark and their name on the marks they set.
     */
    public function test_forget_user(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $context = \core\context\course::instance($course->id);
        caption_access::save($context, [$student->id => true, $other->id => true], (int) $teacher->id);

        delete_user($teacher);
        $this->assertSame(2, $DB->count_records(caption_access::TABLE, ['setby' => 0]));

        delete_user($student);
        $this->assertFalse($DB->record_exists(caption_access::TABLE, ['userid' => $student->id]));
        $this->assertTrue(caption_access::needs_captions((int) $other->id));
    }
}
