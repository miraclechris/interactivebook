@mod @mod_interactivebook @core_question
Feature: Quiz overrides for learners and groups
  In order to make arrangements such as extra time
  As a teacher
  I need to give a learner or a group different dates, time limit or attempts

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
      | student2 | Sue       | Slow     | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity        | name         | course | idnumber |
      | qbank           | Biology bank | C1     | qbank1   |
      | interactivebook | Cell biology | C1     | book1    |
    And the following "questions" exist:
      | questioncategory         | qtype     | name       | questiontext          |
      | Default for Biology bank | truefalse | Cell parts | Cells have a nucleus. |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |
    And the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | timelimit | maxattempts | timeclose     |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | 600       | 1           | ##yesterday## |

  # The learner and group pickers are autocomplete fields, which need JavaScript.
  @javascript
  Scenario: A teacher gives one learner more time and attempts after the quiz has closed
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Overrides (0)" "link"
    And I should see "This quiz has no overrides."
    And I click on "Add user override" "link"
    And I set the following fields to these values:
      | Learner                       | Sue Slow |
      | override_timeclose            | 1        |
      | timeclose[enabled]            | 1        |
      | timeclose[year]               | 2040     |
      | override_timelimit            | 1        |
      | timelimit[enabled]            | 1        |
      | timelimit[number]             | 15       |
      | timelimit[timeunit]           | 60       |
      | override_maxattempts          | 1        |
      | maxattempts                   | 3        |
    And I press "Save"
    Then I should see "Sue Slow" in the "mod_interactivebook-overrides" "table"
    And I should see "15 mins" in the "Sue Slow" "table_row"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "This quiz closed on"
    And "Start attempt" "button" should not exist
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student2
    And I should see "Time limit: 15 mins"
    And I should see "Attempts used: 0 of 3."
    And "Start attempt" "button" should exist

  @javascript
  Scenario: A teacher deletes an override
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Overrides (0)" "link"
    And I click on "Add user override" "link"
    And I set the following fields to these values:
      | Learner              | Sam Student |
      | override_maxattempts | 1           |
      | maxattempts          | 2           |
    And I press "Save"
    When I click on "Delete" "link" in the "Sam Student" "table_row"
    And I press "Continue"
    Then I should see "Override deleted."
    And I should see "This quiz has no overrides."
