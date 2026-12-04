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
 * Tests for the password of graded quizzes.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(quiz_password::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(overrides::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\output\practice_quiz::class)]
final class quiz_password_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var \stdClass A graded quiz with the password "secret". */
    protected \stdClass $quiz;

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /** @var \mod_interactivebook_generator The plugin generator. */
    protected \mod_interactivebook_generator $generator;

    /**
     * Creates a course with a book, a graded quiz with a password and a learner.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->generator = $generator->get_plugin_generator('mod_interactivebook');
        $this->course = $generator->create_course();
        $this->book = $generator->create_module('interactivebook', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $this->chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $item = $this->generator->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'name' => 'Test',
            'graded' => 1,
            'password' => 'secret',
        ]);
        $this->quiz = $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Returns the quiz as it applies to a user.
     *
     * @param int $userid The user.
     * @return \stdClass
     */
    protected function for_user(int $userid): \stdClass {
        return (new overrides($this->book, $this->context))->apply($this->quiz, $userid);
    }

    public function test_the_password_is_saved_and_checked(): void {
        $this->assertSame('secret', $this->quiz->password);
        $quiz = $this->for_user((int) $this->student->id);
        $this->assertTrue(quiz_password::is_required($quiz));
        $this->assertTrue(quiz_password::check($quiz, 'secret'));
        $this->assertFalse(quiz_password::check($quiz, 'Secret'));
        $this->assertFalse(quiz_password::check($quiz, ''));
        $this->assertFalse(quiz_password::check($quiz, 'secret '));
    }

    public function test_a_quiz_without_a_password_needs_none(): void {
        $quiz = clone $this->quiz;
        $quiz->password = '';
        $this->assertFalse(quiz_password::is_required($quiz));
        $this->assertTrue(quiz_password::check($quiz, ''));
        $this->assertTrue(quiz_password::check($quiz, 'anything'));
    }

    public function test_practice_quizzes_never_need_a_password(): void {
        global $DB;
        $item = $this->generator->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'name' => 'Practice',
            'graded' => 0,
            'password' => 'kept',
        ]);
        $quiz = $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
        // The password is kept in case the quiz is graded again, but not asked for.
        $this->assertSame('kept', $quiz->password);
        $this->assertFalse(quiz_password::is_required($quiz));
        $this->assertTrue(quiz_password::check($quiz, ''));
    }

    public function test_a_password_that_is_too_long_is_refused(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorpasswordlength', 'mod_interactivebook'));
        $this->generator->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'graded' => 1,
            'password' => str_repeat('x', quiz_password::MAXLENGTH + 1),
        ]);
    }

    public function test_a_user_override_password_replaces_the_quiz_password(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'password' => 'mine']);

        $quiz = $this->for_user((int) $this->student->id);
        $this->assertTrue($quiz->overridden);
        $this->assertTrue(quiz_password::check($quiz, 'mine'));
        $this->assertFalse(quiz_password::check($quiz, 'secret'));

        $quiz = $this->for_user((int) $other->id);
        $this->assertTrue(quiz_password::check($quiz, 'secret'));
        $this->assertFalse(quiz_password::check($quiz, 'mine'));
    }

    public function test_each_group_password_is_accepted_and_users_come_first(): void {
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $this->student->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $this->student->id]);
        $this->generator->create_override(['quizid' => $this->quiz->id, 'groupid' => $g1->id, 'password' => 'one']);
        $this->generator->create_override(['quizid' => $this->quiz->id, 'groupid' => $g2->id, 'password' => 'two']);

        $quiz = $this->for_user((int) $this->student->id);
        $this->assertTrue(quiz_password::check($quiz, 'one'));
        $this->assertTrue(quiz_password::check($quiz, 'two'));
        $this->assertFalse(quiz_password::check($quiz, 'secret'));

        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'password' => 'mine']);
        $quiz = $this->for_user((int) $this->student->id);
        $this->assertSame(['mine'], quiz_password::get_accepted($quiz));
    }

    public function test_an_override_without_a_password_keeps_the_quiz_password(): void {
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'maxattempts' => 3]);
        $override = (new overrides($this->book, $this->context))->get_all((int) $this->quiz->id)[0];
        $this->assertNull($override->password);
        $this->assertSame(['secret'], quiz_password::get_accepted($this->for_user((int) $this->student->id)));
    }

    public function test_a_password_alone_is_an_override(): void {
        $override = $this->generator->create_override([
            'quizid' => $this->quiz->id,
            'userid' => $this->student->id,
            'password' => 'mine',
        ]);
        $this->assertSame('mine', $override->password);
        $this->assertNull($override->maxattempts);
    }

    public function test_combine_group_passwords(): void {
        $this->assertSame(['a', 'b'], overrides::combine_group_passwords([
            (object) ['password' => 'a'],
            (object) ['password' => null],
            (object) ['password' => 'b'],
            (object) ['password' => 'a'],
            (object) ['password' => ''],
        ]));
    }

    public function test_attempts_are_unlocked_for_the_session_only(): void {
        $quiz = $this->for_user((int) $this->student->id);
        $this->assertFalse(quiz_password::can_continue($quiz, 42));
        quiz_password::unlock(42);
        $this->assertTrue(quiz_password::is_unlocked(42));
        $this->assertTrue(quiz_password::can_continue($quiz, 42));
        $this->assertFalse(quiz_password::can_continue($quiz, 43));
        quiz_password::lock(42);
        $this->assertFalse(quiz_password::can_continue($quiz, 42));

        // Without a password, any attempt can continue.
        $quiz->passwords = [];
        $this->assertTrue(quiz_password::can_continue($quiz, 43));
    }

    public function test_a_locked_attempt_shows_no_questions(): void {
        global $PAGE;
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id]);
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        (new quizzes($this->book, $this->context))->add_question((int) $this->quiz->id, (int) $question->id);

        $this->setUser($this->student);
        $item = (new items($this->book, $this->context))->get((int) $this->quiz->itemid);
        $output = $PAGE->get_renderer('core');
        $render = fn() => (new \mod_interactivebook\output\practice_quiz(
            $this->book,
            $this->context,
            $item,
            $this->quiz,
            (int) $this->student->id
        ))->export_for_template($output);

        $data = $render();
        $this->assertTrue($data['start']['passwordrequired']);

        $attempt = (new attempts($this->book, $this->context))->start((int) $this->quiz->id, (int) $this->student->id);
        $data = $render();
        $this->assertEquals($attempt->id, $data['locked']['attemptid']);
        $this->assertArrayNotHasKey('attempt', $data);

        quiz_password::unlock((int) $attempt->id);
        $data = $render();
        $this->assertArrayNotHasKey('locked', $data);
        $this->assertNotEmpty($data['attempt']['questions']);
    }
}
