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
 * Callbacks for the Teacher & Student Assistant.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the teacher pages to the course navigation: enrolment by code, missing submissions, students who need
 * attention, lecture text and questions from a lecture.
 *
 * @param navigation_node $navigation The course navigation node.
 * @param stdClass $course The course.
 * @param context $context The course context.
 */
function local_darimaa_extend_navigation_course($navigation, $course, $context): void {
    if (has_capability('local/darimaa:managecaptions', $context)) {
        $navigation->add(
            get_string('captions', 'local_darimaa'),
            new \core\url('/local/darimaa/captions.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_darimaa_captions',
            new \core\output\pix_icon('i/media', '')
        );
    }

    // The full check, with the student role, is made on the page.
    if (has_capability('enrol/manual:enrol', $context) && has_capability('moodle/role:assign', $context)) {
        $navigation->add(
            get_string('enrol', 'local_darimaa'),
            new \core\url('/local/darimaa/enrol.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_darimaa_enrol',
            new \core\output\pix_icon('i/enrolusers', '')
        );
    }

    if (!has_capability('local/darimaa:sendreminders', $context)) {
        return;
    }

    $navigation->add(
        get_string('missingsubmissions', 'local_darimaa'),
        new \core\url('/local/darimaa/index.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_darimaa_missing',
        new \core\output\pix_icon('i/report', '')
    );

    if (has_capability('moodle/course:viewparticipants', $context)) {
        $navigation->add(
            get_string('atrisk', 'local_darimaa'),
            new \core\url('/local/darimaa/atrisk.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_darimaa_atrisk',
            new \core\output\pix_icon('i/warning', '')
        );
    }

    $navigation->add(
        get_string('lecture', 'local_darimaa'),
        new \core\url('/local/darimaa/lecture.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_darimaa_lecture',
        new \core\output\pix_icon('i/files', '')
    );

    if (has_capability('local/darimaa:generatequestions', $context)) {
        $navigation->add(
            get_string('questions', 'local_darimaa'),
            new \core\url('/local/darimaa/questions.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_darimaa_questions',
            new \core\output\pix_icon('i/questions', '')
        );
    }
}

/**
 * Adds a "Chat app connection" link to the user's preferences page.
 *
 * @param navigation_node $navigation The user settings node.
 * @param stdClass $user The user whose settings are shown.
 * @param context_user $usercontext The user's context.
 * @param stdClass $course The current course.
 * @param context_course $coursecontext The course context.
 */
function local_darimaa_extend_navigation_user_settings(
    navigation_node $navigation,
    stdClass $user,
    $usercontext,
    stdClass $course,
    $coursecontext
): void {
    global $PAGE, $USER;

    if ((int) $user->id !== (int) $USER->id || isguestuser()) {
        return;
    }
    if (!$PAGE->has_set_url() || !$PAGE->url->compare(new \core\url('/user/preferences.php'), URL_MATCH_BASE)) {
        return;
    }

    $usernode = $navigation->find('useraccount', navigation_node::TYPE_CONTAINER);
    if ($usernode) {
        $usernode->add(
            get_string('linkheading', 'local_darimaa'),
            new \core\url('/local/darimaa/link.php'),
            navigation_node::TYPE_SETTING,
            null,
            'local_darimaa_link'
        );
    }
}

/**
 * Sends a file of the plugin, always as a download: the exam certificate of an applicant to admissions
 * staff, or a lecture video to the assistant server while it makes captions of it.
 *
 * @param stdClass $course The course (the site).
 * @param stdClass|null $cm Not used.
 * @param context $context The context of the file.
 * @param string $filearea The file area.
 * @param array $args The item id and the file path.
 * @param bool $forcedownload Not used: the file is always downloaded.
 * @param array $options Sending options.
 * @return bool False when the file is not one of the plugin's.
 */
function local_darimaa_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    if ($context->contextlevel !== CONTEXT_SYSTEM) {
        return false;
    }
    if ($filearea === \local_darimaa\local\caption_jobs::FILEAREA) {
        // Only the assistant server, only the video of a job it is working on.
        require_capability('local/darimaa:botaccess', $context);
        $file = \local_darimaa\local\caption_jobs::get_working_file((int) array_shift($args));
        if (!$file) {
            return false;
        }
        \core\session\manager::write_close();
        send_stored_file($file, 0, 0, true, $options);
        return true;
    }
    if ($filearea !== \local_darimaa\local\applicants::FILEAREA) {
        return false;
    }
    \local_darimaa\local\admissions::require_manage();

    $itemid = (int) array_shift($args);
    $filename = (string) array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_darimaa', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
    return true;
}
