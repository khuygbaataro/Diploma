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

use core\output\html_writer;

/**
 * Shows a question draft to the teacher who reviews it.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_view {
    /**
     * The draft as HTML: the question, the answers with the correct ones marked, the explanation.
     *
     * @param \stdClass $draft The draft.
     * @return string
     */
    public static function render(\stdClass $draft): string {
        $answers = json_decode($draft->answers, true) ?: [];
        $html = html_writer::div(nl2br(s($draft->questiontext)), 'fw-bold mb-2');

        $items = [];
        foreach ($answers as $answer) {
            if ($draft->qtype === question_drafts::MATCH) {
                $items[] = s($answer['left'] ?? '') . ' → ' . s($answer['right'] ?? '');
                continue;
            }
            $mark = !empty($answer['correct']) ? '✔ ' : '✘ ';
            $item = html_writer::span($mark . s($answer['text'] ?? ''), !empty($answer['correct']) ? 'text-success' : '');
            if (trim((string) ($answer['feedback'] ?? '')) !== '') {
                $item .= html_writer::div(s($answer['feedback']), 'small text-muted');
            }
            $items[] = $item;
        }
        $html .= html_writer::alist($items, ['class' => 'mb-2']);

        if (trim((string) $draft->explanation) !== '') {
            $html .= html_writer::div(
                html_writer::tag('strong', get_string('questions_explanation', 'local_darimaa') . ': ') . s($draft->explanation),
                'small mb-1'
            );
        }
        $problem = question_drafts::check($draft->qtype, $draft->questiontext, $answers);
        if ($problem !== null) {
            $html .= html_writer::div(get_string($problem, 'local_darimaa'), 'alert alert-warning p-1 small mb-0');
        }
        return $html;
    }

    /**
     * The status of a draft, as a badge.
     *
     * @param string $status The status.
     * @return string
     */
    public static function status_badge(string $status): string {
        $classes = [
            question_drafts::STATUS_DRAFT => 'bg-secondary',
            question_drafts::STATUS_APPROVED => 'bg-success',
            question_drafts::STATUS_REJECTED => 'bg-danger',
            question_drafts::STATUS_IMPORTED => 'bg-primary',
        ];
        return html_writer::span(
            get_string('questions_status_' . $status, 'local_darimaa'),
            'badge ' . ($classes[$status] ?? 'bg-secondary')
        );
    }
}
