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

namespace local_darimaa\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the Teacher & Student Assistant.
 *
 * The plugin stores which chat app account belongs to which user, and the questions a
 * teacher drafted from a lecture with Moodle's AI (in the course context). Reminders are
 * stored by the Moodle messaging system and the event log. The reports for teachers
 * store nothing: they read course and quiz data and send it to the bot.
 *
 * Admission applicants are not Moodle users, so their data has no user to export it for. Admissions
 * staff are users: the notes they write and the applicants they add are theirs, in the system context.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the personal data the plugin stores or sends out.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_darimaa_links', [
            'userid' => 'privacy:metadata:links:userid',
            'channel' => 'privacy:metadata:links:channel',
            'externalid' => 'privacy:metadata:links:externalid',
            'code' => 'privacy:metadata:links:code',
            'codeexpires' => 'privacy:metadata:links:codeexpires',
            'timecreated' => 'privacy:metadata:links:timecreated',
            'timemodified' => 'privacy:metadata:links:timemodified',
        ], 'privacy:metadata:links');

        // What the web service functions give to the assistant bot's server.
        $collection->add_external_location_link('bot', [
            'firstname' => 'privacy:metadata:bot:firstname',
            'timezone' => 'privacy:metadata:bot:timezone',
            'isteacher' => 'privacy:metadata:bot:isteacher',
            'deadlines' => 'privacy:metadata:bot:deadlines',
            'missing' => 'privacy:metadata:bot:missing',
            // The reports a linked teacher can ask for are about the students of their courses.
            'courses' => 'privacy:metadata:bot:courses',
            'studentcode' => 'privacy:metadata:bot:studentcode',
            'fullname' => 'privacy:metadata:bot:fullname',
            'courseactivity' => 'privacy:metadata:bot:courseactivity',
            'quizmarks' => 'privacy:metadata:bot:quizmarks',
            'studentid' => 'privacy:metadata:bot:studentid',
            'enrolpreview' => 'privacy:metadata:bot:enrolpreview',
        ], 'privacy:metadata:bot');

        // What the bot passes on to the chat app when it answers.
        $collection->add_external_location_link('chatapps', [
            'firstname' => 'privacy:metadata:chatapps:firstname',
            'deadlines' => 'privacy:metadata:chatapps:deadlines',
            'missing' => 'privacy:metadata:chatapps:missing',
            'courses' => 'privacy:metadata:chatapps:courses',
            'studentcode' => 'privacy:metadata:chatapps:studentcode',
            'fullname' => 'privacy:metadata:chatapps:fullname',
            'courseactivity' => 'privacy:metadata:chatapps:courseactivity',
            'quizmarks' => 'privacy:metadata:chatapps:quizmarks',
            'enrolpreview' => 'privacy:metadata:chatapps:enrolpreview',
        ], 'privacy:metadata:chatapps');

        // What the bot sends an AI service when the site turns its AI helper on.
        $collection->add_external_location_link('aiservice', [
            'question' => 'privacy:metadata:aiservice:question',
            'reports' => 'privacy:metadata:aiservice:reports',
        ], 'privacy:metadata:aiservice');

        // Questions a teacher drafts from a lecture with Moodle's AI.
        $collection->add_database_table('local_darimaa_qbatch', [
            'courseid' => 'privacy:metadata:qbatch:courseid',
            'userid' => 'privacy:metadata:qbatch:userid',
            'lecture' => 'privacy:metadata:qbatch:lecture',
            'sourcetext' => 'privacy:metadata:qbatch:sourcetext',
            'numquestions' => 'privacy:metadata:qbatch:numquestions',
            'qtypes' => 'privacy:metadata:qbatch:qtypes',
            'status' => 'privacy:metadata:qbatch:status',
            'error' => 'privacy:metadata:qbatch:error',
            'timecreated' => 'privacy:metadata:qbatch:timecreated',
            'timemodified' => 'privacy:metadata:qbatch:timemodified',
        ], 'privacy:metadata:qbatch');
        $collection->add_database_table('local_darimaa_qdraft', [
            'questiontext' => 'privacy:metadata:qdraft:questiontext',
            'answers' => 'privacy:metadata:qdraft:answers',
            'explanation' => 'privacy:metadata:qdraft:explanation',
            'excerpt' => 'privacy:metadata:qdraft:excerpt',
            'sectionlabel' => 'privacy:metadata:qdraft:sectionlabel',
            'status' => 'privacy:metadata:qdraft:status',
            'timecreated' => 'privacy:metadata:qdraft:timecreated',
            'timemodified' => 'privacy:metadata:qdraft:timemodified',
        ], 'privacy:metadata:qdraft');

        // Admission applicants. They are not Moodle users; staff user ids are kept with the notes they write.
        $collection->add_database_table('local_darimaa_applicant', [
            'admissionyear' => 'privacy:metadata:applicant:admissionyear',
            'majorid' => 'privacy:metadata:applicant:majorid',
            'lastname' => 'privacy:metadata:applicant:lastname',
            'firstname' => 'privacy:metadata:applicant:firstname',
            'phone' => 'privacy:metadata:applicant:phone',
            'email' => 'privacy:metadata:applicant:email',
            'school' => 'privacy:metadata:applicant:school',
            'city' => 'privacy:metadata:applicant:city',
            'status' => 'privacy:metadata:applicant:status',
            'chance' => 'privacy:metadata:applicant:chance',
            'source' => 'privacy:metadata:applicant:source',
            'consent' => 'privacy:metadata:applicant:consent',
            'createdby' => 'privacy:metadata:applicant:createdby',
            'timecreated' => 'privacy:metadata:applicant:timecreated',
            'timemodified' => 'privacy:metadata:applicant:timemodified',
        ], 'privacy:metadata:applicant');
        $collection->add_database_table('local_darimaa_appscore', [
            'subject' => 'privacy:metadata:appscore:subject',
            'score' => 'privacy:metadata:appscore:score',
        ], 'privacy:metadata:appscore');
        $collection->add_database_table('local_darimaa_appnote', [
            'userid' => 'privacy:metadata:appnote:userid',
            'type' => 'privacy:metadata:appnote:type',
            'contactresult' => 'privacy:metadata:appnote:contactresult',
            'oldvalue' => 'privacy:metadata:appnote:oldvalue',
            'newvalue' => 'privacy:metadata:appnote:newvalue',
            'note' => 'privacy:metadata:appnote:note',
            'timecreated' => 'privacy:metadata:appnote:timecreated',
        ], 'privacy:metadata:appnote');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:corefiles');

        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:coremessage');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:coreai');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:corequestion');

        return $collection;
    }

    /**
     * Returns the contexts with data about a user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {local_darimaa_links} l
               JOIN {context} ctx ON ctx.instanceid = l.userid AND ctx.contextlevel = :contextlevel
              WHERE l.userid = :userid",
            ['contextlevel' => CONTEXT_USER, 'userid' => $userid]
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {local_darimaa_qbatch} b
               JOIN {context} ctx ON ctx.instanceid = b.courseid AND ctx.contextlevel = :contextlevel
              WHERE b.userid = :userid",
            ['contextlevel' => CONTEXT_COURSE, 'userid' => $userid]
        );
        if (self::is_admissions_staff($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Adds the users who have data in a context.
     *
     * @param userlist $userlist The list to add to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \core\context\system) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {local_darimaa_appnote} WHERE userid <> 0', []);
            $userlist->add_from_sql('createdby', 'SELECT createdby FROM {local_darimaa_applicant} WHERE createdby <> 0', []);
            return;
        }
        if ($context instanceof \core\context\course) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_darimaa_qbatch} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]
            );
            return;
        }
        if (!$context instanceof \core\context\user) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_darimaa_links} WHERE userid = :userid',
            ['userid' => $context->instanceid]
        );
    }

    /**
     * Exports a user's chat app links.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \core\context\course) {
                self::export_question_drafts($context, $userid);
                continue;
            }
            if ($context instanceof \core\context\system) {
                self::export_admissions_work($context, $userid);
                continue;
            }
            if (!$context instanceof \core\context\user || (int) $context->instanceid !== $userid) {
                continue;
            }

            $links = [];
            foreach ($DB->get_records('local_darimaa_links', ['userid' => $userid], 'channel') as $link) {
                $links[] = (object) [
                    'channel' => $link->channel,
                    'externalid' => (string) $link->externalid,
                    'timecreated' => transform::datetime($link->timecreated),
                    'timemodified' => transform::datetime($link->timemodified),
                ];
            }
            if ($links) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:links', 'local_darimaa')],
                    (object) ['links' => $links]
                );
            }
        }
    }

    /**
     * Deletes all data in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if ($context instanceof \core\context\user) {
            $DB->delete_records('local_darimaa_links', ['userid' => $context->instanceid]);
        }
        if ($context instanceof \core\context\course) {
            self::delete_batches('courseid = :courseid', ['courseid' => $context->instanceid]);
        }
        if ($context instanceof \core\context\system) {
            // The applicants are not users: their records stay, without the staff members.
            $DB->set_field_select('local_darimaa_appnote', 'userid', 0, 'userid <> 0');
            $DB->set_field_select('local_darimaa_applicant', 'createdby', 0, 'createdby <> 0');
        }
    }

    /**
     * Deletes a user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \core\context\user && (int) $context->instanceid === $userid) {
                $DB->delete_records('local_darimaa_links', ['userid' => $userid]);
            }
            if ($context instanceof \core\context\course) {
                self::delete_batches(
                    'courseid = :courseid AND userid = :userid',
                    ['courseid' => $context->instanceid, 'userid' => $userid]
                );
            }
            if ($context instanceof \core\context\system) {
                self::forget_admissions_staff([$userid]);
            }
        }
    }

    /**
     * Deletes the data of several users in a context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        if ($context instanceof \core\context\user && in_array((int) $context->instanceid, $userlist->get_userids())) {
            $DB->delete_records('local_darimaa_links', ['userid' => $context->instanceid]);
        }
        if ($context instanceof \core\context\course && $userlist->get_userids()) {
            [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            self::delete_batches("courseid = :courseid AND userid $insql", $params + ['courseid' => $context->instanceid]);
        }
        if ($context instanceof \core\context\system && $userlist->get_userids()) {
            self::forget_admissions_staff($userlist->get_userids());
        }
    }

    /**
     * Whether a user wrote to the timeline of an applicant or added one.
     *
     * @param int $userid The user.
     * @return bool
     */
    private static function is_admissions_staff(int $userid): bool {
        global $DB;
        return $DB->record_exists('local_darimaa_appnote', ['userid' => $userid]) ||
            $DB->record_exists('local_darimaa_applicant', ['createdby' => $userid]);
    }

    /**
     * Exports what a staff member wrote about applicants and which applicants they added. The applicants
     * are given by id only: their data is not the staff member's.
     *
     * @param \core\context\system $context The system context.
     * @param int $userid The staff member.
     */
    private static function export_admissions_work(\core\context\system $context, int $userid): void {
        global $DB;

        $notes = [];
        foreach ($DB->get_records('local_darimaa_appnote', ['userid' => $userid], 'timecreated, id') as $note) {
            $notes[] = (object) [
                'applicant' => (int) $note->applicantid,
                'type' => $note->type,
                'contactresult' => (string) $note->contactresult,
                'oldvalue' => (string) $note->oldvalue,
                'newvalue' => (string) $note->newvalue,
                'note' => (string) $note->note,
                'timecreated' => transform::datetime($note->timecreated),
            ];
        }
        $added = [];
        foreach ($DB->get_records('local_darimaa_applicant', ['createdby' => $userid], 'id', 'id, timecreated') as $applicant) {
            $added[] = (object) [
                'applicant' => (int) $applicant->id,
                'timecreated' => transform::datetime($applicant->timecreated),
            ];
        }
        if ($notes || $added) {
            writer::with_context($context)->export_data(
                [get_string('privacy:admissions', 'local_darimaa')],
                (object) ['notes' => $notes, 'applicantsadded' => $added]
            );
        }
    }

    /**
     * Takes staff members off the notes they wrote and the applicants they added. The notes stay:
     * they are the record of the applicant, not of the staff member.
     *
     * @param int[] $userids The staff members.
     */
    private static function forget_admissions_staff(array $userids): void {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->set_field_select('local_darimaa_appnote', 'userid', 0, "userid $insql", $params);
        $DB->set_field_select('local_darimaa_applicant', 'createdby', 0, "createdby $insql", $params);
    }

    /**
     * Exports the question drafts a teacher made in a course.
     *
     * @param \core\context\course $context The course context.
     * @param int $userid The teacher.
     */
    private static function export_question_drafts(\core\context\course $context, int $userid): void {
        global $DB;

        $batches = $DB->get_records('local_darimaa_qbatch', ['courseid' => $context->instanceid, 'userid' => $userid], 'id');
        foreach ($batches as $batch) {
            $drafts = [];
            foreach ($DB->get_records('local_darimaa_qdraft', ['batchid' => $batch->id], 'sortorder, id') as $draft) {
                $drafts[] = (object) [
                    'qtype' => $draft->qtype,
                    'twin' => transform::yesno(!empty($draft->twinof)),
                    'questiontext' => $draft->questiontext,
                    'answers' => json_decode($draft->answers),
                    'explanation' => (string) $draft->explanation,
                    'excerpt' => (string) $draft->excerpt,
                    'sectionlabel' => (string) $draft->sectionlabel,
                    'status' => $draft->status,
                    'timecreated' => transform::datetime($draft->timecreated),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:questiondrafts', 'local_darimaa'), $batch->id],
                (object) [
                    'lecture' => $batch->lecture,
                    'numquestions' => $batch->numquestions,
                    'qtypes' => $batch->qtypes,
                    'status' => $batch->status,
                    'error' => (string) $batch->error,
                    'timecreated' => transform::datetime($batch->timecreated),
                    'drafts' => $drafts,
                ]
            );
        }
    }

    /**
     * Deletes question batches and their drafts.
     *
     * @param string $where The batches to delete, SQL on local_darimaa_qbatch.
     * @param array $params The parameters.
     */
    private static function delete_batches(string $where, array $params): void {
        global $DB;

        $batchids = $DB->get_fieldset_select('local_darimaa_qbatch', 'id', $where, $params);
        if ($batchids) {
            $DB->delete_records_list('local_darimaa_qdraft', 'batchid', $batchids);
            $DB->delete_records_list('local_darimaa_qbatch', 'id', $batchids);
        }
    }
}
