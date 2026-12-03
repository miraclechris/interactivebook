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
use question_engine;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/questionlib.php');

/**
 * Regrading of graded quiz attempts.
 *
 * When a teacher fixes a question, for example a wrong right answer, the question bank saves a new
 * version of it. Attempts keep the version they started with, so regrading replays each learner's
 * answers against the latest ready version of every question in their attempt, as the core Quiz
 * does. A question whose new version can't take the old answers, for example because it has a
 * different number of choices, keeps its old version and is reported. Questions that were not
 * edited are regraded too, which picks up changes to how a question type marks answers.
 *
 * A dry run works out the new marks without saving anything. A real regrade saves them, updates
 * each attempt's result and the learner's grade, and logs an event per attempt.
 *
 * Callers are responsible for capability, group and sesskey checks.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class regrade {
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
     * Regrades the graded attempts of some learners at a quiz.
     *
     * Attempts in progress are regraded too, so that learners carry on with the fixed questions.
     *
     * @param stdClass $quiz The quiz record. It must be in this book.
     * @param int[] $userids The learners whose attempts to regrade.
     * @param bool $dryrun True to work out the changes without saving them.
     * @return stdClass[] One result per attempt, oldest first per learner, as regrade_attempt returns.
     */
    public function regrade_quiz(stdClass $quiz, array $userids, bool $dryrun): array {
        global $DB;

        // The quiz must be in this book.
        $quiz = (new quizzes($this->book, $this->context))->get((int) $quiz->id);
        if (!$userids) {
            return [];
        }
        \core_php_time_limit::raise(300);

        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED);
        $params['quizid'] = $quiz->id;
        $attempts = $DB->get_records_select(
            attempts::TABLE,
            "quizid = :quizid AND graded = 1 AND userid $insql",
            $params,
            'userid, attempt'
        );
        $results = [];
        foreach ($attempts as $attempt) {
            $results[] = $this->regrade_attempt($quiz, $attempt, $dryrun);
        }
        return $results;
    }

    /**
     * Regrades one graded attempt.
     *
     * @param stdClass $quiz The quiz record.
     * @param stdClass $attempt The attempt, at that quiz. Its fraction is updated unless it is a dry run.
     * @param bool $dryrun True to work out the changes without saving them.
     * @return stdClass With attempt (the record), oldfraction, newfraction, changes (slot => object
     *     with oldmark, newmark, maxmark; a mark is null while the question needs a teacher) and
     *     errors (slot => why the question kept its old version).
     */
    public function regrade_attempt(stdClass $quiz, stdClass $attempt, bool $dryrun): stdClass {
        global $DB;

        if ((int) $attempt->quizid !== (int) $quiz->id || empty($attempt->graded)) {
            throw new \coding_exception('Only graded attempts at the given quiz can be regraded.');
        }
        $result = (object) [
            'attempt' => $attempt,
            'oldfraction' => $attempt->fraction === null ? null : (float) $attempt->fraction,
            'newfraction' => null,
            'changes' => [],
            'errors' => [],
        ];

        $transaction = $dryrun ? null : $DB->start_delegated_transaction();
        $quba = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $latest = $this->get_latest_versions((int) $attempt->uniqueid);
        $finished = $attempt->state === attempts::FINISHED;

        foreach ($quba->get_slots() as $slot) {
            $oldmark = self::to_mark($quba->get_question_mark($slot));
            $newversion = null;
            $currentid = (int) $quba->get_question($slot, false)->id;
            if (isset($latest[$slot]) && $latest[$slot] !== $currentid) {
                $newversion = \question_bank::load_question($latest[$slot]);
                $message = $quba->validate_can_regrade_with_other_version($slot, $newversion);
                if ($message) {
                    $result->errors[$slot] = $message;
                    $newversion = null;
                }
            }
            $quba->regrade_question($slot, $finished, null, $newversion);
            $newmark = self::to_mark($quba->get_question_mark($slot));
            if (self::marks_differ($oldmark, $newmark)) {
                $result->changes[$slot] = (object) [
                    'oldmark' => $oldmark,
                    'newmark' => $newmark,
                    'maxmark' => (float) $quba->get_question_max_mark($slot),
                ];
            }
        }

        $attempts = new attempts($this->book, $this->context);
        $result->newfraction = $finished ? $attempts->get_fraction($quba) : null;

        if ($transaction) {
            question_engine::save_questions_usage_by_activity($quba);
            if ($finished) {
                $attempt->fraction = $result->newfraction;
                $DB->set_field(attempts::TABLE, 'fraction', $attempt->fraction, ['id' => $attempt->id]);
                (new grading($this->book, $this->context))->update_user($quiz, (int) $attempt->userid);
            }
            \mod_interactivebook\event\attempt_regraded::create([
                'context' => $this->context,
                'objectid' => $attempt->id,
                'relateduserid' => $attempt->userid,
                'other' => ['quizid' => (int) $quiz->id],
            ])->trigger();
            $transaction->allow_commit();
        }
        return $result;
    }

    /**
     * Returns the latest ready version of each question in a question usage.
     *
     * @param int $qubaid The question usage id.
     * @return int[] Slot => question id. Slots whose question has no ready version are left out.
     */
    protected function get_latest_versions(int $qubaid): array {
        global $DB;

        $sql = "SELECT qa.slot, newqv.questionid
                  FROM {question_attempts} qa
                  JOIN {question_versions} curqv ON curqv.questionid = qa.questionid
                  JOIN {question_versions} newqv ON newqv.questionbankentryid = curqv.questionbankentryid
                       AND newqv.version = (
                           SELECT MAX(v.version)
                             FROM {question_versions} v
                            WHERE v.questionbankentryid = curqv.questionbankentryid AND v.status = :ready
                       )
                 WHERE qa.questionusageid = :qubaid";
        $records = $DB->get_records_sql_menu($sql, [
            'ready' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'qubaid' => $qubaid,
        ]);
        return array_map('intval', $records);
    }

    /**
     * Returns a question's mark as a number.
     *
     * @param mixed $mark The mark from the question engine.
     * @return float|null The mark, or null if the question has none.
     */
    protected static function to_mark($mark): ?float {
        return $mark === null ? null : (float) $mark;
    }

    /**
     * Tells whether a question's mark changed.
     *
     * @param float|null $old The old mark, or null if it had none.
     * @param float|null $new The new mark, or null if it has none.
     * @return bool
     */
    protected static function marks_differ(?float $old, ?float $new): bool {
        if ($old === null || $new === null) {
            return $old !== $new;
        }
        return abs($old - $new) > 1e-7;
    }
}
