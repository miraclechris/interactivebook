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
require_once($CFG->dirroot . '/mod/interactivebook/lib.php');

/**
 * Tests for graded quizzes: attempts, grades and gradebook items.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(grading::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_update_grades')]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_grade_item_update')]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_reset_userdata')]
final class grading_test extends \advanced_testcase {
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
     * Creates a course with a book and two questions, and an enrolled learner.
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
            $questiongenerator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'TF'])->id,
            $questiongenerator->create_question('shortanswer', null, ['category' => $category->id, 'name' => 'SA'])->id,
        ];

        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Adds a quiz with both questions to the chapter.
     *
     * @param array $settings Grading settings.
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(array $settings = []): \stdClass {
        global $DB;
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item(
            ['chapterid' => $this->chapter->id, 'name' => 'Test quiz', 'questionids' => $this->questionids] + $settings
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
     * Starts and submits an attempt, answering the true/false question and, optionally, the short-answer one right.
     *
     * @param \stdClass $quiz The quiz.
     * @param bool $bothright True to answer both questions right, false to get the second one wrong.
     * @return \stdClass The submitted attempt.
     */
    protected function submit_attempt(\stdClass $quiz, bool $bothright): \stdClass {
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $quba = $this->attempts()->load_usage($attempt);
        $this->attempts()->submit($attempt, $quba->prepare_simulated_post_data([
            1 => ['answer' => 1],
            2 => ['answer' => $bothright ? 'frog' : 'newt'],
        ]));
        return $this->attempts()->get($attempt->id);
    }

    /**
     * Returns the student's grade in a quiz's gradebook item.
     *
     * @param \stdClass $quiz The quiz.
     * @return float|null
     */
    protected function gradebook_grade(\stdClass $quiz): ?float {
        global $DB;
        $quiz = $DB->get_record(quizzes::TABLE, ['id' => $quiz->id]);
        $grades = grade_get_grades($this->course->id, 'mod', 'interactivebook', $this->book->id, $this->student->id);
        $grade = $grades->items[$quiz->itemnumber]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Grading methods and the grade each gives for results 0.5, 1 and 0.25, in that order.
     *
     * @return array
     */
    public static function method_provider(): array {
        return [
            'highest' => [grading::HIGHEST, 1.0],
            'average' => [grading::AVERAGE, 0.5833333],
            'first' => [grading::FIRST, 0.5],
            'last' => [grading::LAST, 0.25],
        ];
    }

    /**
     * Tests combining attempt results.
     *
     * @param int $method The grading method.
     * @param float $expected The combined result.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('method_provider')]
    public function test_combine(int $method, float $expected): void {
        $this->assertEqualsWithDelta($expected, grading::combine([0.5, 1.0, 0.25], $method), 0.00001);
        $this->assertNull(grading::combine([], $method));
    }

    public function test_a_practice_quiz_has_no_gradebook_item(): void {
        $quiz = $this->create_quiz();
        $this->assertEquals(0, $quiz->graded);
        $this->assertEquals(0, $quiz->itemnumber);
        $this->assertSame([], (new gradeitems($this->book))->get_all());

        $attempt = $this->submit_attempt($quiz, true);
        $this->assertNull($attempt->fraction);
    }

    public function test_submitting_a_graded_attempt_sets_the_grade(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'grade' => 20]);
        $this->assertGreaterThanOrEqual(gradeitems::FIRST_ITEMNUMBER, $quiz->itemnumber);
        $item = (new gradeitems($this->book))->get_all()[$quiz->itemnumber];
        $this->assertSame('Test quiz', $item->itemname);
        $this->assertEquals(20, $item->grademax);

        $attempt = $this->submit_attempt($quiz, false);

        $this->assertEquals(attempts::FINISHED, $attempt->state);
        $this->assertEqualsWithDelta(0.5, $attempt->fraction, 0.00001);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($quiz), 0.00001);
    }

    public function test_a_graded_quiz_can_use_deferred_feedback(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'behaviour' => 'deferredfeedback']);
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);
        $this->assertSame('deferredfeedback', $this->attempts()->load_usage($attempt)->get_preferred_behaviour());
    }

    public function test_a_graded_attempt_is_kept_until_submitted(): void {
        $quiz = $this->create_quiz(['graded' => 1]);
        $first = $this->attempts()->start($quiz->id, $this->student->id);
        $again = $this->attempts()->start($quiz->id, $this->student->id);

        $this->assertEquals($first->id, $again->id);
        $this->assertEquals(1, $this->attempts()->count_graded($quiz->id, $this->student->id));
        $this->assertNull($this->gradebook_grade($quiz));
    }

    public function test_the_attempt_limit_is_enforced(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'maxattempts' => 2]);
        $this->submit_attempt($quiz, false);
        $this->assertTrue($this->attempts()->has_attempts_left($quiz, $this->student->id));
        $this->submit_attempt($quiz, true);
        $this->assertFalse($this->attempts()->has_attempts_left($quiz, $this->student->id));

        $this->expectException(\moodle_exception::class);
        $this->attempts()->start($quiz->id, $this->student->id);
    }

    public function test_the_grading_method_combines_attempts(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'grademethod' => grading::FIRST]);
        $this->submit_attempt($quiz, false);
        $this->submit_attempt($quiz, true);
        $this->assertEqualsWithDelta(5.0, $this->gradebook_grade($quiz), 0.00001);

        // Changing the method in the settings works the grades out again.
        $manager = new quizzes($this->book, $this->context);
        $manager->save($this->chapter->id, (object) ['name' => 'Test quiz', 'grademethod' => grading::HIGHEST], $quiz->itemid);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($quiz), 0.00001);
    }

    public function test_changing_the_maximum_grade_rescales_grades(): void {
        $quiz = $this->create_quiz(['graded' => 1, 'grade' => 10]);
        $this->submit_attempt($quiz, false);

        $manager = new quizzes($this->book, $this->context);
        $manager->save($this->chapter->id, (object) ['name' => 'Renamed', 'grade' => 50], $quiz->itemid);

        $item = (new gradeitems($this->book))->get_all()[$quiz->itemnumber];
        $this->assertSame('Renamed', $item->itemname);
        $this->assertEquals(50, $item->grademax);
        $this->assertEqualsWithDelta(25.0, $this->gradebook_grade($quiz), 0.00001);
    }

    public function test_making_a_quiz_practice_removes_its_item_and_back_again_restores_grades(): void {
        global $DB;
        $quiz = $this->create_quiz(['graded' => 1]);
        $this->submit_attempt($quiz, true);
        $manager = new quizzes($this->book, $this->context);

        $manager->save($this->chapter->id, (object) ['name' => 'Test quiz', 'graded' => 0], $quiz->itemid);
        $this->assertEquals(0, $DB->get_field(quizzes::TABLE, 'itemnumber', ['id' => $quiz->id]));
        $this->assertSame([], (new gradeitems($this->book))->get_all());

        $manager->save($this->chapter->id, (object) ['name' => 'Test quiz', 'graded' => 1], $quiz->itemid);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($quiz), 0.00001);
    }

    public function test_practice_attempts_do_not_count_once_a_quiz_is_graded(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $this->submit_attempt($quiz, true);
        $inprogress = $this->attempts()->start($quiz->id, $this->student->id);

        $manager = new quizzes($this->book, $this->context);
        $manager->save($this->chapter->id, (object) ['name' => 'Test quiz', 'graded' => 1, 'maxattempts' => 1], $quiz->itemid);
        $quiz = $DB->get_record(quizzes::TABLE, ['id' => $quiz->id]);

        // The practice attempt in progress was closed, without a grade.
        $closed = $this->attempts()->get($inprogress->id);
        $this->assertEquals(attempts::FINISHED, $closed->state);
        $this->assertNull($closed->fraction);
        $this->assertNull($this->gradebook_grade($quiz));
        $this->assertEquals(0, $this->attempts()->count_graded($quiz->id, $this->student->id));
        $this->assertTrue($this->attempts()->has_attempts_left($quiz, $this->student->id));

        $this->submit_attempt($quiz, false);
        $this->assertEqualsWithDelta(5.0, $this->gradebook_grade($quiz), 0.00001);
        $this->assertFalse($this->attempts()->has_attempts_left($quiz, $this->student->id));
    }

    public function test_deleting_a_quiz_removes_its_item(): void {
        $quiz = $this->create_quiz(['graded' => 1]);
        $other = $this->create_quiz(['graded' => 1]);
        $this->assertCount(2, (new gradeitems($this->book))->get_all());

        (new items($this->book, $this->context))->delete((int) $quiz->itemid);

        $this->assertSame([(int) $other->itemnumber], array_keys((new gradeitems($this->book))->get_all()));
    }

    public function test_update_grades_works_grades_out_again(): void {
        global $DB;
        $quiz = $this->create_quiz(['graded' => 1]);
        $this->submit_attempt($quiz, true);
        // Lose the grade, as if the gradebook had been changed by hand.
        (new gradeitems($this->book))->set_grades((int) $quiz->itemnumber, [$this->student->id => null]);
        $this->assertNull($this->gradebook_grade($quiz));

        interactivebook_update_grades($DB->get_record('interactivebook', ['id' => $this->book->id]));

        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($quiz), 0.00001);
    }

    public function test_duplicating_the_book_keeps_grading(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $quiz = $this->create_quiz([
            'graded' => 1,
            'behaviour' => 'deferredfeedback',
            'grade' => 20,
            'maxattempts' => 3,
            'grademethod' => grading::LAST,
        ]);

        $newcm = duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($this->book->cmid));

        $newbook = $DB->get_record('interactivebook', ['id' => $newcm->instance]);
        $copies = (new grading($newbook, \context_module::instance($newcm->id)))->get_quizzes();
        $this->assertCount(1, $copies);
        $copy = reset($copies);
        foreach (['graded', 'behaviour', 'grade', 'maxattempts', 'grademethod', 'itemnumber'] as $field) {
            $this->assertEquals($quiz->$field, $copy->$field, $field);
        }
        $item = (new gradeitems($newbook))->get_all()[$copy->itemnumber];
        $this->assertEquals(20, $item->grademax);
    }

    public function test_course_reset_removes_grades(): void {
        $quiz = $this->create_quiz(['graded' => 1]);
        $this->submit_attempt($quiz, true);

        interactivebook_reset_userdata((object) ['courseid' => $this->course->id, 'reset_interactivebook_attempts' => 1]);

        $this->assertNull($this->gradebook_grade($quiz));
        $this->assertEquals(0, $this->attempts()->count_graded($quiz->id, $this->student->id));
        $this->assertArrayHasKey($quiz->itemnumber, (new gradeitems($this->book))->get_all());
    }
}
