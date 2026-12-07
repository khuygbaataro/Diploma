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

use local_darimaa\form\applicant_note_form;
use local_darimaa\form\applicant_state_form;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

/**
 * Tests for the status, the chance and the notes of an applicant, and for the certificate download.
 * All applicants are invented.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(applicant_timeline::class)]
#[CoversClass(applicant_state_form::class)]
#[CoversClass(applicant_note_form::class)]
#[CoversFunction('local_darimaa_pluginfile')]
final class applicant_timeline_test extends \advanced_testcase {
    /**
     * Makes a staff member and an invented applicant.
     *
     * @return array The staff member and the applicant.
     */
    private function make_applicant(): array {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $major = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR']);
        $staff = $this->getDataGenerator()->create_user(['firstname' => 'Saraa', 'lastname' => 'Staffova']);
        $this->getDataGenerator()->role_assign('manager', $staff->id, \core\context\system::instance()->id);
        $applicant = $generator->create_applicant(['firstname' => 'Anu', 'lastname' => 'Boldova', 'majorid' => $major->id]);
        return [$staff, $applicant];
    }

    /**
     * Changes of the status and the chance are written to the timeline, with the staff member.
     */
    public function test_changes_are_written(): void {
        [$staff, $applicant] = $this->make_applicant();

        $this->assertTrue(applicant_timeline::set_status($applicant->id, applicants::STATUS_CONTACTED, $staff->id));
        $this->assertFalse(applicant_timeline::set_status($applicant->id, applicants::STATUS_CONTACTED, $staff->id));
        $this->assertTrue(applicant_timeline::set_chance($applicant->id, 'high', $staff->id));
        $this->assertTrue(applicant_timeline::set_chance($applicant->id, '', $staff->id));
        $this->assertFalse(applicant_timeline::set_chance($applicant->id, '', $staff->id));

        $saved = applicants::get($applicant->id);
        $this->assertSame(applicants::STATUS_CONTACTED, $saved->status);
        $this->assertNull($saved->chance);

        $entries = array_values(applicant_timeline::get_entries($applicant->id));
        $this->assertCount(3, $entries);
        $this->assertSame(['chance', 'chance', 'status'], array_column($entries, 'type'));
        $this->assertSame('Saraa Staffova', $entries[0]->staff);
        $this->assertSame(['high', ''], [$entries[0]->oldvalue, $entries[0]->newvalue]);
        $this->assertSame(['new', 'contacted'], [$entries[2]->oldvalue, $entries[2]->newvalue]);
        $this->assertSame('Status: New → Contacted', applicant_timeline::describe_change($entries[2]));
        $this->assertSame('Chance of enrolment: High → Not set', applicant_timeline::describe_change($entries[0]));
    }

    /**
     * "Confirmed" and unknown values are refused, and nothing is written.
     */
    public function test_confirmed_is_refused(): void {
        [$staff, $applicant] = $this->make_applicant();

        try {
            applicant_timeline::set_status($applicant->id, applicants::STATUS_CONFIRMED, $staff->id);
            $this->fail('An applicant was confirmed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('applicant_confirmedlater', $e->errorcode);
        }
        $this->assertArrayNotHasKey(applicants::STATUS_CONFIRMED, applicant_timeline::choosable_statuses());
        $this->assertCount(4, applicant_timeline::choosable_statuses());

        $calls = [
            fn() => applicant_timeline::set_status($applicant->id, 'enrolled', $staff->id),
            fn() => applicant_timeline::set_chance($applicant->id, 'certain', $staff->id),
            fn() => applicant_timeline::add_note($applicant->id, $staff->id, 'Called', 'busy'),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('An unknown value was taken.');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidparameter', $e->errorcode);
            }
        }
        $this->assertSame(applicants::STATUS_NEW, applicants::get($applicant->id)->status);
        $this->assertSame([], applicant_timeline::get_entries($applicant->id));
    }

    /**
     * Notes keep the text and the call result; an empty note is refused by the class and the form.
     */
    public function test_notes(): void {
        global $DB;
        [$staff, $applicant] = $this->make_applicant();

        $first = applicant_timeline::add_note($applicant->id, $staff->id, '  Will bring the certificate.  ', 'reached');
        $second = applicant_timeline::add_note($applicant->id, $staff->id, '', 'noanswer');
        $this->assertNotSame($first, $second);
        $this->assertSame('Will bring the certificate.', $DB->get_field(applicant_timeline::TABLE, 'note', ['id' => $first]));
        $this->assertNull($DB->get_field(applicant_timeline::TABLE, 'note', ['id' => $second]));

        try {
            applicant_timeline::add_note($applicant->id, $staff->id, '   ');
            $this->fail('An empty note was written.');
        } catch (\moodle_exception $e) {
            $this->assertSame('applicant_noteempty', $e->errorcode);
        }
        $this->assertCount(2, applicant_timeline::get_entries($applicant->id));

        // A staff member who was deleted is shown as unknown.
        delete_user($staff);
        $entries = applicant_timeline::get_entries($applicant->id);
        $this->assertSame('', reset($entries)->staff);

        $this->setAdminUser();
        $form = new applicant_note_form();
        $this->assertArrayHasKey('note', $form->validation(['note' => ' ', 'contactresult' => ''], []));
        $this->assertSame([], $form->validation(['note' => '', 'contactresult' => 'callback'], []));
    }

    /**
     * The state form offers "Confirmed" only for an applicant who already has it.
     */
    public function test_state_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $form = new applicant_state_form(null, ['status' => 'new']);
        $this->assertStringNotContainsString('value="confirmed"', $form->render());
        $this->assertStringContainsString('value="declined"', $form->render());

        $form = new applicant_state_form(null, ['status' => applicants::STATUS_CONFIRMED]);
        $this->assertStringContainsString('value="confirmed"', $form->render());
    }

    /**
     * Only admissions staff can download a certificate; other areas are not served.
     */
    public function test_certificate_download_is_refused(): void {
        [$staff, $applicant] = $this->make_applicant();
        $context = \core\context\system::instance();
        $user = $this->getDataGenerator()->create_user();
        $args = [$applicant->id, 'certificate.pdf'];

        $this->setUser($user);
        $this->assertFalse(local_darimaa_pluginfile(get_site(), null, $context, 'other', $args, true));
        $usercontext = \core\context\user::instance($user->id);
        $this->assertFalse(local_darimaa_pluginfile(get_site(), null, $usercontext, applicants::FILEAREA, $args, true));
        try {
            local_darimaa_pluginfile(get_site(), null, $context, applicants::FILEAREA, $args, true);
            $this->fail('A user without the capability got the certificate.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser(null);
        try {
            local_darimaa_pluginfile(get_site(), null, $context, applicants::FILEAREA, $args, true);
            $this->fail('A visitor got the certificate.');
        } catch (\moodle_exception $e) {
            $this->assertNotInstanceOf(\required_capability_exception::class, $e);
        }

        // Staff reach the file look-up; there is no file, so nothing is sent.
        $this->setUser($staff);
        $this->assertFalse(local_darimaa_pluginfile(get_site(), null, $context, applicants::FILEAREA, $args, true));
    }
}
