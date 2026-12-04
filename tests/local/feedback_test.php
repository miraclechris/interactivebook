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
 * Tests for the grade to pass and overall feedback of quizzes.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(gradeitems::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\output\practice_quiz::class)]
final class feedback_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var int[] Two true/false questions, whose right answer is True. */
    protected array $questionids = [];

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /** @var array Feedback for 75% and over, 25% and over, and the rest. */
    protected array $feedback = [
        ['mingrade' => 75, 'feedback' => '<p>Excellent</p>', 'feedbackformat' => FORMAT_HTML],
        ['mingrade' => 25, 'feedback' => '<p>Getting there</p>', 'feedbackformat' => FORMAT_HTML],
        ['mingrade' => 0, 'feedback' => '<p>Read the chapter again</p>', 'feedbackformat' => FORMAT_HTML],
    ];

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
        for ($i = 1; $i <= 2; $i++) {
            $this->questionids[] = (int) $questiongenerator->create_question('truefalse', null, ['category' => $category->id])->id;
        }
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
            ['chapterid' => $this->chapter->id, 'name' => 'Quiz', 'questionids' => $this->questionids] + $settings
        );
        return $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
    }

    /**
     * Submits an attempt with some right answers, and returns what the learner then sees.
     *
     * @param \stdClass $quiz The quiz record.
     * @param int $right How many answers are right: 0, 1 or 2.
     * @return array The quiz's template context.
     */
    protected function submit_and_view(\stdClass $quiz, int $right): array {
        global $PAGE;
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);
        $post = $manager->load_usage($attempt)->prepare_simulated_post_data([
            1 => ['answer' => $right >= 1 ? 1 : 0],
            2 => ['answer' => $right >= 2 ? 1 : 0],
        ]);
        $manager->submit($attempt, $post);

        $PAGE->set_url('/mod/interactivebook/view.php', ['id' => $this->book->cmid]);
        $item = (object) ['id' => $quiz->itemid, 'chapterid' => $this->chapter->id];
        $renderable = new \mod_interactivebook\output\practice_quiz(
            $this->book,
            $this->context,
            $item,
            $quiz,
            (int) $this->student->id
        );
        return $renderable->export_for_template($PAGE->get_renderer('core'));
    }

    public function test_feedback_is_chosen_by_grade(): void {
        $quiz = $this->create_quiz(['feedback' => $this->feedback]);
        $feedback = new feedback($this->context);
        $this->assertCount(3, $feedback->get_all((int) $quiz->id));
        $this->assertStringContainsString('Excellent', $feedback->get_for_fraction((int) $quiz->id, 1.0));
        $this->assertStringContainsString('Excellent', $feedback->get_for_fraction((int) $quiz->id, 0.75));
        $this->assertStringContainsString('Getting there', $feedback->get_for_fraction((int) $quiz->id, 0.7499));
        $this->assertStringContainsString('Read the chapter', $feedback->get_for_fraction((int) $quiz->id, 0.0));
    }

    public function test_grades_below_every_boundary_get_no_feedback(): void {
        $quiz = $this->create_quiz(['feedback' => [['mingrade' => 50, 'feedback' => 'Well done']]]);
        $this->assertNull((new feedback($this->context))->get_for_fraction((int) $quiz->id, 0.4));
    }

    public function test_empty_feedback_is_left_out_and_saving_replaces(): void {
        $quiz = $this->create_quiz(['feedback' => $this->feedback]);
        $feedback = new feedback($this->context);
        $feedback->save((int) $quiz->id, [
            ['mingrade' => 50, 'feedback' => 'Half way'],
            ['mingrade' => 10, 'feedback' => '<p> </p>'],
        ]);
        $all = $feedback->get_all((int) $quiz->id);
        $this->assertCount(1, $all);
        $this->assertSame('Half way', $all[0]->feedback);
    }

    public function test_feedback_boundaries_must_be_percentages(): void {
        $quiz = $this->create_quiz();
        $this->expectException(\moodle_exception::class);
        (new feedback($this->context))->save((int) $quiz->id, [['mingrade' => 101, 'feedback' => 'Too high']]);
    }

    public function test_feedback_boundaries_must_differ(): void {
        $quiz = $this->create_quiz();
        $this->expectException(\moodle_exception::class);
        (new feedback($this->context))->save((int) $quiz->id, [
            ['mingrade' => 50, 'feedback' => 'One'],
            ['mingrade' => 50, 'feedback' => 'Two'],
        ]);
    }

    public function test_feedback_is_cleaned_when_shown(): void {
        $quiz = $this->create_quiz(['feedback' => [['mingrade' => 0, 'feedback' => '<p>Hi</p><script>alert(1)</script>']]]);
        $html = (new feedback($this->context))->get_for_fraction((int) $quiz->id, 0.5);
        $this->assertStringContainsString('Hi', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_the_grade_to_pass_is_set_on_the_grade_item(): void {
        global $DB;
        $quiz = $this->create_quiz(['graded' => 1, 'grade' => 20, 'gradepass' => 12]);
        $this->assertEqualsWithDelta(12.0, (new gradeitems($this->book))->get_gradepass((int) $quiz->itemnumber), 0.00001);
        $item = $DB->get_record('grade_items', [
            'itemmodule' => 'interactivebook',
            'iteminstance' => $this->book->id,
            'itemnumber' => $quiz->itemnumber,
        ]);
        $this->assertEqualsWithDelta(12.0, (float) $item->gradepass, 0.00001);
    }

    public function test_the_grade_to_pass_cannot_exceed_the_maximum(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorgradepass', 'mod_interactivebook'));
        $this->create_quiz(['graded' => 1, 'grade' => 10, 'gradepass' => 11]);
    }

    public function test_a_learner_sees_whether_they_passed_and_their_feedback(): void {
        $quiz = $this->create_quiz([
            'graded' => 1,
            'grade' => 10,
            'gradepass' => 6,
            'behaviour' => 'deferredfeedback',
            'feedback' => $this->feedback,
        ]);
        $data = $this->submit_and_view($quiz, 1);
        $this->assertContains(get_string('gradetopass', 'mod_interactivebook', '6.00'), $data['gradeinfo']['lines']);
        $this->assertTrue($data['gradeinfo']['notpassed']);
        $this->assertStringContainsString('Getting there', $data['review']['overallfeedback']);

        $data = $this->submit_and_view($quiz, 2);
        $this->assertTrue($data['gradeinfo']['passed']);
        $this->assertStringContainsString('Excellent', $data['review']['overallfeedback']);
    }

    public function test_practice_quizzes_show_feedback_too(): void {
        $quiz = $this->create_quiz(['behaviour' => 'deferredfeedback', 'feedback' => $this->feedback]);
        $data = $this->submit_and_view($quiz, 0);
        // A practice attempt is finished by starting again, so look at the attempt just submitted.
        $this->assertStringContainsString('Read the chapter again', $data['review']['overallfeedback']);
    }

    public function test_review_options_can_hide_the_feedback(): void {
        $quiz = $this->create_quiz([
            'graded' => 1,
            'behaviour' => 'deferredfeedback',
            'feedback' => $this->feedback,
            'reviewimmediately' => review_options::ALL & ~review_options::OVERALLFEEDBACK,
        ]);
        $data = $this->submit_and_view($quiz, 2);
        $this->assertArrayNotHasKey('overallfeedback', $data['review']);
    }

    public function test_feedback_is_deleted_with_its_quiz(): void {
        global $DB;
        $quiz = $this->create_quiz(['feedback' => $this->feedback]);
        (new quizzes($this->book, $this->context))->delete_for_item((int) $quiz->itemid);
        $this->assertSame(0, $DB->count_records(feedback::TABLE, ['quizid' => $quiz->id]));
    }
}
