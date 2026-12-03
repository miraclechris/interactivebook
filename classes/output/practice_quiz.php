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
use mod_interactivebook\local\quizzes;
use moodle_url;
use question_engine;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * A practice quiz as a learner sees it in a chapter.
 *
 * Before the learner starts there is a Start button. Once started, the questions show inline in
 * a form that posts to attempt.php, each with its own Check button, and the learner can start
 * again at any time.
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
    ) {
    }

    /**
     * Returns the template context.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $PAGE;

        $cmid = $this->context->instanceid;
        $data = [
            'itemid' => $this->item->id,
            'name' => format_string($this->quiz->name, true, ['context' => $this->context, 'escape' => false]),
            'actionurl' => (new moodle_url('/mod/interactivebook/attempt.php'))->out(false),
            'cmid' => $cmid,
            'sesskey' => sesskey(),
        ];

        if (!has_capability('mod/interactivebook:attempt', $this->context, $this->userid)) {
            $data['cannotattempt'] = true;
            return $data;
        }

        $quizzes = new quizzes($this->book, $this->context);
        $count = count(array_filter($quizzes->get_slots($this->quiz->id), fn($slot) => !empty($slot->questionid)));
        $manager = new attempts($this->book, $this->context);
        $attempt = $manager->get_current($this->quiz->id, $this->userid);

        if (!$attempt) {
            if (!$count) {
                $data['noquestions'] = true;
            } else {
                $data['start'] = ['questioncount' => get_string('practicequestioncount', 'mod_interactivebook', $count)];
            }
            return $data;
        }

        $quba = $manager->load_usage($attempt);
        $options = $manager->get_display_options();
        $questions = question_engine::initialise_js();
        foreach ($quba->get_slots() as $slot) {
            $questions .= $quba->render_question_head_html($slot);
            $questions .= $quba->render_question($slot, $options, (string) $slot);
        }

        $formid = 'mod_interactivebook-attempt-' . $attempt->id;
        $PAGE->requires->js_call_amd('core_question/question_engine', 'initForm', ['#' . $formid]);

        $attemptdata = [
            'attemptid' => $attempt->id,
            'formid' => $formid,
            'slots' => implode(',', $quba->get_slots()),
            'questions' => $questions,
            'outofdate' => !$manager->is_up_to_date($attempt, $quba) && $count > 0,
        ];
        $score = $manager->get_score($quba);
        if ($score) {
            $attemptdata['score'] = get_string('practicescore', 'mod_interactivebook', (object) [
                'mark' => format_float($score[0], 2, true, true),
                'max' => format_float($score[1], 2, true, true),
            ]);
        }
        $data['attempt'] = $attemptdata;
        return $data;
    }
}
