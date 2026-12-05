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

/**
 * Lets a teacher paste student codes, and choose a group, to see who would be enrolled.
 *
 * Custom data: 'groups', group names keyed by id (may be empty).
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('textarea', 'codes', get_string('enrol_codes', 'local_darimaa'), ['rows' => 12, 'cols' => 40]);
        $mform->setType('codes', PARAM_RAW);
        $mform->addRule('codes', null, 'required', null, 'client');

        $groups = $this->_customdata['groups'];
        if ($groups) {
            $mform->addElement(
                'select',
                'groupid',
                get_string('enrol_group', 'local_darimaa'),
                [0 => get_string('enrol_nogroup', 'local_darimaa')] + $groups
            );
        } else {
            $mform->addElement('hidden', 'groupid', 0);
        }
        $mform->setType('groupid', PARAM_INT);

        $this->add_action_buttons(false, get_string('enrol_preview', 'local_darimaa'));
    }

    /**
     * Asks for at least one code.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['codes'] ?? '')) === '') {
            $errors['codes'] = get_string('required');
        }
        return $errors;
    }
}
