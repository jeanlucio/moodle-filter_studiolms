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
 * Reads the dates and rules of an assignment for one person.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\local;

/**
 * The dates and rules of an assignment for the person looking at it.
 */
class assign_rules {
    /**
     * Returns the rules of an assignment for a user.
     *
     * A student gets their own values: overrides, relative dates and extension applied, never the ones of somebody else.
     * Who grades gets the values written in the settings, as in the grading summary.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user the rules are for.
     * @param bool $grader Whether the user grades the assignment.
     * @return array The keys opens, due, cutoff, timelimit, gradingdue and words (0 when they do not apply), extended and
     *               relativedue (bool), attempts (-1 for unlimited), types (names of what can be submitted), files (the
     *               keys count and size, or null) and team (the group of the student, '' for who grades, null when the
     *               students do not submit in groups).
     */
    public static function get_rules(\assign $assign, int $userid, bool $grader): array {
        if ($grader) {
            $instance = $assign->get_default_instance();
            $extension = 0;
        } else {
            // The assignment keeps one copy of its settings for each user, and writes the overrides in that copy.
            $assign->update_effective_access($userid);
            $instance = $assign->get_instance($userid);
            $flags = $assign->get_user_flags($userid, false);
            $extension = $flags ? (int) $flags->extensionduedate : 0;
        }

        $due = (int) $instance->duedate;
        $cutoff = (int) $instance->cutoffdate;
        $extended = $extension > $due;
        return [
            'opens' => (int) $instance->allowsubmissionsfromdate,
            'due' => $extended ? $extension : $due,
            'extended' => $extended,
            'relativedue' => $grader && $due > 0 && !empty($assign->get_course()->relativedatesmode),
            // An extension past the cut-off date replaces it, as in assign::submissions_open().
            'cutoff' => $extension > $cutoff ? 0 : $cutoff,
            'timelimit' => get_config('assign', 'enabletimelimit') ? (int) $instance->timelimit : 0,
            'attempts' => (int) $instance->maxattempts,
            'gradingdue' => $grader ? (int) $instance->gradingduedate : 0,
            'team' => $instance->teamsubmission ? self::get_team_name($assign, $instance, $userid, $grader) : null,
        ] + self::get_submission_rules($assign);
    }

    /**
     * Returns what the students submit, and its limits.
     *
     * @param \assign $assign The assignment.
     * @return array The keys types, files and words.
     */
    private static function get_submission_rules(\assign $assign): array {
        $rules = ['types' => [], 'files' => null, 'words' => 0];
        foreach ($assign->get_submission_plugins() as $plugin) {
            // The comments are a submission plugin too, on by default, but they receive no submission.
            if (!$plugin->is_enabled() || !$plugin->is_visible() || !$plugin->allow_submissions()) {
                continue;
            }
            $rules['types'][] = $plugin->get_name();
            if ($plugin->get_type() === 'file') {
                $rules['files'] = [
                    'count' => (int) $plugin->get_config('maxfilesubmissions'),
                    'size' => self::get_file_size($assign, (int) $plugin->get_config('maxsubmissionsizebytes')),
                ];
            } else if ($plugin->get_type() === 'onlinetext' && $plugin->get_config('wordlimitenabled')) {
                $rules['words'] = (int) $plugin->get_config('wordlimit');
            }
        }
        return $rules;
    }

    /**
     * Returns the largest file a student can send; zero in the settings means the limit of the course or of the site.
     *
     * @param \assign $assign The assignment.
     * @param int $maxbytes The limit in the settings of the assignment.
     * @return int
     */
    private static function get_file_size(\assign $assign, int $maxbytes): int {
        global $CFG;

        if ($maxbytes > 0) {
            return $maxbytes;
        }
        return (int) get_max_upload_file_size(
            $CFG->maxbytes,
            $assign->get_course()->maxbytes,
            get_config('assignsubmission_file', 'maxbytes')
        );
    }

    /**
     * Returns the name of the group a student submits for.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $instance The settings of the assignment.
     * @param int $userid The student.
     * @param bool $grader Whether the user grades the assignment.
     * @return string Plain text, empty for who grades.
     */
    private static function get_team_name(\assign $assign, \stdClass $instance, int $userid, bool $grader): string {
        if ($grader) {
            return '';
        }
        $group = $assign->get_submission_group($userid);
        if ($group) {
            return text::plain_string($group->name, $assign->get_context());
        }
        // Without exactly one group the student is in the default one, unless the assignment demands a group.
        if (empty($instance->preventsubmissionnotingroup)) {
            return get_string('defaultteam', 'assign');
        }
        return get_string($assign->get_all_groups($userid) ? 'multipleteams' : 'noteam', 'assign');
    }
}
