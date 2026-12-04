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
 * Shows a quiz that is set to appear on its own page instead of inside its chapter.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;
use mod_interactivebook\local\quizzes;
use mod_interactivebook\local\seb;
use mod_interactivebook\output\practice_quiz;

$id = required_param('id', PARAM_INT);         // Course module id.
$itemid = required_param('itemid', PARAM_INT); // The quiz item.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:view', $context);

$item = (new items($book, $context))->get($itemid);
if ($item->type !== items::TYPE_QUIZ) {
    throw new moodle_exception('invaliditem', 'mod_interactivebook');
}
$quiz = (new quizzes($book, $context))->get_for_item($item->id);

// The quiz must be in a chapter this user can see.
$visible = (new chapters($book, $context))->get_visible(has_capability('mod/interactivebook:viewhiddenchapters', $context));
if (!isset($visible[$item->chapterid])) {
    throw new moodle_exception('chapternotfound', 'mod_interactivebook');
}
$chapter = $visible[$item->chapterid];
$chapterurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]);

$PAGE->set_url(quizzes::page_url($context, $item));
$PAGE->set_title(format_string($quiz->name) . ' | ' . format_string($book->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(format_string($chapter->title), $chapterurl);
$PAGE->navbar->add(format_string($quiz->name));

// A quiz that needs Safe Exam Browser shows in SEB's locked-down layout, and only once SEB's keys check out.
if (seb::is_required($quiz) && !seb::can_bypass($context)) {
    $PAGE->set_pagelayout('secure');
    $reason = seb::check_access($quiz, $context);
    if ($reason !== null) {
        $data = [
            'message' => get_string('sebrequired_' . $reason, 'mod_interactivebook'),
            'downloadlink' => !empty($quiz->sebdownloadlink) ? seb::download_link() : null,
            'chapterurl' => $chapterurl->out(false),
        ];
        if ((int) $quiz->sebmode === seb::MODE_UPLOAD) {
            $data['launchurl'] = seb::config_url($context, $quiz, true)->out(false);
            $data['configurl'] = seb::config_url($context, $quiz, false)->out(false);
        }
        // SEB versions that do not send their keys in headers give them to JavaScript instead.
        $data['sebcheck'] = [
            'cmid' => $cm->id,
            'itemid' => $item->id,
        ];
        echo $OUTPUT->header();
        echo $OUTPUT->heading(format_string($quiz->name));
        echo $OUTPUT->render_from_template('mod_interactivebook/seb_required', $data);
        echo $OUTPUT->footer();
        exit;
    }
}

// Rendering the quiz adds the questions' JavaScript and CSS, so it happens before the header.
$html = $OUTPUT->render(new practice_quiz($book, $context, $item, $quiz, (int) $USER->id));

echo $OUTPUT->header();
echo $html;
echo html_writer::link($chapterurl, get_string('backtochapter', 'mod_interactivebook'), ['class' => 'btn btn-secondary']);
echo $OUTPUT->footer();
