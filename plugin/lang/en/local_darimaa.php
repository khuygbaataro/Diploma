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
 * English strings for the Teacher & Student Assistant.
 *
 * @package    local_darimaa
 * @category   string
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['anonymous'] = 'Anonymous submissions';
$string['app_messenger'] = 'Messenger';
$string['app_telegram'] = 'Telegram';
$string['atrisk'] = 'Students who need attention';
$string['atrisk_days'] = 'Away after';
$string['atrisk_daysago'] = '{$a} days ago';
$string['atrisk_daysoption'] = '{$a} days';
$string['atrisk_hours'] = '≈ {$a} h';
$string['atrisk_intro'] = 'Students with at least one warning sign: no visit to the course for {$a->days} days or more, an assignment past its due date and not submitted, a closed quiz they did not attempt, or quiz results below {$a->percent}%. The signs are hints for a conversation, not a judgement.';
$string['atrisk_lastaccess'] = 'Last visit';
$string['atrisk_missing'] = 'Missing assignments';
$string['atrisk_nolastaccess'] = 'This site hides when students last visited a course, so visits are not checked.';
$string['atrisk_none'] = 'No student shows a warning sign.';
$string['atrisk_notattempted'] = 'Skipped quizzes';
$string['atrisk_note'] = 'Time in the course is an estimate from the site\'s logs. Only quizzes that at least one student finished are looked at, and a quiz counts as skipped only after it has closed.';
$string['atrisk_quizaverage'] = 'Quiz average';
$string['atrisk_showall'] = 'Show all students';
$string['atrisk_showflagged'] = 'Show only students with warning signs';
$string['atrisk_signals'] = 'Warning signs';
$string['atrisk_student'] = 'Student';
$string['atrisk_time'] = 'Time in the course';
$string['atrisk_weaktopics'] = 'Weak topics';
$string['back'] = 'Back to all assignments';
$string['channel'] = 'Send as';
$string['channel_both'] = 'Both: Moodle notification and chat message';
$string['channel_chat'] = 'Moodle chat message from you';
$string['channel_help'] = 'A Moodle notification shows under the bell, and the student also gets it by email when their notification settings allow it. A chat message comes from you in the student\'s Moodle chat, where the student can answer you. Moodle only lets you message students whose privacy settings allow it.';
$string['channel_notification'] = 'Moodle notification (bell and email)';
$string['chatnotpossible'] = 'Moodle chat messages cannot be sent: site messaging is off, or you may not send messages.';
$string['darimaa:botaccess'] = 'Use the assistant bot\'s web services (only for the bot\'s service account)';
$string['darimaa:generatequestions'] = 'Draft quiz questions from lectures with Moodle\'s AI';
$string['darimaa:sendreminders'] = 'Send reminders to students who have not submitted';
$string['defaultmessage'] = 'Default reminder message';
$string['defaultmessage_desc'] = 'The text teachers start from. They can change it before sending. You can use these placeholders: {firstname}, {lastname}, {assignment}, {course}, {duedate}, {link}.';
$string['defaultmessage_text'] = 'Hello {firstname},

We have not received your submission for "{assignment}" in {course} yet.

