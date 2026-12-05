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
 * Enrols many existing students into the course at once from pasted student codes.
 *
 * The teacher always sees a preview and confirms it before anyone is enrolled. No account is created.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use core_table\output\html_table;
use local_darimaa\form\enrol_form;
use local_darimaa\local\enrol_by_code;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
enrol_by_code::require_can_enrol($course, $USER);

$url = new \core\url('/local/darimaa/enrol.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('enrol', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$groups = [];
if (has_capability('moodle/course:managegroups', $context)) {
    foreach (groups_get_all_groups($course->id) as $group) {
        $groups[$group->id] = format_string($group->name, true, ['context' => $context]);
    }
}
$instance = enrol_by_code::get_manual_instance($course);

$codes = null;
$groupid = 0;
$notice = null;
if (optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();
    $codes = required_param('codes', PARAM_RAW);
    $groupid = optional_param('groupid', 0, PARAM_INT);
    $done = enrol_by_code::enrol($course, $USER, $codes, required_param('expected', PARAM_INT), $groupid);
    if (!$done['changed']) {
        redirect(
            new \core\url('/user/index.php', ['id' => $course->id]),
            get_string('enrol_done', 'local_darimaa', $done['enrolled']),
            null,
            notification::NOTIFY_SUCCESS
        );
    }
    $notice = get_string('enrol_changed', 'local_darimaa');
}

$form = new enrol_form($url, ['groups' => $groups]);
if ($codes === null && ($data = $form->get_data())) {
    $codes = (string) $data->codes;
    $groupid = isset($groups[$data->groupid]) ? (int) $data->groupid : 0;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('enrol', 'local_darimaa'));
echo html_writer::tag('p', get_string('enrol_intro', 'local_darimaa', enrol_by_code::MAX_CODES));
if (!$instance) {
    echo $OUTPUT->notification(get_string('enrol_nomanual', 'local_darimaa'), notification::NOTIFY_ERROR);
}

if ($codes === null) {
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($notice) {
    echo $OUTPUT->notification($notice, notification::NOTIFY_WARNING);
}
$result = enrol_by_code::match($course, $codes);

$table = new html_table();
$table->head = [
    get_string('enrol_category', 'local_darimaa'),
    get_string('enrol_count', 'local_darimaa'),
    get_string('enrol_codelist', 'local_darimaa'),
];
$table->attributes['class'] = 'generaltable';
foreach (enrol_by_code::CATEGORIES as $category) {
    $rows = $result[$category];
    if ($category === enrol_by_code::TOENROL) {
        $list = implode(html_writer::empty_tag('br'), array_map(
            static fn(array $row): string => s($row['code'] . ' ' . $row['fullname']),
            $rows
        ));
    } else {
        $list = s(implode(', ', array_column($rows, 'code')));
    }
    $table->data[] = [get_string('enrol_category_' . $category, 'local_darimaa'), count($rows), $list];
}
echo html_writer::table($table);

$count = count($result[enrol_by_code::TOENROL]);
if (!$count) {
    echo $OUTPUT->notification(get_string('enrol_nothing', 'local_darimaa'), notification::NOTIFY_INFO);
} else if ($instance) {
    if ($groupid) {
        echo html_writer::tag('p', get_string('enrol_intogroup', 'local_darimaa', $groups[$groupid]));
    }
    $confirm = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']);
    $hidden = [
        'sesskey' => sesskey(),
        'confirm' => 1,
        // One line: a hidden field keeps the codes, separated by spaces.
        'codes' => implode(' ', enrol_by_code::split_codes($codes)),
        'groupid' => $groupid,
        'expected' => $count,
    ];
    foreach ($hidden as $name => $value) {
        $confirm .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    $confirm .= html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('enrol_confirm', 'local_darimaa', $count),
    ]);
    $confirm .= html_writer::end_tag('form');
    echo $confirm . ' ';
}
echo html_writer::link($url, get_string('cancel'), ['class' => 'btn btn-secondary']);

echo $OUTPUT->footer();
