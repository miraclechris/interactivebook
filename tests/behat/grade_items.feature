@mod @mod_interactivebook @core_grades
Feature: SPIKE: a book's quiz grade items work in the gradebook
  In order to weight each quiz in the final grade
  As a teacher
  I need every graded quiz in a book to have its own gradebook item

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
    And the following "activity" exists:
      | activity | interactivebook |
      | course   | C1              |
      | name     | Cell biology    |
    And the following "mod_interactivebook > grade items" exist:
      | book         | name           | grademax |
      | Cell biology | Cells quiz     | 10       |
      | Cell biology | Membranes quiz | 20       |
    And the following "mod_interactivebook > grades" exist:
      | book         | item           | user     | grade |
      | Cell biology | Cells quiz     | student1 | 7     |
      | Cell biology | Membranes quiz | student1 | 15    |

  Scenario: The quiz items appear in gradebook setup, the grader report and the user report
    When I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    Then I should see "Cells quiz"
    And I should see "Membranes quiz"
    And I am on the "Course 1" "grades > Grader report > View" page
    And "7.00" "text" should exist in the "Sam Student" "table_row"
    And "15.00" "text" should exist in the "Sam Student" "table_row"
    And I log out
    And I am on the "Course 1" "grades > User report > View" page logged in as "student1"
    And I should see "Cells quiz"
    And I should see "Membranes quiz"

  Scenario: Editing the book's settings keeps its quiz items
    Given I am on the "Cell biology" "interactivebook activity editing" page logged in as teacher1
    And I set the field "Name" to "Cell biology 2"
    When I press "Save and display"
    Then I am on the "Course 1" "grades > gradebook setup" page
    And I should see "Cells quiz"
    And I should see "Membranes quiz"
