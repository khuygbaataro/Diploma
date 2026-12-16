# Teacher & Student Assistant (local_darimaa)

A Moodle plugin that takes repetitive work off teachers' hands. It finds students who have not
submitted an assignment and sends them a reminder that the teacher has checked and approved.
From version 0.2 students and teachers can also use it from Facebook Messenger, and from 0.5
from Telegram, through the assistant's chat bot, a small separate service that talks to this
plugin's web service functions. The technical name of the plugin is `local_darimaa`.

## Features

- **Missing submissions overview** for each course: every assignment with its due date and the
  number of students who have not submitted. Open it from the course's *More* menu.
- **Reminder page** for each assignment: the students who have not submitted, with their last
  access to the course. Drafts and reopened submissions count as not submitted. Everyone is ticked
  to start with; the teacher unticks whoever should not get a reminder, edits the message and sends.
- **Personal messages**: the placeholders `{firstname}`, `{lastname}`, `{assignment}`, `{course}`,
  `{duedate}` and `{link}` are filled in for each student. The due date includes the student's
  extension or override and is shown in the student's time zone.
- **Moodle notifications or chat**: reminders arrive as notifications (pop-up and email by default),
  as a Moodle chat message from the teacher (0.3.2), or both. The teacher chooses on the reminder
  page. Students can change the notification ways in their notification preferences.
- **Safe defaults**: respects separate groups, switches itself off for anonymous submissions,
  hides last access when the site hides that field, and logs a `reminders_sent` event.
- **Chat app connection** (0.2, Telegram since 0.5): users get a one-time code on
  *Preferences > Chat app connection* and send it to the bot, which links their Telegram or
  Messenger account to Moodle. A button opens the chat with the code. No password passes
  through the chat.
- **Web service functions for the bot** (0.2): a student's open work from the calendar, a teacher's
  assignments with missing submissions, and sending reminders in the teacher's name. The bot only
  gets data for accounts their owners have linked.
- **Students who need attention** (0.4): a page in the course menu that lists the students with
  warning signs (never visited, away for days, missing assignments, skipped or weak quizzes), with
  the reasons. Read-only. Since 0.4.1 the bot can show the same list in the chat.
- **Lecture text** (0.7): a page in the course menu that reads a lecture file (PDF or PowerPoint
  .pptx) from the course's File and Folder activities, or pasted text, and shows it slide by slide
  or page by page, with the speaker notes. Old .ppt files, password-protected files and scanned
  PDFs without text get a clear reason. Nothing is saved. It is the first step of the question
  generator to come.
