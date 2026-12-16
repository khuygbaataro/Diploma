# Changes

## 0.14.0 (2026-12-16)

Captions of lecture videos, for students who are deaf or hard of hearing.

- New page *Captions of lecture videos* in the course menu: the videos and sound recordings of the
  File and Folder activities, the state of their captions, and *Make captions*.
- The assistant server makes the captions from the speech with an AI service, through the new web
  service functions `local_darimaa_get_caption_jobs` and `local_darimaa_save_caption`. The bot's
  service may now download files, only the videos of caption jobs.
- The teacher checks, corrects and publishes the draft; students see nothing before. Published
  captions can be corrected, downloaded as WebVTT or taken back.
- New page *Students who need captions*: the teacher marks students. Only marked students see the
  captions: the spoken line under the video in large letters and the whole text.
- New capability `local/darimaa:managecaptions` (editing teacher, manager), new tables
  `local_darimaa_caption` and `local_darimaa_access`, covered by the privacy provider.

## 0.13.0 (2026-12-11)

Courses from the student information system, named and filed as students know them.

- Course names: the full name is the subject, and the short name tells the subject code, the
  semester and the teacher, such as `F.CSA316 - 26/27A (Ж.Алимаа)`.
- Semester codes such as `2026-1` (autumn) and `2026-2` (spring) put the courses into a season
  category (*Намрын улирал*, *Хаврын улирал*) inside a category for the academic year
  (*2026–2027 оны хичээлийн жил*). Other codes keep one category named after the semester.
- New setting *Create missing accounts* (off by default): teachers and students without an account
  get a manual account when the semester is applied (username: the code in small letters, ID
  number: the code, a made-up `example.invalid` address, a random password), and are enrolled. A
  code that is already someone's username gets no account. The preview lists the new accounts.
- The `sis_synced` event counts the new accounts.

## 0.12.0 (2026-12-10)

Courses from the student information system: the training manager sets up a semester in Moodle
from the university's student information system (SIS), after checking a preview.

- New settings page *Site administration > Courses > Student information system*: the address and
  the API token of the SIS, the user field with the teacher codes and the parent category.
- New capability `local/darimaa:syncsis` (managers by default) and the page *Courses from the
  student information system*: pick a semester, check what would change, then confirm.
- One hidden course for each subject and teacher of the semester, in a category for the semester,
  with a group for each class of the teacher. Teachers and students are enrolled with manual
  enrolment and added to their groups. A second check adds only what is new; nothing is unenrolled
  or deleted, and no account is created. People without an account are listed.
- The changes are applied only when they match the preview (a fingerprint), in one transaction.
- New event `sis_synced` with the semester code and the numbers.
- The user lookup of *Enrol students by code* moved to a shared class, used by both.
- A demo SIS (`sis/` in the repository, Python, FastAPI) with invented data, Mongolian pages for
  semesters, timetables and classes, and the API Moodle reads.

## 0.11.0 (2026-12-07)

Admissions, part 1: people apply on a public form, and admissions staff work through the
applicants in Moodle. Applicants are not Moodle users. Nothing creates accounts or enrols anyone.

- Majors: site administrators add, edit, hide, order and delete the majors of the admission
  (name, short name, optional student code prefix). A major with applicants can only be hidden.
- Admission settings: admissions open (off by default), the admission year, the form introduction,
  the consent text next to a required tick box, and the largest attachment (5 MB by default).
- Public form `local/darimaa/apply.php`, without login and only while admissions are open: last
  name, first name, phone, optional email, school, city or aimag, major, up to 6 exam subjects with
  scores, one PDF, JPG or PNG certificate and the consent. The thank-you page shows nothing about
  anybody. reCAPTCHA when the site has keys, a hidden field against robots, and at most 5 forms an
  hour from one address. The certificate is kept by the File API in the system context and can
  only be downloaded by admissions staff.
- New capability `local/darimaa:manageadmissions` (managers by default) and the page
  *Site administration > Admissions > Applicants*: counts by status and by major, filters by year,
  major, status and chance, search on name or phone, pages of 50, CSV or Excel download, and
  adding or correcting an applicant by hand.
- Applicant page: the data, the exam results, the certificate, the status (new, contacted,
  approved, declined; "confirmed" comes with the accounts in a later version), the chance of
  enrolment (high, medium, low, not set) and a timeline of notes with the staff member, the time
  and the result of the call. Changes of the status and the chance are written to it by themselves.
