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

namespace local_darimaa\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_darimaa\local\admissions;
use local_darimaa\local\applicants;
use local_darimaa\local\majors;

/**
 * The admission form: for visitors on the public page, and for staff who add or correct an applicant.
 *
 * Custom data: staff (bool) for the staff version, which has no consent box, hidden field or
 * reCAPTCHA and offers all majors, also hidden ones.
 *
 * The certificate is a plain file field, because visitors are not logged in and cannot use
 * Moodle's file picker. It is checked here and stored by the page.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apply_form extends \moodleform {
    /** @var string The name of the file field. */
    public const FILEFIELD = 'certificate';

    /**
     * Sends files with the form.
     *
     * @param mixed $action The URL to send the form to.
     * @param mixed $customdata staff.
     */
    public function __construct($action = null, $customdata = null) {
        parent::__construct($action, $customdata, 'post', '', ['enctype' => 'multipart/form-data']);
    }

    /**
     * Whether this is the staff version.
     *
     * @return bool
     */
    private function for_staff(): bool {
        return !empty($this->_customdata['staff']);
    }

    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $staff = $this->for_staff();

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        foreach (['lastname' => 100, 'firstname' => 100] as $name => $length) {
            $mform->addElement('text', $name, get_string('applicant_' . $name, 'local_darimaa'), ['size' => 40]);
            $mform->setType($name, PARAM_TEXT);
            $mform->addRule($name, null, 'required', null, 'client');
            $mform->addRule($name, get_string('maximumchars', '', $length), 'maxlength', $length, 'client');
        }

        $mform->addElement('text', 'phone', get_string('applicant_phone', 'local_darimaa'), [
            'size' => 20,
            'type' => 'tel',
            'autocomplete' => 'tel',
        ]);
        $mform->setType('phone', PARAM_TEXT);
        $mform->addRule('phone', null, 'required', null, 'client');

        $mform->addElement('text', 'email', get_string('applicant_email', 'local_darimaa'), [
            'size' => 40,
            'type' => 'email',
            'autocomplete' => 'email',
        ]);
        $mform->setType('email', PARAM_RAW_TRIMMED);

        $mform->addElement('text', 'school', get_string('applicant_school', 'local_darimaa'), ['size' => 40]);
        $mform->setType('school', PARAM_TEXT);
        $mform->addRule('school', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('text', 'city', get_string('applicant_city', 'local_darimaa'), ['size' => 30]);
        $mform->setType('city', PARAM_TEXT);
        $mform->addRule('city', get_string('maximumchars', '', 100), 'maxlength', 100, 'client');

        $majors = majors::get_menu(!$staff);
        $mform->addElement('select', 'majorid', get_string('major', 'local_darimaa'), ['' => get_string('choosedots')] + $majors);
        $mform->addRule('majorid', null, 'required', null, 'client');

        $mform->addElement('header', 'scoresheader', get_string('admission_scores', 'local_darimaa'));
        $mform->setExpanded('scoresheader');
        $mform->addElement('static', 'scoreshelp', '', get_string('admission_scores_help', 'local_darimaa'));
        for ($i = 0; $i < applicants::MAX_SCORES; $i++) {
            $mform->addGroup([
                $mform->createElement('text', 'subject' . $i, get_string('admission_subject', 'local_darimaa'), [
                    'size' => 25,
                    'placeholder' => get_string('admission_subject', 'local_darimaa'),
                ]),
                $mform->createElement('text', 'points' . $i, get_string('admission_points', 'local_darimaa'), [
                    'size' => 6,
                    'inputmode' => 'decimal',
                    'placeholder' => get_string('admission_points', 'local_darimaa'),
                ]),
            ], 'score' . $i, get_string('admission_scorerow', 'local_darimaa', $i + 1), ' ', false);
            $mform->setType('subject' . $i, PARAM_TEXT);
            $mform->setType('points' . $i, PARAM_RAW_TRIMMED);
        }

        $field = \core\output\html_writer::empty_tag('input', [
            'type' => 'file',
            'name' => self::FILEFIELD,
            'id' => 'id_' . self::FILEFIELD,
            'accept' => '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png',
            'class' => 'form-control',
        ]);
        $hint = \core\output\html_writer::div(
            get_string('admission_certificate_help', 'local_darimaa', display_size(admissions::max_bytes())),
            'form-text text-muted'
        );
        $mform->addElement('static', self::FILEFIELD, get_string('admission_certificate', 'local_darimaa'), $field . $hint);

        if (!$staff) {
            // Robots fill in every field. People do not see this one.
            $mform->addElement('html', '<div class="d-none" aria-hidden="true">');
            $mform->addElement('text', 'website', get_string('admission_website', 'local_darimaa'), [
                'tabindex' => '-1',
                'autocomplete' => 'off',
            ]);
            $mform->setType('website', PARAM_RAW);
            $mform->addElement('html', '</div>');

            if (self::recaptcha_enabled()) {
                $mform->addElement('recaptcha', 'recaptcha_element', get_string('security_question', 'auth'));
                $mform->closeHeaderBefore('recaptcha_element');
            }

            $mform->addElement('advcheckbox', 'consent', '', s(admissions::consent()));
            $mform->closeHeaderBefore('consent');
        }

        $this->add_action_buttons($staff, $staff ? get_string('savechanges') : get_string('admission_send', 'local_darimaa'));
    }

    /**
     * Whether the site has reCAPTCHA keys.
     *
     * @return bool
     */
    public static function recaptcha_enabled(): bool {
        global $CFG;
        return !empty($CFG->recaptchapublickey) && !empty($CFG->recaptchaprivatekey);
    }

    /**
     * Checks the fields, the exam rows, the certificate, the consent and the reCAPTCHA.
     *
     * @param array $data The submitted data.
     * @param array $files Not used: the certificate is a plain file field.
     * @return array Errors keyed by element.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        foreach (['lastname', 'firstname'] as $name) {
            if (trim((string) ($data[$name] ?? '')) === '') {
                $errors[$name] = get_string('required');
            }
        }
        if (!applicants::valid_phone((string) ($data['phone'] ?? ''))) {
            $errors['phone'] = get_string('admission_phoneinvalid', 'local_darimaa');
        }
        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '' && (!validate_email($email) || \core_text::strlen($email) > 100)) {
            $errors['email'] = get_string('invalidemail');
        }
        if (!array_key_exists((int) ($data['majorid'] ?? 0), majors::get_menu(!$this->for_staff()))) {
            $errors['majorid'] = get_string('required');
        }
        for ($i = 0; $i < applicants::MAX_SCORES; $i++) {
            $error = applicants::check_score_row((string) ($data['subject' . $i] ?? ''), (string) ($data['points' . $i] ?? ''));
            if ($error) {
                $errors['score' . $i] = get_string($error, 'local_darimaa', applicants::MAX_SCORE);
            }
        }
        $error = applicants::check_upload($_FILES[self::FILEFIELD] ?? null);
        if ($error) {
            $errors[self::FILEFIELD] = get_string($error, 'local_darimaa', display_size(admissions::max_bytes()));
        }

        if (!$this->for_staff()) {
            if (empty($data['consent'])) {
                $errors['consent'] = get_string('admission_consentneeded', 'local_darimaa');
            }
            if (self::recaptcha_enabled()) {
                $element = $this->_form->getElement('recaptcha_element');
                $response = $this->_form->_submitValues['g-recaptcha-response'] ?? '';
                if ($response === '') {
                    $errors['recaptcha_element'] = get_string('missingrecaptchachallengefield');
                } else if (!$element->verify($response)) {
                    $errors['recaptcha_element'] = get_string('incorrectpleasetryagain', 'auth');
                }
            }
        }
        return $errors;
    }

    /**
     * Returns the certificate the visitor attached, after validation.
     *
     * @return array|null path and name, or null when no file was attached.
     */
    public function get_certificate(): ?array {
        $upload = $_FILES[self::FILEFIELD] ?? null;
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            return null;
        }
        return ['path' => $upload['tmp_name'], 'name' => (string) $upload['name']];
    }
}
