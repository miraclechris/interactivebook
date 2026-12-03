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
 * Teachers' report of graded quiz attempts: the book's graded quizzes, or the learners and
 * attempts of one quiz.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\report;

$id = required_param('id', PARAM_INT);                          // Course module id.
$quizid = optional_param('quizid', 0, PARAM_INT);               // The quiz, or 0 to list the quizzes.
$needsgrading = optional_param('needsgrading', 0, PARAM_BOOL);  // Only attempts waiting to be marked.
$regradeaction = optional_param('regrade', '', PARAM_ALPHA);    // A posted regrade, or a dry run of one.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:viewreports', $context);

$report = new report($book, $context, $cm);
$quiz = $quizid ? $report->get_quiz($quizid) : null;

$urlparams = ['id' => $cm->id];
if ($quiz) {
    $urlparams['quizid'] = $quiz->id;
    if ($needsgrading) {
        $urlparams['needsgrading'] = 1;
    }
}
$PAGE->set_url('/mod/interactivebook/report.php', $urlparams);
$PAGE->set_title(get_string('reports', 'mod_interactivebook') . ' | ' . format_string($book->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->set_secondary_active_tab('mod_interactivebook_reports');

$indexurl = new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id]);
if ($quiz) {
    $PAGE->navbar->add(get_string('reports', 'mod_interactivebook'), $indexurl);
    $PAGE->navbar->add(format_string($quiz->name));
} else {
    $PAGE->navbar->add(get_string('reports', 'mod_interactivebook'));
}

// Regrading the attempts of the learners the teacher can see, or a dry run of it.
$regraderesults = null;
$regradeusers = [];
$canregrade = $quiz && has_capability('mod/interactivebook:grade', $context);
if ($quiz && in_array($regradeaction, ['dryrun', 'regrade'], true) && data_submitted()) {
    require_sesskey();
    require_capability('mod/interactivebook:grade', $context);
    $regradegroup = $report->get_group();
    $regradeusers = $regradegroup === null ? [] : $report->get_users($quiz, $regradegroup);
    $regrader = new \mod_interactivebook\local\regrade($book, $context);
    $regraderesults = $regrader->regrade_quiz($quiz, array_keys($regradeusers), $regradeaction === 'dryrun');
}

\mod_interactivebook\event\report_viewed::create([
    'context' => $context,
    'other' => ['quizid' => $quiz ? (int) $quiz->id : 0],
])->trigger();

echo $OUTPUT->header();

if (!$quiz) {
    // The list of graded quizzes.
    echo $OUTPUT->heading(get_string('reports', 'mod_interactivebook'));
    $quizzes = $report->get_quizzes();
    if (!$quizzes) {
        echo $OUTPUT->notification(get_string('nogradedquizzes', 'mod_interactivebook'), 'info', false);
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable mod_interactivebook-report';
        $table->head = [
            get_string('quiz', 'mod_interactivebook'),
            get_string('chapter', 'mod_interactivebook'),
            get_string('attemptssubmitted', 'mod_interactivebook'),
            get_string('needsgrading', 'mod_interactivebook'),
        ];
        foreach ($quizzes as $row) {
            $url = new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id, 'quizid' => $row->id]);
            $needs = (int) $row->needsgrading;
            if ($needs) {
                $needsurl = new moodle_url($url, ['needsgrading' => 1]);
                $needscell = html_writer::link($needsurl, $needs, ['class' => 'badge bg-warning text-dark']);
            } else {
                $needscell = 0;
            }
            $table->data[] = [
                html_writer::link($url, format_string($row->name)),
                format_string($row->chaptertitle),
                (int) $row->attempts,
                $needscell,
            ];
        }
        echo html_writer::div(html_writer::table($table), 'table-responsive');
    }
    echo $OUTPUT->footer();
    exit;
}

// One quiz: its learners and their attempts.
echo $OUTPUT->heading(format_string($quiz->name));
echo html_writer::tag('p', s(\mod_interactivebook\local\quizzes::describe_grading($quiz)), ['class' => 'text-muted']);

