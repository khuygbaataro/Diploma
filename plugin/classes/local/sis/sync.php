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

namespace local_darimaa\local\sis;

use core\exception\moodle_exception;
use local_darimaa\local\enrol_by_code;

/**
 * Applies a plan that a person checked: creates the categories, the accounts the plan allows, the
 * courses and the groups, and enrols the teachers and the students with manual enrolment. All or
 * nothing, in one transaction.
 *
 * New courses are hidden from students: their teacher shows the course when it is ready.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {
    /**
     * Fetches the semester again and applies it, but only when the changes are still the ones the person saw.
     *
     * @param client $client The student information system.
     * @param string $semester The semester code.
     * @param string $fingerprint The fingerprint of the plan the person saw.
     * @param int $userid The person who confirmed.
     * @return array changed (bool: the data changed, nothing was done), plan (the plan built now) and
     *               counts (what was done, see apply()).
     * @throws moodle_exception
     */
    public static function run(client $client, string $semester, string $fingerprint, int $userid): array {
        $plan = plan::build($client->get_classes($semester));
        if (!hash_equals($plan->fingerprint(), $fingerprint)) {
            return ['changed' => true, 'plan' => $plan, 'counts' => []];
        }
        return ['changed' => false, 'plan' => $plan, 'counts' => self::apply($plan, $userid)];
    }

    /**
     * Applies a plan.
     *
     * @param plan $plan The plan.
     * @param int $userid The person who confirmed it.
     * @return array users, courses, groups, teachers, students and members: the numbers created, enrolled and added.
     * @throws moodle_exception When manual enrolment is off, or a role or a course's manual enrolment is missing.
     */
    public static function apply(plan $plan, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->dirroot . '/user/lib.php');

        $done = ['users' => 0, 'courses' => 0, 'groups' => 0, 'teachers' => 0, 'students' => 0, 'members' => 0];
        if (!$plan->has_changes()) {
            return $done;
        }
        if (!enrol_is_enabled('manual')) {
            throw new moodle_exception('sis_nomanual', 'local_darimaa');
        }
        $teacherrole = plan::get_teacher_role();
        $studentrole = enrol_by_code::get_student_role();
        if (!$teacherrole || !$studentrole) {
            throw new moodle_exception('sis_noroles', 'local_darimaa');
        }

        \core_php_time_limit::raise();
        raise_memory_limit(MEMORY_EXTRA);
        $manual = enrol_get_plugin('manual');

        $transaction = $DB->start_delegated_transaction();
        $categoryid = $plan->category['id'];
        if (!$categoryid) {
            $parent = $plan->category['parent'];
            if ($plan->yearcategory) {
                $parent = $plan->yearcategory['id'] ?: (int) \core_course_category::create([
                    'name' => $plan->yearcategory['name'],
                    'idnumber' => $plan->yearcategory['idnumber'],
                    'parent' => $plan->yearcategory['parent'],
                ])->id;
            }
            $categoryid = (int) \core_course_category::create([
                'name' => $plan->category['name'],
                'idnumber' => $plan->category['idnumber'],
                'parent' => $parent,
            ])->id;
        }

        $newids = [];
        foreach ($plan->newusers as $key => $user) {
            $newids[$key] = self::create_user($user);
            $done['users']++;
        }

        foreach ($plan->courses as $row) {
            if ($row['courseid']) {
                $course = get_course($row['courseid']);
            } else {
                $course = create_course((object) [
                    'category' => $categoryid,
                    'fullname' => $row['fullname'],
                    'shortname' => $row['shortname'],
                    'idnumber' => $row['idnumber'],
                    'startdate' => self::timestamp($plan->semester['startdate']),
                    'enddate' => self::timestamp($plan->semester['enddate'], true),
                    'visible' => 0,
                    'summary' => '',
                    'summaryformat' => FORMAT_HTML,
                ]);
                $done['courses']++;
            }

            $instance = enrol_by_code::get_manual_instance($course);
            if (!$instance && $manual->can_add_instance($course->id)) {
                $instanceid = $manual->add_instance($course, $manual->get_instance_defaults());
                $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
            }
            if (!$instance) {
                throw new moodle_exception('sis_nomanualcourse', 'local_darimaa', '', format_string($course->fullname));
            }

            $groupids = [];
            foreach ($row['groups'] as $group) {
                $groupids[$group['idnumber']] = $group['groupid'] ?: (int) groups_create_group((object) [
                    'courseid' => $course->id,
                    'name' => $group['name'],
                    'idnumber' => $group['idnumber'],
                ]);
                $done['groups'] += $group['groupid'] ? 0 : 1;
            }

            if ($row['teacherstate'] === plan::CREATE) {
                $row['teacheruserid'] = $newids[\core_text::strtolower($row['teachercode'])];
            }
            if ($row['teacheraction'] === plan::TEACHER_ENROL) {
                $manual->enrol_user($instance, $row['teacheruserid'], $teacherrole->id);
                $done['teachers']++;
            } else if ($row['teacheraction'] === plan::TEACHER_ROLE) {
                role_assign($teacherrole->id, $row['teacheruserid'], \core\context\course::instance($course->id));
                $done['teachers']++;
            }

            $enrol = array_merge($row['enrol'], array_map(static fn($key): int => $newids[$key], $row['newstudents']));
            foreach ($enrol as $studentid) {
                $manual->enrol_user($instance, $studentid, $studentrole->id);
                $done['students']++;
            }
            $members = array_merge(
                $row['members'],
                array_map(static fn($m): array => [$m[0], $newids[$m[1]]], $row['newmembers'])
            );
            foreach ($members as [$groupidnumber, $studentid]) {
                if (groups_add_member($groupids[$groupidnumber], $studentid)) {
                    $done['members']++;
                }
            }
        }

        \local_darimaa\event\sis_synced::create([
            'context' => \core\context\system::instance(),
            'userid' => $userid,
            'other' => ['semester' => $plan->semester['code']] + $done,
        ])->trigger();

        try {
            $transaction->allow_commit();
        } catch (moodle_exception $e) {
            // Moodle sends the course welcome messages only after the commit. When a message output
            // fails then, Moodle throws although everything was saved, and that is what must be told.
            if ($DB->is_transaction_started()) {
                throw $e;
            }
            debugging('The courses were set up, but a welcome message could not be sent: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $done;
    }

    /**
     * Creates a manual account for a teacher or a student of the student information system.
     *
     * The username is the code in small letters and the ID number is the code. The password is long
     * and random: the person sets their own with "Forgotten password", or an administrator sets one.
     * The email address is made up on a reserved domain, so no mail goes anywhere.
     *
     * @param array $user code, username, lastname and firstname, as in plan::$newusers.
     * @return int The new user id.
     */
    private static function create_user(array $user): int {
        global $CFG;

        return (int) user_create_user((object) [
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'username' => $user['username'],
            'idnumber' => $user['code'],
            'lastname' => $user['lastname'] !== '' ? $user['lastname'] : $user['code'],
            'firstname' => $user['firstname'] !== '' ? $user['firstname'] : $user['code'],
            'email' => $user['username'] . '@' . plan::EMAIL_DOMAIN,
            'password' => generate_password(20),
        ]);
    }

    /**
     * Turns a date of the student information system into a time stamp in the site's time zone.
     *
     * @param string $date The date, YYYY-MM-DD.
     * @param bool $endofday Whether to take the end of that day instead of its start.
     * @return int
     */
    private static function timestamp(string $date, bool $endofday = false): int {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return $endofday
            ? make_timestamp($year, $month, $day, 23, 59, 59, \core_date::get_server_timezone())
            : make_timestamp($year, $month, $day, 0, 0, 0, \core_date::get_server_timezone());
    }
}
