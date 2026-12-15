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
 * Tests of what each person sees in the assignment widget.
 *
 * @package    filter_studiolms
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/assign_course_trait.php');

/**
 * Tests of filter_studiolms\widget\assigninfo.
 *
 * @covers \filter_studiolms\widget\assigninfo
 * @covers \filter_studiolms\output\submissions
 * @covers \filter_studiolms\output\bar
 * @covers \filter_studiolms\observer
 */
final class assigninfo_test extends \advanced_testcase {
    use assign_course_trait;

    /**
     * Returns what a user sees in place of the marker.
     *
     * @param array $setup The result of make_assign_course().
     * @param \stdClass $user The viewer.
     * @return string
     */
    private function draw(array $setup, \stdClass $user): string {
        $this->setUser($user);
        return (new text_filter($setup['context'], []))->filter('[ASSIGNINFO]');
    }

    /**
     * Checks that a text has the cards and nothing about the submissions.
     *
     * @param string $html The text.
     */
    private function assert_only_rules(string $html): void {
        $this->assertStringContainsString('About this assignment', $html);
        $this->assertStringNotContainsString('slw-bar', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('action=grading', $html);
        $this->assertStringNotContainsString('[ASSIGNINFO]', $html);
    }

    /**
     * The student sees the rules only; who grades sees the groups too.
     *
     * @return void
     */
    public function test_each_one_sees_their_side_in_groups(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(4, ['duedate' => time() + DAYSECS], ['Team A' => [0, 1], 'Team B' => [2, 3]]);
        $this->submit_as($setup, 1);

        $student = $this->draw($setup, $setup['students'][2]);
        $this->assert_only_rules($student);
        $this->assertStringContainsString('Team B', $student);
        $this->assertStringNotContainsString('Team A', $student);

        $assistant = $this->getDataGenerator()->create_and_enrol($setup['course'], 'teacher');
        foreach ([$setup['teacher'], $assistant] as $teacher) {
            $html = $this->draw($setup, $teacher);
            $this->assertStringContainsString('About this assignment', $html);
            $this->assertStringContainsString('Submissions by group', $html);
            $this->assertStringContainsString('1 of 2', $html);
            $this->assertStringContainsString('Student N1', $html);
            $this->assertStringContainsString('Submitted for grading', $html);
            $this->assertStringContainsString('No submission', $html);
            $this->assertStringContainsString('Not graded yet', $html);
            $this->assertStringContainsString('Graded: 0 of 1 groups that submitted', $html);
            $this->assertStringContainsString('action=grading', $html);
            $this->assertStringNotContainsString('Confirmed', $html);
        }
    }

    /**
     * When each student submits alone, who grades sees the ones missing.
     *
     * @return void
     */
    public function test_individual_assignment_lists_who_is_missing(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(3);
        $this->submit_as($setup, 0);

        $html = $this->draw($setup, $setup['teacher']);
        $this->assertStringContainsString('Students who have not submitted', $html);
        $this->assertStringNotContainsString('Student N0', $html);
        $this->assertLessThan(strpos($html, 'Student N2'), strpos($html, 'Student N1'));
        $this->assertStringContainsString('Graded: 0 of 1 students who submitted', $html);
        $this->assert_only_rules($this->draw($setup, $setup['students'][1]));

        // There is no cache: the next submission shows at once.
        $this->submit_as($setup, 1);
        $this->assertStringNotContainsString('Student N1', $this->draw($setup, $setup['teacher']));
    }

    /**
     * The grading of a group is said in words, and the column goes away when the assignment has no grade.
     *
     * @return void
     */
    public function test_grading_and_confirmations(): void {
        $this->resetAfterTest();
        $groups = ['Team A' => [0, 1], 'Team B' => [2]];
        $setup = $this->make_assign_course(3, ['requireallteammemberssubmit' => 1], $groups);
        foreach ([0, 1, 2] as $position) {
            $this->submit_as($setup, $position);
        }
        $this->waitForSecond();
        $this->grade_student($setup, 0, 50.0);
        $this->grade_student($setup, 2, 50.0);

        $html = $this->draw($setup, $setup['teacher']);
        $this->assertStringContainsString('Partly graded (1 of 2)', $html);
        $this->assertStringContainsString('<td>Graded</td>', $html);
        $this->assertStringContainsString('Graded: 1 of 2 groups that submitted', $html);
        $this->assertStringContainsString('Confirmed', $html);
        $this->assertStringContainsString('<td>2 of 2</td>', $html);

        $ungraded = $this->make_assign_course(3, ['grade' => 0], $groups);
        $this->submit_as($ungraded, 0);
        $html = $this->draw($ungraded, $ungraded['teacher']);
        $this->assertStringNotContainsString('Grading status', $html);
        $this->assertStringNotContainsString('Graded:', $html);
    }

    /**
     * While the assignment is anonymous there is no name of a student, except for who may see the identities.
     *
     * @return void
     */
    public function test_anonymous_assignment_has_no_names(): void {
        global $DB;
        $this->resetAfterTest();
        $alone = $this->make_assign_course(2, ['blindmarking' => 1]);
        $teams = $this->make_assign_course(2, ['blindmarking' => 1], ['Team A' => [0], 'Team B' => [1]]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        foreach ([$alone, $teams] as $setup) {
            $this->submit_as($setup, 0);
            $html = $this->draw($setup, $setup['teacher']);
            $this->assertStringNotContainsString('Student N', $html);
            $this->assertStringNotContainsString('Submitted by', $html);
            $this->assertStringContainsString('Names are hidden', $html);
            $this->assertStringContainsString('1 of 2', $html);

            assign_capability('mod/assign:viewblinddetails', CAP_ALLOW, $roleid, $setup['context']);
            $html = $this->draw($setup, $setup['teacher']);
            $this->assertStringContainsString('Student N', $html);
            $this->assertStringNotContainsString('Names are hidden', $html);
        }
    }

    /**
     * With separate groups a teacher sees their own groups, and only the rules when they have none.
     *
     * @return void
     */
    public function test_separate_groups(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(3, ['groupmode' => SEPARATEGROUPS], ['Team A' => [0], 'Team B' => [1]]);
        $assistant = $this->getDataGenerator()->create_and_enrol($setup['course'], 'teacher');

        $this->assert_only_rules($this->draw($setup, $assistant));

        $this->getDataGenerator()->create_group_member(
            ['groupid' => $setup['groups']['Team A']->id, 'userid' => $assistant->id]
        );
        $html = $this->draw($setup, $assistant);
        $this->assertStringContainsString('Team A', $html);
        $this->assertStringNotContainsString('Team B', $html);
        $this->assertStringNotContainsString('Default group', $html);

        $html = $this->draw($setup, $setup['teacher']);
        $this->assertStringContainsString('Team B', $html);
        $this->assertStringContainsString('Default group', $html);
    }

    /**
     * Names are escaped once, whatever the site does with tags, and everything survives the HTML cleaner.
     *
     * @dataProvider striptags_provider
     * @param int $striptags The value of formatstringstriptags.
     * @return void
     */
    public function test_names_are_escaped_once_and_survive_the_cleaner(int $striptags): void {
        global $DB;
        $this->resetAfterTest();
        set_config('formatstringstriptags', $striptags);
        $setup = $this->make_assign_course(2, ['duedate' => time() + DAYSECS], ['A & B > 3' => [0], 'Team B' => [1]]);
        $DB->set_field('user', 'lastname', 'D & E', ['id' => $setup['students'][0]->id]);
        $this->submit_as($setup, 0);

        $this->assertStringContainsString('A &amp; B &gt; 3', $this->draw($setup, $setup['students'][0]));
        $html = $this->draw($setup, $setup['teacher']);
        $this->assertStringContainsString('A &amp; B &gt; 3', $html);
        $this->assertStringContainsString('D &amp; E', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);

        $cleaned = clean_text($html, FORMAT_HTML);
        $parts = [
            'slw-quiz-card', 'slw-bar-segment', '<table', '<caption', 'scope="col"', 'scope="row"', '<tr', 'slw-assign-status',
        ];
        foreach ($parts as $part) {
            $this->assertGreaterThan(0, substr_count($html, $part), $part);
            $this->assertSame(substr_count($html, $part), substr_count($cleaned, $part), $part);
        }
        $this->assertStringContainsString('action=grading', $cleaned);
        $this->assertDoesNotMatchRegularExpression('/<svg|data-|role=|aria-(?!hidden)/', $html);
    }

    /**
     * Both values of formatstringstriptags.
     *
     * @return array
     */
    public static function striptags_provider(): array {
        return ['on' => [1], 'off' => [0]];
    }

    /**
     * Outside an assignment, with the widget off, hidden or with nothing to count, there is nothing to leak or to break.
     *
     * @return void
     */
    public function test_where_there_is_nothing_to_show(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(1, ['visible' => 0]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $setup['course']->id]);
        $this->assertSame('', $this->draw($setup, $setup['students'][0]));
        foreach ([\context_module::instance($page->cmid), \context_course::instance($setup['course']->id)] as $context) {
            $this->assertSame('', $this->draw(['context' => $context], $setup['teacher']));
            $this->assertSame('', (new widget\assigninfo())->render($context, []));
        }
        $this->assertSame('', (new widget\assigninfo())->render(\context_system::instance(), []));

        $this->assertStringContainsString('slw-bar', $this->draw($setup, $setup['teacher']));
        set_config('enable_assigninfo', 0, 'filter_studiolms');
        $this->assertSame('', $this->draw($setup, $setup['teacher']));
        set_config('enable_assigninfo', 1, 'filter_studiolms');

        $empty = $this->make_assign_course(0);
        $this->assert_only_rules($this->draw($empty, $empty['teacher']));
        $offline = $this->make_assign_course(1, ['assignsubmission_onlinetext_enabled' => 0]);
        $this->assert_only_rules($this->draw($offline, $offline['teacher']));
    }

    /**
     * Granting an extension copies the description, filtered as the teacher, to the calendar of the student: no names go.
     *
     * @return void
     */
    public function test_names_do_not_reach_the_calendar_of_a_student(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/filterlib.php');
        filter_set_global_state('studiolms', TEXTFILTER_ON);
        $setup = $this->make_assign_course(3, [
            'intro' => '<p>Read this. [ASSIGNINFO]</p>',
            'introformat' => FORMAT_HTML,
            'duedate' => time() + DAYSECS,
        ]);
        $this->setUser($setup['teacher']);
        $record = $DB->get_record('assign', ['id' => $setup['assign']->id]);
        $this->assertStringContainsString('Student N1', format_module_intro('assign', $record, $setup['cmid']));

        $this->get_assign($setup)->save_user_extension($setup['students'][0]->id, time() + WEEKSECS);

        $event = $DB->get_record('event', [
            'modulename' => 'assign',
            'instance' => $setup['assign']->id,
            'userid' => $setup['students'][0]->id,
            'eventtype' => ASSIGN_EVENT_TYPE_EXTENSION,
        ], '*', MUST_EXIST);
        $this->assertStringContainsString('Read this.', $event->description);
        $this->assertStringNotContainsString('Student N', $event->description);
        $this->assertStringNotContainsString('slw-', $event->description);
    }

    /**
     * Each assignment marked on the course page costs the same, however many there are.
     *
     * @return void
     */
    public function test_the_cost_of_several_assignments_on_a_page_is_even(): void {
        global $DB;
        $this->resetAfterTest();
        $setup = $this->make_assign_course(4, [], ['Team A' => [0, 1], 'Team B' => [2, 3]]);
        $contexts = [$setup['context']];
        for ($i = 0; $i < 5; $i++) {
            $assign = $this->getDataGenerator()->create_module('assign', [
                'course' => $setup['course']->id,
                'assignsubmission_onlinetext_enabled' => 1,
                'teamsubmission' => 1,
            ]);
            $contexts[] = \context_module::instance($assign->cmid);
        }

        foreach (['teacher' => $setup['teacher'], 'student' => $setup['students'][0]] as $role => $user) {
            $this->setUser($user);
            $reads = [];
            foreach ($contexts as $context) {
                $before = $DB->perf_get_reads();
                $html = (new text_filter($context, []))->filter('[ASSIGNINFO]');
                $reads[] = $DB->perf_get_reads() - $before;
                $this->assertStringContainsString('About this assignment', $html);
            }
            // The first one also fills the caches of the course.
            $this->assertCount(1, array_unique(array_slice($reads, 1)), $role . ': ' . implode(', ', $reads));
        }
    }
}
