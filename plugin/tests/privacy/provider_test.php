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
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\metadata\types\external_location;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_darimaa\external\enrol_students;
use local_darimaa\external\find_students;
use local_darimaa\external\get_attention;
use local_darimaa\external\get_inactive_students;
use local_darimaa\external\get_quiz_topic_results;
use local_darimaa\external\get_user;
use local_darimaa\external\link_account;
use local_darimaa\external\preview_enrolment;
use local_darimaa\local\applicant_timeline;
use local_darimaa\local\applicants;
use local_darimaa\local\link_manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the privacy provider.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /**
     * Creates two users with linked Messenger accounts.
     *
     * @return \stdClass[] The two users.
     */
    private function create_linked_users(): array {
        $users = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        foreach ($users as $i => $user) {
            link_manager::link('messenger', link_manager::create_code($user->id, 'messenger'), 'psid-' . $i);
        }
        return $users;
    }

    /**
     * The metadata names every stored field and every item that leaves Moodle.
     */
    public function test_metadata_declares_stored_and_shared_data(): void {
        global $DB;

        $items = [];
        foreach (provider::get_metadata(new collection('local_darimaa'))->get_collection() as $item) {
            $items[$item->get_name()] = $item;
        }
        $this->assertEqualsCanonicalizing(
            [
                'local_darimaa_links', 'local_darimaa_qbatch', 'local_darimaa_qdraft', 'bot', 'chatapps', 'aiservice',
                'core_message', 'core_ai', 'core_question', 'local_darimaa_applicant', 'local_darimaa_appscore',
                'local_darimaa_appnote', 'core_files', 'local_darimaa_caption', 'local_darimaa_access', 'transcription',
            ],
            array_keys($items)
        );

        // The question and admission tables: every column except the ids and the links between records.
        $notdeclared = [
            'local_darimaa_qbatch' => ['id', 'categoryid', 'quizcmid'],
            'local_darimaa_qdraft' => ['id', 'batchid', 'twinof', 'sortorder', 'qtype', 'questionid'],
            'local_darimaa_applicant' => ['id'],
            'local_darimaa_appscore' => ['id', 'applicantid', 'sortorder'],
            'local_darimaa_appnote' => ['id', 'applicantid'],
            'local_darimaa_caption' => ['id', 'cmid', 'fileid', 'contenthash', 'attempts'],
            'local_darimaa_access' => ['id'],
        ];
        foreach ($notdeclared as $table => $left) {
            $this->assertInstanceOf(database_table::class, $items[$table]);
            $columns = array_diff(array_keys($DB->get_columns($table)), $left);
            $this->assertEqualsCanonicalizing($columns, array_keys($items[$table]->get_privacy_fields()), $table);
        }

        // Every column of the link table except the record id.
        $this->assertInstanceOf(database_table::class, $items['local_darimaa_links']);
        $columns = array_diff(array_keys($DB->get_columns('local_darimaa_links')), ['id']);
        $this->assertEqualsCanonicalizing($columns, array_keys($items['local_darimaa_links']->get_privacy_fields()));

        // What the web service functions give to the bot's server, and what the bot passes on to the chat app.
        $this->assertInstanceOf(external_location::class, $items['bot']);
        $botfields = array_keys($items['bot']->get_privacy_fields());
        $teacherreports = ['courses', 'studentcode', 'fullname', 'courseactivity', 'quizmarks', 'enrolpreview'];
        $this->assertEqualsCanonicalizing(
            array_merge(['firstname', 'timezone', 'isteacher', 'deadlines', 'missing', 'studentid'], $teacherreports),
            $botfields
        );
        $this->assertInstanceOf(external_location::class, $items['chatapps']);
        $chatfields = array_keys($items['chatapps']->get_privacy_fields());
        $this->assertEqualsCanonicalizing(array_merge(['firstname', 'deadlines', 'missing'], $teacherreports), $chatfields);

        // Every field the teacher reports return about a student is declared, for the bot and for the chat app.
        $declaredas = [
            'code' => 'studentcode',
            'fullname' => 'fullname',
            'lastaccess' => 'courseactivity',
            'dayssince' => 'courseactivity',
            'minutes' => 'courseactivity',
            'missing' => 'courseactivity',
            'inactive' => 'courseactivity',
            'percent' => 'quizmarks',
            'ungraded' => 'quizmarks',
            'topics' => 'quizmarks',
            'notattempted' => 'quizmarks',
            'quizaverage' => 'quizmarks',
            'weaktopics' => 'quizmarks',
            'signals' => 'courseactivity',
        ];
        foreach ([get_inactive_students::class, get_quiz_topic_results::class, get_attention::class] as $function) {
            foreach (array_keys($function::execute_returns()->keys['students']->content->keys) as $field) {
                $this->assertArrayHasKey($field, $declaredas, $function);
                $this->assertContains($declaredas[$field], $botfields, $field);
                $this->assertContains($declaredas[$field], $chatfields, $field);
            }
        }

        // The student search gives the bot the user id as well; the bot never passes it on to the chat app.
        $searchfields = array_keys(find_students::execute_returns()->keys['students']->content->keys);
        $this->assertEqualsCanonicalizing(['userid', 'code', 'fullname', 'courseid', 'coursename'], $searchfields);
        $this->assertNotContains('studentid', $chatfields);

        // The enrolment preview gives codes, and full names only of the students who can be enrolled;
        // enrolling returns numbers only.
        $categories = preview_enrolment::execute_returns()->keys['categories']->keys;
        $this->assertSame(['code', 'fullname'], array_keys($categories['toenrol']->content->keys));
        foreach (['enrolled', 'suspended', 'notfound', 'nologin', 'multiple', 'repeated'] as $category) {
            $this->assertInstanceOf(\core_external\external_value::class, $categories[$category]->content, $category);
        }
        $this->assertEqualsCanonicalizing(
            ['linked', 'changed', 'enrolled', 'toenrol', 'coursename'],
            array_keys(enrol_students::execute_returns()->keys)
        );

        // The AI service that makes captions gets the sound of a video and its language, nothing about students.
        $this->assertInstanceOf(external_location::class, $items['transcription']);
        $this->assertEqualsCanonicalizing(['audio', 'language'], array_keys($items['transcription']->get_privacy_fields()));
        $jobfields = array_keys(\local_darimaa\external\get_caption_jobs::execute_returns()->keys['jobs']->content->keys);
        $this->assertEqualsCanonicalizing(['id', 'filename', 'filesize', 'mimetype', 'language', 'url'], $jobfields);

        // The AI service gets the question and report numbers, never names or codes.
        $this->assertInstanceOf(external_location::class, $items['aiservice']);
        $this->assertEqualsCanonicalizing(['question', 'reports'], array_keys($items['aiservice']->get_privacy_fields()));

        // Every field about a person that the user functions return is declared for the bot.
        foreach ([get_user::class, link_account::class] as $function) {
            $returned = array_diff(array_keys($function::execute_returns()->keys), ['linked', 'linkurl']);
            $this->assertSame([], array_values(array_diff($returned, $botfields)), $function);
        }

        // Every description exists as a language string.
        $strings = get_string_manager();
        foreach ($items as $item) {
            $this->assertTrue($strings->string_exists($item->get_summary(), 'local_darimaa'), $item->get_summary());
            foreach ($item->get_privacy_fields() as $identifier) {
                $this->assertTrue($strings->string_exists($identifier, 'local_darimaa'), $identifier);
            }
        }
    }

    /**
     * The user context is found, exported and deleted for one user only.
     */
    public function test_export_and_delete_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $other] = $this->create_linked_users();
        $context = \core\context\user::instance($user->id);

        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertEquals([$context->id], $contextlist->get_contextids());

        $approved = new approved_contextlist($user, 'local_darimaa', [$context->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($context)->get_data([get_string('privacy:links', 'local_darimaa')]);
        $this->assertSame('messenger', $data->links[0]->channel);
        $this->assertSame('psid-0', $data->links[0]->externalid);

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('local_darimaa_links', ['userid' => $user->id]));
        $this->assertTrue($DB->record_exists('local_darimaa_links', ['userid' => $other->id]));
    }

    /**
     * Users are found in their context and deleted in bulk.
     */
    public function test_userlist_and_context_delete(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $other] = $this->create_linked_users();
        $context = \core\context\user::instance($user->id);

        $userlist = new userlist($context, 'local_darimaa');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());

        provider::delete_data_for_users(new approved_userlist($context, 'local_darimaa', [$user->id]));
        $this->assertFalse($DB->record_exists('local_darimaa_links', ['userid' => $user->id]));

        $othercontext = \core\context\user::instance($other->id);
        provider::delete_data_for_all_users_in_context($othercontext);
        $this->assertFalse($DB->record_exists('local_darimaa_links', ['userid' => $other->id]));
    }

    /**
     * A teacher's question drafts are found, exported and deleted in the course context.
     */
    public function test_question_drafts(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $other = $generator->create_and_enrol($course, 'editingteacher');
        $context = \core\context\course::instance($course->id);

        $batch = function (\stdClass $user) use ($DB, $course): int {
            $batchid = $DB->insert_record('local_darimaa_qbatch', (object) [
                'courseid' => $course->id,
                'userid' => $user->id,
                'lecture' => 'Лекц 3',
                'sourcetext' => '[]',
                'numquestions' => 1,
                'qtypes' => 'shortanswer',
                'status' => 'ready',
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
            $DB->insert_record('local_darimaa_qdraft', (object) [
                'batchid' => $batchid,
                'qtype' => 'shortanswer',
                'questiontext' => 'Эс гэж юу вэ?',
                'answers' => '[{"text":"Нэгж","correct":true,"feedback":""}]',
                'status' => 'draft',
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
            return $batchid;
        };
        $mine = $batch($teacher);
        $batch($other);

        $contexts = provider::get_contexts_for_userid($teacher->id)->get_contextids();
        $this->assertContains((string) $context->id, array_map('strval', $contexts));
        $userlist = new userlist($context, 'local_darimaa');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$teacher->id, $other->id], $userlist->get_userids());

        $approved = new approved_contextlist($teacher, 'local_darimaa', [$context->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($context)->get_data([get_string('privacy:questiondrafts', 'local_darimaa'), $mine]);
        $this->assertSame('Лекц 3', $data->lecture);
        $this->assertSame('Эс гэж юу вэ?', $data->drafts[0]->questiontext);

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('local_darimaa_qbatch', ['userid' => $teacher->id]));
        $this->assertSame(1, $DB->count_records('local_darimaa_qdraft'));

        provider::delete_data_for_users(new approved_userlist($context, 'local_darimaa', [$other->id]));
        $this->assertSame(0, $DB->count_records('local_darimaa_qbatch'));
        $this->assertSame(0, $DB->count_records('local_darimaa_qdraft'));

        $batch($teacher);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('local_darimaa_qbatch'));
        $this->assertSame(0, $DB->count_records('local_darimaa_qdraft'));
    }

    /**
     * The notes of admissions staff are found and exported in the system context, and deleting a staff
     * member takes them off their notes without deleting the invented applicant's timeline.
     */
    public function test_admissions_staff(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $major = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR']);
        $staff = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $nobody = $this->getDataGenerator()->create_user();
        $context = \core\context\system::instance();

        $applicant = $generator->create_applicant(['firstname' => 'Anu', 'lastname' => 'Boldova', 'majorid' => $major->id]);
        $added = applicants::create(
            (object) ['firstname' => 'Bat', 'lastname' => 'Dorjov', 'phone' => '0000 2222', 'majorid' => $major->id],
            [],
            applicants::SOURCE_STAFF,
            (int) $staff->id
        );
        applicant_timeline::add_note($applicant->id, $staff->id, 'Will bring the certificate.', 'reached');
        applicant_timeline::set_status($applicant->id, applicants::STATUS_CONTACTED, $staff->id);
        applicant_timeline::add_note($applicant->id, $other->id, 'Called again.', 'noanswer');

        $contexts = array_map('strval', provider::get_contexts_for_userid($staff->id)->get_contextids());
        $this->assertContains((string) $context->id, $contexts);
        $this->assertSame([], provider::get_contexts_for_userid($nobody->id)->get_contextids());
        $userlist = new userlist($context, 'local_darimaa');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$staff->id, $other->id], $userlist->get_userids());

        $approved = new approved_contextlist($staff, 'local_darimaa', [$context->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($context)->get_data([get_string('privacy:admissions', 'local_darimaa')]);
        $this->assertCount(2, $data->notes);
        $this->assertSame('Will bring the certificate.', $data->notes[0]->note);
        $this->assertSame('reached', $data->notes[0]->contactresult);
        $this->assertSame('contacted', $data->notes[1]->newvalue);
        $this->assertSame($added, $data->applicantsadded[0]->applicant);
        // The applicants are given by id only.
        $this->assertStringNotContainsString('Boldova', json_encode($data));

        provider::delete_data_for_user($approved);
        $this->assertSame(0, $DB->count_records('local_darimaa_appnote', ['userid' => $staff->id]));
        $this->assertSame(0, $DB->count_records('local_darimaa_applicant', ['createdby' => $staff->id]));
        $this->assertSame(3, $DB->count_records('local_darimaa_appnote'));
        $this->assertSame(1, $DB->count_records('local_darimaa_appnote', ['userid' => $other->id]));

        provider::delete_data_for_users(new approved_userlist($context, 'local_darimaa', [$other->id]));
        $this->assertSame(3, $DB->count_records('local_darimaa_appnote', ['userid' => 0]));

        applicant_timeline::add_note($applicant->id, $staff->id, 'One more.');
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(4, $DB->count_records('local_darimaa_appnote', ['userid' => 0]));
        $this->assertSame(2, $DB->count_records('local_darimaa_applicant'));
    }

    /**
     * Captions belong to the course and keep the teachers who asked for and published them; a captions mark is
     * in the student's context, with the teacher who set it.
     */
    public function test_captions(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $publisher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $coursecontext = \core\context\course::instance($course->id);
        $studentcontext = \core\context\user::instance($student->id);

        $DB->insert_record('local_darimaa_caption', (object) [
            'courseid' => $course->id,
            'cmid' => 1,
            'fileid' => 1,
            'contenthash' => sha1('video'),
            'filename' => 'lecture1.mp4',
            'language' => 'mn',
            'userid' => $teacher->id,
            'status' => 'approved',
            'cues' => json_encode([['s' => 0, 'e' => 1000, 't' => 'Сайн байна уу']]),
            'approvedby' => $publisher->id,
            'timeapproved' => 2000,
            'timecreated' => 1000,
            'timemodified' => 2000,
        ]);
        \local_darimaa\local\caption_access::save($coursecontext, [$student->id => true], (int) $teacher->id);

        // The teacher has data in the course and in the student's context; the student only in their own.
        $this->assertEqualsCanonicalizing(
            [$coursecontext->id, $studentcontext->id],
            provider::get_contexts_for_userid($teacher->id)->get_contextids()
        );
        $this->assertEquals([$coursecontext->id], provider::get_contexts_for_userid($publisher->id)->get_contextids());
        $this->assertEquals([$studentcontext->id], provider::get_contexts_for_userid($student->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid($other->id)->get_contextids());

        $userlist = new userlist($coursecontext, 'local_darimaa');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$teacher->id, $publisher->id], $userlist->get_userids());
        $userlist = new userlist($studentcontext, 'local_darimaa');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$student->id, $teacher->id], $userlist->get_userids());

        // The teacher's export names the video, not the text, and the mark they set.
        $this->export_context_data_for_user($teacher->id, $coursecontext, 'local_darimaa');
        $data = writer::with_context($coursecontext)->get_data([get_string('privacy:captions', 'local_darimaa')]);
        $this->assertSame('lecture1.mp4', $data->captions[0]->filename);
        $this->assertObjectNotHasProperty('cues', $data->captions[0]);
        $this->export_context_data_for_user($student->id, $studentcontext, 'local_darimaa');
        $mark = writer::with_context($studentcontext)->get_data([get_string('privacy:captionsmark', 'local_darimaa')]);
        $this->assertSame(get_string('yes'), $mark->captions);

        // Deleting the teacher keeps the captions and the mark, without the teacher.
        $contexts = [$coursecontext->id, $studentcontext->id];
        provider::delete_data_for_user(new approved_contextlist($teacher, 'local_darimaa', $contexts));
        $caption = $DB->get_record('local_darimaa_caption', []);
        $this->assertEquals(0, $caption->userid);
        $this->assertEquals($publisher->id, $caption->approvedby);
        $this->assertEquals(0, $DB->get_field('local_darimaa_access', 'setby', ['userid' => $student->id]));

        provider::delete_data_for_users(new approved_userlist($coursecontext, 'local_darimaa', [$publisher->id]));
        $this->assertEquals(0, $DB->get_field('local_darimaa_caption', 'approvedby', []));
        $this->assertSame(1, $DB->count_records('local_darimaa_caption'));

        // Deleting the student removes the mark.
        provider::delete_data_for_user(new approved_contextlist($student, 'local_darimaa', [$studentcontext->id]));
        $this->assertSame(0, $DB->count_records('local_darimaa_access'));
    }
}
