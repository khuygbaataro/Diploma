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

use core_ai\aiactions\generate_text;

/**
 * Drafts questions from a lecture with Moodle's AI (core_ai, generate_text).
 *
 * The teacher's request becomes a batch; an adhoc task drafts the questions, never the web
 * request. Every question gets a twin of the same type about the same excerpt, for a second try.
 * The prompt holds the lecture text only, never data about students. The drafts wait for the
 * teacher's review: nothing reaches the question bank without approval.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_generator {
    /** @var string Waiting for the adhoc task. */
    public const STATUS_QUEUED = 'queued';

    /** @var string The adhoc task is drafting. */
    public const STATUS_RUNNING = 'running';

    /** @var string The drafts are ready for review. */
    public const STATUS_READY = 'ready';

    /** @var string Drafting failed; the error says why. */
    public const STATUS_FAILED = 'failed';

    /** @var int Default number of questions. */
    public const DEFAULT_COUNT = 10;

    /** @var int Most questions in one batch. */
    public const MAX_COUNT = 30;

    /** @var int Most lecture characters in one AI call. */
    public const GROUP_CHARS = 12000;

    /**
     * Checks that a teacher may draft questions in a course with Moodle's AI.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $teacher The teacher.
     * @return string|null A language string id in local_darimaa that says what is missing, or null.
     */
    public static function check_ready(\stdClass $course, \stdClass $teacher): ?string {
        $context = \core\context\course::instance($course->id);
        if (
            !has_capability('local/darimaa:generatequestions', $context, $teacher)
            || !has_capability('moodle/question:add', $context, $teacher)
        ) {
            return 'questions_nopermission';
        }
        if (!\core_ai\manager::get_user_policy_status((int) $teacher->id)) {
            return 'questions_policy';
        }
        if (!\core\di::get(\core_ai\manager::class)->is_action_available(generate_text::class)) {
            return 'questions_noprovider';
        }
        return null;
    }

    /**
     * Saves a teacher's request and queues the adhoc task that drafts the questions.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $teacher The teacher.
     * @param string $lecture The lecture's name.
     * @param array[] $sections The chosen sections, each with label, text and notes.
     * @param int $count How many questions, each with a twin.
     * @param string[] $types The question types.
     * @return int The batch id.
     * @throws \core\exception\moodle_exception When the teacher may not, or a batch is already running.
     */
    public static function queue(
        \stdClass $course,
        \stdClass $teacher,
        string $lecture,
        array $sections,
        int $count,
        array $types
    ): int {
        global $DB;

        $problem = self::check_ready($course, $teacher);
        if ($problem !== null) {
            throw new \core\exception\moodle_exception($problem, 'local_darimaa');
        }
        $types = array_values(array_intersect(question_drafts::TYPES, $types));
        $sections = array_values(array_filter($sections, static fn(array $s): bool => trim($s['text'] . $s['notes']) !== ''));
        if (!$types || !$sections || $count < 1) {
            throw new \core\exception\moodle_exception('questions_nothing', 'local_darimaa');
        }
        if (self::get_running($teacher)) {
            throw new \core\exception\moodle_exception('questions_running', 'local_darimaa');
        }

        $now = time();
        $batchid = $DB->insert_record('local_darimaa_qbatch', (object) [
            'courseid' => $course->id,
            'userid' => $teacher->id,
            'lecture' => \core_text::substr(trim($lecture), 0, 255),
            'sourcetext' => json_encode($sections, JSON_UNESCAPED_UNICODE),
            'numquestions' => min(self::MAX_COUNT, $count),
            'qtypes' => implode(',', $types),
            'status' => self::STATUS_QUEUED,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $task = new \local_darimaa\task\generate_questions();
        $task->set_custom_data(['batchid' => $batchid]);
        $task->set_userid($teacher->id);
        \core\task\manager::queue_adhoc_task($task);
        return (int) $batchid;
    }

    /**
     * The teacher's batch that is still waiting or running, if any.
     *
     * @param \stdClass $teacher The teacher.
     * @return \stdClass|null
     */
    public static function get_running(\stdClass $teacher): ?\stdClass {
        global $DB;
        $running = $DB->get_records_select(
            'local_darimaa_qbatch',
            'userid = :userid AND (status = :queued OR status = :running)',
            ['userid' => $teacher->id, 'queued' => self::STATUS_QUEUED, 'running' => self::STATUS_RUNNING],
            'id DESC',
            '*',
            0,
            1
        );
        return $running ? reset($running) : null;
    }

    /**
     * Drafts the questions of a batch. Called by the adhoc task.
     *
     * @param int $batchid The batch.
     */
    public static function run(int $batchid): void {
        global $DB;

        $batch = $DB->get_record('local_darimaa_qbatch', ['id' => $batchid]);
        if (!$batch || $batch->status !== self::STATUS_QUEUED) {
            return;
        }
        self::set_status($batch, self::STATUS_RUNNING);

        try {
            $course = get_course($batch->courseid);
            $teacher = \core_user::get_user($batch->userid, '*', MUST_EXIST);
            $problem = self::check_ready($course, $teacher);
            if ($problem !== null) {
                throw new generation_failed(get_string($problem, 'local_darimaa'));
            }

            $sections = json_decode($batch->sourcetext, true) ?: [];
            $types = explode(',', $batch->qtypes);
            $context = \core\context\course::instance($course->id);
            $sortorder = 0;
            $made = 0;
            foreach (self::plan($sections, (int) $batch->numquestions) as [$group, $count]) {
                $questions = self::ask($context, $teacher, self::build_prompt($group, $count, $types), $types);
                foreach (array_slice($questions, 0, $count) as $question) {
                    self::save_pair($batch, $question, $sortorder);
                    $sortorder += 2;
                    $made++;
                }
            }
            if ($made === 0) {
                throw new generation_failed(get_string('questions_error_none', 'local_darimaa'));
            }
            self::set_status($batch, self::STATUS_READY);
        } catch (generation_failed $failure) {
            $DB->delete_records('local_darimaa_qdraft', ['batchid' => $batch->id]);
            self::set_status($batch, self::STATUS_FAILED, $failure->getMessage());
        } catch (\Throwable $error) {
            // Anything unexpected also ends the batch, so that the teacher can ask again; the
            // task log keeps the details.
            $DB->delete_records('local_darimaa_qdraft', ['batchid' => $batch->id]);
            self::set_status($batch, self::STATUS_FAILED, get_string('questions_error_unexpected', 'local_darimaa'));
            throw $error;
        }
    }

    /**
     * Splits the sections into groups of at most GROUP_CHARS characters and shares the questions
     * out by the length of each group.
     *
     * @param array[] $sections The sections.
     * @param int $count The number of questions.
     * @return array[] Each a pair: the sections of the group and its number of questions (at least 1).
     */
    public static function plan(array $sections, int $count): array {
        $groups = [];
        $current = [];
        $length = 0;
        foreach ($sections as $section) {
            $size = \core_text::strlen($section['text'] . $section['notes']);
            if ($current && $length + $size > self::GROUP_CHARS) {
                $groups[] = [$current, $length];
                $current = [];
                $length = 0;
            }
            $current[] = $section;
            $length += $size;
        }
        if ($current) {
            $groups[] = [$current, $length];
        }

        // Largest remainder: every group gets its share of the questions by length.
        $total = max(1, array_sum(array_column($groups, 1)));
        $shares = [];
        foreach ($groups as $i => [, $size]) {
            $exact = $count * $size / $total;
            $shares[$i] = ['whole' => (int) floor($exact), 'rest' => $exact - floor($exact)];
        }
        $left = $count - array_sum(array_column($shares, 'whole'));
        uasort($shares, static fn(array $a, array $b): int => $b['rest'] <=> $a['rest']);
        foreach (array_keys($shares) as $i) {
            if ($left-- <= 0) {
                break;
            }
            $shares[$i]['whole']++;
        }
        ksort($shares);

        $plan = [];
        foreach ($groups as $i => [$group]) {
            if ($shares[$i]['whole'] > 0) {
                $plan[] = [$group, $shares[$i]['whole']];
            }
        }
        return $plan;
    }

    /**
     * Writes the prompt. All instructions are in it: the site's system instruction cannot be set per call.
     *
     * @param array[] $sections The sections of one group.
     * @param int $count How many questions.
     * @param string[] $types The question types.
     * @return string
     */
    public static function build_prompt(array $sections, int $count, array $types): string {
        $rules = [
            question_drafts::SHORTANSWER => '- "shortanswer": the student types the answer. Give one to three '
                . 'accepted answers in "answers", all with "correct": true, each one to three words. "pairs" is empty.',
            question_drafts::MULTICHOICE_ONE => '- "multichoice_one": exactly 4 answers, exactly one with "correct": true. '
                . 'Every wrong answer has "feedback" that explains the mistake. "pairs" is empty.',
            question_drafts::MULTICHOICE_MANY => '- "multichoice_many": 4 to 6 answers, 2 to ' . question_drafts::MAX_CORRECT
                . ' of them correct and at least one wrong. Every answer has "feedback". "pairs" is empty.',
            question_drafts::MATCH => '- "match": 3 to 6 "pairs", each {"left": "...", "right": "..."}, where each left item '
                . 'goes with one right item. "answers" is empty.',
        ];
        $typerules = implode("\n", array_map(static fn(string $type): string => $rules[$type], $types));
        $typelist = implode(', ', array_map(static fn(string $type): string => '"' . $type . '"', $types));

        $lecture = '';
        foreach ($sections as $section) {
            $lecture .= '=== ' . $section['label'] . " ===\n" . $section['text'] . "\n";
            if (trim($section['notes']) !== '') {
                $lecture .= "Speaker notes: " . $section['notes'] . "\n";
            }
            $lecture .= "\n";
        }

        return <<<PROMPT
You write quiz questions for students from a lecture. Use only the lecture text below; do not add facts.

Write exactly $count questions. Use only these question types: $typelist. Spread the questions over the
sections and test the main ideas, not small details. Each question tests one idea.

For every question also write a "twin": a second question of the same type about the same idea and the same
excerpt, worded differently (another example, other numbers or another order), so that a student who
answered the first one wrongly can be checked again. The twin must not repeat the first question's answers
word for word.

Write the questions, answers, feedback and explanations in the language of the lecture.

Rules for the types:
$typerules

Reply with JSON only, with no text before or after it and no code fence, in exactly this form:
{"questions": [
  {
    "type": "multichoice_one",
    "section": "the section label, as written after === below",
    "excerpt": "the sentence or two of the lecture the question comes from, copied exactly",
    "question": "the question",
    "answers": [{"text": "an answer", "correct": true, "feedback": "why it is right or wrong"}],
    "pairs": [],
    "explanation": "why the correct answer is right, in one or two sentences",
    "twin": {"type": "multichoice_one", "question": "...", "answers": [...], "pairs": [], "explanation": "..."}
  }
]}

Lecture:

$lecture
PROMPT;
    }

    /**
     * Reads the AI's reply. A code fence or text around the JSON is tolerated.
     *
     * @param string $reply The generated text.
     * @param string[] $types The types the teacher asked for.
     * @return array[]|null The questions that passed the checks, each with 'question' and 'twin' drafts,
     *                      'section' and 'excerpt'; null when the reply is not usable JSON.
     */
    public static function parse(string $reply, array $types): ?array {
        $start = strpos($reply, '{');
        $end = strrpos($reply, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $data = json_decode(substr($reply, $start, $end - $start + 1), true);
        if (!is_array($data) || !isset($data['questions']) || !is_array($data['questions'])) {
            return null;
        }

        $questions = [];
        foreach ($data['questions'] as $item) {
            $question = question_drafts::from_ai($item, $types);
            $twin = is_array($item) ? question_drafts::from_ai(($item['twin'] ?? null), $types) : null;
            if ($question === null || $twin === null || $twin['qtype'] !== $question['qtype']) {
                continue;
            }
            $questions[] = [
                'question' => $question,
                'twin' => $twin,
                'section' => question_drafts::clean($item['section'] ?? ''),
                'excerpt' => question_drafts::clean($item['excerpt'] ?? ''),
            ];
        }
        return $questions ?: null;
    }

    /**
     * Asks Moodle's AI, and once more when the reply is not usable.
     *
     * @param \core\context\course $context The course context.
     * @param \stdClass $teacher The teacher.
     * @param string $prompt The prompt.
     * @param string[] $types The question types.
     * @return array[] The parsed questions.
     * @throws generation_failed When the AI fails or twice gives an unusable reply.
     */
    private static function ask(\core\context\course $context, \stdClass $teacher, string $prompt, array $types): array {
        $manager = \core\di::get(\core_ai\manager::class);
        for ($try = 1; $try <= 2; $try++) {
            $response = $manager->process_action(new generate_text($context->id, (int) $teacher->id, $prompt));
            if (!$response->get_success()) {
                // Code -1 is Moodle's answer when no provider is available for the action.
                $message = $response->get_errorcode() === -1
                    ? get_string('questions_noprovider', 'local_darimaa')
                    : get_string('questions_error_ai', 'local_darimaa', $response->get_errormessage());
                throw new generation_failed($message);
            }
            $questions = self::parse((string) ($response->get_response_data()['generatedcontent'] ?? ''), $types);
            if ($questions !== null) {
                return $questions;
            }
        }
        throw new generation_failed(get_string('questions_error_json', 'local_darimaa'));
    }

    /**
     * Saves a question and its twin as drafts.
     *
     * @param \stdClass $batch The batch.
     * @param array $question One parsed question.
     * @param int $sortorder The question's place.
     */
    private static function save_pair(\stdClass $batch, array $question, int $sortorder): void {
        global $DB;
        $now = time();
        $common = [
            'batchid' => $batch->id,
            'excerpt' => $question['excerpt'],
            'sectionlabel' => \core_text::substr($question['section'], 0, 255),
            'status' => question_drafts::STATUS_DRAFT,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $first = $DB->insert_record('local_darimaa_qdraft', (object) ($common + [
            'sortorder' => $sortorder,
            'qtype' => $question['question']['qtype'],
            'questiontext' => $question['question']['questiontext'],
            'answers' => json_encode($question['question']['answers'], JSON_UNESCAPED_UNICODE),
            'explanation' => $question['question']['explanation'],
        ]));
        $DB->insert_record('local_darimaa_qdraft', (object) ($common + [
            'twinof' => $first,
            'sortorder' => $sortorder + 1,
            'qtype' => $question['twin']['qtype'],
            'questiontext' => $question['twin']['questiontext'],
            'answers' => json_encode($question['twin']['answers'], JSON_UNESCAPED_UNICODE),
            'explanation' => $question['twin']['explanation'],
        ]));
    }

    /**
     * Changes the status of a batch.
     *
     * @param \stdClass $batch The batch.
     * @param string $status The new status.
     * @param string|null $error Why it failed.
     */
    private static function set_status(\stdClass $batch, string $status, ?string $error = null): void {
        global $DB;
        $batch->status = $status;
        $batch->error = $error;
        $batch->timemodified = time();
        $DB->update_record('local_darimaa_qbatch', $batch);
    }
}