Due date: {duedate}
Submit here: {link}';
$string['draft_error_emptyanswer'] = 'An answer is empty.';
$string['draft_error_many'] = 'A multiple choice question with several answers needs 2 to 5 correct answers and at least one wrong one.';
$string['draft_error_one'] = 'A multiple choice question with one answer needs exactly one correct answer and at least one wrong one.';
$string['draft_error_pairs'] = 'A matching question needs at least three pairs, each with both sides filled in.';
$string['draft_error_question'] = 'The question text is empty.';
$string['draft_error_shortanswer'] = 'A short answer question needs at least one accepted answer; every answer counts as correct.';
$string['draft_error_type'] = 'Unknown question type.';
$string['duedate'] = 'Due date';
$string['duedateis'] = 'Due date: {$a}';
$string['enrol'] = 'Enrol students by code';
$string['enrol_category'] = 'Result';
$string['enrol_category_enrolled'] = 'Already enrolled';
$string['enrol_category_multiple'] = 'More than one account has this code (not enrolled)';
$string['enrol_category_nologin'] = 'Account suspended or cannot log in (not enrolled)';
$string['enrol_category_notfound'] = 'No account has this code';
$string['enrol_category_repeated'] = 'Repeated in the list';
$string['enrol_category_suspended'] = 'Enrolment suspended or ended (left as it is)';
$string['enrol_category_toenrol'] = 'To enrol';
$string['enrol_changed'] = 'The list gives a different result than the preview you saw, so nobody was enrolled. Check the new preview.';
$string['enrol_codelist'] = 'Codes';
$string['enrol_codes'] = 'Student codes';
$string['enrol_confirm'] = 'Enrol {$a} students';
$string['enrol_count'] = 'Number';
$string['enrol_done'] = '{$a} students are enrolled in the course.';
$string['enrol_group'] = 'Add to group';
$string['enrol_intogroup'] = 'They will also be added to the group {$a}.';
$string['enrol_intro'] = 'Paste the student codes of students who already have an account, for example a column copied from Excel. New lines, commas, spaces and tabs separate the codes. At most {$a} codes at a time. You see who would be enrolled before anything changes. They are enrolled as students with manual enrolment. No account is created, and students who are already in the course are left as they are.';
$string['enrol_nogroup'] = 'No group';
$string['enrol_nomanual'] = 'This course has no active manual enrolment method, so nobody can be enrolled here. Ask the site administrator to add or turn on manual enrolments in this course.';
$string['enrol_nothing'] = 'Nobody in the list can be enrolled.';
$string['enrol_preview'] = 'Preview';
$string['enrol_toomany'] = 'The list has more than {$a} codes. Paste at most {$a} codes at a time.';
$string['eventreminderssent'] = 'Reminders sent';
$string['eventstudentsenrolled'] = 'Students enrolled by code';
$string['lecture'] = 'Lecture text';
$string['lecture_intro'] = 'Choose a PDF or PowerPoint (.pptx) file from the File and Folder activities of this course, or paste the lecture text. The text is read into slides or pages, so that questions can be made from it later. Files up to {$a->mb} MB and the first {$a->chars} characters are read. Nothing is saved.';
$string['lecture_nofiles'] = 'This course has no PDF or PowerPoint files in File or Folder activities that you can see. You can paste the text instead.';
$string['lecture_notes'] = 'Speaker notes';
$string['lecture_page'] = 'Page {$a}';
$string['lecture_part'] = 'Part {$a}';
$string['lecture_pastedtext'] = 'Paste text';
$string['lecture_read'] = 'Read the lecture';
$string['lecture_reason_notext'] = 'No text was found. A scanned PDF holds pictures of the pages and no text: save the lecture from Word or PowerPoint as PDF, or paste the text.';
$string['lecture_reason_oldformat'] = 'This is an old PowerPoint file (.ppt). Open it in PowerPoint, save it as .pptx and upload it again.';
$string['lecture_reason_protected'] = 'This file is protected with a password. Save a copy without the password and upload it again.';
$string['lecture_reason_toolarge'] = 'This file is larger than the limit the site administrator set for lecture files.';
$string['lecture_reason_unreadable'] = 'This file could not be read. It may be damaged, or its type does not match its name.';
$string['lecture_reason_unsupported'] = 'Only PDF and PowerPoint (.pptx) files can be read.';
$string['lecture_sections'] = '{$a->sections} sections, {$a->chars} characters';
$string['lecture_slide'] = 'Slide {$a}';
$string['lecture_source'] = 'Lecture';
$string['lecture_truncated'] = 'The lecture is longer than {$a} characters. Only the first {$a} characters are used.';
$string['lecturemaxchars'] = 'Lecture text: most characters';
$string['lecturemaxchars_desc'] = 'The most characters read from one lecture. Longer text is cut, and the teacher sees a notice.';
$string['lecturemaxmb'] = 'Lecture text: largest file (MB)';
$string['lecturemaxmb_desc'] = 'Lecture files larger than this are not read.';
$string['linkaccount'] = 'Connect {$a}';
$string['linkcode'] = 'Your code';
$string['linkcodeinstructions'] = 'Send this code to the Teacher & Student Assistant in {$a->app}. It works once and expires in {$a->minutes} minutes.';
$string['linked'] = 'Your {$a} account is connected to the Teacher & Student Assistant.';
$string['linkheading'] = 'Chat app connection';
$string['linkintro'] = 'Connect a chat app to ask the Teacher & Student Assistant about your deadlines. Get a code here, then send it to the assistant in the chat app.';
$string['message'] = 'Message';
$string['message_help'] = 'These placeholders are replaced for each student: {firstname}, {lastname}, {assignment}, {course}, {duedate} and {link}. The due date includes any extension or override the student has.';
$string['messagelength'] = 'The message must have between 1 and {$a} characters.';
$string['messageprovider:reminder'] = 'Assignment reminders from your teacher';
$string['messagerefused'] = 'Moodle did not send the message. The student may not accept messages from you.';
$string['messengerlink'] = 'Messenger link';
$string['messengerlink_desc'] = 'The m.me link of the Facebook Page where the assistant bot answers, for example https://m.me/yourpage. Users then get a button that opens the chat with their code. Leave empty to show only the code. When a Telegram bot is set and this is empty, Messenger is not offered.';
$string['missingcount'] = 'Not submitted';
$string['missingsubmissions'] = 'Missing submissions';
$string['newcode'] = 'Get a new code';
$string['noassignments'] = 'There are no assignments in this course that you can send reminders for.';
$string['noduedate'] = 'Not set';
$string['nogroupaccess'] = 'You are not a member of any group in this assignment, so there are no students to show.';
$string['nomissing'] = 'Everyone has submitted this assignment.';
$string['notlinked'] = 'This chat account is not connected to a Moodle user.';
$string['notyourstudent'] = 'This student is not one of the students you can see in this course.';
$string['nousersselected'] = 'Select at least one student.';
$string['openapp'] = 'Open {$a}';
$string['pluginname'] = 'Teacher & Student Assistant';
$string['privacy:links'] = 'Chat app connections';
$string['privacy:metadata:aiservice'] = 'When the site turns on the AI helper of the assistant bot, the bot sends an AI service (for example OpenAI) what it needs to answer a free question. Students are replaced by labels such as S1: their names, student codes and email addresses are never sent.';
$string['privacy:metadata:aiservice:question'] = 'The question the user typed in the chat app.';
$string['privacy:metadata:aiservice:reports'] = 'Course, quiz and topic names and the numbers of the teacher reports, with labels in place of students.';
$string['privacy:metadata:bot'] = 'The assistant bot runs on its own server and reads Moodle data through web service functions. It gets data about users who connected their chat app account. A connected teacher can also ask for reports about the students of their own courses, whether or not those students use the bot.';
$string['privacy:metadata:bot:courseactivity'] = 'For a teacher\'s report: when each student last accessed the course, an estimate of the time the student spent in it, and the number of assignments past their due date that the student has not submitted, and the warning signs of the list of students who need attention.';
$string['privacy:metadata:bot:courses'] = 'For teachers: names of their courses and quizzes, with the number of students and the number of students who finished each quiz.';
$string['privacy:metadata:bot:deadlines'] = 'Names, course names, due dates and links of the activities the user still has to do.';
$string['privacy:metadata:bot:enrolpreview'] = 'For enrolling students by code: the student codes the teacher sent, sorted by whether they can be enrolled in the course, and the full names of the students who can be enrolled. The bot keeps the list in memory only, until the teacher confirms or cancels, for at most 30 minutes.';
$string['privacy:metadata:bot:firstname'] = 'The user\'s first name, used to greet them.';
$string['privacy:metadata:bot:fullname'] = 'For a teacher\'s report: the full names of the students of the course.';
$string['privacy:metadata:bot:isteacher'] = 'Whether the user can send reminders in at least one course.';
$string['privacy:metadata:bot:missing'] = 'For teachers: names, course names and due dates of their assignments, with the number of students who have not submitted. No student names.';
$string['privacy:metadata:bot:quizmarks'] = 'For a teacher\'s report: each student\'s result in a quiz, for the whole quiz and by topic, the number of answers that wait for grading, the quiz average, the weak topics and the number of closed quizzes the student did not attempt.';
$string['privacy:metadata:bot:studentcode'] = 'For a teacher\'s report: the student code of each student, from the user field chosen in the plugin settings.';
$string['privacy:metadata:bot:studentid'] = 'For a teacher\'s message: the Moodle user id of each student whose name matches what the teacher asked for, so that the message reaches the right student.';
$string['privacy:metadata:bot:timezone'] = 'The user\'s time zone, used to show due dates in local time.';
$string['privacy:metadata:chatapps'] = 'The assistant bot answers users in chat apps such as Telegram and Messenger. To answer, it sends some Moodle data to the chat app: data about the user and, for teachers, reports about the students of their courses.';
$string['privacy:metadata:chatapps:courseactivity'] = 'For a teacher\'s report: when each student last accessed the course, an estimate of the time the student spent in it, and the number of assignments past their due date that the student has not submitted, and the warning signs of the list of students who need attention.';
$string['privacy:metadata:chatapps:courses'] = 'For teachers: names of their courses and quizzes, with the number of students and the number of students who finished each quiz.';
$string['privacy:metadata:chatapps:deadlines'] = 'Names, course names, due dates and links of the activities the user still has to do.';
$string['privacy:metadata:chatapps:enrolpreview'] = 'For enrolling students by code: the student codes the teacher sent, sorted by whether they can be enrolled in the course, and the full names of up to 15 students who can be enrolled.';
$string['privacy:metadata:chatapps:firstname'] = 'The user\'s first name, used to greet them.';
$string['privacy:metadata:chatapps:fullname'] = 'For a teacher\'s report: the full names of the students of the course.';
$string['privacy:metadata:chatapps:missing'] = 'For teachers: names, course names and due dates of their assignments, with the number of students who have not submitted. No student names.';
$string['privacy:metadata:chatapps:quizmarks'] = 'For a teacher\'s report: each student\'s result in a quiz, for the whole quiz and by topic, the number of answers that wait for grading, the quiz average, the weak topics and the number of closed quizzes the student did not attempt.';
$string['privacy:metadata:chatapps:studentcode'] = 'For a teacher\'s report: the student code of each student, from the user field chosen in the plugin settings.';
$string['privacy:metadata:coreai'] = 'The text of the chosen lecture sections is sent to Moodle\'s AI subsystem, which records the prompt and the reply. No data about students is sent.';
$string['privacy:metadata:coremessage'] = 'Reminders are sent as Moodle notifications, as Moodle chat messages from the teacher, or both.';
$string['privacy:metadata:corequestion'] = 'Approved questions are saved in the course\'s question bank by the question subsystem, with the teacher as their author.';
$string['privacy:metadata:links'] = 'Which chat app account belongs to which user.';
$string['privacy:metadata:links:channel'] = 'The chat app, for example Telegram or Messenger.';
$string['privacy:metadata:links:code'] = 'The one-time code the user sends to the bot to connect. It is cleared once it has been used.';
$string['privacy:metadata:links:codeexpires'] = 'When the one-time code stops working.';
$string['privacy:metadata:links:externalid'] = 'The account id the chat app gives the user.';
$string['privacy:metadata:links:timecreated'] = 'When the user first asked for a link code.';
$string['privacy:metadata:links:timemodified'] = 'When the link or its code last changed.';
$string['privacy:metadata:links:userid'] = 'The user.';
$string['privacy:metadata:qbatch'] = 'A teacher\'s requests to draft questions from a lecture.';
$string['privacy:metadata:qbatch:courseid'] = 'The course.';
$string['privacy:metadata:qbatch:error'] = 'Why the drafting failed.';
$string['privacy:metadata:qbatch:lecture'] = 'The name of the lecture.';
$string['privacy:metadata:qbatch:numquestions'] = 'How many questions were asked for.';
$string['privacy:metadata:qbatch:qtypes'] = 'The question types asked for.';
$string['privacy:metadata:qbatch:sourcetext'] = 'The text of the chosen lecture sections.';
$string['privacy:metadata:qbatch:status'] = 'Whether the drafting is waiting, running, ready or failed.';
$string['privacy:metadata:qbatch:timecreated'] = 'When the teacher asked.';
$string['privacy:metadata:qbatch:timemodified'] = 'When the request last changed.';
$string['privacy:metadata:qbatch:userid'] = 'The teacher who asked.';
$string['privacy:metadata:qdraft'] = 'Questions drafted by Moodle\'s AI, and edited by the teacher before approval.';
$string['privacy:metadata:qdraft:answers'] = 'The answers, with the correct ones and their feedback, or the pairs of a matching question.';
$string['privacy:metadata:qdraft:excerpt'] = 'The part of the lecture the question comes from.';
$string['privacy:metadata:qdraft:explanation'] = 'Why the correct answer is right.';
$string['privacy:metadata:qdraft:questiontext'] = 'The question.';
$string['privacy:metadata:qdraft:sectionlabel'] = 'The slide or page of the lecture.';
$string['privacy:metadata:qdraft:status'] = 'Whether the question waits for review, is approved, rejected or in the question bank.';
$string['privacy:metadata:qdraft:timecreated'] = 'When the question was drafted.';
$string['privacy:metadata:qdraft:timemodified'] = 'When the question last changed.';
$string['privacy:questiondrafts'] = 'Question drafts';
$string['qtype_match'] = 'Matching';
$string['qtype_multichoice_many'] = 'Multiple choice, several answers';
$string['qtype_multichoice_one'] = 'Multiple choice, one answer';
$string['qtype_shortanswer'] = 'Short answer';
$string['questions'] = 'Questions from a lecture';
$string['questions_acceptpolicy'] = 'Accept the AI usage policy';
$string['questions_answerno'] = 'Answer {$a}';
$string['questions_approve'] = 'Approve';
$string['questions_approveall'] = 'Approve all that are ready';
$string['questions_approvedall'] = '{$a->approved} questions approved. {$a->skipped} need changes before they can be approved.';
$string['questions_back'] = 'Back to questions from a lecture';
$string['questions_batch_failed'] = 'Failed';
$string['questions_batch_queued'] = 'Waiting';
$string['questions_batch_ready'] = 'Ready for review';
$string['questions_batch_running'] = 'Being drafted';
$string['questions_batches'] = 'Your requests';
$string['questions_category'] = 'AI questions: {$a}';
$string['questions_chosen'] = 'Lecture: {$a}. Choose the sections, the number of questions and the types.';
$string['questions_correct'] = 'Correct';
$string['questions_count'] = 'Number of questions';
$string['questions_count_help'] = 'Each question also gets a twin about the same part of the lecture, for a second try. So 10 questions make 20 drafts.';
$string['questions_draft'] = 'Draft the questions';
$string['questions_drafted'] = 'Questions';
$string['questions_editdraft'] = 'Edit the question';
$string['questions_edittwin'] = 'Edit the twin question';
$string['questions_error_ai'] = 'Moodle\'s AI could not draft the questions: {$a}';
$string['questions_error_count'] = 'Choose between 1 and {$a} questions.';
$string['questions_error_gone'] = 'This question is no longer waiting for review.';
$string['questions_error_json'] = 'Moodle\'s AI twice gave a reply that could not be used. Try again, perhaps with fewer sections or questions.';
$string['questions_error_none'] = 'Moodle\'s AI drafted no usable question. Try again with other sections.';
$string['questions_error_nosection'] = 'Choose at least one section.';
$string['questions_error_notwin'] = 'This question has no twin. Reject it, or draft the questions again.';
$string['questions_error_notype'] = 'Choose at least one question type.';
$string['questions_error_unexpected'] = 'Something went wrong while drafting. Try again.';
$string['questions_excerpt'] = 'Lecture excerpt';
$string['questions_explanation'] = 'Explanation';
$string['questions_feedback'] = 'Why this answer is right or wrong';
$string['questions_import'] = 'Put the {$a} approved questions in the question bank';
$string['questions_imported'] = '{$a} questions (with their twins) are now in the question bank.';
$string['questions_intro'] = 'Moodle\'s AI drafts quiz questions from a lecture of this course. Every question gets a twin about the same part of the lecture, so that a student who answers wrongly can try again. You review every question: nothing goes into the question bank without your approval.';
$string['questions_new'] = 'Draft new questions';
$string['questions_nopermission'] = 'You need the right to draft questions and to add questions to the question bank in this course.';
$string['questions_noprovider'] = 'Moodle has no AI provider for generating text. Ask the site administrator to set one up in Site administration > AI > AI providers.';
$string['questions_nothing'] = 'There is nothing to draft: choose at least one section with text and one question type.';
$string['questions_number'] = 'Question {$a}';
$string['questions_openbank'] = 'Open the question bank';
$string['questions_options'] = 'Questions';
$string['questions_original'] = 'Question';
$string['questions_pairno'] = 'Pair {$a}';
$string['questions_policy'] = 'Before Moodle\'s AI can draft questions for you, read and accept the AI usage policy.';
$string['questions_question'] = 'Question';
$string['questions_queued'] = 'Your request is saved. The questions are drafted in the background, usually within a few minutes. Come back to this page to review them.';
$string['questions_reject'] = 'Reject';
$string['questions_review'] = 'Review the questions';
$string['questions_reviewintro'] = 'Check each question and its twin. Edit what needs changing, then approve or reject the pair. Only approved pairs go into the question bank, each pair in its own small category, so that a quiz can offer the twin when a student tries again.';
$string['questions_running'] = 'You already have a request that is being drafted. Wait until it is ready.';
$string['questions_section'] = 'Slide or page';
$string['questions_sections'] = 'Sections';
$string['questions_source'] = 'From the lecture ({$a})';
$string['questions_status_approved'] = 'Approved';
$string['questions_status_draft'] = 'To review';
$string['questions_status_imported'] = 'In the question bank';
$string['questions_status_rejected'] = 'Rejected';
$string['questions_twin'] = 'Twin question';
$string['questions_type'] = 'Type';
$string['questions_waiting'] = 'Drafting runs in the background with Moodle\'s scheduled tasks (cron). Refresh this page in a few minutes.';
$string['quiz_create'] = 'Make a quiz with the {$a} questions';
$string['quiz_created'] = 'The quiz is made and hidden from students. Check it, then show it to the students.';
$string['quiz_heading'] = 'A quiz for a second try';
$string['quiz_help'] = 'The quiz takes one of each question and its twin, one per page, with immediate feedback. A student who answers wrongly sees the explanation, then can try the twin with "Try another question like this one". The quiz stays hidden until you show it. You can also make your own quiz: add a random question from each small category, and tick "Allow redo within an attempt".';
$string['quiz_intro'] = 'Answer each question and check your answer. If it is wrong, read the explanation, then press "Try another question like this one" to answer a similar question.';
$string['quiz_made'] = 'Quiz made:';
$string['quiz_name'] = 'Quiz: {$a}';
$string['quiz_noquestions'] = 'No questions of this lecture are in the question bank yet. Approve and import questions first.';
$string['reminderchannel'] = 'How reminders are sent';
$string['reminderchannel_both'] = 'Always both: Moodle notification and chat message';
$string['reminderchannel_chat'] = 'Always as a Moodle chat message from the teacher';
$string['reminderchannel_desc'] = 'A Moodle notification shows under the bell and is also emailed when the student\'s settings allow it. A chat message comes from the teacher in the student\'s Moodle chat, where the student can answer. When chat is not possible (messaging is off, or the teacher may not send messages), reminders go as notifications. Reminders sent by the assistant bot follow this setting too; with "The teacher chooses each time" they go as notifications.';
$string['reminderchannel_notification'] = 'Always as a Moodle notification';
$string['reminderchannel_teacher'] = 'The teacher chooses each time';
$string['reminderschatrefused'] = '{$a} students cannot get a chat message from you, because of their privacy settings or the site\'s messaging settings.';
$string['reminderssent'] = 'Reminders sent: {$a}';
$string['reminderssentincomplete'] = 'Reminders sent: {$a->sent}. All of them are in the students\' Moodle notifications, but {$a->incomplete} could not be delivered by every channel, for example by email. Check the site\'s outgoing mail settings. Do not send these reminders again.';
$string['remindersubject'] = 'Reminder: {$a}';
$string['remindheading'] = 'Missing submissions: {$a}';
$string['selectstudents'] = 'Students who have not submitted';
$string['sendreminders'] = 'Send reminders';
$string['sessiontimeout'] = 'Session timeout (minutes)';
$string['sessiontimeout_desc'] = 'Used to estimate how long a student worked in a course. The time between two actions of a student counts only when it is shorter than this many minutes. A longer pause starts a new session.';
$string['signal_inactive'] = 'Away {$a} days or more';
$string['signal_lowquiz'] = 'Low quiz results';
$string['signal_missing'] = 'Missing work';
$string['signal_never'] = 'Never visited';
$string['signal_notattempted'] = 'Skipped a quiz';
$string['signal_weaktopic'] = 'Weak topic';
$string['studentcodefield'] = 'Student code field';
$string['studentcodefield_desc'] = 'The user field that holds the student code teachers know a student by. Reports for teachers show this code next to the student\'s name.';
$string['studentlastaccess'] = '{$a->name} (last access to the course: {$a->lastaccess})';
$string['telegrambot'] = 'Telegram bot';
$string['telegrambot_desc'] = 'The username of the Telegram bot where the assistant answers, without the @, for example school_helper_bot. Users can then connect Telegram and get a button that opens the chat with their code. Leave empty to turn Telegram off.';
$string['unlink'] = 'Disconnect {$a}';
$string['unlinked'] = 'Your {$a} account was disconnected.';
$string['unsupportedanonymous'] = 'Reminders are not available while this assignment hides student identities (anonymous submissions).';
