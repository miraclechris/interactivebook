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
            'grade items' => [
                'singular' => 'grade item',
                'datagenerator' => 'grade_item',
                'required' => ['book', 'name'],
                'switchids' => ['book' => 'bookid'],
            ],
            'grades' => [
                'singular' => 'grade',
                'datagenerator' => 'grade',
                'required' => ['book', 'item', 'user', 'grade'],
                'switchids' => ['book' => 'bookid', 'user' => 'userid'],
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
}
