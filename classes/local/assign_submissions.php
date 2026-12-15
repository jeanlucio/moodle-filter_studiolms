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
 * Reads the progress of the submissions of an assignment, for who grades it.
 *
 * @package    filter_studiolms
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\local;

/**
 * The progress of the submissions of an assignment: a fixed number of queries, never one per group or per student.
 *
 * It holds names of students, so call it only after checking that the viewer can grade (assign::can_view_grades()).
 */
class assign_submissions {
    /** @var \stdClass[] The participants the viewer can see, indexed by user id. */
    private array $participants;

    /** @var \stdClass[] The latest submission of each participant, indexed by user id. */
    private array $own = [];

    /** @var \stdClass[] The latest submission of each group, indexed by group id (0 for the default group). */
    private array $shared = [];

    /** @var \stdClass[][] The grades, indexed by user id and attempt number. */
    private array $grades = [];

    /** @var bool Whether the assignment has a grade. */
    private bool $hasgrade;

    /**
     * Loads what both kinds of assignment need.
     *
     * @param \assign $assign The assignment.
     * @param int[]|null $groupids The groups the viewer is limited to, null for the whole class.
     */
    private function __construct(
        /** @var \assign The assignment. */
        private \assign $assign,
        /** @var int[]|null The groups the viewer is limited to, null for the whole class. */
        private ?array $groupids
    ) {
        global $DB;

        $instance = $assign->get_default_instance();
        $this->hasgrade = (float) $instance->grade !== 0.0;
        // The same population of the grading summary, with its rules for suspended users, availability and allocated markers.
        $this->participants = $assign->list_participants(0, false);
        if ($groupids !== null) {
            $this->participants = array_intersect_key($this->participants, $this->get_members_of($groupids));
        }

        // The last attempt is the one with the highest number, as in assign::get_group_submission(): when the attempt of a
        // group is reopened, the assignment leaves the "latest" mark in the previous one.
        $submissions = $DB->get_records(
            'assign_submission',
            ['assignment' => $instance->id],
            'attemptnumber, id',
            'id, userid, groupid, status, timemodified, attemptnumber'
        );
        foreach ($submissions as $submission) {
            if ((int) $submission->userid === 0) {
                $this->shared[(int) $submission->groupid] = $submission;
            } else {
                $this->own[(int) $submission->userid] = $submission;
            }
        }

        if ($this->hasgrade) {
            $grades = $DB->get_records(
                'assign_grades',
                ['assignment' => $instance->id],
                'id',
                'id, userid, attemptnumber, grade, timemodified'
            );
            foreach ($grades as $grade) {
                $this->grades[(int) $grade->userid][(int) $grade->attemptnumber] = $grade;
            }
        }
    }

    /**
     * Returns the progress of the submissions of an assignment.
     *
     * @param \assign $assign The assignment.
     * @param int[]|null $groupids The groups the viewer is limited to, null for the whole class.
     * @return array The keys team, hasgrade and requireall (bool); total, submitted and graded (groups or students); groups
     *               (see get_groups(), empty when each student submits alone) and missing (see get_missing(), empty when
     *               they submit in groups).
     */
    public static function get_progress(\assign $assign, ?array $groupids): array {
        $data = new self($assign, $groupids);
        $instance = $assign->get_default_instance();
        $progress = [
            'team' => (bool) $instance->teamsubmission,
            'hasgrade' => $data->hasgrade,
            'requireall' => $instance->teamsubmission && $instance->requireallteammemberssubmit,
            'groups' => [],
            'missing' => [],
        ];

        if ($progress['team']) {
            $progress['groups'] = $data->get_groups();
            $submitted = array_filter($progress['groups'], fn(array $group): bool => self::is_submitted($group['status']));
            $graded = array_filter(
                $submitted,
                fn(array $group): bool => $group['members'] > 0 && $group['graded'] === $group['members']
            );
            return $progress + [
                'total' => count($progress['groups']),
                'submitted' => count($submitted),
                'graded' => count($graded),
            ];
        }

        $progress['missing'] = $data->get_missing();
        $graded = 0;
        foreach (array_keys($data->participants) as $userid) {
            $submission = $data->own[$userid] ?? null;
            if ($submission && self::is_submitted($submission->status) && $data->is_graded($userid, $submission)) {
                $graded++;
            }
        }
        $total = count($data->participants);
        return $progress + [
            'total' => $total,
            'submitted' => $total - count($progress['missing']),
            'graded' => $graded,
        ];
    }

