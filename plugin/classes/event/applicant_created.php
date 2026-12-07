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

namespace local_darimaa\event;

/**
 * An applicant sent the admission form, or staff added one by hand. The log keeps only the id.
 *
 * @property-read array $other {
 *      - string source: form or staff.
 * }
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applicant_created extends \core\event\base {
    /**
     * Sets the basic properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_darimaa_applicant';
    }

    /**
     * Returns the name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventapplicantcreated', 'local_darimaa');
    }

    /**
     * Describes what happened.
     *
     * @return string
     */
    public function get_description(): string {
        if ($this->other['source'] === 'staff') {
            return "The user with id '{$this->userid}' added the applicant with id '{$this->objectid}'.";
        }
        return "The applicant with id '{$this->objectid}' sent the admission form.";
    }

    /**
     * Returns the applicant page.
     *
     * @return \core\url
     */
    public function get_url(): \core\url {
        return new \core\url('/local/darimaa/applicant.php', ['id' => $this->objectid]);
    }

    /**
     * Checks the data.
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->objectid)) {
            throw new \coding_exception('The objectid must be set.');
        }
        if (!in_array($this->other['source'] ?? null, ['form', 'staff'], true)) {
            throw new \coding_exception('The source must be form or staff.');
        }
    }

    /**
     * Applicants are not backed up.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_darimaa_applicant', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Nothing in other needs mapping.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
