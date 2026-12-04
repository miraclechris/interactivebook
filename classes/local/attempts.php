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
 * most one attempt in progress per quiz. Each quiz has its own question behaviour, as in the core
 * Quiz: any archetypal behaviour installed on the site, such as interactive with multiple tries,
 * where each question has a Check button that marks it straight away, or deferred feedback, where
 * nothing is marked until the learner submits.
 *
 * A practice attempt can be abandoned at any time by starting again. A graded attempt stays in
 * progress until the learner submits it, which records its result as a fraction of the marks and
 * updates their grade. Graded quizzes can limit the number of attempts.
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

    /** @var string The default question behaviour of new quizzes. */
    public const PRACTICE_BEHAVIOUR = 'interactive';


    /** @var int Seconds after an attempt is due during which answers sent are still accepted, for slow connections. */
    public const GRACE_PERIOD = 60;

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
        $attempt = $records ? reset($records) : null;
        if ($attempt && self::is_overdue($attempt, time())) {
            // Time ran out while the learner was away, so the attempt is submitted as it was.
            $this->finish($attempt, (int) $attempt->timedue);
            return null;
        }
        return $attempt;
    }

    /**
     * Tells whether a quiz is open for learners to start attempts.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $now The time.
     * @return string|null Null if it is open, or the reason it is not: 'notopen' or 'closed'.
     */
    public static function get_closed_reason(stdClass $quiz, int $now): ?string {
        if (!empty($quiz->timeopen) && $now < $quiz->timeopen) {
            return 'notopen';
        }
        if (!empty($quiz->timeclose) && $now >= $quiz->timeclose) {
            return 'closed';
        }
        return null;
    }

    /**
     * Works out when an attempt must be submitted by: when its time limit runs out or the quiz closes, whichever is first.
     *
     * The time limit applies to graded attempts only. Practice attempts can always be started again.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $timestart When the attempt started.
     * @param bool $graded Whether the attempt is graded.
     * @return int The time, or 0 if the attempt has no deadline.
     */
    public static function get_time_due(stdClass $quiz, int $timestart, bool $graded): int {
        $due = [];
        if ($graded && !empty($quiz->timelimit)) {
            $due[] = $timestart + (int) $quiz->timelimit;
        }
        if (!empty($quiz->timeclose)) {
            $due[] = (int) $quiz->timeclose;
        }
        return $due ? min($due) : 0;
    }

    /**
     * Tells whether an attempt in progress is past its deadline, allowing for the grace period.
     *
     * @param stdClass $attempt The attempt.
     * @param int $now The time.
     * @return bool
     */
    public static function is_overdue(stdClass $attempt, int $now): bool {
        return $attempt->state === self::IN_PROGRESS && !empty($attempt->timedue) &&
            $now > (int) $attempt->timedue + self::GRACE_PERIOD;
    }

    /**
     * Recalculates when the attempts in progress at a quiz are due, after its close date, time limit
     * or overrides change. Each learner's overrides apply to their own attempts.
     *
     * @param stdClass $quiz The quiz record.
     * @return void
     */
    public function update_time_due(stdClass $quiz): void {
        global $DB;
        $attempts = $DB->get_records(self::TABLE, ['quizid' => $quiz->id, 'state' => self::IN_PROGRESS]);
        $overrides = new overrides($this->book, $this->context);
        foreach ($attempts as $attempt) {
            $userquiz = $overrides->apply($quiz, (int) $attempt->userid);
            $due = self::get_time_due($userquiz, (int) $attempt->timestart, !empty($attempt->graded));
            if ($due != $attempt->timedue) {
                $DB->set_field(self::TABLE, 'timedue', $due, ['id' => $attempt->id]);
            }
        }
    }

    /**
     * Returns a user's most recent submitted or abandoned attempt at a quiz, of one kind.
     *
     * @param int $quizid The quiz id.
     * @param int $userid The user id.
     * @param bool $graded True for graded attempts, false for practice ones.
     * @return stdClass|null The attempt, or null if the user has none.
     */
    public function get_last_finished(int $quizid, int $userid, bool $graded): ?stdClass {
        global $DB;
        $records = $DB->get_records(
            self::TABLE,
            ['quizid' => $quizid, 'userid' => $userid, 'state' => self::FINISHED, 'graded' => (int) $graded],
            'attempt DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Counts a user's graded attempts at a quiz, including one in progress.
     *
     * Attempts made while the quiz was a practice quiz do not count.
     *
     * @param int $quizid The quiz id.
     * @param int $userid The user id.
     * @return int
     */
    public function count_graded(int $quizid, int $userid): int {
        global $DB;
        return $DB->count_records(self::TABLE, ['quizid' => $quizid, 'userid' => $userid, 'graded' => 1]);
    }

    /**
     * Tells whether a user may start another attempt at a quiz.
     *
     * Practice quizzes have no limit. A graded quiz may limit the number of attempts.
     *
     * @param stdClass $quiz The quiz record, with the user's overrides applied.
     * @param int $userid The user id.
     * @return bool
     */
    public function has_attempts_left(stdClass $quiz, int $userid): bool {
        if (!$quiz->graded || empty($quiz->maxattempts)) {
            return true;
        }
        return $this->count_graded($quiz->id, $userid) < (int) $quiz->maxattempts;
    }

    /**
     * Returns the question behaviours a quiz can use, in the order the site prefers.
     *
     * These are the archetypal behaviours installed on the site, less those an administrator has
     * disabled, except that a quiz's current behaviour is always included.
     *
     * @param string $current The quiz's current behaviour, or '' for a new quiz.
     * @return array Behaviour names, localised, keyed by behaviour.
     */
    public static function get_behaviour_options(string $current = ''): array {
        return question_engine::get_behaviour_options($current);
    }

    /**
     * Tells whether a behaviour is an archetypal behaviour installed on the site.
     *
     * @param string $behaviour The behaviour name.
     * @return bool
     */
    public static function is_behaviour_installed(string $behaviour): bool {
        return array_key_exists($behaviour, question_engine::get_archetypal_behaviours());
    }

    /**
     * Tells whether questions can finish before the learner submits the attempt, as they do with
     * interactive with multiple tries once the learner gets a question right or runs out of tries.
     *
     * With a behaviour where they cannot, such as deferred feedback or adaptive, learners need a
     * button to submit the attempt to have it marked.
     *
     * @param string $behaviour The behaviour name.
     * @return bool
     */
    public static function can_finish_during_attempt(string $behaviour): bool {
        return self::is_behaviour_installed($behaviour) && question_engine::can_questions_finish_during_the_attempt($behaviour);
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
     * Starts a new attempt for a user.
     *
     * At a practice quiz, any attempt in progress is abandoned. At a graded quiz, an attempt in
     * progress is returned instead, since it must be submitted to count, and no attempt starts
     * once the learner has used all they are allowed. No attempt starts before the quiz opens or
     * after it closes.
     *
     * An attempt is due when its time limit runs out or the quiz closes, whichever is first. Once
     * it is due, it is submitted with the answers saved by then.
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
        // The learner's own dates, time limit and attempts, if they have overrides.
        $quiz = (new overrides($this->book, $this->context))->apply($quizzes->get($quizid), $userid);
        $slots = array_filter($quizzes->get_slots($quizid), [quizzes::class, 'is_usable']);
        if (!$slots) {
            return null;
        }

        $transaction = $DB->start_delegated_transaction();

        $current = $this->get_current($quizid, $userid);
        if ($current && $quiz->graded) {
            $transaction->allow_commit();
            return $current;
        }
        if ($current) {
            $this->finish($current);
        }
        if (!$this->has_attempts_left($quiz, $userid)) {
            throw new \moodle_exception('noattemptsleft', 'mod_interactivebook');
        }
        $now = time();
        $closed = self::get_closed_reason($quiz, $now);
        if ($closed) {
            throw new \moodle_exception($closed === 'notopen' ? 'quiznotopen' : 'quizclosed', 'mod_interactivebook');
        }

        // A behaviour uninstalled since the quiz was set up falls back to the default.
        $behaviour = self::is_behaviour_installed((string) ($quiz->behaviour ?? '')) ? $quiz->behaviour : self::PRACTICE_BEHAVIOUR;
        $quba = question_engine::make_questions_usage_by_activity('mod_interactivebook', $this->context);
        $quba->set_preferred_behaviour($behaviour);
        foreach ($this->pick_questions($quiz, $slots) as [$question, $maxmark]) {
            $quba->add_question($question, $maxmark);
        }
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
            'graded' => $quiz->graded ? 1 : 0,
            'fraction' => null,
            'timedue' => self::get_time_due($quiz, $now, !empty($quiz->graded)),
        ];
        $attempt->id = $DB->insert_record(self::TABLE, $attempt);

        $transaction->allow_commit();
        return $attempt;
    }

    /**
     * Loads the questions for a new attempt, picking a question for each random slot.
     *
     * Random questions are picked from those not already in the quiz, favouring the ones the
     * quiz's earlier attempts used least, as the core Quiz does.
     *
     * @param stdClass $quiz The quiz record.
     * @param stdClass[] $slots The usable slots, in order.
     * @return array [question_definition, maxmark] pairs, in the order to ask them.
     */
    protected function pick_questions(stdClass $quiz, array $slots): array {
        $shuffleanswers = !empty($quiz->shuffleanswers);
        $used = [];
        foreach ($slots as $slot) {
            if (!empty($slot->questionid)) {
                $used[$slot->questionid] = 1;
            }
        }
        $qubaids = new \qubaid_join('{' . self::TABLE . '} a', 'a.uniqueid', 'a.quizid = :ibquizid', ['ibquizid' => $quiz->id]);
        $loader = new \core_question\local\bank\random_question_loader($qubaids, $used);

        $questions = [];
        foreach ($slots as $slot) {
            if (!empty($slot->random)) {
                $questionid = $loader->get_next_filtered_question_id($slot->filter);
                if ($questionid === null) {
                    throw new \moodle_exception('notenoughrandom', 'mod_interactivebook');
                }
            } else {
                $questionid = (int) $slot->questionid;
            }
            $questions[] = [\question_bank::load_question($questionid, $shuffleanswers), (float) $slot->maxmark];
        }
        if (!empty($quiz->shufflequestions)) {
            shuffle($questions);
        }
        return $questions;
    }

    /**
     * Returns how questions in an attempt are shown.
     *
     * Feedback, the right answer and the mark appear once a question is marked: when the
     * learner checks it, or when they submit the attempt. The behaviour decides when; these
     * options only allow them.
     *
     * @param bool $readonly True to review a finished attempt, false while answering.
     * @return \question_display_options
     */
    public function get_display_options(bool $readonly = false): \question_display_options {
        $options = new \question_display_options();
        $options->context = $this->context;
        $options->readonly = $readonly;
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
        foreach ($quba->get_slots() as $slot) {
            if (!$quba->get_question_state($slot)->is_finished()) {
                return null;
            }
        }
        $mark = $quba->get_total_mark();
        if ($mark === null) {
            // A question such as an essay is waiting for a teacher to mark it.
            return null;
        }
        return [(float) $mark, $this->get_max_mark($quba)];
    }

    /**
     * Tells whether any question in an attempt is waiting for a teacher to mark it.
     *
     * @param question_usage_by_activity $quba The attempt's question usage.
     * @return bool
     */
    public function needs_grading(question_usage_by_activity $quba): bool {
        foreach ($quba->get_slots() as $slot) {
            if ($quba->get_question_max_mark($slot) > 0 && $quba->get_question_state($slot) == \question_state::$needsgrading) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the marks available in an attempt.
     *
     * @param question_usage_by_activity $quba The attempt's question usage.
     * @return float
     */
    protected function get_max_mark(question_usage_by_activity $quba): float {
        $max = 0.0;
        foreach ($quba->get_slots() as $slot) {
            $max += (float) $quba->get_question_max_mark($slot);
        }
        return $max;
    }

    /**
     * Works out a finished attempt's result as a fraction of the marks available.
     *
     * @param question_usage_by_activity $quba The attempt's question usage.
     * @return float|null The fraction, from 0 to 1, or null while a question is waiting for a teacher to mark it.
     */
    public function get_fraction(question_usage_by_activity $quba): ?float {
        $mark = $quba->get_total_mark();
        if ($mark === null) {
            return null;
        }
        $max = $this->get_max_mark($quba);
        return $max > 0 ? (float) $mark / $max : 0.0;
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
        if (self::is_overdue($attempt, $timestamp)) {
            // Answers sent after the deadline are not saved: the attempt is submitted as it was when time ran out.
            $this->finish($attempt, (int) $attempt->timedue);
            throw new \moodle_exception('attemptoverdue', 'mod_interactivebook');
        }

        $transaction = $DB->start_delegated_transaction();
        $quba = $this->load_usage($attempt);
        $quba->process_all_actions($timestamp, $postdata);
        question_engine::save_questions_usage_by_activity($quba);
        $DB->set_field(self::TABLE, 'timemodified', $timestamp, ['id' => $attempt->id]);
        $transaction->allow_commit();
    }

    /**
     * Saves the learner's last answers and submits the attempt.
     *
     * @param stdClass $attempt The attempt. It must be in progress.
     * @param array|null $postdata The submitted data, or null to read it from the request.
     * @param int|null $timestamp When the attempt was submitted, or null for now.
     * @return void
     */
    public function submit(stdClass $attempt, ?array $postdata = null, ?int $timestamp = null): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $this->process($attempt, $postdata, $timestamp);
        $this->finish($attempt, $timestamp);
        $transaction->allow_commit();
    }

    /**
     * Closes an attempt, marking any questions the learner has not checked.
     *
     * A graded attempt's result is stored and the learner's grade updated.
     *
     * @param stdClass $attempt The attempt. Its state, times and fraction are updated.
     * @param int|null $timestamp When the attempt was closed, or null for now.
     * @return void
     */
    public function finish(stdClass $attempt, ?int $timestamp = null): void {
        global $DB;

        if ($attempt->state !== self::IN_PROGRESS) {
            return;
        }
        $now = $timestamp ?? time();
        $quiz = (new quizzes($this->book, $this->context))->get($attempt->quizid);

        $transaction = $DB->start_delegated_transaction();
        $quba = $this->load_usage($attempt);
        $quba->finish_all_questions($now);
        question_engine::save_questions_usage_by_activity($quba);

        $attempt->state = self::FINISHED;
        $attempt->timefinish = $now;
        $attempt->timemodified = $now;
        // A graded attempt with a question still to be marked by a teacher has no result yet, so it
        // does not count towards the learner's grade until it is marked.
        $attempt->fraction = !empty($attempt->graded) ? $this->get_fraction($quba) : null;
        $DB->update_record(self::TABLE, $attempt);

        if (!empty($attempt->graded)) {
            (new grading($this->book, $this->context))->update_user($quiz, (int) $attempt->userid);
        }
        $transaction->allow_commit();
    }

    /**
     * Saves a teacher's comment and mark for one question of a submitted attempt.
     *
     * The comment and mark come from the fields that the question engine adds when a question is
     * shown for commenting. A graded attempt's result and the learner's grade are updated.
     *
     * @param stdClass $attempt The attempt. It must be finished. Its fraction is updated.
     * @param int $slot The question's slot in the attempt.
     * @param array|null $postdata The submitted data, or null to read it from the request.
     * @param int|null $timestamp When the comment was made, or null for now.
     * @return void
     */
    public function save_manual_grade(stdClass $attempt, int $slot, ?array $postdata = null, ?int $timestamp = null): void {
        global $DB;

        if ($attempt->state !== self::FINISHED) {
            throw new \moodle_exception('attemptnotfinished', 'mod_interactivebook');
        }
        $quba = $this->load_usage($attempt);
        if (!in_array($slot, $quba->get_slots())) {
            throw new \moodle_exception('invalidslot', 'mod_interactivebook');
        }
        $quiz = (new quizzes($this->book, $this->context))->get($attempt->quizid);
        $timestamp = $timestamp ?? time();

        // A form from before someone else marked this question must not overwrite their mark.
        try {
            $insequence = $quba->validate_sequence_number($slot, $postdata);
        } catch (\question_out_of_sequence_exception $e) {
            $insequence = false;
        }
        if (!$insequence) {
            throw new \moodle_exception('gradeoutofdate', 'mod_interactivebook');
        }
        // The mark is checked against the question's own maximum, not one sent with the form.
        $qa = $quba->get_question_attempt($slot);
        $data = $quba->extract_responses($slot, $postdata);
        if (array_key_exists('-mark', $data)) {
            $max = (float) $qa->get_max_mark();
            $data['-maxmark'] = $max;
            $mark = \question_utils::clean_param_mark($data['-mark']);
            if ($mark === null) {
                throw new \moodle_exception('invalidmark', 'mod_interactivebook');
            }
            if ($mark !== '' && ($mark < $qa->get_min_fraction() * $max || $mark > $qa->get_max_fraction() * $max)) {
                throw new \moodle_exception('invalidmark', 'mod_interactivebook');
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $quba->process_action($slot, $data, $timestamp);
        question_engine::save_questions_usage_by_activity($quba);

        $attempt->timemodified = $timestamp;
        if (!empty($attempt->graded)) {
            $attempt->fraction = $this->get_fraction($quba);
        }
        $DB->update_record(self::TABLE, $attempt);
        if (!empty($attempt->graded)) {
            (new grading($this->book, $this->context))->update_user($quiz, (int) $attempt->userid);
        }
        $transaction->allow_commit();
    }

    /**
     * Closes every attempt in progress at a quiz, for example when it changes between practice and graded.
     *
     * @param int $quizid The quiz id.
     * @return void
     */
    public function finish_all(int $quizid): void {
        global $DB;
        foreach ($DB->get_records(self::TABLE, ['quizid' => $quizid, 'state' => self::IN_PROGRESS]) as $attempt) {
            $this->finish($attempt);
        }
    }

    /**
     * Tells whether the questions in an attempt are still the quiz's current questions.
     *
     * An attempt keeps the questions it started with. If the teacher has since added, removed or
     * edited questions, the learner is offered a fresh start.
     *
     * @param stdClass $attempt The attempt.
     * @param question_usage_by_activity $quba The attempt's question usage.
     * @return bool True if the attempt has as many questions, including the quiz's current fixed questions.
     */
    public function is_up_to_date(stdClass $attempt, question_usage_by_activity $quba): bool {
        $quizzes = new quizzes($this->book, $this->context);
        $slots = array_filter($quizzes->get_slots($attempt->quizid), [quizzes::class, 'is_usable']);
        if (count($slots) !== count($quba->get_slots())) {
            return false;
        }
        $used = [];
        foreach ($quba->get_slots() as $slot) {
            $used[(int) $quba->get_question($slot, false)->id] = true;
        }
        // Questions may be shuffled and random ones change each time, so only the fixed ones are checked.
        foreach ($slots as $slot) {
            if (!empty($slot->questionid) && !isset($used[(int) $slot->questionid])) {
                return false;
            }
        }
        return true;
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
