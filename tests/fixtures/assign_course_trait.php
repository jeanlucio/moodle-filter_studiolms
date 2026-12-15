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
 * Builds a course with an assignment, groups and submissions for the tests.
 *
 * @package    filter_studiolms
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace filter_studiolms;

/**
 * Helpers shared by the tests of the assignment widget; every change goes through the API of the assignment.
 */
trait assign_course_trait {
    /**
     * Creates a course with an assignment, its students and their groups.
     *
     * @param int $students How many students to enrol.
     * @param array $options Extra options for the assignment; grouping => true puts the groups in the grouping of the teams.
     * @param int[][] $groups The positions of the students in each group, indexed by the name of the group.
     * @param array $courseoptions Extra options for the course.
     * @return array The keys course, assign (the record), cmid, context, students, teacher and groups (by name).
     */
    protected function make_assign_course(
        int $students,
        array $options = [],
        array $groups = [],
        array $courseoptions = []
    ): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course($courseoptions);
        $studentlist = [];
        for ($i = 0; $i < $students; $i++) {
            $studentlist[] = $generator->create_and_enrol($course, 'student', ['firstname' => 'Student', 'lastname' => "N$i"]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $groupingid = 0;
        if (!empty($options['grouping'])) {
            $groupingid = (int) $generator->create_grouping(['courseid' => $course->id])->id;
        }
        $grouplist = [];
        foreach ($groups as $name => $members) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
            foreach ($members as $position) {
                $generator->create_group_member(['groupid' => $group->id, 'userid' => $studentlist[$position]->id]);
            }
            if ($groupingid) {
                $generator->create_grouping_group(['groupingid' => $groupingid, 'groupid' => $group->id]);
            }
            $grouplist[$name] = $group;
        }
        unset($options['grouping']);

        $assign = $generator->create_module('assign', $options + [
            'course' => $course->id,
            'assignsubmission_onlinetext_enabled' => 1,
            'teamsubmission' => $groups ? 1 : 0,
        ] + ($groupingid ? ['teamsubmissiongroupingid' => $groupingid] : []));
        return [
            'course' => $course,
            'assign' => $assign,
            'cmid' => (int) $assign->cmid,
            'context' => \context_module::instance($assign->cmid),
            'students' => $studentlist,
            'teacher' => $teacher,
            'groups' => $grouplist,
        ];
    }

    /**
     * Returns a new assignment object, with nothing remembered from before.
     *
     * @param array $setup The result of make_assign_course().
     * @return \assign
     */
    protected function get_assign(array $setup): \assign {
        [$course, $cm] = get_course_and_cm_from_cmid($setup['cmid'], 'assign');
        return new \assign($setup['context'], $cm, $course);
    }

    /**
     * Saves the work of a student, and submits it unless it is a draft. The current user is restored afterwards.
     *
     * @param array $setup The result of make_assign_course().
     * @param int $position The position of the student.
     * @param bool $draft True to leave it as a draft.
     */
    protected function submit_as(array $setup, int $position, bool $draft = false): void {
        global $USER;
        $before = $USER->id ? $USER : null;
        $student = $setup['students'][$position];
        $this->setUser($student);
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'userid' => $student->id,
            'cmid' => $setup['cmid'],
            'onlinetext' => 'Work of ' . $student->lastname . ' ' . random_string(8),
        ]);
        if (!$draft) {
            $assign = $this->get_assign($setup);
            if ($assign->get_instance()->submissiondrafts) {
                $this->setUser($student);
                $assign->submit_for_grading((object) ['userid' => $student->id], []);
            }
        }
        $this->setUser($before);
    }

    /**
     * Grades a student as the teacher, through the API the grading form uses.
     *
     * @param array $setup The result of make_assign_course().
     * @param int $position The position of the student.
     * @param float|null $grade The grade; null when the assignment only gets another attempt.
     * @param bool $applytoall Whether the grade goes to the whole group.
     * @param bool $addattempt Whether to open another attempt.
     */
    protected function grade_student(
        array $setup,
        int $position,
        ?float $grade,
        bool $applytoall = false,
        bool $addattempt = false
    ): void {
        global $USER;
        $before = $USER->id ? $USER : null;
        $this->setUser($setup['teacher']);
        $this->get_assign($setup)->save_grade($setup['students'][$position]->id, (object) [
            'grade' => $grade === null ? '' : (string) $grade,
            'attemptnumber' => -1,
            'addattempt' => $addattempt,
            'applytoall' => $applytoall,
            'workflowstate' => '',
            'sendstudentnotifications' => false,
        ]);
        $this->setUser($before);
    }
}
