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
 * Manages the quizzes in a book and the questions in each quiz.
 *
 * A quiz is a content item of type "quiz" with a row in interactivebook_quizzes. Its questions
 * are slots, in order. Like the core Quiz, each slot points at a question bank entry through a
 * row in question_references (component mod_interactivebook, question area "slot", item id the
 * slot id), always using the latest ready version of the question. A random slot instead has a
 * row in question_set_references, whose filter condition names a category to pick a question
 * from when each attempt starts.
 *
 * Callers are responsible for capability and sesskey checks, except that adding a question
 * checks the user may use it.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizzes {
    /** @var string The quiz settings table. */
    public const TABLE = 'interactivebook_quizzes';

    /** @var string The slots table. */
    public const SLOTS = 'interactivebook_slots';

    /** @var string[] The settings a teacher sets in the quiz form, besides its name. */
    public const SETTINGS = [
        'graded', 'behaviour', 'grade', 'maxattempts', 'grademethod', 'standalone', 'timeopen', 'timeclose', 'timelimit',
        'shufflequestions', 'shuffleanswers', 'reviewduring', 'reviewimmediately', 'reviewafter', 'reviewclosed',
        'password', 'sebmode', 'sebbrowserkeys', 'sebdownloadlink',
    ];

    /** @var string The question area used in question_references. */
    public const QUESTIONAREA = 'slot';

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
     * Returns the quiz of a quiz item.
     *
     * @param int $itemid The item id. It must belong to this book.
     * @return stdClass The quiz record.
     */
    public function get_for_item(int $itemid): stdClass {
        global $DB;
        $item = (new items($this->book, $this->context))->get($itemid);
        return $DB->get_record(self::TABLE, ['itemid' => $item->id], '*', MUST_EXIST);
    }

    /**
     * Returns the URL of a quiz's own page.
     *
     * @param \context_module $context The book's context.
     * @param stdClass $item The quiz item.
     * @return \moodle_url
     */
    public static function page_url(\context_module $context, stdClass $item): \moodle_url {
        return new \moodle_url('/mod/interactivebook/quiz.php', ['id' => $context->instanceid, 'itemid' => $item->id]);
    }

    /**
     * Describes how a graded quiz is graded, for teachers and learners.
     *
     * @param stdClass $quiz The quiz record.
     * @return string
     */
    public static function describe_grading(stdClass $quiz): string {
        $methods = grading::get_methods();
        return get_string('gradedsummary', 'mod_interactivebook', (object) [
            'grade' => format_float((float) $quiz->grade, 2, true, true),
            'attempts' => empty($quiz->maxattempts) ? get_string('unlimited') : (int) $quiz->maxattempts,
            'method' => $methods[(int) $quiz->grademethod] ?? $methods[grading::HIGHEST],
        ]);
    }

    /**
     * Describes when a quiz is open and how long a graded attempt may last, for learners and teachers.
     *
     * @param stdClass $quiz The quiz record.
     * @return string[] One line for each of the open date, close date and time limit that is set.
     */
    public static function describe_timing(stdClass $quiz): array {
        $lines = [];
        if (!empty($quiz->timeopen)) {
            $lines[] = get_string('quizopens', 'mod_interactivebook', userdate($quiz->timeopen));
        }
        if (!empty($quiz->timeclose)) {
            $lines[] = get_string('quizcloses', 'mod_interactivebook', userdate($quiz->timeclose));
        }
        if (!empty($quiz->graded) && !empty($quiz->timelimit)) {
            $lines[] = get_string('timelimitx', 'mod_interactivebook', format_time($quiz->timelimit));
        }
        return $lines;
    }

    /**
     * Returns a quiz by id, checking it belongs to this book.
     *
     * @param int $quizid The quiz id.
     * @return stdClass The quiz record, with chapterid.
     */
    public function get(int $quizid): stdClass {
        global $DB;
        $sql = "SELECT z.*, i.chapterid
                  FROM {" . self::TABLE . "} z
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE z.id = :id AND c.bookid = :bookid";
        return $DB->get_record_sql($sql, ['id' => $quizid, 'bookid' => $this->book->id], MUST_EXIST);
    }

    /**
     * Saves the settings of a quiz item, adding the item at the end of the chapter if it is new.
     *
     * A graded quiz gets its own gradebook item, kept in step with its name and maximum grade.
     *
     * @param int $chapterid The chapter id.
     * @param stdClass $formdata Submitted form data: name, and optionally any of SETTINGS. The review
     *     options may be review_options flags or form checkboxes. Settings left out keep their current values.
     *     Optionally also gradepass, the grade to pass a graded quiz, and feedback, the overall feedback
     *     entries for feedback::save(), which replace the current ones.
     * @param int $id The item id to update, or 0 to add a new quiz.
     * @return stdClass The item.
     */
    public function save(int $chapterid, stdClass $formdata, int $id = 0): stdClass {
        global $DB;
        $items = new items($this->book, $this->context);

        $transaction = $DB->start_delegated_transaction();
        $item = $items->save_quiz_item($chapterid, $id);

        $now = time();
        $quiz = $DB->get_record(self::TABLE, ['itemid' => $item->id]);
        $wasgraded = $quiz ? (bool) $quiz->graded : null;
        if (!$quiz) {
            $quiz = (object) [
                'itemid' => $item->id,
                'timecreated' => $now,
                'graded' => 0,
                'behaviour' => attempts::PRACTICE_BEHAVIOUR,
                'grade' => 10,
                'maxattempts' => 0,
                'grademethod' => grading::HIGHEST,
                'itemnumber' => 0,
                'standalone' => 0,
                'timeopen' => 0,
                'timeclose' => 0,
                'timelimit' => 0,
                'shufflequestions' => 0,
                'shuffleanswers' => 1,
                'reviewduring' => review_options::DURING_FLAGS,
                'reviewimmediately' => review_options::ALL,
                'reviewafter' => review_options::ALL,
                'reviewclosed' => review_options::ALL,
                'password' => '',
                'sebmode' => seb::MODE_NO,
                'sebconfigkey' => '',
                'sebbrowserkeys' => '',
                'sebdownloadlink' => 1,
            ];
        }
        $oldsebmode = (int) ($quiz->sebmode ?? seb::MODE_NO);
        $quiz->name = $formdata->name;
        foreach (self::SETTINGS as $field) {
            if (isset($formdata->$field)) {
                $quiz->$field = $formdata->$field;
            }
        }
        foreach (review_options::get_times() as $field) {
            $quiz->$field = is_array($quiz->$field) ? review_options::from_form($quiz->$field) : (int) $quiz->$field;
            $quiz->$field &= $field === review_options::DURING ? review_options::DURING_FLAGS : review_options::ALL;
        }
        if (!attempts::is_behaviour_installed((string) $quiz->behaviour)) {
            throw new \moodle_exception('errorunknownbehaviour', 'mod_interactivebook');
        }
        $quiz->graded = empty($quiz->graded) ? 0 : 1;
        $quiz->standalone = empty($quiz->standalone) ? 0 : 1;
        $quiz->shufflequestions = empty($quiz->shufflequestions) ? 0 : 1;
        $quiz->shuffleanswers = empty($quiz->shuffleanswers) ? 0 : 1;
        foreach (['timeopen', 'timeclose', 'timelimit'] as $field) {
            $quiz->$field = max(0, (int) $quiz->$field);
        }
        if ($quiz->timeopen && $quiz->timeclose && $quiz->timeclose <= $quiz->timeopen) {
            throw new \moodle_exception('errorclosebeforeopen', 'mod_interactivebook');
        }
        // Only graded quizzes ask for it, but a practice quiz keeps it in case it is graded again.
        $quiz->password = (string) ($quiz->password ?? '');
        if (\core_text::strlen($quiz->password) > quiz_password::MAXLENGTH) {
            throw new \moodle_exception('errorpasswordlength', 'mod_interactivebook');
        }
        $quiz->sebmode = (int) $quiz->sebmode;
        if (!array_key_exists($quiz->sebmode, seb::get_modes($oldsebmode))) {
            throw new \moodle_exception('errorsebmode', 'mod_interactivebook');
        }
        $quiz->sebbrowserkeys = implode("\n", seb::parse_browser_keys((string) ($quiz->sebbrowserkeys ?? '')));
        $quiz->sebdownloadlink = empty($quiz->sebdownloadlink) ? 0 : 1;
        if (seb::is_required($quiz) && !$quiz->standalone) {
            // Safe Exam Browser locks down the whole browser, so the quiz needs a page of its own.
            throw new \moodle_exception('errorsebstandalone', 'mod_interactivebook');
        }
        $quiz->timemodified = $now;
        if (empty($quiz->id)) {
            $quiz->id = $DB->insert_record(self::TABLE, $quiz);
        } else {
            $DB->update_record(self::TABLE, $quiz);
        }
        if (isset($formdata->sebconfigfile) || isset($formdata->sebconfigxml)) {
            $draftitemid = isset($formdata->sebconfigfile) ? (int) $formdata->sebconfigfile : null;
            $quiz->sebconfigkey = seb::save_config($this->context, (int) $quiz->id, $draftitemid, $formdata->sebconfigxml ?? null);
            $DB->set_field(self::TABLE, 'sebconfigkey', $quiz->sebconfigkey, ['id' => $quiz->id]);
        }
        if (seb::is_required($quiz) && (int) $quiz->sebmode === seb::MODE_UPLOAD && (string) $quiz->sebconfigkey === '') {
            throw new \moodle_exception('errorsebconfigmissing', 'mod_interactivebook');
        }

        (new grading($this->book, $this->context))->sync_item($quiz);
        if ($quiz->graded && isset($formdata->gradepass)) {
            $gradepass = (float) $formdata->gradepass;
            if ($gradepass < 0 || $gradepass > (float) $quiz->grade) {
                throw new \moodle_exception('errorgradepass', 'mod_interactivebook');
            }
            (new gradeitems($this->book))->set_gradepass((int) $quiz->itemnumber, $gradepass);
        }
        if (isset($formdata->feedback)) {
            (new feedback($this->context))->save((int) $quiz->id, (array) $formdata->feedback);
        }
        $attempts = new attempts($this->book, $this->context);
        if ($wasgraded !== null && $wasgraded !== (bool) $quiz->graded) {
            // Attempts keep the rules they started under, so close any left from before the change.
            $attempts->finish_all((int) $quiz->id);
        } else {
            // A new close date or time limit applies to attempts already in progress.
            $attempts->update_time_due($quiz);
        }
        $transaction->allow_commit();
        return $item;
    }

    /**
     * Returns the questions in a quiz, in order.
     *
     * Each fixed slot has slot, maxmark, questionbankentryid and the latest ready version of its
     * question: questionid, name, qtype, contextid (of its bank). If the question has been
     * deleted from the bank, questionid is null. A random slot has random set to true and filter,
     * the filter its question is picked with, and questionid null.
     *
     * @param int $quizid The quiz id.
     * @return stdClass[] Slots keyed by slot id.
     */
    public function get_slots(int $quizid): array {
        global $DB;

        $sql = "SELECT s.id, s.slot, s.maxmark, qr.questionbankentryid,
                       q.id AS questionid, q.name, q.qtype, qc.contextid,
                       qsr.id AS setreferenceid, qsr.filtercondition
                  FROM {" . self::SLOTS . "} s
             LEFT JOIN {question_references} qr ON qr.itemid = s.id
                       AND qr.usingcontextid = :contextid
                       AND qr.component = 'mod_interactivebook'
                       AND qr.questionarea = :questionarea
             LEFT JOIN {question_set_references} qsr ON qsr.itemid = s.id
                       AND qsr.usingcontextid = :contextid2
                       AND qsr.component = 'mod_interactivebook'
                       AND qsr.questionarea = :questionarea2
             LEFT JOIN {question_bank_entries} qbe ON qbe.id = qr.questionbankentryid
             LEFT JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
             LEFT JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                       AND qv.version = (
                           SELECT MAX(v.version)
                             FROM {question_versions} v
                            WHERE v.questionbankentryid = qbe.id AND v.status = :ready
                       )
             LEFT JOIN {question} q ON q.id = qv.questionid
                 WHERE s.quizid = :quizid
              ORDER BY s.slot";
        $slots = $DB->get_records_sql($sql, [
            'contextid' => $this->context->id,
            'questionarea' => self::QUESTIONAREA,
            'contextid2' => $this->context->id,
            'questionarea2' => self::QUESTIONAREA,
            'ready' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'quizid' => $quizid,
        ]);
        foreach ($slots as $slot) {
            $slot->random = !empty($slot->setreferenceid);
            $slot->filter = null;
            if ($slot->random) {
                $condition = json_decode($slot->filtercondition, true) ?: [];
                $condition = \core_question\question_reference_manager::convert_legacy_set_reference_filter_condition($condition);
                $slot->filter = $condition['filter'] ?? [];
            }
            unset($slot->setreferenceid, $slot->filtercondition);
        }
        return $slots;
    }

    /**
     * Tells whether a slot can be used in an attempt: its question still exists, or it is random.
     *
     * @param stdClass $slot A slot from get_slots().
     * @return bool
     */
    public static function is_usable(stdClass $slot): bool {
        return !empty($slot->questionid) || !empty($slot->random);
    }

    /**
     * Describes a random slot for teachers: the category it picks from and how many questions are in it.
     *
     * @param stdClass $slot A random slot from get_slots().
     * @return string
     */
    public function describe_random_slot(stdClass $slot): string {
        global $DB;
        $categoryid = (int) ($slot->filter['category']['values'][0] ?? 0);
        $category = $categoryid ? $DB->get_record('question_categories', ['id' => $categoryid]) : false;
        if (!$category) {
            return get_string('randomcategorymissing', 'mod_interactivebook');
        }
        $loader = new \core_question\local\bank\random_question_loader(new \qubaid_list([]));
        $a = (object) [
            'category' => format_string($category->name, true, ['context' => \context::instance_by_id($category->contextid)]),
            'count' => $loader->count_filtered_questions($slot->filter),
        ];
        $subcategories = !empty($slot->filter['category']['filteroptions']['includesubcategories']);
        return get_string($subcategories ? 'randomfromcategorysub' : 'randomfromcategory', 'mod_interactivebook', $a);
    }

    /**
     * Adds random questions at the end of a quiz, each picked from a category when an attempt starts.
     *
     * @param int $quizid The quiz id.
     * @param int $categoryid The question category to pick from.
     * @param bool $subcategories True to pick from its subcategories too.
     * @param int $number How many random questions to add, from 1 to 100.
     * @return int The number added.
     * @throws \moodle_exception If the user may not use all the questions in the category.
     */
    public function add_random_questions(int $quizid, int $categoryid, bool $subcategories, int $number): int {
        global $DB;
        $quiz = $this->get($quizid);
        if ($number < 1 || $number > 100) {
            throw new \moodle_exception('invalidrandomcount', 'mod_interactivebook');
        }
        $category = $DB->get_record('question_categories', ['id' => $categoryid], '*', MUST_EXIST);
        if (!$category->parent) {
            // The top category of a bank holds no questions.
            throw new \moodle_exception('invalidcategoryid', 'error');
        }
        $categorycontext = \context::instance_by_id($category->contextid);
        // As in the core Quiz: a random question could be any question in the category.
        require_capability('moodle/question:useall', $categorycontext);

        $filtercondition = [
            'filter' => [
                'category' => [
                    'jointype' => \core_question\local\bank\condition::JOINTYPE_DEFAULT,
                    'values' => [(int) $category->id],
                    'filteroptions' => ['includesubcategories' => $subcategories],
                ],
            ],
        ];

        $transaction = $DB->start_delegated_transaction();
        $last = (int) $DB->get_field(self::SLOTS, 'MAX(slot)', ['quizid' => $quiz->id]);
        for ($i = 1; $i <= $number; $i++) {
            $slotid = $DB->insert_record(self::SLOTS, (object) [
                'quizid' => $quiz->id,
                'slot' => $last + $i,
                'maxmark' => 1,
            ]);
            $DB->insert_record('question_set_references', (object) [
                'usingcontextid' => $this->context->id,
                'component' => 'mod_interactivebook',
                'questionarea' => self::QUESTIONAREA,
                'itemid' => $slotid,
                'questionscontextid' => $category->contextid,
                'filtercondition' => json_encode($filtercondition),
            ]);
        }
        $this->touch($quiz);
        $transaction->allow_commit();
        return $number;
    }

    /**
     * Adds a question at the end of a quiz, unless the quiz already has it.
     *
     * @param int $quizid The quiz id.
     * @param int $questionid Any version of the question to add. The quiz always uses the latest.
     * @return stdClass|null The new slot, or null if the question was already in the quiz.
     * @throws \moodle_exception If the user may not use the question.
     */
    public function add_question(int $quizid, int $questionid): ?stdClass {
        global $DB;
        $quiz = $this->get($quizid);

        question_require_capability_on($questionid, 'use');
        $question = $DB->get_record_sql(
            "SELECT q.id, q.defaultmark, qv.questionbankentryid
               FROM {question} q
               JOIN {question_versions} qv ON qv.questionid = q.id
              WHERE q.id = ?",
            [$questionid],
            MUST_EXIST
        );

        $existing = array_column($this->get_slots($quiz->id), 'questionbankentryid');
        if (in_array($question->questionbankentryid, $existing)) {
            return null;
        }

        $transaction = $DB->start_delegated_transaction();
        $last = (int) $DB->get_field(self::SLOTS, 'MAX(slot)', ['quizid' => $quiz->id]);
        $slot = (object) [
            'quizid' => $quiz->id,
            'slot' => $last + 1,
            'maxmark' => $question->defaultmark,
        ];
        $slot->id = $DB->insert_record(self::SLOTS, $slot);
        $DB->insert_record('question_references', (object) [
            'usingcontextid' => $this->context->id,
            'component' => 'mod_interactivebook',
            'questionarea' => self::QUESTIONAREA,
            'itemid' => $slot->id,
            'questionbankentryid' => $question->questionbankentryid,
            'version' => null,
        ]);
        $this->touch($quiz);
        $transaction->allow_commit();

        return $slot;
    }

    /**
     * Removes a question from a quiz and closes the gap.
     *
     * @param int $quizid The quiz id.
     * @param int $slotid The slot id.
     * @return void
     */
    public function remove_slot(int $quizid, int $slotid): void {
        global $DB;
        $quiz = $this->get($quizid);
        $slot = $DB->get_record(self::SLOTS, ['id' => $slotid, 'quizid' => $quiz->id], '*', MUST_EXIST);

        $transaction = $DB->start_delegated_transaction();
        $this->delete_references([$slot->id]);
        $DB->delete_records(self::SLOTS, ['id' => $slot->id]);
        $this->save_order($quiz->id, array_keys($this->get_slot_ids($quiz->id)));
        $this->touch($quiz);
        $transaction->allow_commit();
    }

    /**
     * Moves a question one place up or down.
     *
     * @param int $quizid The quiz id.
     * @param int $slotid The slot id.
     * @param bool $up True to move up, false to move down.
     * @return bool True if it moved.
     */
    public function move_slot(int $quizid, int $slotid, bool $up): bool {
        global $DB;
        $quiz = $this->get($quizid);
        $order = array_keys($this->get_slot_ids($quiz->id));
        $pos = array_search($slotid, $order);
        if ($pos === false) {
            throw new \dml_missing_record_exception(self::SLOTS);
        }
        $swap = $up ? $pos - 1 : $pos + 1;
        if ($swap < 0 || $swap >= count($order)) {
            return false;
        }
        [$order[$pos], $order[$swap]] = [$order[$swap], $order[$pos]];

        $transaction = $DB->start_delegated_transaction();
        $this->save_order($quiz->id, $order);
        $this->touch($quiz);
        $transaction->allow_commit();
        return true;
    }

    /**
     * Deletes the quiz of an item, with its slots, question references and attempts.
     *
     * Questions stay in their banks. Used when a quiz item or its chapter is deleted.
     *
     * @param int $itemid The item id.
     * @return void
     */
    public function delete_for_item(int $itemid): void {
        global $DB;
        $quiz = $DB->get_record(self::TABLE, ['itemid' => $itemid]);
        if (!$quiz) {
            return;
        }
        (new attempts($this->book, $this->context))->delete_for_quiz($quiz->id);
        (new grading($this->book, $this->context))->delete_item($quiz);
        feedback::delete_for_quizzes([$quiz->id]);
        overrides::delete_for_quizzes([$quiz->id]);
        seb::delete_config($this->context, (int) $quiz->id);
        $this->delete_references(array_keys($this->get_slot_ids($quiz->id)));
        $DB->delete_records(self::SLOTS, ['quizid' => $quiz->id]);
        $DB->delete_records(self::TABLE, ['id' => $quiz->id]);
    }

    /**
     * Deletes every quiz in the book, with learners' attempts. Used when the book is deleted.
     *
     * @return void
     */
    public function delete_all(): void {
        global $DB;
        (new attempts($this->book, $this->context))->delete_all();
        foreach (['question_references', 'question_set_references'] as $table) {
            $DB->delete_records($table, [
                'usingcontextid' => $this->context->id,
                'component' => 'mod_interactivebook',
                'questionarea' => self::QUESTIONAREA,
            ]);
        }
        $sql = "SELECT z.id
                  FROM {" . self::TABLE . "} z
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE c.bookid = ?";
        $quizids = $DB->get_fieldset_sql($sql, [$this->book->id]);
        if ($quizids) {
            [$insql, $params] = $DB->get_in_or_equal($quizids);
            feedback::delete_for_quizzes($quizids);
            overrides::delete_for_quizzes($quizids);
            $DB->delete_records_select(self::SLOTS, "quizid $insql", $params);
            $DB->delete_records_select(self::TABLE, "id $insql", $params);
        }
    }

    /**
     * Returns the URL of a question preview, or null if the user may not preview it.
     *
     * @param stdClass $slot A slot from get_slots().
     * @return \moodle_url|null
     */
    public function get_preview_url(stdClass $slot): ?\moodle_url {
        if (!$slot->questionid || !question_has_capability_on($slot->questionid, 'use')) {
            return null;
        }
        return \qbank_previewquestion\helper::question_preview_url(
            $slot->questionid,
            null,
            null,
            null,
            null,
            $this->context
        );
    }

    /**
     * Returns a quiz's slot ids in order.
     *
     * @param int $quizid The quiz id.
     * @return array Slot numbers keyed by slot id.
     */
    protected function get_slot_ids(int $quizid): array {
        global $DB;
        return $DB->get_records_menu(self::SLOTS, ['quizid' => $quizid], 'slot', 'id, slot');
    }

    /**
     * Renumbers a quiz's slots from 1 in the given order.
     *
     * The slot numbers are unique per quiz, so they are first moved out of the way.
     *
     * @param int $quizid The quiz id.
     * @param int[] $order Slot ids in their new order.
     * @return void
     */
    protected function save_order(int $quizid, array $order): void {
        global $DB;
        foreach (array_values($order) as $index => $slotid) {
            $DB->set_field(self::SLOTS, 'slot', -($index + 1), ['id' => $slotid, 'quizid' => $quizid]);
        }
        foreach (array_values($order) as $index => $slotid) {
            $DB->set_field(self::SLOTS, 'slot', $index + 1, ['id' => $slotid, 'quizid' => $quizid]);
        }
    }

    /**
     * Deletes the question references and random question set references of some slots.
     *
     * @param int[] $slotids Slot ids.
     * @return void
     */
    protected function delete_references(array $slotids): void {
        global $DB;
        if (!$slotids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED);
        $params += [
            'contextid' => $this->context->id,
            'questionarea' => self::QUESTIONAREA,
        ];
        foreach (['question_references', 'question_set_references'] as $table) {
            $DB->delete_records_select(
                $table,
                "usingcontextid = :contextid AND component = 'mod_interactivebook' AND questionarea = :questionarea
                 AND itemid $insql",
                $params
            );
        }
    }

    /**
     * Records that a quiz changed.
     *
     * @param stdClass $quiz The quiz.
     * @return void
     */
    protected function touch(stdClass $quiz): void {
        global $DB;
        $DB->set_field(self::TABLE, 'timemodified', time(), ['id' => $quiz->id]);
    }
}
