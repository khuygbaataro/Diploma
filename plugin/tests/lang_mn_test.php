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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Checks that the Mongolian strings of the admission and the captions follow the English ones.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class lang_mn_test extends \basic_testcase {
    /** @var string[] The English strings that must have a Mongolian translation: the admission. */
    private const TRANSLATED = [
        '/^admission/',
        '/^applicant/',
        '/^majors?(_|$)/',
        '/^privacy:admissions$/',
        '/^privacy:metadata:(applicant|appnote|appscore|corefiles)/',
        '/^cachedef_applyrate$/',
        '/^darimaa:manageadmissions$/',
        '/^eventapplicant/',
        '/^emailtemplate/',
        '/^sis_/',
        '/^darimaa:syncsis$/',
        '/^eventsissynced$/',
        '/^captions/',
        '/^darimaa:managecaptions$/',
        '/^privacy:captions/',
        '/^privacy:metadata:(caption|access|transcription)/',
    ];

    /**
     * Reads a language file of the plugin.
     *
     * @param string $lang The language.
     * @return string[] Strings keyed by identifier, in the order of the file.
     */
    private function read(string $lang): array {
        $string = [];
        include(__DIR__ . '/../lang/' . $lang . '/local_darimaa.php');
        return $string;
    }

    /**
     * Returns the placeholders of a string, such as {$a} or {$a->from}.
     *
     * @param string $text The string.
     * @return string[] Sorted.
     */
    private function placeholders(string $text): array {
        preg_match_all('/\{\$a(->\w+)?\}/', $text, $matches);
        $found = array_unique($matches[0]);
        sort($found);
        return $found;
    }

    /**
     * Every admission string is translated, with the same placeholders, and nothing else is in the file.
     */
    public function test_admission_strings_are_translated(): void {
        $english = $this->read('en');
        $mongolian = $this->read('mn');

        $keys = array_keys($mongolian);
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $keys, 'The Mongolian strings are in the order of their identifiers.');

        foreach ($english as $key => $text) {
            $needed = false;
            foreach (self::TRANSLATED as $pattern) {
                $needed = $needed || preg_match($pattern, $key);
            }
            if ($needed) {
                $this->assertArrayHasKey($key, $mongolian, 'Not translated: ' . $key);
            }
        }
        foreach ($mongolian as $key => $text) {
            $this->assertArrayHasKey($key, $english, 'Not an English string: ' . $key);
            $this->assertNotSame('', trim($text), $key);
            $this->assertNotSame($english[$key], $text, 'Not translated: ' . $key);
            $this->assertSame($this->placeholders($english[$key]), $this->placeholders($text), $key);
        }
    }
}
