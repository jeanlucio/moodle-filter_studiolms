@filter @filter_studiolms
Feature: The rules and the submissions of an assignment
  In order to know the dates of an assignment and, as a teacher, which groups are missing
  As a user of the course
  I need the [ASSIGNINFO] marker in the description of an assignment to show what applies to me

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | student1 | Student   | One      |
      | student2 | Student   | Two      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name   | course | idnumber |
      | Team A | C1     | GA       |
      | Team B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
      | student2 | GB    |
    And the following "activities" exist:
      | activity | name     | course | intro               | teamsubmission | submissiondrafts | cutoffdate      | assignsubmission_onlinetext_enabled |
      | assign   | Teamwork | C1     | <p>[ASSIGNINFO]</p> | 1              | 0                | ##tomorrow noon## | 1                                   |
    And the following "mod_assign > submissions" exist:
      | assign   | user     | onlinetext |
      | Teamwork | student1 | Our work   |
    And the "studiolms" filter is "on"

  Scenario: The teacher sees the rules and one row for each group
    When I am on the "Teamwork" "assign activity" page logged in as "teacher1"
    Then I should see "About this assignment"
    And I should see "Cut-off date" in the ".slw-assign" "css_element"
    And I should see "Submitted for grading" in the "Team A" "table_row"
    And I should see "Student One" in the "Team A" "table_row"
    And I should see "No submission" in the "Team B" "table_row"
    And I should not see "[ASSIGNINFO]"

  Scenario: The student sees the rules and nothing about the other groups
    When I am on the "Teamwork" "assign activity" page logged in as "student2"
    Then I should see "Cut-off date" in the ".slw-assign" "css_element"
    And I should see "Team B" in the ".slw-assign" "css_element"
    And I should not see "Submissions by group"
    And I should not see "Team A"
    And I should not see "[ASSIGNINFO]"
