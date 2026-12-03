<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English strings for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addchapter'] = 'Add chapter';
$string['addfirstchapter'] = 'Add the first chapter';
$string['addh5p'] = 'Add H5P';
$string['addlink'] = 'Link an activity';
$string['addmorefeedback'] = 'Add 2 more feedback boxes';
$string['addquestions'] = 'Add questions';
$string['addquestionx'] = 'Add to quiz: {$a}';
$string['addquiz'] = 'Add quiz';
$string['addrandom'] = 'Add random questions';
$string['addrandom_desc'] = 'Each learner gets a question picked at random from the category when they start an attempt. Questions already in the quiz are not picked again.';
$string['addrandombutton'] = 'Add random questions';
$string['addselectedquestions'] = 'Add selected questions';
$string['addtext'] = 'Add text';
$string['attempt'] = 'Attempt';
$string['attemptfinished'] = 'This attempt has already ended. Your answers were not saved.';
$string['attemptgrade'] = 'Grade/{$a}';
$string['attemptnotfinished'] = 'This attempt has not been submitted yet, so it cannot be marked.';
$string['attemptoverdue'] = 'Time ran out, so your attempt was submitted with the answers saved by then.';
$string['attemptsallowed'] = 'Attempts allowed';
$string['attemptssubmitted'] = 'Submitted attempts';
$string['attemptsused'] = 'Attempts used: {$a->used} of {$a->allowed}.';
$string['awaitinggrading'] = 'Submitted. Your teacher will mark some of your answers, and your grade will appear once they have.';
$string['backtochapter'] = 'Back to the chapter';
$string['backtoreport'] = 'Back to the report';
$string['backtoreports'] = 'Back to the quiz list';
$string['cannotattempt'] = 'You can read this quiz, but you cannot try it.';
$string['chapter'] = 'Chapter';
$string['chapterhiddeninfo'] = 'This chapter is hidden from learners.';
$string['chapternavigation'] = 'Chapter navigation';
$string['chapternocontent'] = 'This chapter has no content yet.';
$string['chapternotfound'] = 'This chapter does not exist or is not available to you.';
$string['chaptertitle'] = 'Chapter title';
$string['confirmdeletechapter'] = 'Delete the chapter "{$a}" and all of its subchapters?';
$string['confirmdeleteitem'] = 'Delete this content? This cannot be undone.';
$string['confirmdeletesubchapter'] = 'Delete the subchapter "{$a}"?';
$string['confirmsubmit'] = 'Submit your answers? You will not be able to change them in this attempt.';
$string['deletechapterx'] = 'Delete "{$a}"';
$string['deleteitem'] = 'Delete this content';
$string['editchapter'] = 'Edit chapter';
$string['editchapterx'] = 'Edit "{$a}"';
$string['edith5p'] = 'Replace H5P package';
$string['editlink'] = 'Change linked activity';
$string['editquiz'] = 'Quiz settings';
$string['edittext'] = 'Edit text';
$string['errorclosebeforeopen'] = 'The quiz must close after it opens.';
$string['errorfeedbackboundary'] = 'Enter a percentage from 0 to 100.';
$string['errorfeedbackduplicate'] = 'Each feedback needs a different lowest grade.';
$string['errorgradepass'] = 'The grade to pass must be from 0 to the maximum grade.';
$string['errorgradepositive'] = 'Enter a maximum grade above 0.';
$string['errorgradeupdate'] = 'The gradebook could not be updated.';
$string['errortimelimit'] = 'Enter a time limit of 0 or more.';
$string['eventattemptreviewed'] = 'Quiz attempt reviewed';
$string['eventchaptercreated'] = 'Chapter created';
$string['eventchapterdeleted'] = 'Chapter deleted';
$string['eventchapterupdated'] = 'Chapter updated';
$string['eventchapterviewed'] = 'Chapter viewed';
$string['eventquestionmanuallygraded'] = 'Quiz question marked by a teacher';
$string['eventreportviewed'] = 'Quiz report viewed';
$string['feedbackboundary'] = 'For grades of at least (%)';
$string['gradedintro'] = 'Your answers count towards your grade once you submit them.';
$string['gradedquiz'] = 'Graded quiz';
$string['gradedsummary'] = 'Maximum grade: {$a->grade}. Attempts allowed: {$a->attempts}. Grading method: {$a->method}.';
$string['grademethod'] = 'Grading method';
$string['grademethod_help'] = 'When learners may make more than one attempt, this decides which attempts give their grade for the quiz: the best one, the average of all of them, the first or the last.';
$string['grademethodaverage'] = 'Average grade';
$string['grademethodfirst'] = 'First attempt';
$string['grademethodhighest'] = 'Highest grade';
$string['grademethodlast'] = 'Last attempt';
$string['gradeoutof'] = '{$a->grade} out of {$a->max}';
$string['gradeoutofdate'] = 'Someone else changed this question\'s mark while you were working on it. Check the mark shown below and try again.';
$string['gradequestion'] = 'Comment or override mark';
$string['gradequestionfor'] = 'Attempt {$a->attempt} by {$a->user} at {$a->quiz}';
$string['gradetopass'] = 'Grade to pass: {$a}.';
$string['h5pmissing'] = 'The H5P package for this content is missing.';
$string['h5pneedsonefile'] = 'Upload exactly one .h5p file.';
$string['h5ppackage'] = 'H5P package';
$string['h5ppackage_help'] = 'Upload one .h5p file, such as a quiz, drag and drop, crossword or interactive video made in H5P or exported from the content bank. It is shown inside the chapter and is not graded. Its content type must be installed on the site (Site administration > H5P > Manage H5P content types).';
$string['hidden'] = 'Hidden';
$string['hidechapterx'] = 'Hide "{$a}"';
$string['interactivebook:addinstance'] = 'Add a new interactive book';
$string['interactivebook:attempt'] = 'Try quizzes in an interactive book';
$string['interactivebook:edit'] = 'Edit an interactive book\'s chapters';
$string['interactivebook:grade'] = 'Mark quiz attempts in an interactive book';
$string['interactivebook:view'] = 'View an interactive book';
$string['interactivebook:viewhiddenchapters'] = 'View hidden chapters';
$string['interactivebook:viewreports'] = 'View quiz reports in an interactive book';
$string['invalidaction'] = 'Unknown chapter action.';
$string['invaliditem'] = 'This content does not belong to this chapter.';
$string['invalidlink'] = 'That activity cannot be linked from this book.';
$string['invalidmark'] = 'Enter a mark between the minimum and maximum for this question.';
$string['invalidrandomcount'] = 'Choose between 1 and 100 random questions.';
$string['invalidslot'] = 'This question is not in the attempt.';
$string['lastattempt'] = 'Your last attempt';
$string['learner'] = 'Learner';
$string['linkactivity'] = 'Activity';
$string['linkactivity_help'] = 'Choose an activity in this course, such as an Assignment that uses Turnitin. The chapter shows a card with its name, dates and the learner\'s completion status, and a link to open it. Grades and submissions stay in the activity itself.';
$string['linkdone'] = 'Done';
$string['linkfailed'] = 'Done, not passed';
$string['linkhidden'] = 'Hidden from learners';
$string['linkmissing'] = 'The linked activity no longer exists. Change or delete this link.';
$string['linknoactivities'] = 'There are no other activities in this course to link to. Add the activity to the course first.';
$string['linkopen'] = 'Open {$a}';
$string['linkoption'] = '{$a->name} ({$a->type})';
$string['linkrestricted'] = 'Not available yet';
$string['linkstatus'] = 'Your status';
$string['linktodo'] = 'To do';
$string['managequestions'] = 'Edit questions';
$string['marks'] = 'Marks';
$string['modulename'] = 'Interactive book';
$string['modulename_help'] = 'An interactive book presents content in chapters, like a book, with interactive content and quizzes placed between the pages.';
$string['modulenameplural'] = 'Interactive books';
$string['movechapterdownx'] = 'Move "{$a}" down';
$string['movechapterupx'] = 'Move "{$a}" up';
$string['moveitemdown'] = 'Move this content down';
$string['moveitemup'] = 'Move this content up';
$string['movequestiondownx'] = 'Move question {$a} down';
$string['movequestionupx'] = 'Move question {$a} up';
$string['needsgrading'] = 'Needs grading';
$string['nextchapterx'] = 'Next: chapter {$a}';
$string['noattempts'] = 'No attempts';
$string['noattemptsleft'] = 'You have used all your attempts at this quiz.';
$string['nobankaccess'] = 'You do not have permission to use the questions in this bank.';
$string['nochapters'] = 'This book has no chapters yet.';
$string['nogradedquizzes'] = 'This book has no graded quizzes yet. Quizzes appear here once they are set to graded.';
$string['nolearners'] = 'There are no learners to show.';
$string['noquestionsyet'] = 'This quiz has no questions yet.';
$string['noreviewattempt'] = 'You cannot review this attempt.';
$string['notenoughrandom'] = 'This quiz cannot be started because a category it picks random questions from does not have enough questions. Please tell your teacher.';
$string['nothingtograde'] = 'No attempts are waiting to be marked.';
$string['notpassed'] = 'Not passed';
$string['notyourattempt'] = 'This is not your attempt.';
$string['openquiz'] = 'Open quiz';
$string['overallfeedback'] = 'Overall feedback';
$string['overallfeedback_desc'] = 'Feedback shown with a learner\'s result, chosen by their grade as a percentage. Each learner sees the feedback with the highest percentage their grade reaches. Leave the percentage empty for 0, the feedback for everyone else.';
$string['passed'] = 'Passed';
$string['pluginadministration'] = 'Interactive book administration';
$string['pluginname'] = 'Interactive book';
$string['practiceintro'] = 'Practise as often as you like. Your answers are checked straight away and nothing goes into the gradebook.';
$string['practiceintrodeferred'] = 'Practise as often as you like. Your answers are marked when you submit them, and nothing goes into the gradebook.';
$string['practicequestioncount'] = 'Questions: {$a}.';
$string['practicequiz'] = 'Practice quiz';
$string['practicescore'] = 'Your score: {$a->mark} out of {$a->max}';
$string['previewquestionx'] = 'Preview question {$a}';
$string['previouschapterx'] = 'Previous: chapter {$a}';
$string['privacy:metadata:attempts'] = 'Learners\' attempts at quizzes in the book. The answers themselves are stored by the question engine.';
$string['privacy:metadata:attempts:attempt'] = 'The number of the attempt.';
$string['privacy:metadata:attempts:fraction'] = 'The result of a submitted graded attempt, as a fraction of the marks available.';
$string['privacy:metadata:attempts:graded'] = 'Whether the attempt counts towards the learner\'s grade.';
$string['privacy:metadata:attempts:quizid'] = 'The quiz attempted.';
$string['privacy:metadata:attempts:state'] = 'Whether the attempt is in progress or finished.';
$string['privacy:metadata:attempts:timedue'] = 'When an attempt in progress is submitted automatically, because of a time limit or a close date.';
$string['privacy:metadata:attempts:timefinish'] = 'When the attempt ended.';
$string['privacy:metadata:attempts:timemodified'] = 'When the learner last answered a question.';
$string['privacy:metadata:attempts:timestart'] = 'When the attempt started.';
$string['privacy:metadata:attempts:userid'] = 'The learner who made the attempt.';
$string['privacy:metadata:core_question'] = 'The book stores the answers to quiz questions using the question engine.';
$string['questionalreadyinquiz'] = 'That question is already in this quiz.';
$string['questionbank'] = 'Question bank';
$string['questionmissing'] = 'This question has been deleted or hidden in its question bank.';
$string['questionorder'] = 'Question order';
$string['questionsadded'] = 'Questions added: {$a}';
$string['questionsinquiz'] = 'Questions in this quiz';
$string['quiz'] = 'Quiz';
$string['quizattempt'] = 'Attempt {$a}';
$string['quizbehaviour'] = 'How questions are marked';
$string['quizbehaviour_help'] = 'One at a time: each question has a Check button, and learners see whether they are right straight away. In a graded quiz, a learner who gets a question wrong can try again for fewer marks, if the question allows it.

