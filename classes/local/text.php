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
 * Turns stored names into plain text for the templates.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\local;

/**
 * Plain text of the names the widgets show.
 */
class text {
    /**
     * Returns a stored name as plain text, so the template escapes it once.
     *
     * The result of format_string() is already HTML: a name such as "A & B" would be escaped twice by the template.
     *
     * @param string $text The stored name.
     * @param \context $context The context the name belongs to.
     * @return string
     */
    public static function plain_string(string $text, \context $context): string {
        return html_entity_decode(strip_tags(format_string($text, true, ['context' => $context])), ENT_QUOTES, 'UTF-8');
    }
}
