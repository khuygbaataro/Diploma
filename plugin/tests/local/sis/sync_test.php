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

namespace local_darimaa\local\sis;

use core\exception\moodle_exception;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for comparing a semester with Moodle and applying it. All people are invented.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(plan::class)]
#[CoversClass(sync::class)]
final class sync_test extends \advanced_testcase {
    /** @var \stdClass[] Invented accounts keyed by username. */
    private array $users = [];

    /**
     * Creates invented accounts: one teacher of the two in the data, and five of the six students.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->redirectMessages();
        $this->redirectEmails();
        $generator = $this->getDataGenerator();
        foreach (['sis26t001', 'sis26b001', 'sis26b002', 'sis26b003', 'sis26b004', 'sis26b005'] as $username) {
            $this->users[$username] = $generator->create_user(['username' => $username]);
        }
    }

    /**
     * A class as the client returns it.
     *
     * @param string $id The class id.
     * @param string $subject The subject code.
     * @param string $teacher The teacher code.
     * @param string $group The group name.
     * @param string[] $students Student codes.
     * @return array
     */
    private static function school_class(string $id, string $subject, string $teacher, string $group, array $students): array {
        return [
            'id' => $id,
            'subjectcode' => $subject,
            'subjectname' => $subject === 'SUB1' ? 'Subject one' : 'Subject two',
            'teachercode' => $teacher,
            'teacherlastname' => $teacher === 'sis26t001' ? 'Bat' : 'Mönkh',
            'teacherfirstname' => $teacher === 'sis26t001' ? 'Saraa' : 'Oyuna',
            'group' => $group,
            'students' => array_map(
                static fn($code): array => ['code' => $code, 'lastname' => 'Dorj', 'firstname' => $code],
                $students
            ),
        ];
    }

    /**
     * The invented semester: SUB1 has two teachers (the first with two classes), SUB2 one.
     *
     * @return array As client::get_classes() returns it.
     */
    private static function data(): array {
        return [
            'semester' => ['code' => '2026-1', 'name' => 'Autumn 2026', 'startdate' => '2026-09-01',
                'enddate' => '2026-12-25', 'current' => true],
            'classes' => [
                self::school_class('2026-1-SUB1-A', 'SUB1', 'sis26t001', 'A', ['sis26b001', 'sis26b002']),
                self::school_class('2026-1-SUB1-B', 'SUB1', 'sis26t001', 'B', ['sis26b003', 'sis26b099']),
                self::school_class('2026-1-SUB1-C', 'SUB1', 'sis26t002', 'C', ['sis26b004']),
                self::school_class('2026-1-SUB2-D', 'SUB2', 'sis26t001', 'D', ['SIS26B001', 'sis26b005']),
            ],
        ];
    }

