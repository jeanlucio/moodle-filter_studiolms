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
 * Tests of the progress of the submissions of an assignment.
 *
 * @package    filter_studiolms
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\local;

use filter_studiolms\assign_course_trait;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/assign_course_trait.php');

/**
 * Tests of filter_studiolms\local\assign_submissions.
 *
 * @covers \filter_studiolms\local\assign_submissions
 */
final class assign_submissions_test extends \advanced_testcase {
    use assign_course_trait;

    /**
     * Returns the progress as the teacher sees it.
     *
     * @param array $setup The result of make_assign_course().
     * @param int[]|null $groupids The groups the viewer is limited to.
     * @return array
     */
    private function get_progress(array $setup, ?array $groupids = null): array {
        $this->setUser($setup['teacher']);
        return assign_submissions::get_progress($this->get_assign($setup), $groupids);
    }

    /**
     * Returns one column of the groups, indexed by the name of the group ('' for the default one).
     *
     * @param array $progress The progress.
     * @param string $key The column.
     * @return array
     */
    private function get_column(array $progress, string $key): array {
        $column = [];
        foreach ($progress['groups'] as $group) {
            $column[(string) $group['name']] = $group[$key];
        }
        return $column;
    }

    /**
     * Returns the position of the student who submitted for each group.
     *
     * @param array $setup The result of make_assign_course().
     * @param array $progress The progress.
     * @return array Positions, null when nobody submitted.
     */
    private function get_submitters(array $setup, array $progress): array {
        $positions = array_flip(array_column($setup['students'], 'id'));
        return array_map(
            fn(?\stdClass $user): ?int => $user ? $positions[$user->id] : null,
            $this->get_column($progress, 'submittedby')
        );
    }

    /**
     * Checks the total and the submitted against the numbers of the grading summary.
     *
     * @param array $setup The result of make_assign_course().
     * @param array $progress The progress.
     */
    private function assert_same_as_summary(array $setup, array $progress): void {
        $this->setUser($setup['teacher']);
        $assign = $this->get_assign($setup);
        $total = $progress['team'] ? $assign->count_teams(0) : $assign->count_participants(0);
        $this->assertSame($total, $progress['total'], 'total');
        $this->assertSame(
            (int) $assign->count_submissions_with_status(ASSIGN_SUBMISSION_STATUS_SUBMITTED, 0),
            $progress['submitted'],
            'submitted'
        );
    }

    /**
     * One row for each group, those who still have to submit first, and who pressed the button, not who saved the draft.
     *
     * @return void
     */
    public function test_groups_and_who_submitted(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(6, [], ['Team A' => [0, 1], 'Team B' => [2, 3], 'Team C' => [4, 5]]);
        $this->submit_as($setup, 0, true);
        $this->submit_as($setup, 1);
        $this->submit_as($setup, 2, true);

        $progress = $this->get_progress($setup);

        $this->assertSame(
            ['Team B' => 'draft', 'Team C' => 'new', 'Team A' => 'submitted'],
            $this->get_column($progress, 'status')
        );
        $this->assertSame(['Team B' => null, 'Team C' => null, 'Team A' => 1], $this->get_submitters($setup, $progress));
        $this->assertSame(['Team B' => 2, 'Team C' => 2, 'Team A' => 2], $this->get_column($progress, 'members'));
        $modified = $this->get_column($progress, 'timemodified');
        $this->assertSame(0, $modified['Team C']);
        $this->assertGreaterThan(0, $modified['Team A']);
        $this->assertSame([3, 1, 0], [$progress['total'], $progress['submitted'], $progress['graded']]);
        $this->assertSame([], $progress['missing']);
        $this->assert_same_as_summary($setup, $progress);
    }

