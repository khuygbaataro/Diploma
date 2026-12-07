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
 * Manages the majors of the admission: add, edit, show or hide, order and delete.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use core\output\pix_icon;
use core_table\output\html_table;
use local_darimaa\form\major_form;
use local_darimaa\local\majors;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_darimaa_majors');

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$baseurl = new \core\url('/local/darimaa/majors.php');

if (in_array($action, ['up', 'down', 'show', 'hide'], true)) {
    require_sesskey();
    if ($action === 'up' || $action === 'down') {
        majors::move($id, $action === 'up');
    } else {
        majors::set_visible($id, $action === 'show');
    }
    redirect($baseurl);
}

if ($action === 'delete') {
    $major = $DB->get_record(majors::TABLE, ['id' => $id], '*', MUST_EXIST);
    if (!empty(majors::count_applicants()[$id])) {
        redirect($baseurl, get_string('major_inuse', 'local_darimaa'), null, notification::NOTIFY_ERROR);
    }
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        majors::delete($id);
        redirect($baseurl, get_string('major_deleted', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('major_delete_confirm', 'local_darimaa', majors::name($major)),
        new \core\url($baseurl, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'edit') {
    $form = new major_form(new \core\url($baseurl, ['action' => 'edit']));
    if ($id) {
        $form->set_data($DB->get_record(majors::TABLE, ['id' => $id], '*', MUST_EXIST));
    }
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($data = $form->get_data()) {
        majors::save($data);
        redirect($baseurl, get_string('major_saved', 'local_darimaa'), null, notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($id ? 'major_edit' : 'major_add', 'local_darimaa'));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('majors', 'local_darimaa'));

$all = array_values(majors::get_all());
$counts = majors::count_applicants();
if (!$all) {
    echo $OUTPUT->notification(get_string('major_none', 'local_darimaa'), notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->head = [
        get_string('major_name', 'local_darimaa'),
        get_string('major_shortname', 'local_darimaa'),
        get_string('major_codeprefix', 'local_darimaa'),
        get_string('major_applicants', 'local_darimaa'),
        get_string('actions'),
    ];
    $table->attributes['class'] = 'generaltable';
    foreach ($all as $index => $major) {
        $link = static fn(string $act): \core\url => new \core\url($baseurl, [
            'action' => $act,
            'id' => $major->id,
            'sesskey' => sesskey(),
        ]);
        $icons = [];
        $icons[] = $OUTPUT->action_icon($link('edit'), new pix_icon('t/edit', get_string('edit')));
        $icons[] = $major->visible
            ? $OUTPUT->action_icon($link('hide'), new pix_icon('t/hide', get_string('hide')))
            : $OUTPUT->action_icon($link('show'), new pix_icon('t/show', get_string('show')));
        if ($index > 0) {
            $icons[] = $OUTPUT->action_icon($link('up'), new pix_icon('t/up', get_string('moveup')));
        }
        if ($index < count($all) - 1) {
            $icons[] = $OUTPUT->action_icon($link('down'), new pix_icon('t/down', get_string('movedown')));
        }
        if (empty($counts[$major->id])) {
            $icons[] = $OUTPUT->action_icon($link('delete'), new pix_icon('t/delete', get_string('delete')));
        }
        $name = majors::name($major);
        $table->data[] = [
            $major->visible ? $name : \core\output\html_writer::span($name, 'dimmed_text'),
            s($major->shortname),
            s((string) $major->codeprefix),
            $counts[$major->id] ?? 0,
            implode(' ', $icons),
        ];
    }
    echo \core\output\html_writer::table($table);
}

echo $OUTPUT->single_button(new \core\url($baseurl, ['action' => 'edit']), get_string('major_add', 'local_darimaa'));
echo $OUTPUT->footer();
