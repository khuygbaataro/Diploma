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
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for reading the student information system. All people are invented.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(client::class)]
final class client_test extends \advanced_testcase {
    /**
     * An answer of the classes request.
     *
     * @return array
     */
    public static function classes_body(): array {
        return [
            'semester' => ['code' => '2026-1', 'name' => 'Autumn 2026', 'startdate' => '2026-09-01',
                'enddate' => '2026-12-25', 'current' => true],
            'classes' => [[
                'id' => '2026-1-SUB1-A',
                'subject' => ['code' => 'SUB1', 'name' => 'Subject one', 'credits' => 3],
                'teacher' => ['code' => 'sis26t001', 'lastname' => 'Bat', 'firstname' => 'Saraa'],
                'group' => 'A',
                'schedule' => [['day' => 1, 'start' => '08:00', 'end' => '09:30', 'room' => '301']],
                'students' => [
                    ['code' => 'sis26b001', 'lastname' => 'Dorj', 'firstname' => 'Anu'],
                    ['code' => 'SIS26B001', 'lastname' => 'Dorj', 'firstname' => 'Anu'],
                    ['code' => 'sis26b002', 'lastname' => '', 'firstname' => 'Bold'],
                ],
            ]],
        ];
    }

    /**
     * Sets the plugin up for a system at an invented address, with a mocked HTTP client.
     *
     * @param array|null $history Filled with the requests sent.
     * @return \GuzzleHttp\Handler\MockHandler The answers to give.
     */
    private function mock(?array &$history = null): \GuzzleHttp\Handler\MockHandler {
        $this->resetAfterTest();
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedports', '');
        set_config('sisurl', 'https://sis.example.edu/', 'local_darimaa');
        set_config('sistoken', 'secret-token', 'local_darimaa');
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        return $mock;
    }

    /**
     * Without an address or a token there is no client.
     */
    public function test_not_configured(): void {
        $this->resetAfterTest();
        $this->assertFalse(client::is_configured());
        set_config('sisurl', 'https://sis.example.edu', 'local_darimaa');
        $this->assertFalse(client::is_configured());
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('sis_notconfigured', 'local_darimaa'));
        client::from_config();
    }

    /**
     * The semesters are read with the token, and only the expected fields come back.
     */
    public function test_semesters(): void {
        $history = [];
        $mock = $this->mock($history);
        $mock->append(new Response(200, [], json_encode(['semesters' => [
            ['code' => '2026-1', 'name' => 'Autumn <b>2026</b>', 'startdate' => '2026-09-01', 'enddate' => '2026-12-25',
                'current' => true, 'extra' => 'ignored'],
        ]])));

        $semesters = client::from_config()->get_semesters();

        $this->assertSame([[
            'code' => '2026-1',
            'name' => 'Autumn 2026',
            'startdate' => '2026-09-01',
            'enddate' => '2026-12-25',
            'current' => true,
        ]], $semesters);
        $request = $history[0]['request'];
        $this->assertSame('https://sis.example.edu/api/v1/semesters', (string) $request->getUri());
        $this->assertSame('Bearer secret-token', $request->getHeaderLine('Authorization'));
    }

    /**
     * A class is read with its subject, teacher and students; a student listed twice counts once.
     */
    public function test_classes(): void {
        $history = [];
        $mock = $this->mock($history);
        $mock->append(new Response(200, [], json_encode(self::classes_body())));

        $result = client::from_config()->get_classes('2026-1');

        $this->assertSame('https://sis.example.edu/api/v1/semesters/2026-1/classes', (string) $history[0]['request']->getUri());
        $this->assertSame('2026-1', $result['semester']['code']);
        $this->assertSame([[
            'id' => '2026-1-SUB1-A',
            'subjectcode' => 'SUB1',
            'subjectname' => 'Subject one',
            'teachercode' => 'sis26t001',
            'teacherlastname' => 'Bat',
            'teacherfirstname' => 'Saraa',
            'group' => 'A',
            'students' => [
                ['code' => 'SIS26B001', 'lastname' => 'Dorj', 'firstname' => 'Anu'],
                ['code' => 'sis26b002', 'lastname' => '', 'firstname' => 'Bold'],
            ],
        ]], $result['classes']);
    }

    /**
     * Answers that cannot be used.
     *
     * @return array
     */
    public static function bad_answers(): array {
        $body = self::classes_body();
        $noteacher = $body;
        unset($noteacher['classes'][0]['teacher']);
        $badcode = $body;
        $badcode['classes'][0]['students'][0]['code'] = 'bad code';
        $othersemester = $body;
        $othersemester['semester']['code'] = '2026-2';
        $twice = $body;
        $twice['classes'][] = $body['classes'][0];
        $nogroup = $body;
        $nogroup['classes'][0]['group'] = ' ';
        return [
            'refused token' => [new Response(401), 'sis_unauthorized'],
            'forbidden' => [new Response(403), 'sis_unauthorized'],
            'no semester' => [new Response(404), 'sis_nosemester'],
            'server error' => [new Response(500), 'sis_unreachable'],
            'not JSON' => [new Response(200, [], '<html>'), 'sis_baddata'],
            'no classes' => [new Response(200, [], json_encode(['semester' => $body['semester']])), 'sis_baddata'],
            'no teacher' => [new Response(200, [], json_encode($noteacher)), 'sis_baddata'],
            'bad code' => [new Response(200, [], json_encode($badcode)), 'sis_baddata'],
            'other semester' => [new Response(200, [], json_encode($othersemester)), 'sis_baddata'],
            'class twice' => [new Response(200, [], json_encode($twice)), 'sis_baddata'],
            'empty group' => [new Response(200, [], json_encode($nogroup)), 'sis_baddata'],
        ];
    }

    /**
     * Every wrong answer stops with a clear error.
     *
     * @param Response $response The answer.
     * @param string $error The identifier of the expected error.
     */
    #[DataProvider('bad_answers')]
    public function test_bad_answers(Response $response, string $error): void {
        $mock = $this->mock();
        $mock->append($response);
        try {
            client::from_config()->get_classes('2026-1');
            $this->fail('No error');
        } catch (moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * A system that cannot be reached gives a clear error.
     */
    public function test_unreachable(): void {
        $mock = $this->mock();
        $mock->append(new \GuzzleHttp\Exception\ConnectException('Connection refused', new \GuzzleHttp\Psr7\Request('GET', 'x')));
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage('Connection refused');
        client::from_config()->get_semesters();
    }
}
