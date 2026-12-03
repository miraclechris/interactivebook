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
 * Behat data generator for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Lets Behat features create chapters with "the following "mod_interactivebook > chapters" exist".
 */
class behat_mod_interactivebook_generator extends behat_generator_base {
    /**
     * Lists the things this generator can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'chapters' => [
                'singular' => 'chapter',
                'datagenerator' => 'chapter',
                'required' => ['book', 'title'],
                'switchids' => ['book' => 'bookid'],
            ],
            'quizzes' => [
                'singular' => 'quiz',
                'datagenerator' => 'quiz_item',
                'required' => ['book', 'chapter', 'name'],
            ],
        ];
    }

    /**
     * Looks up a book's instance id from its name.
     *
     * @param string $bookname The activity name.
     * @return int The interactivebook id.
     */
    protected function get_book_id(string $bookname): int {
        $cm = $this->get_cm_by_activity_name('interactivebook', $bookname);
        return $cm->instance;
    }

    /**
     * Turns the book and chapter names of a quiz into a chapter id, and its optional
     * comma-separated question names into question ids.
     *
     * @param array $data The row data.
     * @return array
     */
    protected function preprocess_quiz_item(array $data): array {
        global $DB;
        $bookid = $this->get_book_id($data['book']);
        $data['chapterid'] = $DB->get_field(
            'interactivebook_chapters',
            'id',
            ['bookid' => $bookid, 'title' => $data['chapter']],
            MUST_EXIST
        );
        unset($data['book'], $data['chapter']);
        if (!empty($data['questions'])) {
            $data['questionids'] = [];
            foreach (array_map('trim', explode(',', $data['questions'])) as $name) {
                $ids = $DB->get_fieldset_select('question', 'id', 'name = ?', [$name]);
                if (!$ids) {
                    throw new coding_exception('No question called ' . $name);
                }
                $data['questionids'][] = max($ids);
            }
        }
        unset($data['questions']);
        return $data;
    }
}
