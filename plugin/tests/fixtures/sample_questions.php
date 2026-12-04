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

namespace local_darimaa\tests;

/**
 * An invented AI reply with one question of each type and their twins, in Mongolian.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sample_questions {
    /**
     * A reply of the AI with one question of each type, each with its twin.
     *
     * @return string
     */
    public static function json(): string {
        $mc = static fn(string $question, string $right, array $wrong): array => [
            'type' => \local_darimaa\local\question_drafts::MULTICHOICE_ONE,
            'question' => $question,
            'answers' => array_merge(
                [['text' => $right, 'correct' => true, 'feedback' => 'Зөв.']],
                array_map(static fn(string $text): array => ['text' => $text, 'correct' => false, 'feedback' => 'Буруу.'], $wrong)
            ),
            'pairs' => [],
            'explanation' => 'Митохондри эрчим хүч үүсгэдэг.',
        ];
        $many = static fn(string $question): array => [
            'type' => \local_darimaa\local\question_drafts::MULTICHOICE_MANY,
            'question' => $question,
            'answers' => [
                ['text' => 'Цөм', 'correct' => true, 'feedback' => 'Эсийн хэсэг.'],
                ['text' => 'Мембран', 'correct' => true, 'feedback' => 'Эсийн хэсэг.'],
                ['text' => 'Яс', 'correct' => false, 'feedback' => 'Эрхтэн.'],
                ['text' => 'Цус', 'correct' => false, 'feedback' => 'Эд.'],
            ],
            'pairs' => [],
            'explanation' => 'Цөм, мембран бол эсийн хэсэг.',
        ];
        $match = static fn(string $question): array => [
            'type' => \local_darimaa\local\question_drafts::MATCH,
            'question' => $question,
            'answers' => [],
            'pairs' => [
                ['left' => 'Митохондри', 'right' => 'Эрчим хүч'],
                ['left' => 'Цөм', 'right' => 'Удамшлын мэдээлэл'],
                ['left' => 'Мембран', 'right' => 'Хамгаалалт'],
            ],
            'explanation' => 'Эсийн хэсэг бүр үүрэгтэй.',
        ];
        $short = static fn(string $question): array => [
            'type' => \local_darimaa\local\question_drafts::SHORTANSWER,
            'question' => $question,
            'answers' => [['text' => 'Эс', 'correct' => true, 'feedback' => '']],
            'pairs' => [],
            'explanation' => 'Эс бол хамгийн жижиг нэгж.',
        ];
        $questions = [
            ['section' => 'Slide 2', 'excerpt' => 'Митохондри эсэд эрчим хүч үүсгэнэ.']
                + $mc('Эсэд эрчим хүч юу үүсгэдэг вэ?', 'Митохондри', ['Цөм', 'Мембран', 'Рибосом'])
                + ['twin' => $mc('Аль эрхтэнцэр эрчим хүч гаргадаг вэ?', 'Митохондри', ['Вакуоль', 'Цөм', 'Хлоропласт'])],
            ['section' => 'Slide 1', 'excerpt' => 'Эс бол амьд биеийн хамгийн жижиг нэгж.']
                + $many('Аль нь эсийн хэсэг вэ?') + ['twin' => $many('Эсэд юу байдаг вэ?')],
            ['section' => 'Slide 2', 'excerpt' => 'Митохондри эсэд эрчим хүч үүсгэнэ.']
                + $match('Хэсгийг үүрэгтэй нь тааруул.') + ['twin' => $match('Эсийн хэсэг ба үүрэг.')],
            ['section' => 'Slide 1', 'excerpt' => 'Эс бол амьд биеийн хамгийн жижиг нэгж.']
                + $short('Амьд биеийн хамгийн жижиг нэгж юу вэ?') + ['twin' => $short('Бие юунаас тогтдог вэ?')],
        ];
        return json_encode(['questions' => $questions], JSON_UNESCAPED_UNICODE);
    }

    /**
     * The same reply wrapped in a Markdown code fence, as AI models often send it.
     *
     * @return string
     */
    public static function reply(): string {
        $fence = str_repeat(chr(96), 3);
        return $fence . "json\n" . self::json() . "\n" . $fence;
    }
}
