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

/**
 * Admissions staff add an applicant by hand (a walk-in or a call), or correct one.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_darimaa\form\apply_form;
use local_darimaa\local\admissions;
use local_darimaa\local\applicants;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$url = new \core\url('/local/darimaa/applicant_edit.php', $id ? ['id' => $id] : []);
admin_externalpage_setup('local_darimaa_applicants', '', null, $url);
admissions::require_manage();

$applicant = $id ? applicants::get($id) : null;
$returnurl = $id ? new \core\url('/local/darimaa/applicant.php', ['id' => $id]) : new \core\url('/local/darimaa/applicants.php');

$form = new apply_form($url, ['staff' => true]);
if ($applicant) {
    $data = clone $applicant;
    foreach (applicants::get_scores($id) as $index => $score) {
        $data->{'subject' . $index} = $score['subject'];
        $data->{'points' . $index} = format_float($score['score'], -1);
    }
    $form->set_data($data);
}

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $scores = applicants::scores_from_form($data);
    if ($applicant) {
        applicants::update($id, $data, $scores);
    } else {
        $data->consent = 0;
        $id = applicants::create($data, $scores, applicants::SOURCE_STAFF, (int) $USER->id);
    }
    $certificate = $form->get_certificate();
    if ($certificate) {
        applicants::store_certificate($id, $certificate['path'], $certificate['name']);
    }
    redirect(
        new \core\url('/local/darimaa/applicant.php', ['id' => $id]),
        get_string('applicant_saved', 'local_darimaa'),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading($applicant ? applicants::name($applicant) : get_string('applicant_add', 'local_darimaa'));
$form->display();
echo $OUTPUT->footer();
