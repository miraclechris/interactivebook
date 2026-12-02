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

    /**
     * An H5P package is stored with its item and shown with the core player.
     */
    public function test_save_and_format_h5p(): void {
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $text = $this->generator->create_text_item(['chapterid' => $chapter->id]);
        $item = $this->generator->create_h5p_item(['chapterid' => $chapter->id]);

        $this->assertSame(items::TYPE_H5P, $item->type);
        $this->assertEquals(2, $item->sortorder);
        $this->assertGreaterThan($text->sortorder, $item->sortorder);

        $manager = $this->manager();
        $file = $manager->get_h5p_file($item);
        $this->assertSame('ipsums.h5p', $file->get_filename());

        $html = $manager->format($item);
        $this->assertStringContainsString('/h5p/embed.php', $html);
        $this->assertStringContainsString(
            rawurlencode('/pluginfile.php/' . $this->context->id . '/mod_interactivebook/item/' . $item->id . '/ipsums.h5p'),
            $html
        );
    }

    /**
     * Replacing a package keeps one file, and the item shows a notice if the file goes missing.
     */
    public function test_replace_h5p_and_missing_file(): void {
        global $CFG, $USER;
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $item = $this->generator->create_h5p_item(['chapterid' => $chapter->id]);
        $manager = $this->manager();

        // The edit form starts from a draft copy of the current package; swap it for another one.
        $data = $manager->prepare_h5p_form($chapter->id, $item);
        $usercontext = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $fs->delete_area_files($usercontext->id, 'user', 'draft', $data->package);
        $fs->create_file_from_pathname([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $data->package,
            'filepath' => '/',
            'filename' => 'drag.h5p',
        ], $CFG->dirroot . '/h5p/tests/fixtures/drag.h5p');

        $updated = $manager->save_h5p($chapter->id, $data, $item->id);
        $this->assertEquals($item->id, $updated->id);
        $this->assertSame('drag.h5p', $manager->get_h5p_file($updated)->get_filename());
        $this->assertCount(1, $fs->get_area_files($this->context->id, 'mod_interactivebook', 'item', $item->id, 'id', false));

        $fs->delete_area_files($this->context->id, 'mod_interactivebook', 'item', $item->id);
        $this->assertStringContainsString(get_string('h5pmissing', 'mod_interactivebook'), $manager->format($updated));
    }

    /**
     * Deleting an H5P item removes its package and the content core H5P deployed from it.
     */
    public function test_delete_h5p_removes_deployed_content(): void {
        global $DB;
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $item = $this->generator->create_h5p_item(['chapterid' => $chapter->id]);
        $manager = $this->manager();

        // Deploy the package the way the player does on first view.
        $file = $manager->get_h5p_file($item);
        $config = (object) ['frame' => 1, 'export' => 0, 'embed' => 0, 'copyright' => 0];
        $messages = new \stdClass();
        \core_h5p\api::create_content_from_pluginfile_url(
            \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                'mod_interactivebook',
                'item',
                $item->id,
                '/',
                'ipsums.h5p'
            )->out(false),
            $config,
            new \core_h5p\factory(),
            $messages
        );
        $this->assertEquals(1, $DB->count_records('h5p', ['pathnamehash' => $file->get_pathnamehash()]));

        $manager->delete($item->id);

        $this->assertEquals(0, $DB->count_records('h5p', ['pathnamehash' => $file->get_pathnamehash()]));
        $this->assertTrue(get_file_storage()->is_area_empty($this->context->id, 'mod_interactivebook', 'item', $item->id));
    }

    /**
     * A link shows the activity and the learner's completion status, which updates when they complete it.
     */
    public function test_link_card_shows_status(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $course->id]);
        $assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'name' => 'Essay: cells & membranes',
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);
        $chapter = $this->generator->create_chapter(['bookid' => $book->id]);
        $item = $this->generator->create_link_item(['chapterid' => $chapter->id, 'linkcmid' => $assign->cmid]);
        $this->assertSame(items::TYPE_LINK, $item->type);
        $this->assertEquals($assign->cmid, $item->linkcmid);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $manager = new items($book, \context_module::instance($book->cmid));

        $html = $manager->format($item);
        $this->assertStringContainsString('Essay: cells &amp; membranes', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('/mod/assign/view.php?id=' . $assign->cmid, $html);
        $this->assertStringContainsString(get_string('linktodo', 'mod_interactivebook'), $html);

        $cm = get_fast_modinfo($course)->get_cm($assign->cmid);
        (new \completion_info($course))->set_module_viewed($cm);
        $html = $manager->format($item);
        $this->assertStringContainsString(get_string('linkdone', 'mod_interactivebook'), $html);
    }

    /**
     * Learners see nothing for a hidden or deleted activity; editors see why.
     */
    public function test_link_hidden_and_missing(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'visible' => 0]);
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $item = $this->generator->create_link_item(['chapterid' => $chapter->id, 'linkcmid' => $assign->cmid]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $manager = $this->manager();

        $this->assertStringContainsString(get_string('linkhidden', 'mod_interactivebook'), $manager->format($item));
        $this->setUser($student);
        $this->assertSame('', $manager->format($item));

        $this->setAdminUser();
        course_delete_module($assign->cmid);
        $this->assertStringContainsString(get_string('linkmissing', 'mod_interactivebook'), $manager->format($item));
        $this->setUser($student);
        $this->assertSame('', $manager->format($item));
    }

    /**
     * Only other activities in the same course can be linked.
     */
    public function test_link_targets_are_checked(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $this->course->id]);
        $othercourse = $this->getDataGenerator()->create_course();
        $elsewhere = $this->getDataGenerator()->create_module('assign', ['course' => $othercourse->id]);
        $chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
        $manager = $this->manager();

        $this->assertSame([(int) $assign->cmid], array_keys($manager->get_linkable_activities()));
        $this->assertArrayNotHasKey($label->cmid, $manager->get_linkable_activities());

        foreach ([$this->book->cmid, $elsewhere->cmid, $label->cmid] as $cmid) {
            try {
                $manager->save_link($chapter->id, (object) ['linkcmid' => $cmid]);
                $this->fail("Activity $cmid should not be linkable");
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidlink', $e->errorcode);
            }
        }
    }
}
