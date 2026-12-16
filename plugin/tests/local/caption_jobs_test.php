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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the captions of lecture videos, from the request to publishing.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(caption_jobs::class)]
#[CoversClass(\local_darimaa\observer::class)]
final class caption_jobs_test extends \advanced_testcase {
    /**
     * Adds a file to a File or Folder activity.
     *
     * @param \stdClass $module The activity.
     * @param string $component mod_resource or mod_folder.
     * @param string $filename The file name.
     * @param string $content The content.
     * @return \stored_file
     */
    private function add_file(\stdClass $module, string $component, string $filename, string $content = 'video'): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \core\context\module::instance($module->cmid)->id,
            'component' => $component,
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * Creates a course with a teacher and a File activity holding a video.
     *
     * @return array The course, the teacher, the activity and the video.
     */
    private function setup_course(): array {
        // Moodle's generators for File and Folder activities need a current user.
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $resource = $generator->create_module('resource', ['course' => $course->id, 'name' => 'Лекц 1']);
        $video = $this->add_file($resource, 'mod_resource', 'lecture1.mp4');
        return [$course, $teacher, $resource, $video];
    }

    /**
     * The videos and sound recordings of File and Folder activities are listed with their captions.
     */
    public function test_get_videos(): void {
        $this->resetAfterTest();
        [$course, $teacher, $resource, $video] = $this->setup_course();
        $generator = $this->getDataGenerator();
        $folder = $generator->create_module('folder', ['course' => $course->id, 'name' => 'Бичлэгүүд']);
        $this->add_file($folder, 'mod_folder', 'week2.WEBM');
        $this->add_file($folder, 'mod_folder', 'talk.mp3');
        $this->add_file($folder, 'mod_folder', 'slides.pdf');
        $hidden = $generator->create_module('resource', ['course' => $course->id, 'visible' => 0]);
        $this->add_file($hidden, 'mod_resource', 'draft.mp4');
        $student = $generator->create_and_enrol($course, 'student');

        $names = fn(array $rows): array => array_map(fn(array $row): string => $row['file']->get_filename(), $rows);
        $this->assertEqualsCanonicalizing(
            ['lecture1.mp4', 'week2.WEBM', 'talk.mp3', 'draft.mp4'],
            $names(caption_jobs::get_videos($course, $teacher))
        );
        $this->assertEqualsCanonicalizing(
            ['lecture1.mp4', 'week2.WEBM', 'talk.mp3'],
            $names(caption_jobs::get_videos($course, $student))
        );

        caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
        $rows = array_column(caption_jobs::get_videos($course, $teacher), null, 'cmid');
        $this->assertSame(caption_jobs::QUEUED, $rows[$resource->cmid]['caption']->status);
        $this->assertTrue($rows[$resource->cmid]['current']);
    }

