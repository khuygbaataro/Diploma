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
 * Lists the lecture videos of a course and their captions, and asks the assistant server for captions.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use core_table\output\html_table;
use local_darimaa\local\caption_access;
use local_darimaa\local\caption_jobs;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:managecaptions', $context);

$url = new \core\url('/local/darimaa/captions.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('captions', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if (optional_param('request', 0, PARAM_INT) && confirm_sesskey()) {
    caption_jobs::request(
        $course,
        $USER,
        required_param('fileid', PARAM_INT),
        required_param('language', PARAM_ALPHA)
    );
    redirect($url, get_string('captions_requested', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
}

$languages = [];
foreach (caption_jobs::LANGUAGES as $code) {
    $languages[$code] = get_string('captions_language_' . $code, 'local_darimaa');
}

/**
 * Writes the small form that asks for captions of one video.
 *
 * @param \core\url $url The page.
 * @param int $fileid The video.
 * @param array $languages The languages to choose from.
 * @param string $language The chosen language.
 * @param string $label The button text.
 * @return string HTML.
 */
function local_darimaa_caption_request_form(
    \core\url $url,
    int $fileid,
    array $languages,
    string $language,
    string $label
): string {
    $fields = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $fields .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'request', 'value' => 1]);
    $fields .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'fileid', 'value' => $fileid]);
    $fields .= html_writer::label(
        get_string('captions_language', 'local_darimaa'),
        'language-' . $fileid,
        false,
        ['class' => 'sr-only visually-hidden']
    );
    $fields .= html_writer::select($languages, 'language', $language, false, [
        'id' => 'language-' . $fileid,
        'class' => 'custom-select form-select w-auto d-inline-block me-1 mr-1',
    ]);
    $fields .= html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary btn-sm', 'value' => $label]);
    return html_writer::tag('form', $fields, [
        'method' => 'post',
        'action' => $url->out(false),
        'class' => 'd-flex align-items-center',
    ]);
}

$videos = caption_jobs::get_videos($course, $USER);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('captions', 'local_darimaa'));
echo html_writer::tag('p', get_string('captions_intro', 'local_darimaa'));

$marked = caption_access::count_marked($context);
$studentsurl = new \core\url('/local/darimaa/captionstudents.php', ['id' => $course->id]);
echo $OUTPUT->notification(
    get_string('captions_marked', 'local_darimaa', $marked) . ' ' .
        html_writer::link($studentsurl, get_string('captions_students', 'local_darimaa')),
    $marked ? notification::NOTIFY_INFO : notification::NOTIFY_WARNING,
    false
);

if (!$videos) {
    echo $OUTPUT->notification(get_string('captions_novideos', 'local_darimaa'), notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->head = [
    get_string('captions_activity', 'local_darimaa'),
    get_string('captions_file', 'local_darimaa'),
    get_string('captions_status', 'local_darimaa'),
    '',
];
$table->attributes['class'] = 'generaltable';
$requestlabel = get_string('captions_request', 'local_darimaa');
$retrylabel = get_string('captions_retry', 'local_darimaa');
foreach ($videos as $video) {
    $caption = $video['caption'];
    $fileid = (int) $video['file']->get_id();
    $language = $caption->language ?? 'mn';
    $action = '';
    if (!$caption) {
        $status = get_string('captions_status_none', 'local_darimaa');
        $action = local_darimaa_caption_request_form($url, $fileid, $languages, $language, $requestlabel);
    } else if (!$video['current']) {
        $status = get_string('captions_status_replaced', 'local_darimaa');
        $action = local_darimaa_caption_request_form($url, $fileid, $languages, $language, $requestlabel);
    } else if ($caption->status === caption_jobs::FAILED) {
        $status = get_string('captions_status_failed', 'local_darimaa') . html_writer::div(
            s(caption_jobs::describe_error((string) $caption->error)),
            'small text-muted'
        );
        $action = local_darimaa_caption_request_form($url, $fileid, $languages, $language, $retrylabel);
    } else {
        $status = get_string('captions_status_' . $caption->status, 'local_darimaa');
        if (in_array($caption->status, [caption_jobs::DRAFT, caption_jobs::APPROVED], true)) {
            $action = html_writer::link(
                new \core\url('/local/darimaa/caption.php', ['id' => $caption->id]),
                get_string($caption->status === caption_jobs::DRAFT ? 'captions_check' : 'captions_edit', 'local_darimaa'),
                ['class' => 'btn btn-secondary btn-sm']
            );
        }
    }
    $table->data[] = [
        s($video['activity']),
        s($video['file']->get_filename()) . html_writer::div(display_size($video['file']->get_filesize()), 'small text-muted'),
        $status,
        $action,
    ];
}
echo html_writer::table($table);
echo html_writer::tag('p', get_string('captions_privacy', 'local_darimaa'), ['class' => 'small text-muted']);

echo $OUTPUT->footer();
