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
use local_darimaa\local\applicants;

/**
 * Changes the status and the chance of enrolment of an applicant.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applicant_state_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'state');
        $mform->setType('action', PARAM_ALPHA);

        $statuses = applicant_timeline::choosable_statuses();
        $current = (string) ($this->_customdata['status'] ?? '');
        if ($current !== '' && !array_key_exists($current, $statuses)) {
            // An applicant confirmed in a later version keeps a status that cannot be chosen now.
            $statuses[$current] = applicants::status_names()[$current] ?? $current;
        }
        $mform->addElement('select', 'status', get_string('applicant_status', 'local_darimaa'), $statuses);
        $mform->addElement('select', 'chance', get_string('applicant_chance', 'local_darimaa'), applicants::chance_names());

        $this->add_action_buttons(false, get_string('savechanges'));
    }
}
