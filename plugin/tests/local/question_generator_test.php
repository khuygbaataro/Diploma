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

use local_darimaa\task\generate_questions;
use local_darimaa\tests\fake_ai_manager;
use local_darimaa\tests\sample_questions;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/fake_ai_manager.php');
require_once(__DIR__ . '/../fixtures/sample_questions.php');

/**
 * Tests for drafting questions from a lecture with a fake AI. All people and text are invented.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(question_generator::class)]
#[CoversClass(question_drafts::class)]
#[CoversClass(generate_questions::class)]
final class question_generator_test extends \advanced_testcase {
    /** @var array[] A small invented lecture. */
    private const SECTIONS = [
        ['label' => 'Slide 1', 'text' => "Эсийн бүтэц\nЭс бол амьд биеийн хамгийн жижиг нэгж.", 'notes' => 'Жишээ асуу.'],
        ['label' => 'Slide 2', 'text' => 'Митохондри эсэд эрчим хүч үүсгэнэ.', 'notes' => ''],
    ];

    /**
     * Makes a course with a teacher who accepted the AI policy, and a student.
     *
     * @return array The course, the teacher and the student.
     */
    private function course_with_teacher(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher', ['firstname' => 'Bat']);
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Saruul', 'lastname' => 'Temuulen']);
        \core_ai\manager::user_policy_accepted((int) $teacher->id, \core\context\course::instance($course->id)->id);
        return [$course, $teacher, $student];
    }

    /**
     * Puts a fake AI manager in place.
     *
     * @param array $replies The replies it gives.
     * @return fake_ai_manager
     */
    private function fake_ai(array $replies): fake_ai_manager {
        $fake = new fake_ai_manager($replies);
        \core\di::set(\core_ai\manager::class, $fake);
        return $fake;
    }

    /**
     * Valid JSON makes drafts of all four types, each with a twin, from an adhoc task.
     */
    public function test_valid_reply_makes_drafts_of_all_types_with_twins(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher] = $this->course_with_teacher();
        $fake = $this->fake_ai([sample_questions::reply()]);

        $batchid = question_generator::queue($course, $teacher, 'Лекц 3.pptx', self::SECTIONS, 4, question_drafts::TYPES);
        $this->assertSame(question_generator::STATUS_QUEUED, $DB->get_field('local_darimaa_qbatch', 'status', ['id' => $batchid]));
        $this->runAdhocTasks(generate_questions::class);

        $batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batchid]);
        $this->assertSame(question_generator::STATUS_READY, $batch->status);
        $drafts = array_values($DB->get_records('local_darimaa_qdraft', ['batchid' => $batchid], 'sortorder'));
        $this->assertCount(8, $drafts);

        $originals = array_values(array_filter($drafts, static fn($d): bool => empty($d->twinof)));
        $this->assertSame(
            [
                question_drafts::MULTICHOICE_ONE,
                question_drafts::MULTICHOICE_MANY,
                question_drafts::MATCH,
                question_drafts::SHORTANSWER,
            ],
            array_column($originals, 'qtype')
        );
        foreach ($originals as $original) {
            $twin = $DB->get_record('local_darimaa_qdraft', ['twinof' => $original->id], '*', MUST_EXIST);
            $this->assertSame($original->qtype, $twin->qtype);
            $this->assertSame($original->excerpt, $twin->excerpt);
            $this->assertSame($original->sectionlabel, $twin->sectionlabel);
            $this->assertNotSame($original->questiontext, $twin->questiontext);
            $this->assertSame(question_drafts::STATUS_DRAFT, $original->status);
        }
        $this->assertSame('Эсэд эрчим хүч юу үүсгэдэг вэ?', $originals[0]->questiontext);
        $this->assertSame('Slide 2', $originals[0]->sectionlabel);
        $answers = json_decode($originals[0]->answers, true);
        $this->assertSame(['text' => 'Митохондри', 'correct' => true, 'feedback' => 'Зөв.'], $answers[0]);

        // One call: the prompt has the lecture with its labels and all instructions, and nothing about students.
        $this->assertCount(1, $fake->prompts);
        $prompt = $fake->prompts[0];
        $this->assertStringContainsString('=== Slide 1 ===', $prompt);
        $this->assertStringContainsString('Митохондри эсэд эрчим хүч үүсгэнэ.', $prompt);
        $this->assertStringContainsString('Speaker notes: Жишээ асуу.', $prompt);
        $this->assertStringContainsString('Write exactly 4 questions', $prompt);
        $this->assertStringContainsString('"twin"', $prompt);
        $this->assertStringContainsString('language of the lecture', $prompt);
        foreach (['Saruul', 'Temuulen', 'Bat'] as $person) {
            $this->assertStringNotContainsString($person, $prompt);
        }
    }

    /**
     * An unusable reply is asked again once; a second unusable reply fails the batch with the reason.
     */
    public function test_invalid_json_retries_once_then_fails(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher] = $this->course_with_teacher();

        $fake = $this->fake_ai(['Энд асуултууд байна!', sample_questions::reply()]);
        $batchid = question_generator::queue($course, $teacher, 'Лекц', self::SECTIONS, 4, question_drafts::TYPES);
        question_generator::run($batchid);
        $this->assertCount(2, $fake->prompts);
        $this->assertSame(question_generator::STATUS_READY, $DB->get_field('local_darimaa_qbatch', 'status', ['id' => $batchid]));

        $fake = $this->fake_ai(['{"questions": "none"}', '{"questions": [{"type": "essay"}]}', sample_questions::reply()]);
        $batchid = question_generator::queue($course, $teacher, 'Лекц', self::SECTIONS, 4, question_drafts::TYPES);
        question_generator::run($batchid);
        $batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batchid]);
        $this->assertCount(2, $fake->prompts);
        $this->assertSame(question_generator::STATUS_FAILED, $batch->status);
        $this->assertSame(get_string('questions_error_json', 'local_darimaa'), $batch->error);
        $this->assertSame(0, $DB->count_records('local_darimaa_qdraft', ['batchid' => $batchid]));
    }

    /**
     * Without an AI provider the teacher gets a clear message, before and during drafting.
     */
    public function test_no_provider_gives_a_clear_message(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher] = $this->course_with_teacher();

        $fake = $this->fake_ai([]);
        $fake->available = false;
        $this->assertSame('questions_noprovider', question_generator::check_ready($course, $teacher));

        // The provider went away after the request: Moodle answers "No providers available".
        $fake->available = true;
        $batchid = question_generator::queue($course, $teacher, 'Лекц', self::SECTIONS, 2, question_drafts::TYPES);
        $fake->replies = [null];
        question_generator::run($batchid);
        $batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batchid]);
        $this->assertSame(question_generator::STATUS_FAILED, $batch->status);
        $this->assertSame(get_string('questions_noprovider', 'local_darimaa'), $batch->error);
    }

    /**
     * A teacher who has not accepted the AI policy, a teacher of another course and a student are refused.
     */
    public function test_refusals(): void {
        $this->resetAfterTest();
        [$course, , $student] = $this->course_with_teacher();
        $generator = $this->getDataGenerator();
        $this->fake_ai([sample_questions::reply()]);

        $newteacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->assertSame('questions_policy', question_generator::check_ready($course, $newteacher));

        $other = $generator->create_course();
        $stranger = $generator->create_and_enrol($other, 'editingteacher');
        \core_ai\manager::user_policy_accepted((int) $stranger->id, \core\context\course::instance($other->id)->id);
        $this->assertSame('questions_nopermission', question_generator::check_ready($course, $stranger));
        $this->assertSame('questions_nopermission', question_generator::check_ready($course, $student));

        foreach (['questions_policy' => $newteacher, 'questions_nopermission' => $stranger] as $code => $user) {
            try {
                question_generator::queue($course, $user, 'Лекц', self::SECTIONS, 2, question_drafts::TYPES);
                $this->fail('A request was saved for a user who may not ask');
            } catch (\core\exception\moodle_exception $exception) {
                $this->assertSame($code, $exception->errorcode);
            }
        }
    }

    /**
     * A teacher has at most one batch waiting or running.
     */
    public function test_one_running_batch_per_teacher(): void {
        $this->resetAfterTest();
        [$course, $teacher] = $this->course_with_teacher();
        $this->fake_ai([sample_questions::reply()]);

        question_generator::queue($course, $teacher, 'Лекц', self::SECTIONS, 2, question_drafts::TYPES);
        $this->expectException(\core\exception\moodle_exception::class);
        $this->expectExceptionMessage(get_string('questions_running', 'local_darimaa'));
        question_generator::queue($course, $teacher, 'Лекц', self::SECTIONS, 2, question_drafts::TYPES);
    }

    /**
     * Long lectures are split into several AI calls, and the questions are shared out by length.
     */
    public function test_plan_splits_long_lectures(): void {
        $long = str_repeat('а', question_generator::GROUP_CHARS - 100);
        $sections = [
            ['label' => 'Page 1', 'text' => $long, 'notes' => ''],
            ['label' => 'Page 2', 'text' => $long, 'notes' => ''],
            ['label' => 'Page 3', 'text' => str_repeat('б', 100), 'notes' => ''],
        ];
        $plan = question_generator::plan($sections, 10);
        $this->assertCount(2, $plan);
        $this->assertSame(['Page 1'], array_column($plan[0][0], 'label'));
        $this->assertSame(['Page 2', 'Page 3'], array_column($plan[1][0], 'label'));
        $this->assertSame(10, $plan[0][1] + $plan[1][1]);
        $this->assertSame([[self::SECTIONS, 3]], question_generator::plan(self::SECTIONS, 3));
    }

    /**
     * A question whose twin is missing or of another type is left out; other questions stay.
     */
    public function test_parse_leaves_out_bad_questions(): void {
        $data = json_decode(sample_questions::json(), true);
        $data['questions'][0]['twin']['type'] = question_drafts::MATCH;
        unset($data['questions'][1]['twin']);
        $data['questions'][2]['pairs'] = [['left' => 'А', 'right' => 'Б']];
        $parsed = question_generator::parse(json_encode($data), question_drafts::TYPES);
        $this->assertSame([question_drafts::SHORTANSWER], array_column(array_column($parsed, 'question'), 'qtype'));

        // Types the teacher did not ask for are left out too.
        $this->assertNull(question_generator::parse(sample_questions::reply(), [question_drafts::MATCH . 'x']));
        $this->assertNull(question_generator::parse('no json here', question_drafts::TYPES));
    }

    /**
     * The checks a draft must pass before approval.
     */
    public function test_draft_checks(): void {
        $answer = static fn(string $text, bool $correct): array => ['text' => $text, 'correct' => $correct, 'feedback' => ''];
        $pair = static fn(string $left, string $right): array => ['left' => $left, 'right' => $right];

        $right = $answer('a', true);
        $wrong = $answer('b', false);
        $this->assertNull(question_drafts::check('multichoice_one', 'Q', [$right, $wrong]));
        $this->assertSame('draft_error_one', question_drafts::check('multichoice_one', 'Q', [$right, $right]));
        $this->assertSame('draft_error_many', question_drafts::check('multichoice_many', 'Q', [$right, $wrong]));
        $this->assertNull(question_drafts::check('multichoice_many', 'Q', [$right, $right, $wrong]));
        $twopairs = [$pair('a', '1'), $pair('b', '2')];
        $this->assertSame('draft_error_pairs', question_drafts::check('match', 'Q', $twopairs));
        $this->assertSame('draft_error_pairs', question_drafts::check('match', 'Q', array_merge($twopairs, [$pair('', '3')])));
        $this->assertNull(question_drafts::check('match', 'Q', array_merge($twopairs, [$pair('c', '3')])));
        $this->assertSame('draft_error_shortanswer', question_drafts::check('shortanswer', 'Q', [$answer('a', false)]));
        $this->assertSame('draft_error_emptyanswer', question_drafts::check('shortanswer', 'Q', [$answer(' ', true)]));
        $this->assertSame('draft_error_question', question_drafts::check('shortanswer', ' ', [$answer('a', true)]));
        $this->assertSame('draft_error_type', question_drafts::check('essay', 'Q', []));
    }
}
