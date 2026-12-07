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
 * The email templates of the admission: one for every major, and one for the majors without their own.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use core_table\output\html_table;
use local_darimaa\form\email_template_form;
use local_darimaa\local\admissions;
use local_darimaa\local\email_templates;
use local_darimaa\local\majors;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$majorid = optional_param('majorid', -1, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$baseurl = new \core\url('/local/darimaa/emailtemplates.php');
admin_externalpage_setup('local_darimaa_emailtemplates');
admissions::require_manage();

$context = \core\context\system::instance();
$majors = majors::get_menu(false);
$name = static function (int $majorid) use ($majors, $context): string {
    if ($majorid === email_templates::DEFAULT_MAJOR) {
        return get_string('emailtemplate_default', 'local_darimaa');
    }
    return format_string($majors[$majorid] ?? '', true, ['context' => $context]);
};

if ($majorid >= 0 && $majorid !== email_templates::DEFAULT_MAJOR && !isset($majors[$majorid])) {
    throw new \core\exception\moodle_exception('invalidparameter', 'debug');
}

if ($action === 'delete' && $majorid >= 0) {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        email_templates::delete($majorid);
        redirect($baseurl, get_string('emailtemplate_deleted', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('emailtemplate_delete_confirm', 'local_darimaa', $name($majorid)),
        new \core\url($baseurl, ['majorid' => $majorid, 'action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    exit;
}

if ($majorid >= 0) {
    $url = new \core\url($baseurl, ['majorid' => $majorid]);
    $form = new email_template_form($url);
    $template = email_templates::get($majorid, false);
    $form->set_data([
        'majorid' => $majorid,
        'subject' => $template->subject ?? '',
        'body' => $template->body ?? '',
    ]);
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($data = $form->get_data()) {
        email_templates::save($majorid, $data->subject, $data->body);
        redirect($baseurl, get_string('emailtemplate_saved', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('emailtemplate_for', 'local_darimaa', $name($majorid)));
    echo $OUTPUT->notification(get_string('emailtemplate_intro', 'local_darimaa'), notification::NOTIFY_INFO);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('emailtemplates', 'local_darimaa'));
echo html_writer::tag('p', get_string('emailtemplate_intro', 'local_darimaa'));

$templates = email_templates::get_all();
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('major', 'local_darimaa'),
    get_string('emailtemplate_subject', 'local_darimaa'),
    get_string('actions'),
];
foreach (array_merge([email_templates::DEFAULT_MAJOR], array_keys($majors)) as $id) {
    $id = (int) $id;
    $template = $templates[$id] ?? null;
    $actions = [html_writer::link(new \core\url($baseurl, ['majorid' => $id]), get_string('edit'))];
    if ($template) {
        $actions[] = html_writer::link(
            new \core\url($baseurl, ['majorid' => $id, 'action' => 'delete']),
            get_string('delete')
        );
    }
    $subject = $template ? s($template->subject) : html_writer::tag(
        'span',
        get_string($id === email_templates::DEFAULT_MAJOR ? 'emailtemplate_missing' : 'emailtemplate_usesdefault', 'local_darimaa'),
        ['class' => 'text-muted']
    );
    $table->data[] = [$name($id), $subject, implode(' · ', $actions)];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
