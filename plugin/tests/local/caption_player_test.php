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

namespace local_darimaa\local;

use core\hook\output\before_footer_html_generation;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for showing captions under lecture videos.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(caption_player::class)]
final class caption_player_test extends \advanced_testcase {
    /**
     * Forgets the answers kept between tests.
     */
    protected function tearDown(): void {
        caption_access::reset_cache();
        parent::tearDown();
    }

    /**
     * Creates a course with published captions of a video, a marked student and an unmarked one.
     *
     * @return array The course, the activity, the marked student, the unmarked student and the captions.
     */
    private function setup_published(): array {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $marked = $generator->create_and_enrol($course, 'student');
        $unmarked = $generator->create_and_enrol($course, 'student');
        $resource = $generator->create_module('resource', ['course' => $course->id]);
        $video = get_file_storage()->create_file_from_string([
            'contextid' => \core\context\module::instance($resource->cmid)->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'lecture1.mp4',
        ], 'video');
        caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
        [$job] = caption_jobs::claim(1);
        caption_jobs::save_result((int) $job['caption']->id, [['s' => 0, 'e' => 1000, 't' => 'Сайн байна уу']], '');
        $caption = $DB->get_record(caption_jobs::TABLE, ['id' => $job['caption']->id]);
        caption_jobs::approve($caption, (int) $teacher->id);
        $caption = $DB->get_record(caption_jobs::TABLE, ['id' => $caption->id]);
        caption_access::save(\core\context\course::instance($course->id), [$marked->id => true], (int) $teacher->id);
        return [$course, $resource, $marked, $unmarked, $caption];
    }

    /**
     * Runs the hook on the page of the File activity for a user.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $resource The activity.
     * @param \stdClass $user The user.
     * @return string The HTML the hook added.
     */
    private function run_hook(\stdClass $course, \stdClass $resource, \stdClass $user): string {
        global $PAGE;

        $this->setUser($user);
        $PAGE = new \moodle_page();
        $PAGE->set_cm(get_fast_modinfo($course, $user->id)->get_cm($resource->cmid), $course);
        $PAGE->set_url('/mod/resource/view.php', ['id' => $resource->cmid]);
        $PAGE->set_pagetype('mod-resource-view');
        $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
        caption_player::before_footer($hook);
        return $hook->get_output();
    }

    /**
     * A marked student gets the captions on the page of the activity; nobody else does.
     */
    public function test_before_footer(): void {
        global $PAGE;
        $this->resetAfterTest();
        [$course, $resource, $marked, $unmarked, $caption] = $this->setup_published();

        $html = $this->run_hook($course, $resource, $marked);
        $this->assertStringContainsString('/local/darimaa/watch.php?id=' . $caption->id, $html);
        $this->assertStringContainsString('lecture1.mp4', $html);
        $endcode = $PAGE->requires->get_end_code();
        $this->assertStringContainsString('local/darimaa/js/captions.js', $endcode);
        $this->assertStringContainsString('Сайн байна уу', $endcode);

        $this->assertSame('', $this->run_hook($course, $resource, $unmarked));

        // Withdrawn captions are not shown.
        caption_jobs::withdraw($caption);
        $this->assertSame('', $this->run_hook($course, $resource, $marked));
    }

    /**
     * The player has the video and the captions for the script.
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        [, , , , $caption] = $this->setup_published();
        $PAGE = new \moodle_page();
        $PAGE->set_url('/local/darimaa/watch.php', ['id' => $caption->id]);
        $PAGE->set_context(\core\context\course::instance($caption->courseid));

        $file = get_file_storage()->get_file_by_id($caption->fileid);
        $html = caption_player::render($file, $caption, [['s' => 0, 'e' => 500, 't' => 'Засварласан']]);
        $this->assertStringContainsString('<video', $html);
        $this->assertStringContainsString('id="local-darimaa-video-' . $caption->id . '"', $html);
        $this->assertStringContainsString('/mod_resource/content/0/lecture1.mp4', $html);
        $this->assertStringContainsString('Засварласан', $PAGE->requires->get_end_code());
    }
}
