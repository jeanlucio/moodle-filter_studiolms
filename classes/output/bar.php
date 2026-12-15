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
 * Builds the template context of a bar with two parts.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\output;

use filter_studiolms\local\participation;

/**
 * Template context of bar.mustache.
 */
class bar {
    /**
     * Exports the context of the template.
     *
     * @param int[] $counts The keys total (the whole population, above zero) and done.
     * @param int $hiddenbelow When above 0, the minimum class size that hides the bar from students.
     * @param string[] $texts The title, the label of each part (done and todo) and the note; the ones of the forum by default.
     * @return array
     */
    public static function export_context(array $counts, int $hiddenbelow = 0, array $texts = []): array {
        $total = $counts['total'];
        $numbers = ['done' => $counts['done'], 'todo' => max(0, $total - $counts['done'])];
        $texts += [
            'title' => get_string('participation', 'filter_studiolms'),
            'done' => get_string('participated', 'filter_studiolms'),
            'todo' => get_string('notparticipated', 'filter_studiolms'),
            'note' => get_string('barnote', 'filter_studiolms'),
        ];
        $percentages = participation::percentages($counts['done'], $total);

        $segments = [];
        foreach ($numbers as $key => $count) {
            $segments[] = [
                'key' => $key,
                'label' => $texts[$key],
                'percent' => $percentages[$key],
                'width' => number_format($count * 100 / $total, 2, '.', ''),
                'hasbar' => $count > 0,
                'counttext' => get_string('count_of', 'filter_studiolms', ['count' => $count, 'total' => $total]),
            ];
        }

        return [
            'title' => $texts['title'],
            'segments' => $segments,
            'note' => $texts['note'],
            'notice' => $hiddenbelow > 0 ? get_string('hiddenforstudents', 'filter_studiolms', $hiddenbelow) : '',
        ];
    }
}
