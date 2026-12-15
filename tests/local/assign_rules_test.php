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
 * Tests of the rules of an assignment.
 *
 * @package    filter_studiolms
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms\local;

use filter_studiolms\assign_course_trait;
use filter_studiolms\output\assign_rules as cards;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/assign_course_trait.php');

/**
 * Tests of filter_studiolms\local\assign_rules.
 *
 * @covers \filter_studiolms\local\assign_rules
 * @covers \filter_studiolms\output\assign_rules
 */
final class assign_rules_test extends \advanced_testcase {
    use assign_course_trait;

    /**
     * Returns the rules a student sees.
     *
     * @param array $setup The result of make_assign_course().
     * @param int $position The position of the student.
     * @return array
     */
    private function get_student_rules(array $setup, int $position = 0): array {
        $student = $setup['students'][$position];
        $this->setUser($student);
        return assign_rules::get_rules($this->get_assign($setup), (int) $student->id, false);
    }

    /**
     * Returns the rules the teacher sees.
     *
     * @param array $setup The result of make_assign_course().
     * @return array
     */
    private function get_teacher_rules(array $setup): array {
        $this->setUser($setup['teacher']);
        return assign_rules::get_rules($this->get_assign($setup), (int) $setup['teacher']->id, true);
    }

    /**
     * Returns the values of the cards, indexed by label.
     *
     * @param array $rules The rules.
     * @return string[]
     */
    private function get_cards(array $rules): array {
        return array_column(cards::export_context($rules)['cards'], 'value', 'label');
    }

