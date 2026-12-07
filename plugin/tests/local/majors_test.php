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

use local_darimaa\form\major_form;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the majors of the admission.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(majors::class)]
#[CoversClass(major_form::class)]
final class majors_test extends \advanced_testcase {
    /**
     * Majors are added in order, edited, hidden, moved and deleted.
     */
    public function test_add_edit_hide_move_delete(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $tourism = $generator->create_major(['name' => 'Tourism', 'shortname' => 'TOUR', 'codeprefix' => 'TR']);
        $software = $generator->create_major(['name' => 'Software', 'shortname' => 'SW']);
        $nursing = $generator->create_major(['name' => 'Nursing', 'shortname' => 'NURSE', 'visible' => 0]);

        $this->assertEquals([$tourism->id, $software->id, $nursing->id], array_keys(majors::get_all()));
        $this->assertEquals([$tourism->id => 'Tourism', $software->id => 'Software'], majors::get_menu());
        $this->assertCount(3, majors::get_menu(false));
        $this->assertSame('TR', $tourism->codeprefix);
        $this->assertNull($software->codeprefix);

        majors::save((object) ['id' => $software->id, 'name' => ' Software engineering ', 'shortname' => 'SW', 'visible' => 1]);
        $this->assertSame('Software engineering', majors::get_all()[$software->id]->name);

        majors::move($nursing->id, true);
        $this->assertEquals([$tourism->id, $nursing->id, $software->id], array_keys(majors::get_all()));
        majors::move($tourism->id, true);
        $this->assertEquals([$tourism->id, $nursing->id, $software->id], array_keys(majors::get_all()));
        majors::move($software->id, false);
        $this->assertEquals([$tourism->id, $nursing->id, $software->id], array_keys(majors::get_all()));

        majors::set_visible($nursing->id, true);
        majors::set_visible($tourism->id, false);
        $this->assertEquals([$nursing->id, $software->id], array_keys(majors::get_menu()));

        majors::delete($tourism->id);
        $this->assertEquals([$nursing->id, $software->id], array_keys(majors::get_all()));
    }

    /**
     * Short names are unique without regard to capital letters, and the form says so.
     */
    public function test_short_names_are_unique(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_darimaa');
        $software = $generator->create_major(['name' => 'Software', 'shortname' => 'SW']);

        $this->assertTrue(majors::shortname_taken('sw'));
        $this->assertFalse(majors::shortname_taken('SW', (int) $software->id));
        $this->assertFalse(majors::shortname_taken('TOUR'));

        major_form::mock_submit(['id' => 0, 'action' => 'edit', 'name' => 'Another', 'shortname' => 'Sw', 'visible' => 1]);
        $form = new major_form();
        $this->assertNull($form->get_data());
        $this->assertArrayHasKey('shortname', $form->validation(
            ['id' => 0, 'name' => 'Another', 'shortname' => 'Sw'],
            []
        ));

        major_form::mock_submit(['id' => 0, 'action' => 'edit', 'name' => 'Tourism', 'shortname' => 'TOUR', 'visible' => 1]);
        $form = new major_form();
        $data = $form->get_data();
        $this->assertSame('TOUR', $data->shortname);
        $this->assertArrayHasKey('name', $form->validation(['id' => 0, 'name' => '  ', 'shortname' => 'X'], []));
    }
}
