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

use local_darimaa\local\applicant_timeline;

/**
 * Adds a note to the timeline of an applicant, with the result of a call when there was one.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applicant_note_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'note');
        $mform->setType('action', PARAM_ALPHA);

        $results = ['' => get_string('applicant_contact_none', 'local_darimaa')];
        foreach (applicant_timeline::CONTACT_RESULTS as $result) {
            $results[$result] = get_string('applicant_contact_' . $result, 'local_darimaa');
        }
        $mform->addElement('select', 'contactresult', get_string('applicant_contact', 'local_darimaa'), $results);

        $mform->addElement('textarea', 'note', get_string('applicant_note', 'local_darimaa'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('note', PARAM_TEXT);

        $this->add_action_buttons(false, get_string('applicant_note_add', 'local_darimaa'));
    }

    /**
     * Refuses a note with neither text nor a call result.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors keyed by element.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['note'] ?? '')) === '' && ($data['contactresult'] ?? '') === '') {
            $errors['note'] = get_string('applicant_noteempty', 'local_darimaa');
        }
        return $errors;
    }
}
