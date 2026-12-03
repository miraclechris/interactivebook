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

use question_display_options;
use stdClass;

/**
 * What learners see of their submitted graded attempts, as the teacher chose in the quiz settings.
 *
 * Each quiz has two sets of flags: one for the time after a learner submits, until the quiz
 * closes, and one for the time after it closes. A quiz with no close date uses the first set.
 * Practice quizzes are the learners' own, so they always show everything.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_options {
    /** @var int The learner's answers and the questions. Without it, only the grade is shown. */
    public const ATTEMPT = 1;

    /** @var int Whether each answer is right or wrong. */
    public const CORRECTNESS = 2;

    /** @var int The marks for each question and for the attempt. */
    public const MARKS = 4;

    /** @var int Feedback on the answer given. */
    public const SPECIFICFEEDBACK = 8;

    /** @var int The question's general feedback. */
    public const GENERALFEEDBACK = 16;

    /** @var int The right answer. */
    public const RIGHTANSWER = 32;

    /** @var int The overall feedback for the attempt's grade. */
    public const OVERALLFEEDBACK = 64;

    /** @var int Everything. */
    public const ALL = 127;

    /**
     * Returns the flags with their language string names, in the order they are shown.
     *
     * @return array Language string names keyed by flag.
     */
    public static function get_flags(): array {
        return [
            self::ATTEMPT => 'reviewattemptflag',
            self::CORRECTNESS => 'reviewcorrectness',
            self::MARKS => 'reviewmarks',
            self::SPECIFICFEEDBACK => 'reviewspecificfeedback',
            self::GENERALFEEDBACK => 'reviewgeneralfeedback',
            self::RIGHTANSWER => 'reviewrightanswer',
            self::OVERALLFEEDBACK => 'reviewoverallfeedback',
        ];
    }

    /**
     * Returns the flags that apply to a learner's submitted attempt now.
     *
     * @param stdClass $quiz The quiz record.
     * @param stdClass $attempt The attempt record.
     * @param int $now The time now.
     * @return int The flags.
     */
    public static function get_for_attempt(stdClass $quiz, stdClass $attempt, int $now): int {
        if (empty($attempt->graded)) {
            return self::ALL;
        }
        return self::get_for_graded_quiz($quiz, $now);
    }

    /**
     * Returns the flags that apply to a graded quiz's submitted attempts now.
     *
     * @param stdClass $quiz The quiz record.
     * @param int $now The time now.
     * @return int The flags.
     */
    public static function get_for_graded_quiz(stdClass $quiz, int $now): int {
        if (!empty($quiz->timeclose) && $now > $quiz->timeclose) {
            return (int) ($quiz->reviewclosed ?? self::ALL);
        }
        return (int) ($quiz->reviewafter ?? self::ALL);
    }

    /**
     * Hides from question display options what the flags do not allow.
     *
     * @param question_display_options $options The options, changed in place.
     * @param int $flags The flags.
     * @return question_display_options The same options.
     */
    public static function apply(question_display_options $options, int $flags): question_display_options {
        if (!($flags & self::CORRECTNESS)) {
            $options->correctness = question_display_options::HIDDEN;
            $options->numpartscorrect = question_display_options::HIDDEN;
        }
        if (!($flags & self::MARKS)) {
            $options->marks = question_display_options::MAX_ONLY;
        }
        if (!($flags & self::SPECIFICFEEDBACK)) {
            $options->feedback = question_display_options::HIDDEN;
            $options->numpartscorrect = question_display_options::HIDDEN;
        }
        if (!($flags & self::GENERALFEEDBACK)) {
            $options->generalfeedback = question_display_options::HIDDEN;
        }
        if (!($flags & self::RIGHTANSWER)) {
            $options->rightanswer = question_display_options::HIDDEN;
        }
        // Teachers' comments are feedback too.
        if (!($flags & self::SPECIFICFEEDBACK)) {
            $options->manualcomment = question_display_options::HIDDEN;
        }
        return $options;
    }

    /**
     * Turns form checkboxes into flags.
     *
     * @param array|null $checked The checked boxes, keyed by flag.
     * @return int The flags.
     */
    public static function from_form(?array $checked): int {
        $flags = 0;
        foreach (array_keys(self::get_flags()) as $flag) {
            if (!empty($checked[$flag])) {
                $flags |= $flag;
            }
        }
        return $flags;
    }

    /**
     * Turns flags into form checkboxes.
     *
     * @param int $flags The flags.
     * @return array 1 or 0 keyed by flag.
     */
    public static function to_form(int $flags): array {
        $checked = [];
        foreach (array_keys(self::get_flags()) as $flag) {
            $checked[$flag] = ($flags & $flag) ? 1 : 0;
        }
        return $checked;
    }
}
