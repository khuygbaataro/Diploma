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
 * Review of the questions Moodle's AI drafted: each question with its twin, to edit, approve or reject.
 *
 * Approved questions go into the course's question bank only when the teacher imports them.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use core\output\single_button;
use local_darimaa\local\draft_view;
use local_darimaa\local\question_drafts;
use local_darimaa\local\question_generator;
use local_darimaa\local\question_importer;
use local_darimaa\local\question_review;
use local_darimaa\local\quiz_builder;

require(__DIR__ . '/../../config.php');

$batchid = required_param('batch', PARAM_INT);
$batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batchid], '*', MUST_EXIST);
$course = get_course($batch->courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:generatequestions', $context);
if ((int) $batch->userid !== (int) $USER->id) {
    throw new \core\exception\moodle_exception('nopermissions', 'error', '', get_string('questions_review', 'local_darimaa'));
}

$url = new \core\url('/local/darimaa/review.php', ['batch' => $batch->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('questions_review', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    $pairid = optional_param('pair', 0, PARAM_INT);
    if ($action === 'approve' || $action === 'reject') {
        $problem = question_review::set_pair($batch, $pairid, $action === 'approve');
        if ($problem !== null) {
            redirect($url, get_string($problem, 'local_darimaa'), null, notification::NOTIFY_ERROR);
        }
        redirect($url);
    }
    if ($action === 'approveall') {
        [$approved, $skipped] = question_review::approve_all($batch);
        $message = get_string('questions_approvedall', 'local_darimaa', (object) ['approved' => $approved, 'skipped' => $skipped]);
        redirect($url, $message, null, $skipped ? notification::NOTIFY_WARNING : notification::NOTIFY_SUCCESS);
    }
    if ($action === 'createquiz') {
        $cmid = quiz_builder::create($batch, optional_param('section', 0, PARAM_INT));
        redirect(
            new \core\url('/mod/quiz/edit.php', ['cmid' => $cmid]),
            get_string('quiz_created', 'local_darimaa'),
            null,
            notification::NOTIFY_SUCCESS
        );
    }
    if ($action === 'import') {
        $imported = question_importer::import($batch);
        redirect($url, get_string('questions_imported', 'local_darimaa', $imported), null, notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('questions_review', 'local_darimaa') . ': ' . s($batch->lecture));
echo html_writer::link(
    new \core\url('/local/darimaa/questions.php', ['id' => $course->id]),
    get_string('questions_back', 'local_darimaa')
);

if ($batch->status !== question_generator::STATUS_READY) {
    $message = get_string('questions_batch_' . $batch->status, 'local_darimaa');
    if ($batch->error) {
        $message .= ': ' . s($batch->error);
    }
    echo $OUTPUT->notification($message, notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$drafts = $DB->get_records('local_darimaa_qdraft', ['batchid' => $batch->id], 'sortorder, id');
$twins = [];
foreach ($drafts as $draft) {
    if ($draft->twinof) {
        $twins[$draft->twinof] = $draft;
    }
}
$approved = count(array_filter($drafts, static fn($d): bool => !$d->twinof && $d->status === question_drafts::STATUS_APPROVED));

echo html_writer::tag('p', get_string('questions_reviewintro', 'local_darimaa'), ['class' => 'mt-3']);
$buttons = $OUTPUT->single_button(
    new \core\url($url, ['action' => 'approveall']),
    get_string('questions_approveall', 'local_darimaa')
);
if ($approved) {
    $buttons .= ' ' . $OUTPUT->single_button(
        new \core\url($url, ['action' => 'import']),
        get_string('questions_import', 'local_darimaa', $approved),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
}
if ($batch->categoryid) {
    $bankcontext = question_importer::get_bank_context($course);
    $buttons .= ' ' . html_writer::link(
        new \core\url('/question/edit.php', [
            'cmid' => $bankcontext->instanceid,
            'cat' => $batch->categoryid . ',' . $bankcontext->id,
        ]),
        get_string('questions_openbank', 'local_darimaa')
    );
}
echo html_writer::div($buttons, 'mb-3');

// A quiz from the imported questions, set up for a second try with the twin.
$pairs = count(quiz_builder::get_pair_categories($batch));
if ($pairs) {
    $quiz = '';
    if ($batch->quizcmid && ($cm = get_coursemodule_from_id('quiz', $batch->quizcmid, $course->id))) {
        $quiz = html_writer::div(
            get_string('quiz_made', 'local_darimaa') . ' ' .
            html_writer::link(new \core\url('/mod/quiz/view.php', ['id' => $cm->id]), format_string($cm->name)),
            'mb-2'
        );
    }
    $sections = [];
    foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
        $sections[$section->section] = get_section_name($course, $section);
    }
    $form = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-flex gap-2']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'createquiz']);
    $form .= html_writer::label(get_string('section'), 'local-darimaa-section', true, ['class' => 'visually-hidden']);
    $form .= html_writer::select($sections, 'section', 0, false, [
        'id' => 'local-darimaa-section',
        'class' => 'form-select w-auto',
    ]);
    $form .= html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-secondary',
        'value' => get_string('quiz_create', 'local_darimaa', $pairs),
    ]);
    $form .= html_writer::end_tag('form');
    echo html_writer::div(
        $OUTPUT->heading(get_string('quiz_heading', 'local_darimaa'), 4)
            . html_writer::tag('p', get_string('quiz_help', 'local_darimaa'))
            . $quiz . $form,
        'border rounded p-3 mb-3 bg-light'
    );
}

$number = 0;
foreach ($drafts as $draft) {
    if ($draft->twinof) {
        continue;
    }
    $number++;
    $twin = $twins[$draft->id] ?? null;

    $header = html_writer::tag('strong', get_string('questions_number', 'local_darimaa', $number)) . ' · '
        . s(question_drafts::type_name($draft->qtype)) . ' · ' . draft_view::status_badge($draft->status);
    $source = html_writer::div(
        html_writer::tag('em', s(get_string('questions_source', 'local_darimaa', (string) $draft->sectionlabel))) . ' '
            . s((string) $draft->excerpt),
        'small text-muted mb-2'
    );

    $columns = '';
    foreach ([[$draft, 'questions_original'], [$twin, 'questions_twin']] as [$one, $title]) {
        if (!$one) {
            continue;
        }
        $edit = $one->status === question_drafts::STATUS_IMPORTED ? '' : ' ' . html_writer::link(
            new \core\url('/local/darimaa/edit.php', ['draft' => $one->id]),
            get_string('edit')
        );
        $columns .= html_writer::div(
            html_writer::div(get_string($title, 'local_darimaa') . $edit, 'small text-uppercase text-muted mb-1')
                . draft_view::render($one),
            'col-md-6'
        );
    }

    $actions = '';
    if ($draft->status !== question_drafts::STATUS_IMPORTED) {
        foreach (['approve' => single_button::BUTTON_PRIMARY, 'reject' => single_button::BUTTON_SECONDARY] as $name => $type) {
            $actions .= $OUTPUT->single_button(
                new \core\url($url, ['action' => $name, 'pair' => $draft->id]),
                get_string('questions_' . $name, 'local_darimaa'),
                'post',
                ['type' => $type]
            ) . ' ';
        }
    }

    echo html_writer::div(
        html_writer::div($header, 'mb-1') . $source . html_writer::div($columns, 'row') . html_writer::div($actions, 'mt-2'),
        'border rounded p-3 mb-3'
    );
}

echo $OUTPUT->footer();
