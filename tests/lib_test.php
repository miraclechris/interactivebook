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
 * Tests for the core callbacks in lib.php.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_supports')]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_add_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_update_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_delete_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('interactivebook_view')]
final class lib_test extends \advanced_testcase {
    /**
     * Loads lib.php, which core does not autoload.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/interactivebook/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * An instance can be created, updated and deleted.
     */
    public function test_instance_lifecycle(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('interactivebook', [
            'course' => $course->id,
            'name' => 'Chemistry basics',
        ]);

        $record = $DB->get_record('interactivebook', ['id' => $book->id], '*', MUST_EXIST);
        $this->assertSame('Chemistry basics', $record->name);
        $this->assertEquals($course->id, $record->course);
        $this->assertGreaterThan(0, $record->timecreated);

        $data = (object) [
            'instance' => $book->id,
            'name' => 'Organic chemistry',
            'intro' => '',
            'introformat' => FORMAT_HTML,
        ];
        $this->assertTrue(interactivebook_update_instance($data));
        $this->assertSame('Organic chemistry', $DB->get_field('interactivebook', 'name', ['id' => $book->id]));

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $generator->create_chapter(['bookid' => $book->id]);

        course_delete_module($book->cmid);
        $this->assertFalse($DB->record_exists('interactivebook', ['id' => $book->id]));
        $this->assertFalse($DB->record_exists('interactivebook_chapters', ['bookid' => $book->id]));
    }

    /**
     * Deleting an instance that does not exist reports failure.
     */
    public function test_delete_missing_instance(): void {
        $this->resetAfterTest();
        $this->assertFalse(interactivebook_delete_instance(-1));
    }

    /**
     * Viewing triggers the event and marks view completion.
     */
    public function test_view_triggers_event_and_completion(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        $CFG->enablecompletion = 1;

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $book = $this->getDataGenerator()->create_module('interactivebook', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => COMPLETION_VIEW_REQUIRED,
        ]);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id);
        $context = \context_module::instance($cm->id);
        $this->setUser($student);

        $sink = $this->redirectEvents();
        interactivebook_view($book, $course, $cm, $context);
        $events = $sink->get_events();
        $sink->close();

        $viewed = array_filter($events, fn($e) => $e instanceof event\course_module_viewed);
        $this->assertCount(1, $viewed);
        $event = reset($viewed);
        $this->assertEquals($context, $event->get_context());
        $this->assertEquals($book->id, $event->objectid);

        $completion = new \completion_info($course);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm)->completionstate);
    }

    /**
     * The activity reports the features the design relies on.
     */
    public function test_supports(): void {
        $this->assertTrue(interactivebook_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertTrue(interactivebook_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertFalse(interactivebook_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertSame(MOD_PURPOSE_INTERACTIVECONTENT, interactivebook_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(interactivebook_supports('nonexistent_feature'));
    }
}
