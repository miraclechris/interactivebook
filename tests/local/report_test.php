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
 * Tests for the quiz report and for teachers marking questions by hand.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
final class report_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var int[] A true/false question and an essay. */
    protected array $questionids;

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /** @var \stdClass A teacher. */
    protected \stdClass $teacher;

    /**
     * Creates a course with a book, a true/false question and an essay, a learner and a teacher.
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
            $questiongenerator->create_question('essay', 'plain', ['category' => $category->id, 'name' => 'Essay'])->id,
        ];

        $this->student = $generator->create_and_enrol($this->course, 'student', ['lastname' => 'Learner']);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher', ['lastname' => 'Teacher']);
    }

    /**
     * Adds a graded quiz with both questions to the chapter.
     *
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(): \stdClass {
        global $DB;
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'name' => 'Essay quiz',
            'questionids' => $this->questionids,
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
     * Returns a report for the test book.
     *
     * @return report
     */
    protected function report(): report {
        [, $cm] = get_course_and_cm_from_cmid($this->book->cmid, 'interactivebook');
        return new report($this->book, $this->context, $cm);
    }

    /**
     * Starts and submits an attempt with the true/false question right and an essay written.
     *
     * @param \stdClass $quiz The quiz.
     * @param \stdClass $user The learner.
     * @return \stdClass The submitted attempt.
     */
    protected function submit_attempt(\stdClass $quiz, \stdClass $user): \stdClass {
        $attempt = $this->attempts()->start($quiz->id, $user->id);
        $quba = $this->attempts()->load_usage($attempt);
        $this->attempts()->submit($attempt, $quba->prepare_simulated_post_data([
            1 => ['answer' => 1],
            2 => ['answer' => 'Frogs are amphibians.', 'answerformat' => FORMAT_PLAIN],
        ]));
        return $this->attempts()->get($attempt->id);
    }

    /**
     * Returns the post data of a teacher's comment and mark on a question.
     *
     * @param \stdClass $attempt The attempt.
     * @param int $slot The question's slot.
     * @param string $mark The mark, as typed.
     * @param int|null $maxmark The maximum mark sent with the form, or null for the question's own.
     * @return array
     */
    protected function grade_post(\stdClass $attempt, int $slot, string $mark, ?int $maxmark = null): array {
        $quba = $this->attempts()->load_usage($attempt);
        $qa = $quba->get_question_attempt($slot);
        $prefix = $quba->get_field_prefix($slot);
        return [
            'slots' => (string) $slot,
            $prefix . ':sequencecheck' => $qa->get_sequence_check_count(),
            $prefix . '-comment' => 'Well argued.',
            $prefix . '-comment:itemid' => file_get_unused_draft_itemid(),
            $prefix . '-commentformat' => FORMAT_HTML,
            $prefix . '-mark' => $mark,
            $prefix . '-maxmark' => $maxmark ?? $qa->get_max_mark(),
        ];
    }

    /**
     * Returns the learner's grade in a quiz's gradebook item.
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

    public function test_an_essay_leaves_the_attempt_waiting_for_a_teacher(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->submit_attempt($quiz, $this->student);

        $this->assertEquals(attempts::FINISHED, $attempt->state);
        $this->assertNull($attempt->fraction);
        $this->assertTrue(report::needs_grading($attempt));
        $this->assertTrue($this->attempts()->needs_grading($this->attempts()->load_usage($attempt)));
        $this->assertNull($this->attempts()->get_score($this->attempts()->load_usage($attempt)));
        $this->assertNull($this->gradebook_grade($quiz));

        $quizzes = $this->report()->get_quizzes();
        $this->assertEquals(1, $quizzes[$quiz->id]->attempts);
        $this->assertEquals(1, $quizzes[$quiz->id]->needsgrading);
    }

    public function test_marking_the_essay_sets_the_grade(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->submit_attempt($quiz, $this->student);

        // The essay is worth 1 mark, like the true/false question: half marks give 1.5 out of 2.
        $this->attempts()->save_manual_grade($attempt, 2, $this->grade_post($attempt, 2, '0,5'));

        $attempt = $this->attempts()->get($attempt->id);
        $this->assertEqualsWithDelta(0.75, $attempt->fraction, 0.00001);
        $this->assertFalse(report::needs_grading($attempt));
        $this->assertEqualsWithDelta(7.5, $this->gradebook_grade($quiz), 0.00001);
        $this->assertEquals(0, $this->report()->get_quizzes()[$quiz->id]->needsgrading);

        $qa = $this->attempts()->load_usage($attempt)->get_question_attempt(2);
        $this->assertSame('Well argued.', $qa->get_manual_comment()[0]);
    }

    public function test_a_teacher_can_override_an_automatic_mark(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->submit_attempt($quiz, $this->student);
        $this->attempts()->save_manual_grade($attempt, 2, $this->grade_post($attempt, 2, '1'));
        $attempt = $this->attempts()->get($attempt->id);
        $this->attempts()->save_manual_grade($attempt, 1, $this->grade_post($attempt, 1, '0'));

        $attempt = $this->attempts()->get($attempt->id);
        $this->assertEqualsWithDelta(0.5, $attempt->fraction, 0.00001);
        $this->assertEqualsWithDelta(5.0, $this->gradebook_grade($quiz), 0.00001);
    }

    public function test_a_mark_out_of_range_is_refused(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->submit_attempt($quiz, $this->student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidmark', 'mod_interactivebook'));
        $this->attempts()->save_manual_grade($attempt, 2, $this->grade_post($attempt, 2, '5'));
    }

    public function test_a_maximum_sent_with_the_form_is_ignored(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->submit_attempt($quiz, $this->student);

        // A maximum of 0.5 would make 0.5 count as full marks if it were trusted.
        $post = $this->grade_post($attempt, 2, '0.5');
        $post[$this->attempts()->load_usage($attempt)->get_field_prefix(2) . '-maxmark'] = '0.5';
        $this->attempts()->save_manual_grade($attempt, 2, $post);

        $this->assertEqualsWithDelta(0.75, $this->attempts()->get($attempt->id)->fraction, 0.00001);
    }

    public function test_an_out_of_date_form_is_refused(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->submit_attempt($quiz, $this->student);
        $stale = $this->grade_post($attempt, 2, '0');
        $this->attempts()->save_manual_grade($attempt, 2, $this->grade_post($attempt, 2, '1'));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('gradeoutofdate', 'mod_interactivebook'));
        $this->attempts()->save_manual_grade($this->attempts()->get($attempt->id), 2, $stale);
    }

    public function test_an_attempt_in_progress_cannot_be_marked(): void {
        $quiz = $this->create_quiz();
        $attempt = $this->attempts()->start($quiz->id, $this->student->id);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('attemptnotfinished', 'mod_interactivebook'));
        $this->attempts()->save_manual_grade($attempt, 2, []);
    }

    public function test_get_users_lists_learners_but_not_teachers_without_attempts(): void {
        $quiz = $this->create_quiz();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['lastname' => 'Another']);
        $this->submit_attempt($quiz, $this->student);
        $this->setUser($this->teacher);

        $users = $this->report()->get_users($quiz, 0);
        $this->assertSame([(int) $other->id, (int) $this->student->id], array_map('intval', array_keys($users)));
        $this->assertSame([], $users[$other->id]->attempts);
        $this->assertNull($users[$other->id]->grade);
        $this->assertCount(1, $users[$this->student->id]->attempts);

        $needs = $this->report()->get_users($quiz, 0, true);
        $this->assertSame([(int) $this->student->id], array_map('intval', array_keys($needs)));

        $this->attempts()->save_manual_grade(
            $attempt = reset($users[$this->student->id]->attempts),
            2,
            $this->grade_post($attempt, 2, '1')
        );
        $this->assertSame([], $this->report()->get_users($quiz, 0, true));
        $this->assertEqualsWithDelta(10.0, $this->report()->get_users($quiz, 0)[$this->student->id]->grade, 0.00001);
    }

    public function test_separate_groups_limit_who_a_teacher_sees(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->book->cmid]);
        $teacher = $generator->create_and_enrol($this->course, 'teacher');
        $groupa = $generator->create_group(['courseid' => $this->course->id]);
        $groupb = $generator->create_group(['courseid' => $this->course->id]);
        $other = $generator->create_and_enrol($this->course, 'student');
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->student->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $other->id]);

        $this->setUser($teacher);
        $report = $this->report();
        $this->assertEquals($groupa->id, $report->get_group());
        $this->assertTrue($report->can_see_user((int) $this->student->id));
        $this->assertFalse($report->can_see_user((int) $other->id));

        // A teacher in no group sees no one.
        $loner = $generator->create_and_enrol($this->course, 'teacher');
        $this->setUser($loner);
        $this->assertNull($this->report()->get_group());
    }

    public function test_get_quiz_refuses_a_practice_quiz(): void {
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'questionids' => $this->questionids,
        ]);
        $quiz = (new quizzes($this->book, $this->context))->get_for_item($item->id);

        $this->expectException(\moodle_exception::class);
        $this->report()->get_quiz((int) $quiz->id);
    }
}
