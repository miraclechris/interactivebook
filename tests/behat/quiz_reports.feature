@mod @mod_interactivebook @core_question
Feature: Quiz reports and marking by hand
  In order to follow and mark my learners' work
  As a teacher
  I need a report of graded quiz attempts where I can review and mark each attempt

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
      | questioncategory         | qtype     | name          | questiontext                   | template |
      | Default for Biology bank | truefalse | Cell parts    | Cells have a nucleus.          |          |
      | Default for Biology bank | essay     | Explain cells | Explain what a cell is for.    | plain    |
    And the following "mod_interactivebook > chapters" exist:
      | book         | title |
      | Cell biology | Cells |
    And the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions                | graded | behaviour        | grade |
      | Cell biology | Cells   | Cells test | Cell parts,Explain cells | 1      | deferredfeedback | 10    |

  Scenario: A teacher marks an essay and the learner's grade goes into the gradebook
    Given I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" to "1"
    And I set the field "Answer text Question 2" to "Cells are the building blocks of life."
    And I press "Submit all and finish"
    And I should see "Your teacher will mark some of your answers"
    And I should not see "Your grade:"
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I navigate to "Quiz reports" in current page administration
    Then the following should exist in the "mod_interactivebook-report" table:
      | Quiz       | Chapter | Submitted attempts | Needs grading |
      | Cells test | Cells   | 1                  | 1             |
    And I click on "Cells test" "link" in the "mod_interactivebook-report" "table"
    And I should see "Sam Student"
    And I should see "Sue Slow"
    And I should see "No attempts"
    And I should see "Needs grading" in the "Sam Student" "table_row"
    # The count of attempts that need grading links to the report filtered to them.
    And I click on "Back to the quiz list" "link"
    And I click on "1" "link" in the "Cells test" "table_row"
    And the field "Show" matches value "Only attempts that need grading"
    And I should not see "Sue Slow"
    And I click on "Review attempt" "link" in the "Sam Student" "table_row"
    And I should see "Cells are the building blocks of life."
    And I click on "Make comment or override mark" "link" in the "//div[contains(concat(' ', @class, ' '), ' que ')][contains(., 'Explain what a cell is for.')]/following-sibling::div[contains(concat(' ', @class, ' '), ' mod_interactivebook-commentlink ')][1]" "xpath_element"
    And I set the field "Comment" to "A good start."
    And I set the field "Mark" to "1"
    And I press "Save changes"
    And I should see "Changes saved"
    And I should see "10.00 out of 10.00"
    And I am on the "Course 1" "grades > Grader report > View" page
    And the following should exist in the "user-grades" table:
      | -1-         | Cells test |
      | Sam Student | 10.00      |

  Scenario: A mark above the question's maximum is refused
    Given I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" to "1"
    And I set the field "Answer text Question 2" to "Cells make up living things."
    And I press "Submit all and finish"
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I navigate to "Quiz reports" in current page administration
    And I click on "Cells test" "link" in the "mod_interactivebook-report" "table"
    And I click on "Review attempt" "link" in the "Sam Student" "table_row"
    And I click on "Make comment or override mark" "link" in the "//div[contains(concat(' ', @class, ' '), ' que ')][contains(., 'Explain what a cell is for.')]/following-sibling::div[contains(concat(' ', @class, ' '), ' mod_interactivebook-commentlink ')][1]" "xpath_element"
    And I set the field "Mark" to "3"
    And I press "Save changes"
    Then I should see "Enter a mark between the minimum and maximum for this question."

  Scenario: Learners cannot open the reports
    Given I am on the "Cell biology" "interactivebook activity" page logged in as student1
    Then "Quiz reports" "link" should not exist