- **Questions from a lecture** (0.8): Moodle's AI drafts quiz questions from a lecture of the course
  (short answer, multiple choice with one or several answers, matching), each with a twin about the
  same excerpt for a second try. The teacher edits, approves or rejects every question; only approved
  ones go into the course's question bank, each question with its twin in a small category of its
  own. See [Questions from a lecture](#questions-from-a-lecture).
- **Enrol students by code** (0.10): a page in the course menu, and the bot's «Оюутан нэмэх», to
  enrol many existing students at once from a list of student codes copied from Excel. The teacher
  sees who would be enrolled and confirms first; no account is created. See
  [Enrol students by code](#enrol-students-by-code).
- **Admissions** (0.11): a public admission form without login, majors, and an applicant list for
  admissions staff with statuses, the chance of enrolment, a timeline of notes and calls, and
  email templates sent with one click. Applicants are not Moodle users; no account is created.
  See [Admissions](#admissions).
- **Captions of lecture videos** (0.14): for students who are deaf or hard of hearing. The teacher
  asks for captions of a video in a File or Folder activity; the assistant server turns its speech
  into text with an AI service and sends a draft. The teacher corrects and publishes it. Students a
  teacher marked as needing captions see the spoken line in large letters under the video, and the
  whole text. See [Captions of lecture videos](#captions-of-lecture-videos).
- **Reports for teachers** (0.3): three read-only web service functions for the bot. A linked
  teacher can get their courses and quizzes, the inactive students of a course, and the results of
  a quiz by topic. They send no messages and change nothing in Moodle. See
  [Web service functions](#web-service-functions).

## Requirements

- Moodle 5.0 or later. Tested on Moodle 5.0.11 and 5.3.
- PHP 8.2 or later (Moodle 5.2 and 5.3 need PHP 8.3).
- PostgreSQL or MySQL/MariaDB.

## Installation

1. Copy this folder to `local/darimaa` (Moodle 5.0) or `public/local/darimaa` (Moodle 5.1 and later),
   or upload the zip file in *Site administration > Plugins > Install plugins*.
2. Go to *Site administration > Notifications* to finish the installation.

## Permissions

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `local/darimaa:sendreminders` | Teacher, Non-editing teacher, Manager | See missing submissions and send reminders |
| `local/darimaa:botaccess` | None | Only for the assistant bot's service account |
| `local/darimaa:manageadmissions` | Manager | Work with admission applicants and email templates |
| `local/darimaa:syncsis` | Manager | Set up the courses of a semester from the student information system |
| `local/darimaa:managecaptions` | Teacher, Manager | Make and publish captions of lecture videos, mark the students who need them |

## Settings

*Site administration > Plugins > Local plugins > Teacher & Student Assistant*

- **Default reminder message**: the text teachers start from. The bot sends this text as it is.
- **How reminders are sent** (0.3.3): the teacher chooses each time (default), or always as a Moodle
  chat message from the teacher, always as a Moodle notification, or always both. When chat is not
  possible the reminders go as notifications. Reminders sent by the bot follow this setting too.
- **Messenger link**: the `m.me` link of the bot's Facebook Page, used for the "Open Messenger" button.
  When a Telegram bot is set and this is empty, Messenger is not offered.
- **Telegram bot** (0.5): the username of the bot's Telegram account, without the @, for example
  `school_helper_bot`. When it is set, users can connect Telegram, and the "Open Telegram" button
  opens `https://t.me/school_helper_bot?start=CODE`.
- **Student code field** (0.3): the user field that holds the student code teachers know a student
  by. Choices: username (default), ID number, or any custom profile field. The reports for
  teachers show this code next to the student's name.
- **Session timeout (minutes)** (0.3): default 30. Used to estimate the time a student spent in a
  course: the pause between two actions of a student counts only when it is shorter than this.
- **Lecture text: largest file (MB)** (0.7): default 20. Larger lecture files are not read.
- **Lecture text: most characters** (0.7): default 60,000. Longer lecture text is cut, with a notice.

## Who counts as a student

The reports for teachers (inactive students, quiz results by topic, and the student and finished
counts in the course list) use one definition of a student:

- an active enrolment in the course,
- a gradebook role (*Site administration > Grades > General settings > Graded roles*),
- an account that can log in: not suspended, and not of the type "No login".

Missing submissions and reminders follow the assignment instead: everybody who may submit to the
assignment, without suspended accounts and accounts of the type "No login". Such accounts are
never listed, never counted and never get a reminder.

From 0.3.1 the plugin applies the last rule itself, so the result is the same on Moodle 5.0 and on
later versions. Before that it depended on Moodle: 5.0 left these accounts out of the participants
of an assignment, later versions did not, and the reports for teachers still counted them.

## Setting up the chat bot

Run this once on the server, from the Moodle folder, as the web server user:

```bash
sudo -u www-data php local/darimaa/cli/setup_bot.php --iprestriction=SERVER_IP
```

It turns on web services and the REST protocol, creates a `darimaabot` service account with a role
that can only call the assistant's functions, and prints the `MOODLE_URL` and `MOODLE_TOKEN` lines for
the bot's settings. Running it again reuses what exists; `--newtoken` replaces the token.

## Web service functions

The service "Darimaa bot" (`local_darimaa_bot`) has sixteen functions. All of them need the bot's
token and the capability `local/darimaa:botaccess`. All but the two captions functions take
`channel` (for example `messenger`) and `externalid` (the account id the chat app gave the user). Permissions are always
checked for the Moodle user linked to that chat account, never for the bot's own account. When
the chat account is not linked, the reply has `linked: false` and no data.

| Function | Type | What it does |
| --- | --- | --- |
| `local_darimaa_get_user` | read | The linked user's first name, time zone and whether they teach |
| `local_darimaa_link_account` | write | Links a chat account with a one-time code |
| `local_darimaa_unlink_account` | write | Removes the link |
| `local_darimaa_get_deadlines` | read | A student's open work, by due date |
| `local_darimaa_get_missing` | read | A teacher's assignments with missing submissions |
| `local_darimaa_send_reminders` | write | Sends reminders in the teacher's name |
| `local_darimaa_get_courses` | read | (0.3) A teacher's courses and quizzes |
| `local_darimaa_get_inactive_students` | read | (0.3) Last access, time spent and missing work of each student |
| `local_darimaa_get_quiz_topic_results` | read | (0.3) Quiz results by topic |
| `local_darimaa_get_attention` | read | (0.4.1) Students who need attention, with the reasons |
| `local_darimaa_find_students` | read | (0.6) A teacher's students whose name or code contains a text |
| `local_darimaa_send_message` | write | (0.6) A Moodle chat message from the teacher to one student, after the teacher confirms in the chat |
| `local_darimaa_preview_enrolment` | read | (0.10) Who of a list of student codes would be enrolled in a course |
| `local_darimaa_enrol_students` | write | (0.10) Enrols them after the teacher confirmed the preview, only if the number is unchanged |
| `local_darimaa_get_caption_jobs` | write | (0.14) Takes the next videos to caption, each with a download address |
| `local_darimaa_save_caption` | write | (0.14) Saves the captions of a video as a draft for the teacher, or why they failed |

The examples below use placeholders: put your own site address in place of `moodle.example.com`,
the bot's token in place of `BOT-TOKEN`, and a linked teacher's chat account id in place of
`CHAT-ACCOUNT-ID`.

### local_darimaa_get_courses

Courses where the linked user has `local/darimaa:sendreminders`, with the visible quizzes where
the user has `mod/quiz:viewreports`.

```bash
curl -s https://moodle.example.com/webservice/rest/server.php \
  -d wstoken=BOT-TOKEN -d moodlewsrestformat=json \
  -d wsfunction=local_darimaa_get_courses \
  -d channel=messenger -d externalid=CHAT-ACCOUNT-ID
```

```json
{
  "linked": true,
  "courses": [
    {
      "id": 12, "fullname": "Biology 101", "shortname": "BIO101", "students": 48,
      "quizzes": [{"cmid": 345, "name": "Cells", "timeclose": 1794000000, "finished": 41}]
    }
  ]
}
```

`students` counts users with an active enrolment and a gradebook role. `finished` is the number
of those students with a finished attempt. `timeclose` is 0 when the quiz does not close.

### local_darimaa_get_inactive_students

Parameters: `courseid`, and `days` (default 7, from 1 to 365). The linked user needs
`moodle/course:viewparticipants` and `local/darimaa:sendreminders` in the course.

```bash
curl -s https://moodle.example.com/webservice/rest/server.php \
  -d wstoken=BOT-TOKEN -d moodlewsrestformat=json \
  -d wsfunction=local_darimaa_get_inactive_students \
  -d channel=messenger -d externalid=CHAT-ACCOUNT-ID \
  -d courseid=12 -d days=7
```

```json
{
  "linked": true, "coursename": "Biology 101", "days": 7,
  "lastaccessavailable": true, "timeavailable": true,
  "students": [
    {"code": "B200910003", "fullname": "Saraa Tsetseg", "lastaccess": 0, "dayssince": -1,
     "minutes": 0, "missing": 2, "inactive": true},
    {"code": "B200910001", "fullname": "Anu Dorj", "lastaccess": 1793900000, "dayssince": 0,
     "minutes": 95, "missing": 0, "inactive": false}
  ]
}
```

- Inactive students come first: those who never opened the course, then the longest away.
- `minutes` is an estimate from the standard log since the course start date. It adds the pauses
  between a student's own actions that are shorter than the session timeout. When the standard
  log store is off, `timeavailable` is false and `minutes` is -1.
- `missing` counts assignments past their due date that the student has not submitted.
  Assignments with anonymous submissions are left out, and so is a student whose extension or
  user override is still running.
- When the site hides the "last access" field and the teacher may not see hidden user fields,
  `lastaccessavailable` is false, `lastaccess` is 0, `dayssince` is -1 and nobody is `inactive`.
- In separate groups mode a teacher without access to all groups gets only the students of
  their own groups.

### local_darimaa_get_quiz_topic_results

Parameter: `cmid`, the course module id of the quiz. The linked user needs `mod/quiz:viewreports`
on the quiz.

```bash
curl -s https://moodle.example.com/webservice/rest/server.php \
  -d wstoken=BOT-TOKEN -d moodlewsrestformat=json \
  -d wsfunction=local_darimaa_get_quiz_topic_results \
  -d channel=messenger -d externalid=CHAT-ACCOUNT-ID \
  -d cmid=345
```

```json
{
  "linked": true, "quizname": "Cells", "coursename": "Biology 101",
  "topicsource": "categories", "notattempted": 7,
  "topics": [{"name": "Cell structure", "maxmark": 6, "average": 71.5}],
  "students": [
    {"code": "B200910001", "fullname": "Anu Dorj", "percent": 83.3, "ungraded": 1,
     "topics": [{"name": "Cell structure", "mark": 5, "maxmark": 6, "percent": 83.3}]}
  ]
}
```

- For each student the finished attempt with the highest mark is used, counting the questions
  that are already marked. `students` lists only
  students with a finished attempt; `notattempted` counts the others.
- A topic is a quiz grade item when the quiz has grade items (`topicsource` is `gradeitems`).
  Otherwise it is the question category of the question the student was really asked
  (`categories`), so random questions are counted in the right category.
- `ungraded` counts answers that wait for manual grading. They are left out of the student's
  marks and maximums until a teacher has marked them.
- In a topic of `topics`, `maxmark` is the full size of the topic and `average` is the average
  percentage of the students who attempted.
- The quiz's separate groups mode is respected in the same way as for inactive students.

### local_darimaa_get_attention

Parameters: `courseid`, and `days` (default 7, from 1 to 365): a student with no course access for
this many days is away. The linked user needs `moodle/course:viewparticipants` and
`local/darimaa:sendreminders` in the course, as for the "Students who need attention" page.

```bash
curl -s https://moodle.example.com/webservice/rest/server.php   -d wstoken=BOT-TOKEN -d moodlewsrestformat=json   -d wsfunction=local_darimaa_get_attention   -d channel=messenger -d externalid=CHAT-ACCOUNT-ID   -d courseid=12 -d days=7
```

```json
{
  "linked": true, "coursename": "Biology 101", "days": 7,
  "lastaccessavailable": true, "quizzes": 2, "total": 25,
  "students": [
    {"code": "B200910003", "fullname": "Saraa Tsetseg", "dayssince": 10, "missing": 2,
     "notattempted": 1, "quizaverage": 45.0,
     "weaktopics": [{"name": "Cell structure", "percent": 30.0}],
     "signals": ["inactive", "missing", "notattempted", "lowquiz", "weaktopic"]}
  ]
}
```

- Only students with at least one sign are listed, those with the most signs first. `total` is
  the number of students looked at.
- The signs are `never` (never opened the course), `inactive` (away for `days` days), `missing`
  (an assignment past its due date and not submitted), `notattempted` (a closed quiz not
  attempted), `lowquiz` (quiz average below 60%) and `weaktopic` (a quiz topic below 60%).
- `dayssince` is -1 when the student never came or the last access is hidden. `quizaverage` is
  -1 when the student finished none of the quizzes looked at.
- The estimated time in the course is not sent. Groups, the hidden "last access" field and report
  access to each quiz are respected as on the page.

## Privacy

Captions (0.14): the plugin stores the captions of lecture videos with the teachers who asked for and
published them (`local_darimaa_caption`), and which students a teacher marked as needing captions,
with the teacher (`local_darimaa_access`). To make captions, the assistant server downloads the video
and sends its sound to an AI service; nothing about students is sent, but the voices in the video are.

The plugin stores which chat app account belongs to which user (`local_darimaa_links`). Users can
disconnect at any time, and the privacy API exports and deletes these records.

The assistant bot's server gets data only about users who connected their chat app account: the
first name, the time zone, whether the user can send reminders, and the names, courses, due dates
and links of the activities the user still has to do. Teachers also get their assignments with the
number of students who have not submitted, without student names. The bot passes the first name,
the activities and the teacher overview on to the chat app when it answers.

A connected teacher can also ask for reports about the students of their own courses, whether or
not those students use the bot: student code, full name, last course access, estimated time in the
course, number of missing assignments, quiz results by topic, skipped quizzes and the warning
signs of the attention list. The plugin stores none of this.
It reads the data when the teacher asks and sends it to the bot, which shows it to the teacher in
the chat app. Moodle permissions decide what a teacher may see, including separate groups and a
hidden "last access" field.

The student code comes from the field chosen in the plugin settings (username, ID number or a
custom profile field). Apart from that field, the bot never gets a username, email address or ID
number. It gets a student's user id only from the student search (0.6), so that a teacher's
message reaches the right student; the bot does not pass the user id on to the chat app.

When the site turns on the bot's AI helper, the bot sends an AI service (for example OpenAI) the
question and the report numbers it needs, with labels such as S1 in place of students: never
their names, codes or email addresses.

To enrol students by code (0.10), a connected teacher sends the bot a list of student codes. The
bot gets back the codes sorted by whether they can be enrolled, and the full names of the students
who can be enrolled, and shows the teacher up to 15 of the names. It keeps the list in memory only
until the teacher confirms or cancels, for at most 30 minutes.

Admission applicants (0.11) are not Moodle users. See [Admissions](#admissions) for what is kept
about them and how the Privacy API treats the notes of admissions staff.

Reminders are delivered by the Moodle messaging system, which keeps its own records.

## Development

```bash
# Unit tests (run from the Moodle root after initialising PHPUnit)
vendor/bin/phpunit --testsuite local_darimaa_testsuite

# Coding style
phpcs --standard=moodle-extra --extensions=php local/darimaa
```

GitHub Actions runs the full Moodle plugin checks, with the `moodle-extra` coding standard, on every
push that changes the plugin (`.github/workflows/plugin-ci.yml` in the repository root).

## Questions from a lecture

Needs Moodle's AI subsystem: a site administrator sets up a provider with the "Generate text"
action in *Site administration > AI > AI providers* (for example OpenAI). The plugin never stores
an API key and never calls an AI service itself; it uses `\core_ai\manager`. Each teacher accepts
the AI usage policy once. Drafting runs in an adhoc task, so the site's cron must run.

1. *More > Questions from a lecture*: choose a PDF or .pptx of the course, or paste text.
2. Choose the sections, the number of questions and the types, and send the request.
3. When the request is ready (usually a few minutes), open *Review the questions*: edit, approve or
   reject each question together with its twin.
4. *Put the approved questions in the question bank*. They go into the course's default question
   bank, in a category "AI questions: lecture name", with one small category per question and its
   twin.

5. *Make a quiz with the N questions* (0.9) adds a hidden quiz to the chosen section: one random
   question from each small category, one per page, with immediate feedback and *Allow redo within
   an attempt*. Check it, then show it to the students.

A student who answers wrongly sees the explanation and the lecture excerpt, and *Try another
question like this one* gives the twin. Teachers can also make their own quiz: question behaviour
"Immediate feedback" or "Interactive with multiple tries", *Allow redo within an attempt*, and one
random question from each small category.

## Enrol students by code

For students who already have an account. Teachers need the right to enrol with manual enrolment
(`enrol/manual:enrol`) and to assign the student role in the course, as editing teachers have by
default. The course needs an active manual enrolment method.

1. *More > Enrol students by code*: paste the codes, for example a column copied from Excel, and
   choose a group if you like.
2. *Preview* sorts every code: to enrol, already enrolled, enrolment suspended or ended (left as it
   is), not found, account suspended or "No login" (not enrolled), more than one account (not
   enrolled), repeated.
3. *Enrol N students* enrols only the students to enrol, as students with manual enrolment. If the
   list gives another number than the preview, for example because somebody enrolled one of them
   meanwhile, nobody is enrolled and the new preview is shown.

In the bot: «Оюутан нэмэх», pick the course, paste the codes (in one message or several), check the
preview and tap «Тийм, элсүүл».

```bash
curl -s https://moodle.example.com/webservice/rest/server.php \
  -d wstoken=BOT-TOKEN -d moodlewsrestformat=json \
  -d wsfunction=local_darimaa_preview_enrolment \
  -d channel=telegram -d externalid=CHAT-ACCOUNT-ID -d courseid=12 \
  --data-urlencode $'codes=sw26b001\nsw26b002'
```

## Admissions

People apply for admission on a public form, and admissions staff work through the applicants in
Moodle. **Applicants are not Moodle users**: they have no account, and nothing here creates
accounts or enrols anyone. The form keeps only the fields listed below; there is no national ID
number and no score rule.

1. *Site administration > Admissions > Majors* (site administrators): add the majors people can
   apply for. Hide a major to take it off the form; a major with applicants cannot be deleted.
2. *Site administration > Admissions > Admission settings*: the admission year, the introduction
   above the form, the consent text next to the required tick box and the largest attachment
   (5 MB by default). Tick *Admissions open* when the admission starts.
3. Share the address of the form: `https://moodle.example.com/local/darimaa/apply.php`. Anybody
   can send it without logging in while admissions are open: last name, first name, phone, email
   (optional), school, city or aimag, major, up to 6 exam subjects with scores, and one PDF, JPG or
   PNG certificate. The thank-you page shows nothing about anybody. Robots are kept out by
   reCAPTCHA when the site has reCAPTCHA keys, by a hidden field and by a limit of 5 forms an hour
   from one address.
4. *Site administration > Admissions > Applicants*, for users with
   `local/darimaa:manageadmissions` (managers by default; give the capability to an admissions
   staff role in the system context): the counts by status and by major, filters, search on name or
   phone, CSV or Excel download, and *Add an applicant* for walk-ins and calls.
5. On an applicant's page, staff see the data and the certificate, correct the data, set the status
   (new, contacted, approved, declined) and the chance of enrolment (high, medium, low), and add
   notes with the result of a call (reached, no answer, call back later). The timeline shows who
   did what and when; changes of the status and the chance are written to it by themselves.
   "Confirmed" comes with the student accounts in a later version.
6. *Site administration > Admissions > Email templates*: an email for every major, and one for the
   other majors, with `{firstname}`, `{lastname}`, `{major}` and `{year}`. On the applicant's page
   staff read the email filled in for the applicant and send it with *Send this email*; Moodle's
   outgoing mail sends it from the no-reply address, and the timeline keeps the subject. Nothing is
   sent by itself. Set up the site's outgoing mail (SMTP) first.

The certificates are stored with the File API in the system context and only admissions staff can
download them. Events and logs carry ids only. For the Privacy API, the applicant data is declared;
the notes a staff member wrote and the applicants they added are exported for that staff member in
the system context, and deleting the staff member's data takes their user id off the notes, which
stay as the applicant's record.

## Courses from the student information system

The training manager sets up a whole semester from the university's student information system
(SIS) instead of creating courses, giving teachers rights and enrolling students by hand. A demo
SIS with invented data is in `sis/` of the repository; its README describes the API. A real SIS
works too when it answers the same two requests.

1. *Site administration > Courses > Student information system* (site administrators): the address
   of the SIS, its API token, the user field with the teacher codes (the student codes use the
   *Student code field* above) and the category the semester categories go into. Moodle's cURL
   security blocks `localhost`, so the SIS needs a public host name.
2. *Site administration > Courses > Courses from the student information system*, for users with
   `local/darimaa:syncsis` (managers by default): pick a semester and press *Check*. Moodle reads
   its classes and shows what it would do, without changing anything: the courses to create, the
   class groups, the teachers and students to enrol, and the people left out because they have no
   account or their code belongs to several accounts.
3. Press *Yes, make these changes in Moodle*. Moodle reads the semester again, and when the changes
   are still the ones shown, it makes them all in one transaction:
   - a course category for the semester (ID number `sis:{semester}`);
   - one course for each subject and teacher (ID number `sis:{semester}:{subject}:{teacher}`),
     hidden from students until the teacher shows it, with the dates of the semester. When a subject
     has several teachers, the teacher's short name follows the subject name;
   - a group for each class of the teacher in that course;
   - manual enrolments: the teacher with the first *editingteacher* role, the students with the
     student role, and the students in their class groups.

   When the data changed in between, nothing is changed and the new preview is shown.

Checking again later adds only what is new, for example a student who joined a class. Nothing is
ever unenrolled or deleted, and no account is created. Moodle sends only the token to the SIS, no
personal data. The names it gets back are shown on the preview and kept only in the courses and
groups it creates; the event `sis_synced` carries the semester code and the numbers.

## Captions of lecture videos

Captions help students who are deaf or hard of hearing follow a recorded lecture.

1. A teacher (`local/darimaa:managecaptions`) opens *Captions of lecture videos* in the course menu.
   It lists the videos and sound recordings (mp4, m4v, mov, webm, ogv, mp3, m4a, wav, ogg, oga) of
   the File and Folder activities. The teacher picks the language spoken and presses *Make captions*.
2. The captions worker of the assistant server (`python -m darimaa_bot.captions`, run every two
   minutes by a systemd timer) takes the job with `local_darimaa_get_caption_jobs`, downloads the
   video through `webservice/pluginfile.php` with the bot's token, cuts its sound at the pauses
   into pieces of at most 20 seconds with ffmpeg and sends them to the OpenAI speech-to-text API. It sends the captions back with
   `local_darimaa_save_caption`. The plugin stores no AI key: Moodle's AI subsystem has no
   speech-to-text action, so this runs on the assistant server with its own key.
3. The captions are a **draft**. The teacher watches the video with the captions under it, corrects
   the text (written as WebVTT: a time line and the text) and publishes it. Nothing is shown to
   students before that. Published captions can be corrected, downloaded as a `.vtt` file, or taken
   back to a draft.
4. On *Students who need captions* the teacher marks the students who are shown captions. Only the
   mark is kept, never a reason. A student does not mark themselves.
5. A marked student who opens the File activity sees, under Moodle's player, the line being spoken in
   large letters and a button for the whole text, where a click on a time plays from there. A Folder
   activity, and every File activity too, gets links to watch its videos with captions on
   `local/darimaa/watch.php`.

The bot's service may download files only for this: `local_darimaa_pluginfile()` gives the bot the
video of a job it is working on, nothing else. Captions belong to one version of a video; when the file
is replaced they are no longer shown and can be made again. A job the server took but did not answer
within three hours is given out again, at most three times.

## Third-party code

PDF files are read with [PdfParser](https://github.com/smalot/pdfparser) 2.13.1 by Sebastien
Malot, bundled in `lib/pdfparser` and listed in `thirdpartylibs.xml`. Its licence, LGPL-3.0, is
compatible with this plugin's GPL-3.0-or-later. It is pure PHP and runs no external program. See
`lib/pdfparser/readme_moodle.txt` for how to update it.

## Roadmap

- Reminder text drafted with the Moodle AI subsystem
- Quiz results explained in plain language
- Answers to free-text questions from course materials (AI), in Moodle and in Messenger
- Reminders delivered to Telegram and Messenger by a message output plugin

## License

GNU GPL v3 or later. Copyright 2026 Khuygbaatar Ochirkhuyag.
