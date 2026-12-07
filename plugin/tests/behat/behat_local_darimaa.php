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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps of the Teacher & Student Assistant.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_darimaa extends behat_base {
    /**
     * Attaches a file of the plugin's test fixtures to the plain file field of the admission form,
     * which visitors use instead of the file picker.
     *
     * @Given /^I attach the admission fixture "(?P<filename_string>(?:[^"]|\\")*)"$/
     * @param string $filename The file in tests/fixtures.
     */
    public function i_attach_the_admission_fixture(string $filename): void {
        $path = realpath(__DIR__ . '/../fixtures/' . basename($filename));
        if (!$path) {
            throw new \Behat\Mink\Exception\ExpectationException('No fixture called ' . $filename, $this->getSession());
        }
        $this->getSession()->getPage()->attachFileToField('certificate', $path);
    }
}
