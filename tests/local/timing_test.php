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
 * Tests for quiz open and close dates and time limits.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\task\close_overdue_attempts::class)]
final class timing_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var int[] A true/false and a short-answer question. */
    protected array $questionids;

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /**
     * Creates a course with a book, two questions and a learner.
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
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $this->questionids = [
            $questiongenerator->create_question('truefalse', null, ['category' => $category->id])->id,
            $questiongenerator->create_question('shortanswer', null, ['category' => $category->id])->id,
        ];
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Adds a quiz with both questions to the chapter.
     *
     * @param array $settings Quiz settings.
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(array $settings = []): \stdClass {
        global $DB;
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item(
            ['chapterid' => $this->chapter->id, 'name' => 'Timed quiz', 'questionids' => $this->questionids] + $settings
        );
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
     * Returns the post data answering both questions, right or wrong.
     *
     * @param \stdClass $attempt The attempt.
     * @param bool $right True for right answers.
     * @return array
     */
    protected function answers(\stdClass $attempt, bool $right): array {
        return $this->attempts()->load_usage($attempt)->prepare_simulated_post_data([
            1 => ['answer' => $right ? 1 : 0],
            2 => ['answer' => $right ? 'frog' : 'newt'],
        ]);
    }

    /**
     * Moves an attempt's start and deadline into the past.
     *
     * @param \stdClass $attempt The attempt.
     * @param int $seconds How far back.
     * @return \stdClass The attempt as stored.
     */
    protected function age_attempt(\stdClass $attempt, int $seconds): \stdClass {
        global $DB;
        $DB->set_field(attempts::TABLE, 'timestart', $attempt->timestart - $seconds, ['id' => $attempt->id]);
        $DB->set_field(attempts::TABLE, 'timedue', $attempt->timedue - $seconds, ['id' => $attempt->id]);
        return $this->attempts()->get($attempt->id);
    }

    public function test_a_quiz_cannot_be_started_before_it_opens(): void {
        $quiz = $this->create_quiz(['timeopen' => time() + HOURSECS]);
        $this->assertSame('notopen', attempts::get_closed_reason($quiz, time()));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('quiznotopen', 'mod_interactivebook'));
        $this->attempts()->start($quiz->id, $this->student->id);
    }

    public function test_a_quiz_cannot_be_started_after_it_closes(): void {
        $quiz = $this->create_quiz(['timeclose' => time() - 1]);
        $this->assertSame('closed', attempts::get_closed_reason($quiz, time()));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('quizclosed', 'mod_interactivebook'));
        $this->attempts()->start($quiz->id, $this->student->id);
    }

    public function test_a_quiz_is_open_between_its_dates(): void {
        $quiz = $this->create_quiz(['timeopen' => time() - HOURSECS, 'timeclose' => time() + HOURSECS]);
        $this->assertNull(attempts::get_closed_reason($quiz, time()));
        $this->assertNotNull($this->attempts()->start($quiz->id, $this->student->id));
    }

    public function test_get_time_due(): void {
        $quiz = (object) ['timelimit' => 600, 'timeclose' => 0];
        $this->assertSame(1600, attempts::get_time_due($quiz, 1000, true));
        // Practice attempts have no time limit.
        $this->assertSame(0, attempts::get_time_due($quiz, 1000, false));

        $quiz->timeclose = 1300;
        $this->assertSame(1300, attempts::get_time_due($quiz, 1000, true));
        $this->assertSame(1300, attempts::get_time_due($quiz, 1000, false));
        $quiz->timeclose = 2000;
        $this->assertSame(1600, attempts::get_time_due($quiz, 1000, true));
    }

    public function test_a_graded_attempt_gets_a_deadline_from_its_time_limit(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'timelimit' => 1200]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $this->assertEquals($attempt->timestart + 1200, $attempt->timedue);
    }

    public function test_answers_within_the_grace_period_are_accepted(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'timelimit' => 600]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        // Due 30 seconds ago: still within the grace period.
        $attempt = $this->age_attempt($attempt, 630);

        $this->attempts()->submit($attempt, $this->answers($attempt, true));
        $this->assertEqualsWithDelta(1.0, $this->attempts()->get($attempt->id)->fraction, 0.00001);
    }

    public function test_answers_after_the_deadline_are_not_saved(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'timelimit' => 600]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $this->attempts()->process($attempt, $this->answers($attempt, false));
        $attempt = $this->age_attempt($this->attempts()->get($attempt->id), 600 + attempts::GRACE_PERIOD + 10);

        try {
            $this->attempts()->submit($attempt, $this->answers($attempt, true));
            $this->fail('An overdue attempt should not accept answers.');
        } catch (\moodle_exception $e) {
            $this->assertSame('attemptoverdue', $e->errorcode);
        }
        $attempt = $this->attempts()->get($attempt->id);
        $this->assertSame(attempts::FINISHED, $attempt->state);
        $this->assertEquals($attempt->timedue, $attempt->timefinish);
        // The wrong answers saved before the deadline are what count.
        $this->assertEqualsWithDelta(0.0, $attempt->fraction, 0.00001);
    }

    public function test_an_overdue_attempt_is_submitted_when_the_learner_returns(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'timelimit' => 600]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $this->attempts()->process($attempt, $this->answers($attempt, true));
        $this->age_attempt($this->attempts()->get($attempt->id), 3600);

        $this->assertNull($this->attempts()->get_current($quiz->id, $this->student->id));
        $attempt = $this->attempts()->get($attempt->id);
        $this->assertSame(attempts::FINISHED, $attempt->state);
        $this->assertEqualsWithDelta(1.0, $attempt->fraction, 0.00001);
    }

    public function test_the_task_submits_overdue_attempts_and_sets_the_grade(): void {
        global $DB;
        $quiz = $this->create_quiz(['graded' => 1, 'grade' => 10, 'timelimit' => 600]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $this->attempts()->process($attempt, $this->answers($attempt, true));
        $this->age_attempt($this->attempts()->get($attempt->id), 3600);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $current = $this->attempts()->start($quiz->id, $other->id);

        $this->expectOutputRegex('/Submitted 1 overdue quiz attempts/');
        (new \mod_interactivebook\task\close_overdue_attempts())->execute();

        $this->assertSame(attempts::FINISHED, $DB->get_field(attempts::TABLE, 'state', ['id' => $attempt->id]));
        $this->assertSame(attempts::IN_PROGRESS, $DB->get_field(attempts::TABLE, 'state', ['id' => $current->id]));
        $quiz = $DB->get_record(quizzes::TABLE, ['id' => $quiz->id]);
        $grades = grade_get_grades($this->course->id, 'mod', 'interactivebook', $this->book->id, $this->student->id);
        $this->assertEqualsWithDelta(10.0, $grades->items[$quiz->itemnumber]->grades[$this->student->id]->grade, 0.00001);
    }

    public function test_changing_the_close_date_moves_deadlines_in_progress(): void {
        global $DB;
        $quiz = $this->create_quiz(['graded' => 1, 'timelimit' => 3600]);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $close = time() + 600;

        (new quizzes($this->book, $this->context))->save($this->chapter->id, (object) [
            'name' => 'Timed quiz',
            'timeclose' => $close,
        ], (int) $quiz->itemid);

        $this->assertEquals($close, $DB->get_field(attempts::TABLE, 'timedue', ['id' => $attempt->id]));
    }

    public function test_a_quiz_must_close_after_it_opens(): void {
        $this->expectException(\moodle_exception::class);
        $this->create_quiz(['timeopen' => time() + 100, 'timeclose' => time()]);
    }

    public function test_describe_timing(): void {
        $quiz = (object) ['graded' => 1, 'timeopen' => 0, 'timeclose' => 0, 'timelimit' => 0];
        $this->assertSame([], quizzes::describe_timing($quiz));

        $quiz->timelimit = 1200;
        $quiz->timeclose = time();
        $lines = quizzes::describe_timing($quiz);
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('20 mins', $lines[1]);

        // Practice quizzes have no time limit.
        $quiz->graded = 0;
        $this->assertCount(1, quizzes::describe_timing($quiz));
    }
}
