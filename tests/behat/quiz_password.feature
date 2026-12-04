@mod @mod_interactivebook @core_question
Feature: Password for graded quizzes
  In order to control when learners attempt a graded quiz
  As a teacher
  I need to require a password to start an attempt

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

  Scenario: A learner needs the right password to start a graded quiz
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | password |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | frog     |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "You need the quiz password to start an attempt."
    And I set the field "Quiz password" to "toad"
    And I press "Start attempt"
    And I should see "The password you entered was not correct."
    And I should not see "Cells have a nucleus."
    And I set the field "Quiz password" to "frog"
    And I press "Start attempt"
    And I should see "Cells have a nucleus."
    And I set the field "True" to "1"
    And I press "Submit all and finish"
    And I should see "Your grade:"
    # Each new attempt needs the password again.
    And I should see "You need the quiz password to start an attempt."

  Scenario: An attempt in progress asks for the password again in a new session
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | password |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | frog     |
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I set the field "Quiz password" to "frog"
    And I press "Start attempt"
    And I should see "Cells have a nucleus."
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "Enter the quiz password to continue your attempt."
    And I should not see "Cells have a nucleus."
    And I set the field "Quiz password" to "frog"
    And I press "Continue attempt"
    And I should see "Cells have a nucleus."

  Scenario: Practice quizzes never ask for a password
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name          | questions  | graded | password |
      | Cell biology | Cells   | Cells warm-up | Cell parts | 0      | frog     |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should not see "You need the quiz password"
    And I press "Start"
    And I should see "Cells have a nucleus."

  # The learner picker is an autocomplete field, which needs JavaScript.
  @javascript
  Scenario: A teacher sets the password in the quiz settings and gives one learner their own
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded |
      | Cell biology | Cells   | Cells test | Cell parts | 1      |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I expand all fieldsets
    And I set the field "Require password" to "frog"
    And I press "Save changes"
    And I should see "Password required"
    And I click on "Overrides (0)" "link"
    And I click on "Add user override" "link"
    And I set the following fields to these values:
      | Learner           | Sam Student |
      | override_password | 1           |
    And I set the field "id_password" to "newt"
    And I press "Save"
    And I should see "Own password" in the "Sam Student" "table_row"
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I set the field "Quiz password" to "frog"
    And I press "Start attempt"
    Then I should see "The password you entered was not correct."
    And I set the field "Quiz password" to "newt"
    And I press "Start attempt"
    And I should see "Cells have a nucleus."
