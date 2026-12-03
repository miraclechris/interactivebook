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

use cm_info;
use context_module;
use stdClass;

/**
 * The data behind the teachers' report of graded quiz attempts.
 *
 * Only graded attempts are reported. Practice attempts are the learners' own and are not shown.
 * In separate groups mode, a teacher who cannot access all groups sees only the learners in
 * their own groups.
 *
 * Callers are responsible for checking the viewreports capability.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report {
    /** @var stdClass The interactivebook record. */
    protected stdClass $book;

    /** @var context_module The module context. */
    protected context_module $context;

    /** @var cm_info The course module. */
    protected cm_info $cm;

    /**
     * Constructor.
     *
     * @param stdClass $book The interactivebook record.
     * @param context_module $context The module context.
     * @param cm_info $cm The course module.
     */
    public function __construct(stdClass $book, context_module $context, cm_info $cm) {
        $this->book = $book;
        $this->context = $context;
        $this->cm = $cm;
    }

    /**
     * Returns the book's graded quizzes in reading order, with their chapter and attempt counts.
     *
     * @return stdClass[] Quiz records with chaptertitle, attempts (finished graded attempts) and
     *     needsgrading (those waiting for a teacher), keyed by quiz id.
     */
    public function get_quizzes(): array {
        global $DB;
        $sql = "SELECT z.*, c.title AS chaptertitle,
                       (SELECT COUNT(1)
                          FROM {" . attempts::TABLE . "} a
                         WHERE a.quizid = z.id AND a.graded = 1 AND a.state = :finished1) AS attempts,
                       (SELECT COUNT(1)
                          FROM {" . attempts::TABLE . "} a
                         WHERE a.quizid = z.id AND a.graded = 1 AND a.state = :finished2
                               AND a.fraction IS NULL) AS needsgrading
                  FROM {" . quizzes::TABLE . "} z
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE c.bookid = :bookid AND z.graded = 1
              ORDER BY c.sortorder, i.sortorder";
        return $DB->get_records_sql($sql, [
            'bookid' => $this->book->id,
            'finished1' => attempts::FINISHED,
            'finished2' => attempts::FINISHED,
        ]);
    }

    /**
     * Returns a graded quiz in this book.
     *
     * @param int $quizid The quiz id.
     * @return stdClass The quiz record, with chaptertitle.
     */
    public function get_quiz(int $quizid): stdClass {
        $quizzes = $this->get_quizzes();
        if (!isset($quizzes[$quizid])) {
            throw new \moodle_exception('quiznotgraded', 'mod_interactivebook');
        }
        return $quizzes[$quizid];
    }

    /**
     * Returns the group whose learners the current user sees, as chosen in the group menu.
     *
     * @return int|null The group id, 0 for everyone, or null if the user can see no one.
     */
    public function get_group(): ?int {
        $mode = groups_get_activity_groupmode($this->cm);
        $group = (int) groups_get_activity_group($this->cm, true);
        if ($mode == SEPARATEGROUPS && !$group && !has_capability('moodle/site:accessallgroups', $this->context)) {
            return null;
        }
        return $group;
    }

    /**
     * Tells whether the current user may see a learner's attempts, given the group mode.
     *
     * @param int $userid The learner.
     * @return bool
     */
    public function can_see_user(int $userid): bool {
        return groups_user_groups_visible($this->cm->get_course(), $userid, $this->cm);
    }

    /**
     * Returns the learners to list for a quiz, with their graded attempts.
     *
     * Learners are the active enrolled users who can attempt the book's quizzes. Users who can view
     * reports, such as teachers, are left out unless they have attempts of their own.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $groupid The group, or 0 for everyone.
     * @param bool $onlyneedsgrading True to list only attempts waiting for a teacher, and their learners.
     * @return stdClass[] Users with fields for their picture and identity, attempts (records, oldest
     *     first) and grade (the quiz grade, or null), in name order.
     */
    public function get_users(stdClass $quiz, int $groupid, bool $onlyneedsgrading = false): array {
        global $DB;

        $fields = \core_user\fields::for_userpic()->including(...\core_user\fields::get_identity_fields($this->context));
        $userfields = 'u.' . implode(', u.', array_unique(array_merge(['id'], $fields->get_required_fields())));
        $users = get_enrolled_users(
            $this->context,
            'mod/interactivebook:attempt',
            $groupid,
            $userfields,
            'u.lastname, u.firstname, u.id',
            0,
            0,
            true
        );
        if (!$users) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED);
        $params += ['quizid' => $quiz->id];
        $attempts = $DB->get_records_select(
            attempts::TABLE,
            "quizid = :quizid AND graded = 1 AND userid $insql",
            $params,
            'userid, attempt'
        );
        foreach ($users as $user) {
            $user->attempts = [];
        }
        foreach ($attempts as $attempt) {
            if ($onlyneedsgrading && !self::needs_grading($attempt)) {
                continue;
            }
            $users[$attempt->userid]->attempts[] = $attempt;
        }

        $reporters = get_users_by_capability($this->context, 'mod/interactivebook:viewreports', 'u.id');
        $grading = new grading($this->book, $this->context);
        $list = [];
        foreach ($users as $user) {
            if (!$user->attempts && ($onlyneedsgrading || isset($reporters[$user->id]))) {
                continue;
            }
            $user->grade = $user->attempts ? $grading->get_user_grade($quiz, (int) $user->id) : null;
            $list[$user->id] = $user;
        }
        return $list;
    }

    /**
     * Tells whether a graded attempt has been submitted and is waiting for a teacher to mark it.
     *
     * @param stdClass $attempt The attempt record.
     * @return bool
     */
    public static function needs_grading(stdClass $attempt): bool {
        return $attempt->state === attempts::FINISHED && !empty($attempt->graded) && $attempt->fraction === null;
    }
}
