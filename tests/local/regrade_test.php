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

namespace mod_interactivebook\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for regrading graded quiz attempts.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(regrade::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\event\attempt_regraded::class)]
final class regrade_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var \stdClass The question category. */
    protected \stdClass $category;

    /** @var \stdClass[] Two true/false questions, whose right answer is True. */
    protected array $questions = [];

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /** @var \stdClass Another learner. */
    protected \stdClass $other;

    /**
     * Creates a course with a book, two true/false questions and two learners.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->book = $generator->create_module('interactivebook', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $this->chapter = $generator->get_plugin_generator('mod_interactivebook')->create_chapter(['bookid' => $this->book->id]);
        $qbank = $generator->create_module('qbank', ['course' => $this->course->id]);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $this->category = $questiongenerator->create_question_category(
            ['contextid' => \context_module::instance($qbank->cmid)->id]
        );
        for ($i = 1; $i <= 2; $i++) {
            $this->questions[] = $questiongenerator->create_question('truefalse', null, ['category' => $this->category->id]);
        }
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->other = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Adds a quiz to the chapter.
     *
     * @param array $settings Quiz settings.
     * @param \stdClass[]|null $questions The questions, or null for both true/false questions.
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(array $settings = [], ?array $questions = null): \stdClass {
        global $DB;
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item($settings + [
            'chapterid' => $this->chapter->id,
            'name' => 'Quiz',
            'questionids' => array_column($questions ?? $this->questions, 'id'),
            'graded' => 1,
            'grade' => 10,
            'behaviour' => 'deferredfeedback',
        ]);
        return $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
    }

    /**
     * Returns a manager for the test book's attempts.
     *
     * @return attempts
     */
    protected function attempts(): attempts {
        return new attempts($this->book, $this->context);
    }

    /**
     * Returns a regrader for the test book.
     *
     * @return regrade
     */
    protected function regrade(): regrade {
        return new regrade($this->book, $this->context);
    }

    /**
     * Starts an attempt, answers True to every question, and submits it unless asked not to.
     *
     * @param \stdClass $quiz The quiz.
     * @param \stdClass $user The learner.
     * @param bool $submit False to leave the attempt in progress.
     * @return \stdClass The attempt.
     */
    protected function answer_true(\stdClass $quiz, \stdClass $user, bool $submit = true): \stdClass {
        $attempt = $this->attempts()->start($quiz->id, $user->id);
        $quba = $this->attempts()->load_usage($attempt);
        $post = $quba->prepare_simulated_post_data([1 => ['answer' => 1], 2 => ['answer' => 1]]);
        if ($submit) {
            $this->attempts()->submit($attempt, $post);
        } else {
            $this->attempts()->process($attempt, $post);
        }
        return $this->attempts()->get($attempt->id);
    }

    /**
     * Saves a new version of the first question whose right answer is False.
     *
     * @return \stdClass The new version.
     */
    protected function fix_first_question(): \stdClass {
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        return $questiongenerator->update_question($this->questions[0], null, ['correctanswer' => '0']);
    }

    /**
     * Returns a learner's grade in a quiz's gradebook item.
     *
     * @param \stdClass $quiz The quiz.
     * @param \stdClass $user The learner.
     * @return float|null
     */
    protected function gradebook_grade(\stdClass $quiz, \stdClass $user): ?float {
        global $DB;
        $quiz = $DB->get_record(quizzes::TABLE, ['id' => $quiz->id]);
        $grades = grade_get_grades($this->course->id, 'mod', 'interactivebook', $this->book->id, $user->id);
        $grade = $grades->items[$quiz->itemnumber]->grades[$user->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    public function test_a_dry_run_reports_changes_without_saving(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->answer_true($quiz, $this->student);
        $this->assertEqualsWithDelta(1.0, (float) $attempt->fraction, 1e-7);
        $this->fix_first_question();

        $sink = $this->redirectEvents();
        $results = $this->regrade()->regrade_quiz($quiz, [$this->student->id], true);
        $this->assertCount(0, $sink->get_events());

        $this->assertCount(1, $results);
        $this->assertEqualsWithDelta(1.0, $results[0]->oldfraction, 1e-7);
        $this->assertEqualsWithDelta(0.5, $results[0]->newfraction, 1e-7);
        $this->assertSame([1], array_keys($results[0]->changes));
        $this->assertEqualsWithDelta(1.0, $results[0]->changes[1]->oldmark, 1e-7);
        $this->assertEqualsWithDelta(0.0, $results[0]->changes[1]->newmark, 1e-7);
        $this->assertSame([], $results[0]->errors);

        // Nothing was saved.
        $this->assertEqualsWithDelta(1.0, (float) $this->attempts()->get($attempt->id)->fraction, 1e-7);
        $quba = $this->attempts()->load_usage($attempt);
        $this->assertEquals($this->questions[0]->id, $quba->get_question(1, false)->id);
        $this->assertEqualsWithDelta(1.0, (float) $quba->get_question_mark(1), 1e-7);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($quiz, $this->student), 1e-7);
    }

    public function test_regrading_uses_the_latest_version_and_updates_the_grade(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->answer_true($quiz, $this->student);
        $fixed = $this->fix_first_question();

        $sink = $this->redirectEvents();
        $results = $this->regrade()->regrade_quiz($quiz, [$this->student->id], false);
        $events = $sink->get_events();

        $this->assertCount(1, $results);
        $this->assertCount(1, $results[0]->changes);
        $this->assertEqualsWithDelta(0.5, (float) $this->attempts()->get($attempt->id)->fraction, 1e-7);
        $quba = $this->attempts()->load_usage($attempt);
        $this->assertEquals($fixed->id, $quba->get_question(1, false)->id);
        $this->assertEqualsWithDelta(0.0, (float) $quba->get_question_mark(1), 1e-7);
        $this->assertEqualsWithDelta(5.0, $this->gradebook_grade($quiz, $this->student), 1e-7);

        $regraded = array_values(array_filter($events, fn($e) => $e instanceof \mod_interactivebook\event\attempt_regraded));
        $this->assertCount(1, $regraded);
        $this->assertEquals($attempt->id, $regraded[0]->objectid);
        $this->assertEquals($this->student->id, $regraded[0]->relateduserid);
        $this->assertEquals($quiz->id, $regraded[0]->other['quizid']);

        // Regrading again changes nothing.
        $results = $this->regrade()->regrade_quiz($quiz, [$this->student->id], false);
        $this->assertSame([], $results[0]->changes);
        $this->assertEqualsWithDelta(0.5, (float) $this->attempts()->get($attempt->id)->fraction, 1e-7);
    }

    public function test_only_the_given_learners_are_regraded(): void {
        $quiz = $this->create_quiz();
        $this->answer_true($quiz, $this->student);
        $otherattempt = $this->answer_true($quiz, $this->other);
        $this->fix_first_question();

        $results = $this->regrade()->regrade_quiz($quiz, [$this->student->id], false);
        $this->assertCount(1, $results);
        $this->assertEquals($this->student->id, $results[0]->attempt->userid);
        $this->assertEqualsWithDelta(1.0, (float) $this->attempts()->get($otherattempt->id)->fraction, 1e-7);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($quiz, $this->other), 1e-7);

        $this->assertSame([], $this->regrade()->regrade_quiz($quiz, [], false));
    }

    public function test_practice_attempts_are_left_alone(): void {
        $quiz = $this->create_quiz(['graded' => 0, 'behaviour' => 'interactive']);
        $attempt = $this->answer_true($quiz, $this->student, false);
        $this->fix_first_question();

        $this->assertSame([], $this->regrade()->regrade_quiz($quiz, [$this->student->id], false));
        $this->assertEquals($this->questions[0]->id, $this->attempts()->load_usage($attempt)->get_question(1, false)->id);
        $this->expectException(\coding_exception::class);
        $this->regrade()->regrade_attempt($quiz, $attempt, true);
    }

    public function test_an_attempt_in_progress_moves_to_the_fixed_question(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->answer_true($quiz, $this->student, false);
        $fixed = $this->fix_first_question();

        $results = $this->regrade()->regrade_quiz($quiz, [$this->student->id], false);
        $this->assertCount(1, $results);
        $this->assertNull($results[0]->newfraction);

        $attempt = $this->attempts()->get($attempt->id);
        $this->assertSame(attempts::IN_PROGRESS, $attempt->state);
        $this->assertNull($attempt->fraction);
        $quba = $this->attempts()->load_usage($attempt);
        $this->assertEquals($fixed->id, $quba->get_question(1, false)->id);
        $this->assertTrue($this->attempts()->is_up_to_date($attempt, $quba));

        // The learner's answer was kept, and is marked against the fixed question on submitting.
        $this->attempts()->submit($attempt, []);
        $this->assertEqualsWithDelta(0.5, (float) $this->attempts()->get($attempt->id)->fraction, 1e-7);
    }

    public function test_a_version_that_cannot_take_the_old_answers_is_reported(): void {
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $question = $questiongenerator->create_question('multichoice', 'one_of_four', ['category' => $this->category->id]);
        $quiz = $this->create_quiz([], [$question]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $this->attempts()->submit($attempt, []);

        // A fifth choice means the old order of choices no longer fits.
        $answers = [];
        foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $text) {
            $answers[] = ['text' => $text, 'format' => FORMAT_PLAIN];
        }
        $questiongenerator->update_question($question, 'one_of_four', ['answer' => $answers]);

        $results = $this->regrade()->regrade_quiz($quiz, [$this->student->id], false);
        $this->assertSame([1], array_keys($results[0]->errors));
        $this->assertEquals($question->id, $this->attempts()->load_usage($attempt)->get_question(1, false)->id);
    }

    public function test_a_quiz_from_another_book_is_refused(): void {
        $quiz = $this->create_quiz();
        $this->answer_true($quiz, $this->student);
        $otherbook = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $regrade = new regrade($otherbook, \context_module::instance($otherbook->cmid));
        $this->expectException(\dml_missing_record_exception::class);
        $regrade->regrade_quiz($quiz, [$this->student->id], false);
    }
}
