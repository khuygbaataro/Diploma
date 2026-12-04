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
 * Drafts questions from a lecture with Moodle's AI: pick the lecture, the sections, the number and the types.
 *
 * The drafting runs later, in an adhoc task. The teacher then reviews the drafts on review.php.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use local_darimaa\form\lecture_form;
use local_darimaa\form\questions_form;
use local_darimaa\local\lecture_files;
use local_darimaa\local\lecture_text;
use local_darimaa\local\question_generator;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:generatequestions', $context);

$url = new \core\url('/local/darimaa/questions.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('questions', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// The teacher accepts Moodle's AI usage policy here, as in Moodle's own AI features.
if (optional_param('acceptpolicy', 0, PARAM_BOOL)) {
    require_sesskey();
    \core_ai\manager::user_policy_accepted((int) $USER->id, $context->id);
    redirect($url);
}

$files = lecture_files::get_files($course, $USER);
$sourceform = new lecture_form($url, ['files' => $files]);

// Step 1 chooses the lecture; step 2 sends the choice again, and the lecture is read again here.
$fileid = null;
$pasted = '';
if (optional_param('step', 1, PARAM_INT) === 2) {
    $fileid = optional_param('fileid', 0, PARAM_INT);
    $pasted = optional_param('pasted', '', PARAM_RAW);
} else if ($data = $sourceform->get_data()) {
    $fileid = (int) $data->fileid;
    $pasted = $fileid ? '' : (string) $data->pasted;
}

$result = null;
$lecturename = '';
$questionsform = null;
if ($fileid !== null) {
    if ($fileid) {
        $file = lecture_files::get_file($course, $USER, $fileid);
        if (!$file) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        $result = lecture_text::from_file($file);
        $lecturename = $file->get_filename();
    } else {
        $result = lecture_text::from_text($pasted);
        $lecturename = get_string('lecture_pastedtext', 'local_darimaa');
    }
    if ($result['reason'] === null) {
        $questionsform = new questions_form($url, ['sections' => $result['sections'], 'fileid' => $fileid, 'pasted' => $pasted]);
        if ($questionsform->is_cancelled()) {
            redirect($url);
        }
        if ($choice = $questionsform->get_data()) {
            $chosen = array_values(array_intersect_key($result['sections'], array_filter($choice->section)));
            $types = array_keys(array_filter($choice->types));
            question_generator::queue($course, $USER, $lecturename, $chosen, (int) $choice->count, $types);
            redirect($url, get_string('questions_queued', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('questions', 'local_darimaa'));
echo html_writer::tag('p', get_string('questions_intro', 'local_darimaa'));

$problem = question_generator::check_ready($course, $USER);
if ($problem === 'questions_policy') {
    $policy = html_writer::div(get_string('userpolicy', 'core_ai'), 'mb-3');
    $accept = $OUTPUT->single_button(
        new \core\url($url, ['acceptpolicy' => 1]),
        get_string('questions_acceptpolicy', 'local_darimaa'),
        'post',
        ['type' => \core\output\single_button::BUTTON_PRIMARY]
    );
    $heading = $OUTPUT->heading(get_string('aiusagepolicy', 'core_ai'), 3);
    echo html_writer::div($heading . $policy . $accept, 'border rounded p-3 mb-3');
} else if ($problem !== null) {
    echo $OUTPUT->notification(get_string($problem, 'local_darimaa'), notification::NOTIFY_ERROR);
}

// The teacher's batches in this course, newest first.
$batches = $DB->get_records('local_darimaa_qbatch', ['courseid' => $course->id, 'userid' => $USER->id], 'id DESC', '*', 0, 20);
if ($batches) {
    [$insql, $params] = $DB->get_in_or_equal(array_keys($batches), SQL_PARAMS_NAMED);
    $counts = $DB->get_records_sql_menu(
        "SELECT batchid, COUNT(1) FROM {local_darimaa_qdraft} WHERE batchid $insql AND twinof IS NULL GROUP BY batchid",
        $params
    );
    $table = new \core_table\output\html_table();
    $table->head = [
        get_string('lecture_source', 'local_darimaa'),
        get_string('date'),
        get_string('status'),
        get_string('questions_drafted', 'local_darimaa'),
        '',
    ];
    foreach ($batches as $batch) {
        $reviewurl = new \core\url('/local/darimaa/review.php', ['batch' => $batch->id]);
        $status = get_string('questions_batch_' . $batch->status, 'local_darimaa');
        if ($batch->status === question_generator::STATUS_FAILED && $batch->error) {
            $status .= html_writer::div(s($batch->error), 'small text-danger');
        }
        $table->data[] = [
            s($batch->lecture),
            userdate($batch->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            $status,
            (int) ($counts[$batch->id] ?? 0),
            $batch->status === question_generator::STATUS_READY
                ? html_writer::link($reviewurl, get_string('questions_review', 'local_darimaa'))
                : '',
        ];
    }
    echo $OUTPUT->heading(get_string('questions_batches', 'local_darimaa'), 3);
    echo html_writer::table($table);
    if (question_generator::get_running($USER)) {
        echo $OUTPUT->notification(get_string('questions_waiting', 'local_darimaa'), notification::NOTIFY_INFO);
    }
}

echo $OUTPUT->heading(get_string('questions_new', 'local_darimaa'), 3);
if ($result !== null && $result['reason'] !== null) {
    echo $OUTPUT->notification(get_string('lecture_reason_' . $result['reason'], 'local_darimaa'), notification::NOTIFY_ERROR);
}
if ($questionsform) {
    echo html_writer::tag('p', get_string('questions_chosen', 'local_darimaa', s($lecturename)));
    if ($result['truncated']) {
        $notice = get_string('lecture_truncated', 'local_darimaa', lecture_text::get_max_chars());
        echo $OUTPUT->notification($notice, notification::NOTIFY_WARNING);
    }
    $questionsform->display();
} else {
    $sourceform->display();
}

echo $OUTPUT->footer();