- Email templates for every major, and one for the other majors, with `{firstname}`, `{lastname}`,
  `{major}` and `{year}`. Staff read the filled-in email on the applicant page and send it with one
  click through Moodle's outgoing mail; the timeline keeps the subject. Nothing is sent by itself.
- New event `applicant_created` (ids and the source only). Privacy API: the applicant tables and
  the certificate area are declared; the notes and applicants of a staff member are exported in
  the system context, and deleting the staff member takes them off their notes.
- Mongolian translation of every new string in `lang/mn`.
- The demo script makes 40 invented applicants in 3 invented majors with `--applicants`, and
  removes them with `--applicants --delete`.

## 0.10.1 (2026-12-07)

- Enrolling students by code no longer reports an error when the students were enrolled but
  Moodle could not send them the course welcome message, for example when the site's mail server
  does not work. Moodle sends that message only after the enrolment is saved, so the students stay
  enrolled, and the page and the bot now say so.

## 0.10.0 (2026-12-07)

Teachers enrol many existing students into their course at once from a list of student codes, on a
Moodle page or in the chat. The teacher always sees a preview and confirms it first.

- New page "Enrol students by code" in the course *More* menu, for users who may enrol with manual
  enrolment and assign the student role in the course. The teacher pastes codes (new lines, commas,
  spaces or tabs, as copied from Excel; at most 500), may choose a group, and sees every code sorted
  into: to enrol, already enrolled, enrolment suspended or ended, not found, account suspended or
  "No login", more than one account, repeated in the list.
- Only the students to enrol are enrolled, after the list is matched again on confirm, through the
  manual enrolment plugin with the student role, and added to the chosen group. When the number
  changed since the preview, or the course has no active manual enrolment, nobody is enrolled. No
  account is created, and existing enrolments, other enrolment methods and roles are left alone.
- Codes are matched without regard to capital letters against the student code field of the
  plugin settings, with one query for the accounts and one for their enrolments.
- Moodle's enrolment events fire for each student, and the new event `students_enrolled` logs the
  teacher and the number.
- Two new web service functions in the "Darimaa bot" service: `local_darimaa_preview_enrolment`
  (the categories, with full names only for the students to enrol) and
  `local_darimaa_enrol_students` (enrols only when the number still equals `expected`, otherwise
  returns `changed`). Permissions are checked for the linked teacher as on the page.
- Privacy: the preview data sent to the bot and the chat app is declared.

## 0.9.0 (2026-12-06)

The plugin makes a quiz from a lecture's imported questions, set up for a second try with the twin.

- On the review page, "Make a quiz with the N questions" adds a quiz to the chosen course section:
  one random question from each small category (a question and its twin), one per page, with
  immediate feedback and "Allow redo within an attempt". A student who answers wrongly sees the
  feedback, the explanation and the lecture excerpt; "Try another question like this one" then
  gives the twin, the question of the category not used yet.
- The quiz is hidden from students until the teacher shows it. The teacher needs the right to add
  quizzes and to use the questions of the question bank.
- Teachers can still make their own quiz with the same small categories.
- New field local_darimaa_qbatch.quizcmid keeps the quiz made from a batch.

## 0.8.0 (2026-12-05)

Moodle's AI drafts quiz questions from a lecture; the teacher reviews them, and only approved
questions go into the course's question bank. Two new tables.

- New page "Questions from a lecture" in the course menu, for teachers with the new capability
  `local/darimaa:generatequestions` (editing teachers and managers by default) who may also add
  questions to the question bank. The teacher picks a lecture (as on the Lecture text page), the
  sections, the number of questions (default 10, at most 30) and the types: short answer, multiple
  choice with one answer, multiple choice with several answers, matching.
- The questions are drafted by an adhoc task, never in the web request, with Moodle's AI
  (`core_ai`, generate_text): one call per group of sections, with a prompt that asks for strict
  JSON in the language of the lecture. The reply is checked; an unusable reply is asked again once,
  then the request fails with the reason. The prompt holds the lecture text only, never data about
  students. A teacher has at most one request running at a time.
- Every question gets a twin of the same type about the same lecture excerpt, for a second try.
  Each draft keeps the excerpt, the slide or page, an explanation and feedback for each answer.
- The AI usage policy must be accepted first (the page offers it, as Moodle's own AI features do).
  Without an AI provider for generating text the teacher gets a clear message.
- Review page: each question with its twin, its excerpt and explanations; edit every field,
  approve or reject the pair, approve all. A pair is approved only when both pass the checks (for
  example one correct answer for single choice, at least three pairs for matching).
- Import puts approved pairs into the course's default question bank (since Moodle 5.0 a Question
  bank activity of the course): a category per lecture, and inside it one small category per
  question and its twin, so that a quiz with "Allow redo within an attempt" and a random question
  from each small category offers the twin when a student tries again. Questions are saved through
  the question types' own API. Multiple choice with several answers takes marks away for wrong
  choices.