    /**
     * A new semester: one course per subject and teacher, classes as groups, missing people listed.
     */
    public function test_plan_of_a_new_semester(): void {
        $plan = plan::build(self::data());

        $this->assertSame([
            'newcategory' => true,
            'newusers' => 0,
            'newcourses' => 3,
            'existingcourses' => 0,
            'newgroups' => 4,
            'teachers' => 2,
            'students' => 6,
            'members' => 6,
            'missingteachers' => 1,
            'missingstudents' => 1,
            'multiple' => 0,
        ], $plan->counts());
        $this->assertTrue($plan->has_changes());
        $this->assertSame(
            ['sis:2026-1:SUB1:sis26t001', 'sis:2026-1:SUB1:sis26t002', 'sis:2026-1:SUB2:sis26t001'],
            array_keys($plan->courses)
        );

        $sub1 = $plan->courses['sis:2026-1:SUB1:sis26t001'];
        $this->assertSame('Subject one', $sub1['fullname']);
        $this->assertSame('SUB1 - 26/27A (B.Saraa)', $sub1['shortname']);
        $this->assertSame('SUB1 - 26/27A (M.Oyuna)', $plan->courses['sis:2026-1:SUB1:sis26t002']['shortname']);
        $this->assertSame(plan::TEACHER_ENROL, $sub1['teacheraction']);
        $this->assertSame(['A', 'B'], array_column($sub1['groups'], 'name'));
        $this->assertSame(3, $sub1['students']);
        $this->assertSame('Subject two', $plan->courses['sis:2026-1:SUB2:sis26t001']['fullname']);
        $this->assertSame(plan::NOTFOUND, $plan->courses['sis:2026-1:SUB1:sis26t002']['teacherstate']);

        $this->assertSame(['sis26t002'], array_keys($plan->missingteachers));
        $this->assertSame(['Subject one'], $plan->missingteachers['sis26t002']['courses']);
        $this->assertSame(['sis26b099'], array_keys($plan->missingstudents));
        $this->assertSame(['B'], $plan->missingstudents['sis26b099']['groups']);
        // 2026-1 is the autumn of 2026-2027: a season category inside a new year category.
        $this->assertSame('Autumn semester', $plan->category['name']);
        $this->assertSame(0, $plan->category['id']);
        $expected = ['id' => 0, 'idnumber' => 'sis:year:2026', 'name' => '2026–2027 academic year', 'parent' => 0];
        $this->assertSame($expected, $plan->yearcategory);
        $this->assertSame([], $plan->newusers);
    }

    /**
     * Applying creates a hidden course per subject and teacher, enrols everyone found, and a second
     * check finds nothing more to do.
     */
    public function test_apply_and_check_again(): void {
        global $DB;
        $sink = $this->redirectEvents();

        $done = sync::apply(plan::build(self::data()), (int) get_admin()->id);

        $expected = ['users' => 0, 'courses' => 3, 'groups' => 4, 'teachers' => 2, 'students' => 6, 'members' => 6];
        $this->assertSame($expected, $done);
        $year = $DB->get_record('course_categories', ['idnumber' => 'sis:year:2026'], '*', MUST_EXIST);
        $this->assertSame('2026–2027 academic year', $year->name);
        $category = $DB->get_record('course_categories', ['idnumber' => 'sis:2026-1'], '*', MUST_EXIST);
        $this->assertSame('Autumn semester', $category->name);
        $this->assertSame((int) $year->id, (int) $category->parent);
        $course = $DB->get_record('course', ['idnumber' => 'sis:2026-1:SUB1:sis26t001'], '*', MUST_EXIST);
        $this->assertSame((int) $category->id, (int) $course->category);
        $this->assertSame(0, (int) $course->visible);
        $this->assertSame('Subject one', $course->fullname);
        $this->assertSame('SUB1 - 26/27A (B.Saraa)', $course->shortname);

        $context = \core\context\course::instance($course->id);
        $teacher = $this->users['sis26t001'];
        $this->assertTrue(is_enrolled($context, $teacher));
        $this->assertTrue(user_has_role_assignment($teacher->id, plan::get_teacher_role()->id, $context->id));
        foreach (['sis26b001', 'sis26b002', 'sis26b003'] as $username) {
            $this->assertTrue(is_enrolled($context, $this->users[$username]), $username);
        }
        $this->assertFalse(is_enrolled($context, $this->users['sis26b004']));
        $groupa = $DB->get_record('groups', ['courseid' => $course->id, 'idnumber' => 'sis:2026-1:2026-1-SUB1-A'], '*', MUST_EXIST);
        $this->assertSame('A', $groupa->name);
        $this->assertTrue(groups_is_member($groupa->id, $this->users['sis26b001']->id));
        $this->assertFalse(groups_is_member($groupa->id, $this->users['sis26b003']->id));

        // The course of the missing teacher exists, with its student and without a teacher.
        $other = $DB->get_record('course', ['idnumber' => 'sis:2026-1:SUB1:sis26t002'], '*', MUST_EXIST);
        $this->assertCount(1, get_enrolled_users(\core\context\course::instance($other->id)));

        $events = array_filter($sink->get_events(), static fn($e): bool => $e instanceof \local_darimaa\event\sis_synced);
        $this->assertCount(1, $events);
        $this->assertSame('2026-1', reset($events)->other['semester']);

        $again = plan::build(self::data());
        $this->assertFalse($again->has_changes());
        $this->assertSame(3, $again->counts()['existingcourses']);
        $this->assertSame((int) $category->id, $again->category['id']);
        $this->assertSame(
            ['users' => 0, 'courses' => 0, 'groups' => 0, 'teachers' => 0, 'students' => 0, 'members' => 0],
            sync::apply($again, (int) get_admin()->id)
        );
    }

