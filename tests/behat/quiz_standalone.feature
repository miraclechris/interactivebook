@mod @mod_interactivebook @core_question
Feature: Quizzes on their own page
  In order to keep a longer quiz or a final assessment out of the reading
  As a teacher
  I need to show a quiz on its own page, with a link to it in the chapter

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
    And the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name                     | questions  |
      | Cell biology | Cells   | Check your understanding | Cell parts |

  Scenario: A teacher moves a quiz to its own page and a learner takes it there
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I set the field "Show on its own page" to "1"
    And I press "Save changes"
    And I should see "Shown on its own page."
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "Check your understanding"
    And "Start" "button" should not exist
    And I click on "Open quiz" "link"
    And I should see "Back to the chapter"
    And I press "Start"
    And I should see "Cells have a nucleus."
    And I set the field "True" to "1"
    And I press "Check"
    # Answers are saved and the learner stays on the quiz's page.
    And I should see "This is the right answer."
    And I should see "Back to the chapter"
    And I click on "Back to the chapter" "link"
    And I should see "Open quiz"
