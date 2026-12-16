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
 * Lets a teacher check, correct and publish the captions of one lecture video.
 *
 * Students see nothing until the teacher publishes the captions.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use local_darimaa\form\caption_form;
use local_darimaa\local\caption_jobs;
use local_darimaa\local\caption_player;
use local_darimaa\local\webvtt;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$caption = $DB->get_record(caption_jobs::TABLE, ['id' => $id], '*', MUST_EXIST);
$course = get_course($caption->courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:managecaptions', $context);

$url = new \core\url('/local/darimaa/caption.php', ['id' => $caption->id]);
$backurl = new \core\url('/local/darimaa/captions.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('captions_heading', 'local_darimaa', format_string($caption->filename)));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$file = get_file_storage()->get_file_by_id($caption->fileid);
$current = $file && $file->get_contenthash() === $caption->contenthash;
$editable = $current && in_array($caption->status, [caption_jobs::DRAFT, caption_jobs::APPROVED], true);

if ($editable && optional_param('download', 0, PARAM_INT)) {
    $name = pathinfo($caption->filename, PATHINFO_FILENAME) . '.vtt';
    send_file(webvtt::to_vtt(caption_jobs::get_cues($caption)), $name, 0, 0, true, true, 'text/vtt');
}

if ($editable && optional_param('withdraw', 0, PARAM_INT) && confirm_sesskey()) {
    caption_jobs::withdraw($caption);
    redirect($url, get_string('captions_withdrawn', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
}
if ($editable && optional_param('publish', 0, PARAM_INT) && confirm_sesskey()) {
    caption_jobs::approve($caption, (int) $USER->id);
    redirect($url, get_string('captions_published', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
}

$form = null;
if ($editable) {
    $form = new caption_form($url, ['id' => $caption->id, 'canpublish' => $caption->status === caption_jobs::DRAFT]);
    if ($form->is_cancelled()) {
        redirect($backurl);
    }
    if ($data = $form->get_data()) {
        caption_jobs::save_cues($caption, webvtt::parse($data->cuestext)['cues']);
        $message = get_string('captions_saved', 'local_darimaa');
        if (!empty($data->publishbutton) && $caption->status === caption_jobs::DRAFT) {
            caption_jobs::approve($caption, (int) $USER->id);
            $message = get_string('captions_published', 'local_darimaa');
        }
        redirect($url, $message, null, notification::NOTIFY_SUCCESS);
    }
    $form->set_data(['id' => $caption->id, 'cuestext' => webvtt::to_text(caption_jobs::get_cues($caption))]);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('captions_heading', 'local_darimaa', s($caption->filename)));
echo html_writer::tag('p', html_writer::link($backurl, get_string('captions_back', 'local_darimaa')));

if (!$current) {
    echo $OUTPUT->notification(get_string('captions_status_replaced', 'local_darimaa'), notification::NOTIFY_WARNING, false);
} else if ($caption->status === caption_jobs::FAILED) {
    echo $OUTPUT->notification(
        get_string('captions_status_failed', 'local_darimaa') . ' ' . s(caption_jobs::describe_error((string) $caption->error)),
        notification::NOTIFY_ERROR,
        false
    );
} else if (!$editable) {
    echo $OUTPUT->notification(
        get_string('captions_status_' . $caption->status, 'local_darimaa'),
        notification::NOTIFY_INFO,
        false
    );
}

if ($editable) {
    if ($caption->status === caption_jobs::DRAFT) {
        echo $OUTPUT->notification(get_string('captions_draftinfo', 'local_darimaa'), notification::NOTIFY_WARNING, false);
    } else {
        $approver = $caption->approvedby ? core_user::get_user($caption->approvedby) : null;
        echo $OUTPUT->notification(get_string('captions_publishedinfo', 'local_darimaa', (object) [
            'name' => $approver ? fullname($approver) : '-',
            'time' => userdate($caption->timeapproved),
        ]), notification::NOTIFY_SUCCESS, false);
    }

    echo caption_player::render($file, $caption);

    $buttons = '';
    if ($caption->status === caption_jobs::DRAFT) {
        $buttons .= $OUTPUT->single_button(
            new \core\url($url, ['publish' => 1]),
            get_string('captions_publish', 'local_darimaa'),
            'post',
            ['type' => \core\output\single_button::BUTTON_PRIMARY]
        );
    } else {
        $buttons .= $OUTPUT->single_button(
            new \core\url($url, ['withdraw' => 1]),
            get_string('captions_withdraw', 'local_darimaa'),
            'post'
        );
    }
    $buttons .= html_writer::link(
        new \core\url($url, ['download' => 1]),
        get_string('captions_download', 'local_darimaa'),
        ['class' => 'btn btn-secondary ms-2 ml-2']
    );
    echo html_writer::div($buttons, 'd-flex align-items-start my-3');

    echo $OUTPUT->heading(get_string('captions_correct', 'local_darimaa'), 3);
    $form->display();
}

echo $OUTPUT->footer();
