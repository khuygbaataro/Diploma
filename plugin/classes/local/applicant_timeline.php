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
 * The work of admissions staff on one applicant: the status, the chance of enrolment and the
 * timeline of notes. Every change of the status or the chance is written to the timeline.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applicant_timeline {
    /** @var string The table of the timeline. */
    public const TABLE = 'local_darimaa_appnote';

    /** @var string A note written by staff. */
    public const TYPE_NOTE = 'note';

    /** @var string A change of the status. */
    public const TYPE_STATUS = 'status';

    /** @var string A change of the chance. */
    public const TYPE_CHANCE = 'chance';

    /** @var string An email sent to the applicant; the note is its subject. */
    public const TYPE_EMAIL = 'email';

    /** @var string[] The results of a call or a visit. */
    public const CONTACT_RESULTS = ['reached', 'noanswer', 'callback'];

    /**
     * The statuses staff can choose now. "confirmed" comes with the account, in a later version.
     *
     * @return string[] Names keyed by status.
     */
    public static function choosable_statuses(): array {
        $names = applicants::status_names();
        unset($names[applicants::STATUS_CONFIRMED]);
        return $names;
    }

    /**
     * Changes the status of an applicant, and writes the change to the timeline.
     *
     * @param int $id The applicant.
     * @param string $status The new status.
     * @param int $userid The staff member.
     * @return bool Whether the status changed.
     * @throws \core\exception\moodle_exception For "confirmed" or an unknown status.
     */
    public static function set_status(int $id, string $status, int $userid): bool {
        if (!array_key_exists($status, self::choosable_statuses())) {
            throw new \core\exception\moodle_exception(
                $status === applicants::STATUS_CONFIRMED ? 'applicant_confirmedlater' : 'invalidparameter',
                $status === applicants::STATUS_CONFIRMED ? 'local_darimaa' : 'debug'
            );
        }
        return self::change($id, 'status', $status, self::TYPE_STATUS, $userid);
    }

    /**
     * Changes the chance of enrolment of an applicant, and writes the change to the timeline.
     *
     * @param int $id The applicant.
     * @param string $chance high, medium or low, or '' for not set.
     * @param int $userid The staff member.
     * @return bool Whether the chance changed.
     * @throws \core\exception\moodle_exception For an unknown chance.
     */
    public static function set_chance(int $id, string $chance, int $userid): bool {
        if ($chance !== '' && !in_array($chance, applicants::CHANCES, true)) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        return self::change($id, 'chance', $chance, self::TYPE_CHANCE, $userid);
    }

    /**
     * Adds a note of staff to the timeline.
     *
     * @param int $id The applicant.
     * @param int $userid The staff member.
     * @param string $note What they wrote.
     * @param string $contactresult reached, noanswer or callback, or '' when the note is not about a call.
     * @return int The note's id.
     * @throws \core\exception\moodle_exception When there is neither a note nor a result, or the result is unknown.
     */
    public static function add_note(int $id, int $userid, string $note, string $contactresult = ''): int {
        global $DB;

        $note = trim($note);
        if ($contactresult !== '' && !in_array($contactresult, self::CONTACT_RESULTS, true)) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        if ($note === '' && $contactresult === '') {
            throw new \core\exception\moodle_exception('applicant_noteempty', 'local_darimaa');
        }
        applicants::get($id);
        $noteid = self::write($id, $userid, self::TYPE_NOTE, null, null, $note === '' ? null : $note, $contactresult ?: null);
        $DB->set_field(applicants::TABLE, 'timemodified', time(), ['id' => $id]);
        return $noteid;
    }

    /**
     * Writes an email sent to an applicant to the timeline.
     *
     * @param int $id The applicant.
     * @param int $userid The staff member who sent it.
     * @param string $subject The subject of the email.
     * @return int The entry's id.
     */
    public static function add_email(int $id, int $userid, string $subject): int {
        global $DB;

        $entryid = self::write($id, $userid, self::TYPE_EMAIL, null, null, $subject, null);
        $DB->set_field(applicants::TABLE, 'timemodified', time(), ['id' => $id]);
        return $entryid;
    }

    /**
     * Returns the timeline of an applicant, newest first, with the names of the staff members, in one query.
     *
     * @param int $id The applicant.
     * @return \stdClass[] With type, contactresult, oldvalue, newvalue, note, timecreated, userid and staff
     *                     (the full name, or '' when not known).
     */
    public static function get_entries(int $id): array {
        global $DB;

        $userfields = \core_user\fields::for_name()->get_sql('u');
        $entries = $DB->get_records_sql(
            "SELECT n.*, u.id AS staffid {$userfields->selects}
               FROM {" . self::TABLE . "} n
          LEFT JOIN {user} u ON u.id = n.userid AND u.deleted = 0
              WHERE n.applicantid = :applicantid
           ORDER BY n.timecreated DESC, n.id DESC",
            ['applicantid' => $id] + $userfields->params
        );
        foreach ($entries as $entry) {
            $entry->staff = $entry->staffid ? fullname($entry) : '';
        }
        return $entries;
    }

    /**
     * Describes a change in the timeline, for example "Status: New → Contacted".
     *
     * @param \stdClass $entry A status or chance entry.
     * @return string Plain text.
     */
    public static function describe_change(\stdClass $entry): string {
        $names = $entry->type === self::TYPE_STATUS ? applicants::status_names() : applicants::chance_names();
        return get_string('applicant_change_' . $entry->type, 'local_darimaa', [
            'from' => $names[(string) $entry->oldvalue] ?? (string) $entry->oldvalue,
            'to' => $names[(string) $entry->newvalue] ?? (string) $entry->newvalue,
        ]);
    }

    /**
     * Changes a field of an applicant and writes the change.
     *
     * @param int $id The applicant.
     * @param string $field status or chance.
     * @param string $value The new value; '' for a chance that is not set.
     * @param string $type The timeline type.
     * @param int $userid The staff member.
     * @return bool Whether the value changed.
     */
    private static function change(int $id, string $field, string $value, string $type, int $userid): bool {
        global $DB;

        $applicant = applicants::get($id);
        $old = (string) $applicant->$field;
        if ($old === $value) {
            return false;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record(applicants::TABLE, (object) [
            'id' => $id,
            $field => $value === '' ? null : $value,
            'timemodified' => time(),
        ]);
        self::write($id, $userid, $type, $old, $value, null, null);
        $transaction->allow_commit();
        return true;
    }

    /**
     * Writes an entry of the timeline.
     *
     * @param int $id The applicant.
     * @param int $userid The staff member.
     * @param string $type note, status, chance or email.
     * @param string|null $old The value before a change.
     * @param string|null $new The value after a change.
     * @param string|null $note The note.
     * @param string|null $contactresult The result of a call.
     * @return int The entry's id.
     */
    private static function write(
        int $id,
        int $userid,
        string $type,
        ?string $old,
        ?string $new,
        ?string $note,
        ?string $contactresult
    ): int {
        global $DB;
        return (int) $DB->insert_record(self::TABLE, (object) [
            'applicantid' => $id,
            'userid' => $userid,
            'type' => $type,
            'contactresult' => $contactresult,
            'oldvalue' => $old,
            'newvalue' => $new,
            'note' => $note,
            'timecreated' => time(),
        ]);
    }
}
