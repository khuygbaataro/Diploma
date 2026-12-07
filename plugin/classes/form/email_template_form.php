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

use local_darimaa\local\email_templates;

/**
 * Edits the email template of a major, or the template for the majors without their own.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email_template_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'majorid', 0);
        $mform->setType('majorid', PARAM_INT);

        $placeholders = implode(' ', array_map(
            static fn(string $name): string => '{' . $name . '}',
            email_templates::PLACEHOLDERS
        ));
        $mform->addElement(
            'static',
            'placeholders',
            get_string('emailtemplate_placeholders', 'local_darimaa'),
            \core\output\html_writer::tag('code', $placeholders)
        );

        $mform->addElement('text', 'subject', get_string('emailtemplate_subject', 'local_darimaa'), ['size' => 70]);
        $mform->setType('subject', PARAM_TEXT);
        $mform->addRule('subject', null, 'required', null, 'client');
        $mform->addRule(
            'subject',
            get_string('maximumchars', '', email_templates::MAX_SUBJECT),
            'maxlength',
            email_templates::MAX_SUBJECT,
            'client'
        );

        $mform->addElement('textarea', 'body', get_string('emailtemplate_body', 'local_darimaa'), ['rows' => 12, 'cols' => 70]);
        $mform->setType('body', PARAM_TEXT);
        $mform->addRule('body', null, 'required', null, 'client');

        $this->add_action_buttons();
    }

    /**
     * Refuses an empty subject or text.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors keyed by element.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (['subject', 'body'] as $field) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                $errors[$field] = get_string('required');
            }
        }
        return $errors;
    }
}