    /**
     * A request is queued once; captions of another file or of another course cannot be asked for.
     */
    public function test_request(): void {
        $this->resetAfterTest();
        [$course, $teacher, $resource, $video] = $this->setup_course();

        $caption = caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
        $this->assertSame(caption_jobs::QUEUED, $caption->status);
        $this->assertSame('lecture1.mp4', $caption->filename);
        $this->assertEquals($teacher->id, $caption->userid);
        $this->assertEquals($resource->cmid, $caption->cmid);
        $this->assertSame($caption->id, caption_jobs::request($course, $teacher, (int) $video->get_id(), 'en')->id);
        $this->assertSame('mn', caption_jobs::request($course, $teacher, (int) $video->get_id(), 'en')->language);

        $other = $this->getDataGenerator()->create_course();
        $elsewhere = $this->getDataGenerator()->create_module('resource', ['course' => $other->id]);
        $outside = $this->add_file($elsewhere, 'mod_resource', 'other.mp4');
        try {
            caption_jobs::request($course, $teacher, (int) $outside->get_id(), 'mn');
            $this->fail('A video of another course was accepted.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('captions_novideo', $e->errorcode);
        }
        $this->expectException(\core\exception\moodle_exception::class);
        caption_jobs::request($course, $teacher, (int) $video->get_id(), 'xx');
    }

    /**
     * The assistant server takes queued jobs once, and again only after the time-out; a job given out too often fails.
     */
    public function test_claim(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, , $video] = $this->setup_course();
        $caption = caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');

        $jobs = caption_jobs::claim(5);
        $this->assertCount(1, $jobs);
        $this->assertSame(caption_jobs::WORKING, $jobs[0]['caption']->status);
        $this->assertSame($video->get_contenthash(), $jobs[0]['file']->get_contenthash());
        $this->assertSame([], caption_jobs::claim(5));
        $this->assertEquals($video->get_id(), caption_jobs::get_working_file((int) $caption->id)->get_id());

        // No answer for too long: the job is given out again, until it has been given out too often.
        for ($attempt = 2; $attempt <= caption_jobs::MAX_ATTEMPTS; $attempt++) {
            $DB->set_field(caption_jobs::TABLE, 'timemodified', time() - caption_jobs::WORK_TIMEOUT - 1, ['id' => $caption->id]);
            $this->assertCount(1, caption_jobs::claim(5));
        }
        $this->assertEquals(caption_jobs::MAX_ATTEMPTS, $DB->get_field(caption_jobs::TABLE, 'attempts', ['id' => $caption->id]));
        $DB->set_field(caption_jobs::TABLE, 'timemodified', time() - caption_jobs::WORK_TIMEOUT - 1, ['id' => $caption->id]);
        $this->assertSame([], caption_jobs::claim(5));
        $this->assertSame(caption_jobs::FAILED, $DB->get_field(caption_jobs::TABLE, 'status', ['id' => $caption->id]));
        $this->assertNull(caption_jobs::get_working_file((int) $caption->id));

        // Asking again starts over.
        $this->assertSame(caption_jobs::QUEUED, caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn')->status);
        $this->assertCount(1, caption_jobs::claim(1));
    }

    /**
     * A job whose video was replaced before it was taken fails, and is not given out.
     */
    public function test_claim_replaced_video(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $resource, $video] = $this->setup_course();
        $caption = caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');

        $video->delete();
        $this->assertSame([], caption_jobs::claim(5));
        $record = $DB->get_record(caption_jobs::TABLE, ['id' => $caption->id]);
        $this->assertSame(caption_jobs::FAILED, $record->status);
        $this->assertSame('filechanged', $record->error);

        // The new file is a new video, without captions.
        $new = $this->add_file($resource, 'mod_resource', 'lecture1.mp4', 'another video');
        $rows = caption_jobs::get_videos($course, $teacher);
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['caption']);
        $this->assertEquals($new->get_id(), $rows[0]['file']->get_id());
    }

    /**
     * The assistant server's result is a draft; the teacher corrects, publishes and withdraws it.
     */
    public function test_result_review_and_publish(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $resource, $video] = $this->setup_course();
        $caption = caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
        $cm = get_fast_modinfo($course)->get_cm($resource->cmid);

        // Only a job that is being worked on takes a result.
        try {
            caption_jobs::save_result((int) $caption->id, [], '');
            $this->fail('A result was saved for a queued job.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('captions_notworking', $e->errorcode);
        }

        caption_jobs::claim(1);
        $cues = [['s' => 0, 'e' => 2000, 't' => 'Сайн байна уу']];
        $caption = caption_jobs::save_result((int) $caption->id, $cues, '');
        $this->assertSame(caption_jobs::DRAFT, $caption->status);
        $this->assertSame($cues, caption_jobs::get_cues($caption));
        $this->assertSame([], caption_jobs::get_published($cm));

        $corrected = [['s' => 0, 'e' => 2000, 't' => 'Сайн байцгаана уу']];
        caption_jobs::save_cues($caption, $corrected);
        $caption = $DB->get_record(caption_jobs::TABLE, ['id' => $caption->id]);
        caption_jobs::approve($caption, (int) $teacher->id);
        $caption = $DB->get_record(caption_jobs::TABLE, ['id' => $caption->id]);
        $this->assertSame(caption_jobs::APPROVED, $caption->status);
        $this->assertEquals($teacher->id, $caption->approvedby);

        $published = caption_jobs::get_published($cm);
        $this->assertSame([(int) $caption->id], array_keys($published));
        $this->assertSame($corrected, caption_jobs::get_cues($published[$caption->id]['caption']));

        // Published captions can be corrected; they cannot be published twice.
        caption_jobs::save_cues($caption, $cues);
        try {
            caption_jobs::approve($caption, (int) $teacher->id);
            $this->fail('Published captions were published again.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('captions_wrongstatus', $e->errorcode);
        }

        caption_jobs::withdraw($caption);
        $this->assertSame([], caption_jobs::get_published($cm));

        // Captions of a replaced video are not shown.
        $caption = $DB->get_record(caption_jobs::TABLE, ['id' => $caption->id]);
        caption_jobs::approve($caption, (int) $teacher->id);
        $this->assertCount(1, caption_jobs::get_published($cm));
        $DB->set_field(caption_jobs::TABLE, 'contenthash', sha1('old video'), ['id' => $caption->id]);
        $this->assertSame([], caption_jobs::get_published($cm));
    }

    /**
     * A failed job keeps its reason, which teachers read in plain words.
     */
    public function test_failed_results(): void {
        $this->resetAfterTest();
        [$course, $teacher, , $video] = $this->setup_course();

        caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
        [$job] = caption_jobs::claim(1);
        $caption = caption_jobs::save_result((int) $job['caption']->id, null, 'toolong');
        $this->assertSame(caption_jobs::FAILED, $caption->status);
        $this->assertSame(get_string('captions_error_toolong', 'local_darimaa'), caption_jobs::describe_error($caption->error));

        caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
        [$job] = caption_jobs::claim(1);
        $caption = caption_jobs::save_result((int) $job['caption']->id, [], '');
        $this->assertSame('nospeech', $caption->error);

        $unknown = get_string('captions_error_unknown', 'local_darimaa');
        $this->assertSame($unknown, caption_jobs::describe_error('somethingnew'));
        $this->assertSame($unknown, caption_jobs::describe_error('<b>x</b>'));
        $this->assertSame($unknown, caption_jobs::describe_error(''));
    }

    /**
     * Captions go with a deleted activity or course; a deleted teacher's name is taken off them.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $resource, $video] = $this->setup_course();
        $caption = caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');

        delete_user($teacher);
        $this->assertEquals(0, $DB->get_field(caption_jobs::TABLE, 'userid', ['id' => $caption->id]));

        course_delete_module($resource->cmid);
        $this->assertFalse($DB->record_exists(caption_jobs::TABLE, ['id' => $caption->id]));

        [$course2, $teacher2, , $video2] = $this->setup_course();
        caption_jobs::request($course2, $teacher2, (int) $video2->get_id(), 'mn');
        delete_course($course2, false);
        $this->assertSame(0, $DB->count_records(caption_jobs::TABLE));
    }
}
