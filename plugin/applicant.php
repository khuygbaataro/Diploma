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
 * One applicant for admissions staff: the data, the exam results, the certificate, the status,
 * the chance of enrolment and the timeline of notes.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use core_table\output\html_table;
use local_darimaa\form\applicant_note_form;
use local_darimaa\form\applicant_state_form;
use local_darimaa\local\admissions;
use local_darimaa\local\applicant_timeline;
use local_darimaa\local\applicants;
use local_darimaa\local\email_templates;
use local_darimaa\local\majors;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$url = new \core\url('/local/darimaa/applicant.php', ['id' => $id]);
admin_externalpage_setup('local_darimaa_applicants', '', null, $url);
admissions::require_manage();

$applicant = applicants::get($id);
$context = \core\context\system::instance();

$stateform = new applicant_state_form($url, ['status' => $applicant->status]);
$stateform->set_data(['id' => $id, 'status' => $applicant->status, 'chance' => (string) $applicant->chance]);
$noteform = new applicant_note_form($url);
$noteform->set_data(['id' => $id]);

if ($data = $stateform->get_data()) {
    if ($data->status !== $applicant->status) {
        applicant_timeline::set_status($id, $data->status, (int) $USER->id);
    }
    applicant_timeline::set_chance($id, (string) $data->chance, (int) $USER->id);
    redirect($url, get_string('applicant_saved', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
}
if (optional_param('action', '', PARAM_ALPHA) === 'email' && data_submitted() && confirm_sesskey()) {
    if (email_templates::send($id, (int) $USER->id)) {
        redirect($url, get_string('applicant_email_sent', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
    }
    redirect($url, get_string('applicant_email_failed', 'local_darimaa'), null, notification::NOTIFY_ERROR);
}
if ($data = $noteform->get_data()) {
    applicant_timeline::add_note($id, (int) $USER->id, (string) $data->note, (string) $data->contactresult);
    redirect($url, get_string('applicant_note_added', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
}

$PAGE->navbar->add(applicants::name($applicant));
echo $OUTPUT->header();
echo $OUTPUT->heading(applicants::name($applicant));

// The data.
$statuses = applicants::status_names();
$chances = applicants::chance_names();
$majorname = majors::get_menu(false)[$applicant->majorid] ?? '';
$rows = [
    get_string('applicant_phone', 'local_darimaa') => s($applicant->phone),
    get_string('applicant_email', 'local_darimaa') => s((string) $applicant->email),
    get_string('applicant_school', 'local_darimaa') => s((string) $applicant->school),
    get_string('applicant_city', 'local_darimaa') => s((string) $applicant->city),
    get_string('major', 'local_darimaa') => format_string($majorname, true, ['context' => $context]),
    get_string('admissionyear', 'local_darimaa') => (int) $applicant->admissionyear,
    get_string('applicant_status', 'local_darimaa') => $statuses[$applicant->status] ?? s($applicant->status),
    get_string('applicant_chance', 'local_darimaa') => $chances[(string) $applicant->chance] ?? '',
    get_string('applicant_source', 'local_darimaa') =>
        get_string('applicant_source_' . clean_param($applicant->source, PARAM_ALPHA), 'local_darimaa'),
    get_string('applicant_timecreated', 'local_darimaa') =>
        userdate($applicant->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
];
$certificate = applicants::get_certificate($id);
if ($certificate) {
    $rows[get_string('admission_certificate', 'local_darimaa')] = html_writer::link(
        \core\url::make_pluginfile_url(
            $context->id,
            'local_darimaa',
            applicants::FILEAREA,
            $id,
            '/',
            $certificate->get_filename(),
            true
        ),
        s($certificate->get_filename())
    );
}
$table = new html_table();
$table->attributes['class'] = 'generaltable';
foreach ($rows as $label => $value) {
    $table->data[] = [html_writer::tag('strong', $label), $value];
}
echo html_writer::table($table);

// The exam results.
$scores = applicants::get_scores($id);
if ($scores) {
    echo $OUTPUT->heading(get_string('admission_scores', 'local_darimaa'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('admission_subject', 'local_darimaa'), get_string('admission_points', 'local_darimaa')];
    foreach ($scores as $score) {
        $table->data[] = [s($score['subject']), format_float($score['score'], -1)];
    }
    echo html_writer::table($table);
}

echo html_writer::div(
    $OUTPUT->single_button(
        new \core\url('/local/darimaa/applicant_edit.php', ['id' => $id]),
        get_string('applicant_edit', 'local_darimaa'),
        'get'
    ) . ' ' .
    $OUTPUT->single_button(new \core\url('/local/darimaa/applicants.php'), get_string('applicant_back', 'local_darimaa'), 'get'),
    'mb-4 d-flex gap-2'
);

// The work of staff.
echo $OUTPUT->heading(get_string('applicant_work', 'local_darimaa'), 3);
$stateform->display();
$noteform->display();

// The email of the applicant's major, filled in, for staff to read before they send it.
echo $OUTPUT->heading(get_string('applicant_email_heading', 'local_darimaa'), 3);
$email = email_templates::preview($applicant);
if ($email === null) {
    $reason = email_templates::can_receive($applicant) ? 'emailtemplate_none' : 'emailtemplate_noaddress';
    echo $OUTPUT->notification(get_string($reason, 'local_darimaa'), notification::NOTIFY_INFO);
} else {
    $subject = get_string('emailtemplate_subject', 'local_darimaa') . ': ' . html_writer::tag('strong', s($email['subject']));
    $body = format_text($email['body'], FORMAT_PLAIN, ['context' => $context]);
    echo html_writer::div(html_writer::div($subject, 'mb-2') . html_writer::div($body), 'border rounded p-3 mb-2');
    echo $OUTPUT->single_button(
        new \core\url($url, ['action' => 'email']),
        get_string('applicant_email_send', 'local_darimaa'),
        'post',
        ['type' => \core\output\single_button::BUTTON_PRIMARY]
    );
}

// The timeline.
echo $OUTPUT->heading(get_string('applicant_timeline', 'local_darimaa'), 3);
$entries = applicant_timeline::get_entries($id);
if (!$entries) {
    echo $OUTPUT->notification(get_string('applicant_timeline_empty', 'local_darimaa'), notification::NOTIFY_INFO);
} else {
    $items = [];
    foreach ($entries as $entry) {
        $head = userdate($entry->timecreated, get_string('strftimedatetimeshort', 'core_langconfig'));
        $head .= ' · ' . ($entry->staff !== '' ? s($entry->staff) : get_string('applicant_staff_unknown', 'local_darimaa'));
        if ($entry->type === applicant_timeline::TYPE_NOTE) {
            $body = '';
            if ((string) $entry->contactresult !== '') {
                $body .= html_writer::tag(
                    'span',
                    get_string('applicant_contact_' . clean_param($entry->contactresult, PARAM_ALPHA), 'local_darimaa'),
                    ['class' => 'badge bg-secondary me-2']
                );
            }
            $body .= format_text((string) $entry->note, FORMAT_PLAIN, ['context' => $context]);
        } else if ($entry->type === applicant_timeline::TYPE_EMAIL) {
            $body = html_writer::tag('em', s(get_string('applicant_email_timeline', 'local_darimaa', $entry->note)));
        } else {
            $body = html_writer::tag('em', s(applicant_timeline::describe_change($entry)));
        }
        $items[] = html_writer::div(html_writer::div($head, 'small text-muted') . html_writer::div($body), 'border-bottom py-2');
    }
    echo html_writer::div(implode('', $items), 'local-darimaa-timeline');
}

echo $OUTPUT->footer();
