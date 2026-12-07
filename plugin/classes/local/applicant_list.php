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
 * The applicant list of admissions staff: filters, counts, pages and the download.
 *
 * Every function runs a fixed number of queries, whatever the number of applicants.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applicant_list {
    /** @var string The chance filter for applicants without a chance. */
    public const CHANCE_NONE = 'none';

    /** @var int Applicants on one page. */
    public const PER_PAGE = 50;

    /**
     * Reads the filters from the page parameters.
     *
     * @return array year, majorid, status, chance and search.
     */
    public static function filters_from_page(): array {
        return self::clean_filters([
            'year' => optional_param('year', admissions::year(), PARAM_INT),
            'majorid' => optional_param('majorid', 0, PARAM_INT),
            'status' => optional_param('status', '', PARAM_ALPHA),
            'chance' => optional_param('chance', '', PARAM_ALPHA),
            'search' => optional_param('search', '', PARAM_TEXT),
        ]);
    }

    /**
     * Fills in and checks filters: unknown values mean no filter.
     *
     * @param array $filters year, majorid, status, chance and search; all optional.
     * @return array
     */
    public static function clean_filters(array $filters): array {
        $status = (string) ($filters['status'] ?? '');
        $chance = (string) ($filters['chance'] ?? '');
        return [
            'year' => (int) ($filters['year'] ?? admissions::year()),
            'majorid' => (int) ($filters['majorid'] ?? 0),
            'status' => in_array($status, applicants::STATUSES, true) ? $status : '',
            'chance' => in_array($chance, array_merge(applicants::CHANCES, [self::CHANCE_NONE]), true) ? $chance : '',
            'search' => trim((string) ($filters['search'] ?? '')),
        ];
    }

    /**
     * Builds the condition of the filters on the applicant table, aliased a.
     *
     * @param array $filters As from {@see self::clean_filters()}.
     * @param string[] $skip Filters to leave out.
     * @return array The SQL and its named parameters.
     */
    public static function where(array $filters, array $skip = []): array {
        global $DB;

        $filters = self::clean_filters($filters);
        $where = ['a.admissionyear = :year'];
        $params = ['year' => $filters['year']];
        if ($filters['majorid'] && !in_array('majorid', $skip, true)) {
            $where[] = 'a.majorid = :majorid';
            $params['majorid'] = $filters['majorid'];
        }
        if ($filters['status'] !== '' && !in_array('status', $skip, true)) {
            $where[] = 'a.status = :status';
            $params['status'] = $filters['status'];
        }
        if ($filters['chance'] !== '' && !in_array('chance', $skip, true)) {
            if ($filters['chance'] === self::CHANCE_NONE) {
                $where[] = 'a.chance IS NULL';
            } else {
                $where[] = 'a.chance = :chance';
                $params['chance'] = $filters['chance'];
            }
        }
        if ($filters['search'] !== '' && !in_array('search', $skip, true)) {
            $text = '%' . $DB->sql_like_escape($filters['search']) . '%';
            $digits = preg_replace('/\D/', '', $filters['search']);
            $fullname = $DB->sql_concat_join("' '", ['a.lastname', 'a.firstname']);
            $conditions = [
                $DB->sql_like($fullname, ':search1', false),
                $DB->sql_like($DB->sql_concat_join("' '", ['a.firstname', 'a.lastname']), ':search2', false),
                $DB->sql_like('a.phone', ':search3', false),
            ];
            $params += ['search1' => $text, 'search2' => $text, 'search3' => $text];
            if (strlen($digits) >= 3) {
                // Phone numbers are found without regard to spaces, dashes and brackets.
                $phone = "REPLACE(REPLACE(REPLACE(REPLACE(a.phone, ' ', ''), '-', ''), '(', ''), ')', '')";
                $conditions[] = $DB->sql_like($phone, ':digits', false);
                $params['digits'] = '%' . $digits . '%';
            }
            $where[] = '(' . implode(' OR ', $conditions) . ')';
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Returns one page of the filtered applicants, newest first, with the major's name and the exam rows.
     *
     * @param array $filters As from {@see self::clean_filters()}.
     * @param int $page The page, from 0.
     * @param int $perpage Applicants on a page.
     * @return array total (int) and rows (\stdClass[] with majorname and scores).
     */
    public static function get_page(array $filters, int $page = 0, int $perpage = self::PER_PAGE): array {
        global $DB;

        [$where, $params] = self::where($filters);
        $total = $DB->count_records_sql('SELECT COUNT(1) FROM {' . applicants::TABLE . "} a WHERE $where", $params);
        $rows = $DB->get_records_sql(
            'SELECT a.*, m.name AS majorname
               FROM {' . applicants::TABLE . '} a
               JOIN {' . majors::TABLE . "} m ON m.id = a.majorid
              WHERE $where
           ORDER BY a.timecreated DESC, a.id DESC",
            $params,
            $page * $perpage,
            $perpage
        );
        self::add_scores($rows);
        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * Counts the applicants of a year by status and by major, whatever the other filters.
     *
     * @param int $year The admission year.
     * @return array status (numbers keyed by status, every status included) and major (numbers keyed by major id).
     */
    public static function get_counts(int $year): array {
        global $DB;

        $status = array_fill_keys(applicants::STATUSES, 0);
        $rows = $DB->get_records_sql_menu(
            'SELECT status, COUNT(1) FROM {' . applicants::TABLE . '} WHERE admissionyear = :year GROUP BY status',
            ['year' => $year]
        );
        foreach ($rows as $key => $count) {
            $status[$key] = (int) $count;
        }
        $major = array_map('intval', $DB->get_records_sql_menu(
            'SELECT majorid, COUNT(1) FROM {' . applicants::TABLE . '} WHERE admissionyear = :year GROUP BY majorid',
            ['year' => $year]
        ));
        return ['status' => $status, 'major' => $major];
    }

    /**
     * Returns the admission years that have applicants, and the current one, newest first.
     *
     * @return int[]
     */
    public static function get_years(): array {
        global $DB;
        $years = array_map('intval', $DB->get_fieldset_sql('SELECT DISTINCT admissionyear FROM {' . applicants::TABLE . '}'));
        $years[] = admissions::year();
        $years = array_unique($years);
        rsort($years);
        return $years;
    }

    /**
     * The columns of the download.
     *
     * @return string[] Titles keyed by column.
     */
    public static function export_columns(): array {
        $columns = [
            'id' => 'ID',
            'timecreated' => get_string('applicant_timecreated', 'local_darimaa'),
            'admissionyear' => get_string('admissionyear', 'local_darimaa'),
        ];
        foreach (['lastname', 'firstname', 'phone', 'email', 'school', 'city'] as $field) {
            $columns[$field] = get_string('applicant_' . $field, 'local_darimaa');
        }
        return $columns + [
            'major' => get_string('major', 'local_darimaa'),
            'status' => get_string('applicant_status', 'local_darimaa'),
            'chance' => get_string('applicant_chance', 'local_darimaa'),
            'source' => get_string('applicant_source', 'local_darimaa'),
            'scores' => get_string('admission_scores', 'local_darimaa'),
        ];
    }

    /**
     * Returns every filtered applicant as rows of the download, oldest first.
     *
     * Two queries: the applicants, and the exam rows of all of them.
     *
     * @param array $filters As from {@see self::clean_filters()}.
     * @return array[] Rows keyed by the columns of {@see self::export_columns()}.
     */
    public static function get_export_rows(array $filters): array {
        global $DB;

        [$where, $params] = self::where($filters);
        $rows = $DB->get_records_sql(
            'SELECT a.*, m.name AS majorname
               FROM {' . applicants::TABLE . '} a
               JOIN {' . majors::TABLE . "} m ON m.id = a.majorid
              WHERE $where
           ORDER BY a.timecreated, a.id",
            $params
        );
        $scores = [];
        $records = $DB->get_records_sql(
            'SELECT s.id, s.applicantid, s.subject, s.score
               FROM {' . applicants::SCORES . '} s
               JOIN {' . applicants::TABLE . "} a ON a.id = s.applicantid
              WHERE $where
           ORDER BY s.applicantid, s.sortorder, s.id",
            $params
        );
        foreach ($records as $score) {
            $scores[$score->applicantid][] = $score->subject . ': ' . format_float((float) $score->score, -1);
        }

        $statuses = applicants::status_names();
        $chances = applicants::chance_names();
        $export = [];
        foreach ($rows as $row) {
            $export[] = [
                'id' => (int) $row->id,
                'timecreated' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
                'admissionyear' => (int) $row->admissionyear,
                'lastname' => $row->lastname,
                'firstname' => $row->firstname,
                'phone' => $row->phone,
                'email' => (string) $row->email,
                'school' => (string) $row->school,
                'city' => (string) $row->city,
                'major' => format_string($row->majorname, true, ['context' => \core\context\system::instance()]),
                'status' => $statuses[$row->status] ?? $row->status,
                'chance' => $chances[(string) $row->chance] ?? '',
                'source' => get_string('applicant_source_' . $row->source, 'local_darimaa'),
                'scores' => implode('; ', $scores[$row->id] ?? []),
            ];
        }
        return $export;
    }

    /**
     * Adds the exam rows to applicants, with one query.
     *
     * @param \stdClass[] $rows Applicants keyed by id; each gets scores (subject and score rows).
     */
    private static function add_scores(array $rows): void {
        global $DB;

        foreach ($rows as $row) {
            $row->scores = [];
        }
        if (!$rows) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
        $scores = $DB->get_records_select(applicants::SCORES, "applicantid $insql", $params, 'applicantid, sortorder, id');
        foreach ($scores as $score) {
            $rows[$score->applicantid]->scores[] = ['subject' => $score->subject, 'score' => (float) $score->score];
        }
    }
}
