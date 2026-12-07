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
 * Email templates of the admission: one for every major, and one for the majors without their own.
 *
 * Staff see the email filled in for the applicant and send it with one click. Moodle's outgoing
 * mail sends it, and the timeline keeps who sent which subject when. Nothing is sent by itself.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email_templates {
    /** @var string The table of the templates. */
    public const TABLE = 'local_darimaa_emailtpl';

    /** @var int The major id of the template for the majors without their own. */
    public const DEFAULT_MAJOR = 0;

    /** @var string[] The placeholders a template can use, such as {firstname}. */
    public const PLACEHOLDERS = ['firstname', 'lastname', 'major', 'year'];

    /** @var int The longest subject. */
    public const MAX_SUBJECT = 255;

    /**
     * Returns every template.
     *
     * @return \stdClass[] Keyed by major id; 0 is the template for the majors without their own.
     */
    public static function get_all(): array {
        global $DB;
        $templates = [];
        foreach ($DB->get_records(self::TABLE, null, 'majorid') as $template) {
            $templates[(int) $template->majorid] = $template;
        }
        return $templates;
    }

    /**
     * Returns the template of a major, or the template for the majors without their own.
     *
     * @param int $majorid The major; 0 for the template of the majors without their own.
     * @param bool $fallback Whether to give the template of the majors without their own when the major has none.
     * @return \stdClass|null
     */
    public static function get(int $majorid, bool $fallback = true): ?\stdClass {
        global $DB;

        $majorids = $fallback && $majorid !== self::DEFAULT_MAJOR ? [$majorid, self::DEFAULT_MAJOR] : [$majorid];
        [$insql, $params] = $DB->get_in_or_equal($majorids);
        $found = [];
        foreach ($DB->get_records_select(self::TABLE, "majorid $insql", $params) as $template) {
            $found[(int) $template->majorid] = $template;
        }
        return $found[$majorid] ?? $found[self::DEFAULT_MAJOR] ?? null;
    }

    /**
     * Adds or changes the template of a major.
     *
     * @param int $majorid The major; 0 for the template of the majors without their own.
     * @param string $subject The subject.
     * @param string $body The text.
     * @return int The template's id.
     * @throws \core\exception\moodle_exception For an empty subject or text, or a major that does not exist.
     */
    public static function save(int $majorid, string $subject, string $body): int {
        global $DB;

        $subject = trim($subject);
        $body = trim($body);
        if ($subject === '' || $body === '' || \core_text::strlen($subject) > self::MAX_SUBJECT) {
            throw new \core\exception\moodle_exception('emailtemplate_empty', 'local_darimaa');
        }
        if ($majorid !== self::DEFAULT_MAJOR && !$DB->record_exists(majors::TABLE, ['id' => $majorid])) {
            throw new \core\exception\moodle_exception('invalidparameter', 'debug');
        }
        $now = time();
        $existing = $DB->get_record(self::TABLE, ['majorid' => $majorid]);
        if ($existing) {
            $DB->update_record(self::TABLE, (object) [
                'id' => $existing->id,
                'subject' => $subject,
                'body' => $body,
                'timemodified' => $now,
            ]);
            return (int) $existing->id;
        }
        return (int) $DB->insert_record(self::TABLE, (object) [
            'majorid' => $majorid,
            'subject' => $subject,
            'body' => $body,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Deletes the template of a major.
     *
     * @param int $majorid The major; 0 for the template of the majors without their own.
     */
    public static function delete(int $majorid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['majorid' => $majorid]);
    }

    /**
     * Fills in a template for an applicant.
     *
     * @param \stdClass $template The template.
     * @param \stdClass $applicant The applicant.
     * @return array subject and body, plain text.
     */
    public static function fill(\stdClass $template, \stdClass $applicant): array {
        $majorname = majors::get_menu(false)[$applicant->majorid] ?? '';
        $values = [
            '{firstname}' => trim($applicant->firstname),
            '{lastname}' => trim($applicant->lastname),
            '{major}' => format_string($majorname, true, ['context' => \core\context\system::instance(), 'escape' => false]),
            '{year}' => (string) (int) $applicant->admissionyear,
        ];
        return [
            'subject' => strtr($template->subject, $values),
            'body' => strtr($template->body, $values),
        ];
    }

    /**
     * Returns the email an applicant would get now, for staff to read before they send it.
     *
     * @param \stdClass $applicant The applicant.
     * @return array|null subject and body, or null when the applicant has no email address or there is no template.
     */
    public static function preview(\stdClass $applicant): ?array {
        if (!self::can_receive($applicant)) {
            return null;
        }
        $template = self::get((int) $applicant->majorid);
        return $template ? self::fill($template, $applicant) : null;
    }

    /**
     * Whether an applicant has an email address mail can go to.
     *
     * @param \stdClass $applicant The applicant.
     * @return bool
     */
    public static function can_receive(\stdClass $applicant): bool {
        return trim((string) $applicant->email) !== '' && validate_email($applicant->email);
    }

    /**
     * Sends the email of the applicant's major to the applicant, from the no-reply address of the site,
     * and writes it to the timeline.
     *
     * @param int $applicantid The applicant.
     * @param int $userid The staff member who sends it.
     * @return bool Whether Moodle's outgoing mail took the email.
     * @throws \core\exception\moodle_exception When the applicant has no email address or there is no template.
     */
    public static function send(int $applicantid, int $userid): bool {
        $applicant = applicants::get($applicantid);
        $email = self::preview($applicant);
        if ($email === null) {
            throw new \core\exception\moodle_exception(
                self::can_receive($applicant) ? 'emailtemplate_none' : 'emailtemplate_noaddress',
                'local_darimaa'
            );
        }

        // Applicants are not users: the recipient is made up from their name and email address only.
        $recipient = \core_user::get_noreply_user();
        $recipient->id = -1;
        $recipient->email = trim($applicant->email);
        $recipient->firstname = trim($applicant->firstname);
        $recipient->lastname = trim($applicant->lastname);
        $recipient->mailformat = 0; // Plain text.
        $recipient->maildisplay = 0;

        $sent = email_to_user($recipient, \core_user::get_noreply_user(), $email['subject'], $email['body']);
        if ($sent) {
            applicant_timeline::add_email($applicantid, $userid, $email['subject']);
        }
        return (bool) $sent;
    }
}
