@mod @mod_interactivebook @core_question
Feature: Add a quiz with questions from the question bank to a chapter
  In order to check learners' understanding as they read
  As a teacher
  I need to add a quiz to a chapter and choose its questions from a question bank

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
      | questioncategory         | qtype       | name          | questiontext          |
      | Default for Biology bank | truefalse   | Cell parts    | Cells have a nucleus. |
      | Default for Biology bank | shortanswer | Membrane role | What does it do?      |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |

  Scenario: A teacher builds a quiz from bank questions
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Add quiz" "link"
    And I set the field "Quiz name" to "Check your understanding"
    And I press "Save changes"
    Then I should see "This quiz has no questions yet."
    And I click on "Add to quiz: Cell parts" "link"
    And I click on "Add to quiz: Membrane role" "link"
    And I should see "Cell parts" in the "#mod_interactivebook-slots" "css_element"
    And I should see "Membrane role" in the "#mod_interactivebook-slots" "css_element"
    And I click on "Add to quiz: Cell parts" "link"
    And I should see "That question is already in this quiz."
    And I click on "Move question 2 up" "link"
    And "Membrane role" "text" should appear before "Cell parts" "text" in the "#mod_interactivebook-slots" "css_element"
    And I click on "Remove question 1" "link"
    And I should not see "Membrane role" in the "#mod_interactivebook-slots" "css_element"
    And I click on "Back to the chapter" "link"
    And I should see "Check your understanding"
    And I should see "Cell parts" in the ".mod_interactivebook-quiz" "css_element"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "Check your understanding"
    And I should see "Practice quiz"
    And I should not see "Edit questions"

  @javascript
  Scenario: The question bank filters work on the questions page
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name  |
      | Cell biology | Cells   | Check |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Edit questions" "link"
    And I apply question bank filter "Question name" with value "Membrane"
    Then I should see "Membrane role" in the "#questionscontainer" "css_element"
    And I should not see "Cell parts" in the "#questionscontainer" "css_element"
    And I click on "Select" "checkbox" in the "Membrane role" "table_row"
    And I press "Add selected questions"
    And I should see "Membrane role" in the "#mod_interactivebook-slots" "css_element"

  @javascript
  Scenario: A teacher writes a new question from the questions page and it joins the quiz
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name  |
      | Cell biology | Cells   | Check |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Edit questions" "link"
    And I press "Create a new question ..."
    And I set the field "item_qtype_truefalse" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I set the following fields to these values:
      | Question name | Mitochondria              |
      | Question text | Mitochondria make energy. |
    And I press "id_submitbutton"
    Then I should see "Questions added: 1"
    And I should see "Mitochondria" in the "#mod_interactivebook-slots" "css_element"

  Scenario: A teacher adds random questions and each learner gets questions from the category
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name        |
      | Cell biology | Cells   | Random mix  |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Edit questions" "link"
    And I set the field "Number of random questions" to "2"
    And I press "Add random questions"
    Then I should see "Random question from Default for Biology bank (2 questions)" in the "#mod_interactivebook-slots" "css_element"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "Questions: 2."
    And I press "Start"
    And I should see "Cells have a nucleus."
    And I should see "What does it do?"
