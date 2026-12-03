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
 * Tests for the statistics of graded quizzes.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(statistics::class)]
final class statistics_test extends \advanced_testcase {
    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var int[] Two true/false questions, whose right answer is True. */
    protected array $questionids = [];

    /** @var \stdClass[] Three learners. */
    protected array $students = [];

    /**
     * Creates a course with a book, two questions and three learners.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->book = $generator->create_module('interactivebook', ['course' => $course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $this->chapter = $generator->get_plugin_generator('mod_interactivebook')->create_chapter(['bookid' => $this->book->id]);
        $qbank = $generator->create_module('qbank', ['course' => $course->id]);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        foreach (['Nucleus', 'Cell walls'] as $name) {
            $this->questionids[] = (int) $questiongenerator->create_question(
                'truefalse',
                null,
                ['category' => $category->id, 'name' => $name]
            )->id;
        }
        for ($i = 0; $i < 3; $i++) {
            $this->students[] = $generator->create_and_enrol($course, 'student');
        }
    }

    /**
     * Adds a quiz with both questions to the chapter.
     *
     * @param array $settings Quiz settings.
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(array $settings = []): \stdClass {
        global $DB;
        $item = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook')->create_quiz_item($settings + [
            'chapterid' => $this->chapter->id,
            'name' => 'Quiz',
            'questionids' => $this->questionids,
            'graded' => 1,
            'grade' => 10,
            'behaviour' => 'deferredfeedback',
        ]);
        return $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
    }

    /**
     * Submits an attempt with the given answers.
     *
     * @param \stdClass $quiz The quiz.
     * @param \stdClass $user The learner.
     * @param array $answers Slot => 1 for True or 0 for False, or no entry to leave it unanswered.
     * @param bool $submit False to leave the attempt in progress.
     * @return void
     */
    protected function answer(\stdClass $quiz, \stdClass $user, array $answers, bool $submit = true): void {
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->start($quiz->id, $user->id);
        $data = [];
        foreach ($answers as $slot => $answer) {
            $data[$slot] = ['answer' => $answer];
        }
        $post = $manager->load_usage($attempt)->prepare_simulated_post_data($data);
        if ($submit) {
            $manager->submit($attempt, $post);
        } else {
            $manager->process($attempt, $post);
        }
    }

    /**
     * Returns the ids of the learners.
     *
     * @return int[]
     */
    protected function userids(): array {
        return array_map(fn($user) => (int) $user->id, $this->students);
    }

    public function test_summary_figures(): void {
        $summary = statistics::summarise([0.0, 0.5, 1.0], 2, 10.0);
        $this->assertSame(3, $summary->attempts);
        $this->assertSame(2, $summary->learners);
        $this->assertEqualsWithDelta(5.0, $summary->mean, 1e-9);
        $this->assertEqualsWithDelta(5.0, $summary->median, 1e-9);
        $this->assertEqualsWithDelta(5.0, $summary->sd, 1e-9);
        $this->assertEqualsWithDelta(0.0, $summary->min, 1e-9);
        $this->assertEqualsWithDelta(10.0, $summary->max, 1e-9);
        // A full mark is in the top band, and 0.5 in the sixth.
        $this->assertSame([1, 0, 0, 0, 0, 1, 0, 0, 0, 1], $summary->bands);

        // The median of an even number of grades is the mean of the middle two.
        $this->assertEqualsWithDelta(15.0, statistics::summarise([0.1, 0.2, 0.4, 0.9], 4, 50.0)->median, 1e-9);
        // One attempt has no standard deviation, and none has no figures.
        $this->assertNull(statistics::summarise([0.3], 1, 10.0)->sd);
        $empty = statistics::summarise([], 0, 10.0);
        $this->assertNull($empty->mean);
        $this->assertSame(array_fill(0, statistics::BANDS, 0), $empty->bands);
    }

