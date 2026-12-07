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

use local_darimaa\form\apply_form;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the public admission form. All applicants are invented.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(applicants::class)]
#[CoversClass(apply_form::class)]
#[CoversClass(rate_limiter::class)]
final class apply_test extends \advanced_testcase {
    /** @var \stdClass A major applicants can choose. */
    private \stdClass $major;

    /** @var \stdClass A hidden major. */
    private \stdClass $hidden;

    /**
     * Opens the admission for 2026 with two majors.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $this->major = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR']);
        $this->hidden = $generator->create_major(['name' => 'Closed major', 'shortname' => 'OLD', 'visible' => 0]);
        set_config('admissionsopen', 1, 'local_darimaa');
        set_config('admissionyear', 2026, 'local_darimaa');
        $_FILES = [];
    }

    /**
     * Forgets the fake upload.
     */
    protected function tearDown(): void {
        $_FILES = [];
        parent::tearDown();
    }

    /**
     * A filled form of an invented applicant.
     *
     * @param array $changes Fields to change.
     * @return array
     */
    private function form_data(array $changes = []): array {
        return array_merge([
            'id' => 0,
            'lastname' => 'Inventova',
            'firstname' => 'Saruul',
            'phone' => '+976 0000-0001',
            'email' => '',
            'school' => 'Invented School No. 5',
            'city' => 'Invented aimag',
            'majorid' => $this->major->id,
            'subject0' => 'Mongolian language',
            'points0' => '612',
            'subject1' => 'Mathematics',
            'points1' => '540,5',
            'website' => '',
            'consent' => 1,
        ], $changes);
    }

    /**
     * Writes a file with the given content into a temporary folder.
     *
     * @param string $name The file name.
     * @param string $content The content.
     * @return string The path.
     */
    private function make_file(string $name, string $content): string {
        $path = make_request_directory() . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * The form needs names, a phone, a major and the consent, and checks the email and the exam rows.
     */
    public function test_form_validation(): void {
        apply_form::mock_submit($this->form_data());
        $data = (new apply_form())->get_data();
        $this->assertNotNull($data);
        $this->assertSame('Saruul', $data->firstname);

        $form = new apply_form();
        $errors = $form->validation($this->form_data([
            'lastname' => ' ',
            'firstname' => '',
            'phone' => '12',
            'email' => 'not an email',
            'majorid' => $this->hidden->id,
            'consent' => 0,
            'subject0' => 'Mongolian language',
            'points0' => '',
            'subject1' => '',
            'points1' => '600',
            'subject2' => 'Chemistry',
            'points2' => '801',
            'subject3' => 'Physics',
            'points3' => 'many',
        ]), []);
        $expected = ['lastname', 'firstname', 'phone', 'email', 'majorid', 'consent', 'score0', 'score1', 'score2', 'score3'];
        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $errors, $key);
        }
        $this->assertArrayNotHasKey('score4', $errors);
        $this->assertSame(get_string('admission_scorebothneeded', 'local_darimaa'), $errors['score0']);
        $this->assertSame(get_string('admission_scorerange', 'local_darimaa', 800), $errors['score2']);

        // Without the consent the form is not accepted.
        apply_form::mock_submit($this->form_data(['consent' => 0]));
        $this->assertNull((new apply_form())->get_data());

        // Staff may choose a hidden major and need no consent.
        $staffform = new apply_form(null, ['staff' => true]);
        $errors = $staffform->validation($this->form_data(['majorid' => $this->hidden->id, 'consent' => 0]), []);
        $this->assertSame([], $errors);

