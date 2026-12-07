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

use local_darimaa\form\email_template_form;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the email templates of the admission. All applicants are invented; the test catches the emails.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(email_templates::class)]
#[CoversClass(email_template_form::class)]
final class email_templates_test extends \advanced_testcase {
    /**
     * A major's own template comes first, then the template of all other majors; placeholders are filled in.
     */
    public function test_templates_and_fill(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $tourism = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR']);
        $software = $generator->create_major(['name' => 'Software', 'shortname' => 'SW']);

        $this->assertNull(email_templates::get($tourism->id));
        email_templates::save(email_templates::DEFAULT_MAJOR, 'Admission {year}', 'Dear {firstname}, welcome.');
        $id = email_templates::save($software->id, ' {major}: next steps ', "Dear {firstname} {lastname},\nCome on Monday.");
        $this->assertSame($id, email_templates::save($software->id, '{major}: next steps', "Dear {firstname} {lastname},\nCome."));

        $this->assertSame('Admission {year}', email_templates::get($tourism->id)->subject);
        $this->assertNull(email_templates::get($tourism->id, false));
        $this->assertSame('{major}: next steps', email_templates::get($software->id)->subject);
        $this->assertCount(2, email_templates::get_all());

        $applicant = $generator->create_applicant([
            'firstname' => 'Anu',
            'lastname' => 'Boldova',
            'majorid' => $software->id,
            'email' => 'anu@example.com',
            'admissionyear' => 2026,
        ]);
        $filled = email_templates::fill(email_templates::get($software->id), $applicant);
        $this->assertSame(['subject' => 'Software: next steps', 'body' => "Dear Anu Boldova,\nCome."], $filled);
        $this->assertSame($filled, email_templates::preview($applicant));

        $noaddress = $generator->create_applicant(['firstname' => 'Bat', 'lastname' => 'Dorjov', 'majorid' => $tourism->id]);
        $this->assertNull(email_templates::preview($noaddress));

        email_templates::delete($software->id);
        $this->assertSame('Admission 2026', email_templates::preview($applicant)['subject']);

        foreach ([['', 'Text'], ['Subject', '  '], [str_repeat('x', 256), 'Text']] as [$subject, $body]) {
            try {
                email_templates::save($tourism->id, $subject, $body);
                $this->fail('An empty template was saved.');
            } catch (\moodle_exception $e) {
                $this->assertSame('emailtemplate_empty', $e->errorcode);
            }
        }
        try {
            email_templates::save(-5, 'Subject', 'Text');
            $this->fail('A template of an unknown major was saved.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidparameter', $e->errorcode);
        }
    }

    /**
     * Sending goes to the applicant's address only, and is written to the timeline with the subject.
     */
    public function test_send(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $major = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR']);
        $staff = $this->getDataGenerator()->create_user();
        $applicant = $generator->create_applicant([
            'firstname' => 'Anu',
            'lastname' => 'Boldova',
            'majorid' => $major->id,
            'email' => 'anu@example.com',
        ]);
        $noaddress = $generator->create_applicant(['firstname' => 'Bat', 'lastname' => 'Dorjov', 'majorid' => $major->id]);

        try {
            email_templates::send($applicant->id, $staff->id);
            $this->fail('An email was sent without a template.');
        } catch (\moodle_exception $e) {
            $this->assertSame('emailtemplate_none', $e->errorcode);
        }

        email_templates::save(email_templates::DEFAULT_MAJOR, 'Hello {firstname}', 'Welcome to {major}.');
        try {
            email_templates::send($noaddress->id, $staff->id);
            $this->fail('An email was sent without an address.');
        } catch (\moodle_exception $e) {
            $this->assertSame('emailtemplate_noaddress', $e->errorcode);
        }

        unset_config('noemailever');
        $sink = $this->redirectEmails();
        $this->assertTrue(email_templates::send($applicant->id, $staff->id));
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame('anu@example.com', $messages[0]->to);
        $this->assertSame('Hello Anu', $messages[0]->subject);
        $this->assertStringContainsString('Welcome to Tourism.', $messages[0]->body);

        $entries = array_values(applicant_timeline::get_entries($applicant->id));
        $this->assertCount(1, $entries);
        $this->assertSame(applicant_timeline::TYPE_EMAIL, $entries[0]->type);
        $this->assertSame('Hello Anu', $entries[0]->note);
        $this->assertSame((int) $staff->id, (int) $entries[0]->userid);
        $this->assertSame([], applicant_timeline::get_entries($noaddress->id));
    }

    /**
     * The form refuses an empty subject or text.
     */
    public function test_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new email_template_form();
        $errors = $form->validation(['majorid' => 0, 'subject' => ' ', 'body' => ''], []);
        $this->assertArrayHasKey('subject', $errors);
        $this->assertArrayHasKey('body', $errors);
        $this->assertSame([], $form->validation(['majorid' => 0, 'subject' => 'Hello', 'body' => 'Text'], []));
    }
}