    /**
     * Writes a date as the cards do.
     *
     * @param int $time The timestamp.
     * @return string
     */
    private function date(int $time): string {
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * An assignment with nothing set has only the card that says what is submitted, and no comments in it.
     *
     * @return void
     */
    public function test_only_what_applies_has_a_card(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(1);

        $this->assertSame(['Submission' => 'Online text'], $this->get_cards($this->get_student_rules($setup)));
        $this->assertSame(['Submission' => 'Online text'], $this->get_cards($this->get_teacher_rules($setup)));
    }

    /**
     * Every rule has its card, and the reminder to grade is only for who grades.
     *
     * @return void
     */
    public function test_every_card(): void {
        $this->resetAfterTest();
        set_config('enabletimelimit', 1, 'assign');
        $now = time();
        $setup = $this->make_assign_course(1, [
            'allowsubmissionsfromdate' => $now - DAYSECS,
            'duedate' => $now + DAYSECS,
            'cutoffdate' => $now + 2 * DAYSECS,
            'gradingduedate' => $now + WEEKSECS,
            'timelimit' => HOURSECS,
            'maxattempts' => 3,
            'assignsubmission_onlinetext_wordlimit' => 500,
            'assignsubmission_onlinetext_wordlimit_enabled' => 1,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 2,
            'assignsubmission_file_maxsizebytes' => 1048576,
        ], ['Team A' => [0]]);

        $expected = [
            'Opens' => $this->date($now - DAYSECS),
            'Due' => $this->date($now + DAYSECS),
            'Cut-off date' => $this->date($now + 2 * DAYSECS),
            'Time limit' => format_time(HOURSECS),
            'Attempts' => '3',
            'Files' => '2 files, up to ' . display_size(1048576) . ' each',
            'Word limit' => '500',
            'In group' => 'Team A',
        ];
        $cards = $this->get_cards($this->get_student_rules($setup));
        $this->assertStringContainsString('Online text', $cards['Submission']);
        $this->assertStringContainsString('File submissions', $cards['Submission']);
        unset($cards['Submission']);
        $this->assertSame($expected, $cards);

        $cards = $this->get_cards($this->get_teacher_rules($setup));
        $this->assertSame('Yes', $cards['In group']);
        $this->assertSame($this->date($now + WEEKSECS), $cards['Remind me to grade by']);

        set_config('enabletimelimit', 0, 'assign');
        $this->assertArrayNotHasKey('Time limit', $this->get_cards($this->get_student_rules($setup)));
    }

    /**
     * An override of a user or of a group changes the dates of who has it, and of nobody else.
     *
     * @return void
     */
    public function test_overrides_apply_only_to_who_has_them(): void {
        $this->resetAfterTest();
        $now = time();
        $dates = [
            'allowsubmissionsfromdate' => $now - DAYSECS,
            'duedate' => $now + DAYSECS,
            'cutoffdate' => $now + 2 * DAYSECS,
        ];
        $setup = $this->make_assign_course(3, $dates + ['teamsubmission' => 0], ['Team A' => [1]]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_assign');
        $generator->create_override([
            'assignid' => $setup['assign']->id,
            'userid' => $setup['students'][0]->id,
            'allowsubmissionsfromdate' => $now - 5 * DAYSECS,
            'duedate' => $now + 5 * DAYSECS,
            'cutoffdate' => $now + 6 * DAYSECS,
        ]);
        $generator->create_override([
            'assignid' => $setup['assign']->id,
            'groupid' => $setup['groups']['Team A']->id,
            'sortorder' => 1,
            'duedate' => $now + 8 * DAYSECS,
            'cutoffdate' => $now + 9 * DAYSECS,
        ]);

        $keys = array_flip(['opens', 'due', 'cutoff', 'extended']);
        $this->assertEquals(
            ['opens' => $now - 5 * DAYSECS, 'due' => $now + 5 * DAYSECS, 'cutoff' => $now + 6 * DAYSECS, 'extended' => false],
            array_intersect_key($this->get_student_rules($setup, 0), $keys)
        );
        $this->assertEquals(
            ['opens' => $now - DAYSECS, 'due' => $now + 8 * DAYSECS, 'cutoff' => $now + 9 * DAYSECS, 'extended' => false],
            array_intersect_key($this->get_student_rules($setup, 1), $keys)
        );
        $plain = ['opens' => $now - DAYSECS, 'due' => $now + DAYSECS, 'cutoff' => $now + 2 * DAYSECS, 'extended' => false];
        $this->assertEquals($plain, array_intersect_key($this->get_student_rules($setup, 2), $keys));
        $this->assertEquals($plain, array_intersect_key($this->get_teacher_rules($setup), $keys));
    }

    /**
     * An extension moves the due date of the student, and takes the cut-off date away only when it passes that date.
     *
     * @return void
     */
    public function test_extension(): void {
        $this->resetAfterTest();
        $now = time();
        $setup = $this->make_assign_course(3, ['duedate' => $now + DAYSECS, 'cutoffdate' => $now + 4 * DAYSECS]);
        $this->setUser($setup['teacher']);
        $this->get_assign($setup)->save_user_extension($setup['students'][0]->id, $now + 2 * DAYSECS);
        $this->get_assign($setup)->save_user_extension($setup['students'][1]->id, $now + 6 * DAYSECS);

        $before = $this->get_cards($this->get_student_rules($setup, 0));
        $this->assertSame($this->date($now + 2 * DAYSECS), $before['Due (extended)']);
        $this->assertSame($this->date($now + 4 * DAYSECS), $before['Cut-off date']);
        $this->assertArrayNotHasKey('Due', $before);

        $after = $this->get_cards($this->get_student_rules($setup, 1));
        $this->assertSame($this->date($now + 6 * DAYSECS), $after['Due (extended)']);
        $this->assertArrayNotHasKey('Cut-off date', $after);

        $other = $this->get_cards($this->get_student_rules($setup, 2));
        $this->assertSame($this->date($now + DAYSECS), $other['Due']);
        $this->assertSame($this->date($now + 4 * DAYSECS), $other['Cut-off date']);
    }

    /**
     * With relative dates the student sees their own date, and who grades is told that each student has one.
     *
     * @return void
     */
    public function test_relative_dates(): void {
        $this->resetAfterTest();
        set_config('enablecourserelativedates', 1);
        $start = time() - 10 * DAYSECS;
        $due = $start + 20 * DAYSECS;
        $setup = $this->make_assign_course(0, ['duedate' => $due], [], ['startdate' => $start, 'relativedatesmode' => 1]);
        $setup['students'][] = $this->getDataGenerator()->create_and_enrol(
            $setup['course'],
            'student',
            null,
            'manual',
            $start + 3 * DAYSECS
        );

        $this->assertSame($due + 3 * DAYSECS, $this->get_student_rules($setup)['due']);
        $this->assertSame('Calculated for each student', $this->get_cards($this->get_teacher_rules($setup))['Due']);
    }

    /**
     * The attempts have a card only when there can be more than one.
     *
     * @return void
     */
    public function test_attempts(): void {
        $this->resetAfterTest();
        $unlimited = $this->make_assign_course(1, ['maxattempts' => ASSIGN_UNLIMITED_ATTEMPTS]);
        $this->assertSame('Unlimited', $this->get_cards($this->get_student_rules($unlimited))['Attempts']);
    }

    /**
     * No limit of size in the assignment means the limit of the course, and one file is said in the singular.
     *
     * @return void
     */
    public function test_file_size_falls_back_to_the_course(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(1, [
            'assignsubmission_onlinetext_enabled' => 0,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 1,
            'assignsubmission_file_maxsizebytes' => 0,
        ], [], ['maxbytes' => 10240]);

        $this->assertSame('1 file, up to ' . display_size(10240), $this->get_cards($this->get_student_rules($setup))['Files']);
    }

    /**
     * An assignment with nothing to send says so.
     *
     * @return void
     */
    public function test_nothing_to_submit_online(): void {
        $this->resetAfterTest();
        $setup = $this->make_assign_course(1, ['assignsubmission_onlinetext_enabled' => 0]);

        $this->assertSame(
            ['Submission' => get_string('noonlinesubmissions', 'assign')],
            $this->get_cards($this->get_student_rules($setup))
        );
    }

    /**
     * Without exactly one group the student is in the default one, or in none when the assignment demands a group.
     *
     * @return void
     */
    public function test_group_of_the_student(): void {
        $this->resetAfterTest();
        $groups = ['A & B > 3' => [0, 1], 'Team B' => [1]];
        $free = $this->make_assign_course(3, [], $groups);
        $this->assertSame('A & B > 3', $this->get_student_rules($free, 0)['team']);
        $this->assertSame('Default group', $this->get_student_rules($free, 1)['team']);
        $this->assertSame('Default group', $this->get_student_rules($free, 2)['team']);

        $strict = $this->make_assign_course(3, ['preventsubmissionnotingroup' => 1], $groups);
        $this->assertSame(get_string('multipleteams', 'assign'), $this->get_student_rules($strict, 1)['team']);
        $this->assertSame(get_string('noteam', 'assign'), $this->get_student_rules($strict, 2)['team']);
    }
}
