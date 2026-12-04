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

/**
 * The password a learner needs to start or continue an attempt at a graded quiz, as in the core
 * Quiz's "Require password" rule.
 *
 * The quiz's own password applies unless an override changes it. A learner's own override password
 * replaces it; otherwise each of their groups' override passwords is accepted instead.
 *
 * A password is entered with the Start attempt button. The attempt it starts is then unlocked for
 * the rest of the learner's session. In a new session, an attempt in progress asks for the password
 * again before its questions are shown or its answers are saved. Each new attempt needs the password
 * again. Passwords are compared with hash_equals().
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_password {
    /** @var int The longest password allowed, the size of the database fields. */
    public const MAXLENGTH = 255;

    /** @var string The session property holding the ids of unlocked attempts. */
    protected const SESSIONKEY = 'mod_interactivebook_unlockedattempts';

    /**
     * Returns the passwords that let a learner attempt a quiz.
     *
     * @param stdClass $quiz The quiz, after overrides::apply() for the learner.
     * @return string[] The accepted passwords, or none if the quiz needs no password.
     */
    public static function get_accepted(stdClass $quiz): array {
        if (empty($quiz->graded)) {
            // Only graded quizzes are restricted. Practice quizzes are always open to try.
            return [];
        }
        if (isset($quiz->passwords)) {
            $passwords = $quiz->passwords;
        } else {
            $passwords = [(string) ($quiz->password ?? '')];
        }
        return array_values(array_filter(array_map('strval', $passwords), fn($password) => $password !== ''));
    }

    /**
     * Returns whether a learner needs a password to attempt a quiz.
     *
     * @param stdClass $quiz The quiz, after overrides::apply() for the learner.
     * @return bool
     */
    public static function is_required(stdClass $quiz): bool {
        return (bool) self::get_accepted($quiz);
    }

    /**
     * Checks a password a learner entered.
     *
     * @param stdClass $quiz The quiz, after overrides::apply() for the learner.
     * @param string $entered The password entered.
     * @return bool True if the quiz needs no password, or the password is one of those accepted.
     */
    public static function check(stdClass $quiz, string $entered): bool {
        $accepted = self::get_accepted($quiz);
        if (!$accepted) {
            return true;
        }
        $match = false;
        foreach ($accepted as $password) {
            // Every password is compared, in constant time for each.
            $match = hash_equals($password, $entered) || $match;
        }
        return $match;
    }

    /**
     * Returns whether an attempt was unlocked with the password in this session.
     *
     * @param int $attemptid The attempt id.
     * @return bool
     */
    public static function is_unlocked(int $attemptid): bool {
        global $SESSION;
        return !empty($SESSION->{self::SESSIONKEY}[$attemptid]);
    }

    /**
     * Marks an attempt as unlocked for the rest of this session.
     *
     * @param int $attemptid The attempt id.
     * @return void
     */
    public static function unlock(int $attemptid): void {
        global $SESSION;
        $unlocked = $SESSION->{self::SESSIONKEY} ?? [];
        $unlocked[$attemptid] = true;
        $SESSION->{self::SESSIONKEY} = $unlocked;
    }

    /**
     * Forgets an unlocked attempt, for example once it is submitted.
     *
     * @param int $attemptid The attempt id.
     * @return void
     */
    public static function lock(int $attemptid): void {
        global $SESSION;
        if (isset($SESSION->{self::SESSIONKEY})) {
            unset($SESSION->{self::SESSIONKEY}[$attemptid]);
        }
    }

    /**
     * Returns whether a learner may see and answer an attempt in progress now.
     *
     * @param stdClass $quiz The quiz, after overrides::apply() for the learner.
     * @param int $attemptid The attempt id.
     * @return bool
     */
    public static function can_continue(stdClass $quiz, int $attemptid): bool {
        return !self::is_required($quiz) || self::is_unlocked($attemptid);
    }
}