- Privacy: the two new tables are declared, exported and deleted in the course context; the
  links to the AI and question subsystems are declared.

## 0.7.0 (2026-12-04)

The plugin can read the text of a lecture file, the first step of the question generator. No AI,
no database changes; nothing is stored.

- New page "Lecture text" in the course menu, for teachers who can send reminders. It reads a PDF
  or PowerPoint (.pptx) file from the File and Folder activities of the course that the teacher
  can see, or pasted text, and shows the sections: one per slide (with the speaker notes) or per
  PDF page, in order.
- .pptx files are read with PHP's ZipArchive, in the order of the presentation. PDF files are read
  with the bundled PdfParser 2.13.1 (LGPL-3.0). Cyrillic text comes out as written.
- Old .ppt files, password-protected files, scanned PDFs without a text layer, damaged files and
  files over the size limit give a clear reason instead of text.
- New settings: "Lecture text: largest file (MB)", default 20, and "Lecture text: most
  characters", default 60,000. Longer text is cut, with a notice.

## 0.6.0 (2026-11-23)

A teacher can send one student a Moodle chat message through the assistant bot, after reading it
and confirming. No database changes; the existing web service functions keep their parameters and
replies.

- New web service function `local_darimaa_find_students`: the students of the linked teacher's
  courses whose name or student code contains a text, at most ten, with the course. Separate
  groups are respected.
- New web service function `local_darimaa_send_message`: a Moodle chat message from the linked
  teacher to a student of the given course. The teacher must be able to send reminders there and
  see the student; Moodle's messaging rules and the student's privacy settings apply.
- The service "Darimaa bot" now has twelve functions. Its name is unchanged.
- The privacy metadata names the student's user id that the search gives the bot, and what the
  bot sends an AI service when its AI helper is on (never names or codes).

## 0.5.0 (2026-11-23)

Users can connect Telegram as well as Messenger. No database changes, and the web service
functions keep their parameters and replies (the `telegram` channel was already accepted).

- New setting "Telegram bot": the username of the site's Telegram bot. When it is set, the
  connection page offers Telegram, with a button that opens the bot with the user's code.
- The connection page ("Chat app connection", before "Messenger connection") shows each chat app
  the site offers, each with its own code, status and disconnect button. Messenger is offered
  when the Messenger link is set, or when no Telegram bot is set, as before.
- The privacy metadata names Telegram as one of the chat apps.

## 0.4.1 (2026-11-18)

The assistant bot can show the list of students who need attention in the chat. Read-only: nothing
is sent to students and nothing changes. No database changes; the nine existing web service
functions keep their parameters and replies.

- New web service function `local_darimaa_get_attention`: for a linked teacher, the students of a
  course with at least one warning sign, the signs, and the numbers behind them (days away,
  missing assignments, skipped quizzes, quiz average, weak topics). The same checks as on the
  page: the teacher must be able to send reminders and see the participants, and groups, the
  hidden "last access" field and quiz report access are respected. The estimated time is not sent.
- The service "Darimaa bot" now has ten functions. Its name is unchanged.
- The privacy metadata names the new data that the bot and the chat app get.

## 0.4.0 (2026-11-18)

A page in Moodle that shows which students may need the teacher's attention, and why. Read-only:
nothing is sent and nothing changes. No database changes; the web service functions keep their
parameters and replies.

- New page "Students who need attention" in the course menu, for teachers who can send reminders
  and see the participants. Each student gets a warning sign for: never visited the course, no
  visit for 7, 14 or 30 days (the teacher picks), an assignment past its due date and not
  submitted, a closed quiz not attempted, a quiz average below 60%, or a quiz topic below 60%.
- The page shows the student code and name, last visit, estimated time in the course, missing
  assignments, skipped quizzes, quiz average and weak topics. Students with the most signs come
  first. The signs are hints for a conversation; there is no hidden score.
- Separate groups, the hidden "last access" field, report access to each quiz and accounts that
  cannot log in are respected, as in the other reports.

## 0.3.3 (2026-11-18)

A site setting decides how reminders are sent. No database changes, and the web service functions
keep their parameters and replies.

- New setting "How reminders are sent": the teacher chooses each time (default, as in 0.3.2),
  always as a Moodle chat message from the teacher, always as a Moodle notification, or always
  both. With a fixed choice the reminder page shows how the reminders will go instead of a choice.
