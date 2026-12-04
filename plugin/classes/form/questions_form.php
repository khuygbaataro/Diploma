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
use local_darimaa\local\question_generator;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The second step of drafting questions: which sections, how many questions, which types.
 *
 * Custom data: 'sections' (from lecture_text), 'fileid' and 'pasted' (the lecture source, sent
 * again so that the lecture is read again on the server, not taken from the browser).
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questions_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'step', 2);
        $mform->setType('step', PARAM_INT);
        $mform->addElement('hidden', 'fileid', $this->_customdata['fileid']);
        $mform->setType('fileid', PARAM_INT);
        $mform->addElement('hidden', 'pasted', $this->_customdata['pasted']);
        $mform->setType('pasted', PARAM_RAW);

        $mform->addElement('header', 'sectionsheader', get_string('questions_sections', 'local_darimaa'));
        foreach ($this->_customdata['sections'] as $i => $section) {
            $preview = shorten_text(trim($section['text'] . ' ' . $section['notes']), 120);
            $mform->addElement('advcheckbox', "section[$i]", '', $section['label'] . ': ' . $preview);
            $mform->setDefault("section[$i]", 1);
        }

        $mform->addElement('header', 'optionsheader', get_string('questions_options', 'local_darimaa'));
        $mform->addElement('text', 'count', get_string('questions_count', 'local_darimaa'), ['size' => 4]);
        $mform->setType('count', PARAM_INT);
        $mform->setDefault('count', question_generator::DEFAULT_COUNT);
        $mform->addHelpButton('count', 'questions_count', 'local_darimaa');

        foreach (question_drafts::TYPES as $type) {
            $mform->addElement('advcheckbox', "types[$type]", '', question_drafts::type_name($type));
            $mform->setDefault("types[$type]", 1);
        }

        $this->add_action_buttons(true, get_string('questions_draft', 'local_darimaa'));
    }

    /**
     * Asks for at least one section and one type, and a sensible number of questions.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_filter($data['section'] ?? [])) {
            $errors['sectionsheader'] = get_string('questions_error_nosection', 'local_darimaa');
        }
        if (!array_filter($data['types'] ?? [])) {
            $errors['types[' . question_drafts::SHORTANSWER . ']'] = get_string('questions_error_notype', 'local_darimaa');
        }
        $count = (int) ($data['count'] ?? 0);
        if ($count < 1 || $count > question_generator::MAX_COUNT) {
            $errors['count'] = get_string('questions_error_count', 'local_darimaa', question_generator::MAX_COUNT);
        }
        return $errors;
    }
}
