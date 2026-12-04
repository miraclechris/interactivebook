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
 * Handles the forms of a quiz, then returns to the quiz in its chapter or on its own page.
 *
 * Actions: start or restart a quiz (itemid), save the answers in an attempt (attemptid), for
 * example when the learner presses a question's Check button, or unlock an attempt in progress
 * (attemptid) with the quiz password. Saving with the finish button pressed also submits the attempt.
 *
 * A graded quiz with a password needs it to start an attempt, sent as quizpassword with the
 * start button. The attempt is then unlocked for this session; in another session, it must be
 * unlocked with the password again before its answers can be saved. A quiz that needs Safe Exam
 * Browser only takes requests that pass its SEB checks.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\attempts;
use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;
use mod_interactivebook\local\overrides;
use mod_interactivebook\local\quiz_password;
use mod_interactivebook\local\quizzes;
use mod_interactivebook\local\seb;

$id = required_param('id', PARAM_INT);                 // Course module id.
$action = required_param('action', PARAM_ALPHA);       // One of start, restart, process or unlock.
$itemid = optional_param('itemid', 0, PARAM_INT);      // The quiz item, to start or restart.
$attemptid = optional_param('attemptid', 0, PARAM_INT); // The attempt, to process.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:view', $context);
require_capability('mod/interactivebook:attempt', $context);
require_sesskey();

$PAGE->set_url('/mod/interactivebook/attempt.php', ['id' => $cm->id]);

$quizzes = new quizzes($book, $context);
$attempts = new attempts($book, $context);

if ($action === 'process' || $action === 'unlock') {
    $attempt = $attempts->get($attemptid);
    if ((int) $attempt->userid !== (int) $USER->id) {
        throw new moodle_exception('notyourattempt', 'mod_interactivebook');
    }
    $quiz = $quizzes->get($attempt->quizid);
} else if ($action === 'start' || $action === 'restart') {
    $quiz = $quizzes->get_for_item($itemid);
    $quiz->chapterid = $DB->get_field(items::TABLE, 'chapterid', ['id' => $quiz->itemid], MUST_EXIST);
} else {
    throw new moodle_exception('invalidaction', 'mod_interactivebook');
}

// The quiz must be in a chapter this user can see.
$visible = (new chapters($book, $context))->get_visible(has_capability('mod/interactivebook:viewhiddenchapters', $context));
if (!isset($visible[$quiz->chapterid])) {
    throw new moodle_exception('chapternotfound', 'mod_interactivebook');
}

// Back to the quiz: its own page, or its place in the chapter.
if (!empty($quiz->standalone)) {
    $returnurl = quizzes::page_url($context, (object) ['id' => $quiz->itemid]);
} else {
    $returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $quiz->chapterid]);
}
$returnurl->set_anchor('mod_interactivebook-quiz-' . $quiz->itemid);

// The learner's own dates, attempts and password, if they have overrides.
$quiz = (new overrides($book, $context))->apply($quiz, (int) $USER->id);
// A quiz that needs Safe Exam Browser takes answers only from SEB, checked as on the quiz's own page.
if (seb::check_access($quiz, $context) !== null) {
    $message = get_string('sebrequired_notseb', 'mod_interactivebook');
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_WARNING);
}
$passwordwrong = function () use ($returnurl): void {
    redirect($returnurl, get_string('quizpassworderror', 'mod_interactivebook'), null, \core\output\notification::NOTIFY_ERROR);
};

if ($action === 'process' || $action === 'unlock') {
    if ($attempt->state !== attempts::IN_PROGRESS) {
        // An old form, for example from another tab after starting again.
        redirect($returnurl, get_string('attemptfinished', 'mod_interactivebook'), null, \core\output\notification::NOTIFY_INFO);
    }
    if ($action === 'unlock') {
        if (!quiz_password::check($quiz, optional_param('quizpassword', '', PARAM_RAW))) {
            $passwordwrong();
        }
        quiz_password::unlock((int) $attempt->id);
        redirect($returnurl);
    }
    if (!quiz_password::can_continue($quiz, (int) $attempt->id)) {
        // A new session: the answers are only saved once the password is entered again.
        $message = get_string('quizpasswordcontinue', 'mod_interactivebook');
        redirect($returnurl, $message, null, \core\output\notification::NOTIFY_WARNING);
    }
    try {
        if (optional_param('finish', '', PARAM_RAW) !== '') {
            $attempts->submit($attempt);
            quiz_password::lock((int) $attempt->id);
            // As in the core Quiz, the next visit is checked for SEB again.
            seb::clear_session_access((int) $quiz->id);
            redirect($returnurl);
        }
        $attempts->process($attempt);
    } catch (moodle_exception $e) {
        if ($e->errorcode !== 'attemptoverdue') {
            throw $e;
        }
        redirect($returnurl, get_string('attemptoverdue', 'mod_interactivebook'), null, \core\output\notification::NOTIFY_WARNING);
    }

    // Return to the question that was checked, if there was one.
    $quba = $attempts->load_usage($attempt);
    foreach ($quba->get_slots() as $slot) {
        if (optional_param($quba->get_field_prefix($slot) . '-submit', '', PARAM_RAW) !== '') {
            $returnurl->set_anchor('question-' . $quba->get_id() . '-' . $slot);
            break;
        }
    }
} else {
    if (!$attempts->has_attempts_left($quiz, $USER->id) && !$attempts->get_current($quiz->id, $USER->id)) {
        redirect($returnurl, get_string('noattemptsleft', 'mod_interactivebook'), null, \core\output\notification::NOTIFY_INFO);
    }
    $closed = attempts::get_closed_reason($quiz, time());
    if ($closed) {
        $message = get_string($closed === 'notopen' ? 'quiznotopen' : 'quizclosed', 'mod_interactivebook');
        redirect($returnurl, $message, null, \core\output\notification::NOTIFY_INFO);
    }
    // Checked before starting, so that a wrong password starts nothing.
    if (!quiz_password::check($quiz, optional_param('quizpassword', '', PARAM_RAW))) {
        $passwordwrong();
    }
    $started = $attempts->start($quiz->id, $USER->id);
    if (!$started) {
        redirect($returnurl, get_string('noquestionsyet', 'mod_interactivebook'), null, \core\output\notification::NOTIFY_INFO);
    }
    if (quiz_password::is_required($quiz)) {
        quiz_password::unlock((int) $started->id);
    }
}

redirect($returnurl);
