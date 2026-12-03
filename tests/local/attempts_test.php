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

/**
 * Tests for learners' practice attempts at book quizzes.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_reset_userdata')]
final class attempts_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass A quiz with a true/false and a short-answer question. */
    protected \stdClass $quiz;

    /** @var \stdClass A third question, not in the quiz. */
    protected \stdClass $spare;

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /**
     * Creates a course with a book holding a two-question quiz, and an enrolled learner.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->book = $generator->create_module('interactivebook', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $bookgenerator = $generator->get_plugin_generator('mod_interactivebook');
        $chapter = $bookgenerator->create_chapter(['bookid' => $this->book->id]);

        $qbank = $generator->create_module('qbank', ['course' => $this->course->id]);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $tf = $questiongenerator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'TF']);
        $sa = $questiongenerator->create_question('shortanswer', null, ['category' => $category->id, 'name' => 'SA']);
        $this->spare = $questiongenerator->create_question('numerical', null, ['category' => $category->id, 'name' => 'Num']);

        $item = $bookgenerator->create_quiz_item(['chapterid' => $chapter->id, 'questionids' => [$tf->id, $sa->id]]);
        $this->quiz = $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);

        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Returns a manager for the test book.
     *
     * @return attempts
     */
    protected function manager(): attempts {
        return new attempts($this->book, $this->context);
    }

    public function test_start_creates_an_attempt_with_the_quiz_questions(): void {
        $attempt = $this->manager()->start($this->quiz->id, $this->student->id);

        $this->assertEquals(1, $attempt->attempt);
        $this->assertEquals(attempts::IN_PROGRESS, $attempt->state);
        $this->assertEquals($attempt->id, $this->manager()->get_current($this->quiz->id, $this->student->id)->id);

        $quba = $this->manager()->load_usage($attempt);
        $this->assertSame([1, 2], $quba->get_slots());
        $this->assertSame('TF', $quba->get_question(1, false)->name);
        $this->assertSame('SA', $quba->get_question(2, false)->name);
        $this->assertSame('interactive', $quba->get_preferred_behaviour());
        $this->assertSame('mod_interactivebook', $quba->get_owning_component());
        $this->assertTrue($this->manager()->is_up_to_date($attempt, $quba));
        $this->assertNull($this->manager()->get_score($quba));
    }

    public function test_checking_answers_marks_them_and_gives_a_score(): void {
        $attempt = $this->manager()->start($this->quiz->id, $this->student->id);
        $quba = $this->manager()->load_usage($attempt);

        $this->manager()->process($attempt, $quba->prepare_simulated_post_data([1 => ['answer' => 1, '-submit' => 1]]));
        $quba = $this->manager()->load_usage($attempt);
        $this->assertEquals(\question_state::$gradedright, $quba->get_question_state(1));
        $this->assertNull($this->manager()->get_score($quba), 'There is no score until every question is marked.');

        $this->manager()->process($attempt, $quba->prepare_simulated_post_data([2 => ['answer' => 'frog', '-submit' => 1]]));
        $quba = $this->manager()->load_usage($attempt);
        $this->assertEquals(\question_state::$gradedright, $quba->get_question_state(2));
        $this->assertEquals([2.0, 2.0], $this->manager()->get_score($quba));
    }

    public function test_starting_again_finishes_the_old_attempt(): void {
        global $DB;
        $first = $this->manager()->start($this->quiz->id, $this->student->id);
        $second = $this->manager()->start($this->quiz->id, $this->student->id);

        $this->assertEquals(2, $second->attempt);
        $first = $DB->get_record(attempts::TABLE, ['id' => $first->id]);
        $this->assertEquals(attempts::FINISHED, $first->state);
        $this->assertGreaterThan(0, $first->timefinish);
        $this->assertEquals($second->id, $this->manager()->get_current($this->quiz->id, $this->student->id)->id);
        $this->assertEquals(\question_state::$gaveup, $this->manager()->load_usage($first)->get_question_state(1));
    }

    public function test_a_finished_attempt_cannot_take_answers(): void {
        $first = $this->manager()->start($this->quiz->id, $this->student->id);
        $this->manager()->start($this->quiz->id, $this->student->id);

        $this->expectException(\moodle_exception::class);
        $this->manager()->process($this->manager()->get($first->id), []);
    }

    public function test_an_attempt_is_out_of_date_when_the_quiz_changes(): void {
        $attempt = $this->manager()->start($this->quiz->id, $this->student->id);
        (new quizzes($this->book, $this->context))->add_question($this->quiz->id, $this->spare->id);

        $this->assertFalse($this->manager()->is_up_to_date($attempt, $this->manager()->load_usage($attempt)));
        $this->assertCount(3, $this->manager()->load_usage($this->manager()->start($this->quiz->id, $this->student->id))
            ->get_slots());
    }

    public function test_a_quiz_without_questions_cannot_be_started(): void {
        $quizzes = new quizzes($this->book, $this->context);
        foreach ($quizzes->get_slots($this->quiz->id) as $slot) {
            $quizzes->remove_slot($this->quiz->id, $slot->id);
        }
        $this->assertNull($this->manager()->start($this->quiz->id, $this->student->id));
    }

    public function test_deleting_removes_attempts_and_answers(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $mine = $this->manager()->start($this->quiz->id, $this->student->id);
        $theirs = $this->manager()->start($this->quiz->id, $other->id);

        $this->manager()->delete_for_user($this->student->id);
        $this->assertFalse($DB->record_exists(attempts::TABLE, ['id' => $mine->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $mine->uniqueid]));
        $this->assertTrue($DB->record_exists(attempts::TABLE, ['id' => $theirs->id]));

        // Deleting the quiz item deletes the rest.
        $items = new items($this->book, $this->context);
        $items->delete($this->quiz->itemid);
        $this->assertFalse($DB->record_exists(attempts::TABLE, ['id' => $theirs->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $theirs->uniqueid]));
    }

    public function test_deleting_the_book_removes_attempts(): void {
        global $DB;
        $attempt = $this->manager()->start($this->quiz->id, $this->student->id);
        course_delete_module($this->book->cmid);
        $this->assertFalse($DB->record_exists(attempts::TABLE, ['id' => $attempt->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $attempt->uniqueid]));
    }

    public function test_course_reset_removes_attempts(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/interactivebook/lib.php');
        $attempt = $this->manager()->start($this->quiz->id, $this->student->id);

        $status = interactivebook_reset_userdata((object) ['courseid' => $this->course->id, 'reset_interactivebook_attempts' => 0]);
        $this->assertSame([], $status);
        $this->assertTrue($DB->record_exists(attempts::TABLE, ['id' => $attempt->id]));

        interactivebook_reset_userdata((object) ['courseid' => $this->course->id, 'reset_interactivebook_attempts' => 1]);
        $this->assertFalse($DB->record_exists(attempts::TABLE, ['id' => $attempt->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $attempt->uniqueid]));
    }

    public function test_attempts_in_another_book_are_rejected(): void {
        $otherbook = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $attempt = $this->manager()->start($this->quiz->id, $this->student->id);

        $this->expectException(\dml_missing_record_exception::class);
        (new attempts($otherbook, \context_module::instance($otherbook->cmid)))->get($attempt->id);
    }
}
