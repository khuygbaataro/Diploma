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
 * The majors of the admission: what applicants can apply for.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class majors {
    /** @var string The table. */
    public const TABLE = 'local_darimaa_major';

    /**
     * Returns the majors in their order.
     *
     * @param bool $visibleonly Only the majors applicants can choose.
     * @return \stdClass[] Keyed by id.
     */
    public static function get_all(bool $visibleonly = false): array {
        global $DB;
        return $DB->get_records(self::TABLE, $visibleonly ? ['visible' => 1] : [], 'sortorder, id');
    }

    /**
     * Returns the names of the majors for a select menu.
     *
     * @param bool $visibleonly Only the majors applicants can choose.
     * @return string[] Names keyed by id.
     */
    public static function get_menu(bool $visibleonly = true): array {
        $menu = [];
        foreach (self::get_all($visibleonly) as $major) {
            $menu[$major->id] = self::name($major);
        }
        return $menu;
    }

    /**
     * Returns the name of a major, ready to show.
     *
     * @param \stdClass $major The major.
     * @return string
     */
    public static function name(\stdClass $major): string {
        return format_string($major->name, true, ['context' => \core\context\system::instance()]);
    }

    /**
     * Whether another major has this short name already, without regard to capital letters.
     *
     * @param string $shortname The short name.
     * @param int $exceptid A major to leave out, the one being edited.
     * @return bool
     */
    public static function shortname_taken(string $shortname, int $exceptid = 0): bool {
        global $DB;
        return $DB->record_exists_select(
            self::TABLE,
            $DB->sql_equal('shortname', ':shortname', false) . ' AND id <> :id',
            ['shortname' => trim($shortname), 'id' => $exceptid]
        );
    }

    /**
     * Adds or updates a major. A new major comes last.
     *
     * @param \stdClass $data With name, shortname, codeprefix and visible, and id to update.
     * @return int The id.
     */
    public static function save(\stdClass $data): int {
        global $DB;

        $record = (object) [
            'name' => trim((string) $data->name),
            'shortname' => trim((string) $data->shortname),
            'codeprefix' => trim((string) ($data->codeprefix ?? '')) ?: null,
            'visible' => empty($data->visible) ? 0 : 1,
            'timemodified' => time(),
        ];
        if (!empty($data->id)) {
            $record->id = (int) $DB->get_field(self::TABLE, 'id', ['id' => $data->id], MUST_EXIST);
            $DB->update_record(self::TABLE, $record);
            return $record->id;
        }
        $record->sortorder = (int) $DB->get_field_sql('SELECT MAX(sortorder) FROM {' . self::TABLE . '}') + 1;
        $record->timecreated = $record->timemodified;
        return (int) $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Shows or hides a major on the form.
     *
     * @param int $id The major.
     * @param bool $visible Whether to show it.
     */
    public static function set_visible(int $id, bool $visible): void {
        global $DB;
        $DB->get_field(self::TABLE, 'id', ['id' => $id], MUST_EXIST);
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'visible' => $visible ? 1 : 0, 'timemodified' => time()]);
    }

    /**
     * Moves a major one place up or down.
     *
     * @param int $id The major.
     * @param bool $up Up (earlier) or down (later).
     */
    public static function move(int $id, bool $up): void {
        global $DB;

        $ids = array_keys(self::get_all());
        $index = array_search($id, $ids);
        if ($index === false) {
            throw new \dml_missing_record_exception(self::TABLE);
        }
        $other = $up ? $index - 1 : $index + 1;
        if (!isset($ids[$other])) {
            return;
        }
        [$ids[$index], $ids[$other]] = [$ids[$other], $ids[$index]];
        $transaction = $DB->start_delegated_transaction();
        foreach (array_values($ids) as $position => $majorid) {
            $DB->set_field(self::TABLE, 'sortorder', $position + 1, ['id' => $majorid]);
        }
        $transaction->allow_commit();
    }

    /**
     * Counts the applicants of each major, in all years.
     *
     * @return int[] Numbers keyed by major id; majors without applicants are left out.
     */
    public static function count_applicants(): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            'SELECT majorid, COUNT(1) FROM {' . applicants::TABLE . '} GROUP BY majorid'
        ));
    }

    /**
     * Deletes a major that no applicant applied for. A major with applicants can only be hidden.
     *
     * @param int $id The major.
     * @throws \core\exception\moodle_exception When the major has applicants.
     */
    public static function delete(int $id): void {
        global $DB;
        if ($DB->record_exists(applicants::TABLE, ['majorid' => $id])) {
            throw new \core\exception\moodle_exception('major_inuse', 'local_darimaa');
        }
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }
}
