@mod @mod_interactivebook
Feature: Organise and read the chapters of an interactive book
  In order to present content in a clear order
  As a teacher
  I need to add, reorder, hide and delete chapters, and learners need to move between them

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

  Scenario: A teacher adds a chapter and a subchapter
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    When I click on "Add the first chapter" "link"
    And I set the field "Chapter title" to "Cells"
    And I press "Save changes"
    Then I should see "1. Cells" in the ".mod_interactivebook-chaptertitle" "css_element"
    And I turn editing mode on
    And I click on "Add chapter" "link"
    And I set the following fields to these values:
      | Chapter title | Membranes |
      | Subchapter    | 1         |
    And I press "Save changes"
    And I should see "1.1. Membranes" in the ".mod_interactivebook-chaptertitle" "css_element"

  Scenario: A learner moves through the chapters and cannot see hidden ones
    Given the following "mod_interactivebook > chapters" exist:
      | book         | title     | subchapter | hidden |
      | Cell biology | Cells     | 0          | 0      |
      | Cell biology | Membranes | 1          | 0      |
      | Cell biology | Secret    | 0          | 1      |
      | Cell biology | Tissues   | 0          | 0      |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should see "1. Cells" in the ".mod_interactivebook-chaptertitle" "css_element"
    And I should not see "Secret"
    And I click on "Next: chapter 1.1" "link"
    And I should see "1.1. Membranes" in the ".mod_interactivebook-chaptertitle" "css_element"
    And I click on "Next: chapter 2" "link"
    And I should see "2. Tissues" in the ".mod_interactivebook-chaptertitle" "css_element"
    And I click on "Previous: chapter 1.1" "link"
    And I should see "1.1. Membranes" in the ".mod_interactivebook-chaptertitle" "css_element"

  Scenario: A teacher reorders, hides and deletes chapters
    Given the following "mod_interactivebook > chapters" exist:
      | book         | title     | subchapter |
      | Cell biology | Cells     | 0          |
      | Cell biology | Membranes | 1          |
      | Cell biology | Tissues   | 0          |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Move \"Tissues\" up" "link"
    Then "Tissues" "text" should appear before "Cells" "text"
    And I click on "Hide \"Membranes\"" "link"
    And I click on "Delete \"Tissues\"" "link"
    And I press "Continue"
    And I should not see "Tissues"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "1. Cells" in the ".mod_interactivebook-chaptertitle" "css_element"
    And I should not see "Membranes"