    /**
     * Returns the groups that submit, the ones that still have to submit first, each part by name.
     *
     * Membership follows the assignment: a student in exactly one group of the grouping submits for it, and everyone else
     * is in the default group. With a grouping, assign::count_teams() counts every group that has a participant; without
     * one, only the groups some participant submits for.
     *
     * @return array[] The keys name (null for the default group), status, timemodified, members, confirmed, graded and
     *                 submittedby (the user record of who submitted, or null).
     */
    private function get_groups(): array {
        $instance = $this->assign->get_default_instance();
        $groupingid = (int) $instance->teamsubmissiongroupingid;
        $groups = groups_get_all_groups($this->assign->get_course()->id, 0, $groupingid, 'g.*', true, true);

        $groupsofuser = array_fill_keys(array_keys($this->participants), []);
        foreach ($groups as $group) {
            foreach (array_intersect_key($group->members, $this->participants) as $userid) {
                $groupsofuser[$userid][] = (int) $group->id;
            }
        }

        $members = [];
        $default = [];
        foreach ($groupsofuser as $userid => $ids) {
            if (count($ids) === 1) {
                $members[$ids[0]][] = $userid;
                continue;
            }
            $default[] = $userid;
            foreach ($groupingid ? $ids : [] as $id) {
                $members[$id] ??= [];
            }
        }

        $rows = [];
        foreach ($groups as $group) {
            if (isset($members[$group->id])) {
                $name = text::plain_string($group->name, $this->assign->get_context());
                $rows[] = $this->describe_group((int) $group->id, $name, $members[$group->id]);
            }
        }
        \core_collator::asort_array_of_arrays_by_key($rows, 'name', \core_collator::SORT_NATURAL);
        // The default group is nobody's group, so who is limited to their own groups does not see it.
        if ($default && empty($instance->preventsubmissionnotingroup) && $this->groupids === null) {
            $rows[] = $this->describe_group(0, null, $default);
        }

        $waiting = array_filter($rows, fn(array $row): bool => !self::is_submitted($row['status']));
        return array_merge($waiting, array_diff_key($rows, $waiting));
    }

    /**
     * Describes the submission of one group.
     *
     * The submission of a group does not say who sent it, but the assignment repeats its status in the submission of the
     * student who acted, in the same attempt. With more than one, the last to act completed the submission.
     *
     * @param int $groupid The group, 0 for the default one.
     * @param string|null $name The name of the group in plain text, null for the default one.
     * @param int[] $members The students who submit for the group.
     * @return array See get_groups().
     */
    private function describe_group(int $groupid, ?string $name, array $members): array {
        $submission = $this->shared[$groupid] ?? null;
        $row = [
            'name' => $name,
            'status' => $submission ? $submission->status : ASSIGN_SUBMISSION_STATUS_NEW,
            'timemodified' => 0,
            'members' => count($members),
            'confirmed' => 0,
            'graded' => 0,
            'submittedby' => null,
        ];
        if (!$submission) {
            return $row;
        }

        if ($submission->status !== ASSIGN_SUBMISSION_STATUS_NEW) {
            $row['timemodified'] = (int) $submission->timemodified;
        }
        $last = null;
        foreach ($members as $userid) {
            $row['graded'] += (int) $this->is_graded($userid, $submission);
            $own = $this->own[$userid] ?? null;
            $acted = $own && self::is_submitted($own->status) && $own->attemptnumber == $submission->attemptnumber;
            if (!$acted) {
                continue;
            }
            $row['confirmed']++;
            if ($last === null || $own->timemodified > $last->timemodified) {
                $last = $own;
            }
        }
        if ($last !== null && self::is_submitted($submission->status)) {
            $row['submittedby'] = $this->participants[$last->userid];
        }
        return $row;
    }

    /**
     * Returns the students who have not submitted yet.
     *
     * @return array[] The keys user (the user record) and status.
     */
    private function get_missing(): array {
        $missing = [];
        foreach ($this->participants as $userid => $user) {
            $status = isset($this->own[$userid]) ? $this->own[$userid]->status : ASSIGN_SUBMISSION_STATUS_NEW;
            if (!self::is_submitted($status)) {
                $missing[] = ['user' => $user, 'status' => $status];
            }
        }
        return $missing;
    }

    /**
     * Tells whether a student has a grade for the submission, given after it was last changed.
     *
     * The comparison of the dates is the one of assign::count_submissions_need_grading(): what was submitted again after
     * the grade needs grading again.
     *
     * @param int $userid The student.
     * @param \stdClass $submission The submission of the student or of their group.
     * @return bool
     */
    private function is_graded(int $userid, \stdClass $submission): bool {
        $grade = $this->grades[$userid][(int) $submission->attemptnumber] ?? null;
        // A negative grade is ASSIGN_GRADE_NOT_SET: feedback was saved without a grade.
        return $grade !== null && $grade->grade !== null && (float) $grade->grade >= 0
            && (int) $grade->timemodified > (int) $submission->timemodified;
    }

    /**
     * Tells whether a status is the one of a finished submission.
     *
     * @param string|null $status The status of the submission.
     * @return bool
     */
    private static function is_submitted(?string $status): bool {
        return $status === ASSIGN_SUBMISSION_STATUS_SUBMITTED;
    }

    /**
     * Returns the members of some groups.
     *
     * @param int[] $groupids The groups.
     * @return array The ids of the members, indexed by themselves.
     */
    private function get_members_of(array $groupids): array {
        global $DB;

        if (!$groupids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($groupids);
        $userids = $DB->get_fieldset_select('groups_members', 'userid', "groupid $insql", $params);
        return array_fill_keys($userids, true);
    }
}
