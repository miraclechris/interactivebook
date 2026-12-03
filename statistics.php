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
 * Statistics of a graded quiz: the spread of grades and how each question did.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\report;
use mod_interactivebook\local\statistics;

$id = required_param('id', PARAM_INT);                       // Course module id.
$quizid = required_param('quizid', PARAM_INT);               // The quiz.
$download = optional_param('download', '', PARAM_ALPHA);     // A data format to download the question figures in.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:viewreports', $context);

$report = new report($book, $context, $cm);
$quiz = $report->get_quiz($quizid);

$url = new moodle_url('/mod/interactivebook/statistics.php', ['id' => $cm->id, 'quizid' => $quiz->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('statistics', 'mod_interactivebook') . ' | ' . format_string($quiz->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->set_secondary_active_tab('mod_interactivebook_reports');

$reporturl = new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id, 'quizid' => $quiz->id]);
$indexurl = new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id]);
$PAGE->navbar->add(get_string('reports', 'mod_interactivebook'), $indexurl);
$PAGE->navbar->add(format_string($quiz->name), $reporturl);
$PAGE->navbar->add(get_string('statistics', 'mod_interactivebook'));

// Only the learners this teacher can see, as in the report.
$groupid = $report->get_group();
$users = $groupid === null ? [] : $report->get_users($quiz, $groupid);
$stats = (new statistics($book, $context))->calculate($quiz, array_keys($users));

$formatpercent = function (?float $value): string {
    return $value === null ? '-' : format_float($value, 2) . '%';
};

if ($download !== '') {
    $columns = [
        'number' => get_string('questionnumber', 'mod_interactivebook'),
        'name' => get_string('questionname', 'question'),
        'qtype' => get_string('questiontype', 'question'),
        'attempts' => get_string('statsattempts', 'mod_interactivebook'),
        'facility' => get_string('facilityindex', 'mod_interactivebook'),
        'sd' => get_string('statssd', 'mod_interactivebook'),
        'discrimination' => get_string('discriminationindex', 'mod_interactivebook'),
    ];
    $rows = [];
    foreach ($stats->questions as $index => $question) {
        $rows[] = [
            $index + 1,
            format_string($question->name, true, ['context' => $context, 'escape' => false]),
            question_bank::get_qtype_name($question->qtype),
            $question->attempts,
            $question->facility === null ? '' : round($question->facility, 2),
            $question->sd === null ? '' : round($question->sd, 2),
            $question->discrimination === null ? '' : round($question->discrimination, 2),
        ];
    }
    $filename = clean_filename(format_string($quiz->name, true, ['context' => $context, 'escape' => false]) . ' statistics');
    \core\dataformat::download_data($filename, $download, $columns, $rows);
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('statisticsfor', 'mod_interactivebook', format_string($quiz->name)));
echo html_writer::tag('p', get_string('statistics_desc', 'mod_interactivebook'), ['class' => 'text-muted']);
groups_print_activity_menu($cm, $url);

