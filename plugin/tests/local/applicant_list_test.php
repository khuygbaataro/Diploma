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
 * Tests for the applicant list of admissions staff. All applicants are invented.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(applicant_list::class)]
#[CoversClass(admissions::class)]
final class applicant_list_test extends \advanced_testcase {
    /**
     * Makes two majors and invented applicants of 2026 and 2025.
     *
     * @return array The majors and the applicants, keyed by first name.
     */
    private function make_applicants(): array {
        $this->resetAfterTest();
        set_config('admissionyear', 2026, 'local_darimaa');
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $tourism = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR']);
        $software = $generator->create_major(['name' => 'Software', 'shortname' => 'SW']);
        $people = [
            ['Anu', 'Boldova', '+976 0000 1111', $tourism, 'new', null, 2026],
            ['Bat', 'Dorjov', '0000-2222', $tourism, 'contacted', 'high', 2026],
            ['Saruul', 'Odova', '(0000) 3333', $software, 'contacted', 'low', 2026],
            ['Temuulen', 'Ganov', '0000 4444', $software, 'declined', null, 2026],
            ['Old', 'Lastyear', '0000 5555', $software, 'new', null, 2025],
        ];
        $applicants = [];
        foreach ($people as $index => [$firstname, $lastname, $phone, $major, $status, $chance, $year]) {
            $applicants[$firstname] = $generator->create_applicant([
                'firstname' => $firstname,
                'lastname' => $lastname,
                'phone' => $phone,
                'majorid' => $major->id,
                'status' => $status,
                'chance' => $chance,
                'admissionyear' => $year,
                'timecreated' => 1790000000 + $index,
                'scores' => [['subject' => 'Mathematics', 'score' => 500 + $index]],
            ]);
        }
        return [$tourism, $software, $applicants];
    }

    /**
     * Returns the first names of a page of the list.
     *
     * @param array $filters The filters.
     * @return string[]
     */
    private function names(array $filters): array {
        return array_values(array_map(
            static fn(\stdClass $row): string => $row->firstname,
            applicant_list::get_page($filters)['rows']
        ));
    }

    /**
     * Every filter narrows the list, newest first, and unknown values are ignored.
     */
    public function test_filters(): void {
        [$tourism, $software] = $this->make_applicants();

        $this->assertSame(['Temuulen', 'Saruul', 'Bat', 'Anu'], $this->names([]));
        $this->assertSame(['Old'], $this->names(['year' => 2025]));
        $this->assertSame(['Bat', 'Anu'], $this->names(['majorid' => $tourism->id]));
        $this->assertSame(['Saruul', 'Bat'], $this->names(['status' => 'contacted']));
        $this->assertSame(['Bat'], $this->names(['chance' => 'high']));
        $this->assertSame(['Temuulen', 'Anu'], $this->names(['chance' => applicant_list::CHANCE_NONE]));
        $this->assertSame(['Saruul'], $this->names(['majorid' => $software->id, 'status' => 'contacted', 'chance' => 'low']));
        $this->assertSame(['Temuulen', 'Saruul', 'Bat', 'Anu'], $this->names(['status' => 'unknown', 'chance' => 'maybe']));

        // Search on a name, either order of the names, or a phone number without regard to spaces and dashes.
        $this->assertSame(['Saruul'], $this->names(['search' => 'odova']));
        $this->assertSame(['Bat'], $this->names(['search' => 'Bat Dorjov']));
        $this->assertSame(['Bat'], $this->names(['search' => 'Dorjov Bat']));
        $this->assertSame(['Bat'], $this->names(['search' => '00002222']));
        $this->assertSame(['Saruul'], $this->names(['search' => '0000 3333']));
        $this->assertSame(['Anu'], $this->names(['search' => '1111']));
        $this->assertSame([], $this->names(['search' => '%']));

        // Paging, with the exam rows of each applicant.
        $page = applicant_list::get_page([], 1, 3);
        $this->assertSame(4, $page['total']);
        $this->assertCount(1, $page['rows']);
        $row = reset($page['rows']);
        $this->assertSame('Tourism', $row->majorname);
        $this->assertSame([['subject' => 'Mathematics', 'score' => 500.0]], $row->scores);
    }

