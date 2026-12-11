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

namespace local_darimaa\event;

/**
 * Event triggered when a person applies a semester of the student information system to Moodle.
 *
 * Moodle's own course, group and enrolment events are triggered for each change as well.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string semester: the semester code.
 *      - int users: accounts created (missing in events of version 0.12).
 *      - int courses: courses created.
 *      - int groups: groups created.
 *      - int teachers: teachers enrolled or given the teacher role.
 *      - int students: students enrolled.
 *      - int members: group memberships added.
 * }
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sis_synced extends \core\event\base {
    /**
     * Sets the basic event properties.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsissynced', 'local_darimaa');
    }

    /**
     * Returns a non-localised description of what happened.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' applied the semester '{$this->other['semester']}' of the student " .
            "information system: " . ($this->other['users'] ?? 0) . " account(s), {$this->other['courses']} course(s) and " .
            "{$this->other['groups']} group(s) created, " .
            "{$this->other['teachers']} teacher(s) and {$this->other['students']} student(s) enrolled.";
    }

    /**
     * Returns the URL of the sync page.
     *
     * @return \core\url
     */
    public function get_url() {
        return new \core\url('/local/darimaa/sis.php', ['semester' => $this->other['semester']]);
    }

    /**
     * Checks that the event has the data it needs.
     *
     * @throws \core\exception\coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['semester', 'courses', 'groups', 'teachers', 'students', 'members'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \core\exception\coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    /**
     * Nothing in other points to another record.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
