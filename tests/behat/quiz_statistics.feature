@mod @mod_interactivebook @core_question
Feature: Quiz statistics
  In order to see how my learners did and which questions need a look
  As a teacher
  I need statistics of each graded quiz

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
      | student2 | Sue       | Slow     | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity        | name         | course | idnumber |
      | qbank           | Biology bank | C1     | qbank1   |
      | interactivebook | Cell biology | C1     | book1    |
    And the following "questions" exist:
      | questioncategory         | qtype     | name       | questiontext                 |
      | Default for Biology bank | truefalse | Cell parts | Cells have a nucleus.        |
      | Default for Biology bank | truefalse | Cell walls | Plant cells have cell walls. |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |
    And the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions             | graded | behaviour        | grade |
      | Cell biology | Cells   | Cells test | Cell parts,Cell walls | 1      | deferredfeedback | 10    |

  Scenario: A teacher sees the grades and how each question did
    Given I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" in the "Cells have a nucleus." "question" to "1"
    And I set the field "True" in the "Plant cells have cell walls." "question" to "1"
    And I press "Submit all and finish"
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as student2
    And I press "Start attempt"
    And I set the field "True" in the "Cells have a nucleus." "question" to "1"
    And I set the field "False" in the "Plant cells have cell walls." "question" to "1"
    And I press "Submit all and finish"
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I navigate to "Quiz reports" in current page administration
    And I click on "Cells test" "link" in the "mod_interactivebook-report" "table"
    And I click on "Statistics" "link"
    Then I should see "Statistics: Cells test"
    And the following should exist in the "mod_interactivebook-statsquiz" table:
      | -1-           | -2-   |
      | Attempts      | 2     |
      | Mean grade    | 7.50  |
      | Lowest grade  | 5.00  |
      | Highest grade | 10.00 |
    And the following should exist in the "mod_interactivebook-statsquestions" table:
      | Question name | Attempts | Facility index | Standard deviation |
      | Cell parts    | 2        | 100.00%        | 0.00%              |
      | Cell walls    | 2        | 50.00%         | 70.71%             |
    And the following should exist in the "mod_interactivebook-statsresponses" table:
      | Response | Count | Mean mark |
      | True     | 2     | 100.00%   |
    And I should see "Download question statistics as"

  Scenario: A quiz with no marked attempts says so
    When I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I navigate to "Quiz reports" in current page administration
    And I click on "Cells test" "link" in the "mod_interactivebook-report" "table"
    And I click on "Statistics" "link"
    Then I should see "There are no marked attempts at this quiz yet."
