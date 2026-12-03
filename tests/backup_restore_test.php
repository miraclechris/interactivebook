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
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_interactivebook_activity_task::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Duplicating the activity (a backup and restore) copies its settings, chapters, content and files.
     */
    public function test_duplicate_module(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('interactivebook', [
            'course' => $course->id,
            'name' => 'Cell biology',
            'intro' => '<p>Read chapter one first.</p>',
        ]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $cells = $generator->create_chapter(['bookid' => $book->id, 'title' => 'Cells']);
        $usercontext = \context_user::instance($USER->id);
        $draftid = file_get_unused_draft_itemid();
        $filerecord = [
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'cell.png',
        ];
        get_file_storage()->create_file_from_string($filerecord, 'Image');
        $imageurl = \moodle_url::make_draftfile_url($draftid, '/', 'cell.png')->out(false);
        $generator->create_text_item([
            'chapterid' => $cells->id,
            'content' => '<p>Cells</p><img src="' . $imageurl . '" alt="">',
            'draftitemid' => $draftid,
        ]);
        $generator->create_h5p_item(['chapterid' => $cells->id]);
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

        $items = array_values($DB->get_records('interactivebook_items', ['chapterid' => $chapters[0]->id], 'sortorder'));
        $this->assertCount(2, $items);
        $this->assertStringContainsString('@@PLUGINFILE@@/cell.png', $items[0]->content);
        $this->assertSame('h5p', $items[1]->type);
        $newcontext = \context_module::instance($newcm->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($newcontext->id, 'mod_interactivebook', 'item', $items[0]->id, 'id', false);
        $this->assertCount(1, $files);
        $files = $fs->get_area_files($newcontext->id, 'mod_interactivebook', 'item', $items[1]->id, 'id', false);
        $this->assertSame(['ipsums.h5p'], array_values(array_map(fn($f) => $f->get_filename(), $files)));
    }

    /**
     * Links follow the activities they point to: duplicating the book keeps them, and restoring
     * the course points them at the restored copies.
     */
    public function test_links_are_remapped(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Essay']);
        $book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $chapter = $generator->create_chapter(['bookid' => $book->id]);
        $generator->create_link_item(['chapterid' => $chapter->id, 'linkcmid' => $assign->cmid]);
        $linkcmid = function (int $bookid) use ($DB): int {
            return (int) $DB->get_field_sql(
                "SELECT i.linkcmid
                   FROM {interactivebook_items} i
                   JOIN {interactivebook_chapters} c ON c.id = i.chapterid
                  WHERE c.bookid = ?",
                [$bookid]
            );
        };

        // Duplicate the book: the link still points at the same assignment.
        $newcm = duplicate_module($course, get_fast_modinfo($course)->get_cm($book->cmid));
        $this->assertEquals($assign->cmid, $linkcmid($newcm->instance));

        // Back up the course and restore it as a new course: the link points at the new assignment.
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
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

        $modinfo = get_fast_modinfo($newcourseid);
        $assigns = $modinfo->get_instances_of('assign');
        $newassign = reset($assigns);
        foreach ($modinfo->get_instances_of('interactivebook') as $restoredbook) {
            $this->assertEquals($newassign->id, $linkcmid($restoredbook->instance));
        }

        // Restore just the book into another course: the assignment is not there, so the link is cleared.
        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $book->cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();

        $othercourse = $this->getDataGenerator()->create_course();
        $rc = new \restore_controller(
            $backupid,
            $othercourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $books = get_fast_modinfo($othercourse->id)->get_instances_of('interactivebook');
        $restoredbook = reset($books);
        $this->assertEquals(0, $linkcmid($restoredbook->instance));
    }

    /**
     * Quizzes keep their questions: a duplicate uses the same bank questions, and a restored
     * course uses the restored bank's copies.
     */
    public function test_quiz_questions_are_kept(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $tf = $questiongenerator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'TF']);
        $sa = $questiongenerator->create_question('shortanswer', null, ['category' => $category->id, 'name' => 'SA']);

        $book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $chapter = $generator->create_chapter(['bookid' => $book->id]);
        $generator->create_quiz_item([
            'chapterid' => $chapter->id,
            'name' => 'Check',
            'questionids' => [$sa->id, $tf->id],
            'randomcategoryid' => $category->id,
            'shufflequestions' => 1,
            'reviewafter' => \mod_interactivebook\local\review_options::MARKS,
            'feedback' => [['mingrade' => 50, 'feedback' => 'Well done', 'feedbackformat' => FORMAT_HTML]],
        ]);

        $quizof = function (int $cmid): array {
            global $DB;
            $cm = get_coursemodule_from_id('interactivebook', $cmid);
            $book = $DB->get_record('interactivebook', ['id' => $cm->instance]);
            $manager = new \mod_interactivebook\local\quizzes($book, \context_module::instance($cmid));
            $item = $DB->get_record_sql(
                "SELECT i.* FROM {interactivebook_items} i JOIN {interactivebook_chapters} c ON c.id = i.chapterid
                  WHERE c.bookid = ? AND i.type = 'quiz'",
                [$book->id]
            );
            $quiz = $manager->get_for_item($item->id);
            $this->assertEquals(1, $quiz->shufflequestions);
            $this->assertEquals(\mod_interactivebook\local\review_options::MARKS, $quiz->reviewafter);
            $feedback = (new \mod_interactivebook\local\feedback(\context_module::instance($cmid)))->get_all((int) $quiz->id);
            $this->assertCount(1, $feedback);
            $this->assertSame('Well done', $feedback[0]->feedback);
            $this->assertEquals(50, $feedback[0]->mingrade);
            return [$quiz->name, array_values($manager->get_slots($quiz->id))];
        };

        // Duplicate: same name, same questions in the same order, from the same bank.
        $newcm = duplicate_module($course, get_fast_modinfo($course)->get_cm($book->cmid));
        [$name, $slots] = $quizof($newcm->id);
        $this->assertSame('Check', $name);
        $this->assertSame([(int) $sa->id, (int) $tf->id, 0], array_map(fn($s) => (int) $s->questionid, $slots));
        // The random question picks from the same category.
        $this->assertTrue($slots[2]->random);
        $this->assertEquals([$category->id], $slots[2]->filter['category']['values']);

        // Course restore: the questions come from the restored bank.
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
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

        $modinfo = get_fast_modinfo($newcourseid);
        $banks = $modinfo->get_instances_of('qbank');
        $newbankcontext = \context_module::instance(reset($banks)->id);
        foreach ($modinfo->get_instances_of('interactivebook') as $cm) {
            [$name, $slots] = $quizof($cm->id);
            $this->assertSame('Check', $name);
            $this->assertSame(['SA', 'TF', null], array_map(fn($s) => $s->name, $slots));
            foreach (array_slice($slots, 0, 2) as $slot) {
                $this->assertEquals($newbankcontext->id, $slot->contextid);
            }
            // The random question picks from the restored bank's copy of the category.
            $newcategoryid = $slots[2]->filter['category']['values'][0];
            $this->assertEquals($newbankcontext->id, $DB->get_field('question_categories', 'contextid', ['id' => $newcategoryid]));
        }
    }

    /**
     * A course backup with user data keeps learners' attempts and their answers.
     */
    public function test_attempts_are_kept_with_user_data(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $tf = $questiongenerator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'TF']);
        $book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $chapter = $generator->create_chapter(['bookid' => $book->id]);
        $item = $generator->create_quiz_item(['chapterid' => $chapter->id, 'questionids' => [$tf->id]]);
        $quiz = $DB->get_record('interactivebook_quizzes', ['itemid' => $item->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Extra time']);
        $generator->create_override(['quizid' => $quiz->id, 'userid' => $student->id, 'maxattempts' => 4]);
        $generator->create_override(['quizid' => $quiz->id, 'groupid' => $group->id, 'timelimit' => 1200]);

        $attempts = new \mod_interactivebook\local\attempts($book, \context_module::instance($book->cmid));
        $attempt = $attempts->start($quiz->id, $student->id);
        $quba = $attempts->load_usage($attempt);
        $attempts->process($attempt, $quba->prepare_simulated_post_data([1 => ['answer' => 1, '-submit' => 1]]));

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        // A same-site backup is a file: unpack it where the restore looks.
        $file = $bc->get_results()['backup_destination'];
        $backupid = 'interactivebook_attempts_' . $bc->get_backupid();
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $bc->destroy();
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $cms = get_fast_modinfo($newcourseid)->get_instances_of('interactivebook');
        $newcm = reset($cms);
        $newbook = $DB->get_record('interactivebook', ['id' => $newcm->instance]);
        $newattempts = new \mod_interactivebook\local\attempts($newbook, \context_module::instance($newcm->id));
        $newquizid = $DB->get_field_sql(
            "SELECT z.id FROM {interactivebook_quizzes} z
               JOIN {interactivebook_items} i ON i.id = z.itemid
               JOIN {interactivebook_chapters} c ON c.id = i.chapterid
              WHERE c.bookid = ?",
            [$newbook->id]
        );
        // Overrides are kept, pointing at the restored group.
        $this->assertEquals(4, $DB->get_field('interactivebook_overrides', 'maxattempts', [
            'quizid' => $newquizid,
            'userid' => $student->id,
        ]));
        $newgroupid = $DB->get_field('groups', 'id', ['courseid' => $newcourseid, 'name' => 'Extra time']);
        $this->assertEquals(1200, $DB->get_field('interactivebook_overrides', 'timelimit', [
            'quizid' => $newquizid,
            'groupid' => $newgroupid,
        ]));
        $restored = $newattempts->get_current($newquizid, $student->id);
        $this->assertNotNull($restored);
        $this->assertNotEquals($attempt->uniqueid, $restored->uniqueid);
        $newquba = $newattempts->load_usage($restored);
        $this->assertEquals(\question_state::$gradedright, $newquba->get_question_state(1));
        $this->assertSame('mod_interactivebook', $newquba->get_owning_component());
        $this->assertEquals(\context_module::instance($newcm->id)->id, $newquba->get_owning_context()->id);
    }
}
