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
 * Builds the template context of the progress of the submissions.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\output;

/**
 * Template context of submissions.mustache.
 */
class submissions {
    /**
     * Exports the context of the template.
     *
     * @param array $progress The progress from assign_submissions::get_progress(), with a total above zero.
     * @param \moodle_url $url The page with all the submissions.
     * @param bool $shownames False while the assignment is anonymous for the viewer.
     * @param bool $viewfullnames Whether the viewer sees the full names.
     * @return array
     */
    public static function export_context(array $progress, \moodle_url $url, bool $shownames, bool $viewfullnames): array {
        $team = $progress['team'];
        $bar = bar::export_context(['total' => $progress['total'], 'done' => $progress['submitted']], 0, [
            'title' => get_string('assign_submissions', 'filter_studiolms'),
            'done' => get_string('assign_done', 'filter_studiolms'),
            'todo' => get_string('assign_notsubmitted', 'filter_studiolms'),
            'note' => get_string($team ? 'assign_groupnote' : 'assign_studentnote', 'filter_studiolms'),
        ]);

        $graded = '';
        if ($progress['hasgrade'] && $progress['submitted'] > 0) {
            $graded = get_string(
                $team ? 'assign_gradedgroups' : 'assign_gradedstudents',
                'filter_studiolms',
                ['count' => $progress['graded'], 'total' => $progress['submitted']]
            );
        }

        $groups = array_map(
            fn(array $group): array => self::export_group($group, $progress, $shownames, $viewfullnames),
            $progress['groups']
        );
        $missing = $shownames ? self::export_missing($progress['missing'], $viewfullnames) : [];
        return [
            'bar' => $bar,
            'graded' => $graded,
            'hasgroups' => $groups !== [],
            'groups' => $groups,
            'hasmissing' => $missing !== [],
            'missing' => $missing,
            'showsubmittedby' => $shownames,
            'showgrading' => $progress['hasgrade'],
            'showconfirmed' => $progress['requireall'],
            'namesnotice' => $shownames ? '' : get_string('assign_namesblind', 'filter_studiolms'),
            'url' => $url->out(false),
        ];
    }

    /**
     * Exports the row of a group.
     *
     * @param array $group The group from assign_submissions::get_progress().
     * @param array $progress The whole progress.
     * @param bool $shownames False while the assignment is anonymous for the viewer.
     * @param bool $viewfullnames Whether the viewer sees the full names.
     * @return array
     */
    private static function export_group(array $group, array $progress, bool $shownames, bool $viewfullnames): array {
        $submitted = $group['status'] === ASSIGN_SUBMISSION_STATUS_SUBMITTED;
        $submittedby = $shownames && $group['submittedby'] ? fullname($group['submittedby'], $viewfullnames) : '';
        $modified = $group['timemodified'] > 0
            ? userdate($group['timemodified'], get_string('strftimedatetimeshort', 'langconfig'))
            : '';
        return [
            'name' => $group['name'] ?? get_string('defaultteam', 'assign'),
            'modified' => $modified,
            'submittedby' => $submittedby,
            'grading' => $progress['hasgrade'] && $submitted ? self::grading_text($group) : '',
            'members' => $group['members'],
            'confirmed' => get_string(
                'count_of',
                'filter_studiolms',
                ['count' => $group['confirmed'], 'total' => $group['members']]
            ),
        ] + self::export_status($group['status']);
    }

    /**
     * Exports the students who have not submitted, by name.
     *
     * @param array[] $missing The students from assign_submissions::get_progress().
     * @param bool $viewfullnames Whether the viewer sees the full names.
     * @return array[]
     */
    private static function export_missing(array $missing, bool $viewfullnames): array {
        $rows = array_map(
            fn(array $row): array => ['name' => fullname($row['user'], $viewfullnames)] + self::export_status($row['status']),
            $missing
        );
        \core_collator::asort_array_of_arrays_by_key($rows, 'name');
        return array_values($rows);
    }

    /**
     * Exports the status of a submission, always in words.
     *
     * @param string $status The status of the submission.
     * @return string[]
     */
    private static function export_status(string $status): array {
        return ['status' => $status, 'statustext' => get_string('submissionstatus_' . $status, 'assign')];
    }

    /**
     * Says whether the members of a group that submitted have their grades.
     *
     * @param array $group The group from assign_submissions::get_progress().
     * @return string
     */
    private static function grading_text(array $group): string {
        if ($group['graded'] === 0) {
            return get_string('assign_notgraded', 'filter_studiolms');
        }
        if ($group['graded'] === $group['members']) {
            return get_string('graded', 'assign');
        }
        return get_string(
            'assign_partlygraded',
            'filter_studiolms',
            ['count' => $group['graded'], 'total' => $group['members']]
        );
    }
}