    /**
     * A later check only adds what is new: a student who joined a class, and the teacher role of a
     * teacher who was enrolled as something else.
     */
    public function test_later_changes(): void {
        global $DB;
        sync::apply(plan::build(self::data()), (int) get_admin()->id);
        $course = $DB->get_record('course', ['idnumber' => 'sis:2026-1:SUB2:sis26t001'], '*', MUST_EXIST);
        $context = \core\context\course::instance($course->id);
        role_unassign(plan::get_teacher_role()->id, $this->users['sis26t001']->id, $context->id);

        $data = self::data();
        $data['classes'][3]['students'][] = ['code' => 'sis26b004', 'lastname' => 'Dorj', 'firstname' => 'Tuya'];
        $plan = plan::build($data);

        $row = $plan->courses['sis:2026-1:SUB2:sis26t001'];
        $this->assertSame(plan::TEACHER_ROLE, $row['teacheraction']);
        $this->assertSame([(int) $this->users['sis26b004']->id], $row['enrol']);
        $this->assertSame([['sis:2026-1:2026-1-SUB2-D', (int) $this->users['sis26b004']->id]], $row['members']);
        $this->assertSame(
            ['users' => 0, 'courses' => 0, 'groups' => 0, 'teachers' => 1, 'students' => 1, 'members' => 1],
            sync::apply($plan, (int) get_admin()->id)
        );
        $this->assertTrue(user_has_role_assignment($this->users['sis26t001']->id, plan::get_teacher_role()->id, $context->id));
    }

    /**
     * When the data changed after the preview, nothing is done and the new plan is returned.
     */
    public function test_run_refuses_a_changed_plan(): void {
        global $DB;
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedports', '');
        set_config('sisurl', 'https://sis.example.edu', 'local_darimaa');
        set_config('sistoken', 'secret-token', 'local_darimaa');
        ['mock' => $mock] = $this->get_mocked_http_client();
        $seen = plan::build(self::data())->fingerprint();

        $data = self::data();
        unset($data['classes'][3]);
        $data['classes'] = array_values($data['classes']);
        $json = ['semester' => $data['semester'], 'classes' => array_map(static fn($c): array => [
            'id' => $c['id'],
            'subject' => ['code' => $c['subjectcode'], 'name' => $c['subjectname']],
            'teacher' => ['code' => $c['teachercode'], 'lastname' => $c['teacherlastname'], 'firstname' => $c['teacherfirstname']],
            'group' => $c['group'],
            'students' => $c['students'],
        ], $data['classes'])];
        $mock->append(new Response(200, [], json_encode($json)));
        $mock->append(new Response(200, [], json_encode($json)));

        $result = sync::run(client::from_config(), '2026-1', $seen, (int) get_admin()->id);
        $this->assertTrue($result['changed']);
        $this->assertSame([], $result['counts']);
        $this->assertFalse($DB->record_exists('course_categories', ['idnumber' => 'sis:2026-1']));

        $result = sync::run(client::from_config(), '2026-1', $result['plan']->fingerprint(), (int) get_admin()->id);
        $this->assertFalse($result['changed']);
        $this->assertSame(2, $result['counts']['courses']);
    }

