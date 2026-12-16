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

namespace local_darimaa;

use local_darimaa\local\caption_access;
use local_darimaa\local\caption_jobs;
use local_darimaa\local\link_manager;

/**
 * Reacts to events from Moodle core.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Removes the chat app links and codes of a user who was deleted, their captions mark, and their
     * name on captions and on the marks they set.
     *
     * @param \core\event\user_deleted $event The event.
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        link_manager::unlink_all((int) $event->objectid);
        caption_access::forget_user((int) $event->objectid);
        caption_jobs::forget_users([(int) $event->objectid]);
    }

    /**
     * Deletes the captions of the videos of a deleted activity.
     *
     * @param \core\event\course_module_deleted $event The event.
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        caption_jobs::delete_for_cm((int) $event->objectid);
    }

    /**
     * Deletes the captions of the videos of a deleted course.
     *
     * @param \core\event\course_deleted $event The event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        caption_jobs::delete_for_course((int) $event->objectid);
    }
}
