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

/**
 * Test data generator for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates interactive books and their chapters for PHPUnit and Behat tests.
 */
class mod_interactivebook_generator extends testing_module_generator {
    /** @var int Number of chapters created, used for default titles. */
    protected int $chaptercount = 0;

    /**
     * Resets the chapter counter between tests.
     *
     * @return void
     */
    public function reset() {
        $this->chaptercount = 0;
        parent::reset();
    }

    /**
     * Adds a chapter to the end of a book.
     *
     * @param array|stdClass $record Needs bookid. Optional: title, subchapter, hidden.
     * @return stdClass The chapter record.
     */
    public function create_chapter($record): stdClass {
        global $DB;

        $record = (object) (array) $record;
        if (empty($record->bookid)) {
            throw new coding_exception('The chapter generator needs a bookid');
        }
        $this->chaptercount++;

        $book = $DB->get_record('interactivebook', ['id' => $record->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, MUST_EXIST);
        $manager = new \mod_interactivebook\local\chapters($book, context_module::instance($cm->id));

        return $manager->add(
            $record->title ?? "Chapter {$this->chaptercount}",
            !empty($record->subchapter),
            !empty($record->hidden)
        );
    }

    /**
     * Adds a block of text to the end of a chapter.
     *
     * @param array|stdClass $record Needs chapterid. Optional: content (HTML).
     * @return stdClass The item record.
     */
    public function create_text_item($record): stdClass {
        global $DB;

        $record = (object) (array) $record;
        if (empty($record->chapterid)) {
            throw new coding_exception('The text item generator needs a chapterid');
        }

        $chapter = $DB->get_record('interactivebook_chapters', ['id' => $record->chapterid], '*', MUST_EXIST);
        $book = $DB->get_record('interactivebook', ['id' => $chapter->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, MUST_EXIST);
        $manager = new \mod_interactivebook\local\items($book, context_module::instance($cm->id));

        $formdata = (object) [
            'content_editor' => [
                'text' => $record->content ?? '<p>Some text</p>',
                'format' => FORMAT_HTML,
                'itemid' => $record->draftitemid ?? 0,
            ],
        ];
        return $manager->save_text($chapter->id, $formdata);
    }

    /**
     * Adds an H5P package to the end of a chapter.
     *
     * @param array|stdClass $record Needs chapterid. Optional: filepath (relative to dirroot), default a core fixture.
     * @return stdClass The item record.
     */
    public function create_h5p_item($record): stdClass {
        global $CFG, $DB, $USER;

        $record = (object) (array) $record;
        if (empty($record->chapterid)) {
            throw new coding_exception('The H5P item generator needs a chapterid');
        }
        $path = $CFG->dirroot . '/' . ($record->filepath ?? 'h5p/tests/fixtures/ipsums.h5p');

        $chapter = $DB->get_record('interactivebook_chapters', ['id' => $record->chapterid], '*', MUST_EXIST);
        $book = $DB->get_record('interactivebook', ['id' => $chapter->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, MUST_EXIST);
        $manager = new \mod_interactivebook\local\items($book, context_module::instance($cm->id));

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => basename($path),
        ], $path);

        return $manager->save_h5p($chapter->id, (object) ['package' => $draftid]);
    }

    /**
     * Adds a link to another activity to the end of a chapter.
     *
     * @param array|stdClass $record Needs chapterid and linkcmid.
     * @return stdClass The item record.
     */
    public function create_link_item($record): stdClass {
        global $DB;

        $record = (object) (array) $record;
        if (empty($record->chapterid) || empty($record->linkcmid)) {
            throw new coding_exception('The link item generator needs a chapterid and a linkcmid');
        }

        $chapter = $DB->get_record('interactivebook_chapters', ['id' => $record->chapterid], '*', MUST_EXIST);
        $book = $DB->get_record('interactivebook', ['id' => $chapter->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, MUST_EXIST);
        $manager = new \mod_interactivebook\local\items($book, context_module::instance($cm->id));

        return $manager->save_link($chapter->id, (object) ['linkcmid' => $record->linkcmid]);
    }

    /**
     * Adds a quiz to the end of a chapter, optionally with questions.
     *
     * @param array|stdClass $record Needs chapterid. Optional: name, questionids (in order), and the
     *     grading settings graded, behaviour, grade, maxattempts, grademethod and standalone, and sebconfigxml,
     *     the contents of a Safe Exam Browser configuration file.
     * @return stdClass The item record.
     */
    public function create_quiz_item($record): stdClass {
        global $DB;

        $record = (object) (array) $record;
        if (empty($record->chapterid)) {
            throw new coding_exception('The quiz item generator needs a chapterid');
        }
        $chapter = $DB->get_record('interactivebook_chapters', ['id' => $record->chapterid], '*', MUST_EXIST);
        $book = $DB->get_record('interactivebook', ['id' => $chapter->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, MUST_EXIST);
        $manager = new \mod_interactivebook\local\quizzes($book, context_module::instance($cm->id));

        $settings = (object) ['name' => $record->name ?? 'Quiz'];
        foreach (\mod_interactivebook\local\quizzes::SETTINGS as $field) {
            if (isset($record->$field)) {
                $settings->$field = $record->$field;
            }
        }
        foreach (['gradepass', 'feedback', 'sebconfigxml'] as $field) {
            if (isset($record->$field)) {
                $settings->$field = $record->$field;
            }
        }
        $item = $manager->save($chapter->id, $settings);
        $quiz = $manager->get_for_item($item->id);
        foreach ($record->questionids ?? [] as $questionid) {
            $manager->add_question($quiz->id, $questionid);
        }
        if (!empty($record->randomcategoryid)) {
            $manager->add_random_questions(
                $quiz->id,
                (int) $record->randomcategoryid,
                !empty($record->randomsubcategories),
                (int) ($record->randomcount ?? 1)
            );
        }
        return $item;
    }

    /**
     * Creates a quiz override for a user or group.
     *
     * @param array|stdClass $record quizid, userid or groupid, and any of timeopen, timeclose, timelimit
     *     and maxattempts.
     * @return stdClass The override.
     */
    public function create_override($record): stdClass {
        global $DB;
        $record = (object) (array) $record;
        $sql = "SELECT b.*
                  FROM {interactivebook} b
                  JOIN {interactivebook_chapters} c ON c.bookid = b.id
                  JOIN {interactivebook_items} i ON i.chapterid = c.id
                  JOIN {interactivebook_quizzes} z ON z.itemid = i.id
                 WHERE z.id = ?";
        $book = $DB->get_record_sql($sql, [$record->quizid], MUST_EXIST);
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, MUST_EXIST);
        $manager = new \mod_interactivebook\local\overrides($book, context_module::instance($cm->id));
        return $manager->save((int) $record->quizid, $record);
    }
}
