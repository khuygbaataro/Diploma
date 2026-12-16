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
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_darimaa\local\caption_jobs;

/**
 * Hands the assistant server the lecture videos teachers asked captions for.
 *
 * Each job comes with a link to download the video; the link works with the bot's token only
 * while the job is being worked on. Nothing about students is in a job.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_caption_jobs extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'limit' => new external_value(PARAM_INT, 'The most jobs to take', VALUE_DEFAULT, 1),
        ]);
    }

    /**
     * Takes the next jobs.
     *
     * @param int $limit The most jobs to take, 1 to 10.
     * @return array
     */
    public static function execute(int $limit = 1): array {
        ['limit' => $limit] = self::validate_parameters(self::execute_parameters(), ['limit' => $limit]);
        $context = \core\context\system::instance();
        self::validate_context($context);
        require_capability('local/darimaa:botaccess', $context);

        $jobs = [];
        foreach (caption_jobs::claim(min(10, max(1, $limit))) as $job) {
            $caption = $job['caption'];
            $file = $job['file'];
            $jobs[] = [
                'id' => (int) $caption->id,
                'filename' => $caption->filename,
                'filesize' => (int) $file->get_filesize(),
                'mimetype' => (string) $file->get_mimetype(),
                'language' => $caption->language,
                'url' => \core\url::make_webservice_pluginfile_url(
                    $context->id,
                    'local_darimaa',
                    caption_jobs::FILEAREA,
                    $caption->id,
                    '/',
                    $caption->filename
                )->out(false),
            ];
        }
        return ['jobs' => $jobs];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'jobs' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'The job, to name in local_darimaa_save_caption'),
                'filename' => new external_value(PARAM_FILE, 'The name of the video file'),
                'filesize' => new external_value(PARAM_INT, 'The size of the video in bytes'),
                'mimetype' => new external_value(PARAM_RAW, 'The type of the video file'),
                'language' => new external_value(PARAM_ALPHA, 'The language spoken in the video, such as mn'),
                'url' => new external_value(PARAM_RAW, 'Where to download the video; add the token as the token parameter'),
            ])),
        ]);
    }
}
