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

use core_question\local\bank\question_bank_helper;
use core_question\local\bank\question_version_status;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Puts the approved question drafts of a batch into the course's question bank.
 *
 * Since Moodle 5.0 questions live in question banks that are course activities (mod_qbank), not
 * in the course itself; every course has one default bank. The lecture gets a category in it, and
 * each question gets its own small category inside, together with its twin. A quiz that takes one
 * random question from each small category, with "Allow redo within an attempt", then offers the
 * twin when a student tries again.
 *
 * Questions are saved through the question types' own save_question(), never with SQL.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_importer {
    /** @var string[] Fractions Moodle offers, by number of correct answers of a multiple choice question. */
    private const SHARES = [1 => '1.0', 2 => '0.5', 3 => '0.3333333', 4 => '0.25', 5 => '0.2'];

    /**
     * The context of the course's default question bank, made when the course has none yet.
     *
     * @param \stdClass $course The course.
     * @return \core\context\module
     */
    public static function get_bank_context(\stdClass $course): \core\context\module {
        $bank = question_bank_helper::get_default_open_instance_system_type($course, true);
        return \core\context\module::instance($bank->id);
    }

    /**
     * Imports the approved pairs of a batch that are not in the bank yet. A pair is imported only
     * when both the question and its twin are approved.
     *
     * The current user must be the teacher, with the right to add questions and categories to the bank.
     *
     * @param \stdClass $batch The batch.
     * @return int The number of questions imported.
     * @throws \core\exception\required_capability_exception When the teacher may not add questions.
     */
    public static function import(\stdClass $batch): int {
        global $DB;

        $course = get_course($batch->courseid);
        $bankcontext = self::get_bank_context($course);
        require_capability('moodle/question:add', $bankcontext);
        require_capability('moodle/question:managecategory', $bankcontext);

        $drafts = $DB->get_records('local_darimaa_qdraft', ['batchid' => $batch->id], 'sortorder, id');
        $twins = [];
        foreach ($drafts as $draft) {
            if ($draft->twinof) {
                $twins[$draft->twinof] = $draft;
            }
        }

        $imported = 0;
        $number = (int) $DB->count_records_select(
            'local_darimaa_qdraft',
            'batchid = :batchid AND twinof IS NULL AND status = :imported',
            ['batchid' => $batch->id, 'imported' => question_drafts::STATUS_IMPORTED]
        );
        foreach ($drafts as $draft) {
            $twin = $twins[$draft->id] ?? null;
            if (
                $draft->twinof || !$twin
                || $draft->status !== question_drafts::STATUS_APPROVED || $twin->status !== question_drafts::STATUS_APPROVED
            ) {
                continue;
            }
            $number++;
            $transaction = $DB->start_delegated_transaction();
            $lecturecategory = self::get_lecture_category($batch, $bankcontext);
            $pairname = sprintf('%02d. %s', $number, shorten_text($draft->questiontext, 60));
            $paircategory = self::add_category($lecturecategory, $bankcontext, $pairname, $draft->excerpt ?? '');
            foreach ([$draft, $twin] as $one) {
                $question = self::save($one, $paircategory);
                $DB->update_record('local_darimaa_qdraft', (object) [
                    'id' => $one->id,
                    'status' => question_drafts::STATUS_IMPORTED,
                    'questionid' => $question->id,
                    'timemodified' => time(),
                ]);
                $imported++;
            }
            $transaction->allow_commit();
        }
        return $imported;
    }

    /**
     * The category of the lecture, made the first time.
     *
     * @param \stdClass $batch The batch; its categoryid is set when the category is made.
     * @param \core\context\module $bankcontext The bank.
     * @return int The category id.
     */
    private static function get_lecture_category(\stdClass $batch, \core\context\module $bankcontext): int {
        global $DB;
        if ($batch->categoryid && $DB->record_exists('question_categories', ['id' => $batch->categoryid])) {
            return (int) $batch->categoryid;
        }
        $top = question_get_top_category($bankcontext->id, true);
        $name = shorten_text(get_string('questions_category', 'local_darimaa', $batch->lecture), 250);
        $batch->categoryid = self::add_category((int) $top->id, $bankcontext, $name, '');
        $DB->set_field('local_darimaa_qbatch', 'categoryid', $batch->categoryid, ['id' => $batch->id]);
        return (int) $batch->categoryid;
    }

    /**
     * Adds a question category through Moodle's category manager.
     *
     * @param int $parentid The parent category.
     * @param \core\context\module $bankcontext The bank.
     * @param string $name The name.
     * @param string $info The description, plain text.
     * @return int The new category id.
     */
    private static function add_category(int $parentid, \core\context\module $bankcontext, string $name, string $info): int {
        $manager = new \core_question\category_manager();
        return $manager->add_category($parentid . ',' . $bankcontext->id, $name, s($info), FORMAT_HTML);
    }

    /**
     * Saves one draft as a question in a category.
     *
     * @param \stdClass $draft The draft.
     * @param int $categoryid The category.
     * @return \stdClass The saved question.
     */
    public static function save(\stdClass $draft, int $categoryid): \stdClass {
        $form = self::form_data($draft);
        $form->category = $categoryid;

        $question = new \stdClass();
        $question->category = $categoryid;
        $question->qtype = $form->qtype;
        $question->idnumber = null;
        $question->status = question_version_status::QUESTION_STATUS_READY;

        return \question_bank::get_qtype($form->qtype)->save_question($question, $form);
    }

    /**
     * Builds the data the question type's edit form would give for a draft.
     *
     * @param \stdClass $draft The draft.
     * @return \stdClass
     */
    public static function form_data(\stdClass $draft): \stdClass {
        $answers = json_decode($draft->answers, true) ?: [];
        $html = static fn(string $text): array => ['text' => nl2br(s($text), false), 'format' => FORMAT_HTML];

        $feedback = '<p>' . nl2br(s((string) $draft->explanation), false) . '</p>';
        if (trim((string) $draft->excerpt) !== '') {
            $feedback .= '<p><em>' . s(get_string('questions_source', 'local_darimaa', (string) $draft->sectionlabel))
                . '</em><br>' . nl2br(s($draft->excerpt), false) . '</p>';
        }

        $form = new \stdClass();
        $form->name = shorten_text($draft->questiontext, 50);
        $form->questiontext = $html($draft->questiontext);
        $form->generalfeedback = ['text' => $feedback, 'format' => FORMAT_HTML];
        $form->defaultmark = 1;
        $form->penalty = 0.3333333;
        $form->status = question_version_status::QUESTION_STATUS_READY;
        $form->versionid = 0;
        $form->version = 1;
        $form->questionbankentryid = 0;
        $empty = ['text' => '', 'format' => FORMAT_HTML];

        switch ($draft->qtype) {
            case question_drafts::SHORTANSWER:
                $form->qtype = 'shortanswer';
                $form->usecase = 0;
                $form->answer = array_column($answers, 'text');
                $form->fraction = array_fill(0, count($answers), '1.0');
                $form->feedback = array_map(static fn(array $a): array => $html((string) ($a['feedback'] ?? '')), $answers);
                break;

            case question_drafts::MULTICHOICE_ONE:
            case question_drafts::MULTICHOICE_MANY:
                $single = $draft->qtype === question_drafts::MULTICHOICE_ONE;
                $correct = count(array_filter($answers, static fn(array $a): bool => !empty($a['correct'])));
                $share = self::SHARES[min($correct, question_drafts::MAX_CORRECT)] ?? '1.0';
                $form->qtype = 'multichoice';
                $form->single = $single ? 1 : 0;
                $form->shuffleanswers = 1;
                $form->answernumbering = 'abc';
                $form->showstandardinstruction = 0;
                $form->shownumcorrect = $single ? 0 : 1;
                $form->correctfeedback = $empty;
                $form->partiallycorrectfeedback = $empty;
                $form->incorrectfeedback = $empty;
                $form->answer = array_map(static fn(array $a): array => $html((string) $a['text']), $answers);
                $form->feedback = array_map(static fn(array $a): array => $html((string) ($a['feedback'] ?? '')), $answers);
                // With several answers, a wrong choice takes away as much as a right one gives, so
                // that ticking every answer never gives full marks.
                $form->fraction = array_map(
                    static fn(array $a): string => !empty($a['correct']) ? $share : ($single ? '0.0' : '-' . $share),
                    $answers
                );
                $form->noanswers = count($answers);
                break;

            case question_drafts::MATCH:
                $form->qtype = 'match';
                $form->shuffleanswers = 1;
                $form->shownumcorrect = 1;
                $form->correctfeedback = $empty;
                $form->partiallycorrectfeedback = $empty;
                $form->incorrectfeedback = $empty;
                $form->subquestions = array_map(static fn(array $p): array => $html((string) $p['left']), $answers);
                $form->subanswers = array_map(static fn(array $p): string => (string) $p['right'], $answers);
                $form->noanswers = count($answers);
                break;

            default:
                throw new \core\exception\coding_exception('Unknown question type: ' . $draft->qtype);
        }
        return $form;
    }
}
