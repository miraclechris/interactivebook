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
 * Different dates, time limit, number of attempts or password of a quiz for one learner or one group.
 *
 * As in the core Quiz:
 * - A field left empty (null) in an override keeps the quiz's own setting.
 * - When a learner is in several groups with overrides, they get the most generous value of
 *   each: the earliest open date, the latest close date, the longest time limit and the most
 *   attempts, where 0 means no close date, no time limit or unlimited attempts.
 * - A group's password is accepted alongside the passwords of the learner's other groups with
 *   overrides, instead of the quiz's own password.
 * - A user override comes before any group override.
 *
 * Callers are responsible for capability, group and sesskey checks.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overrides {
    /** @var string The overrides table. */
    public const TABLE = 'interactivebook_overrides';

    /** @var string[] The quiz settings an override can change. */
    public const FIELDS = ['timeopen', 'timeclose', 'timelimit', 'maxattempts'];

    /** @var string The override field holding a password, which is text rather than a number. */
    public const PASSWORD = 'password';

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
     * Returns a quiz's settings as they apply to one user, with their overrides.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $userid The user.
     * @return stdClass A copy of the quiz, with overridden set to true if any override applies, and
     *     passwords, the passwords that are accepted (empty if none is needed).
     */
    public function apply(stdClass $quiz, int $userid): stdClass {
        global $DB;
        $result = clone $quiz;
        $result->overridden = false;
        $result->passwords = ($quiz->password ?? '') === '' ? [] : [(string) $quiz->password];
        if (!$userid) {
            return $result;
        }

        $values = [];
        $passwords = [];
        $groupids = array_values(groups_get_user_groups($this->book->course, $userid)[0] ?? []);
        if ($groupids) {
            [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
            $params['quizid'] = $quiz->id;
            $groupoverrides = $DB->get_records_select(self::TABLE, "quizid = :quizid AND groupid $insql", $params);
            $values = self::combine_groups($groupoverrides);
            $passwords = self::combine_group_passwords($groupoverrides);
        }
        $user = $DB->get_record(self::TABLE, ['quizid' => $quiz->id, 'userid' => $userid]);
        if ($user) {
            foreach (self::FIELDS as $field) {
                if ($user->$field !== null) {
                    $values[$field] = (int) $user->$field;
                }
            }
            if (($user->password ?? '') !== '') {
                $passwords = [(string) $user->password];
            }
        }
        foreach ($values as $field => $value) {
            $result->$field = $value;
            $result->overridden = true;
        }
        if ($passwords) {
            $result->password = $passwords[0];
            $result->passwords = $passwords;
            $result->overridden = true;
        }
        return $result;
    }

    /**
     * Returns the passwords that group overrides set: a learner in several groups may use any of them.
     *
     * @param stdClass[] $overrides Group override records.
     * @return string[] The distinct passwords, in the order of the overrides.
     */
    public static function combine_group_passwords(array $overrides): array {
        $passwords = [];
        foreach ($overrides as $override) {
            $password = (string) ($override->password ?? '');
            if ($password !== '' && !in_array($password, $passwords, true)) {
                $passwords[] = $password;
            }
        }
        return $passwords;
    }

    /**
     * Combines group overrides into the most generous value of each field.
     *
     * @param stdClass[] $overrides Group override records.
     * @return array Values keyed by field, for the fields that any of them sets.
     */
    public static function combine_groups(array $overrides): array {
        $values = [];
        foreach ($overrides as $override) {
            foreach (self::FIELDS as $field) {
                if ($override->$field === null) {
                    continue;
                }
                $value = (int) $override->$field;
                if (!isset($values[$field])) {
                    $values[$field] = $value;
                } else if ($field === 'timeopen') {
                    $values[$field] = min($values[$field], $value);
                } else if ($values[$field] === 0 || $value === 0) {
                    // No close date, no time limit or unlimited attempts is the most generous.
                    $values[$field] = 0;
                } else {
                    $values[$field] = max($values[$field], $value);
                }
            }
        }
        return $values;
    }

    /**
     * Returns a quiz's overrides: groups first, by name, then users, by name.
     *
     * @param int $quizid The quiz id. It must belong to this book.
     * @return stdClass[] Override records, with groupname, or the user's name fields.
     */
    public function get_all(int $quizid): array {
        global $DB;
        $quiz = (new quizzes($this->book, $this->context))->get($quizid);
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT o.*, g.name AS groupname, $userfields
                  FROM {" . self::TABLE . "} o
             LEFT JOIN {groups} g ON g.id = o.groupid
             LEFT JOIN {user} u ON u.id = o.userid
                 WHERE o.quizid = :quizid
              ORDER BY CASE WHEN o.groupid IS NULL THEN 1 ELSE 0 END, g.name, u.lastname, u.firstname, o.id";
        return array_values($DB->get_records_sql($sql, ['quizid' => $quiz->id]));
    }

    /**
     * Returns one override of a quiz.
     *
     * @param int $quizid The quiz id. It must belong to this book.
     * @param int $id The override id.
     * @return stdClass The override record.
     */
    public function get(int $quizid, int $id): stdClass {
        global $DB;
        $quiz = (new quizzes($this->book, $this->context))->get($quizid);
        return $DB->get_record(self::TABLE, ['id' => $id, 'quizid' => $quiz->id], '*', MUST_EXIST);
    }

    /**
     * Adds or changes an override, and moves the deadlines of attempts in progress to match.
     *
     * @param int $quizid The quiz id. It must belong to this book.
     * @param stdClass $data userid or groupid, and any of FIELDS and PASSWORD. Null or missing fields,
     *     and an empty password, keep the quiz setting.
     * @param int $id The override to change, or 0 to add one.
     * @return stdClass The saved override.
     * @throws \moodle_exception If the user or group is not in the course, the values are not
     *     valid, nothing is overridden, or the user or group already has an override.
     */
    public function save(int $quizid, stdClass $data, int $id = 0): stdClass {
        global $DB;
        $quiz = (new quizzes($this->book, $this->context))->get($quizid);
        $existing = $id ? $this->get($quiz->id, $id) : null;

        $override = (object) ['quizid' => $quiz->id, 'userid' => null, 'groupid' => null];
        if ($existing) {
            // An override stays with its user or group.
            $override->id = $existing->id;
            $override->userid = $existing->userid;
            $override->groupid = $existing->groupid;
        } else if (!empty($data->userid)) {
            $override->userid = (int) $data->userid;
            if (!is_enrolled($this->context, $override->userid, 'mod/interactivebook:attempt', true)) {
                throw new \moodle_exception('overridenotlearner', 'mod_interactivebook');
            }
        } else if (!empty($data->groupid)) {
            $override->groupid = (int) $data->groupid;
            if (!$DB->record_exists('groups', ['id' => $override->groupid, 'courseid' => $this->book->course])) {
                throw new \moodle_exception('overridenotgroup', 'mod_interactivebook');
            }
        } else {
            throw new \moodle_exception('overridenotarget', 'mod_interactivebook');
        }

        $any = false;
        foreach (self::FIELDS as $field) {
            $value = $data->$field ?? null;
            $override->$field = ($value === null || $value === '') ? null : max(0, (int) $value);
            $any = $any || $override->$field !== null;
        }
        $password = (string) ($data->{self::PASSWORD} ?? '');
        if (\core_text::strlen($password) > quiz_password::MAXLENGTH) {
            throw new \moodle_exception('errorpasswordlength', 'mod_interactivebook');
        }
        $override->{self::PASSWORD} = $password === '' ? null : $password;
        $any = $any || $password !== '';
        if (!$any) {
            throw new \moodle_exception('overridenothing', 'mod_interactivebook');
        }
        if ($override->maxattempts !== null && $override->maxattempts > 100) {
            throw new \moodle_exception('overridebadattempts', 'mod_interactivebook');
        }
        $open = $override->timeopen ?? (int) $quiz->timeopen;
        $close = $override->timeclose ?? (int) $quiz->timeclose;
        if ($open && $close && $close <= $open) {
            throw new \moodle_exception('errorclosebeforeopen', 'mod_interactivebook');
        }

        $duplicate = $override->userid
            ? ['quizid' => $quiz->id, 'userid' => $override->userid]
            : ['quizid' => $quiz->id, 'groupid' => $override->groupid];
        $other = $DB->get_record(self::TABLE, $duplicate);
        if ($other && (!$existing || $other->id != $existing->id)) {
            throw new \moodle_exception('overrideexists', 'mod_interactivebook');
        }

        $transaction = $DB->start_delegated_transaction();
        if ($existing) {
            $DB->update_record(self::TABLE, $override);
        } else {
            $override->id = $DB->insert_record(self::TABLE, $override);
        }
        (new attempts($this->book, $this->context))->update_time_due($quiz);
        $transaction->allow_commit();
        return $override;
    }

    /**
     * Deletes an override, and moves the deadlines of attempts in progress to match.
     *
     * @param int $quizid The quiz id. It must belong to this book.
     * @param int $id The override id.
     * @return void
     */
    public function delete(int $quizid, int $id): void {
        global $DB;
        $override = $this->get($quizid, $id);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['id' => $override->id]);
        (new attempts($this->book, $this->context))->update_time_due((new quizzes($this->book, $this->context))->get($quizid));
        $transaction->allow_commit();
    }

    /**
     * Deletes the overrides of some quizzes.
     *
     * @param int[] $quizids Quiz ids.
     * @return void
     */
    public static function delete_for_quizzes(array $quizids): void {
        global $DB;
        if (!$quizids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids);
        $DB->delete_records_select(self::TABLE, "quizid $insql", $params);
    }

    /**
     * Deletes a user's overrides in this book, or every user's. Group overrides are kept.
     *
     * @param int|null $userid The user id, or null for all users.
     * @return void
     */
    public function delete_for_user(?int $userid): void {
        global $DB;
        $sql = "SELECT z.id
                  FROM {" . quizzes::TABLE . "} z
                  JOIN {" . items::TABLE . "} i ON i.id = z.itemid
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE c.bookid = ?";
        $quizids = $DB->get_fieldset_sql($sql, [$this->book->id]);
        if (!$quizids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
        if ($userid === null) {
            $DB->delete_records_select(self::TABLE, "userid IS NOT NULL AND quizid $insql", $params);
        } else {
            $params['userid'] = $userid;
            $DB->delete_records_select(self::TABLE, "userid = :userid AND quizid $insql", $params);
        }
    }
}
