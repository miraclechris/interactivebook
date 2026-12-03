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

namespace mod_interactivebook\output;

use context_module;
use mod_interactivebook\local\attempts;
use mod_interactivebook\local\grading;
use mod_interactivebook\local\quizzes;
use moodle_url;
use question_engine;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * A quiz as a learner sees it in a chapter.
 *
 * Before the learner starts there is a Start button. Once started, the questions show inline in
 * a form that posts to attempt.php. With the interactive behaviour each question has its own
 * Check button; graded quizzes and quizzes marked all at once have a Submit all and finish
 * button. A practice attempt can be started again at any time. Once an attempt is submitted,
 * the learner sees it marked, with their grade, and can start a new attempt if they have any left.
 *
 * A quiz shown on its own page appears in the chapter as a short card with a link to quiz.php,
 * which shows the full quiz.
 *
 * Exporting for a template renders the questions, which adds their JavaScript and CSS to the
 * page, so it must happen before the page header is printed.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class practice_quiz implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param stdClass $book The interactivebook record.
     * @param context_module $context The module context.
     * @param stdClass $item The quiz item.
     * @param stdClass $quiz The quiz record.
     * @param int $userid The learner.
     * @param moodle_url|null $openurl For a quiz on its own page, the page's URL: only a link to it is shown.
     */
    public function __construct(
        /** @var stdClass The interactivebook record. */
        protected stdClass $book,
        /** @var context_module The module context. */
        protected context_module $context,
        /** @var stdClass The quiz item. */
        protected stdClass $item,
        /** @var stdClass The quiz record. */
        protected stdClass $quiz,
        /** @var int The learner. */
        protected int $userid,
        /** @var moodle_url|null The quiz's own page, when only a link to it is shown. */
        protected ?moodle_url $openurl = null,
    ) {
    }

    /**
     * Returns the template context.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $quiz = $this->quiz;
        $graded = !empty($quiz->graded);
        $deferred = $quiz->behaviour === 'deferredfeedback';
        $data = [
            'itemid' => $this->item->id,
            'name' => format_string($quiz->name, true, ['context' => $this->context, 'escape' => false]),
            'typelabel' => get_string($graded ? 'gradedquiz' : 'practicequiz', 'mod_interactivebook'),
            'actionurl' => (new moodle_url('/mod/interactivebook/attempt.php'))->out(false),
            'cmid' => $this->context->instanceid,
            'sesskey' => sesskey(),
        ];

        if (!has_capability('mod/interactivebook:attempt', $this->context, $this->userid)) {
            $data['cannotattempt'] = true;
            return $data;
        }

        $quizzes = new quizzes($this->book, $this->context);
        $count = count(array_filter($quizzes->get_slots($quiz->id), fn($slot) => !empty($slot->questionid)));
        $manager = new attempts($this->book, $this->context);

        if ($graded) {
            $data['gradeinfo'] = $this->get_grade_info($manager);
        }
        if ($this->openurl) {
            $data['open'] = ['url' => $this->openurl->out(false)];
            return $data;
        }

        $attempt = $manager->get_current($quiz->id, $this->userid);
        if ($attempt) {
            $data['attempt'] = $this->export_attempt($manager, $attempt, false, $count);
            $data['attempt']['canfinish'] = $graded || $deferred;
            $data['attempt']['canrestart'] = !$graded;
            return $data;
        }

        $last = $manager->get_last_finished($quiz->id, $this->userid, $graded);
        if ($last) {
            $data['review'] = $this->export_attempt($manager, $last, true, $count);
        }
        if (!$count) {
            $data['noquestions'] = true;
        } else if (!$manager->has_attempts_left($quiz, $this->userid)) {
            $data['noattemptsleft'] = true;
        } else {
            if ($last) {
                $label = get_string($graded ? 'startnewattempt' : 'startagain', 'mod_interactivebook');
                $intro = '';
            } else {
                $label = get_string($graded ? 'startattempt' : 'startpractice', 'mod_interactivebook');
                $introstring = $graded ? 'gradedintro' : ($deferred ? 'practiceintrodeferred' : 'practiceintro');
                $intro = get_string('practicequestioncount', 'mod_interactivebook', $count) . ' ' .
                    get_string($introstring, 'mod_interactivebook');
            }
            $data['start'] = ['label' => $label, 'intro' => $intro, 'primary' => !$last];
        }
        return $data;
    }

    /**
     * Returns the template context of one attempt's questions.
     *
     * @param attempts $manager The attempts manager.
     * @param stdClass $attempt The attempt.
     * @param bool $readonly True to show a finished attempt for review.
     * @param int $count The number of questions in the quiz now.
     * @return array
     */
    protected function export_attempt(attempts $manager, stdClass $attempt, bool $readonly, int $count): array {
        global $PAGE;

        $quba = $manager->load_usage($attempt);
        $options = $manager->get_display_options($readonly);
        $questions = question_engine::initialise_js();
        foreach ($quba->get_slots() as $slot) {
            $questions .= $quba->render_question_head_html($slot);
            $questions .= $quba->render_question($slot, $options, (string) $slot);
        }

        $data = [
            'attemptid' => $attempt->id,
            'questions' => $questions,
        ];
        if (!$readonly) {
            $data['formid'] = 'mod_interactivebook-attempt-' . $attempt->id;
            $data['slots'] = implode(',', $quba->get_slots());
            // A graded attempt cannot be started again, so it keeps the questions it began with.
            $data['outofdate'] = empty($this->quiz->graded) && $count > 0 && !$manager->is_up_to_date($attempt, $quba);
            $PAGE->requires->js_call_amd('core_question/question_engine', 'initForm', ['#' . $data['formid']]);
        }
        $score = $manager->get_score($quba);
        if ($score) {
            $data['score'] = get_string('practicescore', 'mod_interactivebook', (object) [
                'mark' => format_float($score[0], 2),
                'max' => format_float($score[1], 2),
            ]);
        } else if ($readonly && $manager->needs_grading($quba)) {
            $data['score'] = get_string('awaitinggrading', 'mod_interactivebook');
        }
        return $data;
    }

    /**
     * Returns what a learner sees about a graded quiz: its grading and their grade.
     *
     * @param attempts $manager The attempts manager.
     * @return array lines (strings), and grade if the learner has one.
     */
    protected function get_grade_info(attempts $manager): array {
        $quiz = $this->quiz;
        $info = ['lines' => [quizzes::describe_grading($quiz)]];
        if (!empty($quiz->maxattempts)) {
            $info['lines'][] = get_string('attemptsused', 'mod_interactivebook', (object) [
                'used' => $manager->count_graded($quiz->id, $this->userid),
                'allowed' => (int) $quiz->maxattempts,
            ]);
        }
        $grade = (new grading($this->book, $this->context))->get_user_grade($quiz, $this->userid);
        if ($grade !== null) {
            $info['grade'] = get_string('yourgrade', 'mod_interactivebook', (object) [
                'grade' => format_float($grade, 2),
                'max' => format_float((float) $quiz->grade, 2),
            ]);
        }
        return $info;
    }
}
