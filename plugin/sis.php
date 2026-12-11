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

/**
 * Sync with the student information system: pick a semester, check what would change, then apply it.
 *
 * Nothing changes in Moodle until the person presses the apply button under the preview.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\exception\moodle_exception;
use core\output\html_writer;
use core\output\notification;
use core\url;
use core_table\output\html_table;
use local_darimaa\local\sis\client;
use local_darimaa\local\sis\plan;
use local_darimaa\local\sis\sync;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$semester = optional_param('semester', '', PARAM_RAW_TRIMMED);
$semester = preg_match('/^[A-Za-z0-9._-]{1,100}$/', $semester) ? $semester : '';
$action = optional_param('action', '', PARAM_ALPHA);

admin_externalpage_setup('local_darimaa_sissync');
$pageurl = new url('/local/darimaa/sis.php');
$PAGE->set_url($pageurl);

$plan = null;
$changed = false;
$error = '';

if ($action === 'apply' && $semester !== '') {
    require_sesskey();
    $fingerprint = required_param('fingerprint', PARAM_ALPHANUM);
    try {
        $result = sync::run(client::from_config(), $semester, $fingerprint, (int) $USER->id);
        if (!$result['changed']) {
            redirect(
                new url($pageurl, ['semester' => $semester, 'action' => 'check']),
                get_string('sis_done', 'local_darimaa', (object) $result['counts']),
                null,
                notification::NOTIFY_SUCCESS
            );
        }
        $changed = true;
        $plan = $result['plan'];
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('sis_sync', 'local_darimaa'));

if (!client::is_configured()) {
    $link = html_writer::link(
        new url('/admin/settings.php', ['section' => 'local_darimaa_sis']),
        get_string('sis_settings', 'local_darimaa')
    );
    echo $OUTPUT->notification(get_string('sis_notconfigured', 'local_darimaa') . ' ' . $link, notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$client = client::from_config();
try {
    $semesters = $client->get_semesters();
} catch (moodle_exception $e) {
    echo $OUTPUT->notification($e->getMessage(), notification::NOTIFY_ERROR);
    echo $OUTPUT->footer();
    exit;
}
if (!$semesters) {
    echo $OUTPUT->notification(get_string('sis_nosemesters', 'local_darimaa'), notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('sis_intro', 'local_darimaa'));

// The semester to check: the one asked for, else the current one, else the first.
$choices = [];
$default = '';
foreach ($semesters as $item) {
    $choices[$item['code']] = $item['name'] . ($item['current'] ? ' ' . get_string('sis_current', 'local_darimaa') : '');
    if ($item['current'] && $default === '') {
        $default = $item['code'];
    }
}
if ($semester === '' || !isset($choices[$semester])) {
    $semester = $default !== '' ? $default : array_key_first($choices);
}

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $pageurl->out(false), 'class' => 'mb-4']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'check']);
echo html_writer::label(get_string('sis_semester', 'local_darimaa'), 'sis-semester', true, ['class' => 'me-2']);
echo html_writer::select($choices, 'semester', $semester, false, ['id' => 'sis-semester', 'class' => 'me-2']);
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-primary',
    'value' => get_string('sis_check', 'local_darimaa'),
]);
echo html_writer::end_tag('form');

if ($error !== '') {
    echo $OUTPUT->notification($error, notification::NOTIFY_ERROR);
}

if ($action === 'check' && !$plan) {
    try {
        $plan = plan::build($client->get_classes($semester));
    } catch (moodle_exception $e) {
        echo $OUTPUT->notification($e->getMessage(), notification::NOTIFY_ERROR);
    }
}

if ($plan) {
    if ($changed) {
        echo $OUTPUT->notification(get_string('sis_changed', 'local_darimaa'), notification::NOTIFY_WARNING);
    }
    echo $OUTPUT->heading(format_string($plan->semester['name']), 3);

    $counts = $plan->counts();
    $lines = [];
    if ($counts['newcategory']) {
        $categoryname = $plan->category['name'];
        if ($plan->yearcategory) {
            $categoryname = $plan->yearcategory['name'] . ' / ' . $categoryname;
        }
        $lines[] = get_string('sis_count_newcategory', 'local_darimaa', format_string($categoryname));
    }
    foreach (['newusers', 'newcourses', 'existingcourses', 'newgroups', 'teachers', 'students', 'members'] as $key) {
        if ($counts[$key]) {
            $lines[] = get_string('sis_count_' . $key, 'local_darimaa', $counts[$key]);
        }
    }
    if ($lines) {
        echo html_writer::alist($lines);
    }

    if ($plan->courses) {
        $table = new html_table();
        $table->head = [
            get_string('sis_col_course', 'local_darimaa'),
            get_string('sis_col_teacher', 'local_darimaa'),
            get_string('sis_col_groups', 'local_darimaa'),
            get_string('sis_col_students', 'local_darimaa'),
            get_string('sis_col_changes', 'local_darimaa'),
        ];
        foreach ($plan->courses as $row) {
            $course = s($row['fullname']);
            if ($row['shortname'] !== '') {
                $course .= html_writer::div(s($row['shortname']), 'text-muted small');
            }
            if ($row['courseid']) {
                $course = html_writer::link(new url('/course/view.php', ['id' => $row['courseid']]), $course);
            } else {
                $course .= ' ' . html_writer::span(get_string('sis_new', 'local_darimaa'), 'badge bg-info text-dark');
            }
            $teacher = s($row['teachername']);
            if ($row['teacherstate'] !== plan::FOUND) {
                $teacher .= html_writer::div(
                    get_string('sis_teacher_' . $row['teacherstate'], 'local_darimaa', s($row['teachercode'])),
                    $row['teacherstate'] === plan::CREATE ? 'text-info small' : 'text-danger small'
                );
            }
            $changes = [];
            $newgroups = count(array_filter($row['groups'], static fn($g): bool => !$g['groupid']));
            if ($newgroups) {
                $changes[] = get_string('sis_change_groups', 'local_darimaa', $newgroups);
            }
            if ($row['teacheraction'] !== plan::TEACHER_NONE) {
                $changes[] = get_string('sis_change_teacher', 'local_darimaa');
            }
            if ($row['enrol']) {
                $changes[] = get_string('sis_change_students', 'local_darimaa', count($row['enrol']));
            }
            $table->data[] = [
                $course,
                $teacher,
                s(implode(', ', array_column($row['groups'], 'name'))),
                $row['students'],
                $changes ? implode(html_writer::empty_tag('br'), $changes) : get_string('sis_change_none', 'local_darimaa'),
            ];
        }
        echo html_writer::table($table);
    }

    if ($plan->newusers) {
        $table = new html_table();
        $table->caption = get_string('sis_newusers', 'local_darimaa', count($plan->newusers));
        $table->head = [
            get_string('sis_col_code', 'local_darimaa'),
            get_string('sis_col_name', 'local_darimaa'),
            get_string('sis_col_who', 'local_darimaa'),
        ];
        foreach ($plan->newusers as $user) {
            $table->data[] = [
                s($user['code']),
                s(trim($user['lastname'] . ' ' . $user['firstname'])),
                get_string('sis_who_' . $user['who'], 'local_darimaa'),
            ];
        }
        echo html_writer::table($table);
    }

    if ($plan->missingteachers || $plan->missingstudents || $plan->multiple) {
        echo $OUTPUT->heading(get_string('sis_problems', 'local_darimaa'), 4);
        echo html_writer::tag('p', get_string('sis_problems_help', 'local_darimaa'));
    }
    if ($plan->missingteachers) {
        $table = new html_table();
        $table->caption = get_string('sis_missingteachers', 'local_darimaa', count($plan->missingteachers));
        $table->head = [
            get_string('sis_col_code', 'local_darimaa'),
            get_string('sis_col_name', 'local_darimaa'),
            get_string('sis_col_course', 'local_darimaa'),
        ];
        foreach ($plan->missingteachers as $teacher) {
            $table->data[] = [s($teacher['code']), s($teacher['name']), s(implode(', ', $teacher['courses']))];
        }
        echo html_writer::table($table);
    }
    if ($plan->missingstudents) {
        $table = new html_table();
        $table->caption = get_string('sis_missingstudents', 'local_darimaa', count($plan->missingstudents));
        $table->head = [
            get_string('sis_col_code', 'local_darimaa'),
            get_string('sis_col_name', 'local_darimaa'),
            get_string('sis_col_groups', 'local_darimaa'),
        ];
        foreach ($plan->missingstudents as $student) {
            $table->data[] = [s($student['code']), s($student['name']), s(implode(', ', $student['groups']))];
        }
        echo html_writer::table($table);
    }
    if ($plan->multiple) {
        $codes = implode(', ', array_column($plan->multiple, 'code'));
        echo html_writer::tag('p', get_string('sis_multiple', 'local_darimaa', s($codes)));
    }

    if ($plan->has_changes()) {
        echo html_writer::tag('p', get_string('sis_hidden', 'local_darimaa'));
        echo $OUTPUT->single_button(
            new url($pageurl, ['action' => 'apply', 'semester' => $plan->semester['code'], 'fingerprint' => $plan->fingerprint()]),
            get_string('sis_apply', 'local_darimaa'),
            'post',
            ['type' => \core\output\single_button::BUTTON_PRIMARY]
        );
    } else if ($plan->courses) {
        echo $OUTPUT->notification(get_string('sis_nochanges', 'local_darimaa'), notification::NOTIFY_SUCCESS);
    } else {
        echo $OUTPUT->notification(get_string('sis_noclasses', 'local_darimaa'), notification::NOTIFY_INFO);
    }
}

echo $OUTPUT->footer();
