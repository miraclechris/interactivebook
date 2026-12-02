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
 * Tests for the content item manager and the file callback.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(items::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_pluginfile')]
final class items_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The module context. */
    protected \context_module $context;

    /** @var \mod_interactivebook_generator The plugin generator. */
    protected \mod_interactivebook_generator $generator;

    /**
     * Creates a course and a book for each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
    }

    /**
     * Returns a manager for the test book.
     *
     * @return items
     */
    protected function manager(): items {
        return new items($this->book, $this->context);
    }

    /**
     * Creates a draft file for the current user, as the editor would.
     *
     * @param string $filename The file name.
     * @return array [draft item id, draft URL of the file]
     */
    protected function create_draft_file(string $filename): array {
        global $USER;
        $usercontext = \context_user::instance($USER->id);
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], 'File content');
        $url = \moodle_url::make_draftfile_url($draftid, '/', $filename)->out(false);
        return [$draftid, $url];
    }

    /**
     * Text items are added in order and keep their embedded files.
     */
    public function test_save_text_with_file(): void {
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        [$draftid, $url] = $this->create_draft_file('diagram.png');

        $item = $this->generator->create_text_item([
            'chapterid' => $chapter->id,
            'content' => '<p>See <img src="' . $url . '" alt="Cell diagram"></p>',
            'draftitemid' => $draftid,
        ]);
        $second = $this->generator->create_text_item(['chapterid' => $chapter->id]);

        $this->assertEquals(1, $item->sortorder);
        $this->assertEquals(2, $second->sortorder);
        $this->assertStringContainsString('@@PLUGINFILE@@/diagram.png', $item->content);

        $files = get_file_storage()->get_area_files($this->context->id, 'mod_interactivebook', 'item', $item->id, 'id', false);
        $this->assertCount(1, $files);

        $html = $this->manager()->format($item);
        $this->assertStringContainsString('/pluginfile.php/' . $this->context->id . '/mod_interactivebook/item/' . $item->id .
            '/diagram.png', $html);
    }

    /**
     * Existing text can be edited in place.
     */
    public function test_update_text(): void {
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $item = $this->generator->create_text_item(['chapterid' => $chapter->id, 'content' => '<p>Old</p>']);

        $formdata = (object) ['content_editor' => ['text' => '<p>New</p>', 'format' => FORMAT_HTML, 'itemid' => 0]];
        $updated = $this->manager()->save_text($chapter->id, $formdata, $item->id);

        $this->assertEquals($item->id, $updated->id);
        $this->assertSame('<p>New</p>', $this->manager()->get($item->id)->content);
    }

    /**
     * Items move within their chapter and close up when one is deleted, taking its files with it.
     */
    public function test_move_and_delete(): void {
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        [$draftid, $url] = $this->create_draft_file('notes.txt');
        $a = $this->generator->create_text_item([
            'chapterid' => $chapter->id,
            'content' => '<a href="' . $url . '">A</a>',
            'draftitemid' => $draftid,
        ]);
        $b = $this->generator->create_text_item(['chapterid' => $chapter->id, 'content' => 'B']);
        $c = $this->generator->create_text_item(['chapterid' => $chapter->id, 'content' => 'C']);
        $manager = $this->manager();

        $this->assertTrue($manager->move($c->id, true));
        $this->assertFalse($manager->move($a->id, true));
        $this->assertSame([$a->id, $c->id, $b->id], array_keys($manager->get_for_chapter($chapter->id)));

        $manager->delete($a->id);
        $remaining = $manager->get_for_chapter($chapter->id);
        $this->assertSame([$c->id, $b->id], array_keys($remaining));
        $this->assertSame([1, 2], array_values(array_map(fn($i) => (int) $i->sortorder, $remaining)));
        $this->assertTrue(get_file_storage()->is_area_empty($this->context->id, 'mod_interactivebook', 'item', $a->id));
    }

    /**
     * Deleting a chapter deletes its content.
     */
    public function test_delete_chapter_deletes_items(): void {
        global $DB;
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $this->generator->create_text_item(['chapterid' => $chapter->id]);

        (new chapters($this->book, $this->context))->delete($chapter->id);

        $this->assertFalse($DB->record_exists(items::TABLE, ['chapterid' => $chapter->id]));
    }

    /**
     * Items and chapters of another book cannot be reached through this one.
     */
    public function test_other_books_are_rejected(): void {
        $other = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $otherchapter = $this->generator->create_chapter(['bookid' => $other->id]);
        $otheritem = $this->generator->create_text_item(['chapterid' => $otherchapter->id]);

        try {
            $this->manager()->get($otheritem->id);
            $this->fail('An item of another book was returned');
        } catch (\dml_missing_record_exception $e) {
            $this->assertInstanceOf(\dml_missing_record_exception::class, $e);
        }

        $this->expectException(\dml_missing_record_exception::class);
        $this->manager()->get_for_chapter($otherchapter->id);
    }

    /**
     * Files in a hidden chapter are not served to learners, and other file areas are refused.
     */
    public function test_pluginfile_refuses_hidden_and_unknown(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/interactivebook/lib.php');

        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id, 'hidden' => 1]);
        [$draftid, $url] = $this->create_draft_file('secret.txt');
        $item = $this->generator->create_text_item([
            'chapterid' => $chapter->id,
            'content' => '<a href="' . $url . '">Secret</a>',
            'draftitemid' => $draftid,
        ]);

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $cm = get_coursemodule_from_id('interactivebook', $this->book->cmid);

        $serve = fn(string $area, int $itemid) => interactivebook_pluginfile(
            $this->course,
            $cm,
            $this->context,
            $area,
            [$itemid, 'secret.txt'],
            false
        );
        $this->assertFalse($serve('item', $item->id));
        $this->assertFalse($serve('other', $item->id));
        $this->assertFalse($serve('item', 999999));
    }
}