    /**
     * A taken short name gets a suffix, and the settings choose the parent category.
     */
    public function test_short_name_and_parent_category(): void {
        global $DB;
        $this->getDataGenerator()->create_course(['shortname' => 'SUB2 - 26/27A (B.Saraa)']);
        $parent = $this->getDataGenerator()->create_category(['name' => 'Semesters']);
        set_config('siscategory', $parent->id, 'local_darimaa');

        $plan = plan::build(self::data());
        $shortname = $plan->courses['sis:2026-1:SUB2:sis26t001']['shortname'];
        $this->assertMatchesRegularExpression('/^SUB2 - 26\/27A \(B\.Saraa\)-[0-9a-f]{6}$/', $shortname);

        sync::apply($plan, (int) get_admin()->id);
        $year = $DB->get_record('course_categories', ['idnumber' => 'sis:year:2026'], '*', MUST_EXIST);
        $this->assertSame((int) $parent->id, (int) $year->parent);
        $this->assertSame((int) $year->id, (int) $DB->get_field('course_categories', 'parent', ['idnumber' => 'sis:2026-1']));
        $this->assertTrue($DB->record_exists('course', ['shortname' => $shortname]));

        // The spring semester goes into the same year category.
        $data = self::data();
        $data['semester']['code'] = '2026-2';
        $data['classes'] = [self::school_class('2026-2-SUB2-D', 'SUB2', 'sis26t001', 'D', ['sis26b001'])];
        $spring = plan::build($data);
        $this->assertSame('SUB2 - 26/27B (B.Saraa)', $spring->courses['sis:2026-2:SUB2:sis26t001']['shortname']);
        $this->assertSame('Spring semester', $spring->category['name']);
        $this->assertSame((int) $year->id, $spring->yearcategory['id']);
        sync::apply($spring, (int) get_admin()->id);
        $this->assertSame((int) $year->id, (int) $DB->get_field('course_categories', 'parent', ['idnumber' => 'sis:2026-2']));
        $this->assertSame(1, $DB->count_records('course_categories', ['idnumber' => 'sis:year:2026']));
    }

    /**
     * Another kind of semester code gives one category named after the semester.
     */
    public function test_other_semester_codes(): void {
        $data = self::data();
        $data['semester']['code'] = 'autumn-2026';
        $plan = plan::build($data);

        $this->assertNull($plan->yearcategory);
        $this->assertSame('Autumn 2026', $plan->category['name']);
        $this->assertSame('SUB1 - autumn-2026 (B.Saraa)', $plan->courses['sis:autumn-2026:SUB1:sis26t001']['shortname']);
        $this->assertSame(
            ['users' => 0, 'courses' => 3, 'groups' => 4, 'teachers' => 2, 'students' => 6, 'members' => 6],
            sync::apply($plan, (int) get_admin()->id)
        );
    }

