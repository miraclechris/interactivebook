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
 * Tests for quizzes' question behaviours and the review options during and immediately after an attempt.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(review_options::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\output\practice_quiz::class)]
final class behaviours_test extends \advanced_testcase {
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
     * Returns what the learner sees of a quiz now.
     *
     * @param \stdClass $quiz The quiz record.
     * @return array The quiz's template context.
     */
    protected function view(\stdClass $quiz): array {
        global $PAGE;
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

    public function test_the_core_behaviours_are_offered(): void {
        $options = attempts::get_behaviour_options();
        $core = ['deferredfeedback', 'immediatefeedback', 'interactive', 'adaptive', 'adaptivenopenalty', 'deferredcbm'];
        foreach ($core as $name) {
            $this->assertArrayHasKey($name, $options);
        }
        // Behaviours that are not archetypal are used by questions themselves, not chosen for a quiz.
        $this->assertArrayNotHasKey('manualgraded', $options);
        $this->assertArrayNotHasKey('missing', $options);
    }

    public function test_a_disabled_behaviour_is_offered_only_to_quizzes_that_use_it(): void {
        set_config('disabledbehaviours', 'adaptive', 'question');
        // The question bank keeps its settings for the whole request.
        (new \ReflectionProperty(\question_bank::class, 'questionconfig'))->setValue(null, null);
        $this->assertArrayNotHasKey('adaptive', attempts::get_behaviour_options());
        $this->assertArrayHasKey('adaptive', attempts::get_behaviour_options('adaptive'));
    }

    public function test_an_unknown_behaviour_is_refused(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorunknownbehaviour', 'mod_interactivebook'));
        $this->create_quiz(['behaviour' => 'nosuchbehaviour']);
    }

    /**
     * Behaviours, and whether a practice attempt with each needs a button to submit it.
     *
     * @return array
     */
    public static function behaviour_provider(): array {
        return [
            'Interactive' => ['interactive', false],
            'Immediate feedback' => ['immediatefeedback', false],
            'Immediate CBM' => ['immediatecbm', false],
            'Adaptive' => ['adaptive', true],
            'Adaptive without penalties' => ['adaptivenopenalty', true],
            'Deferred feedback' => ['deferredfeedback', true],
            'Deferred CBM' => ['deferredcbm', true],
        ];
    }

    /**
     * Each attempt uses its quiz's behaviour, and learners can submit it if they must.
     *
     * @param string $behaviour The behaviour.
     * @param bool $canfinish Whether a practice attempt has a button to submit it.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('behaviour_provider')]
    public function test_attempts_use_the_quiz_behaviour(string $behaviour, bool $canfinish): void {
        $quiz = $this->create_quiz(['behaviour' => $behaviour]);
        $this->assertSame($behaviour, $quiz->behaviour);
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);
        $this->assertSame($behaviour, $manager->load_usage($attempt)->get_preferred_behaviour());

        $this->assertSame($canfinish, $this->view($quiz)['attempt']['canfinish']);
        // Graded attempts are always submitted.
        $graded = $this->create_quiz(['behaviour' => $behaviour, 'graded' => 1]);
        $manager->start($graded->id, $this->student->id);
        $this->assertTrue($this->view($graded)['attempt']['canfinish']);
    }

    public function test_an_attempt_keeps_its_behaviour_when_the_quiz_changes(): void {
        $quiz = $this->create_quiz(['behaviour' => 'interactive']);
        $manager = new attempts($this->book, $this->context);
        $manager->start($quiz->id, $this->student->id);

        $item = (object) ['name' => 'Quiz', 'behaviour' => 'deferredfeedback'];
        (new quizzes($this->book, $this->context))->save((int) $this->chapter->id, $item, (int) $quiz->itemid);
        $quiz = (new quizzes($this->book, $this->context))->get($quiz->id);
        $this->assertSame('deferredfeedback', $quiz->behaviour);
        // The interactive attempt still marks each question as it is checked.
        $this->assertFalse($this->view($quiz)['attempt']['canfinish']);
    }

    public function test_certainty_based_marking_grades_by_certainty(): void {
        $quiz = $this->create_quiz(['behaviour' => 'deferredcbm', 'graded' => 1]);
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);
        // Both right, one sure and one not sure. As in the core Quiz, CBM gives three times the marks
        // for a right answer given with high certainty, so a CBM result can be over 100%.
        $post = $manager->load_usage($attempt)->prepare_simulated_post_data([
            1 => ['answer' => 1, '-certainty' => 3],
            2 => ['answer' => 1, '-certainty' => 1],
        ]);
        $manager->submit($attempt, $post);
        $this->assertEqualsWithDelta((3 + 1) / 2, (float) $attempt->fraction, 0.0001);
    }

    public function test_review_options_during_the_attempt_apply_to_graded_attempts(): void {
        $quiz = $this->create_quiz([
            'behaviour' => 'interactive',
            'graded' => 1,
            'reviewduring' => review_options::MAXMARKS,
        ]);
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);
        $flags = review_options::get_for_attempt($quiz, $attempt, time());
        $this->assertSame(review_options::ATTEMPT | review_options::MAXMARKS, $flags);

        // The learner sees neither whether answers are right nor any feedback, only the maximum marks.
        $options = review_options::apply($manager->get_display_options(), $flags);
        $this->assertSame(\question_display_options::HIDDEN, $options->correctness);
        $this->assertSame(\question_display_options::HIDDEN, $options->feedback);
        $this->assertSame(\question_display_options::MAX_ONLY, $options->marks);
        $data = $this->view($quiz);
        $this->assertArrayNotHasKey('score', $data['attempt']);

        // Practice attempts show everything while they are answered.
        $practice = $this->create_quiz(['behaviour' => 'interactive', 'reviewduring' => 0]);
        $attempt = $manager->start($practice->id, $this->student->id);
        $this->assertSame(review_options::ALL, review_options::get_for_attempt($practice, $attempt, time()));
    }

    public function test_deferred_feedback_shows_only_the_questions_during_the_attempt(): void {
        $this->assertSame(review_options::MAXMARKS, review_options::get_usable_during('deferredfeedback'));
        $this->assertSame(review_options::DURING_FLAGS, review_options::get_usable_during('interactive'));
        $quiz = $this->create_quiz(['behaviour' => 'deferredfeedback', 'graded' => 1]);
        $attempt = (new attempts($this->book, $this->context))->start($quiz->id, $this->student->id);
        $this->assertSame(
            review_options::ATTEMPT | review_options::MAXMARKS,
            review_options::get_for_attempt($quiz, $attempt, time())
        );
    }

    public function test_immediately_after_differs_from_later(): void {
        $quiz = $this->create_quiz([
            'behaviour' => 'deferredfeedback',
            'graded' => 1,
            'reviewimmediately' => review_options::ALL,
            'reviewafter' => 0,
        ]);
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $this->student->id);
        $post = $manager->load_usage($attempt)->prepare_simulated_post_data([1 => ['answer' => 1], 2 => ['answer' => 1]]);
        $manager->submit($attempt, $post);

        $data = $this->view($quiz);
        $this->assertFalse($data['review']['reviewhidden']);
        $this->assertArrayHasKey('score', $data['review']);
        $this->assertArrayHasKey('grade', $data['gradeinfo']);

        // Two minutes later, the teacher's later choices apply.
        $attempt->timefinish -= review_options::IMMEDIATELY_AFTER_PERIOD;
        $this->assertSame(0, review_options::get_for_attempt($quiz, $attempt, time()));
    }
}
