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
 * The [ASSIGNINFO] widget: the rules of the assignment the text belongs to, and its submissions for who grades.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\widget;

use filter_studiolms\local\assign_rules;
use filter_studiolms\local\assign_submissions;
use filter_studiolms\local\participation;
use filter_studiolms\output\assign_rules as rules_output;
use filter_studiolms\output\submissions as submissions_output;

/**
 * Draws the dates and rules of the assignment for the person looking at it and, only for who grades, the submissions.
 */
class assigninfo implements widget {
    #[\Override]
    public function get_id(): string {
        return 'assigninfo';
    }

    #[\Override]
    public function get_marker(): string {
        return 'ASSIGNINFO';
    }

    #[\Override]
    public function supports_context(\context $context): bool {
        return $this->get_cm($context) !== null;
    }

    #[\Override]
    public function render(\context $context, array $options): string {
        global $CFG, $OUTPUT, $USER;

        $cm = $this->get_cm($context);
        if ($cm === null || !$cm->uservisible || self::get_hold_cache()->get($cm->id)) {
            return '';
        }
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $assign = new \assign($context, $cm, $cm->get_course());
        $grader = has_any_capability(['mod/assign:grade', 'mod/assign:viewgrades'], $context);
        $rules = assign_rules::get_rules($assign, (int) $USER->id, $grader);
        return $OUTPUT->render_from_template('filter_studiolms/assigninfo', [
            'rules' => rules_output::export_context($rules),
            'submissions' => $this->export_submissions($assign, $cm, $context),
        ]);
    }

    /**
     * Draws nothing for an assignment until the end of the request.
     *
     * When a teacher grants an extension, the assignment filters its description as the teacher and stores the result in
     * the calendar of the student, which would hand the names of the class to the student.
     *
     * @param int $cmid The course module id of the assignment.
     */
    public static function hold(int $cmid): void {
        self::get_hold_cache()->set($cmid, true);
    }

    /**
     * Returns where the assignments held in this request are noted.
     *
     * @return \cache
     */
    private static function get_hold_cache(): \cache {
        return \cache::make_from_params(\cache_store::MODE_REQUEST, 'filter_studiolms', 'assignhold');
    }

    /**
     * Exports the progress of the submissions, only for who can see it in the grading summary.
     *
     * @param \assign $assign The assignment.
     * @param \cm_info $cm The course module of the assignment.
     * @param \context $context The context of the assignment.
     * @return array|null Null when there is nothing to show to the current user.
     */
    private function export_submissions(\assign $assign, \cm_info $cm, \context $context): ?array {
        if (!$assign->can_view_grades() || !$assign->is_any_submission_plugin_enabled()) {
            return null;
        }
        $progress = assign_submissions::get_progress($assign, participation::get_group_restriction($cm, $context));
        if ($progress['total'] === 0) {
            return null;
        }
        return submissions_output::export_context(
            $progress,
            new \moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading']),
            !$assign->is_blind_marking() || has_capability('mod/assign:viewblinddetails', $context),
            has_capability('moodle/site:viewfullnames', $context)
        );
    }

    /**
     * Returns the assignment the context belongs to, as seen by the current user.
     *
     * @param \context $context The context of the text being filtered.
     * @return \cm_info|null Null when the context is not an assignment.
     */
    private function get_cm(\context $context): ?\cm_info {
        if ($context->contextlevel !== CONTEXT_MODULE) {
            return null;
        }
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext) {
            return null;
        }
        $cm = get_fast_modinfo($coursecontext->instanceid)->cms[$context->instanceid] ?? null;
        return ($cm !== null && $cm->modname === 'assign') ? $cm : null;
    }
}
