@mod @mod_interactivebook @core_question
Feature: Graded quizzes in a chapter
  In order to assess learners as they read
  As a teacher
  I need quizzes whose grades go into the gradebook, each as its own grade item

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

  Scenario: A teacher makes a quiz graded and it gets its own gradebook item
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name                     | questions  |
      | Cell biology | Cells   | Check your understanding | Cell parts |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I should see "Practice quiz" in the ".mod_interactivebook-quiz" "css_element"
    When I click on "Quiz settings" "link"
    And I set the following fields to these values:
      | Grading          | Graded: in the gradebook |
      | Maximum grade    | 5                        |
      | Attempts allowed | 2                        |
    And I press "Save changes"
    Then I should see "Graded quiz" in the ".mod_interactivebook-quiz" "css_element"
    And I should see "Maximum grade: 5. Attempts allowed: 2. Grading method: Highest grade."
    And I am on the "Course 1" "grades > Grader report > View" page
    And I should see "Check your understanding"

  Scenario: A learner submits graded attempts until they run out
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | behaviour        | grade | maxattempts |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | deferredfeedback | 10    | 2           |
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "Graded quiz"
    And I should see "Attempts used: 0 of 2."
    When I press "Start attempt"
    And I set the field "True" to "1"
    And "Check" "button" should not exist
    And I press "Submit all and finish"
    Then I should see "Your grade: 10.00 out of 10.00"
    And I should see "Your last attempt"
    And I should see "Attempts used: 1 of 2."
    And I press "Start a new attempt"
    And I set the field "False" to "1"
    And I press "Submit all and finish"
    # Highest grade: the first attempt still counts.
    And I should see "Your grade: 10.00 out of 10.00"
    And I should see "Your score: 0.00 out of 1.00"
    And I should see "You have used all your attempts at this quiz."
    And "Start a new attempt" "button" should not exist
    And I am on the "Course 1" "grades > User report > View" page logged in as "student1"
    And I should see "Cells test"

  @javascript
  Scenario: A learner confirms before submitting a graded attempt
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded |
      | Cell biology | Cells   | Cells test | Cell parts | 1      |
    And I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" to "1"
    When I press "Submit all and finish"
    Then I should see "You will not be able to change them in this attempt."
    And I click on "Cancel" "button" in the ".modal-dialog" "css_element"
    And I should not see "Your grade"
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the ".modal-dialog" "css_element"
    And I should see "Your grade: 10.00 out of 10.00"

  Scenario: Review options decide what a learner sees of a submitted attempt
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | behaviour        | reviewimmediately | reviewafter |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | deferredfeedback | 132               | 132         |
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I press "Start attempt"
    And I set the field "True" to "1"
    And I press "Submit all and finish"
    Then I should see "Your answers are not shown after submitting."
    And I should see "Your grade:"
    And I should not see "Cells have a nucleus."
    And I log out
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I expand all fieldsets
    And the field "reviewimmediately[4]" matches value "1"
    And the field "reviewimmediately[128]" matches value "1"
    And the field "reviewimmediately[1]" matches value "0"
    And the field "reviewafter[4]" matches value "1"
    And the field "reviewafter[1]" matches value "0"

  Scenario: A teacher sets a grade to pass and overall feedback, and the learner sees them
    Given the following "mod_interactivebook > quizzes" exist:
      | book         | chapter | name       | questions  | graded | behaviour        | grade |
      | Cell biology | Cells   | Cells test | Cell parts | 1      | deferredfeedback | 10    |
    And I am on the "Cell biology" "interactivebook activity" page logged in as teacher1
    And I turn editing mode on
    And I click on "Quiz settings" "link"
    And I expand all fieldsets
    And I set the following fields to these values:
      | Grade to pass         | 6                     |
      | feedbackboundary[0]   | 50                    |
      | feedbacktext[0][text] | Well done, you know your cells. |
      | feedbackboundary[1]   |                       |
      | feedbacktext[1][text] | Read the chapter again. |
    And I press "Save changes"
    And I should see "Grade to pass: 6.00."
    And I log out
    When I am on the "Cell biology" "interactivebook activity" page logged in as student1
    And I should see "Grade to pass: 6.00."
    And I press "Start attempt"
    And I set the field "True" to "1"
    And I press "Submit all and finish"
    Then I should see "Passed"
    And I should see "Well done, you know your cells."
    And I should not see "Read the chapter again."
