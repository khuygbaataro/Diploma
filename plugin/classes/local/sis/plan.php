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

use local_darimaa\local\account_finder;
use local_darimaa\local\student_code;

/**
 * What Moodle must change to match one semester of the student information system.
 *
 * One Moodle course for each subject and teacher of the semester: when a teacher has several classes
 * of a subject, they are groups of the same course. The courses go into a course category for the
 * semester. Courses, groups and the category carry an ID number that starts with "sis:", so they are
 * found again on the next check. Nothing is changed here; {@see sync::apply()} does the changes.
 *
 * Accounts are never created. Teachers and students without an account are listed, and left out.
 * Nobody is unenrolled: a student who left a class stays enrolled until a person changes it.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan {
    /** @var string Start of the ID numbers of the category, the courses and the groups the sync makes. */
    public const PREFIX = 'sis:';

    /** @var int The longest ID number of a course, a category or a group. */
    public const MAX_IDNUMBER = 100;

    /** @var string A teacher with exactly one account. */
    public const FOUND = 'found';

    /** @var string A teacher without an account. */
    public const NOTFOUND = 'notfound';

    /** @var string A teacher whose code belongs to several accounts. */
    public const MULTIPLE = 'multiple';

    /** @var string Nothing to do for the teacher. */
    public const TEACHER_NONE = 'none';

    /** @var string The teacher must be enrolled. */
    public const TEACHER_ENROL = 'enrol';

    /** @var string The teacher is enrolled but must get the teacher role. */
    public const TEACHER_ROLE = 'role';

    /** @var array The semester: code, name, startdate, enddate. */
    public array $semester;

    /** @var array The category of the semester: id (0 when it must be created), idnumber, name and parent. */
    public array $category;

    /** @var array[] The courses, keyed by ID number. See build(). */
    public array $courses = [];

    /** @var array[] Teachers without an account, keyed by code: code, name and courses (full names). */
    public array $missingteachers = [];

    /** @var array[] Students without an account, keyed by code in small letters: code, name and groups. */
    public array $missingstudents = [];

    /** @var array[] Codes of several accounts, keyed by code in small letters: code and who (teacher or student). */
    public array $multiple = [];

    /**
     * Compares a semester of the student information system with Moodle.
     *
     * Each course has: idnumber, courseid (0 when new), fullname, shortname, subjectcode, teachercode,
     * teachername, teacherstate (FOUND, NOTFOUND or MULTIPLE), teacheruserid, teacheraction,
     * groups (keyed by ID number: idnumber, name, groupid, 0 when new), students (the number of
     * students of its classes), enrol (user ids of students to enrol) and members (pairs of group
     * ID number and user id to add).
     *
     * @param array $data The semester and its classes, as {@see client::get_classes()} returns them.
     * @return self
     */
    public static function build(array $data): self {
        global $DB;

        $plan = new self();
        $plan->semester = $data['semester'];
        $code = $plan->semester['code'];

        $idnumber = self::idnumber($code);
        $category = $DB->get_record('course_categories', ['idnumber' => $idnumber], 'id, name, parent');
        $plan->category = [
            'id' => $category ? (int) $category->id : 0,
            'idnumber' => $idnumber,
            'name' => $category ? $category->name : $plan->semester['name'],
            'parent' => $category ? (int) $category->parent : self::get_parent_category(),
        ];

        // The classes of each subject and teacher, and the teachers of each subject.
        $bycourse = [];
        $teachersofsubject = [];
        foreach ($data['classes'] as $class) {
            $bycourse[self::idnumber($code, $class['subjectcode'], $class['teachercode'])][] = $class;
            $teachersofsubject[$class['subjectcode']][\core_text::strtolower($class['teachercode'])] = true;
        }

        $teachercodes = [];
        $studentcodes = [];
        foreach ($data['classes'] as $class) {
            $teachercodes[] = \core_text::strtolower($class['teachercode']);
            foreach ($class['students'] as $student) {
                $studentcodes[] = \core_text::strtolower($student['code']);
            }
        }
        $teachers = account_finder::find(self::get_teacher_field(), $teachercodes);
        $students = account_finder::find(student_code::get_field(), $studentcodes);

        $existing = [];
        if ($bycourse) {
            foreach ($DB->get_records_list('course', 'idnumber', array_keys($bycourse), '', 'id, idnumber') as $course) {
                $existing[$course->idnumber] = (int) $course->id;
            }
        }
        $state = self::get_course_state(array_values($existing));

        // Short names of new courses must not be taken by another course.
        $shortnames = [];
        foreach ($bycourse as $courseidnumber => $classes) {
            if (!isset($existing[$courseidnumber])) {
                $shortnames[$courseidnumber] = $classes[0]['subjectcode'] . '-' . $classes[0]['teachercode'] . '-' . $code;
            }
        }
        $taken = [];
        if ($shortnames) {
            foreach ($DB->get_records_list('course', 'shortname', array_values($shortnames), '', 'id, shortname') as $course) {
                $taken[\core_text::strtolower($course->shortname)] = true;
            }
        }

        foreach ($bycourse as $courseidnumber => $classes) {
            $first = $classes[0];
            $courseid = $existing[$courseidnumber] ?? 0;
            $teachername = self::short_name($first['teacherlastname'], $first['teacherfirstname'], $first['teachercode']);
            $fullname = count($teachersofsubject[$first['subjectcode']]) > 1
                ? get_string('sis_coursename', 'local_darimaa', ['subject' => $first['subjectname'], 'teacher' => $teachername])
                : $first['subjectname'];
            $shortname = $shortnames[$courseidnumber] ?? '';
            if ($shortname !== '' && isset($taken[\core_text::strtolower($shortname)])) {
                $shortname .= '-' . substr(sha1($courseidnumber), 0, 6);
            }

            $row = [
                'idnumber' => $courseidnumber,
                'courseid' => $courseid,
                'fullname' => $fullname,
                'shortname' => $shortname,
                'subjectcode' => $first['subjectcode'],
                'teachercode' => $first['teachercode'],
                'teachername' => $teachername,
                'teacherstate' => self::NOTFOUND,
                'teacheruserid' => 0,
                'teacheraction' => self::TEACHER_NONE,
                'groups' => [],
                'students' => 0,
                'enrol' => [],
                'members' => [],
            ];

            $found = $teachers[\core_text::strtolower($first['teachercode'])] ?? [];
            if (count($found) === 1) {
                $userid = (int) array_key_first($found);
                $row['teacherstate'] = self::FOUND;
                $row['teacheruserid'] = $userid;
                if (!isset($state['enrolled'][$courseid][$userid])) {
                    $row['teacheraction'] = self::TEACHER_ENROL;
                } else if (!isset($state['teachers'][$courseid][$userid])) {
                    $row['teacheraction'] = self::TEACHER_ROLE;
                }
            } else if (count($found) > 1) {
                $row['teacherstate'] = self::MULTIPLE;
                $plan->multiple[\core_text::strtolower($first['teachercode'])] = ['code' => $first['teachercode'],
                    'who' => 'teacher'];
            } else {
                $plan->missingteachers[$first['teachercode']]['code'] = $first['teachercode'];
                $plan->missingteachers[$first['teachercode']]['name'] = trim($first['teacherlastname'] . ' ' .
                    $first['teacherfirstname']);
                $plan->missingteachers[$first['teachercode']]['courses'][] = $fullname;
            }

            $seen = [];
            foreach ($classes as $class) {
                $groupidnumber = self::idnumber($code, $class['id']);
                $groupid = $state['groups'][$courseid][$groupidnumber] ?? 0;
                $row['groups'][$groupidnumber] = ['idnumber' => $groupidnumber, 'name' => $class['group'], 'groupid' => $groupid];

                foreach ($class['students'] as $student) {
                    $key = \core_text::strtolower($student['code']);
                    $found = $students[$key] ?? [];
                    if (!$found) {
                        $plan->missingstudents[$key]['code'] = $student['code'];
                        $plan->missingstudents[$key]['name'] = trim($student['lastname'] . ' ' . $student['firstname']);
                        $plan->missingstudents[$key]['groups'][] = $class['group'];
                        continue;
                    }
                    if (count($found) > 1) {
                        $plan->multiple[$key] = ['code' => $student['code'], 'who' => 'student'];
                        continue;
                    }
                    $userid = (int) array_key_first($found);
                    if (!isset($seen[$userid])) {
                        $seen[$userid] = true;
                        $row['students']++;
                        if (!isset($state['enrolled'][$courseid][$userid])) {
                            $row['enrol'][] = $userid;
                        }
                    }
                    if (!$groupid || !isset($state['members'][$groupid][$userid])) {
                        $row['members'][] = [$groupidnumber, $userid];
                    }
                }
            }
            $plan->courses[$courseidnumber] = $row;
        }

        foreach ($plan->missingstudents as $key => $student) {
            $plan->missingstudents[$key]['groups'] = array_values(array_unique($student['groups']));
        }
        ksort($plan->missingteachers);
        ksort($plan->missingstudents);
        ksort($plan->multiple);
        return $plan;
    }

    /**
     * Counts what the plan changes and what it leaves out.
     *
     * @return array newcategory (bool), newcourses, existingcourses, newgroups, teachers, students,
     *               members, missingteachers, missingstudents and multiple (numbers).
     */
    public function counts(): array {
        $counts = [
            'newcategory' => $this->category['id'] === 0 && $this->courses,
            'newcourses' => 0,
            'existingcourses' => 0,
            'newgroups' => 0,
            'teachers' => 0,
            'students' => 0,
            'members' => 0,
            'missingteachers' => count($this->missingteachers),
            'missingstudents' => count($this->missingstudents),
            'multiple' => count($this->multiple),
        ];
        foreach ($this->courses as $course) {
            $counts[$course['courseid'] ? 'existingcourses' : 'newcourses']++;
            $counts['newgroups'] += count(array_filter($course['groups'], static fn($g): bool => !$g['groupid']));
            $counts['teachers'] += $course['teacheraction'] === self::TEACHER_NONE ? 0 : 1;
            $counts['students'] += count($course['enrol']);
            $counts['members'] += count($course['members']);
        }
        return $counts;
    }

    /**
     * Whether applying the plan changes anything.
     *
     * @return bool
     */
    public function has_changes(): bool {
        $counts = $this->counts();
        return $counts['newcategory'] || $counts['newcourses'] || $counts['newgroups'] || $counts['teachers']
            || $counts['students'] || $counts['members'];
    }

    /**
     * A short fingerprint of the changes, to check that the changes applied are the ones a person saw.
     *
     * @return string 40 hexadecimal digits.
     */
    public function fingerprint(): string {
        $changes = [$this->semester['code'], $this->category['id'], $this->category['name']];
        foreach ($this->courses as $course) {
            $groups = array_map(
                static fn($g): string => $g['idnumber'] . '=' . $g['groupid'] . ':' . $g['name'],
                $course['groups']
            );
            $members = array_map(static fn($m): string => $m[0] . ':' . $m[1], $course['members']);
            $enrol = $course['enrol'];
            sort($groups);
            sort($members);
            sort($enrol);
            $changes[] = [$course['idnumber'], $course['courseid'], $course['fullname'], $course['shortname'],
                $course['teacheraction'], $course['teacheruserid'], $groups, $enrol, $members];
        }
        return sha1(json_encode($changes));
    }

    /**
     * Makes an ID number for the category, a course or a group.
     *
     * @param string ...$parts The semester code, then the subject and teacher codes, or a class id.
     * @return string "sis:" and the parts, or "sis:" and a hash when that is too long.
     */
    public static function idnumber(string ...$parts): string {
        $idnumber = self::PREFIX . implode(':', $parts);
        return strlen($idnumber) <= self::MAX_IDNUMBER ? $idnumber : self::PREFIX . sha1($idnumber);
    }

    /**
     * The role teachers get: the first role of the archetype "editingteacher".
     *
     * @return \stdClass|null The role, or null when the site has none.
     */
    public static function get_teacher_role(): ?\stdClass {
        $roles = get_archetype_roles('editingteacher');
        return $roles ? reset($roles) : null;
    }

    /**
     * The user field with the teacher codes of the student information system.
     *
     * @return string A field as {@see student_code::check_field()} returns it.
     */
    public static function get_teacher_field(): string {
        return student_code::check_field((string) get_config('local_darimaa', 'sisteachercodefield'));
    }

    /**
     * The category the semester categories go into, from the settings.
     *
     * @return int A category id, or 0 for the top level.
     */
    public static function get_parent_category(): int {
        global $DB;

        $parent = (int) get_config('local_darimaa', 'siscategory');
        return $parent && $DB->record_exists('course_categories', ['id' => $parent]) ? $parent : 0;
    }

    /**
     * The usual Mongolian short form of a name: the first letter of the last name, then the first name.
     *
     * @param string $lastname The last name.
     * @param string $firstname The first name.
     * @param string $code The code, used when both names are empty.
     * @return string
     */
    public static function short_name(string $lastname, string $firstname, string $code): string {
        if ($firstname === '') {
            return $lastname !== '' ? $lastname : $code;
        }
        return $lastname !== '' ? \core_text::substr($lastname, 0, 1) . '.' . $firstname : $firstname;
    }

    /**
     * Reads, with four queries, who is enrolled in existing courses, who has the teacher role there,
     * and the groups of the sync with their members.
     *
     * @param int[] $courseids The courses.
     * @return array enrolled[courseid][userid], teachers[courseid][userid], groups[courseid][idnumber] = groupid
     *               and members[groupid][userid].
     */
    private static function get_course_state(array $courseids): array {
        global $DB;

        $state = ['enrolled' => [], 'teachers' => [], 'groups' => [], 'members' => []];
        if (!$courseids) {
            return $state;
        }

        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        $rows = $DB->get_recordset_sql(
            "SELECT ue.id, e.courseid, ue.userid
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid $insql",
            $params
        );
        foreach ($rows as $row) {
            $state['enrolled'][(int) $row->courseid][(int) $row->userid] = true;
        }
        $rows->close();

        $role = self::get_teacher_role();
        if ($role) {
            $rows = $DB->get_recordset_sql(
                "SELECT ra.id, ctx.instanceid AS courseid, ra.userid
                   FROM {role_assignments} ra
                   JOIN {context} ctx ON ctx.id = ra.contextid
                  WHERE ctx.contextlevel = :level AND ra.roleid = :roleid AND ctx.instanceid $insql",
                $params + ['level' => CONTEXT_COURSE, 'roleid' => $role->id]
            );
            foreach ($rows as $row) {
                $state['teachers'][(int) $row->courseid][(int) $row->userid] = true;
            }
            $rows->close();
        }

        $groupids = [];
        $like = $DB->sql_like('idnumber', ':prefix');
        $groups = $DB->get_records_select(
            'groups',
            "courseid $insql AND $like",
            $params + ['prefix' => self::PREFIX . '%'],
            '',
            'id, courseid, idnumber'
        );
        foreach ($groups as $group) {
            $state['groups'][(int) $group->courseid][$group->idnumber] = (int) $group->id;
            $groupids[] = (int) $group->id;
        }
        if ($groupids) {
            [$groupsql, $groupparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'grp');
            $rows = $DB->get_recordset_select('groups_members', "groupid $groupsql", $groupparams, '', 'id, groupid, userid');
            foreach ($rows as $row) {
                $state['members'][(int) $row->groupid][(int) $row->userid] = true;
            }
            $rows->close();
        }
        return $state;
    }
}
