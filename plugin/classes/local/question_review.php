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
 * The teacher's review of question drafts: approve or reject a question together with its twin,
 * and edit a draft. A question is approved only when both drafts pass the checks.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_review {
    /**
     * Approves or rejects a question and its twin.
     *
     * @param \stdClass $batch The batch.
     * @param int $draftid The question (not the twin).
     * @param bool $approve Approve, or reject.
     * @return string|null A language string id in local_darimaa that says why it could not be approved, or null.
     */
    public static function set_pair(\stdClass $batch, int $draftid, bool $approve): ?string {
        global $DB;

        $draft = $DB->get_record('local_darimaa_qdraft', ['id' => $draftid, 'batchid' => $batch->id, 'twinof' => null]);
        if (!$draft || $draft->status === question_drafts::STATUS_IMPORTED) {
            return 'questions_error_gone';
        }
        $twin = $DB->get_record('local_darimaa_qdraft', ['twinof' => $draft->id, 'batchid' => $batch->id]);
        if ($approve) {
            foreach ([$draft, $twin] as $one) {
                if (!$one) {
                    return 'questions_error_notwin';
                }
                $problem = question_drafts::check($one->qtype, $one->questiontext, json_decode($one->answers, true) ?: []);
                if ($problem !== null) {
                    return $problem;
                }
            }
        }
        $status = $approve ? question_drafts::STATUS_APPROVED : question_drafts::STATUS_REJECTED;
        foreach ([$draft, $twin] as $one) {
            if ($one) {
                $DB->update_record('local_darimaa_qdraft', (object) [
                    'id' => $one->id,
                    'status' => $status,
                    'timemodified' => time(),
                ]);
            }
        }
        return null;
    }

    /**
     * Approves every question that waits for review and passes the checks.
     *
     * @param \stdClass $batch The batch.
     * @return int[] The number approved, and the number left as drafts because they need changes.
     */
    public static function approve_all(\stdClass $batch): array {
        global $DB;

        $approved = 0;
        $skipped = 0;
        $drafts = $DB->get_records(
            'local_darimaa_qdraft',
            ['batchid' => $batch->id, 'twinof' => null, 'status' => question_drafts::STATUS_DRAFT],
            'sortorder, id',
            'id'
        );
        foreach ($drafts as $draft) {
            if (self::set_pair($batch, (int) $draft->id, true) === null) {
                $approved++;
            } else {
                $skipped++;
            }
        }
        return [$approved, $skipped];
    }

    /**
     * Saves the teacher's changes to a draft. The draft waits for review again.
     *
     * @param \stdClass $draft The draft.
     * @param \stdClass $data The data of draft_form.
     * @throws \core\exception\moodle_exception When the draft is already in the question bank or does not pass the checks.
     */
    public static function update(\stdClass $draft, \stdClass $data): void {
        global $DB;

        if ($draft->status === question_drafts::STATUS_IMPORTED) {
            throw new \core\exception\moodle_exception('questions_error_gone', 'local_darimaa');
        }
        $answers = \local_darimaa\form\draft_form::answers_from($data, $draft->qtype);
        $problem = question_drafts::check($draft->qtype, (string) $data->questiontext, $answers);
        if ($problem !== null) {
            throw new \core\exception\moodle_exception($problem, 'local_darimaa');
        }
        $DB->update_record('local_darimaa_qdraft', (object) [
            'id' => $draft->id,
            'questiontext' => trim((string) $data->questiontext),
            'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'explanation' => trim((string) $data->explanation),
            'excerpt' => trim((string) $data->excerpt),
            'sectionlabel' => \core_text::substr(trim((string) $data->sectionlabel), 0, 255),
            'status' => question_drafts::STATUS_DRAFT,
            'timemodified' => time(),
        ]);
        // The pair is reviewed together: an edited twin sends its question back to review too.
        $pairid = $draft->twinof ?: $draft->id;
        $DB->set_field_select(
            'local_darimaa_qdraft',
            'status',
            question_drafts::STATUS_DRAFT,
            '(id = :id OR twinof = :twinof) AND status = :approved',
            ['id' => $pairid, 'twinof' => $pairid, 'approved' => question_drafts::STATUS_APPROVED]
        );
    }
}
