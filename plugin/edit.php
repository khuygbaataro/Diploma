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
 * Edits one question draft: the question, the answers, the explanation and the lecture excerpt.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_darimaa\form\draft_form;
use local_darimaa\local\question_drafts;
use local_darimaa\local\question_review;

require(__DIR__ . '/../../config.php');

$draftid = required_param('draft', PARAM_INT);
$draft = $DB->get_record('local_darimaa_qdraft', ['id' => $draftid], '*', MUST_EXIST);
$batch = $DB->get_record('local_darimaa_qbatch', ['id' => $draft->batchid], '*', MUST_EXIST);
$course = get_course($batch->courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:generatequestions', $context);
if ((int) $batch->userid !== (int) $USER->id || $draft->status === question_drafts::STATUS_IMPORTED) {
    throw new \core\exception\moodle_exception('nopermissions', 'error', '', get_string('edit'));
}

$url = new \core\url('/local/darimaa/edit.php', ['draft' => $draft->id]);
$reviewurl = new \core\url('/local/darimaa/review.php', ['batch' => $batch->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('questions_editdraft', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$form = new draft_form($url, ['draft' => $draft]);
if ($form->is_cancelled()) {
    redirect($reviewurl);
}
if ($data = $form->get_data()) {
    question_review::update($draft, $data);
    redirect($reviewurl);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($draft->twinof ? 'questions_edittwin' : 'questions_editdraft', 'local_darimaa'));
$form->display();
echo $OUTPUT->footer();
