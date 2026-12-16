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

use local_darimaa\local\webvtt;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form for correcting the captions of a lecture video, written as WebVTT without its header.
 *
 * Custom data: 'id' (the captions id) and 'canpublish' (whether the captions are a draft that can be published).
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class caption_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', $this->_customdata['id']);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('textarea', 'cuestext', get_string('captions_text', 'local_darimaa'), [
            'rows' => 24,
            'cols' => 80,
            'spellcheck' => 'false',
            'style' => 'font-family: monospace;',
        ]);
        $mform->setType('cuestext', PARAM_RAW);
        $mform->addRule('cuestext', null, 'required', null, 'client');
        $mform->addHelpButton('cuestext', 'captions_text', 'local_darimaa');

        $buttons = [$mform->createElement('submit', 'savebutton', get_string('captions_save', 'local_darimaa'))];
        if (!empty($this->_customdata['canpublish'])) {
            $buttons[] = $mform->createElement('submit', 'publishbutton', get_string('captions_saveandpublish', 'local_darimaa'));
        }
        $buttons[] = $mform->createElement('cancel');
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Checks that every caption has a time line and some text.
     *
     * @param array $data The submitted data.
     * @param array $files Not used.
     * @return array Errors by field.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $parsed = webvtt::parse((string) ($data['cuestext'] ?? ''));
        if ($parsed['errors']) {
            $lines = array_filter($parsed['errors']);
            $errors['cuestext'] = $lines
                ? get_string('captions_badlines', 'local_darimaa', implode(', ', array_slice($lines, 0, 10)))
                : get_string('captions_toomany', 'local_darimaa', webvtt::MAX_CUES);
        } else if (!$parsed['cues']) {
            $errors['cuestext'] = get_string('captions_empty', 'local_darimaa');
        }
        return $errors;
    }
}
