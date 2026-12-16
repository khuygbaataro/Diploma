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
 * Captions as WebVTT text, the format browsers and video players read.
 *
 * A caption (cue) is an array with s (start, milliseconds), e (end, milliseconds) and t (the text).
 * Teachers edit captions as WebVTT text without its header: a time line such as
 * "00:01:02.500 --> 00:01:05.000", the text on the next lines, and an empty line between captions.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class webvtt {
    /** @var int The most captions one video may have: about one every second for five hours. */
    public const MAX_CUES = 20000;

    /** @var int The most characters of one caption. */
    public const MAX_TEXT = 500;

    /** @var string A time such as 01:02:03.456 or 02:03.456, with a point or a comma. */
    private const TIME = '(?:(\d{1,3}):)?(\d{1,2}):(\d{1,2})[.,](\d{1,3})';

    /**
     * Writes a time in milliseconds as HH:MM:SS.mmm.
     *
     * @param int $ms The time in milliseconds.
     * @return string
     */
    public static function format_time(int $ms): string {
        $ms = max(0, $ms);
        return sprintf(
            '%02d:%02d:%02d.%03d',
            intdiv($ms, 3600000),
            intdiv($ms, 60000) % 60,
            intdiv($ms, 1000) % 60,
            $ms % 1000
        );
    }

    /**
     * Writes captions as the text a teacher edits: WebVTT without its header.
     *
     * @param array[] $cues The captions.
     * @return string
     */
    public static function to_text(array $cues): string {
        $blocks = [];
        foreach ($cues as $cue) {
            $blocks[] = self::format_time((int) $cue['s']) . ' --> ' . self::format_time((int) $cue['e']) . "\n" . $cue['t'];
        }
        return implode("\n\n", $blocks);
    }

    /**
     * Writes captions as a WebVTT file. The characters that WebVTT reads as markup are escaped.
     *
     * @param array[] $cues The captions.
     * @return string
     */
    public static function to_vtt(array $cues): string {
        $escaped = [];
        foreach ($cues as $cue) {
            $cue['t'] = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $cue['t']);
            $escaped[] = $cue;
        }
        return "WEBVTT\n\n" . self::to_text($escaped) . "\n";
    }

    /**
     * Reads the captions a teacher edited, or a WebVTT file.
     *
     * Each caption needs a time line and some text. A number or name line before the time line and
     * the WEBVTT header are allowed and dropped.
     *
     * @param string $text The text.
     * @return array The captions as 'cues' (sorted by start) and the line numbers with mistakes as 'errors'.
     */
    public static function parse(string $text): array {
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $cues = [];
        $errors = [];
        $block = [];
        $blockstart = 0;
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                self::read_block($block, $blockstart, $cues, $errors);
                $block = [];
                continue;
            }
            if (!$block) {
                $blockstart = $index + 1;
            }
            $block[] = $line;
        }
        self::read_block($block, $blockstart, $cues, $errors);

        if (count($cues) > self::MAX_CUES) {
            $errors[] = 0;
            $cues = array_slice($cues, 0, self::MAX_CUES);
        }
        usort($cues, fn(array $a, array $b): int => [$a['s'], $a['e']] <=> [$b['s'], $b['e']]);
        return ['cues' => $cues, 'errors' => $errors];
    }

    /**
     * Checks captions that came as JSON from the assistant server, with times in seconds.
     *
     * @param mixed $items The decoded JSON: a list of objects with start, end and text.
     * @return array[]|null The captions, or null when the list is not valid.
     */
    public static function from_seconds($items): ?array {
        if (!is_array($items) || count($items) > self::MAX_CUES) {
            return null;
        }
        $cues = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['start'], $item['end'], $item['text'])) {
                return null;
            }
            if (!is_numeric($item['start']) || !is_numeric($item['end']) || !is_string($item['text'])) {
                return null;
            }
            $start = (int) round($item['start'] * 1000);
            $end = (int) round($item['end'] * 1000);
            $text = self::clean_text($item['text']);
            if ($start < 0 || $end <= $start) {
                return null;
            }
            if ($text !== '') {
                $cues[] = ['s' => $start, 'e' => $end, 't' => $text];
            }
        }
        usort($cues, fn(array $a, array $b): int => [$a['s'], $a['e']] <=> [$b['s'], $b['e']]);
        return $cues;
    }

    /**
     * Reads one caption block and adds it, or the line number of its mistake.
     *
     * @param string[] $block The lines of the block.
     * @param int $start The line number of the first line.
     * @param array[] $cues The captions read so far.
     * @param int[] $errors The line numbers with mistakes so far.
     */
    private static function read_block(array $block, int $start, array &$cues, array &$errors): void {
        if (!$block) {
            return;
        }
        if (!$cues && !$errors && preg_match('/^\x{FEFF}?WEBVTT(\s|$)/u', $block[0])) {
            return;
        }
        $timeline = 0;
        if (!self::read_times($block[0]) && isset($block[1]) && self::read_times($block[1])) {
            // A cue number or name before the time line.
            $timeline = 1;
        }
        $times = self::read_times($block[$timeline]);
        $text = self::clean_text(implode("\n", array_slice($block, $timeline + 1)));
        if (!$times || $times[1] <= $times[0] || $text === '' || \core_text::strlen($text) > self::MAX_TEXT) {
            $errors[] = $start + $timeline;
            return;
        }
        $cues[] = ['s' => $times[0], 'e' => $times[1], 't' => $text];
    }

    /**
     * Reads a time line such as "00:01:02.500 --> 00:01:05.000".
     *
     * @param string $line The line.
     * @return int[]|null Start and end in milliseconds, or null when it is not a time line.
     */
    private static function read_times(string $line): ?array {
        if (!preg_match('/^\s*' . self::TIME . '\s*-->\s*' . self::TIME . '(\s.*)?$/', $line, $m)) {
            return null;
        }
        return [self::to_ms($m[1], $m[2], $m[3], $m[4]), self::to_ms($m[5], $m[6], $m[7], $m[8])];
    }

    /**
     * Turns the parts of a time into milliseconds.
     *
     * @param string $hours The hours, may be empty.
     * @param string $minutes The minutes.
     * @param string $seconds The seconds.
     * @param string $fraction The fraction of a second, one to three digits.
     * @return int
     */
    private static function to_ms(string $hours, string $minutes, string $seconds, string $fraction): int {
        return ((int) $hours * 3600 + (int) $minutes * 60 + (int) $seconds) * 1000 + (int) str_pad($fraction, 3, '0');
    }

    /**
     * Tidies the text of a caption: no markup, no empty lines, no extra spaces.
     *
     * @param string $text The text.
     * @return string
     */
    private static function clean_text(string $text): string {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_filter(array_map(
            fn(string $line): string => trim(preg_replace('/[ \t]+/u', ' ', $line)),
            preg_split('/\r\n|\r|\n/', $text)
        ), fn(string $line): bool => $line !== '');
        return implode("\n", $lines);
    }
}
