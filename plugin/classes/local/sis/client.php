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

namespace local_darimaa\local\sis;

use core\exception\moodle_exception;

/**
 * Reads the semesters and the classes of a semester from the student information system.
 *
 * The system answers two requests, both with the token of the settings as a Bearer token:
 * GET {url}/api/v1/semesters and GET {url}/api/v1/semesters/{code}/classes. Moodle sends nothing
 * else: no names, no codes. The answers are checked here, so the rest of the plugin can trust them.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var int Seconds to wait for an answer. */
    public const TIMEOUT = 30;

    /** @var int The longest code the plugin accepts from the system. */
    public const MAX_CODE = 100;

    /** @var string The address of the system, without /api/v1. */
    private string $url;

    /** @var string The API token. */
    private string $token;

    /**
     * Creates a client.
     *
     * @param string $url The address of the system, without /api/v1.
     * @param string $token The API token.
     */
    public function __construct(string $url, string $token) {
        $this->url = rtrim($url, '/');
        $this->token = $token;
    }

    /**
     * Whether the address and the token are set.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        return trim((string) get_config('local_darimaa', 'sisurl')) !== ''
            && trim((string) get_config('local_darimaa', 'sistoken')) !== '';
    }

    /**
     * A client with the address and the token of the settings.
     *
     * @return self
     * @throws moodle_exception When they are not set.
     */
    public static function from_config(): self {
        if (!self::is_configured()) {
            throw new moodle_exception('sis_notconfigured', 'local_darimaa');
        }
        return new self(
            rtrim(trim((string) get_config('local_darimaa', 'sisurl')), '/'),
            trim((string) get_config('local_darimaa', 'sistoken'))
        );
    }

    /**
     * The semesters of the system.
     *
     * @return array[] Each with code, name, startdate, enddate (texts) and current (bool).
     * @throws moodle_exception When the system cannot be read or its answer is wrong.
     */
    public function get_semesters(): array {
        $body = $this->get('/api/v1/semesters');
        if (!isset($body['semesters']) || !is_array($body['semesters'])) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', 'semesters');
        }
        return array_map([self::class, 'semester'], array_values($body['semesters']));
    }

    /**
     * The classes of a semester.
     *
     * @param string $code The semester.
     * @return array semester (as from get_semesters()) and classes: each with id, subjectcode,
     *               subjectname, teachercode, teacherlastname, teacherfirstname, group and students
     *               (each with code, lastname and firstname).
     * @throws moodle_exception When the system cannot be read, has no such semester or answers wrongly.
     */
    public function get_classes(string $code): array {
        $body = $this->get('/api/v1/semesters/' . rawurlencode($code) . '/classes');
        if (!isset($body['semester'], $body['classes']) || !is_array($body['semester']) || !is_array($body['classes'])) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', 'classes');
        }
        $semester = self::semester($body['semester']);
        if ($semester['code'] !== $code) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', 'semester');
        }
        $classes = [];
        foreach ($body['classes'] as $class) {
            $class = self::school_class($class);
            if (isset($classes[$class['id']])) {
                throw new moodle_exception('sis_baddata', 'local_darimaa', '', $class['id']);
            }
            $classes[$class['id']] = $class;
        }
        return ['semester' => $semester, 'classes' => array_values($classes)];
    }

    /**
     * Sends a GET request and decodes the JSON answer.
     *
     * @param string $path The path after the address.
     * @return array The decoded answer.
     * @throws moodle_exception
     */
    private function get(string $path): array {
        $http = \core\di::get(\core\http_client::class);
        try {
            $response = $http->request('GET', $this->url . $path, [
                'headers' => ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'],
                'timeout' => self::TIMEOUT,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            throw new moodle_exception('sis_unreachable', 'local_darimaa', '', $e->getMessage());
        }

        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            throw new moodle_exception('sis_unauthorized', 'local_darimaa');
        }
        if ($status === 404) {
            throw new moodle_exception('sis_nosemester', 'local_darimaa');
        }
        if ($status !== 200) {
            throw new moodle_exception('sis_unreachable', 'local_darimaa', '', 'HTTP ' . $status);
        }
        $body = json_decode((string) $response->getBody(), true);
        if (!is_array($body)) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', 'JSON');
        }
        return $body;
    }

    /**
     * Checks a semester.
     *
     * @param mixed $item What the system sent.
     * @return array code, name, startdate, enddate and current.
     * @throws moodle_exception
     */
    private static function semester(mixed $item): array {
        $code = self::code($item, 'code', 'semester');
        $start = self::text($item, 'startdate', 'semester');
        $end = self::text($item, 'enddate', 'semester');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', $code);
        }
        return [
            'code' => $code,
            'name' => self::text($item, 'name', 'semester'),
            'startdate' => $start,
            'enddate' => $end,
            'current' => !empty($item['current']),
        ];
    }

    /**
     * Checks a class.
     *
     * @param mixed $item What the system sent.
     * @return array As described at get_classes().
     * @throws moodle_exception
     */
    private static function school_class(mixed $item): array {
        $id = self::code($item, 'id', 'class');
        if (!isset($item['subject'], $item['teacher']) || !is_array($item['subject']) || !is_array($item['teacher'])) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', $id);
        }
        if (isset($item['students']) && !is_array($item['students'])) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', "$id: students");
        }
        $students = [];
        foreach ($item['students'] ?? [] as $student) {
            $code = self::code($student, 'code', $id);
            $students[\core_text::strtolower($code)] = [
                'code' => $code,
                'lastname' => self::text($student, 'lastname', $id, false),
                'firstname' => self::text($student, 'firstname', $id, false),
            ];
        }
        return [
            'id' => $id,
            'subjectcode' => self::code($item['subject'], 'code', $id),
            'subjectname' => self::text($item['subject'], 'name', $id),
            'teachercode' => self::code($item['teacher'], 'code', $id),
            'teacherlastname' => self::text($item['teacher'], 'lastname', $id, false),
            'teacherfirstname' => self::text($item['teacher'], 'firstname', $id, false),
            'group' => self::text($item, 'group', $id),
            'students' => array_values($students),
        ];
    }

    /**
     * Reads a text of an item.
     *
     * @param mixed $item The item.
     * @param string $key The key.
     * @param string $where What to name in the error.
     * @param bool $required Whether an empty text is an error.
     * @return string The text, trimmed and cleaned.
     * @throws moodle_exception
     */
    private static function text(mixed $item, string $key, string $where, bool $required = true): string {
        $value = is_array($item) ? ($item[$key] ?? '') : null;
        if (!is_string($value) || ($required && trim($value) === '')) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', "$where: $key");
        }
        return clean_param(trim($value), PARAM_TEXT);
    }

    /**
     * Reads a code of an item: letters, digits, dots, underscores and hyphens.
     *
     * @param mixed $item The item.
     * @param string $key The key.
     * @param string $where What to name in the error.
     * @return string The code.
     * @throws moodle_exception
     */
    private static function code(mixed $item, string $key, string $where): string {
        $code = self::text($item, $key, $where);
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $code) || strlen($code) > self::MAX_CODE) {
            throw new moodle_exception('sis_baddata', 'local_darimaa', '', "$where: $key");
        }
        return $code;
    }
}
