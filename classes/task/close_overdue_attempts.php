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

namespace mod_interactivebook\task;

use mod_interactivebook\local\attempts;
use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;
use mod_interactivebook\local\quizzes;

/**
 * Submits quiz attempts whose time has run out, so learners who leave get their grade.
 *
 * Attempts are also submitted when the learner next opens the quiz. This task catches the rest.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class close_overdue_attempts extends \core\task\scheduled_task {
    /** @var int The most attempts submitted in one run. */
    protected const BATCH = 500;

    /**
     * Returns the task's name, shown to administrators.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcloseoverdue', 'mod_interactivebook');
    }

    /**
     * Submits overdue attempts.
     *
     * @return void
     */
    public function execute() {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/interactivebook/lib.php');

        $sql = "SELECT a.*, c.bookid
                  FROM {" . attempts::TABLE . "} a
                  JOIN {" . quizzes::TABLE . "} z ON z.id = a.quizid
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE a.state = :state AND a.timedue > 0 AND a.timedue < :cutoff
              ORDER BY c.bookid, a.timedue";
        $params = ['state' => attempts::IN_PROGRESS, 'cutoff' => time() - attempts::GRACE_PERIOD];
        $records = $DB->get_records_sql($sql, $params, 0, self::BATCH);

        $managers = [];
        $count = 0;
        foreach ($records as $attempt) {
            $bookid = (int) $attempt->bookid;
            unset($attempt->bookid);
            if (!array_key_exists($bookid, $managers)) {
                $book = $DB->get_record('interactivebook', ['id' => $bookid]);
                $context = $book ? interactivebook_get_context($book) : null;
                $managers[$bookid] = $context ? new attempts($book, $context) : null;
            }
            if (!$managers[$bookid]) {
                continue;
            }
            try {
                $managers[$bookid]->finish($attempt, (int) $attempt->timedue);
                $count++;
            } catch (\Throwable $e) {
                mtrace("Could not submit attempt {$attempt->id}: " . $e->getMessage());
            }
        }
        mtrace("Submitted $count overdue quiz attempts.");
    }
}
