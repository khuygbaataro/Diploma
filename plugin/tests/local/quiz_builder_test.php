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
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/fake_ai_manager.php');
require_once(__DIR__ . '/../fixtures/sample_questions.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Tests for the quiz made from a lecture's questions: a wrong answer, then the twin on redo.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(quiz_builder::class)]
final class quiz_builder_test extends \advanced_testcase {
    /**
     * Makes a course whose teacher imported all four sample questions and their twins.
     *
     * @return array The course, the teacher and the batch.
     */
    private function imported_batch(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        \core_ai\manager::user_policy_accepted((int) $teacher->id, \core\context\course::instance($course->id)->id);
        \core\di::set(\core_ai\manager::class, new fake_ai_manager([sample_questions::reply()]));

        $sections = [['label' => 'Slide 1', 'text' => 'Эс бол амьд биеийн хамгийн жижиг нэгж.', 'notes' => '']];
        $batchid = question_generator::queue($course, $teacher, 'Лекц 3', $sections, 4, question_drafts::TYPES);
        question_generator::run($batchid);
        $batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batchid]);
        $this->setUser($teacher);
        question_review::approve_all($batch);
        question_importer::import($batch);
        return [$course, $teacher, $DB->get_record('local_darimaa_qbatch', ['id' => $batchid])];
    }

    /**
     * The quiz is hidden, gives immediate feedback, allows redo, and takes one random question per pair.
     */
    public function test_quiz_settings_and_slots(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $batch] = $this->imported_batch();

        $cmid = quiz_builder::create($batch);

        $cm = get_coursemodule_from_id('quiz', $cmid, $course->id, false, MUST_EXIST);
        $this->assertEquals(0, $cm->visible);
        $this->assertSame((string) $cmid, (string) $DB->get_field('local_darimaa_qbatch', 'quizcmid', ['id' => $batch->id]));
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame('Quiz: Лекц 3', $quiz->name);
        $this->assertSame('immediatefeedback', $quiz->preferredbehaviour);
        $this->assertEquals(1, $quiz->canredoquestions);
        $this->assertEquals(4, $quiz->sumgrades);

        // One random question from each small category, each on its own page.
        $slots = array_values($DB->get_records('quiz_slots', ['quizid' => $quiz->id], 'slot'));
        $this->assertCount(4, $slots);
        $this->assertSame(['1', '2', '3', '4'], array_map(static fn($s): string => (string) $s->page, $slots));
        $categories = array_map(static fn($c): int => (int) $c->id, quiz_builder::get_pair_categories($batch));
        $used = [];
        foreach ($slots as $slot) {
            $reference = $DB->get_record('question_set_references', [
                'component' => 'mod_quiz',
                'questionarea' => 'slot',
                'itemid' => $slot->id,
            ], '*', MUST_EXIST);
            $filter = json_decode($reference->filtercondition, true);
            $this->assertFalse($filter['filter']['category']['filteroptions']['includesubcategories']);
            $used[] = (int) $filter['filter']['category']['values'][0];
        }
        $this->assertSame($categories, $used);
    }

    /**
     * A student who answers wrongly sees the explanation, and redo gives the twin of the question.
     */
    public function test_redo_gives_the_twin(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $batch] = $this->imported_batch();
        $cmid = quiz_builder::create($batch);
        $quizid = (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $quizobj = quiz_settings::create($quizid, $student->id);
        $attempt = quiz_prepare_and_start_new_attempt($quizobj, 1, null);
        $attemptobj = quiz_attempt::create($attempt->id);

        // A wrong answer to the short answer question, wherever it is.
        $slot = null;
        foreach ($attemptobj->get_slots() as $candidate) {
            if ($attemptobj->get_question_attempt($candidate)->get_question() instanceof \qtype_shortanswer_question) {
                $slot = $candidate;
            }
        }
        $first = (int) $attemptobj->get_question_attempt($slot)->get_question()->id;
        $attemptobj->process_submitted_actions(time(), false, [$slot => ['answer' => 'Буруу', '-submit' => 1]]);

        $attemptobj = quiz_attempt::create($attempt->id);
        $qa = $attemptobj->get_question_attempt($slot);
        $this->assertSame('gradedwrong', $qa->get_state()->__toString());
        $this->assertStringContainsString('Эс бол хамгийн жижиг нэгж.', $qa->get_question()->generalfeedback);
        $this->assertTrue($attemptobj->can_question_be_redone_now($slot));

        $attemptobj->process_redo_question($slot, time());
        $attemptobj = quiz_attempt::create($attempt->id);
        $second = (int) $attemptobj->get_question_attempt($slot)->get_question()->id;

        // The new question is the twin: another question from the same small category.
        $this->assertNotSame($first, $second);
        $category = static fn(int $questionid): int => (int) $DB->get_field_sql(
            'SELECT qbe.questioncategoryid
               FROM {question_bank_entries} qbe
               JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
              WHERE qv.questionid = :id',
            ['id' => $questionid]
        );
        $this->assertSame($category($first), $category($second));
        $twin = $DB->get_record('local_darimaa_qdraft', ['questionid' => $second], '*', MUST_EXIST);
        $original = $DB->get_record('local_darimaa_qdraft', ['questionid' => $first], '*', MUST_EXIST);
        $this->assertTrue((int) $twin->twinof === (int) $original->id || (int) $original->twinof === (int) $twin->id);
    }

    /**
     * Without imported questions there is no quiz, and only teachers who may add quizzes can make one.
     */
    public function test_refusals(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $batch] = $this->imported_batch();

        $empty = clone $batch;
        $empty->categoryid = null;
        try {
            quiz_builder::create($empty);
            $this->fail('A quiz was made without questions');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertSame('quiz_noquestions', $exception->errorcode);
        }

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        try {
            quiz_builder::create($batch);
            $this->fail('A student made a quiz');
        } catch (\core\exception\moodle_exception $exception) {
            $this->assertNull($DB->get_field('local_darimaa_qbatch', 'quizcmid', ['id' => $batch->id]));
        }
    }
}
