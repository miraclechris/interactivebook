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
     * Adds a quiz grade item to a book's gradebook entries. SPIKE: quizzes will do this.
     *
     * @param array|stdClass $record Needs bookid. Optional: name, grademax.
     * @return int The itemnumber.
     */
    public function create_grade_item($record): int {
        global $DB;

        $record = (object) (array) $record;
        if (empty($record->bookid)) {
            throw new coding_exception('The grade item generator needs a bookid');
        }
        $book = $DB->get_record('interactivebook', ['id' => $record->bookid], '*', MUST_EXIST);
        return (new \mod_interactivebook\local\gradeitems($book))->create(
            $record->name ?? 'Quiz',
            (float) ($record->grademax ?? 10)
        );
    }

    /**
     * Saves one learner's grade for a book quiz item, found by its name.
     *
     * @param array|stdClass $record Needs bookid, item (the item name), userid and grade.
     * @return void
     */
    public function create_grade($record): void {
        global $DB;

        $record = (object) (array) $record;
        $book = $DB->get_record('interactivebook', ['id' => $record->bookid], '*', MUST_EXIST);
        $gradeitems = new \mod_interactivebook\local\gradeitems($book);
        foreach ($gradeitems->get_all() as $item) {
            if ($item->itemname === $record->item) {
                $gradeitems->set_grades((int) $item->itemnumber, [$record->userid => (float) $record->grade]);
                return;
            }
        }
        throw new coding_exception('No grade item called ' . $record->item);
    }
}