    /**
     * Without the submit button every save submits, so the last one to save is the one who submitted.
     *
     * @return void
     */
    public function test_without_drafts_the_last_to_save_submitted(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(2, ['submissiondrafts' => 0], ['Team A' => [0, 1]]);
        $this->submit_as($setup, 1);
        $this->waitForSecond();
        $this->submit_as($setup, 0);

        $this->assertSame(['Team A' => 0], $this->get_submitters($setup, $this->get_progress($setup)));
    }

    /**
     * When every member has to submit, the group counts only after the last one, who is the one who submitted.
     *
     * @return void
     */
    public function test_every_member_has_to_submit(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(2, ['requireallteammemberssubmit' => 1], ['Team A' => [0, 1]]);
        $this->submit_as($setup, 1);

        $progress = $this->get_progress($setup);
        $this->assertTrue($progress['requireall']);
        $this->assertSame(0, $progress['submitted']);
        $this->assertSame(['Team A' => 1], $this->get_column($progress, 'confirmed'));
        $this->assertSame(['Team A' => null], $this->get_submitters($setup, $progress));

        $this->waitForSecond();
        $this->submit_as($setup, 0);
        $progress = $this->get_progress($setup);
        $this->assertSame(1, $progress['submitted']);
        $this->assertSame(['Team A' => 2], $this->get_column($progress, 'confirmed'));
        $this->assertSame(['Team A' => 0], $this->get_submitters($setup, $progress));
    }

    /**
     * A group is graded when all its members are, and another attempt starts over, with its own submitter.
     *
     * @return void
     */
    public function test_grading_and_another_attempt(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(
            4,
            ['maxattempts' => -1, 'attemptreopenmethod' => 'manual'],
            ['Team A' => [0, 1], 'Team B' => [2, 3]]
        );
        $this->submit_as($setup, 0);
        $this->submit_as($setup, 2);
        $this->assertSame(0, $this->get_progress($setup)['graded']);
        $this->waitForSecond();

        $this->grade_student($setup, 0, 80.0, true);
        $this->grade_student($setup, 2, 60.0);
        $progress = $this->get_progress($setup);
        $this->assertTrue($progress['hasgrade']);
        $this->assertSame(['Team A' => 2, 'Team B' => 1], $this->get_column($progress, 'graded'));
        $this->assertSame([2, 1], [$progress['submitted'], $progress['graded']]);

        $this->grade_student($setup, 0, 80.0, true, true);
        $progress = $this->get_progress($setup);
        $this->assertSame(['Team A' => 'reopened', 'Team B' => 'submitted'], $this->get_column($progress, 'status'));
        $this->assertSame(['Team A' => null, 'Team B' => 2], $this->get_submitters($setup, $progress));
        $this->assertSame([1, 0], [$progress['submitted'], $progress['graded']]);
        // The page of the submissions says the same, although the summary still counts the attempt before.
        $group = $this->get_assign($setup)->get_group_submission($setup['students'][0]->id, 0, false);
        $this->assertSame(ASSIGN_SUBMISSION_STATUS_REOPENED, $group->status);

        $this->submit_as($setup, 1);
        $progress = $this->get_progress($setup);
        $this->assertSame(['Team A' => 1, 'Team B' => 2], $this->get_submitters($setup, $progress));
        $this->assertSame(['Team A' => 0, 'Team B' => 1], $this->get_column($progress, 'graded'));
        $this->assert_same_as_summary($setup, $progress);
    }

    /**
     * What is submitted again after the grade needs grading again.
     *
     * @return void
     */
    public function test_submitting_again_after_the_grade(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(1, ['submissiondrafts' => 0], ['Team A' => [0]]);
        $this->submit_as($setup, 0);
        $this->waitForSecond();
        $this->grade_student($setup, 0, 50.0);
        $this->assertSame(1, $this->get_progress($setup)['graded']);

        $this->waitForSecond();
        $this->submit_as($setup, 0);
        $this->assertSame(0, $this->get_progress($setup)['graded']);
    }

