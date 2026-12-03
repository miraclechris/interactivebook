@mod @mod_interactivebook @core_question
Feature: Regrading quiz attempts
  In order to correct marks after fixing a question
  As a teacher
  I need to regrade my learners' attempts, and see what would change first

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity        | name         | course | idnumber |
      | qbank           | Biology bank | C1     | qbank1   |
      | interactivebook | Cell biology | C1     | book1    |
    And the following "questions" exist:
      | questioncategory         | qtype     | name       | questiontext                  |
      | Default for Biology bank | truefalse | Cell parts | Cells have a nucleus.         |
      | Default for Biology bank | truefalse | Cell walls | Animal cells have cell walls. |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |
    And the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions             | graded | behaviour        | grade |
      | Cell biology | Cells   | Cells test | Cell parts,Cell walls | 1      | deferredfeedback | 10    |
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" in the "Cells have a nucleus." "question" to "1"
    And I set the field "True" in the "Animal cells have cell walls." "question" to "1"
    And I press "Submit all and finish"
    And I should see "10.00 out of 10.00"
    And I log out

  Scenario: A teacher fixes a question, tries a dry run, then regrades
    # The second question's right answer was wrong: animal cells have no cell walls.
    Given the following "core_question > updated questions" exist:
      | questioncategory         | question   | correctanswer |
      | Default for Biology bank | Cell walls | 0             |
    When I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I navigate to "Quiz reports" in current page administration
    And I click on "Cells test" "link" in the "mod_interactivebook-report" "table"
    And I should see "10.00" in the "Sam Student" "table_row"
    And I press "Dry run of regrade"
    Then I should see "Dry run, nothing saved. Attempts checked: 1. Question marks that would change: 1."
    And the following should exist in the "mod_interactivebook-regrade" table:
      | User full name | Attempt | Question | Old mark    | New mark    | Old attempt grade | New attempt grade |
      | Sam Student    | 1       | 2        | 1.00 / 1.00 | 0.00 / 1.00 | 10.00             | 5.00              |
    # The dry run saved nothing.
    And the following should exist in the "mod_interactivebook-report" table:
      | User full name | Grade/10.00 | Quiz grade |
      | Sam Student    | 10.00       | 10.00      |
    And I press "Regrade attempts"
    And I should see "Regrade done. Attempts regraded: 1. Question marks changed: 1."
    And the following should exist in the "mod_interactivebook-report" table:
      | User full name | Grade/10.00 | Quiz grade |
      | Sam Student    | 5.00        | 5.00       |
    # Regrading again changes nothing.
    And I press "Regrade attempts"
    And I should see "Regrade done. Attempts regraded: 1. Question marks changed: 0."
    And "mod_interactivebook-regrade" "table" should not exist
    And I am on the "Course 1" "grades > Grader report > View" page
    And I should see "5.00" in the "Sam Student" "table_row"

  Scenario: A non-editing teacher without the grade capability sees no regrade buttons
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher2 | Tina      | Tutor    | teacher2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher2 | C1     | teacher |
    And the following "permission overrides" exist:
      | capability                | permission | role    | contextlevel | reference |
      | mod/interactivebook:grade | Prohibit   | teacher | Course       | C1        |
    When I am on the "Cell biology" "interactivebook activity" page logged in as teacher2
    And I navigate to "Quiz reports" in current page administration
    And I click on "Cells test" "link" in the "mod_interactivebook-report" "table"
    Then I should see "Sam Student"
    And "Regrade attempts" "button" should not exist
    And "Dry run of regrade" "button" should not exist
