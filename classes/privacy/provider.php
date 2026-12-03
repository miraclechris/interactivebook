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

namespace mod_interactivebook\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_interactivebook\local\attempts;
use mod_interactivebook\local\overrides;
use stdClass;

/**
 * Privacy provider for mod_interactivebook.
 *
 * The book stores learners' quiz attempts, and overrides of quiz dates and attempts for
 * individual learners. Each attempt's answers are a question usage, which the core_question
 * subsystem exports; deleting an attempt deletes its usage too.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the personal data the book stores.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('interactivebook_attempts', [
            'quizid' => 'privacy:metadata:attempts:quizid',
            'userid' => 'privacy:metadata:attempts:userid',
            'attempt' => 'privacy:metadata:attempts:attempt',
            'state' => 'privacy:metadata:attempts:state',
            'timestart' => 'privacy:metadata:attempts:timestart',
            'timemodified' => 'privacy:metadata:attempts:timemodified',
            'timefinish' => 'privacy:metadata:attempts:timefinish',
            'graded' => 'privacy:metadata:attempts:graded',
            'fraction' => 'privacy:metadata:attempts:fraction',
            'timedue' => 'privacy:metadata:attempts:timedue',
        ], 'privacy:metadata:attempts');
        $collection->add_database_table('interactivebook_overrides', [
            'quizid' => 'privacy:metadata:overrides:quizid',
            'userid' => 'privacy:metadata:overrides:userid',
            'timeopen' => 'privacy:metadata:overrides:timeopen',
            'timeclose' => 'privacy:metadata:overrides:timeclose',
            'timelimit' => 'privacy:metadata:overrides:timelimit',
            'maxattempts' => 'privacy:metadata:overrides:maxattempts',
        ], 'privacy:metadata:overrides');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
        return $collection;
    }

    /**
     * Returns the SQL joining a book's module context to its quiz attempts.
     *
     * @return string FROM and JOIN clauses, with ctx the context and a the attempt.
     */
    protected static function attempts_from_sql(): string {
        return self::quizzes_from_sql() . "
                JOIN {interactivebook_attempts} a ON a.quizid = z.id";
    }

    /**
     * Returns the SQL joining a book's module context to its quiz overrides for users.
     *
     * @return string FROM and JOIN clauses, with ctx the context and o the override.
     */
    protected static function overrides_from_sql(): string {
        return self::quizzes_from_sql() . "
                JOIN {interactivebook_overrides} o ON o.quizid = z.id AND o.userid IS NOT NULL";
    }

    /**
     * Returns the SQL joining a book's module context to its quizzes.
     *
     * @return string FROM and JOIN clauses, with ctx the context and z the quiz.
     */
    protected static function quizzes_from_sql(): string {
        return "FROM {context} ctx
                JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                JOIN {interactivebook_chapters} ch ON ch.bookid = cm.instance
                JOIN {interactivebook_items} i ON i.chapterid = ch.id
                JOIN {interactivebook_quizzes} z ON z.itemid = i.id";
    }

    /**
     * Returns the contexts of books where a user has quiz attempts.
     *
     * @param int $userid The user id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'interactivebook', 'userid' => $userid];
        $contextlist->add_from_sql("SELECT DISTINCT ctx.id " . self::attempts_from_sql() . " WHERE a.userid = :userid", $params);
        $contextlist->add_from_sql("SELECT DISTINCT ctx.id " . self::overrides_from_sql() . " WHERE o.userid = :userid", $params);
        return $contextlist;
    }

    /**
     * Adds the users who have quiz attempts in a book.
     *
     * @param userlist $userlist The userlist, for one context.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'interactivebook', 'contextid' => $context->id];
        $userlist->add_from_sql('userid', "SELECT a.userid " . self::attempts_from_sql() . " WHERE ctx.id = :contextid", $params);
        $userlist->add_from_sql('userid', "SELECT o.userid " . self::overrides_from_sql() . " WHERE ctx.id = :contextid", $params);
    }

    /**
     * Exports a user's quiz attempts, with their answers.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $book = self::get_book($context);
            if (!$book) {
                continue;
            }
            $manager = new attempts($book, $context);
            $sql = "SELECT a.*, z.name AS quizname
                      FROM {interactivebook_attempts} a
                      JOIN {interactivebook_quizzes} z ON z.id = a.quizid
                      JOIN {interactivebook_items} i ON i.id = z.itemid
                      JOIN {interactivebook_chapters} ch ON ch.id = i.chapterid
                     WHERE ch.bookid = :bookid AND a.userid = :userid
                  ORDER BY z.id, a.attempt";
            $records = $DB->get_records_sql($sql, ['bookid' => $book->id, 'userid' => $userid]);
            foreach ($records as $attempt) {
                $subcontext = [
                    format_string($attempt->quizname, true, ['context' => $context]) . ' (' . $attempt->quizid . ')',
                    get_string('quizattempt', 'mod_interactivebook', $attempt->attempt),
                ];
                \core_question\privacy\provider::export_question_usage(
                    $userid,
                    $context,
                    $subcontext,
                    (int) $attempt->uniqueid,
                    $manager->get_display_options(),
                    true
                );
                writer::with_context($context)->export_data($subcontext, (object) [
                    'attempt' => $attempt->attempt,
                    'state' => $attempt->state,
                    'timestart' => transform::datetime($attempt->timestart),
                    'timemodified' => transform::datetime($attempt->timemodified),
                    'timefinish' => $attempt->timefinish ? transform::datetime($attempt->timefinish) : null,
                    'graded' => transform::yesno($attempt->graded),
                    'fraction' => $attempt->fraction,
                    'timedue' => !empty($attempt->timedue) ? transform::datetime($attempt->timedue) : null,
                ]);
            }

            // The user's own overrides of quiz dates, time limit and attempts.
            $sql = "SELECT o.*, z.name AS quizname
                      FROM {interactivebook_overrides} o
                      JOIN {interactivebook_quizzes} z ON z.id = o.quizid
                      JOIN {interactivebook_items} i ON i.id = z.itemid
                      JOIN {interactivebook_chapters} ch ON ch.id = i.chapterid
                     WHERE ch.bookid = :bookid AND o.userid = :userid
                  ORDER BY z.id";
            foreach ($DB->get_records_sql($sql, ['bookid' => $book->id, 'userid' => $userid]) as $override) {
                $subcontext = [
                    format_string($override->quizname, true, ['context' => $context]) . ' (' . $override->quizid . ')',
                    get_string('overrides', 'mod_interactivebook'),
                ];
                writer::with_context($context)->export_data($subcontext, (object) [
                    'timeopen' => $override->timeopen ? transform::datetime($override->timeopen) : $override->timeopen,
                    'timeclose' => $override->timeclose ? transform::datetime($override->timeclose) : $override->timeclose,
                    'timelimit' => $override->timelimit,
                    'maxattempts' => $override->maxattempts,
                ]);
            }
        }
    }

    /**
     * Deletes every user's quiz attempts in a book.
     *
     * @param context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        $book = self::get_book($context);
        if ($book) {
            (new attempts($book, $context))->delete_all();
            (new overrides($book, $context))->delete_for_user(null);
        }
    }

    /**
     * Deletes one user's quiz attempts in the given books.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $book = self::get_book($context);
            if ($book) {
                (new attempts($book, $context))->delete_for_user($userid);
                (new overrides($book, $context))->delete_for_user($userid);
            }
        }
    }

    /**
     * Deletes the quiz attempts of several users in one book.
     *
     * @param approved_userlist $userlist The approved users, for one context.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        $book = self::get_book($context);
        if (!$book) {
            return;
        }
        $manager = new attempts($book, $context);
        $overrides = new overrides($book, $context);
        foreach ($userlist->get_userids() as $userid) {
            $manager->delete_for_user((int) $userid);
            $overrides->delete_for_user((int) $userid);
        }
    }

    /**
     * Returns the book of a module context.
     *
     * @param context $context The context.
     * @return stdClass|null The interactivebook record, or null if the context is not a book.
     */
    protected static function get_book(context $context): ?stdClass {
        global $DB;
        if (!$context instanceof context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('interactivebook', $context->instanceid);
        if (!$cm) {
            return null;
        }
        return $DB->get_record('interactivebook', ['id' => $cm->instance]) ?: null;
    }
}
