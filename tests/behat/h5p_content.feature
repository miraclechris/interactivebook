@mod @mod_interactivebook @core_h5p @_file_upload @_switch_iframe
Feature: Add H5P content to the chapters of an interactive book
  In order to give learners interactive content
  As a teacher
  I need to upload H5P packages into a chapter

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
    And the following "permission overrides" exist:
      | capability                 | permission | role           | contextlevel | reference |
      | moodle/h5p:updatelibraries | Allow      | editingteacher | System       |           |
    And the following "activity" exists:
      | activity | interactivebook |
      | course   | C1              |
      | name     | Cell biology    |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |

  @javascript
  Scenario: A teacher uploads an H5P package that a learner can use
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Add H5P" "link"
    And I upload "h5p/tests/fixtures/ipsums.h5p" file to "H5P package" filemanager
    And I press "Save changes"
    Then "Replace H5P package" "link" should exist
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I wait until "h5p-player" iframe is interactable and switch to it
    And I wait until "h5p-iframe" iframe is interactable and switch to it
    And I should see "Lorum ipsum"
    And I should not see "Embed"

  Scenario: The H5P form needs a package
    Given I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    When I click on "Add H5P" "link"
    And I press "Save changes"
    Then I should see "Required"
