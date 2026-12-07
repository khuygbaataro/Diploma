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

/**
 * Behat data generator of the Teacher & Student Assistant: majors and invented applicants.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_darimaa_generator extends behat_generator_base {
    /**
     * The things Behat can create with "the following "local_darimaa > ..." exist".
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'majors' => [
                'singular' => 'major',
                'datagenerator' => 'major',
                'required' => ['name', 'shortname'],
            ],
            'applicants' => [
                'singular' => 'applicant',
                'datagenerator' => 'applicant',
                'required' => ['firstname', 'lastname', 'major'],
            ],
        ];
    }
}
