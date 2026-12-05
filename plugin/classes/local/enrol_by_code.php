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
 * Matches pasted student codes against existing accounts, to enrol many students into a course at once.
 *
 * Codes are matched without regard to capital letters against the field chosen in the plugin
 * settings (see {@see student_code}). No account is ever created.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_by_code {
    /** @var int The most codes in one list. */
    public const MAX_CODES = 500;

    /** @var string An account that can be enrolled. */
    public const TOENROL = 'toenrol';

    /** @var string An account with an active enrolment in the course already. */
    public const ENROLLED = 'enrolled';

    /** @var string An account whose enrolment in the course is suspended or not current. */
    public const SUSPENDED = 'suspended';

    /** @var string A code that matches no account. */
    public const NOTFOUND = 'notfound';

    /** @var string An account that is suspended or of the type "nologin": it is not enrolled. */
    public const NOLOGIN = 'nologin';

    /** @var string A code that matches more than one account: nobody is enrolled for it. */
    public const MULTIPLE = 'multiple';

    /** @var string A code that came earlier in the same list. */
    public const REPEATED = 'repeated';

    /** @var string[] The categories, in the order they are shown. */
    public const CATEGORIES = [
        self::TOENROL,
        self::ENROLLED,
        self::SUSPENDED,
        self::NOTFOUND,
        self::NOLOGIN,
        self::MULTIPLE,
        self::REPEATED,
    ];

    /**
     * The role new students get: the first role of the archetype "student".
     *
     * @return \stdClass|null The role, or null when the site has no student role.
     */
    public static function get_student_role(): ?\stdClass {
        $roles = get_archetype_roles('student');
        return $roles ? reset($roles) : null;
    }

    /**
     * The course's first active manual enrolment method.
     *
     * @param \stdClass $course The course.
     * @return \stdClass|null The enrolment instance, or null when the course has none or manual enrolment is off.
     */
    public static function get_manual_instance(\stdClass $course): ?\stdClass {
        if (!enrol_is_enabled('manual')) {
            return null;
        }
        foreach (enrol_get_instances($course->id, true) as $instance) {
            if ($instance->enrol === 'manual') {
                return $instance;
            }
        }
        return null;
    }

    /**
     * Whether a teacher may enrol students by code in a course: they may enrol with manual
     * enrolment and assign the student role there.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $teacher The teacher.
     * @return bool
     */
    public static function can_enrol(\stdClass $course, \stdClass $teacher): bool {
        $context = \core\context\course::instance($course->id);
        $role = self::get_student_role();
        if (
            !$role
            || !has_capability('enrol/manual:enrol', $context, $teacher)
            || !has_capability('moodle/role:assign', $context, $teacher)
        ) {
            return false;
        }
        return array_key_exists($role->id, get_assignable_roles($context, ROLENAME_ALIAS, false, $teacher));
    }

    /**
     * Stops when a teacher may not enrol students by code in a course.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $teacher The teacher.
     * @throws \core\exception\required_capability_exception
     */
    public static function require_can_enrol(\stdClass $course, \stdClass $teacher): void {
        if (!self::can_enrol($course, $teacher)) {
            throw new \core\exception\required_capability_exception(
                \core\context\course::instance($course->id),
                'enrol/manual:enrol',
                'nopermissions',
                ''
            );
        }
    }

    /**
     * Enrols the students of a list who can be enrolled, as students, with the course's manual
     * enrolment method, and adds them to a group if one is given.
     *
     * The list is matched again first. When the number of students to enrol is no longer the
     * number the teacher saw in the preview, nobody is enrolled and the new result is returned.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $teacher The teacher who confirmed the preview.
     * @param string $text The pasted codes.
     * @param int $expected The number of students to enrol that the teacher saw.
     * @param int $groupid A group of the course to add the students to, or 0.
     * @return array changed (bool), enrolled (the number of students enrolled) and result (as from match()).
     * @throws \core\exception\moodle_exception When the course has no manual enrolment or the group is wrong.
     */
    public static function enrol(\stdClass $course, \stdClass $teacher, string $text, int $expected, int $groupid = 0): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');

        self::require_can_enrol($course, $teacher);
        $context = \core\context\course::instance($course->id);
        $instance = self::get_manual_instance($course);
        if (!$instance) {
            throw new \core\exception\moodle_exception('enrol_nomanual', 'local_darimaa');
        }
        if ($groupid) {
            $group = groups_get_group($groupid);
            if (!$group || (int) $group->courseid !== (int) $course->id) {
                throw new \core\exception\moodle_exception('invalidparameter', 'debug');
            }
            if (!has_capability('moodle/course:managegroups', $context, $teacher)) {
                throw new \core\exception\required_capability_exception(
                    $context,
                    'moodle/course:managegroups',
                    'nopermissions',
                    ''
                );
            }
        }

        $result = self::match($course, $text);
        $students = $result[self::TOENROL];
        if (count($students) !== $expected) {
            return ['changed' => true, 'enrolled' => 0, 'result' => $result];
        }
        if (!$students) {
            return ['changed' => false, 'enrolled' => 0, 'result' => $result];
        }

        $plugin = enrol_get_plugin('manual');
        $roleid = (int) self::get_student_role()->id;
        $transaction = $DB->start_delegated_transaction();
        foreach ($students as $student) {
            $plugin->enrol_user($instance, $student['userid'], $roleid);
            if ($groupid) {
                groups_add_member($groupid, $student['userid']);
            }
        }
        \local_darimaa\event\students_enrolled::create([
            'context' => $context,
            'userid' => $teacher->id,
            'other' => ['count' => count($students), 'groupid' => $groupid],
        ])->trigger();
        try {
            $transaction->allow_commit();
        } catch (\core\exception\moodle_exception $e) {
            // Moodle sends the course welcome messages only after the commit. When a message output
            // fails then, for example email to a student without an email address, Moodle throws, but
            // the students are enrolled already, and that is what the teacher must be told.
            $states = self::get_enrolment_states($course, array_column($students, 'userid'));
            if ($DB->is_transaction_started() || count(array_keys($states, self::ENROLLED, true)) !== count($students)) {
                throw $e;
            }
            debugging(
                'The students were enrolled, but a message to them could not be sent: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }

        return ['changed' => false, 'enrolled' => count($students), 'result' => $result];
    }

    /**
     * Splits pasted text into codes: new lines, commas, semicolons, spaces and tabs separate them,
     * as when a column is copied from Excel.
     *
     * @param string $text The pasted text.
     * @return string[] The codes, in order, without empty ones.
     */
    public static function split_codes(string $text): array {
        return array_values(array_filter(
            preg_split('/[\s,;]+/u', $text) ?: [],
            static fn(string $code): bool => $code !== ''
        ));
    }

    /**
     * Sorts every code of a list into a category.
     *
     * @param \stdClass $course The course to enrol into.
     * @param string $text The pasted codes.
     * @return array[] For each category of {@see self::CATEGORIES}, rows with code, and with userid
     *                 and fullname for the accounts that were found.
     * @throws \core\exception\moodle_exception When the list has more than {@see self::MAX_CODES} codes.
     */
    public static function match(\stdClass $course, string $text): array {
        $codes = self::split_codes($text);
        if (count($codes) > self::MAX_CODES) {
            throw new \core\exception\moodle_exception('enrol_toomany', 'local_darimaa', '', self::MAX_CODES);
        }

        $result = array_fill_keys(self::CATEGORIES, []);
        $unique = [];
        foreach ($codes as $code) {
            $key = \core_text::strtolower($code);
            if (isset($unique[$key])) {
                $result[self::REPEATED][] = ['code' => $code];
            } else {
                $unique[$key] = $code;
            }
        }
        if (!$unique) {
            return $result;
        }

        $accounts = self::find_accounts(array_keys($unique));
        $userids = [];
        foreach ($accounts as $found) {
            if (count($found) === 1) {
                $userids[] = (int) reset($found)->id;
            }
        }
        $enrolments = self::get_enrolment_states($course, $userids);

        foreach ($unique as $key => $code) {
            $found = $accounts[$key] ?? [];
            if (!$found) {
                $result[self::NOTFOUND][] = ['code' => $code];
                continue;
            }
            if (count($found) > 1) {
                $result[self::MULTIPLE][] = ['code' => $code];
                continue;
            }
            $user = reset($found);
            $row = ['code' => $code, 'userid' => (int) $user->id, 'fullname' => fullname($user)];
            $state = $enrolments[(int) $user->id] ?? null;
            if ($state === self::ENROLLED || $state === self::SUSPENDED) {
                $result[$state][] = $row;
            } else if (!course_students::can_log_in($user)) {
                $result[self::NOLOGIN][] = $row;
            } else {
                $result[self::TOENROL][] = $row;
            }
        }
        return $result;
    }

    /**
     * Finds the accounts whose student code is one of the given codes, with one query.
     *
     * @param string[] $keys Codes in small letters.
     * @return array[] For each code that was found, the user records keyed by id.
     */
    private static function find_accounts(array $keys): array {
        global $CFG, $DB;

        $field = student_code::get_field();
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        [$insql, $params] = $DB->get_in_or_equal($keys, SQL_PARAMS_NAMED, 'code');
        $params['guestid'] = (int) $CFG->siteguest;

        if (str_starts_with($field, student_code::PROFILE_PREFIX)) {
            $params['shortname'] = substr($field, strlen(student_code::PROFILE_PREFIX));
            $codesql = 'LOWER(' . $DB->sql_compare_text('d.data', 255) . ')';
            $sql = "SELECT d.id AS rowid, u.id, u.suspended, u.auth, $codesql AS matchcode, $namefields
                      FROM {user_info_data} d
                      JOIN {user_info_field} f ON f.id = d.fieldid
                      JOIN {user} u ON u.id = d.userid
                     WHERE f.shortname = :shortname AND $codesql $insql
                           AND u.deleted = 0 AND u.id <> :guestid";
        } else {
            $sql = "SELECT u.id AS rowid, u.id, u.suspended, u.auth, LOWER(u.$field) AS matchcode, $namefields
                      FROM {user} u
                     WHERE LOWER(u.$field) $insql AND u.deleted = 0 AND u.id <> :guestid";
        }

        $accounts = [];
        foreach ($DB->get_records_sql($sql, $params) as $user) {
            $accounts[trim((string) $user->matchcode)][(int) $user->id] = $user;
        }
        return $accounts;
    }

    /**
     * Tells for each user whether they have an active enrolment in the course, only other enrolments, or none.
     *
     * @param \stdClass $course The course.
     * @param int[] $userids The users.
     * @return string[] {@see self::ENROLLED} or {@see self::SUSPENDED}, keyed by user id. Users without
     *                  any enrolment in the course are left out.
     */
    private static function get_enrolment_states(\stdClass $course, array $userids): array {
        global $DB;

        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'enuser');
        $params += [
            'courseid' => $course->id,
            'active' => ENROL_USER_ACTIVE,
            'enabled' => ENROL_INSTANCE_ENABLED,
            'now1' => time(),
            'now2' => time(),
        ];
        $rows = $DB->get_recordset_sql(
            "SELECT ue.id, ue.userid,
                    CASE WHEN ue.status = :active AND e.status = :enabled AND ue.timestart <= :now1
                              AND (ue.timeend = 0 OR ue.timeend > :now2) THEN 1 ELSE 0 END AS active
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND ue.userid $insql",
            $params
        );
        $states = [];
        foreach ($rows as $row) {
            $userid = (int) $row->userid;
            if ((int) $row->active === 1) {
                $states[$userid] = self::ENROLLED;
            } else if (!isset($states[$userid])) {
                $states[$userid] = self::SUSPENDED;
            }
        }
        $rows->close();
        return $states;
    }
}
