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

namespace local_darimaa\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_darimaa\local\enrol_by_code;

/**
 * Enrols the students of a list of codes into a course, after the linked teacher confirmed the preview.
 *
 * Nobody is enrolled when the number of students to enrol is no longer the number in the preview.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_students extends bot_function {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::account_parameters() + [
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'codes' => new external_value(PARAM_RAW, 'The student codes, as in the preview'),
            'expected' => new external_value(PARAM_INT, 'The number of students to enrol that the teacher saw'),
        ]);
    }

    /**
     * Enrols the students for the linked teacher.
     *
     * @param string $channel The chat app.
     * @param string $externalid The account id in the chat app.
     * @param int $courseid The course.
     * @param string $codes The student codes.
     * @param int $expected The number of students to enrol in the preview.
     * @return array
     */
    public static function execute(string $channel, string $externalid, int $courseid, string $codes, int $expected): array {
        [
            'channel' => $channel,
            'externalid' => $externalid,
            'courseid' => $courseid,
            'codes' => $codes,
            'expected' => $expected,
        ] = self::validate_parameters(self::execute_parameters(), [
            'channel' => $channel,
            'externalid' => $externalid,
            'courseid' => $courseid,
            'codes' => $codes,
            'expected' => $expected,
        ]);

        $prepared = preview_enrolment::prepare($channel, $externalid, $courseid, $codes);
        if (!$prepared) {
            return ['linked' => false, 'changed' => false, 'enrolled' => 0, 'toenrol' => 0, 'coursename' => ''];
        }
        [$course, $teacher] = $prepared;
        $done = enrol_by_code::enrol($course, $teacher, $codes, $expected);
        return [
            'linked' => true,
            'changed' => $done['changed'],
            'enrolled' => $done['enrolled'],
            'toenrol' => count($done['result'][enrol_by_code::TOENROL]),
            'coursename' => preview_enrolment::course_name($course),
        ];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'linked' => new external_value(PARAM_BOOL, 'Whether the chat account is linked to an active user'),
            'changed' => new external_value(
                PARAM_BOOL,
                'Whether the list gives another number than expected; then nobody is enrolled'
            ),
            'enrolled' => new external_value(PARAM_INT, 'The number of students enrolled'),
            'toenrol' => new external_value(PARAM_INT, 'The number of students the list gives to enrol now'),
            'coursename' => new external_value(PARAM_RAW, 'The course name'),
        ]);
    }
}
