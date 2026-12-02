@mod @mod_interactivebook @javascript
Feature: Link other activities from the chapters of an interactive book
  In order to send learners to work that lives in another activity, such as a Turnitin assignment
  As a teacher
  I need to link an activity into a chapter and let learners see their status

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
    And the following "activities" exist:
      | activity        | course | name         | completion | completionview |
      | interactivebook | C1     | Cell biology | 0          | 0              |
      | page            | C1     | Lab safety   | 2          | 1              |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |

  Scenario: A learner sees a linked activity and their status
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Link an activity" "link"
    And I set the field "Activity" to "Lab safety (Page)"
    And I press "Save changes"
    Then I should see "Lab safety"
    And "Change linked activity" "link" should exist
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "To do" in the ".mod_interactivebook-link" "css_element"
    And I click on "Open Lab safety" "link"
    And I am on the "Cell biology" "interactivebook activity" page
    And I should see "Done" in the ".mod_interactivebook-link" "css_element"

  Scenario: Learners do not see links to hidden activities
    Given the following "activities" exist:
      | activity | course | name        | visible |
      | assign   | C1     | Draft essay | 0       |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Link an activity" "link"
    And I set the field "Activity" to "Draft essay (Assignment)"
    And I press "Save changes"
    And I should see "Hidden from learners"
    When I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then I should not see "Draft essay"
    And I should see "This chapter has no content yet."
