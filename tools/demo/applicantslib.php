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
 * Creates and deletes the demo applicants of the admission.
 *
 * This file is not part of the plugin and is not in the plugin's install package. It is for
 * test sites: it makes three invented majors with invented applicants, so that the admission
 * pages have something to show. All people in it are invented, and their phone numbers start
 * with 0000, which no real number does.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_darimaa\local\applicant_timeline;
use local_darimaa\local\applicants;
use local_darimaa\local\majors;

/**
 * The demo applicants: what they are, how they are created and how they are removed.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class darimaa_demo_applicants {
    /** @var string Name under which the script remembers what it created, in the site configuration. */
    public const CONFIG = 'darimaa_demo_applicants';

    /** @var int Number of demo applicants. */
    public const APPLICANTS = 40;

    /** @var string Start of the short name of every demo major. */
    public const MAJOR_PREFIX = 'DEMO26-';

    /** @var string Start of every demo phone number. */
    public const PHONE_PREFIX = '0000 ';

    /** @var string[] The demo majors: names keyed by short name. */
    public const MAJORS = [
        'DEMO26-TOUR' => 'Аялал жуулчлал (демо)',
        'DEMO26-SW' => 'Программ хангамж (демо)',
        'DEMO26-NURSE' => 'Сувилахуй (демо)',
    ];

    /** @var string[] The statuses, in turn. "Confirmed" comes in a later version. */
    private const STATUSES = ['new', 'new', 'contacted', 'contacted', 'contacted', 'approved', 'approved', 'declined'];

    /** @var string[] The chances, in turn; '' is not set. */
    private const CHANCES = ['', 'high', 'medium', 'low', 'high'];

    /** @var string[] Invented first names. */
    private const FIRSTNAMES = [
        'Ану', 'Болд', 'Саруул', 'Тэмүүлэн', 'Номин', 'Билгүүн', 'Мишээл', 'Тэлмэн', 'Оюу', 'Хулан',
        'Ганзориг', 'Энхжин', 'Сондор', 'Түвшин', 'Уянга', 'Цэцэг', 'Дөлгөөн', 'Эрдэнэ', 'Солонго', 'Тэргэл',
    ];

    /** @var string[] Invented fathers' names. The last name of every demo applicant ends with "(демо)". */
    private const LASTNAMES = ['Батын', 'Доржийн', 'Ганболдын', 'Сүхийн', 'Пүрэвийн', 'Лхагвын', 'Мягмарын'];

    /** @var string[] Invented schools. */
    private const SCHOOLS = ['1-р сургууль (демо)', '23-р сургууль (демо)', 'Номт сургууль (демо)', ''];

    /** @var string[] Cities and aimags. */
    private const CITIES = ['Улаанбаатар', 'Дархан-Уул', 'Орхон', 'Сэлэнгэ', ''];

    /** @var string[] Exam subjects. */
    private const SUBJECTS = ['Математик', 'Монгол хэл', 'Англи хэл', 'Биологи', 'Хими'];

    /** @var string[] Notes of staff, with the result of the call. */
    private const NOTES = [
        ['Ярьсан. Гэрчилгээгээ авчирна гэсэн.', 'reached'],
        ['', 'noanswer'],
        ['Маргааш дахин залгана.', 'callback'],
        ['Аав ээжтэйгээ зөвлөөд хариу өгнө.', 'reached'],
    ];

    /**
     * Returns what the script remembers about the demo applicants it created on this site.
     *
     * @return array|null With majorids and applicantids, or null when there are none.
     */
    public static function manifest(): ?array {
        $stored = get_config(self::CONFIG, 'manifest');
        $manifest = $stored ? json_decode($stored, true) : null;
        return is_array($manifest) ? $manifest : null;
    }

    /**
     * Lists the reasons why the demo applicants cannot be created on this site.
     *
     * @return string[] Empty when they can be created.
     */
    public static function blockers(): array {
        global $DB;

        $reasons = [];
        if (!class_exists(applicant_timeline::class)) {
            $reasons[] = 'The plugin local_darimaa 0.11.0 or later is not installed here.';
            return $reasons;
        }
        if (self::manifest()) {
            $reasons[] = 'The demo applicants already exist: this script created them on this site before.';
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys(self::MAJORS));
        $taken = $DB->get_fieldset_select(majors::TABLE, 'shortname', "shortname $insql", $params, 'shortname');
        if ($taken) {
            $reasons[] = 'These majors already exist: ' . implode(', ', $taken) . '.';
        }
        return $reasons;
    }

    /**
     * Returns the plan of every applicant. The plans are fixed, so that every status, every chance,
     * applicants with and without notes and with and without scores are always there.
     *
     * @return array[] Plans keyed by number, from 1: major (short name), firstname, lastname, phone, email,
     *                 school, city, source, status, chance, scores and notes.
     */
    public static function plans(): array {
        $majors = array_keys(self::MAJORS);
        $plans = [];
        for ($i = 1; $i <= self::APPLICANTS; $i++) {
            $scores = [];
            for ($row = 0; $row < $i % 4; $row++) {
                $scores[] = [
                    'subject' => self::SUBJECTS[($i + $row) % count(self::SUBJECTS)],
                    'score' => 420 + (($i * 37 + $row * 53) % 380),
                ];
            }
            $notes = [];
            for ($note = 0; $note < $i % 3; $note++) {
                $notes[] = self::NOTES[($i + $note) % count(self::NOTES)];
            }
            $plans[$i] = [
                'major' => $majors[$i % count($majors)],
                'firstname' => self::FIRSTNAMES[($i - 1) % count(self::FIRSTNAMES)],
                'lastname' => self::LASTNAMES[($i - 1) % count(self::LASTNAMES)] . ' (демо)',
                'phone' => self::PHONE_PREFIX . sprintf('%04d', $i),
                'email' => $i % 3 === 0 ? sprintf('applicant%02d@example.invalid', $i) : '',
                'school' => self::SCHOOLS[$i % count(self::SCHOOLS)],
                'city' => self::CITIES[$i % count(self::CITIES)],
                'source' => $i % 5 === 0 ? applicants::SOURCE_STAFF : applicants::SOURCE_FORM,
                'status' => self::STATUSES[$i % count(self::STATUSES)],
                'chance' => self::CHANCES[$i % count(self::CHANCES)],
                'scores' => $scores,
                'notes' => $notes,
            ];
        }
        return $plans;
    }

    /**
     * Creates the demo majors and applicants, with the status, chance and notes written by a staff member.
     *
     * Call {@see self::blockers()} first. Everything happens in one database transaction.
     *
     * @param int $staffid The staff member who writes the notes (the admin on a test site).
     * @return array With counts.
     */
    public static function create(int $staffid): array {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $majorids = [];
        foreach (self::MAJORS as $shortname => $name) {
            $majorids[$shortname] = majors::save((object) [
                'name' => $name,
                'shortname' => $shortname,
                'codeprefix' => '',
                'visible' => 1,
            ]);
        }

        $applicantids = [];
        $notes = 0;
        foreach (self::plans() as $plan) {
            $data = (object) [
                'lastname' => $plan['lastname'],
                'firstname' => $plan['firstname'],
                'phone' => $plan['phone'],
                'email' => $plan['email'],
                'school' => $plan['school'],
                'city' => $plan['city'],
                'majorid' => $majorids[$plan['major']],
                'consent' => $plan['source'] === applicants::SOURCE_FORM ? 1 : 0,
            ];
            $createdby = $plan['source'] === applicants::SOURCE_STAFF ? $staffid : 0;
            $id = applicants::create($data, $plan['scores'], $plan['source'], $createdby);
            $applicantids[] = $id;
            foreach ($plan['notes'] as [$text, $result]) {
                applicant_timeline::add_note($id, $staffid, $text, $result);
                $notes++;
            }
            applicant_timeline::set_status($id, $plan['status'], $staffid);
            applicant_timeline::set_chance($id, $plan['chance'], $staffid);
        }

        set_config('manifest', json_encode([
            'majorids' => array_values($majorids),
            'applicantids' => $applicantids,
        ]), self::CONFIG);
        $transaction->allow_commit();

        return [
            'majors' => count($majorids),
            'applicants' => count($applicantids),
            'notes' => $notes,
        ];
    }

    /**
     * Deletes the demo applicants and majors that this script created, and nothing else.
     *
     * An applicant or major that no longer looks like demo data is left alone and reported.
     *
     * @return array With deleted and skipped: lists of short descriptions.
     */
    public static function delete(): array {
        global $DB;

        $manifest = self::manifest();
        $deleted = [];
        $skipped = [];
        if (!$manifest) {
            return ['deleted' => $deleted, 'skipped' => $skipped];
        }

        $demomajors = [];
        foreach ($manifest['majorids'] as $majorid) {
            $major = $DB->get_record(majors::TABLE, ['id' => $majorid]);
            if ($major && str_starts_with($major->shortname, self::MAJOR_PREFIX)) {
                $demomajors[(int) $major->id] = $major;
            } else if ($major) {
                $skipped[] = 'major id ' . $major->id . ': it is no longer a demo major';
            }
        }

        $fs = get_file_storage();
        $context = \core\context\system::instance();
        $transaction = $DB->start_delegated_transaction();
        $demoids = [];
        foreach (array_chunk($manifest['applicantids'], 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            foreach ($DB->get_records_select(applicants::TABLE, "id $insql", $params) as $applicant) {
                $isdemo = isset($demomajors[(int) $applicant->majorid])
                    && str_starts_with($applicant->phone, self::PHONE_PREFIX)
                    && str_ends_with($applicant->lastname, '(демо)');
                if ($isdemo) {
                    $demoids[] = (int) $applicant->id;
                } else {
                    $skipped[] = 'applicant id ' . $applicant->id . ': it is no longer a demo applicant';
                }
            }
        }
        foreach ($demoids as $id) {
            $fs->delete_area_files($context->id, 'local_darimaa', applicants::FILEAREA, $id);
        }
        foreach (array_chunk($demoids, 500) as $chunk) {
            $DB->delete_records_list(applicant_timeline::TABLE, 'applicantid', $chunk);
            $DB->delete_records_list(applicants::SCORES, 'applicantid', $chunk);
            $DB->delete_records_list(applicants::TABLE, 'id', $chunk);
        }
        $deleted[] = count($demoids) . ' demo applicants';

        $majorcount = 0;
        foreach ($demomajors as $major) {
            if ($DB->record_exists(applicants::TABLE, ['majorid' => $major->id])) {
                $skipped[] = 'major ' . $major->shortname . ': other applicants chose it';
                continue;
            }
            majors::delete($major->id);
            $majorcount++;
        }
        $deleted[] = $majorcount . ' demo majors';

        unset_config('manifest', self::CONFIG);
        $transaction->allow_commit();

        return ['deleted' => $deleted, 'skipped' => $skipped];
    }
}
