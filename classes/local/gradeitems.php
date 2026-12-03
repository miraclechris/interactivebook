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

use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/gradelib.php');

/**
 * Gradebook items for an interactive book: one per graded quiz.
 *
 * Each graded quiz stores its item's number in interactivebook_quizzes.itemnumber.
 *
 * Every item is an ordinary 'mod' grade item of the book, told apart by its itemnumber.
 * Numbers start at 1000 because core treats 1 to 999 as named items that a plugin must
 * declare up front in a grades\gradeitems class, which cannot list a teacher-defined,
 * changing set of quizzes. Without that class, saving the book's settings throws an
 * exception for any item numbered 1 to 999. Core reserves 1000 and up for outcomes, which
 * this plugin does not support (FEATURE_GRADE_OUTCOMES is false), so the range is free.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradeitems {
    /** @var int The first itemnumber used for quiz grade items. */
    public const FIRST_ITEMNUMBER = 1000;

    /** @var string The source passed to grade_update(). */
    protected const SOURCE = 'mod/interactivebook';

    /** @var stdClass The interactivebook record. */
    protected stdClass $book;

    /**
     * Constructor.
     *
     * @param stdClass $book The interactivebook record (needs id, course and name).
     */
    public function __construct(stdClass $book) {
        $this->book = $book;
    }

    /**
     * Adds a grade item to the gradebook.
     *
     * @param string $name The item name shown in the gradebook, such as the quiz title.
     * @param float $grademax The maximum grade.
     * @return int The itemnumber of the new item.
     */
    public function create(string $name, float $grademax): int {
        $itemnumber = max([self::FIRST_ITEMNUMBER - 1, ...array_keys($this->get_all())]) + 1;
        $this->update($itemnumber, $name, $grademax);
        return $itemnumber;
    }

    /**
     * Renames an item or changes its maximum grade. Creates it if it does not exist.
     *
     * Only the name and maximum are set here. Anything a teacher changes in the gradebook,
     * such as the category, weight or hidden state, is left alone.
     *
     * @param int $itemnumber The itemnumber.
     * @param string $name The item name.
     * @param float $grademax The maximum grade.
     * @return void
     */
    public function update(int $itemnumber, string $name, float $grademax): void {
        $this->call_grade_update($itemnumber, null, [
            'itemname' => $name,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => $grademax,
            'grademin' => 0,
        ]);
    }

    /**
     * Returns the grade needed to pass an item, as set in the quiz or the gradebook.
     *
     * @param int $itemnumber The itemnumber.
     * @return float The grade to pass, or 0 if there is none.
     */
    public function get_gradepass(int $itemnumber): float {
        $item = $this->get_all()[$itemnumber] ?? null;
        return $item ? (float) $item->gradepass : 0.0;
    }

    /**
     * Sets the grade needed to pass an item. grade_update() cannot set it, so the item is changed directly.
     *
     * @param int $itemnumber The itemnumber.
     * @param float $gradepass The grade to pass, from 0 to the item's maximum grade.
     * @return void
     */
    public function set_gradepass(int $itemnumber, float $gradepass): void {
        $item = $this->get_all()[$itemnumber] ?? null;
        if (!$item) {
            throw new \coding_exception('No grade item ' . $itemnumber);
        }
        if ($gradepass < 0 || $gradepass > (float) $item->grademax) {
            throw new \moodle_exception('errorgradepass', 'mod_interactivebook');
        }
        if (grade_floats_different((float) $item->gradepass, $gradepass)) {
            $item->gradepass = $gradepass;
            $item->update(self::SOURCE);
        }
    }

    /**
     * Saves learners' grades for one item.
     *
     * @param int $itemnumber The itemnumber.
     * @param float[] $grades Raw grades keyed by user id. Null removes a grade.
     * @return void
     */
    public function set_grades(int $itemnumber, array $grades): void {
        $records = [];
        foreach ($grades as $userid => $rawgrade) {
            $records[$userid] = (object) ['userid' => $userid, 'rawgrade' => $rawgrade];
        }
        $this->call_grade_update($itemnumber, $records, null);
    }

    /**
     * Deletes one item and its grades from the gradebook.
     *
     * @param int $itemnumber The itemnumber.
     * @return void
     */
    public function delete(int $itemnumber): void {
        $this->call_grade_update($itemnumber, null, ['deleted' => 1]);
    }

    /**
     * Clears every learner's grade for one item, keeping the item.
     *
     * @param int $itemnumber The itemnumber.
     * @return void
     */
    public function reset(int $itemnumber): void {
        $this->call_grade_update($itemnumber, null, ['reset' => true]);
    }

    /**
     * Deletes every item of the book from the gradebook.
     *
     * @return void
     */
    public function delete_all(): void {
        foreach (array_keys($this->get_all()) as $itemnumber) {
            $this->delete($itemnumber);
        }
    }

    /**
     * Returns the book's grade items.
     *
     * @return \grade_item[] Keyed by itemnumber.
     */
    public function get_all(): array {
        $items = \grade_item::fetch_all([
            'itemtype' => 'mod',
            'itemmodule' => 'interactivebook',
            'iteminstance' => $this->book->id,
            'courseid' => $this->book->course,
        ]) ?: [];
        $result = [];
        foreach ($items as $item) {
            $result[(int) $item->itemnumber] = $item;
        }
        ksort($result);
        return $result;
    }

    /**
     * Calls grade_update() for this book.
     *
     * @param int $itemnumber The itemnumber.
     * @param array|null $grades Grades, or null.
     * @param array|null $params Item parameters, or null.
     * @return void
     * @throws \moodle_exception If the gradebook refuses the update.
     */
    protected function call_grade_update(int $itemnumber, ?array $grades, ?array $params): void {
        if ($itemnumber < self::FIRST_ITEMNUMBER) {
            throw new \coding_exception('Quiz grade items are numbered from ' . self::FIRST_ITEMNUMBER);
        }
        $result = grade_update(
            self::SOURCE,
            $this->book->course,
            'mod',
            'interactivebook',
            $this->book->id,
            $itemnumber,
            $grades,
            $params
        );
        if ($result !== GRADE_UPDATE_OK) {
            throw new \moodle_exception('errorgradeupdate', 'mod_interactivebook');
        }
    }
}
