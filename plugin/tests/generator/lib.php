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
 * Test data generator for the Teacher & Student Assistant: majors and invented applicants.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_darimaa_generator extends component_generator_base {
    /** @var int The number of majors made, for default names. */
    protected $majorcount = 0;

    /**
     * Forgets the counters between tests.
     */
    public function reset() {
        $this->majorcount = 0;
    }

    /**
     * Creates a major.
     *
     * @param array $record name, shortname, codeprefix, visible.
     * @return stdClass The major.
     */
    public function create_major(array $record = []): stdClass {
        global $DB;

        $this->majorcount++;
        $data = (object) array_merge([
            'name' => 'Major ' . $this->majorcount,
            'shortname' => 'M' . $this->majorcount,
            'codeprefix' => '',
            'visible' => 1,
        ], $record);
        $id = \local_darimaa\local\majors::save($data);
        return $DB->get_record(\local_darimaa\local\majors::TABLE, ['id' => $id], '*', MUST_EXIST);
    }
}