    public function test_a_question_everyone_gets_right_has_no_discrimination_index(): void {
        $rows = [];
        foreach ([[1, 1], [2, 0], [3, 1]] as $i => [$attemptid, $other]) {
            $rows[] = (object) ['attemptid' => $attemptid, 'maxmark' => 1, 'responsesummary' => 'True', 'fraction' => 1,
                'questionbankentryid' => 10, 'questionid' => 100, 'name' => 'Easy', 'qtype' => 'truefalse'];
            $rows[] = (object) ['attemptid' => $attemptid, 'maxmark' => 1, 'responsesummary' => null, 'fraction' => $other ?: null,
                'questionbankentryid' => 11, 'questionid' => 110, 'name' => 'Other', 'qtype' => 'truefalse'];
        }
        $questions = statistics::question_statistics($rows);
        $this->assertCount(2, $questions);
        $this->assertEqualsWithDelta(100.0, $questions[0]->facility, 1e-9);
        $this->assertEqualsWithDelta(0.0, $questions[0]->sd, 1e-9);
        $this->assertNull($questions[0]->discrimination);
        // A question with no answer counts as no marks, and its responses are grouped as none.
        $this->assertEqualsWithDelta(200 / 3, $questions[1]->facility, 1e-9);
        $this->assertSame('', $questions[1]->responses[0]->response);
        $this->assertSame(3, $questions[1]->responses[0]->count);
    }

    public function test_statistics_of_marked_attempts(): void {
        $quiz = $this->create_quiz();
        // Right, right; right, wrong; wrong, wrong.
        $this->answer($quiz, $this->students[0], [1 => 1, 2 => 1]);
        $this->answer($quiz, $this->students[1], [1 => 1, 2 => 0]);
        $this->answer($quiz, $this->students[2], [1 => 0, 2 => 0]);

        $stats = (new statistics($this->book, $this->context))->calculate($quiz, $this->userids());
        $this->assertSame(3, $stats->quiz->attempts);
        $this->assertSame(3, $stats->quiz->learners);
        $this->assertEqualsWithDelta(5.0, $stats->quiz->mean, 1e-7);
        $this->assertEqualsWithDelta(5.0, $stats->quiz->sd, 1e-7);

        $this->assertCount(2, $stats->questions);
        [$nucleus, $walls] = $stats->questions;
        $this->assertSame('Nucleus', $nucleus->name);
        $this->assertSame(3, $nucleus->attempts);
        $this->assertEqualsWithDelta(200 / 3, $nucleus->facility, 1e-7);
        $this->assertEqualsWithDelta(100 / 3, $walls->facility, 1e-7);
        // Each question's marks correlate with the other's by 0.5.
        $this->assertEqualsWithDelta(50.0, $nucleus->discrimination, 1e-7);
        $this->assertEqualsWithDelta(50.0, $walls->discrimination, 1e-7);

        $this->assertSame('True', $nucleus->responses[0]->response);
        $this->assertSame(2, $nucleus->responses[0]->count);
        $this->assertEqualsWithDelta(1.0, $nucleus->responses[0]->fraction, 1e-7);
        $this->assertSame('False', $nucleus->responses[1]->response);
        $this->assertEqualsWithDelta(0.0, $nucleus->responses[1]->fraction, 1e-7);
    }

    public function test_only_the_given_learners_and_marked_attempts_count(): void {
        $quiz = $this->create_quiz();
        $this->answer($quiz, $this->students[0], [1 => 1, 2 => 1]);
        $this->answer($quiz, $this->students[1], [1 => 0, 2 => 0]);
        // An attempt in progress is left out.
        $this->answer($quiz, $this->students[2], [1 => 1], false);

        $calculator = new statistics($this->book, $this->context);
        $stats = $calculator->calculate($quiz, [$this->students[0]->id, $this->students[2]->id]);
        $this->assertSame(1, $stats->quiz->attempts);
        $this->assertEqualsWithDelta(10.0, $stats->quiz->mean, 1e-7);
        $this->assertSame(1, $stats->questions[0]->attempts);

        $none = $calculator->calculate($quiz, []);
        $this->assertSame(0, $none->quiz->attempts);
        $this->assertSame([], $none->questions);
    }

    public function test_practice_attempts_are_left_out(): void {
        $quiz = $this->create_quiz(['graded' => 0, 'behaviour' => 'interactive']);
        $this->answer($quiz, $this->students[0], [1 => 1, 2 => 1]);
        (new attempts($this->book, $this->context))->finish_all((int) $quiz->id);
        $stats = (new statistics($this->book, $this->context))->calculate($quiz, $this->userids());
        $this->assertSame(0, $stats->quiz->attempts);
    }

    public function test_a_quiz_from_another_book_is_refused(): void {
        $quiz = $this->create_quiz();
        $otherbook = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->book->course]);
        $this->expectException(\dml_missing_record_exception::class);
        (new statistics($otherbook, \context_module::instance($otherbook->cmid)))->calculate($quiz, $this->userids());
    }
}
