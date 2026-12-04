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

use local_darimaa\tests\fake_ai_manager;
use local_darimaa\tests\sample_questions;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/fake_ai_manager.php');
require_once(__DIR__ . '/../fixtures/sample_questions.php');
require_once($CFG->dirroot . '/question/engine/lib.php');

/**
 * Tests for reviewing drafts and importing them into the course's question bank.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(question_importer::class)]
#[CoversClass(question_review::class)]
final class question_importer_test extends \advanced_testcase {
    /**
     * Makes a course, a teacher and a ready batch with one question of each type and their twins.
     *
     * @return array The course, the teacher and the batch.
     */
    private function ready_batch(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        \core_ai\manager::user_policy_accepted((int) $teacher->id, \core\context\course::instance($course->id)->id);
        \core\di::set(\core_ai\manager::class, new fake_ai_manager([sample_questions::reply()]));

        $sections = [['label' => 'Slide 1', 'text' => 'Эс бол амьд биеийн хамгийн жижиг нэгж.', 'notes' => '']];
        $batchid = question_generator::queue($course, $teacher, 'Лекц 3', $sections, 4, question_drafts::TYPES);
        question_generator::run($batchid);
        return [$course, $teacher, $DB->get_record('local_darimaa_qbatch', ['id' => $batchid])];
    }

    /**
     * The question ids of the drafts of a batch, by type, the question before its twin.
     *
     * @param \stdClass $batch The batch.
     * @return array[] Question ids keyed by draft type.
     */
    private function imported(\stdClass $batch): array {
        global $DB;
        $ids = [];
        foreach ($DB->get_records('local_darimaa_qdraft', ['batchid' => $batch->id], 'sortorder') as $draft) {
            if ($draft->questionid) {
                $ids[$draft->qtype][] = (int) $draft->questionid;
            }
        }
        return $ids;
    }

    /**
     * Approved pairs go into the course's question bank, each pair in its own category under the lecture's.
     */
    public function test_import_puts_each_pair_in_its_own_category(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $batch] = $this->ready_batch();
        $this->setUser($teacher);

        $originals = $DB->get_records('local_darimaa_qdraft', ['batchid' => $batch->id, 'twinof' => null], 'sortorder');
        $match = array_values(array_filter($originals, static fn($d): bool => $d->qtype === question_drafts::MATCH))[0];
        $this->assertNull(question_review::set_pair($batch, (int) $match->id, false));
        $this->assertSame([3, 0], question_review::approve_all($batch));

        $this->assertSame(6, question_importer::import($batch));
        $batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batch->id]);

        // The lecture's category is in the course's default question bank.
        $bankcontext = question_importer::get_bank_context($course);
        $lecture = $DB->get_record('question_categories', ['id' => $batch->categoryid], '*', MUST_EXIST);
        $this->assertSame((int) $bankcontext->id, (int) $lecture->contextid);
        $this->assertSame('AI questions: Лекц 3', $lecture->name);
        $this->assertEquals(question_get_top_category($bankcontext->id)->id, $lecture->parent);

        // Each question and its twin share a category of their own, so a redo in a quiz offers the twin.
        $ids = $this->imported($batch);
        $this->assertArrayNotHasKey(question_drafts::MATCH, $ids);
        foreach ($ids as $pair) {
            $this->assertCount(2, $pair);
            $categories = [];
            foreach ($pair as $questionid) {
                $categories[] = (int) $DB->get_field_sql(
                    'SELECT qbe.questioncategoryid
                       FROM {question_bank_entries} qbe
                       JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                      WHERE qv.questionid = :id',
                    ['id' => $questionid]
                );
            }
            $this->assertSame($categories[0], $categories[1]);
            $this->assertEquals($lecture->id, $DB->get_field('question_categories', 'parent', ['id' => $categories[0]]));
        }

        // The rejected pair stays out; importing again adds nothing.
        $this->assertSame(0, question_importer::import($batch));
        $this->assertSame(
            3,
            $DB->count_records('question_categories', ['parent' => $lecture->id])
        );
    }

    /**
     * Imported questions of all four types work in the question engine: the right answer gets full
     * marks and a wrong one less.
     */
    public function test_imported_questions_work_in_the_question_engine(): void {
        $this->resetAfterTest();
        [$course, $teacher, $batch] = $this->ready_batch();
        $this->setUser($teacher);
        question_review::approve_all($batch);
        question_importer::import($batch);

        $context = \core\context\course::instance($course->id);
        foreach ($this->imported($batch) as $qtype => $questionids) {
            foreach ($questionids as $questionid) {
                $this->assertEquals(1, $this->grade($questionid, true, $context), "$qtype $questionid right");
                $this->assertLessThan(1, $this->grade($questionid, false, $context), "$qtype $questionid wrong");
            }
        }

        // The explanation and the lecture excerpt are in the general feedback.
        $question = \question_bank::load_question($this->imported($batch)[question_drafts::SHORTANSWER][0]);
        $this->assertStringContainsString('Эс бол хамгийн жижиг нэгж.', $question->generalfeedback);
        $this->assertStringContainsString('From the lecture (Slide 1)', $question->generalfeedback);
    }

    /**
     * Answers a question in a fresh question usage and returns the mark.
     *
     * @param int $questionid The question.
     * @param bool $right Give the right answer, or a wrong one.
     * @param \context $context A context for the usage.
     * @return float The fraction.
     */
    private function grade(int $questionid, bool $right, \context $context): float {
        $quba = \question_engine::make_questions_usage_by_activity('local_darimaa', $context);
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question(\question_bank::load_question($questionid), 1);
        $quba->start_all_questions();
        // The answers are shuffled when the attempt starts: the responses are for this attempt.
        $question = $quba->get_question($slot);
        $response = $question->get_correct_response();
        if (!$right) {
            $response = $this->wrong_response($question, $response);
        }
        $quba->process_action($slot, $response);
        $quba->finish_all_questions();
        return (float) $quba->get_question_fraction($slot);
    }

    /**
     * A wrong response to a question.
     *
     * @param \question_definition $question The question, after the attempt started.
     * @param array $correct Its correct response.
     * @return array
     */
    private function wrong_response(\question_definition $question, array $correct): array {
        if ($question instanceof \qtype_shortanswer_question) {
            return ['answer' => 'Буруу хариулт'];
        }
        if ($question instanceof \qtype_multichoice_single_question) {
            return ['answer' => ((int) $correct['answer'] + 1) % count($question->answers)];
        }
        if ($question instanceof \qtype_multichoice_multi_question) {
            // Ticking every answer: the wrong ones take marks away.
            $response = [];
            for ($i = 0; $i < count($question->answers); $i++) {
                $response['choice' . $i] = 1;
            }
            return $response;
        }
        // Matching: swap the answers of the first two items.
        $keys = array_keys($correct);
        [$correct[$keys[0]], $correct[$keys[1]]] = [$correct[$keys[1]], $correct[$keys[0]]];
        return $correct;
    }

    /**
     * Only users who may add questions to the bank can import.
     */
    public function test_import_needs_the_right_to_add_questions(): void {
        $this->resetAfterTest();
        [$course, , $batch] = $this->ready_batch();
        question_review::approve_all($batch);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->expectException(\core\exception\required_capability_exception::class);
        question_importer::import($batch);
    }

    /**
     * Editing a draft checks it and sends its pair back to review; an invalid change is refused.
     */
    public function test_editing_a_draft(): void {
        global $DB;
        $this->resetAfterTest();
        [, , $batch] = $this->ready_batch();
        question_review::approve_all($batch);
        $twin = $DB->get_record_select(
            'local_darimaa_qdraft',
            'batchid = :b AND twinof IS NOT NULL AND qtype = :t',
            ['b' => $batch->id, 't' => question_drafts::MULTICHOICE_ONE]
        );

        $data = (object) [
            'questiontext' => 'Шинэ асуулт?',
            'answer' => ['Митохондри', 'Цөм', ''],
            'correct' => [1, 0, 0],
            'feedback' => ['Зөв', 'Буруу', ''],
            'explanation' => 'Тайлбар',
            'excerpt' => 'Хэсэг',
            'sectionlabel' => 'Slide 9',
        ];
        question_review::update($twin, $data);
        $saved = $DB->get_record('local_darimaa_qdraft', ['id' => $twin->id]);
        $this->assertSame('Шинэ асуулт?', $saved->questiontext);
        $this->assertCount(2, json_decode($saved->answers, true));
        $this->assertSame(question_drafts::STATUS_DRAFT, $saved->status);
        $this->assertSame(question_drafts::STATUS_DRAFT, $DB->get_field('local_darimaa_qdraft', 'status', ['id' => $twin->twinof]));

        $data->correct = [1, 1, 0];
        $this->expectException(\core\exception\moodle_exception::class);
        question_review::update($saved, $data);
    }
}
