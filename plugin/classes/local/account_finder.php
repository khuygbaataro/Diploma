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
 * Finds accounts by a code kept in a user field: the username, the ID number or a custom profile field.
 *
 * Used for student codes (enrolment by code) and for the codes of the student information system.
 * Codes are matched without regard to capital letters. Deleted accounts and the guest are left out.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class account_finder {
    /**
     * Finds the accounts whose code is one of the given codes, with one query.
     *
     * @param string $field A field as {@see student_code::check_field()} returns it.
     * @param string[] $keys Codes in small letters.
     * @return array[] For each code that was found, the user records (id, suspended, auth and the
     *                 name fields) keyed by user id. More than one record means the code is not unique.
     */
    public static function find(string $field, array $keys): array {
        global $CFG, $DB;

        $keys = array_values(array_unique(array_filter($keys, static fn($key): bool => $key !== '')));
        if (!$keys) {
            return [];
        }
        $field = student_code::check_field($field);
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        [$insql, $params] = $DB->get_in_or_equal($keys, SQL_PARAMS_NAMED, 'code');
        $params['guestid'] = (int) $CFG->siteguest;

        if (str_starts_with($field, student_code::PROFILE_PREFIX)) {
            $params['shortname'] = substr($field, strlen(student_code::PROFILE_PREFIX));
            $codesql = 'LOWER(' . $DB->sql_compare_text('d.data', 255) . ')';
            $sql = "SELECT d.id AS rowid, u.id, u.suspended, u.auth, $codesql AS matchcode, $namefields
                      FROM {user_info_data} d
                      JOIN {user_info_field} f ON f.id = d.fieldid
                      JOIN {user} u ON u.id = d.userid
                     WHERE f.shortname = :shortname AND $codesql $insql
                           AND u.deleted = 0 AND u.id <> :guestid";
        } else {
            $sql = "SELECT u.id AS rowid, u.id, u.suspended, u.auth, LOWER(u.$field) AS matchcode, $namefields
                      FROM {user} u
                     WHERE LOWER(u.$field) $insql AND u.deleted = 0 AND u.id <> :guestid";
        }

        $accounts = [];
        foreach ($DB->get_records_sql($sql, $params) as $user) {
            $accounts[trim((string) $user->matchcode)][(int) $user->id] = $user;
        }
        return $accounts;
    }
}
