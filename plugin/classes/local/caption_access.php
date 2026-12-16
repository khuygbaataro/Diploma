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

namespace local_darimaa\local;

/**
 * Which students are shown captions under lecture videos.
 *
 * Only a teacher or a manager marks a student; the student does not choose. Only the mark is kept,
 * never a reason or a diagnosis. A mark holds in every course of the student.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class caption_access {
    /** @var string The table. */
    public const TABLE = 'local_darimaa_access';

    /** @var bool[] Answers of needs_captions() in this request, by user id. */
    private static $cache = [];

    /**
     * Whether a user is shown captions under lecture videos.
     *
     * @param int $userid The user.
     * @return bool
     */
    public static function needs_captions(int $userid): bool {
        global $DB;

        if (!array_key_exists($userid, self::$cache)) {
            self::$cache[$userid] = $userid > 0 && $DB->record_exists(self::TABLE, ['userid' => $userid, 'captions' => 1]);
        }
        return self::$cache[$userid];
    }

    /**
     * Returns the students of a course with their mark, sorted by name.
     *
     * @param \core\context\course $context The course context.
     * @param int[]|null $groupids Only members of these groups, or null for all students.
     * @return \stdClass[] User records with the name fields and captions (bool), keyed by user id.
     */
    public static function get_students(\core\context\course $context, ?array $groupids = null): array {
        global $DB;

        $students = course_students::get_users($context, $groupids);
        if (!$students) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED);
        $marked = $DB->get_records_select_menu(self::TABLE, "userid $insql AND captions = 1", $params, '', 'userid, captions');
        foreach ($students as $id => $student) {
            $student->captions = isset($marked[$id]);
        }
        return $students;
    }

    /**
     * Counts the students of a course who are shown captions.
     *
     * @param \core\context\course $context The course context.
     * @return int
     */
    public static function count_marked(\core\context\course $context): int {
        global $DB;

        $students = course_students::get_sql($context);
        if (!$students) {
            return 0;
        }
        [$sql, $params] = $students;
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {" . self::TABLE . "} a
               JOIN ($sql) std ON std.userid = a.userid
              WHERE a.captions = 1",
            $params
        );
    }

    /**
     * Marks or unmarks the students of a course. Users who are not students of the course, or not in the
     * given groups, are left alone.
     *
     * @param \core\context\course $context The course context.
     * @param bool[] $marks The new marks, by user id.
     * @param int $setby The teacher or manager.
     * @param int[]|null $groupids Only members of these groups, or null for all students.
     * @return int How many marks changed.
     */
    public static function save(\core\context\course $context, array $marks, int $setby, ?array $groupids = null): int {
        global $DB;

        $students = course_students::get_users($context, $groupids);
        $now = time();
        $changed = 0;
        foreach ($marks as $userid => $captions) {
            $userid = (int) $userid;
            if (!isset($students[$userid])) {
                continue;
            }
            $record = $DB->get_record(self::TABLE, ['userid' => $userid]);
            if ($record && (bool) $record->captions === (bool) $captions) {
                continue;
            }
            if (!$record && !$captions) {
                continue;
            }
            if ($record && !$captions) {
                // An unmarked student needs no record at all.
                $DB->delete_records(self::TABLE, ['id' => $record->id]);
            } else {
                $DB->insert_record(self::TABLE, (object) [
                    'userid' => $userid,
                    'captions' => 1,
                    'setby' => $setby,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
            unset(self::$cache[$userid]);
            $changed++;
        }
        return $changed;
    }

    /**
     * Forgets a deleted user: their mark, and their name on the marks they set.
     *
     * @param int $userid The user.
     */
    public static function forget_user(int $userid): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['userid' => $userid]);
        $DB->set_field(self::TABLE, 'setby', 0, ['setby' => $userid]);
        unset(self::$cache[$userid]);
    }

    /**
     * Forgets the answers kept for this request. For tests.
     */
    public static function reset_cache(): void {
        self::$cache = [];
    }
}
