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
 * Question drafts: the four types, their checks, and changes the teacher makes while reviewing.
 *
 * A draft keeps its answers as JSON. For short answer and multiple choice: a list of
 * {text, correct, feedback}. For matching: a list of {left, right}.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_drafts {
    /** @var string Short answer: the student types a word or two. */
    public const SHORTANSWER = 'shortanswer';

    /** @var string Multiple choice with one correct answer. */
    public const MULTICHOICE_ONE = 'multichoice_one';

    /** @var string Multiple choice with several correct answers. */
    public const MULTICHOICE_MANY = 'multichoice_many';

    /** @var string Matching: each item on the left goes with one on the right. */
    public const MATCH = 'match';

    /** @var string[] All types, in the order they are offered. */
    public const TYPES = [self::SHORTANSWER, self::MULTICHOICE_ONE, self::MULTICHOICE_MANY, self::MATCH];

    /** @var string A draft waiting for review. */
    public const STATUS_DRAFT = 'draft';

    /** @var string Approved by the teacher, not yet in the question bank. */
    public const STATUS_APPROVED = 'approved';

    /** @var string Rejected by the teacher. */
    public const STATUS_REJECTED = 'rejected';

    /** @var string In the question bank. */
    public const STATUS_IMPORTED = 'imported';

    /** @var int Most correct answers of a multiple choice question with several answers. */
    public const MAX_CORRECT = 5;

    /**
     * Checks a draft before it is saved or approved.
     *
     * @param string $qtype The type.
     * @param string $questiontext The question.
     * @param array $answers The answers or pairs, as kept in the draft.
     * @return string|null A language string id in local_darimaa that says what is wrong, or null.
     */
    public static function check(string $qtype, string $questiontext, array $answers): ?string {
        if (!in_array($qtype, self::TYPES, true)) {
            return 'draft_error_type';
        }
        if (trim($questiontext) === '') {
            return 'draft_error_question';
        }

        if ($qtype === self::MATCH) {
            $pairs = array_filter($answers, static fn($pair): bool => is_array($pair)
                && trim((string) ($pair['left'] ?? '')) !== '' && trim((string) ($pair['right'] ?? '')) !== '');
            // Moodle needs at least two questions and three answers; three full pairs give both.
            return count($pairs) < 3 || count($pairs) !== count($answers) ? 'draft_error_pairs' : null;
        }

        foreach ($answers as $answer) {
            if (!is_array($answer) || trim((string) ($answer['text'] ?? '')) === '') {
                return 'draft_error_emptyanswer';
            }
        }
        $correct = count(array_filter($answers, static fn(array $answer): bool => !empty($answer['correct'])));
        $wrong = count($answers) - $correct;

        return match ($qtype) {
            self::SHORTANSWER => $correct < 1 || $wrong > 0 ? 'draft_error_shortanswer' : null,
            self::MULTICHOICE_ONE => $correct !== 1 || $wrong < 1 ? 'draft_error_one' : null,
            self::MULTICHOICE_MANY => $correct < 2 || $correct > self::MAX_CORRECT || $wrong < 1 ? 'draft_error_many' : null,
        };
    }

    /**
     * Turns one question of the AI's reply into draft fields, or null when it does not pass the checks.
     *
     * @param mixed $item The question from the decoded JSON.
     * @param string[] $types The types the teacher asked for.
     * @return array|null With qtype, questiontext, answers, explanation.
     */
    public static function from_ai($item, array $types): ?array {
        if (!is_array($item)) {
            return null;
        }
        $qtype = (string) ($item['type'] ?? '');
        if (!in_array($qtype, $types, true)) {
            return null;
        }
        $answers = [];
        if ($qtype === self::MATCH) {
            foreach ((array) ($item['pairs'] ?? []) as $pair) {
                $answers[] = [
                    'left' => self::clean($pair['left'] ?? ''),
                    'right' => self::clean($pair['right'] ?? ''),
                ];
            }
        } else {
            foreach ((array) ($item['answers'] ?? []) as $answer) {
                $answers[] = [
                    'text' => self::clean($answer['text'] ?? ''),
                    'correct' => !empty($answer['correct']),
                    'feedback' => self::clean($answer['feedback'] ?? ''),
                ];
            }
        }
        $draft = [
            'qtype' => $qtype,
            'questiontext' => self::clean($item['question'] ?? ''),
            'answers' => $answers,
            'explanation' => self::clean($item['explanation'] ?? ''),
        ];
        return self::check($draft['qtype'], $draft['questiontext'], $draft['answers']) === null ? $draft : null;
    }

    /**
     * A plain text value from the AI's reply, trimmed. Anything else becomes empty text.
     *
     * @param mixed $value The value.
     * @return string
     */
    public static function clean($value): string {
        return is_scalar($value) ? trim(clean_param((string) $value, PARAM_TEXT)) : '';
    }

    /**
     * The name of a type, for the teacher.
     *
     * @param string $qtype The type.
     * @return string
     */
    public static function type_name(string $qtype): string {
        return get_string('qtype_' . $qtype, 'local_darimaa');
    }
}