$statsurl = new moodle_url('/mod/interactivebook/statistics.php', ['id' => $cm->id, 'quizid' => $quiz->id]);
$actions = html_writer::link(
    $statsurl,
    get_string('statistics', 'mod_interactivebook'),
    ['class' => 'btn btn-secondary btn-sm me-2']
);
if (has_capability('mod/interactivebook:manageoverrides', $context)) {
    $overridesurl = new moodle_url('/mod/interactivebook/overrides.php', ['id' => $cm->id, 'quizid' => $quiz->id]);
    $actions .= html_writer::link(
        $overridesurl,
        get_string('overrides', 'mod_interactivebook'),
        ['class' => 'btn btn-secondary btn-sm me-2']
    );
}
if ($canregrade) {
    $buttons = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $buttons .= html_writer::tag('button', get_string('regradeall', 'mod_interactivebook'), [
        'type' => 'submit', 'name' => 'regrade', 'value' => 'regrade', 'class' => 'btn btn-secondary btn-sm me-2',
    ]);
    $buttons .= html_writer::tag('button', get_string('regradedryrun', 'mod_interactivebook'), [
        'type' => 'submit', 'name' => 'regrade', 'value' => 'dryrun', 'class' => 'btn btn-secondary btn-sm',
    ]);
    $actions .= html_writer::tag('form', $buttons, [
        'method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'd-inline-block',
    ]);
}
if ($actions !== '') {
    echo html_writer::div($actions, 'mb-3');
}
if ($canregrade) {
    echo html_writer::tag('p', get_string('regradeinfo', 'mod_interactivebook'), ['class' => 'text-muted small']);
}

if ($regraderesults !== null) {
    echo mod_interactivebook_regrade_results($regraderesults, $regradeusers, $quiz, $regradeaction === 'dryrun');
}

groups_print_activity_menu($cm, $PAGE->url);
$groupid = $report->get_group();

// Filter: all learners, or only attempts waiting to be marked.
$filterurl = new moodle_url($PAGE->url);
$filterurl->remove_params('needsgrading');
$options = [
    0 => get_string('showallattempts', 'mod_interactivebook'),
    1 => get_string('showneedsgrading', 'mod_interactivebook'),
];
$select = new single_select($filterurl, 'needsgrading', $options, (int) $needsgrading, null, 'mod_interactivebook-filter');
$select->set_label(get_string('show'), ['class' => 'me-2']);
echo html_writer::div($OUTPUT->render($select), 'mb-3');

