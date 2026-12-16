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
 * Plays a lecture video with its captions under it, for a student who needs captions.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_darimaa\local\caption_access;
use local_darimaa\local\caption_jobs;
use local_darimaa\local\caption_player;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$caption = $DB->get_record(caption_jobs::TABLE, ['id' => $id], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_cmid($caption->cmid);

require_login($course, false, $cm);
$coursecontext = \core\context\course::instance($course->id);
if (!caption_access::needs_captions((int) $USER->id) && !has_capability('local/darimaa:managecaptions', $coursecontext)) {
    throw new \core\exception\moodle_exception('captions_notforyou', 'local_darimaa');
}

$published = caption_jobs::get_published($cm);
if (!isset($published[$caption->id])) {
    throw new \core\exception\moodle_exception('captions_notpublished', 'local_darimaa');
}

$PAGE->set_url(new \core\url('/local/darimaa/watch.php', ['id' => $caption->id]));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(format_string($caption->filename));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $coursecontext]));
$PAGE->activityheader->disable();

echo $OUTPUT->header();
echo $OUTPUT->heading(s($caption->filename));
echo caption_player::render($published[$caption->id]['file'], $caption);
echo $OUTPUT->footer();