    /**
     * An assignment with no grade has nothing to say about grading.
     *
     * @return void
     */
    public function test_assignment_without_a_grade(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(1, ['grade' => 0]);
        $this->submit_as($setup, 0);

        $progress = $this->get_progress($setup);
        $this->assertFalse($progress['hasgrade']);
        $this->assertSame([1, 0], [$progress['submitted'], $progress['graded']]);
    }

    /**
     * "No grade" in a scale is not a grade.
     *
     * @return void
     */
    public function test_no_grade_in_a_scale(): void {
        $this->resetAfterTest();
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Poor, Good']);
        $setup = $this->make_assign_course(2, ['grade' => -$scale->id]);
        $this->submit_as($setup, 0);
        $this->submit_as($setup, 1);
        $this->waitForSecond();
        $this->grade_student($setup, 0, 2);
        $this->grade_student($setup, 1, 2);
        $this->assertSame(2, $this->get_progress($setup)['graded']);
        $this->grade_student($setup, 1, -1);

        $this->assertSame(1, $this->get_progress($setup)['graded']);
    }

    /**
     * The groups, the default one and the student in two groups are counted as the grading summary counts them.
     *
     * @dataProvider counting_provider
     * @param bool $grouping Whether the teams are the groups of a grouping.
     * @param int $prevent Whether a student needs a group to submit.
     * @param int[] $expected The members of each group, by name.
     * @return void
     */
    public function test_counts_the_groups_as_the_summary(bool $grouping, int $prevent, array $expected): void {
        $this->resetAfterTest();
        // Student 2 is in two groups, student 3 in none, and the only member of Team C is student 2.
        $setup = $this->make_assign_course(
            4,
            ['grouping' => $grouping, 'preventsubmissionnotingroup' => $prevent],
            ['Team A' => [0], 'Team B' => [1, 2], 'Team C' => [2], 'Team D' => []]
        );
        $this->submit_as($setup, 0);
        if (!$prevent) {
            $this->submit_as($setup, 3);
        }

        $progress = $this->get_progress($setup);
        $members = $this->get_column($progress, 'members');
        ksort($members);
        $this->assertSame($expected, $members);
        $this->assert_same_as_summary($setup, $progress);

        // Who is limited to some groups does not see the default one.
        $limited = $this->get_progress($setup, [(int) $setup['groups']['Team B']->id]);
        $this->assertArrayNotHasKey('', $this->get_column($limited, 'members'));
        $this->assertSame(1, $this->get_column($limited, 'members')['Team B']);
        $this->assertArrayNotHasKey('Team A', $this->get_column($limited, 'members'));
    }

    /**
     * The cases of test_counts_the_groups_as_the_summary().
     *
     * @return array[]
     */
    public static function counting_provider(): array {
        return [
            'no grouping, default group' => [false, 0, ['' => 2, 'Team A' => 1, 'Team B' => 1]],
            'no grouping, group needed' => [false, 1, ['Team A' => 1, 'Team B' => 1]],
            'grouping, default group' => [true, 0, ['' => 2, 'Team A' => 1, 'Team B' => 1, 'Team C' => 0]],
            'grouping, group needed' => [true, 1, ['Team A' => 1, 'Team B' => 1, 'Team C' => 0]],
        ];
    }

    /**
     * Who is limited to a class sees the teams of the students of that class, as when choosing the class in the summary.
     *
     * @return void
     */
    public function test_limited_to_a_class_that_is_not_a_team(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(4, ['grouping' => true], ['Team A' => [0, 1], 'Team B' => [2, 3]]);
        $class = $this->getDataGenerator()->create_group(['courseid' => $setup['course']->id, 'name' => 'Class 1']);
        foreach ([0, 1] as $position) {
            $this->getDataGenerator()->create_group_member(
                ['groupid' => $class->id, 'userid' => $setup['students'][$position]->id]
            );
        }

        $progress = $this->get_progress($setup, [(int) $class->id]);
        $this->assertSame(['Team A' => 2], $this->get_column($progress, 'members'));
        $this->assertSame($this->get_assign($setup)->count_teams($class->id), $progress['total']);
        $this->assertSame(0, $this->get_progress($setup, [])['total']);
    }

