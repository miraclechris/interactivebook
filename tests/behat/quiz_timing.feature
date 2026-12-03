@mod @mod_interactivebook @core_question
Feature: Quiz open and close dates and time limits
  In order to run quizzes at set times
  As a teacher
  I need to set when a quiz opens and closes and how long learners have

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
      | questioncategory         | qtype     | name       | questiontext          |
      | Default for Biology bank | truefalse | Cell parts | Cells have a nucleus. |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |

  Scenario: A quiz that has not opened yet cannot be started
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | timeopen     |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | ##tomorrow## |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "Opens:"
    And I should see "This quiz opens on"
    And "Start attempt" "button" should not exist

  Scenario: A quiz that has closed cannot be started
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | timeclose     |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | ##yesterday## |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "This quiz closed on"
    And "Start attempt" "button" should not exist

  Scenario: A learner is told the time limit and sees the time left
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | timelimit | timeclose      |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | 600       | ##+1 week##    |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "Time limit: 10 mins"
    And I should see "Closes:"
    And I should see "You have 10 mins once you start."
    And I press "Start attempt"
    And I should see "Time left:"
    And I set the field "True" to "1"
    And I press "Submit all and finish"
    And I should see "Your grade:"

  Scenario: A teacher sets the time limit of a quiz
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded |
      | Cell biology | Cells   | Cells test | Cell parts | 1      |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Quiz settings" "link"
    And I expand all fieldsets
    And I set the following fields to these values:
      | timelimit[enabled]  | 1  |
      | timelimit[number]   | 15 |
      | timelimit[timeunit] | 60 |
    And I press "Save changes"
    Then I should see "Time limit: 15 mins"
