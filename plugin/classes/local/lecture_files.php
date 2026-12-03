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
 * Finds the lecture files (PDF and PowerPoint) in the File and Folder activities of a course.
 *
 * Files are read only through the File API, and only from activities the user can see.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lecture_files {
    /** @var string[] The activities that hold files, with their file area component. */
    private const MODULES = ['resource' => 'mod_resource', 'folder' => 'mod_folder'];

    /**
     * Lists the lecture files of a course that a user can see, in course order.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The user.
     * @return array[] Rows with fileid, cmid, activity, filename, filepath and filesize.
     */
    public static function get_files(\stdClass $course, \stdClass $user): array {
        $fs = get_file_storage();
        $rows = [];
        $modinfo = get_fast_modinfo($course, $user->id);
        foreach ($modinfo->get_cms() as $cm) {
            if (!isset(self::MODULES[$cm->modname]) || !$cm->uservisible) {
                continue;
            }
            $files = $fs->get_area_files($cm->context->id, self::MODULES[$cm->modname], 'content', 0, 'filepath, filename', false);
            foreach ($files as $file) {
                $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
                if (!in_array($extension, lecture_text::EXTENSIONS, true)) {
                    continue;
                }
                $rows[] = [
                    'fileid' => (int) $file->get_id(),
                    'cmid' => (int) $cm->id,
                    'activity' => $cm->get_formatted_name(),
                    'filename' => $file->get_filename(),
                    'filepath' => $file->get_filepath(),
                    'filesize' => (int) $file->get_filesize(),
                ];
            }
        }
        return $rows;
    }

    /**
     * Returns one of the user's lecture files of the course, or null when it is not one of them.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The user.
     * @param int $fileid The file id from get_files().
     * @return \stored_file|null
     */
    public static function get_file(\stdClass $course, \stdClass $user, int $fileid): ?\stored_file {
        foreach (self::get_files($course, $user) as $row) {
            if ($row['fileid'] === $fileid) {
                return get_file_storage()->get_file_by_id($fileid) ?: null;
            }
        }
        return null;
    }
}
