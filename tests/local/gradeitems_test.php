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
 * SPIKE: proves a book can own one gradebook item per quiz, through the whole activity lifecycle.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(gradeitems::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_delete_instance')]
final class gradeitems_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \stdClass A student. */
    protected \stdClass $student;

    /**
     * Creates a course, a book and a student for each test.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Returns the book's grade items as itemnumber => name.
     *
     * @param int $bookid The book instance id.
     * @param int|null $courseid The course, or null for the test course.
     * @return string[]
     */
    protected function item_names(int $bookid, ?int $courseid = null): array {
        $book = (object) ['id' => $bookid, 'course' => $courseid ?? $this->course->id];
        return array_map(fn($item) => $item->itemname, (new gradeitems($book))->get_all());
    }

    /**
     * Saves the book's settings the way the settings page does.
     *
     * The page loads get_moduleinfo_data() into the form and saves what the form returns. The
     * book's form has no grade fields (FEATURE_GRADE_HAS_GRADE and FEATURE_GRADE_OUTCOMES are
     * false), so the gradecat and gradepass values that get_moduleinfo_data() adds never come back.
     * Pass $keepgradefields to call the API with them, as a script might.
     *
     * @param bool $keepgradefields True to pass the grade fields through to update_moduleinfo().
     * @return void
     */
    protected function save_book_settings(bool $keepgradefields = false): void {
        $cm = get_coursemodule_from_id('interactivebook', $this->book->cmid);
        $data = get_moduleinfo_data($cm, $this->course)[3];
        if (!$keepgradefields) {
            unset($data->gradecat, $data->gradepass);
        }
        $data->name = 'Renamed book';
        $data->introeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
        update_moduleinfo($cm, $data, $this->course);
    }

    /**
     * Finding 1: items numbered 1 to 999 must be declared in a grades\gradeitems class, or saving
     * the book's settings fails. A declared list cannot follow quizzes that teachers add.
     */
    public function test_low_itemnumbers_break_the_settings_form(): void {
        grade_update(
            'mod/interactivebook',
            $this->course->id,
            'mod',
            'interactivebook',
            $this->book->id,
            1,
            null,
            ['itemname' => 'Quiz numbered 1']
        );

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessageMatches('/Unknown itemnumber mapping for 1 in mod_interactivebook/');
        $this->save_book_settings();
    }

    /**
     * Finding 2: from 1000 up, a book holds any number of items, each graded on its own, and
     * the gradebook keeps a teacher's changes when quizzes or settings are saved.
     */
    public function test_many_items_are_graded_separately(): void {
        $manager = new gradeitems($this->book);
        $first = $manager->create('Cells quiz', 10);
        $second = $manager->create('Membranes quiz', 20);
        $third = $manager->create('Final quiz', 50);
        $this->assertSame([1000, 1001, 1002], [$first, $second, $third]);

        $manager->set_grades($first, [$this->student->id => 7]);
        $manager->set_grades($third, [$this->student->id => 40]);

        $grades = grade_get_grades($this->course->id, 'mod', 'interactivebook', $this->book->id, $this->student->id);
        $this->assertCount(3, $grades->items);
        $this->assertEmpty($grades->outcomes);
        $this->assertEquals(7, $grades->items[$first]->grades[$this->student->id]->grade);
        $this->assertNull($grades->items[$second]->grades[$this->student->id]->grade);
        $this->assertEquals(40, $grades->items[$third]->grades[$this->student->id]->grade);
        $this->assertEquals(50, $grades->items[$third]->grademax);

        // A teacher moves one item into a category and hides it in the gradebook.
        $category = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id]);
        $item = $manager->get_all()[$second];
        $item->set_parent($category->id);
        $item->set_hidden(1);

        // Renaming the quiz and saving the book's settings keep those changes.
        $manager->update($second, 'Membranes quiz (revised)', 25);
        $this->save_book_settings();
        $item = $manager->get_all()[$second];
        $this->assertSame('Membranes quiz (revised)', $item->itemname);
        $this->assertEquals(25, $item->grademax);
        $this->assertEquals($category->id, $item->categoryid);
        $this->assertEquals(1, $item->hidden);

        // Risk: core maps every item from 1000 up to the same "gradecat" field. A script that
        // passes get_moduleinfo_data() straight back to update_moduleinfo() moves every quiz
        // item into one category. The settings page never does this.
        $this->save_book_settings(true);
        $this->assertNotEquals($category->id, $manager->get_all()[$second]->categoryid);

        // The course total counts every item, and regrading the course works.
        $this->assertTrue(grade_regrade_final_grades($this->course->id));
        $coursetotal = \grade_item::fetch_course_item($this->course->id);
        $this->assertEquals(47, \grade_grade::fetch(['itemid' => $coursetotal->id, 'userid' => $this->student->id])->finalgrade);

        // Deleting one quiz's item leaves the others.
        $manager->delete($first);
        $this->assertSame([1001 => 'Membranes quiz (revised)', 1002 => 'Final quiz'], $this->item_names($this->book->id));
        // A new item never reuses a number, so restored grade history cannot attach to the wrong quiz.
        $this->assertSame(1003, $manager->create('Extra quiz', 5));
    }

    /**
     * Finding 3: duplicating the book copies its items with the same numbers, and restoring the
     * course into a new course does the same, so quizzes can find their items by number.
     */
    public function test_items_survive_duplicate_and_restore(): void {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $manager = new gradeitems($this->book);
        $manager->create('Cells quiz', 10);
        $manager->create('Final quiz', 50);
        $expected = [1000 => 'Cells quiz', 1001 => 'Final quiz'];

        $newcm = duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($this->book->cmid));
        $this->assertSame($expected, $this->item_names($newcm->instance));
        $this->assertSame($expected, $this->item_names($this->book->id));

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $this->course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $restored = get_fast_modinfo($newcourseid)->get_instances_of('interactivebook');
        $this->assertCount(2, $restored);
        foreach ($restored as $cm) {
            $this->assertSame($expected, $this->item_names($cm->instance, $newcourseid));
        }
    }

    /**
     * Finding 4: resetting the course clears the grades and keeps the items; deleting the book
     * removes its items.
     */
    public function test_reset_and_delete(): void {
        $manager = new gradeitems($this->book);
        $itemnumber = $manager->create('Cells quiz', 10);
        $manager->set_grades($itemnumber, [$this->student->id => 7]);

        reset_course_userdata((object) ['id' => $this->course->id, 'reset_gradebook_grades' => 1]);
        $grades = grade_get_grades($this->course->id, 'mod', 'interactivebook', $this->book->id, $this->student->id);
        $this->assertCount(1, $grades->items);
        $this->assertNull($grades->items[$itemnumber]->grades[$this->student->id]->grade);

        course_delete_module($this->book->cmid);
        $this->assertSame([], $this->item_names($this->book->id));
    }
}