    /**
     * With the setting on, missing teachers and students get a manual account and are enrolled.
     */
    public function test_create_missing_accounts(): void {
        global $DB;
        set_config('siscreateusers', 1, 'local_darimaa');

        $plan = plan::build(self::data());

        $this->assertSame(['sis26b099', 'sis26t002'], array_keys($plan->newusers));
        $this->assertSame('teacher', $plan->newusers['sis26t002']['who']);
        $this->assertSame([], $plan->missingteachers);
        $this->assertSame([], $plan->missingstudents);
        $counts = $plan->counts();
        $this->assertSame(2, $counts['newusers']);
        $this->assertSame(7, $counts['students']);
        $this->assertSame(plan::CREATE, $plan->courses['sis:2026-1:SUB1:sis26t002']['teacherstate']);
        $this->assertSame(['sis26b099'], $plan->courses['sis:2026-1:SUB1:sis26t001']['newstudents']);

        $done = sync::apply($plan, (int) get_admin()->id);
        $expected = ['users' => 2, 'courses' => 3, 'groups' => 4, 'teachers' => 3, 'students' => 7, 'members' => 7];
        $this->assertSame($expected, $done);

        $teacher = $DB->get_record('user', ['username' => 'sis26t002'], '*', MUST_EXIST);
        $this->assertSame('manual', $teacher->auth);
        $this->assertSame('sis26t002', $teacher->idnumber);
        $this->assertSame('Oyuna', $teacher->firstname);
        $this->assertSame('sis26t002@example.invalid', $teacher->email);
        $course = $DB->get_record('course', ['idnumber' => 'sis:2026-1:SUB1:sis26t002'], '*', MUST_EXIST);
        $context = \core\context\course::instance($course->id);
        $this->assertTrue(user_has_role_assignment($teacher->id, plan::get_teacher_role()->id, $context->id));

        $student = $DB->get_record('user', ['username' => 'sis26b099'], '*', MUST_EXIST);
        $course = $DB->get_record('course', ['idnumber' => 'sis:2026-1:SUB1:sis26t001'], '*', MUST_EXIST);
        $this->assertTrue(is_enrolled(\core\context\course::instance($course->id), $student));
        $groupb = $DB->get_field('groups', 'id', ['courseid' => $course->id, 'idnumber' => 'sis:2026-1:2026-1-SUB1-B']);
        $this->assertTrue(groups_is_member($groupb, $student->id));

        $this->assertFalse(plan::build(self::data())->has_changes());
    }

    /**
     * A missing person whose code is already someone's username gets no account.
     */
    public function test_no_account_when_the_username_is_taken(): void {
        set_config('siscreateusers', 1, 'local_darimaa');
        set_config('sisteachercodefield', 'idnumber', 'local_darimaa');
        $this->getDataGenerator()->create_user(['username' => 'sis26t002']);

        $plan = plan::build(self::data());

        $this->assertSame(['sis26b099'], array_keys($plan->newusers));
        $this->assertSame(['sis26t001', 'sis26t002'], array_keys($plan->missingteachers));
    }

    /**
     * A code of several accounts is left out; the teacher code field comes from the settings.
     */
    public function test_teacher_code_field_and_duplicates(): void {
        $generator = $this->getDataGenerator();
        $generator->create_user(['idnumber' => 'sis26t001']);
        $generator->create_user(['idnumber' => 'sis26t001']);
        set_config('sisteachercodefield', 'idnumber', 'local_darimaa');

        $plan = plan::build(self::data());

        $this->assertSame(plan::MULTIPLE, $plan->courses['sis:2026-1:SUB1:sis26t001']['teacherstate']);
        $this->assertSame(['code' => 'sis26t001', 'who' => 'teacher'], $plan->multiple['sis26t001']);
        $this->assertSame(0, $plan->counts()['teachers']);
    }

    /**
     * Without manual enrolment nothing is changed.
     */
    public function test_manual_enrolment_off(): void {
        global $DB;
        set_config('enrol_plugins_enabled', 'self');

        try {
            sync::apply(plan::build(self::data()), (int) get_admin()->id);
            $this->fail('No error');
        } catch (moodle_exception $e) {
            $this->assertSame('sis_nomanual', $e->errorcode);
        }
        $this->assertFalse($DB->record_exists('course_categories', ['idnumber' => 'sis:2026-1']));
    }

    /**
     * Long ID numbers are shortened to a hash; names get the Mongolian short form.
     */
    public function test_helpers(): void {
        $this->assertSame('sis:2026-1:SUB1:T1', plan::idnumber('2026-1', 'SUB1', 'T1'));
        $long = plan::idnumber('2026-1', str_repeat('S', 60), str_repeat('T', 60));
        $this->assertMatchesRegularExpression('/^sis:[0-9a-f]{40}$/', $long);
        $this->assertSame('Б.Сарангэрэл', plan::short_name('Болд', 'Сарангэрэл', 'x'));
        $this->assertSame('Болд', plan::short_name('Болд', '', 'x'));
        $this->assertSame('x', plan::short_name('', '', 'x'));
    }
}
