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
use core_external\external_single_structure;
use core_external\external_value;
use local_darimaa\local\caption_jobs;
use local_darimaa\local\webvtt;

/**
 * Saves what the assistant server made of a lecture video: captions for the teacher to check, or why
 * they could not be made. Students see nothing until the teacher publishes the captions.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_caption extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'The job from local_darimaa_get_caption_jobs'),
            'cues' => new external_value(
                PARAM_RAW,
                'The captions as a JSON list of objects with start and end in seconds and text',
                VALUE_DEFAULT,
                ''
            ),
            'error' => new external_value(
                PARAM_ALPHANUMEXT,
                'When the captions could not be made: why, such as toolong, nospeech or aifailed',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Saves the result of a job.
     *
     * @param int $id The job.
     * @param string $cues The captions as JSON.
     * @param string $error Why they could not be made.
     * @return array
     */
    public static function execute(int $id, string $cues = '', string $error = ''): array {
        [
            'id' => $id,
            'cues' => $cues,
            'error' => $error,
        ] = self::validate_parameters(self::execute_parameters(), [
            'id' => $id,
            'cues' => $cues,
            'error' => $error,
        ]);
        $context = \core\context\system::instance();
        self::validate_context($context);
        require_capability('local/darimaa:botaccess', $context);

        $list = null;
        if ($error === '') {
            $list = webvtt::from_seconds(json_decode($cues, true));
            if ($list === null) {
                $error = 'badresult';
            }
        }
        $caption = caption_jobs::save_result($id, $error === '' ? $list : null, $error);
        return ['status' => $caption->status, 'cues' => count(caption_jobs::get_cues($caption))];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'draft when the teacher can check the captions, failed otherwise'),
            'cues' => new external_value(PARAM_INT, 'The number of captions saved'),
        ]);
    }
}
