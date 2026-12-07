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
 * The applicant list of admissions staff: filters, counts, pages and the download.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core_table\output\html_table;
use local_darimaa\local\admissions;
use local_darimaa\local\applicant_list;
use local_darimaa\local\applicants;
use local_darimaa\local\majors;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_darimaa_applicants');
admissions::require_manage();

$filters = applicant_list::filters_from_page();
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$params = array_filter($filters, static fn($value): bool => $value !== '' && $value !== 0);
$baseurl = new \core\url('/local/darimaa/applicants.php', $params);

if ($download !== '') {
    $filename = clean_filename(get_string('applicants', 'local_darimaa') . '-' . $filters['year']);
    \core\dataformat::download_data(
        $filename,
        $download,
        applicant_list::export_columns(),
        new ArrayIterator(applicant_list::get_export_rows($filters))
    );
    exit;
}

$majors = majors::get_menu(false);
$statuses = applicants::status_names();
$chances = applicants::chance_names();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('applicants', 'local_darimaa'));

// The counts of the year.
$counts = applicant_list::get_counts($filters['year']);
$items = [];
foreach ($counts['status'] as $status => $count) {
    $items[] = html_writer::link(
        new \core\url('/local/darimaa/applicants.php', ['year' => $filters['year'], 'status' => $status]),
        $statuses[$status] . ': ' . html_writer::tag('strong', $count)
    );
}
echo html_writer::div(get_string('applicant_bystatus', 'local_darimaa') . ' ' . implode(' · ', $items), 'mb-1');
$items = [];
foreach ($majors as $majorid => $name) {
    if (!empty($counts['major'][$majorid])) {
        $items[] = html_writer::link(
            new \core\url('/local/darimaa/applicants.php', ['year' => $filters['year'], 'majorid' => $majorid]),
            $name . ': ' . html_writer::tag('strong', $counts['major'][$majorid])
        );
    }
}
if ($items) {
    echo html_writer::div(get_string('applicant_bymajor', 'local_darimaa') . ' ' . implode(' · ', $items), 'mb-3');
}

// The filters, as a plain form that keeps them in the address.
$select = static function (string $name, array $options, $selected, string $label): string {
    return html_writer::label($label, 'id_filter_' . $name, false, ['class' => 'me-1']) .
        html_writer::select($options, $name, $selected, false, ['id' => 'id_filter_' . $name, 'class' => 'form-select me-3']);
};
$years = [];
foreach (applicant_list::get_years() as $year) {
    $years[$year] = $year;
}
$form = $select('year', $years, $filters['year'], get_string('admissionyear', 'local_darimaa'));
$form .= $select('majorid', [0 => get_string('all')] + $majors, $filters['majorid'], get_string('major', 'local_darimaa'));
$statusoptions = ['' => get_string('all')] + $statuses;
$form .= $select('status', $statusoptions, $filters['status'], get_string('applicant_status', 'local_darimaa'));
$chanceoptions = ['' => get_string('all')] + array_slice($chances, 1, null, true) +
    [applicant_list::CHANCE_NONE => $chances['']];
$form .= $select('chance', $chanceoptions, $filters['chance'], get_string('applicant_chance', 'local_darimaa'));
$form .= html_writer::label(get_string('applicant_search', 'local_darimaa'), 'id_filter_search', false, ['class' => 'me-1']);
$form .= html_writer::empty_tag('input', [
    'type' => 'search',
    'name' => 'search',
    'id' => 'id_filter_search',
    'value' => $filters['search'],
    'class' => 'form-control me-3',
    'placeholder' => get_string('applicant_search_hint', 'local_darimaa'),
]);
$form .= html_writer::tag('button', get_string('filter'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::tag('form', html_writer::div($form, 'd-flex flex-wrap align-items-center gap-2'), [
    'method' => 'get',
    'action' => (new \core\url('/local/darimaa/applicants.php'))->out(false),
    'class' => 'mb-3',
]);

echo html_writer::div(
    $OUTPUT->single_button(new \core\url('/local/darimaa/applicant_edit.php'), get_string('applicant_add', 'local_darimaa'), 'get'),
    'mb-3'
);

$result = applicant_list::get_page($filters, $page);
if (!$result['rows']) {
    echo $OUTPUT->notification(get_string('applicant_none', 'local_darimaa'), \core\output\notification::NOTIFY_INFO);
} else {
    echo html_writer::div(get_string('applicant_found', 'local_darimaa', $result['total']), 'mb-2');
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('applicant_name', 'local_darimaa'),
        get_string('applicant_phone', 'local_darimaa'),
        get_string('major', 'local_darimaa'),
        get_string('admission_scores', 'local_darimaa'),
        get_string('applicant_status', 'local_darimaa'),
        get_string('applicant_chance', 'local_darimaa'),
        get_string('applicant_timecreated', 'local_darimaa'),
    ];
    foreach ($result['rows'] as $row) {
        $scores = array_map(
            static fn(array $score): string => s($score['subject']) . ' ' . format_float($score['score'], -1),
            $row->scores
        );
        $table->data[] = [
            html_writer::link(new \core\url('/local/darimaa/applicant.php', ['id' => $row->id]), applicants::name($row)),
            s($row->phone),
            format_string($row->majorname, true, ['context' => \core\context\system::instance()]),
            implode(html_writer::empty_tag('br'), $scores),
            $statuses[$row->status] ?? s($row->status),
            $chances[(string) $row->chance] ?? '',
            userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($result['total'], $page, applicant_list::PER_PAGE, $baseurl);
    echo $OUTPUT->download_dataformat_selector(
        get_string('applicant_download', 'local_darimaa'),
        '/local/darimaa/applicants.php',
        'download',
        $params
    );
}

echo $OUTPUT->footer();
