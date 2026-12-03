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

/**
 * Lets a teacher review a learner's graded quiz attempt, with a link to mark each question.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\attempts;
use mod_interactivebook\local\report;

$id = required_param('id', PARAM_INT);               // Course module id.
$attemptid = required_param('attemptid', PARAM_INT); // The attempt.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:viewreports', $context);

$attempts = new attempts($book, $context);
$report = new report($book, $context, $cm);
$attempt = $attempts->get($attemptid);
if (empty($attempt->graded) || !$report->can_see_user((int) $attempt->userid)) {
    throw new moodle_exception('noreviewattempt', 'mod_interactivebook');
}
$quiz = $report->get_quiz((int) $attempt->quizid);
$student = core_user::get_user($attempt->userid, '*', MUST_EXIST);

$PAGE->set_url('/mod/interactivebook/review.php', ['id' => $cm->id, 'attemptid' => $attempt->id]);
$PAGE->set_title(get_string('reviewattempt', 'mod_interactivebook') . ' | ' . format_string($quiz->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->set_secondary_active_tab('mod_interactivebook_reports');
$reporturl = new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id, 'quizid' => $quiz->id]);
$PAGE->navbar->add(
    get_string('reports', 'mod_interactivebook'),
    new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id])
);
$PAGE->navbar->add(format_string($quiz->name), $reporturl);
$PAGE->navbar->add(get_string('reviewattempt', 'mod_interactivebook'));

$finished = $attempt->state === attempts::FINISHED;
$quba = $attempts->load_usage($attempt);
$options = $attempts->get_display_options(true);
$options->history = question_display_options::VISIBLE;
$cangrade = $finished && has_capability('mod/interactivebook:grade', $context);
if (!$finished) {
    // Answers in an unfinished attempt are not marked yet, so do not give the right answers away.
    $options->correctness = question_display_options::HIDDEN;
    $options->marks = question_display_options::MAX_ONLY;
    $options->feedback = question_display_options::HIDDEN;
    $options->numpartscorrect = question_display_options::HIDDEN;
    $options->generalfeedback = question_display_options::HIDDEN;
    $options->rightanswer = question_display_options::HIDDEN;
}

// Rendering the questions adds their JavaScript and CSS, so it happens before the header.
$questions = question_engine::initialise_js();
foreach ($quba->get_slots() as $slot) {
    $questions .= $quba->render_question_head_html($slot);
    $questions .= $quba->render_question($slot, $options, (string) $slot);
    if ($cangrade) {
        // Core's own link opens a popup window, so the book links to a page of its own instead.
        $commenturl = new moodle_url('/mod/interactivebook/comment.php', [
            'id' => $cm->id,
            'attemptid' => $attempt->id,
            'slot' => $slot,
        ]);
        $questions .= html_writer::div(
            html_writer::link($commenturl, get_string('commentormark', 'question'), ['class' => 'btn btn-secondary']),
            'mod_interactivebook-commentlink mb-4'
        );
    }
}

\mod_interactivebook\event\attempt_reviewed::create([
    'context' => $context,
    'objectid' => $attempt->id,
    'relateduserid' => $attempt->userid,
    'other' => ['quizid' => (int) $quiz->id],
])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($quiz->name));

// A summary of the attempt.
if (!$finished) {
    $state = get_string('stateinprogress', 'mod_interactivebook');
    $grade = '-';
} else if (report::needs_grading($attempt)) {
    $state = get_string('statesubmitted', 'mod_interactivebook');
    $grade = get_string('needsgrading', 'mod_interactivebook');
} else {
    $state = get_string('statesubmitted', 'mod_interactivebook');
    $grade = get_string('gradeoutof', 'mod_interactivebook', (object) [
        'grade' => format_float((float) $attempt->fraction * (float) $quiz->grade, 2),
        'max' => format_float((float) $quiz->grade, 2),
    ]);
}
$summary = new html_table();
$summary->attributes['class'] = 'generaltable generalbox mod_interactivebook-attemptsummary';
$summary->data = [
    [
        get_string('learner', 'mod_interactivebook'),
        $OUTPUT->user_picture($student, ['courseid' => $course->id, 'includefullname' => true]),
    ],
    [get_string('attempt', 'mod_interactivebook'), (int) $attempt->attempt],
    [get_string('state', 'mod_interactivebook'), $state],
    [get_string('started', 'mod_interactivebook'), userdate($attempt->timestart)],
    [get_string('submitted', 'mod_interactivebook'), $attempt->timefinish ? userdate($attempt->timefinish) : '-'],
    [get_string('gradenoun'), $grade],
];
echo html_writer::table($summary);

echo html_writer::div($questions, 'mod_interactivebook-review');
echo html_writer::link($reporturl, get_string('backtoreport', 'mod_interactivebook'), ['class' => 'btn btn-secondary']);
echo $OUTPUT->footer();