- When chat is not possible (site messaging is off, or the teacher may not send messages), the
  reminders go as notifications, so that they still reach the students.
- Reminders sent through the assistant bot follow the setting too. With "The teacher chooses each
  time" they go as notifications, as before.

## 0.3.2 (2026-11-18)

Reminders can go as Moodle chat messages, and the reminder count tells the truth when email fails.
No database changes, no new settings, and the web service functions keep their parameters and
replies.

- On the reminder page the teacher chooses how the reminders go: as a Moodle notification (the bell,
  and email when the student's settings allow it), as a Moodle chat message from the teacher, or
  both. In the chat the student can answer the teacher. Moodle decides who may get a chat message:
  the teacher needs the capability to send messages, and each student's privacy settings count.
  The page says how many students could not get a chat message. The choice only shows when
  messaging is turned on for the site.

- Moodle saves a reminder as a notification first, and then emails it. When the email fails,
  Moodle reports the whole send as failed, although the student already sees the notification in
  Moodle. Such reminders were counted as not sent, so the page said "Reminders sent: 0" and
  teachers could send them again. They now count as sent.
- The reminder page warns when some reminders could not be delivered by every channel (for example
  email), tells the teacher to check the site's outgoing mail settings and not to send them again.
- `local_darimaa_send_reminders` counts the same way, so the bot reports the real number.

## 0.3.1 (2026-11-15)

Accounts that cannot log in are left out everywhere, with the same result on Moodle 5.0 and 5.3.
No database changes, no new settings, and the web service functions keep their parameters and
replies.

- One definition of a student for the reports for teachers: an active enrolment, a gradebook role
  and an account that is not suspended and not of the type "No login". The inactive students
  report, the quiz results by topic and the student and finished counts of the course list no
  longer include suspended and "No login" accounts.
- Missing submissions and reminders leave the same accounts out on every Moodle version: on the
  Moodle pages and in `local_darimaa_get_missing`, `local_darimaa_send_reminders` and the `missing`
  count of `local_darimaa_get_inactive_students`. Before, Moodle 5.0 left them out and later
  versions listed them and sent them reminders.
- README: new section "Who counts as a student".

## 0.3.0 (2026-11-13)

Reports for teachers. Everything in this release only reads data: nothing is sent to students and
nothing changes in Moodle. No database changes; existing links and the bot's token are kept.

- New web service function `local_darimaa_get_courses`: a linked teacher's courses with their
  quizzes, the number of students and the number of students who finished each quiz.
- New web service function `local_darimaa_get_inactive_students`: for each student of a course
  the last access, an estimate of the time spent in the course, the number of assignments past
  their due date that are not submitted, and whether the student is inactive.
- New web service function `local_darimaa_get_quiz_topic_results`: quiz results for each student
  and for the group by topic. A topic is a quiz grade item, or the question category when the
  quiz has no grade items.
- The service "Darimaa bot" now has nine functions. Its name, the six existing functions and
  their replies are unchanged.
- New setting "Student code field": username (default), ID number or a custom profile field.
- New setting "Session timeout (minutes)", default 30, for the time estimate.
- The privacy metadata lists the data the new reports send to the bot and the chat app.

## 0.2.2 (2026-11-13)

Small fixes from the audit of 0.2.1. No new features and no database changes.

- `local_darimaa_get_user` returns only what the bot reads: it no longer returns the user id, the
  full name and the language. Its parameters are unchanged, and older bots keep working.
- The privacy metadata lists every field of the link table and every item that reaches the bot's
  server and the chat app.
- When a user is deleted, their chat app link and any waiting code are removed at once.
- A test guards the web service name "Darimaa bot" and its short name.
- The coding style is checked with the `moodle-extra` standard.

## 0.2.1 (2026-11-13)

- New name: Teacher & Student Assistant. The technical name stays `local_darimaa`, so existing
  installations upgrade in place and keep their tokens and links.

## 0.2.0 (2026-11-06)

- Messenger connection: users link their Messenger account with a one-time code.
- Web service functions and a "Darimaa bot" service for the Messenger bot: linked user,
  deadlines, missing submissions, sending reminders in a teacher's name.
- `cli/setup_bot.php` prepares web services, the bot's service account and its token.
- Full privacy provider for the new link records.

## 0.1.0 (2026-10-30)

- First version: missing submissions overview, teacher-approved reminders, settings,
  privacy provider, unit tests and GitHub Actions checks.
- Supports Moodle 5.0 to 5.3.
