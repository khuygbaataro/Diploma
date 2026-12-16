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
 * Tests for reading and writing captions as WebVTT.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(webvtt::class)]
final class webvtt_test extends \basic_testcase {
    /**
     * Times are written with hours, minutes, seconds and milliseconds.
     */
    public function test_format_time(): void {
        $this->assertSame('00:00:00.000', webvtt::format_time(0));
        $this->assertSame('00:01:02.500', webvtt::format_time(62500));
        $this->assertSame('01:00:00.007', webvtt::format_time(3600007));
        $this->assertSame('00:00:00.000', webvtt::format_time(-5));
    }

    /**
     * What a teacher edits is read back to the same captions.
     */
    public function test_text_round_trip(): void {
        $cues = [
            ['s' => 0, 'e' => 2500, 't' => 'Сайн байна уу, оюутнууд аа.'],
            ['s' => 2500, 'e' => 6000, 't' => "Өнөөдөр бид\nмэдээллийн сангийн тухай ярина."],
        ];
        $text = webvtt::to_text($cues);
        $this->assertSame(
            "00:00:00.000 --> 00:00:02.500\nСайн байна уу, оюутнууд аа.\n\n" .
            "00:00:02.500 --> 00:00:06.000\nӨнөөдөр бид\nмэдээллийн сангийн тухай ярина.",
            $text
        );
        $this->assertSame(['cues' => $cues, 'errors' => []], webvtt::parse($text));
    }

    /**
     * A WebVTT file is read: its header, cue names, short times, commas and cue settings are allowed.
     */
    public function test_parse_file(): void {
        $file = "\u{FEFF}WEBVTT\r\n\r\n1\r\n00:05.250 --> 00:07,000 align:center\r\n<b>Second</b>  caption\r\n\r\n" .
            "intro\n00:00:01.000 --> 00:00:03.000\nFirst &amp; one\n";
        $parsed = webvtt::parse($file);
        $this->assertSame([], $parsed['errors']);
        $this->assertSame([
            ['s' => 1000, 'e' => 3000, 't' => 'First & one'],
            ['s' => 5250, 'e' => 7000, 't' => 'Second caption'],
        ], $parsed['cues']);
    }

    /**
     * Mistakes are reported with the number of the time line, or of the first line of the caption.
     */
    public function test_parse_errors(): void {
        $text = "00:00:01.000 --> 00:00:02.000\nGood\n\n" .
            "00:00:05.000 --> 00:00:04.000\nEnds before it starts\n\n" .
            "no time line\n\n" .
            "00:00:06.000 --> 00:00:07.000\n\n" .
            "00:00:08.000 --> 00:00:09.000\n" . str_repeat('я', webvtt::MAX_TEXT + 1);
        $parsed = webvtt::parse($text);
        $this->assertSame([4, 7, 9, 11], $parsed['errors']);
        $this->assertCount(1, $parsed['cues']);
    }

    /**
     * A WebVTT file escapes the characters WebVTT reads as markup.
     */
    public function test_to_vtt(): void {
        $vtt = webvtt::to_vtt([['s' => 0, 'e' => 1000, 't' => 'a < b & c > d']]);
        $this->assertSame("WEBVTT\n\n00:00:00.000 --> 00:00:01.000\na &lt; b &amp; c &gt; d\n", $vtt);
        $this->assertSame('a < b & c > d', webvtt::parse($vtt)['cues'][0]['t']);
    }

    /**
     * Captions from the assistant server are checked: times in seconds, an end after the start, text.
     */
    public function test_from_seconds(): void {
        $this->assertSame(
            [['s' => 0, 'e' => 1500, 't' => 'Нэг'], ['s' => 1500, 'e' => 3250, 't' => 'Хоёр гурав']],
            webvtt::from_seconds([
                ['start' => 1.5, 'end' => 3.25, 'text' => ' Хоёр   гурав '],
                ['start' => 0, 'end' => 1.5, 'text' => 'Нэг'],
                ['start' => 4, 'end' => 5, 'text' => '   '],
            ])
        );
        $this->assertSame([], webvtt::from_seconds([]));
        $this->assertNull(webvtt::from_seconds(null));
        $this->assertNull(webvtt::from_seconds('text'));
        $this->assertNull(webvtt::from_seconds([['start' => 2, 'end' => 1, 'text' => 'x']]));
        $this->assertNull(webvtt::from_seconds([['start' => -1, 'end' => 1, 'text' => 'x']]));
        $this->assertNull(webvtt::from_seconds([['start' => 'a', 'end' => 1, 'text' => 'x']]));
        $this->assertNull(webvtt::from_seconds([['start' => 0, 'end' => 1]]));
        $this->assertNull(webvtt::from_seconds([['start' => 0, 'end' => 1, 'text' => ['x']]]));
    }
}
