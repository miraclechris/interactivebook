@mod @mod_interactivebook @core_question
Feature: Teachers choose how quiz questions behave and what learners see while answering
  In order to give the right kind of feedback for each quiz
  As a teacher
  I need to choose a question behaviour and the review options, as in the core Quiz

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

  Scenario: A teacher chooses adaptive mode for a practice quiz
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name        | questions  |
      | Cell biology | Cells   | Cells check | Cell parts |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I set the field "How questions behave" to "Adaptive mode"
    And I press "Save changes"
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start"
    And I set the field "True" to "1"
    And I press "Check"
    Then I should see "This is the right answer."
    # Adaptive questions are only finished when the attempt is submitted.
    And "Submit all and finish" "button" should exist

  Scenario: Review options hide feedback while a learner answers a graded quiz
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | behaviour   | reviewduring |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | interactive | 128          |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" to "1"
    And I press "Check"
    Then I should not see "This is the right answer."
    And I press "Submit all and finish"
    # Immediately after submitting, everything is shown by default.
    And I should see "This is the right answer."

  @javascript
  Scenario: A teacher sets the review options for each time
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | behaviour        |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | deferredfeedback |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I expand all fieldsets
    And I set the following fields to these values:
      | How questions behave   | Immediate feedback |
      | reviewduring[8]        | 0                  |
      | reviewimmediately[32]  | 0                  |
      | reviewafter[128]       | 0                  |
    And I press "Save changes"
    And I click on "Quiz settings" "link"
    And I expand all fieldsets
    Then the field "How questions behave" matches value "Immediate feedback"
    And the field "reviewduring[8]" matches value "0"
    And the field "reviewduring[2]" matches value "1"
    And the field "reviewimmediately[32]" matches value "0"
    And the field "reviewimmediately[1]" matches value "1"
    And the field "reviewafter[128]" matches value "0"
    And the field "reviewclosed[128]" matches value "1"
