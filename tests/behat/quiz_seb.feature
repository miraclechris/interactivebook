@mod @mod_interactivebook @core_question
Feature: Safe Exam Browser for graded quizzes
  In order to run graded quizzes as locked-down exams
  As a teacher
  I need to require Safe Exam Browser for a quiz on its own page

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

  Scenario: A learner without Safe Exam Browser cannot see the quiz, but a teacher can
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | standalone | sebmode |
      | Cell biology | Cells   | Cells exam | Cell parts | 1      | 1          | 4       |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "Needs Safe Exam Browser"
    And I click on "Open quiz" "link"
    And I should see "This quiz needs Safe Exam Browser."
    And I should see "Download Safe Exam Browser"
    And I should not see "Cells have a nucleus."
    And "Start attempt" "button" should not exist
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I click on "Open quiz" "link"
    And I should not see "This quiz needs Safe Exam Browser."
    And "Start attempt" "button" should exist

  Scenario: A teacher must show a Safe Exam Browser quiz on its own page
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded |
      | Cell biology | Cells   | Cells exam | Cell parts | 1      |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I expand all fieldsets
    And I set the field "Require Safe Exam Browser" to "Yes, use SEB client config"
    And I press "Save changes"
    Then I should see "the quiz must be shown on its own page"
    And I set the field "Show on its own page" to "1"
    And I set the field "Allowed Browser Exam Keys" to "not-a-key"
    And I press "Save changes"
    And I should see "Each Browser Exam Key must be 64 characters"
    And I set the field "Allowed Browser Exam Keys" to ""
    And I press "Save changes"
    And I should see "Needs Safe Exam Browser"