All at once: learners answer every question, then submit, and only then see their marks and feedback.';
$string['quizbehaviourdeferred'] = 'All at once, when the learner submits';
$string['quizbehaviourinteractive'] = 'One at a time, with a Check button';
$string['quizchanged'] = 'Your teacher has changed this quiz since you started. Start again to get the latest questions.';
$string['quizclose'] = 'Close the quiz';
$string['quizclose_help'] = 'After this time learners cannot start the quiz, and any attempt in progress is submitted with the answers saved so far. Learners can still see their past attempts.';
$string['quizclosed'] = 'This quiz has closed.';
$string['quizclosedat'] = 'This quiz closed on {$a}.';
$string['quizcloses'] = 'Closes: {$a}';
$string['quizgrade'] = 'Quiz grade';
$string['quizgraded'] = 'Grading';
$string['quizgraded_help'] = 'A practice quiz can be tried as often as learners like and has no grade. A graded quiz has its own item in the course gradebook, which you can weight in the gradebook setup like any other grade. Learners submit each attempt, and their grade comes from their attempts by the grading method.';
$string['quizgradedno'] = 'Practice: not graded';
$string['quizgradedyes'] = 'Graded: in the gradebook';
$string['quizname'] = 'Quiz name';
$string['quiznotgraded'] = 'This quiz is not a graded quiz in this book.';
$string['quiznotopen'] = 'This quiz is not open yet.';
$string['quizopen'] = 'Open the quiz';
$string['quizopen_help'] = 'Learners can start the quiz from this time. Before it, they see when it opens.';
$string['quizopens'] = 'Opens: {$a}';
$string['quizopensat'] = 'This quiz opens on {$a}.';
$string['quizstandalone'] = 'Show on its own page';
$string['quizstandalone_help'] = 'The chapter shows a short card with a link, and the questions open on a page of their own. Useful for a longer quiz or a final assessment.';
$string['quizstandaloneinfo'] = 'Shown on its own page. Learners see a link to it in the chapter.';
$string['randomcategorymissing'] = 'Random question from a category that no longer exists';
$string['randomcount'] = 'Number of random questions';
$string['randomfromcategory'] = 'Random question from {$a->category} ({$a->count} questions)';
$string['randomfromcategorysub'] = 'Random question from {$a->category} and its subcategories ({$a->count} questions)';
$string['randomquestion'] = 'Random';
$string['randomsubcategories'] = 'Include questions from subcategories';
$string['removequestionx'] = 'Remove question {$a}';
$string['reports'] = 'Quiz reports';
$string['resetattempts'] = 'Delete all quiz attempts';
$string['reviewafter'] = 'After submitting';
$string['reviewafter_help'] = 'What learners see of a graded attempt once they have submitted it, until the quiz closes. If the quiz has no close date, this applies at all times.';
$string['reviewattempt'] = 'Review attempt';
$string['reviewattemptflag'] = 'Their answers';
$string['reviewclosed'] = 'After the quiz closes';
$string['reviewclosed_help'] = 'What learners see of a graded attempt after the quiz close date has passed. Only used if the quiz has a close date.';
$string['reviewcorrectness'] = 'Whether correct';
$string['reviewgeneralfeedback'] = 'General feedback';
$string['reviewhidden'] = 'Your answers are not shown after submitting.';
$string['reviewmarks'] = 'Marks';
$string['reviewoptions'] = 'Review options';
$string['reviewoptions_desc'] = 'What learners see of their graded attempts once submitted. Practice quizzes always show everything. Teachers always see everything in the quiz reports.';
$string['reviewoverallfeedback'] = 'Overall feedback';
$string['reviewrightanswer'] = 'Right answer';
$string['reviewspecificfeedback'] = 'Specific feedback and teacher comments';
$string['showallattempts'] = 'All learners and attempts';
$string['showchapterx'] = 'Show "{$a}"';
$string['showneedsgrading'] = 'Only attempts that need grading';
$string['shuffleanswers'] = 'Shuffle the choices within questions';
$string['shuffleanswers_help'] = 'If on, the choices in questions such as multiple choice are put in a different order for each attempt, if the question itself allows it.';
$string['shufflequestions'] = 'Shuffle the questions';
$string['shufflequestions_help'] = 'If on, the questions are put in a different order for each attempt.';
$string['startagain'] = 'Start again';
$string['startattempt'] = 'Start attempt';
$string['started'] = 'Started';
$string['startnewattempt'] = 'Start a new attempt';
$string['startpractice'] = 'Start';
$string['state'] = 'State';
$string['stateinprogress'] = 'In progress';
$string['statesubmitted'] = 'Submitted';
$string['subchapter'] = 'Subchapter';
$string['subchapter_help'] = 'A subchapter belongs to the chapter above it and is numbered under it, for example 2.1. The first chapter in a book cannot be a subchapter.';
$string['submitallandfinish'] = 'Submit all and finish';
$string['submitted'] = 'Submitted';
$string['tableofcontents'] = 'Table of contents';
$string['taskcloseoverdue'] = 'Submit quiz attempts whose time has run out';
$string['textcontent'] = 'Text';
$string['thisbookbank'] = 'This book\'s own questions';
$string['timeleft'] = 'Time left:';
$string['timelimit'] = 'Time limit';
$string['timelimit_help'] = 'How long a learner has for each graded attempt, from when they start it. When the time runs out, the attempt is submitted with the answers given so far, even if the learner has left the page. Practice quizzes have no time limit.';
$string['timelimitintro'] = 'You have {$a} once you start. The timer keeps running if you leave the page.';
$string['timelimitx'] = 'Time limit: {$a}';
$string['timing'] = 'Timing';
$string['yourgrade'] = 'Your grade: {$a->grade} out of {$a->max}';
