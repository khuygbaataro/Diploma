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

use core_question\local\bank\condition;
use mod_quiz\quiz_settings;
use mod_quiz\structure;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Makes a quiz from the imported questions of a lecture, set up for a second try with the twin.
 *
 * The quiz takes one random question from each small category (a question and its twin), one per
 * page, with immediate feedback and "Allow redo within an attempt". A student who answers wrongly
 * sees the explanation and the lecture excerpt; "Try another question like this one" then gives
 * the question not yet used, the twin. The quiz is hidden from students until the teacher shows it.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_builder {
    /**
     * The small categories of a batch's imported pairs that hold questions, in order.
     *
     * @param \stdClass $batch The batch.
     * @return \stdClass[] Category records.
     */
    public static function get_pair_categories(\stdClass $batch): array {
        global $DB;
        if (!$batch->categoryid) {
            return [];
        }
        return array_values($DB->get_records_sql(
            "SELECT qc.*
               FROM {question_categories} qc
              WHERE qc.parent = :parent
                AND EXISTS (SELECT 1 FROM {question_bank_entries} qbe WHERE qbe.questioncategoryid = qc.id)
           ORDER BY qc.name, qc.id",
            ['parent' => $batch->categoryid]
        ));
    }

    /**
     * Makes the quiz. The current user must be the teacher, allowed to add quizzes to the course and
     * to use the questions of the course's question bank.
     *
     * @param \stdClass $batch The batch, with imported questions.
     * @param int $section The course section to put the quiz in.
     * @return int The course module id of the new quiz.
     * @throws \core\exception\moodle_exception When the batch has no imported questions.
     */
    public static function create(\stdClass $batch, int $section = 0): int {
        global $DB;

        $categories = self::get_pair_categories($batch);
        if (!$categories) {
            throw new \core\exception\moodle_exception('quiz_noquestions', 'local_darimaa');
        }
        $course = get_course($batch->courseid);
        // The same checks Moodle makes while adding, made first so that nothing is half done.
        $coursecontext = \core\context\course::instance($course->id);
        require_capability('moodle/course:manageactivities', $coursecontext);
        require_capability('mod/quiz:addinstance', $coursecontext);
        require_capability('moodle/question:useall', question_importer::get_bank_context($course));

        $moduleinfo = (object) [
            'modulename' => 'quiz',
            'course' => $course->id,
            'section' => $section,
            // Hidden until the teacher has looked at it and shows it to the students.
            'visible' => 0,
            'name' => shorten_text(get_string('quiz_name', 'local_darimaa', $batch->lecture), 250),
            'introeditor' => [
                'text' => '<p>' . s(get_string('quiz_intro', 'local_darimaa')) . '</p>',
                'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid(),
            ],
            'preferredbehaviour' => 'immediatefeedback',
            'canredoquestions' => 1,
            'attempts' => 0,
            'grademethod' => QUIZ_GRADEHIGHEST,
            'questionsperpage' => 1,
            'navmethod' => QUIZ_NAVMETHOD_FREE,
            'shuffleanswers' => 1,
            'grade' => 10,
            'sumgrades' => 0,
            'decimalpoints' => 2,
            'questiondecimalpoints' => -1,
            'timeopen' => 0,
            'timeclose' => 0,
            'timelimit' => 0,
            'overduehandling' => 'autosubmit',
            'graceperiod' => 0,
            'quizpassword' => '',
            'subnet' => '',
            'browsersecurity' => '-',
            'delay1' => 0,
            'delay2' => 0,
            'showuserpicture' => 0,
            'showblocks' => 0,
            'attemptonlast' => 0,
            'cmidnumber' => '',
        ];
        // Students see right away whether they were right, the feedback, the explanation with the
        // lecture excerpt (general feedback) and the right answer, and the same afterwards.
        foreach (['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer'] as $item) {
            foreach (['during', 'immediately', 'open', 'closed'] as $when) {
                $moduleinfo->{$item . $when} = 1;
            }
        }
        foreach (['immediately', 'open', 'closed'] as $when) {
            $moduleinfo->{'overallfeedback' . $when} = 1;
        }
        $moduleinfo->overallfeedbackduring = 0;

        $transaction = $DB->start_delegated_transaction();
        try {
            $moduleinfo = create_module($moduleinfo);

            $structure = structure::create_for_quiz(quiz_settings::create($moduleinfo->instance));
            foreach ($categories as $page => $category) {
                $structure->add_random_questions($page + 1, 1, [
                    'filter' => [
                        'category' => [
                            'jointype' => condition::JOINTYPE_DEFAULT,
                            'values' => [$category->id],
                            'filteroptions' => ['includesubcategories' => false],
                        ],
                    ],
                ]);
            }
            quiz_settings::create($moduleinfo->instance)->get_grade_calculator()->recompute_quiz_sumgrades();

            $DB->set_field('local_darimaa_qbatch', 'quizcmid', $moduleinfo->coursemodule, ['id' => $batch->id]);
            $transaction->allow_commit();
        } catch (\Throwable $error) {
            $transaction->rollback($error);
        }
        return (int) $moduleinfo->coursemodule;
    }
}
