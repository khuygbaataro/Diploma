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

namespace local_darimaa\external;

use core_external\external_api;
use local_darimaa\local\caption_jobs;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the web service functions through which the assistant server makes captions.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_caption_jobs::class)]
#[CoversClass(save_caption::class)]
final class caption_functions_test extends \advanced_testcase {
    /**
     * Creates the bot's service account.
     *
     * @return \stdClass The bot user.
     */
    private function create_bot(): \stdClass {
        $generator = $this->getDataGenerator();
        $bot = $generator->create_user(['username' => 'darimaabot']);
        $roleid = $generator->create_role(['shortname' => 'darimaabot']);
        $syscontext = \core\context\system::instance();
        assign_capability('local/darimaa:botaccess', CAP_ALLOW, $roleid, $syscontext->id);
        role_assign($roleid, $bot->id, $syscontext->id);
        return $bot;
    }

    /**
     * Creates a course with a teacher who asked for captions of a video.
     *
     * @return \stdClass The captions record.
     */
    private function create_request(): \stdClass {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $resource = $generator->create_module('resource', ['course' => $course->id]);
        $video = get_file_storage()->create_file_from_string([
            'contextid' => \core\context\module::instance($resource->cmid)->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'Лекц 1.mp4',
        ], 'video');
        return caption_jobs::request($course, $teacher, (int) $video->get_id(), 'mn');
    }

    /**
     * Calls a function as the web service layer does, with the result cleaned.
     *
     * @param string $class The function class.
     * @param array $args The arguments.
     * @return array
     */
    private function call(string $class, array $args): array {
        return external_api::clean_returnvalue($class::execute_returns(), $class::execute(...$args));
    }

    /**
     * The assistant server takes a job, downloads the video and saves captions as a draft.
     */
    public function test_take_job_and_save_draft(): void {
        global $DB;
        $this->resetAfterTest();
        $caption = $this->create_request();
        $this->setUser($this->create_bot());

        $result = $this->call(get_caption_jobs::class, [5]);
        $this->assertCount(1, $result['jobs']);
        $job = $result['jobs'][0];
        $this->assertSame((int) $caption->id, $job['id']);
        $this->assertSame('Лекц 1.mp4', $job['filename']);
        $this->assertSame(5, $job['filesize']);
        $this->assertSame('mn', $job['language']);
        $syscontextid = \core\context\system::instance()->id;
        $this->assertStringContainsString(
            "/webservice/pluginfile.php/{$syscontextid}/local_darimaa/captionsource/{$caption->id}/",
            $job['url']
        );
        $this->assertSame([], $this->call(get_caption_jobs::class, [5])['jobs']);

        $cues = json_encode([['start' => 0.0, 'end' => 2.5, 'text' => 'Сайн байна уу']]);
        $this->assertSame(['status' => 'draft', 'cues' => 1], $this->call(save_caption::class, [$job['id'], $cues, '']));
        $saved = $DB->get_record(caption_jobs::TABLE, ['id' => $caption->id]);
        $this->assertSame([['s' => 0, 'e' => 2500, 't' => 'Сайн байна уу']], caption_jobs::get_cues($saved));

        // A draft takes no second result.
        $this->expectException(\core\exception\moodle_exception::class);
        save_caption::execute($job['id'], $cues, '');
    }

    /**
     * Captions that cannot be read, and reasons for failing, end the job as failed.
     */
    public function test_failures(): void {
        global $DB;
        $this->resetAfterTest();
        $caption = $this->create_request();
        $this->setUser($this->create_bot());

        $this->call(get_caption_jobs::class, [1]);
        $this->assertSame(['status' => 'failed', 'cues' => 0], $this->call(save_caption::class, [$caption->id, '{"bad":', '']));
        $this->assertSame('badresult', $DB->get_field(caption_jobs::TABLE, 'error', ['id' => $caption->id]));

        $DB->set_field(caption_jobs::TABLE, 'status', caption_jobs::QUEUED, ['id' => $caption->id]);
        $this->call(get_caption_jobs::class, [1]);
        $this->assertSame(['status' => 'failed', 'cues' => 0], $this->call(save_caption::class, [$caption->id, '', 'toolong']));
        $this->assertSame('toolong', $DB->get_field(caption_jobs::TABLE, 'error', ['id' => $caption->id]));
    }

    /**
     * Only the bot's service account may take jobs.
     */
    public function test_only_the_bot(): void {
        $this->resetAfterTest();
        $this->create_request();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\core\exception\required_capability_exception::class);
        get_caption_jobs::execute(1);
    }
}
