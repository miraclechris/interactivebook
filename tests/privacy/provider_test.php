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

namespace mod_interactivebook\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_interactivebook\local\attempts;

/**
 * Tests for the privacy provider.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The quiz. */
    protected \stdClass $quiz;

    /** @var \stdClass[] Two learners, each with an attempt. */
    protected array $students;

    /** @var \stdClass[] Their attempts, keyed like $students. */
    protected array $attempts;

    /**
     * Creates a book with a one-question quiz, and two learners who have tried it.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->book = $generator->create_module('interactivebook', ['course' => $course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $bookgenerator = $generator->get_plugin_generator('mod_interactivebook');
        $chapter = $bookgenerator->create_chapter(['bookid' => $this->book->id]);

        $qbank = $generator->create_module('qbank', ['course' => $course->id]);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        $item = $bookgenerator->create_quiz_item([
            'chapterid' => $chapter->id,
            'name' => 'Cells check',
            'questionids' => [$question->id],
        ]);
        $this->quiz = $DB->get_record('interactivebook_quizzes', ['itemid' => $item->id]);

        $manager = new attempts($this->book, $this->context);
        foreach (['a', 'b'] as $key) {
            $this->students[$key] = $generator->create_and_enrol($course, 'student');
            $this->attempts[$key] = $manager->start($this->quiz->id, $this->students[$key]->id);
        }
    }

    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('mod_interactivebook'))->get_collection();
        $this->assertCount(3, $items);
    }

    public function test_a_learner_with_only_an_override_is_found_exported_and_deleted(): void {
        global $DB;
        $course = get_course($this->book->course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $generator->create_override(['quizid' => $this->quiz->id, 'userid' => $learner->id, 'maxattempts' => 5]);

        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($learner->id)->get_contextids());
        $userlist = new userlist($this->context, 'mod_interactivebook');
        provider::get_users_in_context($userlist);
        $this->assertContains((int) $learner->id, array_map('intval', $userlist->get_userids()));

        $this->export_context_data_for_user($learner->id, $this->context, 'mod_interactivebook');
        $data = writer::with_context($this->context)->get_data(
            ['Cells check (' . $this->quiz->id . ')', get_string('overrides', 'mod_interactivebook')]
        );
        $this->assertEquals(5, $data->maxattempts);

        provider::delete_data_for_user(new approved_contextlist($learner, 'mod_interactivebook', [$this->context->id]));
        $this->assertFalse($DB->record_exists('interactivebook_overrides', ['userid' => $learner->id]));
    }

    public function test_contexts_and_users(): void {
        $other = $this->getDataGenerator()->create_user();
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($this->students['a']->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid($other->id)->get_contextids());

        $userlist = new userlist($this->context, 'mod_interactivebook');
        provider::get_users_in_context($userlist);
        $expected = [$this->students['a']->id, $this->students['b']->id];
        $actual = $userlist->get_userids();
        sort($expected);
        sort($actual);
        $this->assertEquals($expected, $actual);
    }

    public function test_export_user_data(): void {
        $this->export_context_data_for_user($this->students['a']->id, $this->context, 'mod_interactivebook');
        $writer = writer::with_context($this->context);
        $this->assertTrue($writer->has_any_data());
        $subcontext = ['Cells check (' . $this->quiz->id . ')', get_string('quizattempt', 'mod_interactivebook', 1)];
        $data = $writer->get_data($subcontext);
        $this->assertEquals(attempts::IN_PROGRESS, $data->state);
        $this->assertNotEmpty($writer->get_data(array_merge($subcontext, [get_string('questions', 'core_question'), 1])));
    }

    public function test_delete_data_for_user(): void {
        global $DB;
        $user = $this->students['a'];
        provider::delete_data_for_user(new approved_contextlist($user, 'mod_interactivebook', [$this->context->id]));
        $this->assertFalse($DB->record_exists('interactivebook_attempts', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $this->attempts['a']->uniqueid]));
        $this->assertTrue($DB->record_exists('interactivebook_attempts', ['userid' => $this->students['b']->id]));
    }

    public function test_delete_data_for_users(): void {
        global $DB;
        provider::delete_data_for_users(
            new approved_userlist($this->context, 'mod_interactivebook', [$this->students['b']->id])
        );
        $this->assertTrue($DB->record_exists('interactivebook_attempts', ['userid' => $this->students['a']->id]));
        $this->assertFalse($DB->record_exists('interactivebook_attempts', ['userid' => $this->students['b']->id]));
    }

    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertFalse($DB->record_exists('interactivebook_attempts', []));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $this->attempts['b']->uniqueid]));
    }
}
