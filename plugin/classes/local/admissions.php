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
 * The settings of the admission: whether it is open, the year, the texts of the form and the
 * largest attachment.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admissions {
    /** @var int The largest attachment in MB, unless the settings say otherwise. */
    public const DEFAULT_MAX_MB = 5;

    /**
     * The admission year when none is set: this year.
     *
     * @return int
     */
    public static function default_year(): int {
        return (int) date('Y');
    }

    /**
     * Whether applicants can send the form now.
     *
     * @return bool
     */
    public static function is_open(): bool {
        return !empty(get_config('local_darimaa', 'admissionsopen'));
    }

    /**
     * The current admission year.
     *
     * @return int
     */
    public static function year(): int {
        $year = (int) get_config('local_darimaa', 'admissionyear');
        return $year >= 2000 && $year <= 2100 ? $year : self::default_year();
    }

    /**
     * The largest attachment, in bytes.
     *
     * @return int
     */
    public static function max_bytes(): int {
        $mb = (int) get_config('local_darimaa', 'admissionmaxmb');
        return ($mb > 0 ? $mb : self::DEFAULT_MAX_MB) * 1024 * 1024;
    }

    /**
     * The introduction of the form, ready to show.
     *
     * @return string HTML, empty when none is set.
     */
    public static function intro(): string {
        $intro = (string) get_config('local_darimaa', 'admissionintro');
        if (trim(strip_tags($intro)) === '') {
            return '';
        }
        return format_text($intro, FORMAT_HTML, ['context' => \core\context\system::instance()]);
    }

    /**
     * Whether a user may work with applicants.
     *
     * @param \stdClass|int|null $user The user, or null for the current one.
     * @return bool
     */
    public static function can_manage($user = null): bool {
        if ($user === null && (!isloggedin() || isguestuser())) {
            return false;
        }
        return has_capability('local/darimaa:manageadmissions', \core\context\system::instance(), $user);
    }

    /**
     * Stops unless the current user is logged in and may work with applicants.
     *
     * @throws \core\exception\required_capability_exception
     */
    public static function require_manage(): void {
        require_login(null, false);
        require_capability('local/darimaa:manageadmissions', \core\context\system::instance());
    }

    /**
     * The text next to the consent tick box.
     *
     * @return string Plain text.
     */
    public static function consent(): string {
        $consent = trim((string) get_config('local_darimaa', 'admissionconsent'));
        return $consent !== '' ? $consent : get_string('admissionconsent_default', 'local_darimaa');
    }
}
