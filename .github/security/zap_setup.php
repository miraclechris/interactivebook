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
 * Builds a small course for the ZAP security scan and prints the ids the scan plan needs.
 *
 * CI only: run it against a throwaway site, never a real one. It creates a teacher and a
 * learner, a question bank with two questions, and a book whose chapter holds text, a
 * practice quiz, a graded quiz on its own page and a link to another activity.
 *
 * Usage: php zap_setup.php /path/to/moodle/config.php
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require($argv[1]);
// The question generator needs PHPUnit's classes, which a test site's Composer install has.
require_once($CFG->dirroot . '/vendor/autoload.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

\core\session\manager::set_user(get_admin());

$generator = new testing_data_generator();
$course = $generator->create_course(['fullname' => 'Security scan', 'shortname' => 'ZAP']);
$teacher = $generator->create_user(['username' => 'zapteacher', 'password' => 'Zap-teacher-1']);
$student = $generator->create_user(['username' => 'zapstudent', 'password' => 'Zap-student-1']);
$generator->enrol_user($teacher->id, $course->id, 'editingteacher');
$generator->enrol_user($student->id, $course->id, 'student');

$qbank = $generator->create_module('qbank', ['course' => $course->id]);
$questiongenerator = $generator->get_plugin_generator('core_question');
$category = $questiongenerator->create_question_category(['contextid' => context_module::instance($qbank->cmid)->id]);
$tf = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
$sa = $questiongenerator->create_question('shortanswer', null, ['category' => $category->id]);
$essay = $questiongenerator->create_question('essay', 'plain', ['category' => $category->id]);

$page = $generator->create_module('page', ['course' => $course->id]);
$book = $generator->create_module('interactivebook', ['course' => $course->id]);
$bookgenerator = $generator->get_plugin_generator('mod_interactivebook');
$chapter = $bookgenerator->create_chapter(['bookid' => $book->id, 'title' => 'Cells']);
$bookgenerator->create_chapter(['bookid' => $book->id, 'title' => 'Organs']);
$bookgenerator->create_text_item(['chapterid' => $chapter->id, 'content' => '<p>Cells are small.</p>']);
$practice = $bookgenerator->create_quiz_item([
    'chapterid' => $chapter->id,
    'name' => 'Practice',
    'questionids' => [$tf->id, $sa->id],
]);
$graded = $bookgenerator->create_quiz_item([
    'chapterid' => $chapter->id,
    'name' => 'Graded',
    'questionids' => [$tf->id, $sa->id, $essay->id],
    'graded' => 1,
    'behaviour' => 'deferredfeedback',
    'standalone' => 1,
]);
$bookgenerator->create_link_item(['chapterid' => $chapter->id, 'linkcmid' => $page->cmid]);

// A submitted attempt with an essay waiting to be marked, for the report, review and marking pages.
$bookrecord = $DB->get_record('interactivebook', ['id' => $book->id]);
$bookcontext = context_module::instance($book->cmid);
$quiz = (new \mod_interactivebook\local\quizzes($bookrecord, $bookcontext))->get_for_item($graded->id);
$attempts = new \mod_interactivebook\local\attempts($bookrecord, $bookcontext);
$attempt = $attempts->start($quiz->id, $student->id);
$quba = $attempts->load_usage($attempt);
$attempts->submit($attempt, $quba->prepare_simulated_post_data([
    1 => ['answer' => 1],
    2 => ['answer' => 'frog'],
    3 => ['answer' => 'Cells are the units of life.', 'answerformat' => FORMAT_PLAIN],
]));

// Lines for $GITHUB_ENV.
echo "ZAP_COURSE={$course->id}\n";
echo "ZAP_CMID={$book->cmid}\n";
echo "ZAP_CHAPTER={$chapter->id}\n";
echo "ZAP_QUIZITEM={$practice->id}\n";
echo "ZAP_GRADEDITEM={$graded->id}\n";
echo "ZAP_QUIZ={$quiz->id}\n";
echo "ZAP_ATTEMPT={$attempt->id}\n";
