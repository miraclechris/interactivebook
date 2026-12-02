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

namespace mod_interactivebook\output;

use mod_interactivebook\local\chapters;

/**
 * Tests for the reading page data.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(view_page::class)]
final class view_page_test extends \advanced_testcase {
    /**
     * The page links to the previous and next chapters and marks the current one.
     */
    public function test_navigation(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $first = $generator->create_chapter(['bookid' => $book->id, 'title' => 'Cells']);
        $second = $generator->create_chapter(['bookid' => $book->id, 'title' => 'Membranes', 'subchapter' => 1]);
        $third = $generator->create_chapter(['bookid' => $book->id, 'title' => 'Tissues']);

        $cm = get_fast_modinfo($course)->get_cm($book->cmid);
        $manager = new chapters($book, $cm->context);
        $visible = $manager->get_visible(true);

        $page = new view_page($cm, $visible, $visible[$second->id], false, true);
        $data = $page->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame('1.1', $data['chapter']['number']);
        $this->assertSame('Membranes', $data['chapter']['title']);
        $this->assertSame('1', $data['previous']['number']);
        $this->assertSame('2', $data['next']['number']);
        $this->assertTrue($data['toc'][1]['current']);
        $this->assertArrayNotHasKey('actions', $data['toc'][0]);

        $page = new view_page($cm, $visible, $visible[$first->id], true, true);
        $data = $page->export_for_template($PAGE->get_renderer('core'));
        $this->assertArrayNotHasKey('previous', $data);
        $this->assertCount(5, $data['toc'][0]['actions']);

        // The template renders, with edit controls and the next link.
        $html = $PAGE->get_renderer('core')->render($page);
        $this->assertStringContainsString('1.1. Membranes', $html);
        $this->assertStringContainsString('Move &quot;Tissues&quot; up', $html);
        $this->assertStringContainsString('Next: chapter 1.1', $html);

        $items = [(object) ['id' => 7, 'type' => 'text', 'html' => '<p>Cells are small.</p>']];
        $page = new view_page($cm, $visible, $visible[$first->id], true, true, $items);
        $data = $page->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['hasitems']);
        $this->assertCount(4, $data['items'][0]['actions']);
        $this->assertStringContainsString('<p>Cells are small.</p>', $PAGE->get_renderer('core')->render($page));

        $page = new view_page($cm, $visible, $visible[$third->id], false, false);
        $data = $page->export_for_template($PAGE->get_renderer('core'));
        $this->assertArrayNotHasKey('next', $data);
    }
}
