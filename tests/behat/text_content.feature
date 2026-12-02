@mod @mod_interactivebook
Feature: Add text to the chapters of an interactive book
  In order to give learners something to read
  As a teacher
  I need to add, edit, reorder and delete blocks of text in a chapter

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
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |

  Scenario: A teacher adds text that a learner can read
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Add text" "link"
    And I set the field "Text" to "<p>Cells are the basic unit of life.</p>"
    And I press "Save changes"
    And I click on "Add text" "link"
    And I set the field "Text" to "<p>Every cell has a membrane.</p>"
    And I press "Save changes"
    Then "Cells are the basic unit of life." "text" should appear before "Every cell has a membrane." "text"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "Cells are the basic unit of life."
    And I should see "Every cell has a membrane."
    And I should not see "This chapter has no content yet."

  Scenario: A teacher edits, reorders and deletes text
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Add text" "link"
    And I set the field "Text" to "<p>First block</p>"
    And I press "Save changes"
    And I click on "Add text" "link"
    And I set the field "Text" to "<p>Second block</p>"
    And I press "Save changes"
    When I click on "Move this content up" "link" in the "(//div[@data-itemid])[2]" "xpath_element"
    Then "Second block" "text" should appear before "First block" "text"
    And I click on "Edit text" "link" in the "(//div[@data-itemid])[1]" "xpath_element"
    And I set the field "Text" to "<p>Second block, edited</p>"
    And I press "Save changes"
    And I should see "Second block, edited"
    And I click on "Delete this content" "link" in the "(//div[@data-itemid])[1]" "xpath_element"
    And I press "Continue"
    And I should not see "Second block, edited"
    And I should see "First block"
