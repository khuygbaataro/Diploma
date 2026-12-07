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
 * Allows at most a few admission forms per hour from one address.
 *
 * The times are kept in Moodle's cache under a hash of the address, so the address itself is
 * stored nowhere and forgotten after an hour.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_limiter {
    /** @var int The most forms from one address in the window. */
    public const LIMIT = 5;

    /** @var int The window, in seconds. */
    public const WINDOW = HOURSECS;

    /**
     * Whether the address has sent the most forms allowed in the last hour.
     *
     * @param string $ip The address.
     * @param int|null $now The time now, for tests.
     * @return bool
     */
    public static function is_limited(string $ip, ?int $now = null): bool {
        return count(self::recent($ip, $now ?? time())) >= self::LIMIT;
    }

    /**
     * Remembers that the address sent a form.
     *
     * @param string $ip The address.
     * @param int|null $now The time now, for tests.
     */
    public static function record(string $ip, ?int $now = null): void {
        $now = $now ?? time();
        $times = self::recent($ip, $now);
        $times[] = $now;
        self::cache()->set(self::key($ip), $times);
    }

    /**
     * The times the address sent a form in the last hour.
     *
     * @param string $ip The address.
     * @param int $now The time now.
     * @return int[]
     */
    private static function recent(string $ip, int $now): array {
        $times = self::cache()->get(self::key($ip));
        if (!is_array($times)) {
            return [];
        }
        return array_values(array_filter($times, static fn($time): bool => (int) $time > $now - self::WINDOW));
    }

    /**
     * The cache key of an address: a hash, with the site's secret identifier.
     *
     * @param string $ip The address.
     * @return string
     */
    private static function key(string $ip): string {
        return sha1(get_site_identifier() . '/' . $ip);
    }

    /**
     * The cache.
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make('local_darimaa', 'applyrate');
    }
}
