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

/**
 * Captions of lecture videos, from the teacher's request to publishing.
 *
 * 1. A teacher asks for captions of a video in a File or Folder activity: the job is "queued".
 * 2. The assistant server takes the job ("working"), downloads the video, turns its sound into text
 *    with an AI service and sends the captions back: they are a "draft".
 * 3. The teacher checks and corrects the draft and publishes it: "approved". Only then students who
 *    need captions see them. A failed job is "failed" and can be asked for again.
 *
 * Captions belong to one version of the video: when the file is replaced, they are no longer shown.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class caption_jobs {
    /** @var string The table. */
    public const TABLE = 'local_darimaa_caption';

    /** @var string The file area through which the assistant server downloads a video. */
    public const FILEAREA = 'captionsource';

    /** @var string Waiting for the assistant server. */
    public const QUEUED = 'queued';
    /** @var string The assistant server is making the captions. */
    public const WORKING = 'working';
    /** @var string Made, waiting for the teacher. */
    public const DRAFT = 'draft';
    /** @var string Published by the teacher. */
    public const APPROVED = 'approved';
    /** @var string Could not be made. */
    public const FAILED = 'failed';

    /** @var string[] The extensions of the files that can have captions: videos and sound recordings. */
    public const EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm', 'ogv', 'mp3', 'm4a', 'wav', 'ogg', 'oga'];

    /** @var string[] The languages a video can be in, as the AI service names them. */
    public const LANGUAGES = ['mn', 'en', 'ru'];

    /** @var int Seconds after which a job the assistant server took is given out again. */
    public const WORK_TIMEOUT = 3 * HOURSECS;

    /** @var int How many times a job is given out before it fails. */
    public const MAX_ATTEMPTS = 3;

    /** @var string[] The activities that hold files, with their file area component. */
    private const MODULES = ['resource' => 'mod_resource', 'folder' => 'mod_folder'];

    /**
     * Lists the videos of a course that a user can see, in course order, each with its captions.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The user.
     * @return array[] Rows with file (stored_file), cmid, activity, caption (record or null) and current
     *                 (whether the captions were made from this version of the video).
     */
    public static function get_videos(\stdClass $course, \stdClass $user): array {
        global $DB;

        $fs = get_file_storage();
        $rows = [];
        $modinfo = get_fast_modinfo($course, $user->id);
        foreach ($modinfo->get_cms() as $cm) {
            if (!isset(self::MODULES[$cm->modname]) || !$cm->uservisible) {
                continue;
            }
            $files = $fs->get_area_files($cm->context->id, self::MODULES[$cm->modname], 'content', 0, 'filepath, filename', false);
            foreach ($files as $file) {
                if (!self::is_video($file)) {
                    continue;
                }
                $rows[(int) $file->get_id()] = [
                    'file' => $file,
                    'cmid' => (int) $cm->id,
                    'activity' => $cm->get_formatted_name(),
                    'caption' => null,
                    'current' => false,
                ];
            }
        }
        if ($rows) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
            foreach ($DB->get_records_select(self::TABLE, "fileid $insql", $params) as $caption) {
                $row = &$rows[(int) $caption->fileid];
                $row['caption'] = $caption;
                $row['current'] = $caption->contenthash === $row['file']->get_contenthash();
                unset($row);
            }
        }
        return array_values($rows);
    }

    /**
     * Whether a file is a video or a sound recording.
     *
     * @param \stored_file $file The file.
     * @return bool
     */
    public static function is_video(\stored_file $file): bool {
        $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        return in_array($extension, self::EXTENSIONS, true);
    }

    /**
     * Asks the assistant server for captions of a video. Captions that are being made, or that were
     * made from this version of the video, are kept.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $teacher The teacher.
     * @param int $fileid The video, from get_videos().
     * @param string $language The language spoken in the video.
     * @return \stdClass The captions record.
     */
    public static function request(\stdClass $course, \stdClass $teacher, int $fileid, string $language): \stdClass {
        global $DB;

        if (!in_array($language, self::LANGUAGES, true)) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        $video = null;
        foreach (self::get_videos($course, $teacher) as $row) {
            if ((int) $row['file']->get_id() === $fileid) {
                $video = $row;
            }
        }
        if (!$video) {
            throw new \core\exception\moodle_exception('captions_novideo', 'local_darimaa');
        }

        $caption = $video['caption'];
        if ($caption && $video['current'] && $caption->status !== self::FAILED) {
            return $caption;
        }

        $now = time();
        $record = (object) [
            'courseid' => (int) $course->id,
            'cmid' => $video['cmid'],
            'fileid' => $fileid,
            'contenthash' => $video['file']->get_contenthash(),
            'filename' => \core_text::substr($video['file']->get_filename(), 0, 255),
            'language' => $language,
            'userid' => (int) $teacher->id,
            'status' => self::QUEUED,
            'cues' => null,
            'error' => null,
            'attempts' => 0,
            'approvedby' => 0,
            'timeapproved' => 0,
            'timemodified' => $now,
        ];
        if ($caption) {
            $record->id = $caption->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $record->timecreated = $now;
            $record->id = $DB->insert_record(self::TABLE, $record);
        }
        return $DB->get_record(self::TABLE, ['id' => $record->id], '*', MUST_EXIST);
    }

    /**
     * Gives the assistant server the next jobs: the queued ones, and the ones it took long ago without
     * an answer. A job given out too many times fails. A job whose video was deleted or replaced fails.
     *
     * @param int $limit The most jobs to give out.
     * @return array[] The jobs: the captions record and its video (stored_file).
     */
    public static function claim(int $limit): array {
        global $DB;

        $now = time();
        $DB->set_field_select(
            self::TABLE,
            'status',
            self::FAILED,
            'status = :working AND timemodified < :since AND attempts >= :max',
            ['working' => self::WORKING, 'since' => $now - self::WORK_TIMEOUT, 'max' => self::MAX_ATTEMPTS]
        );

        $candidates = $DB->get_records_select(
            self::TABLE,
            'status = :queued OR (status = :working AND timemodified < :since)',
            ['queued' => self::QUEUED, 'working' => self::WORKING, 'since' => $now - self::WORK_TIMEOUT],
            'timemodified, id'
        );
        $fs = get_file_storage();
        $jobs = [];
        foreach ($candidates as $caption) {
            if (count($jobs) >= $limit) {
                break;
            }
            $file = $fs->get_file_by_id($caption->fileid);
            if (!$file || $file->get_contenthash() !== $caption->contenthash) {
                self::fail($caption, 'filechanged');
                continue;
            }
            $caption->status = self::WORKING;
            $caption->attempts++;
            $caption->timemodified = $now;
            $DB->update_record(self::TABLE, $caption);
            $jobs[] = ['caption' => $caption, 'file' => $file];
        }
        return $jobs;
    }

    /**
     * Returns the video of a job the assistant server is working on, or null.
     *
     * @param int $id The captions id.
     * @return \stored_file|null
     */
    public static function get_working_file(int $id): ?\stored_file {
        global $DB;

        $caption = $DB->get_record(self::TABLE, ['id' => $id, 'status' => self::WORKING]);
        if (!$caption) {
            return null;
        }
        $file = get_file_storage()->get_file_by_id($caption->fileid);
        return $file && $file->get_contenthash() === $caption->contenthash ? $file : null;
    }

    /**
     * Saves what the assistant server made of a job: captions for the teacher to check, or why it failed.
     *
     * @param int $id The captions id.
     * @param array[]|null $cues The captions, or null when they could not be made.
     * @param string $error Why they could not be made: a short code such as toolong.
     * @return \stdClass The captions record.
     */
    public static function save_result(int $id, ?array $cues, string $error): \stdClass {
        global $DB;

        $caption = $DB->get_record(self::TABLE, ['id' => $id, 'status' => self::WORKING]);
        if (!$caption) {
            throw new \core\exception\moodle_exception('captions_notworking', 'local_darimaa');
        }
        if ($cues === null || $error !== '') {
            return self::fail($caption, $error !== '' ? $error : 'unknown');
        }
        if (!$cues) {
            return self::fail($caption, 'nospeech');
        }
        $caption->status = self::DRAFT;
        $caption->cues = json_encode(array_values($cues), JSON_UNESCAPED_UNICODE);
        $caption->error = null;
        $caption->timemodified = time();
        $DB->update_record(self::TABLE, $caption);
        return $caption;
    }

    /**
     * Saves the captions a teacher corrected. Published captions stay published.
     *
     * @param \stdClass $caption The captions record, a draft or published.
     * @param array[] $cues The corrected captions.
     */
    public static function save_cues(\stdClass $caption, array $cues): void {
        global $DB;

        self::require_status($caption, [self::DRAFT, self::APPROVED]);
        $DB->update_record(self::TABLE, (object) [
            'id' => $caption->id,
            'cues' => json_encode(array_values($cues), JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);
    }

    /**
     * Publishes a draft: from now on students who need captions see them.
     *
     * @param \stdClass $caption The captions record, a draft.
     * @param int $userid The teacher.
     */
    public static function approve(\stdClass $caption, int $userid): void {
        global $DB;

        self::require_status($caption, [self::DRAFT]);
        $now = time();
        $DB->update_record(self::TABLE, (object) [
            'id' => $caption->id,
            'status' => self::APPROVED,
            'approvedby' => $userid,
            'timeapproved' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Takes published captions back to a draft: students no longer see them.
     *
     * @param \stdClass $caption The captions record, published.
     */
    public static function withdraw(\stdClass $caption): void {
        global $DB;

        self::require_status($caption, [self::APPROVED]);
        $DB->update_record(self::TABLE, (object) [
            'id' => $caption->id,
            'status' => self::DRAFT,
            'timemodified' => time(),
        ]);
    }

    /**
     * Explains to a teacher why captions could not be made.
     *
     * @param string $code The reason the assistant server or the plugin gave, such as toolong.
     * @return string
     */
    public static function describe_error(string $code): string {
        $key = 'captions_error_' . $code;
        if (preg_match('/^[a-z]+$/', $code) && get_string_manager()->string_exists($key, 'local_darimaa')) {
            return get_string($key, 'local_darimaa');
        }
        return get_string('captions_error_unknown', 'local_darimaa');
    }

    /**
     * Returns the captions of a record.
     *
     * @param \stdClass $caption The captions record.
     * @return array[] The captions: s and e in milliseconds, t the text.
     */
    public static function get_cues(\stdClass $caption): array {
        $cues = json_decode((string) $caption->cues, true);
        return is_array($cues) ? $cues : [];
    }

    /**
     * Returns the published captions of the videos of an activity that a user can see, for the
     * versions of the videos they were made from.
     *
     * @param \cm_info $cm The activity.
     * @return array[] Rows with caption (record) and file (stored_file), keyed by captions id.
     */
    public static function get_published(\cm_info $cm): array {
        global $DB;

        if (!$cm->uservisible) {
            return [];
        }
        $fs = get_file_storage();
        $rows = [];
        $captions = $DB->get_records(self::TABLE, ['cmid' => $cm->id, 'status' => self::APPROVED], 'filename, id');
        foreach ($captions as $caption) {
            $file = $fs->get_file_by_id($caption->fileid);
            $current = $file && $file->get_contenthash() === $caption->contenthash;
            if ($current && (int) $file->get_contextid() === (int) $cm->context->id) {
                $rows[(int) $caption->id] = ['caption' => $caption, 'file' => $file];
            }
        }
        return $rows;
    }

    /**
     * Deletes the captions of the videos of an activity.
     *
     * @param int $cmid The course module id.
     */
    public static function delete_for_cm(int $cmid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['cmid' => $cmid]);
    }

    /**
     * Deletes the captions of the videos of a course.
     *
     * @param int $courseid The course id.
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Takes a deleted teacher's name off the captions they asked for or published. The captions stay:
     * they belong to the course.
     *
     * @param int[] $userids The users.
     * @param int|null $courseid Only in this course, or null for all courses.
     */
    public static function forget_users(array $userids, ?int $courseid = null): void {
        global $DB;

        if (!$userids) {
            return;
        }
        $where = $courseid === null ? '' : ' AND courseid = :courseid';
        $extra = $courseid === null ? [] : ['courseid' => $courseid];
        foreach (['userid', 'approvedby'] as $field) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $DB->set_field_select(self::TABLE, $field, 0, "$field $insql" . $where, $params + $extra);
        }
    }

    /**
     * Marks a job as failed.
     *
     * @param \stdClass $caption The captions record.
     * @param string $error Why.
     * @return \stdClass The record.
     */
    private static function fail(\stdClass $caption, string $error): \stdClass {
        global $DB;

        $caption->status = self::FAILED;
        $caption->error = \core_text::substr($error, 0, 1000);
        $caption->timemodified = time();
        $DB->update_record(self::TABLE, $caption);
        return $caption;
    }

    /**
     * Checks the status of a captions record.
     *
     * @param \stdClass $caption The captions record.
     * @param string[] $allowed The allowed statuses.
     */
    private static function require_status(\stdClass $caption, array $allowed): void {
        if (!in_array($caption->status, $allowed, true)) {
            throw new \core\exception\moodle_exception('captions_wrongstatus', 'local_darimaa');
        }
    }
}
