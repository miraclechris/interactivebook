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
 * Tests for quiz overrides for learners and groups.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(overrides::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
final class overrides_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass A graded quiz with one question, open now, closing in a day, with 2 attempts and a 10 minute limit. */
    protected \stdClass $quiz;

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /** @var \stdClass Another learner. */
    protected \stdClass $other;

    /** @var \mod_interactivebook_generator The plugin generator. */
    protected \mod_interactivebook_generator $generator;

    /**
     * Creates a course with a book, a graded quiz and two learners.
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
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $qbank = $generator->create_module('qbank', ['course' => $this->course->id]);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        $item = $this->generator->create_quiz_item([
            'chapterid' => $chapter->id,
            'name' => 'Test',
            'questionids' => [$question->id],
            'graded' => 1,
            'maxattempts' => 2,
            'timelimit' => 600,
            'timeclose' => time() + DAYSECS,
        ]);
        $this->quiz = $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->other = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Returns the overrides manager.
     *
     * @return overrides
     */
    protected function overrides(): overrides {
        return new overrides($this->book, $this->context);
    }

    public function test_a_user_override_changes_only_that_user(): void {
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'timelimit' => 900]);

        $mine = $this->overrides()->apply($this->quiz, (int) $this->student->id);
        $this->assertTrue($mine->overridden);
        $this->assertEquals(900, $mine->timelimit);
        // Settings left empty keep the quiz's own value.
        $this->assertEquals(2, $mine->maxattempts);
        $this->assertEquals($this->quiz->timeclose, $mine->timeclose);

        $theirs = $this->overrides()->apply($this->quiz, (int) $this->other->id);
        $this->assertFalse($theirs->overridden);
        $this->assertEquals(600, $theirs->timelimit);
    }

    public function test_groups_give_the_most_generous_settings_and_users_come_first(): void {
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $this->student->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $this->student->id]);
        $close = time() + 2 * DAYSECS;
        $this->generator->create_override([
            'quizid' => $this->quiz->id, 'groupid' => $g1->id, 'timelimit' => 900, 'maxattempts' => 3, 'timeclose' => $close,
        ]);
        $this->generator->create_override([
            'quizid' => $this->quiz->id, 'groupid' => $g2->id, 'timelimit' => 1200, 'maxattempts' => 0,
        ]);

        $quiz = $this->overrides()->apply($this->quiz, (int) $this->student->id);
        $this->assertEquals(1200, $quiz->timelimit);
        // 0 is unlimited, the most generous.
        $this->assertEquals(0, $quiz->maxattempts);
        $this->assertEquals($close, $quiz->timeclose);

        // The learner's own override comes before their groups'.
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'maxattempts' => 1]);
        $quiz = $this->overrides()->apply($this->quiz, (int) $this->student->id);
        $this->assertEquals(1, $quiz->maxattempts);
        $this->assertEquals(1200, $quiz->timelimit);
    }

    public function test_combine_groups(): void {
        $values = overrides::combine_groups([
            (object) ['timeopen' => 200, 'timeclose' => 500, 'timelimit' => null, 'maxattempts' => 2],
            (object) ['timeopen' => 100, 'timeclose' => 0, 'timelimit' => 60, 'maxattempts' => 4],
        ]);
        $this->assertSame(['timeopen' => 100, 'timeclose' => 0, 'maxattempts' => 4, 'timelimit' => 60], $values);
    }

    public function test_an_override_lets_a_learner_start_a_closed_quiz(): void {
        global $DB;
        $DB->set_field(quizzes::TABLE, 'timeclose', time() - 10, ['id' => $this->quiz->id]);
        $this->generator->create_override([
            'quizid' => $this->quiz->id, 'userid' => $this->student->id, 'timeclose' => time() + HOURSECS,
        ]);
        $attempts = new attempts($this->book, $this->context);
        $attempt = $attempts->start($this->quiz->id, $this->student->id);
        $this->assertNotNull($attempt);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('quizclosed', 'mod_interactivebook'));
        $attempts->start($this->quiz->id, $this->other->id);
    }

    public function test_an_override_gives_more_time_and_attempts(): void {
        $this->generator->create_override([
            'quizid' => $this->quiz->id, 'userid' => $this->student->id, 'timelimit' => 1800, 'maxattempts' => 3,
        ]);
        $attempts = new attempts($this->book, $this->context);
        for ($i = 1; $i <= 3; $i++) {
            $attempt = $attempts->start($this->quiz->id, $this->student->id);
            $this->assertEquals($attempt->timestart + 1800, $attempt->timedue);
            $attempts->finish($attempt);
        }
        $this->expectException(\moodle_exception::class);
        $attempts->start($this->quiz->id, $this->student->id);
    }

    public function test_saving_an_override_moves_deadlines_in_progress(): void {
        global $DB;
        $attempt = (new attempts($this->book, $this->context))->start($this->quiz->id, $this->student->id);
        $this->assertEquals($attempt->timestart + 600, $attempt->timedue);

        $override = $this->generator->create_override([
            'quizid' => $this->quiz->id, 'userid' => $this->student->id, 'timelimit' => 1200,
        ]);
        $this->assertEquals($attempt->timestart + 1200, $DB->get_field(attempts::TABLE, 'timedue', ['id' => $attempt->id]));

        $this->overrides()->delete((int) $this->quiz->id, (int) $override->id);
        $this->assertEquals($attempt->timestart + 600, $DB->get_field(attempts::TABLE, 'timedue', ['id' => $attempt->id]));
    }

    public function test_an_override_must_change_something(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('overridenothing', 'mod_interactivebook'));
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id]);
    }

    public function test_only_learners_and_course_groups_can_have_overrides(): void {
        $outsider = $this->getDataGenerator()->create_user();
        try {
            $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $outsider->id, 'maxattempts' => 5]);
            $this->fail('A user outside the course should be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('overridenotlearner', $e->errorcode);
        }
        $othercourse = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $othercourse->id]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('overridenotgroup', 'mod_interactivebook'));
        $this->generator->create_override(['quizid' => $this->quiz->id, 'groupid' => $group->id, 'maxattempts' => 5]);
    }

    public function test_one_override_per_user(): void {
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'maxattempts' => 3]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('overrideexists', 'mod_interactivebook'));
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'maxattempts' => 4]);
    }

    public function test_an_override_cannot_close_before_it_opens(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorclosebeforeopen', 'mod_interactivebook'));
        $this->generator->create_override([
            'quizid' => $this->quiz->id, 'userid' => $this->student->id, 'timeopen' => $this->quiz->timeclose + 10,
        ]);
    }

    public function test_overrides_of_another_book_cannot_be_reached(): void {
        $override = $this->generator->create_override([
            'quizid' => $this->quiz->id, 'userid' => $this->student->id, 'maxattempts' => 3,
        ]);
        $otherbook = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $manager = new overrides($otherbook, \context_module::instance($otherbook->cmid));
        $this->expectException(\dml_missing_record_exception::class);
        $manager->delete((int) $this->quiz->id, (int) $override->id);
    }

    public function test_overrides_are_deleted_with_the_quiz_and_for_privacy(): void {
        global $DB;
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->generator->create_override(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'maxattempts' => 3]);
        $this->generator->create_override(['quizid' => $this->quiz->id, 'groupid' => $group->id, 'maxattempts' => 3]);

        $this->overrides()->delete_for_user((int) $this->student->id);
        $this->assertSame(1, $DB->count_records(overrides::TABLE, ['quizid' => $this->quiz->id]));

        (new quizzes($this->book, $this->context))->delete_for_item((int) $this->quiz->itemid);
        $this->assertSame(0, $DB->count_records(overrides::TABLE, ['quizid' => $this->quiz->id]));
    }
}
