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

use context_module;
use stdClass;

/**
 * Grades of graded quizzes.
 *
 * A graded quiz has its own gradebook item (see gradeitems). Each submitted attempt stores its
 * result as a fraction of the marks available, so changing the quiz's maximum grade rescales
 * every grade. A learner's grade for the quiz comes from their submitted attempts by the
 * quiz's grading method.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading {
    /** @var int Grade by the highest attempt. */
    public const HIGHEST = 1;

    /** @var int Grade by the average of all attempts. */
    public const AVERAGE = 2;

    /** @var int Grade by the first attempt. */
    public const FIRST = 3;

    /** @var int Grade by the last attempt. */
    public const LAST = 4;

    /** @var stdClass The interactivebook record. */
    protected stdClass $book;

    /** @var context_module The module context. */
    protected context_module $context;

    /**
     * Constructor.
     *
     * @param stdClass $book The interactivebook record.
     * @param context_module $context The module context.
     */
    public function __construct(stdClass $book, context_module $context) {
        $this->book = $book;
        $this->context = $context;
    }

    /**
     * Returns the grading methods, for a settings menu.
     *
     * @return string[] Method => name.
     */
    public static function get_methods(): array {
        return [
            self::HIGHEST => get_string('grademethodhighest', 'mod_interactivebook'),
            self::AVERAGE => get_string('grademethodaverage', 'mod_interactivebook'),
            self::FIRST => get_string('grademethodfirst', 'mod_interactivebook'),
            self::LAST => get_string('grademethodlast', 'mod_interactivebook'),
        ];
    }

    /**
     * Creates, updates or removes a quiz's gradebook item to match its settings.
     *
     * A graded quiz gets an item named after the quiz, out of its maximum grade. A quiz that
     * stops being graded loses its item and the grades in it. Learners' grades are then
     * worked out again, since the maximum grade may have changed.
     *
     * @param stdClass $quiz The quiz record. Its itemnumber is updated.
     * @return void
     */
    public function sync_item(stdClass $quiz): void {
        global $DB;

        $gradeitems = new gradeitems($this->book);
        if ($quiz->graded) {
            if ($quiz->itemnumber) {
                $gradeitems->update((int) $quiz->itemnumber, $quiz->name, (float) $quiz->grade);
            } else {
                $quiz->itemnumber = $gradeitems->create($quiz->name, (float) $quiz->grade);
                $DB->set_field(quizzes::TABLE, 'itemnumber', $quiz->itemnumber, ['id' => $quiz->id]);
            }
            $this->update_all($quiz);
        } else if ($quiz->itemnumber) {
            $gradeitems->delete((int) $quiz->itemnumber);
            $quiz->itemnumber = 0;
            $DB->set_field(quizzes::TABLE, 'itemnumber', 0, ['id' => $quiz->id]);
        }
    }

    /**
     * Removes a quiz's gradebook item, if it has one.
     *
     * @param stdClass $quiz The quiz record.
     * @return void
     */
    public function delete_item(stdClass $quiz): void {
        if ($quiz->itemnumber) {
            (new gradeitems($this->book))->delete((int) $quiz->itemnumber);
        }
    }

    /**
     * Returns a learner's grade for a quiz, from their submitted attempts.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $userid The learner.
     * @return float|null The grade out of the quiz's maximum, or null if they have submitted no graded attempt.
     */
    public function get_user_grade(stdClass $quiz, int $userid): ?float {
        global $DB;
        $records = $DB->get_records_select(
            attempts::TABLE,
            'quizid = :quizid AND userid = :userid AND state = :state AND fraction IS NOT NULL',
            ['quizid' => $quiz->id, 'userid' => $userid, 'state' => attempts::FINISHED],
            'attempt ASC',
            'id, fraction'
        );
        $fractions = array_map(fn($record) => (float) $record->fraction, array_values($records));
        $fraction = self::combine($fractions, (int) $quiz->grademethod);
        return $fraction === null ? null : $fraction * (float) $quiz->grade;
    }

    /**
     * Combines the results of a learner's attempts by a grading method.
     *
     * @param float[] $fractions The attempts' results, in the order they were made.
     * @param int $method The grading method.
     * @return float|null The combined result, or null if there are no attempts.
     */
    public static function combine(array $fractions, int $method): ?float {
        if (!$fractions) {
            return null;
        }
        switch ($method) {
            case self::AVERAGE:
                return array_sum($fractions) / count($fractions);
            case self::FIRST:
                return reset($fractions);
            case self::LAST:
                return end($fractions);
            default:
                return max($fractions);
        }
    }

    /**
     * Sends one learner's grade for a quiz to the gradebook.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $userid The learner.
     * @return void
     */
    public function update_user(stdClass $quiz, int $userid): void {
        if (!$quiz->graded || !$quiz->itemnumber) {
            return;
        }
        (new gradeitems($this->book))->set_grades((int) $quiz->itemnumber, [$userid => $this->get_user_grade($quiz, $userid)]);
    }

    /**
     * Sends every learner's grade for a quiz to the gradebook.
     *
     * @param stdClass $quiz The quiz record.
     * @return void
     */
    public function update_all(stdClass $quiz): void {
        global $DB;
        if (!$quiz->graded || !$quiz->itemnumber) {
            return;
        }
        $userids = $DB->get_fieldset_select(
            attempts::TABLE,
            'DISTINCT userid',
            'quizid = :quizid AND fraction IS NOT NULL',
            ['quizid' => $quiz->id]
        );
        $grades = [];
        foreach ($userids as $userid) {
            $grades[(int) $userid] = $this->get_user_grade($quiz, (int) $userid);
        }
        if ($grades) {
            (new gradeitems($this->book))->set_grades((int) $quiz->itemnumber, $grades);
        }
    }

    /**
     * Returns every quiz in the book.
     *
     * @return stdClass[] Quiz records keyed by id.
     */
    public function get_quizzes(): array {
        global $DB;
        $sql = "SELECT z.*
                  FROM {" . quizzes::TABLE . "} z
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE c.bookid = :bookid";
        return $DB->get_records_sql($sql, ['bookid' => $this->book->id]);
    }
}
