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
 * Event triggered when a teacher enrols students into a course from a list of student codes.
 *
 * Moodle's own enrolment events are triggered for each student as well.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int count: number of students enrolled.
 *      - int groupid: the group they were added to, or 0.
 * }
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class students_enrolled extends \core\event\base {
    /**
     * Sets the basic event properties.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventstudentsenrolled', 'local_darimaa');
    }

    /**
     * Returns a non-localised description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $group = empty($this->other['groupid']) ? '' : " and added them to the group with id '{$this->other['groupid']}'";
        return "The user with id '{$this->userid}' enrolled {$this->other['count']} student(s) by student code " .
            "into the course with id '{$this->courseid}'{$group}.";
    }

    /**
     * Returns the URL of the page to enrol students by code.
     *
     * @return \core\url
     */
    public function get_url() {
        return new \core\url('/local/darimaa/enrol.php', ['id' => $this->courseid]);
    }

    /**
     * Checks that the event has the data it needs.
     *
     * @throws \core\exception\coding_exception
     */
    protected function validate_data() {
        parent::validate_data();

        if (!isset($this->other['count'])) {
            throw new \core\exception\coding_exception('The \'count\' value must be set in other.');
        }
        if ($this->contextlevel != CONTEXT_COURSE) {
            throw new \core\exception\coding_exception('Context level must be CONTEXT_COURSE.');
        }
    }

    /**
     * The group id needs mapping during restore.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['groupid' => ['db' => 'groups', 'restore' => 'group']];
    }
}