        // Exam rows: a comma or a point before the decimals.
        $this->assertSame(540.5, applicants::parse_score('540,5'));
        $this->assertSame(800.0, applicants::parse_score('800'));
        $this->assertNull(applicants::parse_score('-1'));
        $this->assertNull(applicants::check_score_row('', ''));
        $this->assertTrue(applicants::valid_phone('(+976) 0000-0000'));
        $this->assertFalse(applicants::valid_phone('call me'));
    }

    /**
     * The certificate must be a PDF, JPG or PNG by name and content, and not too big.
     */
    public function test_certificate_type_and_size(): void {
        $pdf = $this->make_file('score.pdf', "%PDF-1.4\ninvented certificate");
        $png = $this->make_file('score.png', "\x89PNG\r\n\x1a\n....");
        $jpg = $this->make_file('score.JPG', "\xFF\xD8\xFF\xE0....");
        $this->assertNull(applicants::check_certificate($pdf, 'score.pdf'));
        $this->assertNull(applicants::check_certificate($png, 'score.png'));
        $this->assertNull(applicants::check_certificate($jpg, 'score.JPG'));

        $this->assertSame('admission_filetype', applicants::check_certificate($pdf, 'score.docx'));
        $this->assertSame('admission_filetype', applicants::check_certificate($png, 'score.pdf'));
        $this->assertSame('admission_fileempty', applicants::check_certificate($this->make_file('empty.pdf', ''), 'empty.pdf'));

        set_config('admissionmaxmb', 1, 'local_darimaa');
        $big = $this->make_file('big.pdf', '%PDF' . str_repeat('x', 1024 * 1024));
        $this->assertSame('admission_filetoobig', applicants::check_certificate($big, 'big.pdf'));

        // What PHP says about an upload.
        $this->assertNull(applicants::check_upload(null));
        $this->assertNull(applicants::check_upload(['error' => UPLOAD_ERR_NO_FILE]));
        $this->assertSame('admission_filetoobig', applicants::check_upload(['error' => UPLOAD_ERR_INI_SIZE]));
        $this->assertSame('admission_fileempty', applicants::check_upload(['error' => UPLOAD_ERR_PARTIAL]));
        // A file PHP did not receive by upload is refused.
        $this->assertSame('admission_fileempty', applicants::check_upload([
            'error' => UPLOAD_ERR_OK,
            'tmp_name' => $pdf,
            'name' => 'score.pdf',
        ]));

        // The form shows the upload error.
        $_FILES[apply_form::FILEFIELD] = ['error' => UPLOAD_ERR_INI_SIZE, 'name' => 'big.pdf', 'tmp_name' => '', 'size' => 0];
        $errors = (new apply_form())->validation($this->form_data(), []);
        $this->assertSame(get_string('admission_filetoobig', 'local_darimaa', display_size(1024 * 1024)), $errors['certificate']);
    }

    /**
     * A sent form adds the applicant with the exam rows and stores the certificate in the system context.
     */
    public function test_submit_stores_the_applicant_and_the_certificate(): void {
        $pdf = $this->make_file('score.pdf', "%PDF-1.4\ninvented certificate");

        $sink = $this->redirectEvents();
        $data = (object) $this->form_data(['email' => ' saruul@example.invalid ']);
        $id = applicants::submit($data, '192.0.2.10', $pdf, 'My score.pdf');
        $events = $sink->get_events();
        $sink->close();

        $applicant = applicants::get($id);
        $this->assertSame('Inventova', $applicant->lastname);
        $this->assertSame('saruul@example.invalid', $applicant->email);
        $this->assertEquals(2026, $applicant->admissionyear);
        $this->assertSame(applicants::STATUS_NEW, $applicant->status);
        $this->assertNull($applicant->chance);
        $this->assertSame(applicants::SOURCE_FORM, $applicant->source);
        $this->assertEquals(1, $applicant->consent);
        $this->assertEquals(0, $applicant->createdby);
        $this->assertSame([
            ['subject' => 'Mongolian language', 'score' => 612.0],
            ['subject' => 'Mathematics', 'score' => 540.5],
        ], applicants::get_scores($id));

        $file = applicants::get_certificate($id);
        $this->assertNotNull($file);
        $this->assertEquals(\core\context\system::instance()->id, $file->get_contextid());
        $this->assertSame('local_darimaa', $file->get_component());
        $this->assertSame('admission', $file->get_filearea());
        $this->assertEquals($id, $file->get_itemid());
        $this->assertSame('My score.pdf', $file->get_filename());

        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_darimaa\event\applicant_created::class, $events[0]);
        $this->assertEquals($id, $events[0]->objectid);
        // The log holds ids only.
        $this->assertSame(['source' => 'form'], $events[0]->other);

        // A major with applicants cannot be deleted.
        $this->expectException(\core\exception\moodle_exception::class);
        $this->expectExceptionMessage(get_string('major_inuse', 'local_darimaa'));
        majors::delete((int) $this->major->id);
    }

    /**
     * Closed admissions refuse the form.
     */
    public function test_closed_admissions_refuse_the_form(): void {
        global $DB;
        set_config('admissionsopen', 0, 'local_darimaa');
        try {
            applicants::submit((object) $this->form_data(), '192.0.2.11');
            $this->fail('The form was accepted.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('admission_closed', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records(applicants::TABLE));
    }

    /**
     * A filled hidden field stores nothing, and a hidden major or a missing consent is refused.
     */
    public function test_honeypot_hidden_major_and_consent(): void {
        global $DB;

        $this->assertNull(applicants::submit((object) $this->form_data(['website' => 'http://spam.example']), '192.0.2.12'));
        $this->assertSame(0, $DB->count_records(applicants::TABLE));

        foreach ([['majorid' => $this->hidden->id], ['consent' => 0]] as $changes) {
            try {
                applicants::submit((object) $this->form_data($changes), '192.0.2.13');
                $this->fail('The form was accepted.');
            } catch (\core\exception\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['invalidparameter', 'admission_consentneeded']);
            }
        }
        $this->assertSame(0, $DB->count_records(applicants::TABLE));
    }

    /**
     * One address can send at most 5 forms an hour.
     */
    public function test_hourly_limit(): void {
        global $DB;

        for ($i = 1; $i <= rate_limiter::LIMIT; $i++) {
            $this->assertNotNull(applicants::submit((object) $this->form_data(['firstname' => 'Applicant ' . $i]), '192.0.2.20'));
        }
        try {
            applicants::submit((object) $this->form_data(), '192.0.2.20');
            $this->fail('The sixth form was accepted.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('admission_toomany', $e->errorcode);
        }
        $this->assertSame(rate_limiter::LIMIT, $DB->count_records(applicants::TABLE));
        $this->assertTrue(rate_limiter::is_limited('192.0.2.20'));

        // Another address may still send the form, and an hour later the first one may too.
        $this->assertNotNull(applicants::submit((object) $this->form_data(), '192.0.2.21'));
        $this->assertFalse(rate_limiter::is_limited('192.0.2.20', time() + HOURSECS + 1));

        // Robots count too.
        for ($i = 1; $i <= rate_limiter::LIMIT; $i++) {
            rate_limiter::record('198.51.100.7');
        }
        $this->assertTrue(rate_limiter::is_limited('198.51.100.7'));
    }
}
