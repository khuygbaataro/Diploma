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

namespace local_darimaa\local;

/**
 * The applicants of the admission: people who sent the public form or whom staff added by hand.
 *
 * Applicants are not Moodle users, and nothing here creates an account or enrols anybody.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applicants {
    /** @var string The table of applicants. */
    public const TABLE = 'local_darimaa_applicant';

    /** @var string The table of exam results. */
    public const SCORES = 'local_darimaa_appscore';

    /** @var string The file area of the exam score certificates, in the system context. */
    public const FILEAREA = 'admission';

    /** @var string A new applicant. */
    public const STATUS_NEW = 'new';

    /** @var string Staff talked to the applicant. */
    public const STATUS_CONTACTED = 'contacted';

    /** @var string Staff approved the applicant. */
    public const STATUS_APPROVED = 'approved';

    /** @var string The applicant confirmed and gets an account: comes in a later version. */
    public const STATUS_CONFIRMED = 'confirmed';

    /** @var string The applicant does not come, or was not approved. */
    public const STATUS_DECLINED = 'declined';

    /** @var string[] The statuses, in order. */
    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_CONTACTED,
        self::STATUS_APPROVED,
        self::STATUS_CONFIRMED,
        self::STATUS_DECLINED,
    ];

    /** @var string[] The chances of enrolment staff can mark; '' means not set. */
    public const CHANCES = ['high', 'medium', 'low'];

    /** @var string An applicant who sent the public form. */
    public const SOURCE_FORM = 'form';

    /** @var string An applicant whom staff added by hand. */
    public const SOURCE_STAFF = 'staff';

    /** @var int The most exam results of one applicant. */
    public const MAX_SCORES = 6;

    /** @var float The highest exam score. */
    public const MAX_SCORE = 800;

    /** @var string[] The file types of the certificate, by extension, with the first bytes of such a file. */
    public const FILE_TYPES = [
        'pdf' => '%PDF',
        'jpg' => "\xFF\xD8\xFF",
        'jpeg' => "\xFF\xD8\xFF",
        'png' => "\x89PNG",
    ];

    /** @var string[] The fields of an applicant that the form and staff fill in. */
    public const FIELDS = ['lastname', 'firstname', 'phone', 'email', 'school', 'city', 'majorid'];

    /**
     * Adds an applicant with their exam results.
     *
     * @param \stdClass $data The fields of {@see self::FIELDS}, and consent.
     * @param array[] $scores The exam results: subject and score.
     * @param string $source {@see self::SOURCE_FORM} or {@see self::SOURCE_STAFF}.
     * @param int $createdby The staff member who added the applicant, 0 for the form.
     * @return int The applicant's id.
     */
    public static function create(\stdClass $data, array $scores, string $source, int $createdby = 0): int {
        global $DB;

        $now = time();
        $record = self::clean($data);
        $record->admissionyear = (int) ($data->admissionyear ?? admissions::year());
        $record->status = self::STATUS_NEW;
        $record->chance = null;
        $record->source = $source === self::SOURCE_STAFF ? self::SOURCE_STAFF : self::SOURCE_FORM;
        $record->consent = empty($data->consent) ? 0 : 1;
        $record->createdby = $createdby;
        $record->timecreated = $now;
        $record->timemodified = $now;

        $transaction = $DB->start_delegated_transaction();
        $record->id = (int) $DB->insert_record(self::TABLE, $record);
        self::save_scores($record->id, $scores);
        $transaction->allow_commit();

        \local_darimaa\event\applicant_created::create([
            'context' => \core\context\system::instance(),
            'objectid' => $record->id,
            'other' => ['source' => $record->source],
        ])->trigger();
        return $record->id;
    }

    /**
     * Changes the fields and the exam results of an applicant, as staff corrected them.
     *
     * @param int $id The applicant.
     * @param \stdClass $data The fields of {@see self::FIELDS}.
     * @param array[] $scores The exam results: subject and score.
     */
    public static function update(int $id, \stdClass $data, array $scores): void {
        global $DB;

        $record = self::clean($data);
        $record->id = self::get($id)->id;
        $record->timemodified = time();
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record(self::TABLE, $record);
        self::save_scores($id, $scores);
        $transaction->allow_commit();
    }

    /**
     * Returns the full name of an applicant, last name first, ready to show.
     *
     * @param \stdClass $applicant The applicant.
     * @return string
     */
    public static function name(\stdClass $applicant): string {
        return s(trim($applicant->lastname . ' ' . $applicant->firstname));
    }

    /**
     * Returns the names of the statuses.
     *
     * @return string[] Keyed by status.
     */
    public static function status_names(): array {
        $names = [];
        foreach (self::STATUSES as $status) {
            $names[$status] = get_string('applicant_status_' . $status, 'local_darimaa');
        }
        return $names;
    }

    /**
     * Returns the names of the chances, with '' for not set.
     *
     * @return string[] Keyed by chance.
     */
    public static function chance_names(): array {
        $names = ['' => get_string('applicant_chance_none', 'local_darimaa')];
        foreach (self::CHANCES as $chance) {
            $names[$chance] = get_string('applicant_chance_' . $chance, 'local_darimaa');
        }
        return $names;
    }

    /**
     * Takes the public form of a visitor: checks that admissions are open, the hidden field and the
     * hourly limit, then adds the applicant and stores the certificate.
     *
     * A filled hidden field means a robot: nothing is stored, and the visitor sees the same
     * thank-you page as everybody else.
     *
     * @param \stdClass $data The form data.
     * @param string $ip The visitor's address.
     * @param string|null $path The certificate file, if one was attached.
     * @param string $filename The certificate's file name.
     * @return int|null The applicant's id, or null for a robot.
     * @throws \core\exception\moodle_exception When admissions are closed, the address sent too many
     *         forms or the major cannot be chosen.
     */
    public static function submit(\stdClass $data, string $ip, ?string $path = null, string $filename = ''): ?int {
        if (!admissions::is_open()) {
            throw new \core\exception\moodle_exception('admission_closed', 'local_darimaa');
        }
        if (rate_limiter::is_limited($ip)) {
            throw new \core\exception\moodle_exception('admission_toomany', 'local_darimaa');
        }
        rate_limiter::record($ip);
        if (trim((string) ($data->website ?? '')) !== '') {
            return null;
        }
        if (!array_key_exists((int) ($data->majorid ?? 0), majors::get_menu())) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        if (empty($data->consent)) {
            throw new \core\exception\moodle_exception('admission_consentneeded', 'local_darimaa');
        }

        $id = self::create($data, self::scores_from_form($data), self::SOURCE_FORM);
        if ($path !== null) {
            self::store_certificate($id, $path, $filename);
        }
        return $id;
    }

    /**
     * Returns an applicant.
     *
     * @param int $id The applicant.
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Returns the exam results of an applicant.
     *
     * @param int $id The applicant.
     * @return array[] subject and score, in order.
     */
    public static function get_scores(int $id): array {
        global $DB;
        $scores = [];
        foreach ($DB->get_records(self::SCORES, ['applicantid' => $id], 'sortorder, id') as $row) {
            $scores[] = ['subject' => $row->subject, 'score' => (float) $row->score];
        }
        return $scores;
    }

    /**
     * Replaces the exam results of an applicant.
     *
     * @param int $id The applicant.
     * @param array[] $scores subject and score; empty rows are left out.
     */
    public static function save_scores(int $id, array $scores): void {
        global $DB;

        $DB->delete_records(self::SCORES, ['applicantid' => $id]);
        $order = 0;
        foreach (array_slice(self::clean_scores($scores), 0, self::MAX_SCORES) as $score) {
            $DB->insert_record(self::SCORES, (object) [
                'applicantid' => $id,
                'sortorder' => $order++,
                'subject' => $score['subject'],
                'score' => $score['score'],
            ]);
        }
    }

    /**
     * Reads the exam rows of the form: subject0 and points0 to subject5 and points5.
     *
     * @param \stdClass $data The form data.
     * @return array[] subject and score of the filled rows.
     */
    public static function scores_from_form(\stdClass $data): array {
        $scores = [];
        for ($i = 0; $i < self::MAX_SCORES; $i++) {
            $scores[] = [
                'subject' => (string) ($data->{'subject' . $i} ?? ''),
                'score' => (string) ($data->{'points' . $i} ?? ''),
            ];
        }
        return self::clean_scores($scores);
    }

    /**
     * Checks one exam row of a form.
     *
     * @param string $subject The subject.
     * @param string $score The score as typed.
     * @return string|null The error's string id, or null when the row is fine or empty.
     */
    public static function check_score_row(string $subject, string $score): ?string {
        $subject = trim($subject);
        $score = trim($score);
        if ($subject === '' && $score === '') {
            return null;
        }
        if ($subject === '' || $score === '') {
            return 'admission_scorebothneeded';
        }
        if (\core_text::strlen($subject) > 100) {
            return 'admission_scoresubjectlong';
        }
        $number = self::parse_score($score);
        if ($number === null || $number < 0 || $number > self::MAX_SCORE) {
            return 'admission_scorerange';
        }
        return null;
    }

    /**
     * Reads a score as typed, with a point or a comma before the decimals.
     *
     * @param string $score The score.
     * @return float|null The number, or null when it is not one.
     */
    public static function parse_score(string $score): ?float {
        $score = str_replace(',', '.', trim($score));
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $score)) {
            return null;
        }
        return (float) $score;
    }

    /**
     * Checks a phone number: digits, spaces, dashes, brackets and one plus, with 6 to 15 digits.
     *
     * @param string $phone The number.
     * @return bool
     */
    public static function valid_phone(string $phone): bool {
        $phone = trim($phone);
        if (!preg_match('/^[0-9 +()\-]{6,30}$/', $phone) || substr_count($phone, '+') > 1) {
            return false;
        }
        $digits = strlen(preg_replace('/\D/', '', $phone));
        return $digits >= 6 && $digits <= 15;
    }

    /**
     * Checks an attached certificate: its size, and that it is a PDF, JPG or PNG by name and content.
     *
     * @param string $path The file.
     * @param string $filename Its name.
     * @return string|null The error's string id, or null when the file is fine.
     */
    public static function check_certificate(string $path, string $filename): ?string {
        $size = is_readable($path) ? filesize($path) : false;
        if ($size === false || $size === 0) {
            return 'admission_fileempty';
        }
        if ($size > admissions::max_bytes()) {
            return 'admission_filetoobig';
        }
        $extension = \core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!isset(self::FILE_TYPES[$extension])) {
            return 'admission_filetype';
        }
        $start = (string) file_get_contents($path, false, null, 0, 8);
        if (!str_starts_with($start, self::FILE_TYPES[$extension])) {
            return 'admission_filetype';
        }
        return null;
    }

    /**
     * Checks an upload of the form, as PHP received it.
     *
     * @param array|null $upload The entry of $_FILES, or null when there is none.
     * @return string|null The error's string id, or null when there is no file or it is fine.
     */
    public static function check_upload(?array $upload): ?string {
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return 'admission_filetoobig';
        }
        if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            return 'admission_fileempty';
        }
        return self::check_certificate($upload['tmp_name'], (string) $upload['name']);
    }

    /**
     * Stores the certificate of an applicant with the File API, replacing any earlier one.
     *
     * @param int $id The applicant.
     * @param string $path The file.
     * @param string $filename Its name.
     * @return \stored_file
     */
    public static function store_certificate(int $id, string $path, string $filename): \stored_file {
        $fs = get_file_storage();
        $context = \core\context\system::instance();
        $fs->delete_area_files($context->id, 'local_darimaa', self::FILEAREA, $id);
        $extension = \core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $name = clean_param(pathinfo($filename, PATHINFO_FILENAME), PARAM_FILE) ?: 'certificate';
        return $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'local_darimaa',
            'filearea' => self::FILEAREA,
            'itemid' => $id,
            'filepath' => '/',
            'filename' => \core_text::substr($name, 0, 100) . '.' . $extension,
        ], $path);
    }

    /**
     * Returns the certificate of an applicant.
     *
     * @param int $id The applicant.
     * @return \stored_file|null
     */
    public static function get_certificate(int $id): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            \core\context\system::instance()->id,
            'local_darimaa',
            self::FILEAREA,
            $id,
            'id',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Takes the fields of an applicant from form data, trimmed, with empty optional ones as null.
     *
     * @param \stdClass $data The data.
     * @return \stdClass
     */
    private static function clean(\stdClass $data): \stdClass {
        $record = new \stdClass();
        foreach (self::FIELDS as $field) {
            $value = trim((string) ($data->$field ?? ''));
            $record->$field = $field === 'majorid' ? (int) $value : $value;
        }
        foreach (['email', 'school', 'city'] as $optional) {
            $record->$optional = $record->$optional === '' ? null : $record->$optional;
        }
        return $record;
    }

    /**
     * Leaves out empty and wrong exam rows, and turns scores into numbers.
     *
     * @param array[] $scores subject and score.
     * @return array[]
     */
    private static function clean_scores(array $scores): array {
        $clean = [];
        foreach ($scores as $score) {
            $subject = trim((string) ($score['subject'] ?? ''));
            $points = trim((string) ($score['score'] ?? ''));
            if (self::check_score_row($subject, $points) !== null || $subject === '') {
                continue;
            }
            $clean[] = ['subject' => $subject, 'score' => self::parse_score($points)];
        }
        return $clean;
    }
}
