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

namespace local_darimaa\tests;

use core_ai\aiactions\base;
use core_ai\aiactions\responses\response_base;
use core_ai\aiactions\responses\response_generate_text;

/**
 * A stand-in for Moodle's AI manager: it answers with scripted replies and keeps the prompts.
 *
 * Put it in place with \core\di::set(\core_ai\manager::class, $fake). A null reply stands for
 * Moodle's answer when no provider is set up.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_ai_manager extends \core_ai\manager {
    /** @var string[] The prompts sent, in order. */
    public array $prompts = [];

    /** @var bool What is_action_available() says. */
    public bool $available = true;

    /**
     * Makes the fake.
     *
     * @param array $replies The generated texts to give, in order; null for "no provider".
     */
    public function __construct(
        /** @var array The replies still to give. */
        public array $replies = [],
    ) {
        global $DB;
        parent::__construct($DB);
    }

    #[\Override]
    public function process_action(base $action): response_base {
        $this->prompts[] = $action->get_configuration('prompttext');
        $reply = array_shift($this->replies);
        if ($reply === null) {
            // Moodle's answer when no provider is set up. Moodle 5.1 and later also want an error name.
            $args = ['success' => false, 'errorcode' => -1, 'errormessage' => 'No providers available to process the action.'];
            $parameters = (new \ReflectionMethod(response_generate_text::class, '__construct'))->getParameters();
            if (in_array('error', array_map(static fn(\ReflectionParameter $p): string => $p->getName(), $parameters), true)) {
                $args['error'] = 'No providers available to process the action.';
            }
            return new response_generate_text(...$args);
        }
        $response = new response_generate_text(success: true);
        $response->set_response_data(['generatedcontent' => $reply]);
        return $response;
    }

    #[\Override]
    public function is_action_available(string $actionclass): bool {
        return $this->available;
    }
}
