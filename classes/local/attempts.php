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
use question_usage_by_activity;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/questionlib.php');

/**
 * Learners' attempts at book quizzes.
 *
 * Each attempt is a row in interactivebook_attempts with its own question usage, which holds
 * the questions as they were when the attempt started and every answer given. A learner has at
 * most one attempt in progress per quiz. Practice quizzes use the interactive behaviour, so each
 * question has a Check button that marks it straight away.
 *
 * Callers are responsible for capability and sesskey checks.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempts {
    /** @var string The attempts table. */
    public const TABLE = 'interactivebook_attempts';

    /** @var string An attempt the learner is still working on. */
    public const IN_PROGRESS = 'inprogress';

    /** @var string An attempt the learner has started again from, or that was closed. */
    public const FINISHED = 'finished';

    /** @var string The question behaviour of practice quizzes. */
    public const PRACTICE_BEHAVIOUR = 'interactive';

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
     * Returns a user's attempt in progress at a quiz.
     *
     * @param int $quizid The quiz id.
     * @param int $userid The user id.
     * @return stdClass|null The attempt, or null if the user has none in progress.
     */
    public function get_current(int $quizid, int $userid): ?stdClass {
        global $DB;
        $records = $DB->get_records(
            self::TABLE,
            ['quizid' => $quizid, 'userid' => $userid, 'state' => self::IN_PROGRESS],
            'attempt DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Returns an attempt by id, checking it belongs to a quiz in this book.
     *
     * @param int $attemptid The attempt id.
     * @return stdClass The attempt record.
     */
    public function get(int $attemptid): stdClass {
        global $DB;
        $attempt = $DB->get_record(self::TABLE, ['id' => $attemptid], '*', MUST_EXIST);
        // Throws if the quiz is not in this book.
        (new quizzes($this->book, $this->context))->get($attempt->quizid);
        return $attempt;
    }

    /**
     * Starts a new attempt for a user, finishing any attempt they have in progress.
     *
     * The attempt uses the latest version of each question in the quiz. Questions that have
     * been deleted from their bank are left out.
     *
     * @param int $quizid The quiz id. It must belong to this book.
     * @param int $userid The user id.
     * @return stdClass|null The new attempt, or null if the quiz has no questions to attempt.
     */
    public function start(int $quizid, int $userid): ?stdClass {
        global $DB;

        $quizzes = new quizzes($this->book, $this->context);
        $quizzes->get($quizid);
        $slots = array_filter($quizzes->get_slots($quizid), fn($slot) => !empty($slot->questionid));
        if (!$slots) {
            return null;
        }

        $transaction = $DB->start_delegated_transaction();

        $current = $this->get_current($quizid, $userid);
        if ($current) {
            $this->finish($current);
        }

        $quba = question_engine::make_questions_usage_by_activity('mod_interactivebook', $this->context);
        $quba->set_preferred_behaviour(self::PRACTICE_BEHAVIOUR);
        foreach ($slots as $slot) {
            $quba->add_question(\question_bank::load_question($slot->questionid), (float) $slot->maxmark);
        }
        $now = time();
        $quba->start_all_questions(null, $now, $userid);
        question_engine::save_questions_usage_by_activity($quba);

        $last = (int) $DB->get_field(self::TABLE, 'MAX(attempt)', ['quizid' => $quizid, 'userid' => $userid]);
        $attempt = (object) [
            'quizid' => $quizid,
            'userid' => $userid,
            'attempt' => $last + 1,
            'uniqueid' => $quba->get_id(),
            'state' => self::IN_PROGRESS,
            'timestart' => $now,
            'timemodified' => $now,
            'timefinish' => 0,
        ];
        $attempt->id = $DB->insert_record(self::TABLE, $attempt);

        $transaction->allow_commit();
        return $attempt;
    }

    /**
     * Returns how questions in a practice attempt are shown.
     *
     * Feedback, the right answer and the mark appear once the learner checks a question. The
     * behaviour decides when; these options only allow them.
     *
     * @return \question_display_options
     */
    public function get_display_options(): \question_display_options {
        $options = new \question_display_options();
        $options->context = $this->context;
        $options->marks = \question_display_options::MARK_AND_MAX;
        $options->markdp = 2;
        $options->correctness = \question_display_options::VISIBLE;
        $options->feedback = \question_display_options::VISIBLE;
        $options->numpartscorrect = \question_display_options::VISIBLE;
        $options->generalfeedback = \question_display_options::VISIBLE;
        $options->rightanswer = \question_display_options::VISIBLE;
        $options->flags = \question_display_options::HIDDEN;
        $options->history = \question_display_options::HIDDEN;
        $options->versioninfo = false;
        return $options;
    }

    /**
     * Returns the learner's score once every question in the attempt has been marked.
     *
     * @param question_usage_by_activity $quba The attempt's question usage.
     * @return array|null [mark, maximum], or null while any question is still to do.
     */
    public function get_score(question_usage_by_activity $quba): ?array {
        $max = 0.0;
        foreach ($quba->get_slots() as $slot) {
            if (!$quba->get_question_state($slot)->is_finished()) {
                return null;
            }
            $max += (float) $quba->get_question_max_mark($slot);
        }
        return [(float) $quba->get_total_mark(), $max];
    }

    /**
     * Returns the question usage of an attempt.
     *
     * @param stdClass $attempt The attempt.
     * @return question_usage_by_activity
     */
    public function load_usage(stdClass $attempt): question_usage_by_activity {
        return question_engine::load_questions_usage_by_activity($attempt->uniqueid);
    }

    /**
     * Saves the answers a learner submitted, for example when they press Check.
     *
     * @param stdClass $attempt The attempt. It must be in progress.
     * @param array|null $postdata The submitted data, or null to read it from the request.
     * @param int|null $timestamp When the answers were submitted, or null for now.
     * @return void
     */
    public function process(stdClass $attempt, ?array $postdata = null, ?int $timestamp = null): void {
        global $DB;

        if ($attempt->state !== self::IN_PROGRESS) {
            throw new \moodle_exception('attemptfinished', 'mod_interactivebook');
        }
        $timestamp = $timestamp ?? time();

        $transaction = $DB->start_delegated_transaction();
        $quba = $this->load_usage($attempt);
        $quba->process_all_actions($timestamp, $postdata);
        question_engine::save_questions_usage_by_activity($quba);
        $DB->set_field(self::TABLE, 'timemodified', $timestamp, ['id' => $attempt->id]);
        $transaction->allow_commit();
    }

    /**
     * Closes an attempt, marking any questions the learner has not checked.
     *
     * @param stdClass $attempt The attempt.
     * @return void
     */
    public function finish(stdClass $attempt): void {
        global $DB;

        if ($attempt->state !== self::IN_PROGRESS) {
            return;
        }
        $now = time();
        $quba = $this->load_usage($attempt);
        $quba->finish_all_questions($now);
        question_engine::save_questions_usage_by_activity($quba);

        $attempt->state = self::FINISHED;
        $attempt->timefinish = $now;
        $attempt->timemodified = $now;
        $DB->update_record(self::TABLE, $attempt);
    }

    /**
     * Tells whether the questions in an attempt are still the quiz's current questions.
     *
     * An attempt keeps the questions it started with. If the teacher has since added, removed,
     * reordered or edited questions, the learner is offered a fresh start.
     *
     * @param stdClass $attempt The attempt.
     * @param question_usage_by_activity $quba The attempt's question usage.
     * @return bool True if the attempt has the same questions, in the same order.
     */
    public function is_up_to_date(stdClass $attempt, question_usage_by_activity $quba): bool {
        $quizzes = new quizzes($this->book, $this->context);
        $current = [];
        foreach ($quizzes->get_slots($attempt->quizid) as $slot) {
            if (!empty($slot->questionid)) {
                $current[] = (int) $slot->questionid;
            }
        }
        $used = [];
        foreach ($quba->get_slots() as $slot) {
            $used[] = (int) $quba->get_question($slot, false)->id;
        }
        return $current === $used;
    }

    /**
     * Deletes all attempts at a quiz, with their answers.
     *
     * @param int $quizid The quiz id.
     * @return void
     */
    public function delete_for_quiz(int $quizid): void {
        $this->delete_where('quizid = :quizid', ['quizid' => $quizid]);
    }

    /**
     * Deletes all of a user's attempts in this book, with their answers.
     *
     * @param int $userid The user id.
     * @return void
     */
    public function delete_for_user(int $userid): void {
        [$quizsql, $params] = $this->book_quizzes_sql();
        $params['userid'] = $userid;
        $this->delete_where("userid = :userid AND quizid IN ($quizsql)", $params);
    }

    /**
     * Deletes every attempt in this book, with their answers.
     *
     * @return void
     */
    public function delete_all(): void {
        [$quizsql, $params] = $this->book_quizzes_sql();
        $this->delete_where("quizid IN ($quizsql)", $params);
    }

    /**
     * Returns SQL selecting the ids of the quizzes in this book.
     *
     * @return array SQL and its named parameters.
     */
    protected function book_quizzes_sql(): array {
        $sql = "SELECT z.id
                  FROM {" . quizzes::TABLE . "} z
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE c.bookid = :bookid";
        return [$sql, ['bookid' => $this->book->id]];
    }

    /**
     * Deletes the attempts matching a condition, and their question usages.
     *
     * @param string $where SQL condition on the attempts table, without alias.
     * @param array $params Named parameters.
     * @return void
     */
    protected function delete_where(string $where, array $params): void {
        global $DB;
        $usageids = $DB->get_fieldset_select(self::TABLE, 'uniqueid', $where, $params);
        if (!$usageids) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        question_engine::delete_questions_usage_by_activities(new \qubaid_list($usageids));
        $DB->delete_records_select(self::TABLE, $where, $params);
        $transaction->allow_commit();
    }
}