$users = $groupid === null ? [] : $report->get_users($quiz, $groupid, (bool) $needsgrading);
if (!$users) {
    $message = $needsgrading ? 'nothingtograde' : 'nolearners';
    echo $OUTPUT->notification(get_string($message, 'mod_interactivebook'), 'info', false);
    echo html_writer::link($indexurl, get_string('backtoreports', 'mod_interactivebook'), ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}

$identityfields = \core_user\fields::get_identity_fields($context);
$table = new html_table();
$table->attributes['class'] = 'generaltable mod_interactivebook-report';
$table->head = [get_string('fullnameuser')];
foreach ($identityfields as $field) {
    $table->head[] = \core_user\fields::get_display_name($field);
}
$table->head = array_merge($table->head, [
    get_string('attempt', 'mod_interactivebook'),
    get_string('state', 'mod_interactivebook'),
    get_string('started', 'mod_interactivebook'),
    get_string('submitted', 'mod_interactivebook'),
    get_string('attemptgrade', 'mod_interactivebook', format_float((float) $quiz->grade, 2)),
    get_string('quizgrade', 'mod_interactivebook'),
    '',
]);

foreach ($users as $user) {
    $usercells = [$OUTPUT->user_picture($user, ['courseid' => $course->id, 'includefullname' => true])];
    foreach ($identityfields as $field) {
        $usercells[] = s($user->{$field} ?? '');
    }
    $quizgrade = $user->grade === null ? '-' : format_float($user->grade, 2);

    if (!$user->attempts) {
        $table->data[] = array_merge($usercells, [
            get_string('noattempts', 'mod_interactivebook'), '', '', '', '', $quizgrade, '',
        ]);
        continue;
    }

    $first = true;
    foreach ($user->attempts as $attempt) {
        if ($attempt->state === \mod_interactivebook\local\attempts::IN_PROGRESS) {
            $state = get_string('stateinprogress', 'mod_interactivebook');
            $grade = '-';
        } else if (report::needs_grading($attempt)) {
            $state = get_string('statesubmitted', 'mod_interactivebook');
            $grade = html_writer::span(get_string('needsgrading', 'mod_interactivebook'), 'badge bg-warning text-dark');
        } else {
            $state = get_string('statesubmitted', 'mod_interactivebook');
            $grade = format_float((float) $attempt->fraction * (float) $quiz->grade, 2);
        }
        $reviewurl = new moodle_url('/mod/interactivebook/review.php', ['id' => $cm->id, 'attemptid' => $attempt->id]);
        $table->data[] = array_merge($first ? $usercells : array_fill(0, count($usercells), ''), [
            (int) $attempt->attempt,
            $state,
            userdate($attempt->timestart, get_string('strftimedatetimeshort', 'core_langconfig')),
            $attempt->timefinish ? userdate($attempt->timefinish, get_string('strftimedatetimeshort', 'core_langconfig')) : '-',
            $grade,
            $first ? $quizgrade : '',
            html_writer::link($reviewurl, get_string('reviewattempt', 'mod_interactivebook')),
        ]);
        $first = false;
    }
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo html_writer::link($indexurl, get_string('backtoreports', 'mod_interactivebook'), ['class' => 'btn btn-secondary']);
echo $OUTPUT->footer();

/**
 * Shows what a regrade, or a dry run of one, changed.
 *
 * @param stdClass[] $results The results from regrade::regrade_quiz.
 * @param stdClass[] $users The learners, keyed by id.
 * @param stdClass $quiz The quiz record.
 * @param bool $dryrun True if nothing was saved.
 * @return string HTML.
 */
function mod_interactivebook_regrade_results(array $results, array $users, stdClass $quiz, bool $dryrun): string {
    global $OUTPUT;

    $formatmark = function (?float $mark): string {
        return $mark === null ? get_string('needsgrading', 'mod_interactivebook') : format_float($mark, 2);
    };
    $formatgrade = function (?float $fraction) use ($quiz): string {
        return $fraction === null ? '-' : format_float($fraction * (float) $quiz->grade, 2);
    };

    $table = new html_table();
    $table->attributes['class'] = 'generaltable mod_interactivebook-regrade';
    $table->head = [
        get_string('fullnameuser'),
        get_string('attempt', 'mod_interactivebook'),
        get_string('question'),
        get_string('regradeoldmark', 'mod_interactivebook'),
        get_string('regradenewmark', 'mod_interactivebook'),
        get_string('regradeoldgrade', 'mod_interactivebook'),
        get_string('regradenewgrade', 'mod_interactivebook'),
    ];
    $changes = 0;
    $errors = [];
    foreach ($results as $result) {
        $user = $users[$result->attempt->userid];
        $name = fullname($user);
        foreach ($result->errors as $slot => $message) {
            $errors[] = html_writer::tag('li', get_string('regradeerror', 'mod_interactivebook', [
                'name' => s($name),
                'attempt' => (int) $result->attempt->attempt,
                'slot' => (int) $slot,
                'message' => s($message),
            ]));
        }
        foreach ($result->changes as $slot => $change) {
            $changes++;
            $table->data[] = [
                s($name),
                (int) $result->attempt->attempt,
                (int) $slot,
                $formatmark($change->oldmark) . ' / ' . format_float($change->maxmark, 2),
                $formatmark($change->newmark) . ' / ' . format_float($change->maxmark, 2),
                $formatgrade($result->oldfraction),
                $formatgrade($result->newfraction),
            ];
        }
    }

    $a = ['attempts' => count($results), 'changes' => $changes];
    $summary = get_string($dryrun ? 'regradedryrundone' : 'regradedone', 'mod_interactivebook', $a);
    $html = $OUTPUT->notification($summary, $dryrun ? 'info' : 'success', false);
    if ($errors) {
        $html .= $OUTPUT->notification(
            get_string('regradeerrors', 'mod_interactivebook') . html_writer::tag('ul', implode('', $errors)),
            'warning',
            false
        );
    }
    if ($table->data) {
        $html .= html_writer::div(html_writer::table($table), 'table-responsive mb-4');
    }
    return $html;
}
