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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Lets a teacher pick a lecture file of the course, or paste the lecture text.
 *
 * Custom data: 'files', the rows of lecture_files::get_files().
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lecture_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $choices = [0 => get_string('lecture_pastedtext', 'local_darimaa')];
        foreach ($this->_customdata['files'] as $row) {
            $choices[$row['fileid']] = $row['activity'] . ': ' . ltrim($row['filepath'] . $row['filename'], '/')
                . ' (' . display_size($row['filesize']) . ')';
        }
        $mform->addElement('select', 'fileid', get_string('lecture_source', 'local_darimaa'), $choices);
        $mform->setType('fileid', PARAM_INT);

        $mform->addElement('textarea', 'pasted', get_string('lecture_pastedtext', 'local_darimaa'), ['rows' => 10, 'cols' => 80]);
        $mform->setType('pasted', PARAM_RAW);
        $mform->hideIf('pasted', 'fileid', 'neq', 0);

        $this->add_action_buttons(false, get_string('lecture_read', 'local_darimaa'));
    }

    /**
     * Asks for text when no file is chosen.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['fileid']) && trim((string) ($data['pasted'] ?? '')) === '') {
            $errors['pasted'] = get_string('required');
        }
        return $errors;
    }
}
