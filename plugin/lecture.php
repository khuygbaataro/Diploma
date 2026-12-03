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
 * Shows the text of a lecture file of the course, split into slides or pages.
 *
 * The first step of the question generator. Nothing is stored.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use local_darimaa\form\lecture_form;
use local_darimaa\local\lecture_files;
use local_darimaa\local\lecture_text;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('local/darimaa:sendreminders', $context);

$url = new \core\url('/local/darimaa/lecture.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('lecture', 'local_darimaa'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$files = lecture_files::get_files($course, $USER);
$form = new lecture_form($url, ['files' => $files]);

$result = null;
if ($data = $form->get_data()) {
    if (!empty($data->fileid)) {
        $file = lecture_files::get_file($course, $USER, (int) $data->fileid);
        if (!$file) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        $result = lecture_text::from_file($file);
    } else {
        $result = lecture_text::from_text((string) $data->pasted);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('lecture', 'local_darimaa'));
echo html_writer::tag('p', get_string('lecture_intro', 'local_darimaa', (object) [
    'mb' => lecture_text::get_max_bytes() / 1024 / 1024,
    'chars' => lecture_text::get_max_chars(),
]));
if (!$files) {
    echo $OUTPUT->notification(get_string('lecture_nofiles', 'local_darimaa'), notification::NOTIFY_INFO);
}
$form->display();

if ($result !== null) {
    if ($result['reason'] !== null) {
        echo $OUTPUT->notification(get_string('lecture_reason_' . $result['reason'], 'local_darimaa'), notification::NOTIFY_ERROR);
    } else {
        echo $OUTPUT->heading(get_string('lecture_sections', 'local_darimaa', (object) [
            'sections' => count($result['sections']),
            'chars' => $result['chars'],
        ]), 3);
        if ($result['truncated']) {
            echo $OUTPUT->notification(
                get_string('lecture_truncated', 'local_darimaa', lecture_text::get_max_chars()),
                notification::NOTIFY_WARNING
            );
        }
        foreach ($result['sections'] as $section) {
            $body = $OUTPUT->heading(s($section['label']), 4);
            $body .= html_writer::div(nl2br(s($section['text'])), 'mb-2');
            if ($section['notes'] !== '') {
                $body .= html_writer::div(
                    html_writer::tag('strong', get_string('lecture_notes', 'local_darimaa')) . html_writer::empty_tag('br')
                        . nl2br(s($section['notes'])),
                    'text-muted small'
                );
            }
            echo html_writer::div($body, 'border rounded p-3 mb-3');
        }
    }
}

echo $OUTPUT->footer();
