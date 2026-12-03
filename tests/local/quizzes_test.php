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
 * Tests for quizzes and their questions.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\output\practice_quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_delete_instance')]
final class quizzes_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass A chapter of the book. */
    protected \stdClass $chapter;

    /** @var \stdClass[] Three questions in a shared bank in the course. */
    protected array $questions;

    /** @var \mod_interactivebook_generator The plugin generator. */
    protected \mod_interactivebook_generator $generator;

    /**
     * Creates a course with a book, a chapter and a shared question bank with three questions.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $this->chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);

        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id]);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $this->questions = [
            $questiongenerator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'TF']),
            $questiongenerator->create_question('shortanswer', null, ['category' => $category->id, 'name' => 'SA']),
            $questiongenerator->create_question('numerical', null, ['category' => $category->id, 'name' => 'Num']),
        ];
    }

    /**
     * Returns a manager for the test book.
     *
     * @return quizzes
     */
    protected function manager(): quizzes {
        return new quizzes($this->book, $this->context);
    }

    /**
     * Returns the question names of a quiz, in order.
     *
     * @param int $quizid The quiz id.
     * @return string[]
     */
    protected function names(int $quizid): array {
        return array_values(array_map(fn($slot) => $slot->name, $this->manager()->get_slots($quizid)));
    }

    /**
     * A quiz is a chapter item; questions are added, reordered and removed, and the quiz
     * always uses the latest version of a question.
     */
    public function test_quiz_questions(): void {
        global $DB;
        [$tf, $sa, $num] = $this->questions;
        $item = $this->generator->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'name' => 'Check your understanding',
            'questionids' => [$tf->id, $sa->id, $num->id],
        ]);
        $this->assertSame(items::TYPE_QUIZ, $item->type);
        $manager = $this->manager();
        $quiz = $manager->get_for_item($item->id);
        $this->assertSame('Check your understanding', $quiz->name);
        $this->assertSame(['TF', 'SA', 'Num'], $this->names($quiz->id));
        // A question is only added once, even through another version of it.
        $this->assertNull($manager->add_question($quiz->id, $sa->id));
        $this->assertCount(3, $manager->get_slots($quiz->id));
        $this->assertEquals(3, $DB->count_records('question_references', [
            'usingcontextid' => $this->context->id,
            'component' => 'mod_interactivebook',
            'questionarea' => 'slot',
        ]));

        $slots = array_values($manager->get_slots($quiz->id));
        $this->assertTrue($manager->move_slot($quiz->id, $slots[2]->id, true));
        $this->assertFalse($manager->move_slot($quiz->id, $slots[0]->id, true));
        $this->assertSame(['TF', 'Num', 'SA'], $this->names($quiz->id));

        $manager->remove_slot($quiz->id, $slots[0]->id);
        $this->assertSame(['Num', 'SA'], $this->names($quiz->id));
        $this->assertSame([1, 2], array_values(array_map(fn($s) => (int) $s->slot, $manager->get_slots($quiz->id))));
        $this->assertEquals(2, $DB->count_records('question_references', ['usingcontextid' => $this->context->id]));

        // A new version of a question replaces the old one in the quiz.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $questiongenerator->update_question($num, null, ['name' => 'Num v2']);
        $this->assertSame(['Num v2', 'SA'], $this->names($quiz->id));

        // Renaming keeps the questions.
        $manager->save($this->chapter->id, (object) ['name' => 'Renamed'], $item->id);
        $this->assertSame('Renamed', $manager->get_for_item($item->id)->name);
        $this->assertCount(2, $manager->get_slots($quiz->id));
    }

    /**
     * Core sees questions used by a book as in use, so deleting one from the bank only hides it.
     * The quiz then shows it as missing, so the teacher can replace it.
     */
    public function test_questions_in_quizzes_are_in_use(): void {
        global $DB;
        [$tf, $sa] = $this->questions;
        $item = $this->generator->create_quiz_item(['chapterid' => $this->chapter->id, 'questionids' => [$tf->id]]);

        $this->assertTrue(questions_in_use([$tf->id]));
        $this->assertFalse(questions_in_use([$sa->id]));

        question_delete_question($tf->id);
        $this->assertTrue($DB->record_exists('question', ['id' => $tf->id]));
        $slots = $this->manager()->get_slots($this->manager()->get_for_item($item->id)->id);
        $this->assertNull(reset($slots)->questionid);
        $html = (new items($this->book, $this->context))->format($item, true);
        $this->assertStringContainsString(get_string('questionmissing', 'mod_interactivebook'), $html);
    }

    /**
     * Only users who may use a question can add it.
     */
    public function test_add_needs_permission_to_use_the_question(): void {
        $item = $this->generator->create_quiz_item(['chapterid' => $this->chapter->id]);
        $quiz = $this->manager()->get_for_item($item->id);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('nopermissions', 'error', 'use'));
        $this->manager()->add_question($quiz->id, $this->questions[0]->id);
    }

    /**
     * In edit mode teachers see the questions; otherwise everyone gets the quiz to try.
     */
    public function test_format(): void {
        [$tf, $sa] = $this->questions;
        $item = $this->generator->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'name' => 'Cells & membranes',
            'questionids' => [$tf->id, $sa->id],
        ]);
        $items = new items($this->book, $this->context);

        $html = $items->format($item, true);
        $this->assertStringContainsString('Cells &amp; membranes', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('<li>TF</li>', $html);
        $this->assertStringContainsString('/mod/interactivebook/questions.php?', $html);

        // Out of edit mode, a teacher gets the practice quiz like a learner.
        $html = $items->format($item, false);
        $this->assertStringContainsString('name="action" value="start"', $html);
        $this->assertStringNotContainsString('<li>TF</li>', $html);

        // A learner never gets the summary, even if asked for edit mode.
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $html = $items->format($item, true);
        $this->assertStringContainsString(get_string('practicequestioncount', 'mod_interactivebook', 2), $html);
        $this->assertStringNotContainsString('questions.php', $html);

        // Once started, the questions show inline in a form, each with a Check button.
        $quiz = $this->manager()->get_for_item($item->id);
        $attempt = (new attempts($this->book, $this->context))->start($quiz->id, $student->id);
        $html = $items->format($item);
        $this->assertStringContainsString('name="attemptid" value="' . $attempt->id . '"', $html);
        $this->assertStringContainsString('name="slots" value="1,2"', $html);
        $this->assertStringContainsString('id="question-' . $attempt->uniqueid . '-1"', $html);
        $this->assertStringContainsString(get_string('check', 'question'), $html);
        $this->assertStringContainsString(get_string('startagain', 'mod_interactivebook'), $html);

        // Without the capability to try quizzes, only the name shows.
        $role = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->role_assign($role, $student->id, $this->context->id);
        assign_capability('mod/interactivebook:attempt', CAP_PROHIBIT, $role, $this->context->id);
        $html = $items->format($item);
        $this->assertStringContainsString(get_string('cannotattempt', 'mod_interactivebook'), $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function test_format_standalone(): void {
        [$tf] = $this->questions;
        $item = $this->generator->create_quiz_item([
            'chapterid' => $this->chapter->id,
            'name' => 'Final check',
            'questionids' => [$tf->id],
            'standalone' => 1,
        ]);
        $items = new items($this->book, $this->context);
        $pageurl = quizzes::page_url($this->context, $item)->out();

        // Teachers in edit mode see the questions and a note that the quiz has its own page.
        $html = $items->format($item, true);
        $this->assertStringContainsString('<li>TF</li>', $html);
        $this->assertStringContainsString(get_string('quizstandaloneinfo', 'mod_interactivebook'), $html);

        // Learners see a link to the quiz's page, and no way to start it in the chapter.
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        (new attempts($this->book, $this->context))->start($this->manager()->get_for_item($item->id)->id, $student->id);
        $html = $items->format($item);
        $this->assertStringContainsString('Final check', $html);
        $this->assertStringContainsString($pageurl, $html);
        $this->assertStringContainsString(get_string('openquiz', 'mod_interactivebook'), $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('id="question-', $html);
    }

    /**
     * Deleting a quiz item, its chapter or the book removes the quiz, its slots and its
     * question references, and leaves the questions in their bank.
     */
    public function test_delete(): void {
        global $DB;
        [$tf, $sa, $num] = $this->questions;
        $first = $this->generator->create_quiz_item(['chapterid' => $this->chapter->id, 'questionids' => [$tf->id]]);
        $second = $this->generator->create_quiz_item(['chapterid' => $this->chapter->id, 'questionids' => [$sa->id]]);
        $other = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $this->generator->create_quiz_item(['chapterid' => $other->id, 'questionids' => [$num->id]]);
        $refs = fn() => $DB->count_records('question_references', ['usingcontextid' => $this->context->id]);
        $this->assertEquals(3, $refs());

        (new items($this->book, $this->context))->delete($first->id);
        $this->assertEquals(2, $refs());
        $this->assertFalse($DB->record_exists(quizzes::TABLE, ['itemid' => $first->id]));

        (new chapters($this->book, $this->context))->delete($this->chapter->id);
        $this->assertEquals(1, $refs());
        $this->assertFalse($DB->record_exists(quizzes::TABLE, ['itemid' => $second->id]));

        course_delete_module($this->book->cmid);
        $this->assertEquals(0, $DB->count_records('question_references', ['component' => 'mod_interactivebook']));
        $this->assertEquals(0, $DB->count_records(quizzes::SLOTS));
        $this->assertEquals(0, $DB->count_records(quizzes::TABLE));
        $this->assertTrue($DB->record_exists('question', ['id' => $num->id]));
    }

    /**
     * Quizzes in other books cannot be reached through this one.
     */
    public function test_other_books_are_rejected(): void {
        $other = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $otherchapter = $this->generator->create_chapter(['bookid' => $other->id]);
        $otheritem = $this->generator->create_quiz_item(['chapterid' => $otherchapter->id]);
        $otherquiz = (new quizzes($other, \context_module::instance($other->cmid)))->get_for_item($otheritem->id);

        $this->expectException(\dml_missing_record_exception::class);
        $this->manager()->add_question($otherquiz->id, $this->questions[0]->id);
    }
}