$summary = $stats->quiz;
if (!$summary->attempts) {
    echo $OUTPUT->notification(get_string('statsnoattempts', 'mod_interactivebook'), 'info', false);
    echo html_writer::link($reporturl, get_string('backtoreport', 'mod_interactivebook'), ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}

// The quiz figures.
$formatgrade = function (?float $value): string {
    return $value === null ? '-' : format_float($value, 2);
};
echo $OUTPUT->heading(get_string('statsquiz', 'mod_interactivebook'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable mod_interactivebook-statsquiz w-auto';
$table->data = [
    [get_string('statsattempts', 'mod_interactivebook'), $summary->attempts],
    [get_string('statslearners', 'mod_interactivebook'), $summary->learners],
    [get_string('statsmean', 'mod_interactivebook'), $formatgrade($summary->mean)],
    [get_string('statsmedian', 'mod_interactivebook'), $formatgrade($summary->median)],
    [get_string('statssd', 'mod_interactivebook'), $formatgrade($summary->sd)],
    [get_string('statsmin', 'mod_interactivebook'), $formatgrade($summary->min)],
    [get_string('statsmax', 'mod_interactivebook'), $formatgrade($summary->max)],
    [get_string('maximumgrade', 'mod_interactivebook'), $formatgrade($summary->maxgrade)],
];
echo html_writer::div(html_writer::table($table), 'table-responsive');

// How many attempts fall in each tenth of the grade.
echo $OUTPUT->heading(get_string('statsdistribution', 'mod_interactivebook'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable mod_interactivebook-statsbands';
$table->head = [get_string('statsband', 'mod_interactivebook'), get_string('statsattempts', 'mod_interactivebook'), ''];
$top = max($summary->bands) ?: 1;
foreach ($summary->bands as $band => $count) {
    $from = $summary->maxgrade * $band / statistics::BANDS;
    $to = $summary->maxgrade * ($band + 1) / statistics::BANDS;
    $width = round(100 * $count / $top);
    $bar = html_writer::div('', 'bg-primary', ['style' => "width: {$width}%; height: 1rem;"]);
    $table->data[] = [
        get_string('statsbandrange', 'mod_interactivebook', ['from' => format_float($from, 2), 'to' => format_float($to, 2)]),
        $count,
        html_writer::div($bar, 'w-100', ['style' => 'min-width: 8rem;']),
    ];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');

// The question figures.
echo $OUTPUT->heading(get_string('statsquestions', 'mod_interactivebook'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable mod_interactivebook-statsquestions';
$table->head = [
    get_string('questionnumber', 'mod_interactivebook'),
    get_string('questionname', 'question'),
    get_string('questiontype', 'question'),
    get_string('statsattempts', 'mod_interactivebook'),
    get_string('facilityindex', 'mod_interactivebook') . $OUTPUT->help_icon('facilityindex', 'mod_interactivebook'),
    get_string('statssd', 'mod_interactivebook'),
    get_string('discriminationindex', 'mod_interactivebook') . $OUTPUT->help_icon('discriminationindex', 'mod_interactivebook'),
];
foreach ($stats->questions as $index => $question) {
    $discrimination = $formatpercent($question->discrimination);
    if ($question->discrimination !== null && $question->discrimination < 30) {
        // A low discrimination index is worth a look, as in the core Quiz.
        $discrimination = html_writer::span($discrimination, 'badge bg-warning text-dark');
    }
    $table->data[] = [
        $index + 1,
        format_string($question->name, true, ['context' => $context]),
        s(question_bank::get_qtype_name($question->qtype)),
        $question->attempts,
        $formatpercent($question->facility),
        $formatpercent($question->sd),
        $discrimination,
    ];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->download_dataformat_selector(
    get_string('statsdownload', 'mod_interactivebook'),
    $url->out_omit_querystring(),
    'download',
    ['id' => $cm->id, 'quizid' => $quiz->id]
);

// The responses learners gave to each question.
echo $OUTPUT->heading(get_string('statsresponses', 'mod_interactivebook'), 3, 'mt-4');
foreach ($stats->questions as $index => $question) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable mod_interactivebook-statsresponses';
    $table->head = [
        get_string('statsresponse', 'mod_interactivebook'),
        get_string('statscount', 'mod_interactivebook'),
        get_string('statsresponsemark', 'mod_interactivebook'),
    ];
    foreach ($question->responses as $response) {
        $text = $response->response === ''
            ? html_writer::span(get_string('statsnoresponse', 'mod_interactivebook'), 'text-muted')
            : s(shorten_text($response->response, 200));
        $table->data[] = [$text, $response->count, $formatpercent(100 * $response->fraction)];
    }
    $title = get_string('statsquestiontitle', 'mod_interactivebook', [
        'number' => $index + 1,
        'name' => format_string($question->name, true, ['context' => $context]),
    ]);
    echo html_writer::tag(
        'details',
        html_writer::tag('summary', $title) . html_writer::div(html_writer::table($table), 'table-responsive mt-2'),
        ['class' => 'mb-2']
    );
}

echo html_writer::link($reporturl, get_string('backtoreport', 'mod_interactivebook'), ['class' => 'btn btn-secondary mt-3']);
echo $OUTPUT->footer();
