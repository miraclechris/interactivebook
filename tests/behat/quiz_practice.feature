@mod @mod_interactivebook @core_question
Feature: Learners try practice quizzes in a chapter
  In order to check my understanding as I read
  As a learner
  I need to answer a chapter's quiz questions and get feedback straight away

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

  Scenario: A learner answers a question, checks it and starts again
    Given I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "Practice quiz"
    And I should see "Questions: 1."
    And I should not see "Cells have a nucleus."
    When I press "Start"
    Then I should see "Cells have a nucleus."
    And I set the field "True" to "1"
    And I press "Check"
    And I should see "This is the right answer."
    And I should see "Your score: 1.00 out of 1.00"
    # The attempt is kept: it is still there after leaving the page.
    And I am on the "Cell biology" "interactivebook activity" page
    And I should see "This is the right answer."
    And I press "Start again"
    And I should see "Cells have a nucleus."
    And I should not see "This is the right answer."
    And I should not see "Your score"

  Scenario: A learner whose teacher changed the quiz is offered a fresh start
    Given the following "questions" exist:
      | questioncategory         | qtype     | name    | questiontext      |
      | Default for Biology bank | truefalse | Nucleus | DNA is in nuclei. |
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Edit questions" "link"
    And I click on "Add to quiz: Nucleus" "link"
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "Your teacher has changed this quiz since you started."
    And I should not see "DNA is in nuclei."
    And I press "Start again"
    And I should see "DNA is in nuclei."
    And I should not see "Your teacher has changed this quiz"

  Scenario: Teachers see the questions in edit mode and the quiz otherwise
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I should see "Practice quiz"
    And I should not see "Edit questions"
    When I turn editing mode on
    Then I should see "Cell parts" in the ".mod_interactivebook-quiz" "css_element"
    And I should see "Edit questions"
    And "Start" "button" should not exist
