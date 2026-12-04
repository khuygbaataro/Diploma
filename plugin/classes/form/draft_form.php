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

namespace local_darimaa\form;

use local_darimaa\local\question_drafts;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Lets the teacher edit every field of a question draft.
 *
 * Custom data: 'draft', the draft record. Its answers are shown as rows: text, correct and
 * feedback, or left and right for matching.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_form extends \moodleform {
    /** @var int Most answer rows. */
    private const MAX_ROWS = 8;

    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $draft = $this->_customdata['draft'];
        $answers = json_decode($draft->answers, true) ?: [];
        $rows = min(self::MAX_ROWS, max(4, count($answers) + 2));

        $mform->addElement('hidden', 'draft', $draft->id);
        $mform->setType('draft', PARAM_INT);

        $mform->addElement(
            'static',
            'qtypename',
            get_string('questions_type', 'local_darimaa'),
            question_drafts::type_name($draft->qtype)
        );
        $mform->addElement('textarea', 'questiontext', get_string('questions_question', 'local_darimaa'), [
            'rows' => 4,
            'cols' => 80,
        ]);
        $mform->setType('questiontext', PARAM_TEXT);
        $mform->setDefault('questiontext', $draft->questiontext);

        for ($i = 0; $i < $rows; $i++) {
            $answer = $answers[$i] ?? [];
            $number = $i + 1;
            if ($draft->qtype === question_drafts::MATCH) {
                $group = [
                    $mform->createElement('text', "left[$i]", '', ['size' => 35]),
                    $mform->createElement('text', "right[$i]", '', ['size' => 35]),
                ];
                $mform->addGroup($group, "pair$i", get_string('questions_pairno', 'local_darimaa', $number), ' → ', false);
                $mform->setType("left[$i]", PARAM_TEXT);
                $mform->setType("right[$i]", PARAM_TEXT);
                $mform->setDefault("left[$i]", $answer['left'] ?? '');
                $mform->setDefault("right[$i]", $answer['right'] ?? '');
                continue;
            }
            $group = [
                $mform->createElement('text', "answer[$i]", '', ['size' => 35]),
                $mform->createElement('advcheckbox', "correct[$i]", '', get_string('questions_correct', 'local_darimaa')),
                $mform->createElement('text', "feedback[$i]", '', [
                    'size' => 45,
                    'placeholder' => get_string('questions_feedback', 'local_darimaa'),
                ]),
            ];
            $mform->addGroup($group, "row$i", get_string('questions_answerno', 'local_darimaa', $number), ' ', false);
            $mform->setType("answer[$i]", PARAM_TEXT);
            $mform->setType("feedback[$i]", PARAM_TEXT);
            $mform->setDefault("answer[$i]", $answer['text'] ?? '');
            $mform->setDefault("correct[$i]", !empty($answer['correct']) || $draft->qtype === question_drafts::SHORTANSWER ? 1 : 0);
            $mform->setDefault("feedback[$i]", $answer['feedback'] ?? '');
        }

        $mform->addElement('textarea', 'explanation', get_string('questions_explanation', 'local_darimaa'), [
            'rows' => 3,
            'cols' => 80,
        ]);
        $mform->setType('explanation', PARAM_TEXT);
        $mform->setDefault('explanation', $draft->explanation);
        $mform->addElement('textarea', 'excerpt', get_string('questions_excerpt', 'local_darimaa'), ['rows' => 3, 'cols' => 80]);
        $mform->setType('excerpt', PARAM_TEXT);
        $mform->setDefault('excerpt', $draft->excerpt);
        $mform->addElement('text', 'sectionlabel', get_string('questions_section', 'local_darimaa'), ['size' => 30]);
        $mform->setType('sectionlabel', PARAM_TEXT);
        $mform->setDefault('sectionlabel', $draft->sectionlabel);

        $this->add_action_buttons(true);
    }

    /**
     * The answers as kept in the draft, from the submitted rows. Empty rows are left out.
     *
     * @param array|\stdClass $data The submitted data.
     * @param string $qtype The draft's type.
     * @return array
     */
    public static function answers_from($data, string $qtype): array {
        $data = (array) $data;
        $answers = [];
        if ($qtype === question_drafts::MATCH) {
            foreach (($data['left'] ?? []) as $i => $left) {
                $right = trim((string) ($data['right'][$i] ?? ''));
                if (trim((string) $left) !== '' || $right !== '') {
                    $answers[] = ['left' => trim((string) $left), 'right' => $right];
                }
            }
            return $answers;
        }
        foreach (($data['answer'] ?? []) as $i => $text) {
            if (trim((string) $text) === '') {
                continue;
            }
            $answers[] = [
                'text' => trim((string) $text),
                // Every answer of a short answer question is an accepted answer.
                'correct' => $qtype === question_drafts::SHORTANSWER || !empty($data['correct'][$i]),
                'feedback' => trim((string) ($data['feedback'][$i] ?? '')),
            ];
        }
        return $answers;
    }

    /**
     * Checks the draft with the same rules as approval.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $qtype = $this->_customdata['draft']->qtype;
        $problem = question_drafts::check($qtype, (string) $data['questiontext'], self::answers_from($data, $qtype));
        if ($problem !== null) {
            $errors['questiontext'] = get_string($problem, 'local_darimaa');
        }
        return $errors;
    }
}
