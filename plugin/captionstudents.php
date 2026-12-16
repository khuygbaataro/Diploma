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
 * Lets a teacher mark the students of a course who are shown captions under lecture videos.
 *
 * Only the mark is kept, never a reason. A mark holds in every course of the student.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use core_table\output\html_table;
use local_darimaa\local\caption_access;
use local_darimaa\local\course_students;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:managecaptions', $context);

$url = new \core\url('/local/darimaa/captionstudents.php', ['id' => $course->id]);
$backurl = new \core\url('/local/darimaa/captions.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('captions_students', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$groupids = course_students::get_course_scope($course, $USER);

if (optional_param('save', 0, PARAM_INT) && confirm_sesskey()) {
    $marks = optional_param_array('marks', [], PARAM_BOOL);
    $changed = caption_access::save($context, $marks, (int) $USER->id, $groupids);
    redirect($url, get_string('captions_marks_saved', 'local_darimaa', $changed), null, notification::NOTIFY_SUCCESS);
}

$students = caption_access::get_students($context, $groupids);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('captions_students', 'local_darimaa'));
echo html_writer::tag('p', html_writer::link($backurl, get_string('captions_back', 'local_darimaa')));
echo html_writer::tag('p', get_string('captions_students_intro', 'local_darimaa'));

if (!$students) {
    echo $OUTPUT->notification(get_string('captions_nostudents', 'local_darimaa'), notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->head = [get_string('fullnameuser'), get_string('captions_show', 'local_darimaa')];
$table->attributes['class'] = 'generaltable';
foreach ($students as $student) {
    $checkboxid = 'marks-' . $student->id;
    // The hidden field sends 0 when the box is not ticked; a ticked box comes later and wins.
    $cell = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => "marks[{$student->id}]", 'value' => 0]);
    $attributes = ['type' => 'checkbox', 'name' => "marks[{$student->id}]", 'value' => 1, 'id' => $checkboxid];
    if ($student->captions) {
        $attributes['checked'] = 'checked';
    }
    $cell .= html_writer::empty_tag('input', $attributes + ['class' => 'form-check-input']);
    $cell .= html_writer::label(
        get_string('captions_show_for', 'local_darimaa', fullname($student)),
        $checkboxid,
        false,
        ['class' => 'sr-only visually-hidden']
    );
    $table->data[] = [fullname($student), $cell];
}

$fields = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$fields .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'save', 'value' => 1]);
$fields .= html_writer::table($table);
$fields .= html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-primary',
    'value' => get_string('savechanges'),
]);
echo html_writer::tag('form', $fields, ['method' => 'post', 'action' => $url->out(false)]);

echo $OUTPUT->footer();