    /**
     * The submission of a group that was deleted has no row, so it is not counted, although the summary counts it.
     *
     * @return void
     */
    public function test_submission_of_a_deleted_group_is_not_counted(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/group/lib.php');
        $setup = $this->make_assign_course(2, ['preventsubmissionnotingroup' => 1], ['Team A' => [0], 'Team B' => [1]]);
        $this->submit_as($setup, 0);
        groups_delete_group($setup['groups']['Team A']->id);

        $progress = $this->get_progress($setup);
        $this->assertSame([1, 0], [$progress['total'], $progress['submitted']]);
        $this->assertEquals(1, $this->get_assign($setup)->count_submissions_with_status(ASSIGN_SUBMISSION_STATUS_SUBMITTED, 0));
    }

    /**
     * When each student submits alone, the ones missing are listed and the numbers are the ones of the summary.
     *
     * @return void
     */
    public function test_individual_assignment(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(5, ['maxattempts' => -1, 'attemptreopenmethod' => 'manual']);
        $this->submit_as($setup, 0);
        $this->submit_as($setup, 1);
        $this->submit_as($setup, 2, true);
        $this->submit_as($setup, 3);
        $this->waitForSecond();
        $this->grade_student($setup, 0, 70.0);
        $this->grade_student($setup, 3, 10.0, false, true);

        $progress = $this->get_progress($setup);

        $missing = [];
        foreach ($progress['missing'] as $row) {
            $missing[$row['user']->lastname] = $row['status'];
        }
        ksort($missing);
        $this->assertSame(['N2' => 'draft', 'N3' => 'reopened', 'N4' => 'new'], $missing);
        $this->assertSame([], $progress['groups']);
        $this->assertSame([5, 2, 1], [$progress['total'], $progress['submitted'], $progress['graded']]);
        $this->assert_same_as_summary($setup, $progress);
        $this->assertEquals(
            $progress['submitted'] - $this->get_assign($setup)->count_submissions_need_grading(0),
            $progress['graded']
        );
    }

    /**
     * A suspended student is counted only for who chose to see them, as in the total of the summary.
     *
     * @return void
     */
    public function test_suspended_students_follow_the_choice_of_the_viewer(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(2);
        $this->getDataGenerator()->enrol_user(
            $setup['students'][1]->id,
            $setup['course']->id,
            'student',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );

        foreach ([1 => 1, 0 => 2] as $onlyactive => $total) {
            set_user_preference('grade_report_showonlyactiveenrol', $onlyactive, $setup['teacher']);
            $this->assertSame($total, $this->get_progress($setup)['total']);
            $this->assertSame($total, $this->get_assign($setup)->count_participants(0));
        }
    }

    /**
     * The number of queries is the same for a small class and for a large one.
     *
     * @return void
     */
    public function test_the_number_of_queries_does_not_grow(): void {
        global $DB;
        $this->resetAfterTest();
        $reads = [];
        foreach ([2, 20] as $size) {
            $groups = [];
            for ($i = 0; $i < $size; $i++) {
                $groups["Team $i"] = [2 * $i, 2 * $i + 1];
            }
            foreach ([$groups, []] as $mode => $teams) {
                $setup = $this->make_assign_course(2 * $size, [], $teams);
                for ($i = 0; $i < $size; $i++) {
                    $this->submit_as($setup, $i);
                }
                $this->get_progress($setup);
                $assign = $this->get_assign($setup);
                $before = $DB->perf_get_reads();
                assign_submissions::get_progress($assign, null);
                $reads[$mode][] = $DB->perf_get_reads() - $before;
            }
        }
        $this->assertSame($reads[0][0], $reads[0][1], 'in groups');
        $this->assertSame($reads[1][0], $reads[1][1], 'alone');
    }
}
