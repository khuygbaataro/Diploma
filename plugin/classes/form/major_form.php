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

use local_darimaa\local\majors;

/**
 * Adds or edits a major of the admission.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class major_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('text', 'name', get_string('major_name', 'local_darimaa'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('text', 'shortname', get_string('major_shortname', 'local_darimaa'), ['size' => 20]);
        $mform->setType('shortname', PARAM_TEXT);
        $mform->addRule('shortname', null, 'required', null, 'client');
        $mform->addRule('shortname', get_string('maximumchars', '', 50), 'maxlength', 50, 'client');

        $mform->addElement('text', 'codeprefix', get_string('major_codeprefix', 'local_darimaa'), ['size' => 10]);
        $mform->setType('codeprefix', PARAM_ALPHANUMEXT);
        $mform->addRule('codeprefix', get_string('maximumchars', '', 20), 'maxlength', 20, 'client');
        $mform->addHelpButton('codeprefix', 'major_codeprefix', 'local_darimaa');

        $mform->addElement('advcheckbox', 'visible', get_string('major_visible', 'local_darimaa'));
        $mform->setDefault('visible', 1);

        $this->add_action_buttons();
    }

    /**
     * Refuses an empty name and a short name another major has.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors keyed by element.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim($data['name']) === '') {
            $errors['name'] = get_string('required');
        }
        if (trim($data['shortname']) === '') {
            $errors['shortname'] = get_string('required');
        } else if (majors::shortname_taken($data['shortname'], (int) $data['id'])) {
            $errors['shortname'] = get_string('major_shortname_taken', 'local_darimaa');
        }
        return $errors;
    }
}
