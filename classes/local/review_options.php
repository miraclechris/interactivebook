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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/questionlib.php');

/**
 * What learners see of their graded attempts, as the teacher chose in the quiz settings.
 *
 * As in the core Quiz, each quiz has a set of flags for each of four times: during the attempt,
 * immediately after it is submitted (for two minutes), later while the quiz is still open, and
 * after the quiz closes. A quiz with no close date never reaches the last. During the attempt only
 * some flags apply, and only with behaviours such as interactive that mark questions before the
 * attempt is submitted. Practice quizzes are the learners' own, so they always show everything.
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

    /** @var int The marks each question and the attempt earned. Needs MAXMARKS. */
    public const MARKS = 4;

    /** @var int Feedback on the answer given. */
    public const SPECIFICFEEDBACK = 8;

    /** @var int The question's general feedback. */
    public const GENERALFEEDBACK = 16;

    /** @var int The right answer. */
    public const RIGHTANSWER = 32;

    /** @var int The overall feedback for the attempt's grade. */
    public const OVERALLFEEDBACK = 64;

    /** @var int The marks each question is out of. */
    public const MAXMARKS = 128;

    /** @var int Everything. */
    public const ALL = 255;

    /** @var int The flags that can apply during an attempt. The questions themselves always show. */
    public const DURING_FLAGS = self::CORRECTNESS | self::MAXMARKS | self::MARKS | self::SPECIFICFEEDBACK |
        self::GENERALFEEDBACK | self::RIGHTANSWER;

    /** @var string While the learner is answering. */
    public const DURING = 'reviewduring';

    /** @var string For two minutes after the learner submits. */
    public const IMMEDIATELY_AFTER = 'reviewimmediately';

    /** @var string From then until the quiz closes, or always if it has no close date. */
    public const LATER_WHILE_OPEN = 'reviewafter';

    /** @var string After the quiz closes. */
    public const AFTER_CLOSE = 'reviewclosed';

    /** @var int Seconds after submitting that count as immediately after, as in the core Quiz. */
    public const IMMEDIATELY_AFTER_PERIOD = 120;

    /**
     * Returns the times, as the names of the quiz fields that hold their flags, in the order they are shown.
     *
     * @return string[]
     */
    public static function get_times(): array {
        return [self::DURING, self::IMMEDIATELY_AFTER, self::LATER_WHILE_OPEN, self::AFTER_CLOSE];
    }

    /**
     * Returns the flags with their language string names, in the order they are shown.
     *
     * @param string|null $time One of the times, to leave out flags that do not apply then, or null for all.
     * @return array Language string names keyed by flag.
     */
    public static function get_flags(?string $time = null): array {
        $flags = [
            self::ATTEMPT => 'reviewattemptflag',
            self::CORRECTNESS => 'reviewcorrectness',
            self::MAXMARKS => 'reviewmaxmarks',
            self::MARKS => 'reviewmarks',
            self::SPECIFICFEEDBACK => 'reviewspecificfeedback',
            self::GENERALFEEDBACK => 'reviewgeneralfeedback',
            self::RIGHTANSWER => 'reviewrightanswer',
            self::OVERALLFEEDBACK => 'reviewoverallfeedback',
        ];
        if ($time === self::DURING) {
            $flags = array_filter($flags, fn($flag) => ($flag & self::DURING_FLAGS) !== 0, ARRAY_FILTER_USE_KEY);
        }
        return $flags;
    }

    /**
     * Returns the flags with the names that question behaviours use for display options they do not use.
     *
     * @return array Flags keyed by display option name, as in question_behaviour::get_unused_display_options().
     */
    public static function get_behaviour_option_names(): array {
        return [
            'correctness' => self::CORRECTNESS,
            'maxmarks' => self::MAXMARKS,
            'marks' => self::MARKS,
            'specificfeedback' => self::SPECIFICFEEDBACK,
            'generalfeedback' => self::GENERALFEEDBACK,
            'rightanswer' => self::RIGHTANSWER,
        ];
    }

    /**
     * Returns the flags that a question behaviour can use during an attempt.
     *
     * Behaviours such as deferred feedback mark nothing until the attempt is submitted, so they use none.
     *
     * @param string $behaviour The behaviour name.
     * @return int The flags.
     */
    public static function get_usable_during(string $behaviour): int {
        if (!attempts::is_behaviour_installed($behaviour)) {
            // Attempts at a quiz whose behaviour has been uninstalled use the default.
            $behaviour = attempts::PRACTICE_BEHAVIOUR;
        }
        $flags = self::DURING_FLAGS;
        $names = self::get_behaviour_option_names();
        foreach (\question_engine::get_behaviour_unused_display_options($behaviour) as $unused) {
            $flags &= ~($names[$unused] ?? 0);
        }
        return $flags;
    }

    /**
     * Works out which of the times an attempt is at now, as the core Quiz does.
     *
     * @param stdClass $quiz The quiz record, with the learner's overrides applied.
     * @param stdClass $attempt The attempt record.
     * @param int $now The time now.
     * @return string One of the times.
     */
    public static function get_time(stdClass $quiz, stdClass $attempt, int $now): string {
        if (($attempt->state ?? '') === attempts::IN_PROGRESS) {
            return self::DURING;
        }
        if (!empty($quiz->timeclose) && $now >= $quiz->timeclose) {
            return self::AFTER_CLOSE;
        }
        if ($now < (int) $attempt->timefinish + self::IMMEDIATELY_AFTER_PERIOD) {
            return self::IMMEDIATELY_AFTER;
        }
        return self::LATER_WHILE_OPEN;
    }

    /**
     * Returns the flags that apply to a learner's attempt now.
     *
     * During an attempt the questions always show, and only the flags the quiz's behaviour can use apply.
     *
     * @param stdClass $quiz The quiz record, with the learner's overrides applied.
     * @param stdClass $attempt The attempt record.
     * @param int $now The time now.
     * @return int The flags.
     */
    public static function get_for_attempt(stdClass $quiz, stdClass $attempt, int $now): int {
        if (empty($attempt->graded)) {
            return self::ALL;
        }
        $time = self::get_time($quiz, $attempt, $now);
        $flags = (int) ($quiz->$time ?? self::ALL);
        if ($time === self::DURING) {
            $flags = self::ATTEMPT | ($flags & self::get_usable_during((string) $quiz->behaviour));
        }
        return $flags;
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
        if (!($flags & self::MAXMARKS)) {
            $options->marks = question_display_options::HIDDEN;
        } else if (!($flags & self::MARKS)) {
            $options->marks = question_display_options::MAX_ONLY;
        }
        if (!($flags & self::SPECIFICFEEDBACK)) {
            $options->feedback = question_display_options::HIDDEN;
            $options->numpartscorrect = question_display_options::HIDDEN;
            // Teachers' comments are feedback too.
            $options->manualcomment = question_display_options::HIDDEN;
        }
        if (!($flags & self::GENERALFEEDBACK)) {
            $options->generalfeedback = question_display_options::HIDDEN;
        }
        if (!($flags & self::RIGHTANSWER)) {
            $options->rightanswer = question_display_options::HIDDEN;
        }
        return $options;
    }

    /**
     * Tells whether the flags show the learner's marks: they need the maximum marks too.
     *
     * @param int $flags The flags.
     * @return bool
     */
    public static function shows_marks(int $flags): bool {
        return ($flags & (self::MARKS | self::MAXMARKS)) === (self::MARKS | self::MAXMARKS);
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
