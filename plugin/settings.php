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
 * Site settings for the Teacher & Student Assistant.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The admissions pages have their own place in the site administration, so that admissions staff,
// who may not manage the site, can reach the pages their capability allows.
$ADMIN->add('root', new admin_category('local_darimaa_admissions', new lang_string('admissions', 'local_darimaa')));
$ADMIN->add('local_darimaa_admissions', new admin_externalpage(
    'local_darimaa_applicants',
    new lang_string('applicants', 'local_darimaa'),
    new \core\url('/local/darimaa/applicants.php'),
    'local/darimaa:manageadmissions'
));
$ADMIN->add('local_darimaa_admissions', new admin_externalpage(
    'local_darimaa_emailtemplates',
    new lang_string('emailtemplates', 'local_darimaa'),
    new \core\url('/local/darimaa/emailtemplates.php'),
    'local/darimaa:manageadmissions'
));

// The training manager sets up the courses of a semester from the student information system.
$ADMIN->add('courses', new admin_externalpage(
    'local_darimaa_sissync',
    new lang_string('sis_sync', 'local_darimaa'),
    new \core\url('/local/darimaa/sis.php'),
    'local/darimaa:syncsis'
));

if ($hassiteconfig) {
    $sis = new admin_settingpage('local_darimaa_sis', new lang_string('sis_settings', 'local_darimaa'));
    $ADMIN->add('courses', $sis);
    if ($ADMIN->fulltree) {
        $sis->add(new admin_setting_configtext(
            'local_darimaa/sisurl',
            new lang_string('sis_url', 'local_darimaa'),
            new lang_string('sis_url_desc', 'local_darimaa'),
            '',
            PARAM_URL
        ));
        $sis->add(new admin_setting_configpasswordunmask(
            'local_darimaa/sistoken',
            new lang_string('sis_token', 'local_darimaa'),
            new lang_string('sis_token_desc', 'local_darimaa'),
            ''
        ));
        $sis->add(new admin_setting_configselect(
            'local_darimaa/sisteachercodefield',
            new lang_string('sis_teachercodefield', 'local_darimaa'),
            new lang_string('sis_teachercodefield_desc', 'local_darimaa'),
            \local_darimaa\local\student_code::DEFAULT_FIELD,
            \local_darimaa\local\student_code::get_choices()
        ));
        $sis->add(new admin_setting_configselect(
            'local_darimaa/siscategory',
            new lang_string('sis_category', 'local_darimaa'),
            new lang_string('sis_category_desc', 'local_darimaa'),
            0,
            [0 => get_string('sis_category_top', 'local_darimaa')] + core_course_category::make_categories_list()
        ));
        $sis->add(new admin_setting_configcheckbox(
            'local_darimaa/siscreateusers',
            new lang_string('sis_createusers', 'local_darimaa'),
            new lang_string('sis_createusers_desc', 'local_darimaa'),
            0
        ));
    }

    $ADMIN->add('local_darimaa_admissions', new admin_externalpage(
        'local_darimaa_majors',
        new lang_string('majors', 'local_darimaa'),
        new \core\url('/local/darimaa/majors.php')
    ));

    $admission = new admin_settingpage('local_darimaa_admission', new lang_string('admissionsettings', 'local_darimaa'));
    $ADMIN->add('local_darimaa_admissions', $admission);
    if ($ADMIN->fulltree) {
        $admission->add(new admin_setting_configcheckbox(
            'local_darimaa/admissionsopen',
            new lang_string('admissionsopen', 'local_darimaa'),
            new lang_string('admissionsopen_desc', 'local_darimaa'),
            0
        ));
        $admission->add(new admin_setting_configtext(
            'local_darimaa/admissionyear',
            new lang_string('admissionyear', 'local_darimaa'),
            new lang_string('admissionyear_desc', 'local_darimaa'),
            \local_darimaa\local\admissions::default_year(),
            PARAM_INT,
            6
        ));
        $admission->add(new admin_setting_confightmleditor(
            'local_darimaa/admissionintro',
            new lang_string('admissionintro', 'local_darimaa'),
            new lang_string('admissionintro_desc', 'local_darimaa'),
            ''
        ));
        $admission->add(new admin_setting_configtextarea(
            'local_darimaa/admissionconsent',
            new lang_string('admissionconsent', 'local_darimaa'),
            new lang_string('admissionconsent_desc', 'local_darimaa'),
            get_string('admissionconsent_default', 'local_darimaa'),
            PARAM_TEXT
        ));
        $admission->add(new admin_setting_configtext(
            'local_darimaa/admissionmaxmb',
            new lang_string('admissionmaxmb', 'local_darimaa'),
            new lang_string('admissionmaxmb_desc', 'local_darimaa'),
            \local_darimaa\local\admissions::DEFAULT_MAX_MB,
            PARAM_INT,
            4
        ));
    }

    $settings = new admin_settingpage('local_darimaa', new lang_string('pluginname', 'local_darimaa'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configtextarea(
            'local_darimaa/defaultmessage',
            new lang_string('defaultmessage', 'local_darimaa'),
            new lang_string('defaultmessage_desc', 'local_darimaa'),
            get_string('defaultmessage_text', 'local_darimaa'),
            PARAM_TEXT
        ));

        $settings->add(new admin_setting_configselect(
            'local_darimaa/reminderchannel',
            new lang_string('reminderchannel', 'local_darimaa'),
            new lang_string('reminderchannel_desc', 'local_darimaa'),
            'teacher',
            [
                'teacher' => new lang_string('reminderchannel_teacher', 'local_darimaa'),
                'chat' => new lang_string('reminderchannel_chat', 'local_darimaa'),
                'notification' => new lang_string('reminderchannel_notification', 'local_darimaa'),
                'both' => new lang_string('reminderchannel_both', 'local_darimaa'),
            ]
        ));

        $settings->add(new admin_setting_configtext(
            'local_darimaa/messengerlink',
            new lang_string('messengerlink', 'local_darimaa'),
            new lang_string('messengerlink_desc', 'local_darimaa'),
            '',
            PARAM_URL
        ));

        $settings->add(new admin_setting_configtext(
            'local_darimaa/telegrambot',
            new lang_string('telegrambot', 'local_darimaa'),
            new lang_string('telegrambot_desc', 'local_darimaa'),
            '',
            PARAM_TEXT
        ));

        $settings->add(new admin_setting_configselect(
            'local_darimaa/studentcodefield',
            new lang_string('studentcodefield', 'local_darimaa'),
            new lang_string('studentcodefield_desc', 'local_darimaa'),
            \local_darimaa\local\student_code::DEFAULT_FIELD,
            \local_darimaa\local\student_code::get_choices()
        ));

        $settings->add(new admin_setting_configtext(
            'local_darimaa/lecturemaxmb',
            new lang_string('lecturemaxmb', 'local_darimaa'),
            new lang_string('lecturemaxmb_desc', 'local_darimaa'),
            \local_darimaa\local\lecture_text::DEFAULT_MAX_MB,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_darimaa/lecturemaxchars',
            new lang_string('lecturemaxchars', 'local_darimaa'),
            new lang_string('lecturemaxchars_desc', 'local_darimaa'),
            \local_darimaa\local\lecture_text::DEFAULT_MAX_CHARS,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_darimaa/sessiontimeout',
            new lang_string('sessiontimeout', 'local_darimaa'),
            new lang_string('sessiontimeout_desc', 'local_darimaa'),
            30,
            PARAM_INT
        ));
    }
}
