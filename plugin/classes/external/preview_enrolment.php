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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_darimaa\local\enrol_by_code;
use local_darimaa\local\link_manager;

/**
 * Shows a linked teacher who of a list of student codes would be enrolled in a course. Nothing changes.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_enrolment extends bot_function {
    /** @var int The longest list of codes, in characters. */
    public const MAX_TEXT = 20000;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::account_parameters() + [
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'codes' => new external_value(PARAM_RAW, 'The student codes, separated by new lines, commas, spaces or tabs'),
        ]);
    }

    /**
     * Checks the parameters and the teacher, and matches the codes.
     *
     * @param string $channel The chat app.
     * @param string $externalid The account id in the chat app.
     * @param int $courseid The course.
     * @param string $codes The student codes.
     * @return array|null The course, the teacher and the result of matching, or null when the account is not linked.
     */
    public static function prepare(string $channel, string $externalid, int $courseid, string $codes): ?array {
        self::require_bot($channel);
        $teacher = link_manager::get_user($channel, $externalid);
        if (!$teacher) {
            return null;
        }
        if (\core_text::strlen($codes) > self::MAX_TEXT) {
            throw new \core\exception\moodle_exception('enrol_toomany', 'local_darimaa', '', enrol_by_code::MAX_CODES);
        }
        $course = get_course($courseid);
        enrol_by_code::require_can_enrol($course, $teacher);
        if (!enrol_by_code::get_manual_instance($course)) {
            throw new \core\exception\moodle_exception('enrol_nomanual', 'local_darimaa');
        }
        return [$course, $teacher];
    }

    /**
     * Matches the codes for the linked teacher.
     *
     * @param string $channel The chat app.
     * @param string $externalid The account id in the chat app.
     * @param int $courseid The course.
     * @param string $codes The student codes.
     * @return array
     */
    public static function execute(string $channel, string $externalid, int $courseid, string $codes): array {
        [
            'channel' => $channel,
            'externalid' => $externalid,
            'courseid' => $courseid,
            'codes' => $codes,
        ] = self::validate_parameters(self::execute_parameters(), [
            'channel' => $channel,
            'externalid' => $externalid,
            'courseid' => $courseid,
            'codes' => $codes,
        ]);

        $prepared = self::prepare($channel, $externalid, $courseid, $codes);
        if (!$prepared) {
            return ['linked' => false, 'coursename' => '', 'categories' => self::export([])];
        }
        [$course] = $prepared;
        return [
            'linked' => true,
            'coursename' => self::course_name($course),
            'categories' => self::export(enrol_by_code::match($course, $codes)),
        ];
    }

    /**
     * The course name as the bot shows it.
     *
     * @param \stdClass $course The course.
     * @return string
     */
    public static function course_name(\stdClass $course): string {
        $context = \core\context\course::instance($course->id);
        return format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
    }

    /**
     * Turns a result of matching into the reply: names only for the students to enrol.
     *
     * @param array $result A result of enrol_by_code::match(), or [] for an empty one.
     * @return array
     */
    public static function export(array $result): array {
        $categories = [];
        foreach (enrol_by_code::CATEGORIES as $category) {
            $rows = $result[$category] ?? [];
            if ($category === enrol_by_code::TOENROL) {
                $categories[$category] = array_map(
                    static fn(array $row): array => ['code' => $row['code'], 'fullname' => $row['fullname']],
                    $rows
                );
            } else {
                $categories[$category] = array_column($rows, 'code');
            }
        }
        return $categories;
    }

    /**
     * Describes the categories of a result.
     *
     * @return external_single_structure
     */
    public static function categories_structure(): external_single_structure {
        $codes = static fn(string $description): external_multiple_structure =>
            new external_multiple_structure(new external_value(PARAM_RAW, 'A student code as given'), $description);
        return new external_single_structure([
            enrol_by_code::TOENROL => new external_multiple_structure(new external_single_structure([
                'code' => new external_value(PARAM_RAW, 'The student code as given'),
                'fullname' => new external_value(PARAM_RAW, 'The full name of the student'),
            ]), 'Students who can be enrolled'),
            enrol_by_code::ENROLLED => $codes('Students already enrolled in the course'),
            enrol_by_code::SUSPENDED => $codes('Students whose enrolment is suspended or ended; left as it is'),
            enrol_by_code::NOTFOUND => $codes('Codes that match no account'),
            enrol_by_code::NOLOGIN => $codes('Accounts that are suspended or cannot log in; not enrolled'),
            enrol_by_code::MULTIPLE => $codes('Codes that match more than one account; not enrolled'),
            enrol_by_code::REPEATED => $codes('Codes that came earlier in the list'),
        ]);
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'linked' => new external_value(PARAM_BOOL, 'Whether the chat account is linked to an active user'),
            'coursename' => new external_value(PARAM_RAW, 'The course name'),
            'categories' => self::categories_structure(),
        ]);
    }
}
