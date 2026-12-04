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
 * Tests for random questions, shuffling and review options.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(review_options::class)]
final class random_review_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var \stdClass A question category in a shared bank, holding five questions. */
    protected \stdClass $category;

    /** @var int[] The ids of the questions in the category. */
    protected array $questionids = [];

    /** @var \stdClass A learner. */
    protected \stdClass $student;

    /**
     * Creates a course with a book, a bank category of five questions and a learner.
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
        for ($i = 1; $i <= 5; $i++) {
            $this->questionids[] = (int) $questiongenerator->create_question(
                'truefalse',
                null,
                ['category' => $this->category->id, 'name' => 'Q' . $i]
            )->id;
        }
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Adds a quiz to the chapter.
     *
     * @param array $settings Quiz settings, and questionids or randomcategoryid and randomcount.
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(array $settings = []): \stdClass {
        global $DB;
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item(
            ['chapterid' => $this->chapter->id, 'name' => 'Quiz'] + $settings
        );
        return $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
    }

    /**
     * Returns the question ids an attempt uses, in order.
     *
     * @param \stdClass $attempt The attempt.
     * @return int[]
     */
    protected function used_questions(\stdClass $attempt): array {
        $quba = (new attempts($this->book, $this->context))->load_usage($attempt);
        return array_map(fn($slot) => (int) $quba->get_question($slot, false)->id, $quba->get_slots());
    }

    public function test_random_slots_are_listed_with_their_category(): void {
        $quiz = $this->create_quiz(['randomcategoryid' => $this->category->id, 'randomcount' => 2]);
        $manager = new quizzes($this->book, $this->context);
        $slots = array_values($manager->get_slots($quiz->id));

        $this->assertCount(2, $slots);
        $this->assertTrue($slots[0]->random);
        $this->assertNull($slots[0]->questionid);
        $this->assertTrue(quizzes::is_usable($slots[0]));
        $this->assertEquals([$this->category->id], $slots[0]->filter['category']['values']);
        $this->assertStringContainsString('(5 questions)', $manager->describe_random_slot($slots[0]));
    }

    public function test_each_attempt_picks_different_questions_from_the_category(): void {
        $quiz = $this->create_quiz([
            'questionids' => [$this->questionids[0]],
            'randomcategoryid' => $this->category->id,
            'randomcount' => 4,
        ]);
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);

        $used = $this->used_questions($attempt);
        $this->assertCount(5, $used);
        // The fixed question comes first and is not picked again at random.
        $this->assertSame($this->questionids[0], $used[0]);
        $this->assertCount(5, array_unique($used));
        $this->assertEqualsCanonicalizing($this->questionids, $used);
        $this->assertTrue($manager->is_up_to_date($attempt, $manager->load_usage($attempt)));
    }

    public function test_an_attempt_cannot_start_without_enough_questions_to_pick(): void {
        $quiz = $this->create_quiz(['randomcategoryid' => $this->category->id, 'randomcount' => 6]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('notenoughrandom', 'mod_interactivebook'));
        (new attempts($this->book, $this->context))->start($quiz->id, $this->student->id);
    }

    public function test_random_questions_need_permission_to_use_the_whole_category(): void {
        $quiz = $this->create_quiz();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->role_assign($roleid, $teacher->id, \context_course::instance($this->course->id));
        assign_capability('moodle/question:useall', CAP_PROHIBIT, $roleid, \context_course::instance($this->course->id));
        $this->setUser($teacher);

        $this->expectException(\required_capability_exception::class);
        (new quizzes($this->book, $this->context))->add_random_questions($quiz->id, (int) $this->category->id, false, 1);
    }

    public function test_the_top_category_cannot_be_picked_from(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $top = $DB->get_record('question_categories', ['contextid' => $this->category->contextid, 'parent' => 0]);
        $this->expectException(\moodle_exception::class);
        (new quizzes($this->book, $this->context))->add_random_questions($quiz->id, (int) $top->id, true, 1);
    }

    public function test_removing_a_random_slot_removes_its_set_reference(): void {
        global $DB;
        $quiz = $this->create_quiz(['randomcategoryid' => $this->category->id, 'randomcount' => 2]);
        $manager = new quizzes($this->book, $this->context);
        $slot = array_values($manager->get_slots($quiz->id))[0];

        $manager->remove_slot($quiz->id, (int) $slot->id);
        $this->assertCount(1, $manager->get_slots($quiz->id));
        $this->assertSame(1, $DB->count_records('question_set_references', ['usingcontextid' => $this->context->id]));

        $manager->delete_all();
        $this->assertSame(0, $DB->count_records('question_set_references', ['usingcontextid' => $this->context->id]));
    }

    public function test_questions_are_shuffled_when_asked(): void {
        $quiz = $this->create_quiz(['questionids' => $this->questionids, 'shufflequestions' => 1]);
        $manager = new attempts($this->book, $this->context);
        $orders = [];
        // Practice attempts can be restarted, so start several and look at their orders.
        for ($i = 0; $i < 10; $i++) {
            $attempt = $manager->start($quiz->id, $this->student->id);
            $used = $this->used_questions($attempt);
            $this->assertEqualsCanonicalizing($this->questionids, $used);
            $orders[implode(',', $used)] = true;
        }
        // Ten attempts all in the same order of five questions would be a 1 in 120^9 chance.
        $this->assertGreaterThan(1, count($orders));
    }

    public function test_questions_keep_their_order_by_default(): void {
        $quiz = $this->create_quiz(['questionids' => $this->questionids]);
        $attempt = (new attempts($this->book, $this->context))->start($quiz->id, $this->student->id);
        $this->assertSame($this->questionids, $this->used_questions($attempt));
    }

    public function test_review_options_are_saved_from_the_form(): void {
        $quiz = $this->create_quiz([
            'graded' => 1,
            'reviewafter' => [review_options::ATTEMPT => 1, review_options::MARKS => 1, review_options::RIGHTANSWER => 0],
            'reviewclosed' => review_options::ALL | 256,
            'reviewduring' => review_options::ALL,
        ]);
        $this->assertEquals(review_options::ATTEMPT | review_options::MARKS, $quiz->reviewafter);
        // Unknown flags are dropped.
        $this->assertEquals(review_options::ALL, $quiz->reviewclosed);
        // During the attempt, the questions always show and there is no overall feedback yet.
        $this->assertEquals(review_options::DURING_FLAGS, $quiz->reviewduring);
        $this->assertEquals(1, review_options::to_form((int) $quiz->reviewafter)[review_options::MARKS]);
        $this->assertEquals(0, review_options::to_form((int) $quiz->reviewafter)[review_options::RIGHTANSWER]);
    }

    public function test_review_options_depend_on_the_time(): void {
        $quiz = (object) [
            'behaviour' => 'interactive',
            'timeclose' => 1000,
            'reviewduring' => review_options::CORRECTNESS,
            'reviewimmediately' => review_options::ATTEMPT,
            'reviewafter' => review_options::MARKS,
            'reviewclosed' => review_options::ALL,
        ];
        $graded = (object) ['graded' => 1, 'state' => attempts::FINISHED, 'timefinish' => 500];
        // For two minutes after submitting, then until the quiz closes, then after.
        $this->assertSame(review_options::ATTEMPT, review_options::get_for_attempt($quiz, $graded, 619));
        $this->assertSame(review_options::MARKS, review_options::get_for_attempt($quiz, $graded, 620));
        $this->assertSame(review_options::MARKS, review_options::get_for_attempt($quiz, $graded, 999));
        $this->assertSame(review_options::ALL, review_options::get_for_attempt($quiz, $graded, 1000));
        // Practice attempts always show everything.
        $practice = (object) ['graded' => 0, 'state' => attempts::FINISHED, 'timefinish' => 500];
        $this->assertSame(review_options::ALL, review_options::get_for_attempt($quiz, $practice, 999));
        // Without a close date, later while open always applies.
        $quiz->timeclose = 0;
        $this->assertSame(review_options::MARKS, review_options::get_for_attempt($quiz, $graded, PHP_INT_MAX));
        // A submission at the close date is still seen immediately after.
        $quiz->timeclose = 1000;
        $graded->timefinish = 999;
        $this->assertSame(review_options::ALL, review_options::get_for_attempt($quiz, $graded, 1001));

        // During the attempt the questions show, with what the behaviour can use.
        $inprogress = (object) ['graded' => 1, 'state' => attempts::IN_PROGRESS, 'timefinish' => 0];
        $this->assertSame(
            review_options::ATTEMPT | review_options::CORRECTNESS,
            review_options::get_for_attempt($quiz, $inprogress, 999)
        );
        $quiz->behaviour = 'deferredfeedback';
        $this->assertSame(review_options::ATTEMPT, review_options::get_for_attempt($quiz, $inprogress, 999));
    }

    public function test_review_options_hide_from_the_display_options(): void {
        $options = (new attempts($this->book, $this->context))->get_display_options(true);
        review_options::apply($options, review_options::ATTEMPT | review_options::GENERALFEEDBACK | review_options::MAXMARKS);
        $this->assertSame(\question_display_options::HIDDEN, $options->correctness);
        $this->assertSame(\question_display_options::MAX_ONLY, $options->marks);
        $this->assertSame(\question_display_options::HIDDEN, $options->feedback);
        $this->assertSame(\question_display_options::HIDDEN, $options->rightanswer);
        $this->assertSame(\question_display_options::HIDDEN, $options->manualcomment);
        $this->assertSame(\question_display_options::VISIBLE, $options->generalfeedback);

        // Without maximum marks, no marks show at all.
        $options = (new attempts($this->book, $this->context))->get_display_options(true);
        review_options::apply($options, review_options::ATTEMPT | review_options::MARKS);
        $this->assertSame(\question_display_options::HIDDEN, $options->marks);
        $this->assertFalse(review_options::shows_marks(review_options::MARKS));
        $this->assertTrue(review_options::shows_marks(review_options::MARKS | review_options::MAXMARKS));
    }

    public function test_a_learner_sees_only_what_the_review_options_allow(): void {
        global $PAGE;
        $quiz = $this->create_quiz([
            'questionids' => [$this->questionids[0]],
            'graded' => 1,
            'reviewimmediately' => review_options::MARKS | review_options::MAXMARKS,
            'reviewafter' => review_options::MARKS | review_options::MAXMARKS,
        ]);
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);
        $post = $manager->load_usage($attempt)->prepare_simulated_post_data([1 => ['answer' => 1]]);
        $manager->submit($attempt, $post);

        $PAGE->set_url('/mod/interactivebook/view.php', ['id' => $this->book->cmid]);
        $item = (new quizzes($this->book, $this->context))->get($quiz->id);
        $item = (object) ['id' => $quiz->itemid, 'chapterid' => $item->chapterid];
        $renderable = new \mod_interactivebook\output\practice_quiz(
            $this->book,
            $this->context,
            $item,
            $quiz,
            (int) $this->student->id
        );
        $data = $renderable->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['review']['reviewhidden']);
        $this->assertSame('', $data['review']['questions']);
        $this->assertArrayHasKey('score', $data['review']);
        $this->assertArrayHasKey('grade', $data['gradeinfo']);

        // Without marks, neither the score nor the grade is shown.
        $quiz->reviewimmediately = review_options::MAXMARKS;
        $renderable = new \mod_interactivebook\output\practice_quiz(
            $this->book,
            $this->context,
            $item,
            $quiz,
            (int) $this->student->id
        );
        $data = $renderable->export_for_template($PAGE->get_renderer('core'));
        $this->assertArrayNotHasKey('score', $data['review']);
        $this->assertArrayNotHasKey('grade', $data['gradeinfo']);
    }
}
