<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Tests of the plain text helper.
 *
 * @package    filter_studiolms
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\local;

/**
 * Tests of filter_studiolms\local\text.
 *
 * @covers \filter_studiolms\local\text
 */
final class text_test extends \advanced_testcase {
    /**
     * A name comes back as it was typed, whatever the site does with tags.
     *
     * @dataProvider striptags_provider
     * @param int $striptags The value of formatstringstriptags.
     * @return void
     */
    public function test_plain_string(int $striptags): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', $striptags);
        $this->assertSame('A & B > 3', text::plain_string('A & B > 3', \context_system::instance()));
        $this->assertSame('"Os 4" d\'Ávila', text::plain_string('"Os 4" d\'Ávila', \context_system::instance()));
    }

    /**
     * Both values of formatstringstriptags.
     *
     * @return array
     */
    public static function striptags_provider(): array {
        return ['on' => [1], 'off' => [0]];
    }
}
