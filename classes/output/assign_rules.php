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
 * Builds the template context of the assignment rules.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\output;

/**
 * Template context of rules.mustache for an assignment.
 */
class assign_rules {
    /**
     * Exports the context of the template, with a card only for what applies.
     *
     * @param array $rules The rules from local\assign_rules::get_rules().
     * @return array
     */
    public static function export_context(array $rules): array {
        $cards = [];
        if ($rules['opens'] > 0) {
            $cards[] = self::card('fa-calendar-plus', get_string('assign_opens', 'filter_studiolms'), self::date($rules['opens']));
        }
        if ($rules['due'] > 0) {
            $label = get_string($rules['extended'] ? 'assign_dueextended' : 'assign_due', 'filter_studiolms');
            $value = $rules['relativedue']
                ? get_string('relativedatessubmissiontimeleft', 'assign')
                : self::date($rules['due']);
            $cards[] = self::card('fa-calendar-days', $label, $value);
        }
        if ($rules['cutoff'] > 0) {
            $cards[] = self::card('fa-calendar-xmark', get_string('cutoffdate', 'assign'), self::date($rules['cutoff']));
        }
        if ($rules['timelimit'] > 0) {
            $cards[] = self::card('fa-clock', get_string('timelimit', 'assign'), format_time($rules['timelimit']));
        }
        if ($rules['attempts'] !== 1) {
            $value = $rules['attempts'] > 0 ? (string) $rules['attempts'] : get_string('unlimitedattempts', 'assign');
            $cards[] = self::card('fa-rotate-right', get_string('quiz_attempts', 'filter_studiolms'), $value);
        }
        $types = $rules['types'] ? implode(', ', $rules['types']) : get_string('noonlinesubmissions', 'assign');
        $cards[] = self::card('fa-paper-plane', get_string('assign_submission', 'filter_studiolms'), $types);
        if ($rules['files'] !== null) {
            $cards[] = self::card('fa-file-arrow-up', get_string('files'), self::files($rules['files']));
        }
        if ($rules['words'] > 0) {
            $label = get_string('wordlimit', 'assignsubmission_onlinetext');
            $cards[] = self::card('fa-align-left', $label, (string) $rules['words']);
        }
        if ($rules['team'] !== null) {
            $value = $rules['team'] === '' ? get_string('yes') : $rules['team'];
            $cards[] = self::card('fa-users', get_string('assign_ingroup', 'filter_studiolms'), $value);
        }
        if ($rules['gradingdue'] > 0) {
            $cards[] = self::card('fa-bell', get_string('gradingduedate', 'assign'), self::date($rules['gradingdue']));
        }
        return ['title' => get_string('assign_title', 'filter_studiolms'), 'cards' => $cards];
    }

    /**
     * Makes one card.
     *
     * @param string $icon The class of the icon.
     * @param string $label What the value is.
     * @param string $value The value, in plain text.
     * @return string[]
     */
    private static function card(string $icon, string $label, string $value): array {
        return ['icon' => $icon, 'label' => $label, 'value' => $value];
    }

    /**
     * Writes a date in the time zone of the viewer.
     *
     * @param int $time The timestamp.
     * @return string
     */
    private static function date(int $time): string {
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * Writes the limits of the files.
     *
     * @param int[] $files The keys count and size.
     * @return string
     */
    private static function files(array $files): string {
        $size = display_size($files['size']);
        if ($files['count'] === 1) {
            return get_string('assign_onefile', 'filter_studiolms', $size);
        }
        return get_string('assign_files', 'filter_studiolms', ['count' => $files['count'], 'size' => $size]);
    }
}
