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

namespace mod_interactivebook\question\bank;

/**
 * A column with a + icon that adds the question to the book's quiz.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_action_column extends \core_question\local\bank\column_base {
    /**
     * Returns the column title, which is empty.
     *
     * @return string
     */
    public function get_title(): string {
        return '&#160;';
    }

    /**
     * Returns the column name.
     *
     * @return string
     */
    public function get_name() {
        return 'addtobookquizaction';
    }

    /**
     * Returns the extra CSS classes for the column.
     *
     * @return string[]
     */
    public function get_extra_classes(): array {
        return ['iconcol'];
    }

    /**
     * Shows the add icon if the user may use the question.
     *
     * @param \stdClass $question The question.
     * @param string $rowclasses CSS classes of the row.
     * @return void
     */
    protected function display_content($question, $rowclasses) {
        global $OUTPUT;
        if (!question_has_capability_on($question, 'use')) {
            return;
        }
        $label = get_string('addquestionx', 'mod_interactivebook', format_string($question->name));
        echo $OUTPUT->render(new \action_link(
            $this->qbank->add_question_url($question->id),
            '',
            null,
            ['title' => $label, 'aria-label' => $label],
            new \pix_icon('t/add', $label)
        ));
    }
}
