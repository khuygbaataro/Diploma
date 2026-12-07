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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the settings of the admission.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(admissions::class)]
final class admissions_test extends \advanced_testcase {
    /**
     * Without settings the admission is closed, for this year, with 5 MB attachments and the default consent.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        foreach (['admissionsopen', 'admissionyear', 'admissionintro', 'admissionconsent', 'admissionmaxmb'] as $name) {
            unset_config($name, 'local_darimaa');
        }

        $this->assertFalse(admissions::is_open());
        $this->assertSame((int) date('Y'), admissions::year());
        $this->assertSame(5 * 1024 * 1024, admissions::max_bytes());
        $this->assertSame('', admissions::intro());
        $this->assertSame(get_string('admissionconsent_default', 'local_darimaa'), admissions::consent());
    }

    /**
     * The settings are used, and nonsense falls back to the defaults.
     */
    public function test_settings(): void {
        $this->resetAfterTest();
        set_config('admissionsopen', 1, 'local_darimaa');
        set_config('admissionyear', 2026, 'local_darimaa');
        set_config('admissionintro', '<p>Welcome to the admission.</p>', 'local_darimaa');
        set_config('admissionconsent', 'I agree that the school keeps my answers.', 'local_darimaa');
        set_config('admissionmaxmb', 2, 'local_darimaa');

        $this->assertTrue(admissions::is_open());
        $this->assertSame(2026, admissions::year());
        $this->assertStringContainsString('Welcome to the admission.', admissions::intro());
        $this->assertSame('I agree that the school keeps my answers.', admissions::consent());
        $this->assertSame(2 * 1024 * 1024, admissions::max_bytes());

        set_config('admissionyear', 26, 'local_darimaa');
        set_config('admissionmaxmb', 0, 'local_darimaa');
        set_config('admissionintro', '<p> </p>', 'local_darimaa');
        $this->assertSame((int) date('Y'), admissions::year());
        $this->assertSame(5 * 1024 * 1024, admissions::max_bytes());
        $this->assertSame('', admissions::intro());
    }
}
