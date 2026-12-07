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
 * The public admission form. Anybody can send it while admissions are open, without logging in.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_darimaa\form\apply_form;
use local_darimaa\local\admissions;
use local_darimaa\local\applicants;
use local_darimaa\local\majors;
use local_darimaa\local\rate_limiter;

// The form is for visitors without an account, so the page does not ask them to log in.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require(__DIR__ . '/../../config.php');

$url = new \core\url('/local/darimaa/apply.php');
$PAGE->set_context(\core\context\system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('admission_form', 'local_darimaa'));
$PAGE->set_heading(format_string($SITE->fullname, true, ['context' => \core\context\system::instance()]));

/**
 * Shows a page with one message and stops.
 *
 * @param string $message The message.
 * @param string $type The notification type.
 */
function local_darimaa_apply_message(string $message, string $type): void {
    global $OUTPUT;
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('admission_form', 'local_darimaa'));
    echo $OUTPUT->notification($message, $type, false);
    echo $OUTPUT->footer();
    exit;
}

// The thank-you page says nothing about the form that was sent, or about anybody else.
if (optional_param('sent', 0, PARAM_BOOL)) {
    local_darimaa_apply_message(get_string('admission_thanks', 'local_darimaa'), notification::NOTIFY_SUCCESS);
}
if (!admissions::is_open()) {
    local_darimaa_apply_message(get_string('admission_closed', 'local_darimaa'), notification::NOTIFY_INFO);
}
if (!majors::get_menu()) {
    local_darimaa_apply_message(get_string('admission_nomajors', 'local_darimaa'), notification::NOTIFY_INFO);
}
$ip = getremoteaddr();
if (rate_limiter::is_limited($ip)) {
    local_darimaa_apply_message(get_string('admission_toomany', 'local_darimaa'), notification::NOTIFY_WARNING);
}

$form = new apply_form($url);
if ($data = $form->get_data()) {
    $certificate = $form->get_certificate();
    applicants::submit($data, $ip, $certificate['path'] ?? null, $certificate['name'] ?? '');
    redirect(new \core\url($url, ['sent' => 1]));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('admission_form', 'local_darimaa'));
echo admissions::intro();
$form->display();
echo $OUTPUT->footer();
