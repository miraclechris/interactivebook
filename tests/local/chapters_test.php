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
 * Tests for the chapter manager.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(chapters::class)]
final class chapters_test extends \advanced_testcase {
    /**
     * Creates a book and returns its chapter manager.
     *
     * @return chapters
     */
    protected function create_manager(): chapters {
        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $course->id]);
        return new chapters($book, \context_module::instance($book->cmid));
    }

    /**
     * Returns the titles of a list of chapters, in order.
     *
     * @param \stdClass[] $chapters The chapters.
     * @return string[]
     */
    protected function titles(array $chapters): array {
        return array_values(array_map(fn($c) => $c->title, $chapters));
    }

    /**
     * Builds a book with chapters A (subchapters A1, A2), B, C (subchapter C1).
     *
     * @param chapters $manager The manager to fill.
     * @return \stdClass[] The chapters keyed by title.
     */
    protected function build_book(chapters $manager): array {
        $made = [];
        foreach ([['A', false], ['A1', true], ['A2', true], ['B', false], ['C', false], ['C1', true]] as [$title, $sub]) {
            $made[$title] = $manager->add($title, $sub);
        }
        return $made;
    }

    /**
     * Chapters are added at the end, and the first chapter is always top level.
     */
    public function test_add(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();

        $sink = $this->redirectEvents();
        $first = $manager->add('Intro', true);
        $second = $manager->add('Cells', true);
        $events = $sink->get_events();
        $sink->close();

        $this->assertEquals(0, $first->subchapter);
        $this->assertEquals(1, $second->subchapter);
        $this->assertSame(['Intro', 'Cells'], $this->titles($manager->get_all()));
        $this->assertCount(2, $events);
        $this->assertInstanceOf(\mod_interactivebook\event\chapter_created::class, $events[0]);
        $this->assertEquals($first->id, $events[0]->objectid);
    }

    /**
     * Numbers follow the chapter and subchapter structure.
     */
    public function test_get_numbers(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $this->build_book($manager);

        $numbers = chapters::get_numbers($manager->get_all());
        $this->assertSame(['1', '1.1', '1.2', '2', '3', '3.1'], array_values($numbers));
    }

    /**
     * A top-level chapter moves together with its subchapters.
     */
    public function test_move_chapter_with_subchapters(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $made = $this->build_book($manager);

        $this->assertTrue($manager->move($made['A']->id, false));
        $this->assertSame(['B', 'A', 'A1', 'A2', 'C', 'C1'], $this->titles($manager->get_all()));

        $this->assertTrue($manager->move($made['C']->id, true));
        $this->assertSame(['B', 'C', 'C1', 'A', 'A1', 'A2'], $this->titles($manager->get_all()));
    }

    /**
     * A subchapter moves alone and can never become the first chapter.
     */
    public function test_move_subchapter(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $made = $this->build_book($manager);

        $this->assertTrue($manager->move($made['A2']->id, true));
        $this->assertSame(['A', 'A2', 'A1', 'B', 'C', 'C1'], $this->titles($manager->get_all()));

        $this->assertFalse($manager->move($made['A2']->id, true));
        $this->assertSame(['A', 'A2', 'A1', 'B', 'C', 'C1'], $this->titles($manager->get_all()));
    }

    /**
     * Moving past either end of the book changes nothing.
     */
    public function test_move_at_edges(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $made = $this->build_book($manager);

        $this->assertFalse($manager->move($made['A']->id, true));
        $this->assertFalse($manager->move($made['C']->id, false));
        $this->assertFalse($manager->move($made['C1']->id, false));
        $this->assertSame(['A', 'A1', 'A2', 'B', 'C', 'C1'], $this->titles($manager->get_all()));
    }

    /**
     * Deleting a chapter deletes its subchapters, and the order closes up.
     */
    public function test_delete(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $made = $this->build_book($manager);

        $deleted = $manager->delete($made['A']->id);
        $this->assertEqualsCanonicalizing([$made['A']->id, $made['A1']->id, $made['A2']->id], $deleted);
        $this->assertSame(['B', 'C', 'C1'], $this->titles($manager->get_all()));
        $this->assertSame([1, 2, 3], array_values(array_map(fn($c) => (int) $c->sortorder, $manager->get_all())));

        $manager->delete($made['C1']->id);
        $this->assertSame(['B', 'C'], $this->titles($manager->get_all()));
    }

    /**
     * Turning the first chapter into a subchapter is not allowed.
     */
    public function test_update_keeps_first_chapter_top_level(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $made = $this->build_book($manager);

        $updated = $manager->update($made['A']->id, 'Introduction', true);
        $this->assertSame('Introduction', $updated->title);
        $this->assertEquals(0, $updated->subchapter);

        $updated = $manager->update($made['B']->id, 'B', true);
        $this->assertEquals(1, $updated->subchapter);
        $this->assertSame(['1', '1.1', '1.2', '1.3', '2', '2.1'], array_values(chapters::get_numbers($manager->get_all())));
    }

    /**
     * Hiding a chapter hides its subchapters from learners but not from teachers.
     */
    public function test_visibility(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $made = $this->build_book($manager);

        $manager->set_hidden($made['A']->id, true);
        $manager->set_hidden($made['C1']->id, true);

        $this->assertSame(['B', 'C'], $this->titles($manager->get_visible(false)));
        $this->assertCount(6, $manager->get_visible(true));

        $manager->set_hidden($made['A']->id, false);
        $this->assertSame(['A', 'A1', 'A2', 'B', 'C'], $this->titles($manager->get_visible(false)));
    }

    /**
     * A chapter from another book cannot be fetched or changed.
     */
    public function test_get_rejects_other_books(): void {
        $this->resetAfterTest();
        $manager = $this->create_manager();
        $other = $this->create_manager();
        $chapter = $other->add('Not yours');

        $this->expectException(\dml_missing_record_exception::class);
        $manager->delete($chapter->id);
    }
}