    /**
     * The counts are by status and by major for the year.
     */
    public function test_counts_and_years(): void {
        [$tourism, $software] = $this->make_applicants();

        $counts = applicant_list::get_counts(2026);
        $this->assertSame(['new' => 1, 'contacted' => 2, 'approved' => 0, 'confirmed' => 0, 'declined' => 1], $counts['status']);
        $this->assertSame([(int) $tourism->id => 2, (int) $software->id => 2], $counts['major']);
        $lastyear = applicant_list::get_counts(2025)['status'];
        $this->assertSame(['new' => 1, 'contacted' => 0, 'approved' => 0, 'confirmed' => 0, 'declined' => 0], $lastyear);
        $this->assertSame([2026, 2025], applicant_list::get_years());
    }

    /**
     * The download has every filtered applicant, with the exam rows, in two queries.
     */
    public function test_export_rows(): void {
        global $DB;
        [$tourism] = $this->make_applicants();

        // The second time, when strings and filters are cached, only the two queries remain.
        applicant_list::get_export_rows(['majorid' => $tourism->id]);
        $before = $DB->perf_get_reads();
        $rows = applicant_list::get_export_rows(['majorid' => $tourism->id]);
        $this->assertLessThanOrEqual(2, $DB->perf_get_reads() - $before);

        $this->assertSame(['Anu', 'Bat'], array_column($rows, 'firstname'));
        $this->assertSame(array_keys(applicant_list::export_columns()), array_keys($rows[0]));
        $this->assertSame('Tourism', $rows[0]['major']);
        $this->assertSame(get_string('applicant_status_contacted', 'local_darimaa'), $rows[1]['status']);
        $this->assertSame(get_string('applicant_chance_high', 'local_darimaa'), $rows[1]['chance']);
        $this->assertSame('Mathematics: 501', $rows[1]['scores']);
        $this->assertSame(get_string('applicant_source_form', 'local_darimaa'), $rows[0]['source']);
    }

    /**
     * Staff add an applicant by hand, without consent, and correct one.
     */
    public function test_staff_add_and_correct(): void {
        [$tourism, $software] = $this->make_applicants();
        $staff = $this->getDataGenerator()->create_user();

        $id = applicants::create((object) [
            'lastname' => 'Walkinova',
            'firstname' => 'Nomin',
            'phone' => '0000 6666',
            'majorid' => $software->id,
            'consent' => 0,
        ], [['subject' => 'Chemistry', 'score' => '610']], applicants::SOURCE_STAFF, (int) $staff->id);
        $applicant = applicants::get($id);
        $this->assertSame(applicants::SOURCE_STAFF, $applicant->source);
        $this->assertEquals($staff->id, $applicant->createdby);
        $this->assertEquals(0, $applicant->consent);
        $this->assertEquals(2026, $applicant->admissionyear);

        applicants::update($id, (object) [
            'lastname' => 'Walkinova',
            'firstname' => 'Nomin',
            'phone' => '0000 7777',
            'email' => 'nomin@example.invalid',
            'majorid' => $tourism->id,
        ], [['subject' => 'Chemistry', 'score' => '620'], ['subject' => 'Biology', 'score' => '555.5']]);
        $applicant = applicants::get($id);
        $this->assertSame('0000 7777', $applicant->phone);
        $this->assertEquals($tourism->id, $applicant->majorid);
        $this->assertSame(applicants::STATUS_NEW, $applicant->status);
        $this->assertSame([
            ['subject' => 'Chemistry', 'score' => 620.0],
            ['subject' => 'Biology', 'score' => 555.5],
        ], applicants::get_scores($id));
    }

    /**
     * Only users with the capability may work with applicants: not visitors, guests or other users.
     */
    public function test_who_may_manage(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \core\context\system::instance()->id);

        $this->setUser(null);
        $this->assertFalse(admissions::can_manage());
        try {
            admissions::require_manage();
            $this->fail('A visitor got in.');
        } catch (\moodle_exception $e) {
            $this->assertNotInstanceOf(\required_capability_exception::class, $e);
        }

        $this->setGuestUser();
        $this->assertFalse(admissions::can_manage());

        $this->setUser($user);
        $this->assertFalse(admissions::can_manage());
        try {
            admissions::require_manage();
            $this->fail('A user without the capability got in.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($manager);
        $this->assertTrue(admissions::can_manage());
        admissions::require_manage();
        $this->assertTrue(admissions::can_manage($manager));
        $this->assertFalse(admissions::can_manage($user));
    }
}
