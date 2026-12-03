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
 * Lets a teacher comment on and mark one question of a learner's submitted graded attempt.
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
$slot = required_param('slot', PARAM_INT);           // The question's slot in the attempt.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:viewreports', $context);
require_capability('mod/interactivebook:grade', $context);

$attempts = new attempts($book, $context);
$report = new report($book, $context, $cm);
$attempt = $attempts->get($attemptid);
if (empty($attempt->graded) || !$report->can_see_user((int) $attempt->userid)) {
    throw new moodle_exception('noreviewattempt', 'mod_interactivebook');
}
if ($attempt->state !== attempts::FINISHED) {
    throw new moodle_exception('attemptnotfinished', 'mod_interactivebook');
}
$quiz = $report->get_quiz((int) $attempt->quizid);
$quba = $attempts->load_usage($attempt);
if (!in_array($slot, $quba->get_slots())) {
    throw new moodle_exception('invalidslot', 'mod_interactivebook');
}
$student = core_user::get_user($attempt->userid, '*', MUST_EXIST);

$PAGE->set_url('/mod/interactivebook/comment.php', ['id' => $cm->id, 'attemptid' => $attempt->id, 'slot' => $slot]);
$PAGE->set_title(get_string('gradequestion', 'mod_interactivebook') . ' | ' . format_string($quiz->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->set_secondary_active_tab('mod_interactivebook_reports');
$reviewurl = new moodle_url('/mod/interactivebook/review.php', ['id' => $cm->id, 'attemptid' => $attempt->id]);
$reviewurl->set_anchor('question-' . $quba->get_id() . '-' . $slot);
$PAGE->navbar->add(
    get_string('reports', 'mod_interactivebook'),
    new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id])
);
$PAGE->navbar->add(
    format_string($quiz->name),
    new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id, 'quizid' => $quiz->id])
);
$PAGE->navbar->add(get_string('reviewattempt', 'mod_interactivebook'), $reviewurl);
$PAGE->navbar->add(get_string('gradequestion', 'mod_interactivebook'));

$error = false;
if (optional_param('cancel', '', PARAM_RAW) !== '') {
    redirect($reviewurl);
}
if (optional_param('savegrade', '', PARAM_RAW) !== '' && confirm_sesskey()) {
    try {
        $attempts->save_manual_grade($attempt, $slot);
        \mod_interactivebook\event\question_manually_graded::create([
            'context' => $context,
            'objectid' => $attempt->id,
            'relateduserid' => $attempt->userid,
            'other' => ['quizid' => (int) $quiz->id, 'slot' => $slot],
        ])->trigger();
        redirect($reviewurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        // A mark out of range, or a form that is out of date, is shown on the form again.
        if (!in_array($e->errorcode, ['invalidmark', 'gradeoutofdate'])) {
            throw $e;
        }
        $error = $e->errorcode;
    }
}

// Rendering the question adds its JavaScript and CSS, so it happens before the header.
$options = $attempts->get_display_options(true);
$options->generalfeedback = question_display_options::HIDDEN;
$options->manualcomment = question_display_options::EDITABLE;
$question = question_engine::initialise_js();
$question .= $quba->render_question_head_html($slot);
$question .= $quba->render_question($slot, $options, (string) $slot);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('gradequestion', 'mod_interactivebook'));
echo html_writer::tag('p', get_string('gradequestionfor', 'mod_interactivebook', (object) [
    'user' => fullname($student),
    'attempt' => (int) $attempt->attempt,
    'quiz' => format_string($quiz->name),
]));
if ($error) {
    echo $OUTPUT->notification(get_string($error, 'mod_interactivebook'), \core\output\notification::NOTIFY_ERROR);
}

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $PAGE->url->out(false),
    'id' => 'mod_interactivebook-commentform',
    'class' => 'mform',
]);
echo $question;
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'slots', 'value' => $slot]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::start_div('mt-3');
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'name' => 'savegrade',
    'value' => get_string('savechanges'),
    'class' => 'btn btn-primary me-2',
]);
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'name' => 'cancel',
    'value' => get_string('cancel'),
    'class' => 'btn btn-secondary',
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
