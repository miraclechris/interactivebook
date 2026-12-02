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

namespace mod_interactivebook;

/**
 * Tests that an interactive book survives backup and restore.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_interactivebook_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_interactivebook_activity_structure_step::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Duplicating the activity (a backup and restore) copies its settings.
     */
    public function test_duplicate_module(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('interactivebook', [
            'course' => $course->id,
            'name' => 'Cell biology',
            'intro' => '<p>Read chapter one first.</p>',
        ]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $generator->create_chapter(['bookid' => $book->id, 'title' => 'Cells']);
        $generator->create_chapter(['bookid' => $book->id, 'title' => 'Membranes', 'subchapter' => 1, 'hidden' => 1]);
        $cm = get_fast_modinfo($course)->get_cm($book->cmid);

        $newcm = duplicate_module($course, $cm);

        $copy = $DB->get_record('interactivebook', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertNotEquals($book->id, $copy->id);
        $this->assertSame('Cell biology (copy)', $copy->name);
        $this->assertSame('<p>Read chapter one first.</p>', $copy->intro);

        $chapters = array_values($DB->get_records('interactivebook_chapters', ['bookid' => $copy->id], 'sortorder'));
        $this->assertCount(2, $chapters);
        $this->assertSame('Cells', $chapters[0]->title);
        $this->assertSame('Membranes', $chapters[1]->title);
        $this->assertEquals(1, $chapters[1]->subchapter);
        $this->assertEquals(1, $chapters[1]->hidden);
        $this->assertEquals(2, $DB->count_records('interactivebook_chapters', ['bookid' => $book->id]));
    }
}
