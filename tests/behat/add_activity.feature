@mod @mod_interactivebook
Feature: Add an interactive book to a course
  In order to give learners interactive reading material
  As a teacher
  I need to add an interactive book to a course

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion | showcompletionconditions |
      | Course 1 | C1        | 1                | 1                        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: A teacher adds an interactive book through the activity form
    Given I log in as "teacher1"
    When I add an "interactivebook" activity to course "Course 1" section "1" and I fill the form with:
      | Name        | Cell biology            |
      | Description | Read chapter one first. |
    And I am on the "Cell biology" "interactivebook activity" page
    Then I should see "Cell biology"
    And I should see "This book has no chapters yet."

  Scenario: A student completes the book by viewing it
    Given the following "activity" exists:
      | activity       | interactivebook |
      | course         | C1              |
      | name           | Cell biology    |
      | completion     | 2               |
      | completionview | 1               |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then the "View" completion condition of "Cell biology" is displayed as "done"

  @accessibility @javascript
  Scenario: The book page meets accessibility standards
    Given the following "activity" exists:
      | activity | interactivebook |
      | course   | C1              |
      | name     | Cell biology    |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then the page should meet accessibility standards
