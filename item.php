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
 * Adds or edits a content item in a chapter: a block of text, an H5P package, a linked activity
 * or a quiz.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\form\h5p_item_form;
use mod_interactivebook\form\link_item_form;
use mod_interactivebook\form\quiz_item_form;
use mod_interactivebook\local\review_options;
use mod_interactivebook\form\text_item_form;
use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;
use mod_interactivebook\local\quizzes;

$cmid = required_param('cmid', PARAM_INT);           // Course module id.
$chapterid = required_param('chapterid', PARAM_INT); // Chapter the item belongs to.
$id = optional_param('id', 0, PARAM_INT);            // Item id, or 0 to add an item.
$type = optional_param('type', items::TYPE_TEXT, PARAM_ALPHANUM); // Item type when adding.

if (!in_array($type, items::TYPES, true)) {
    throw new moodle_exception('invaliditem', 'mod_interactivebook');
}

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:edit', $context);

// Both lookups check that the chapter and item belong to this book.
$chapter = (new chapters($book, $context))->get($chapterid);
$manager = new items($book, $context);
$item = $id ? $manager->get($id) : null;
if ($item) {
    if ($item->chapterid != $chapter->id) {
        throw new moodle_exception('invaliditem', 'mod_interactivebook');
    }
    $type = $item->type;
}

$PAGE->set_url('/mod/interactivebook/item.php', [
    'cmid' => $cm->id,
    'chapterid' => $chapter->id,
    'id' => $id,
    'type' => $type,
]);
$PAGE->set_title(format_string($book->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]);

if ($type === items::TYPE_H5P) {
    $form = new h5p_item_form($PAGE->url);
    $data = $manager->prepare_h5p_form($chapter->id, $item);
    $heading = get_string($item ? 'edith5p' : 'addh5p', 'mod_interactivebook');
} else if ($type === items::TYPE_QUIZ) {
    $quiz = $item ? (new quizzes($book, $context))->get_for_item($item->id) : null;
    $feedback = $quiz ? (new \mod_interactivebook\local\feedback($context))->get_all((int) $quiz->id) : [];
    $form = new quiz_item_form($PAGE->url, [
        'context' => $context,
        'feedbackcount' => count($feedback) + 1,
        'behaviour' => $quiz ? (string) $quiz->behaviour : '',
        'sebmode' => $quiz ? (int) $quiz->sebmode : 0,
    ]);
    $data = new stdClass();
    if ($item) {
        $data->name = $quiz->name;
        foreach (quizzes::SETTINGS as $field) {
            $data->$field = $quiz->$field;
        }
        $data->grade = (float) $data->grade;
        foreach (review_options::get_times() as $time) {
            $data->$time = review_options::to_form((int) $quiz->$time);
        }
        if ($quiz->graded && $quiz->itemnumber) {
            $data->gradepass = (new \mod_interactivebook\local\gradeitems($book))->get_gradepass((int) $quiz->itemnumber);
        }
        foreach (quiz_item_form::prepare_feedback($feedback) as $field => $value) {
            $data->$field = $value;
        }
    }
    // The Safe Exam Browser configuration file, in a draft area for the file manager.
    $draftitemid = file_get_submitted_draft_itemid('sebconfigfile');
    file_prepare_draft_area(
        $draftitemid,
        $context->id,
        'mod_interactivebook',
        \mod_interactivebook\local\seb::FILEAREA,
        $quiz ? (int) $quiz->id : null,
        \mod_interactivebook\local\seb::file_options()
    );
    $data->sebconfigfile = $draftitemid;
    $data->id = $id;
    $data->chapterid = $chapter->id;
    $heading = get_string($item ? 'editquiz' : 'addquiz', 'mod_interactivebook');
} else if ($type === items::TYPE_LINK) {
    $form = new link_item_form($PAGE->url, ['activities' => $manager->get_linkable_activities()]);
    $data = $manager->prepare_link_form($chapter->id, $item);
    $heading = get_string($item ? 'editlink' : 'addlink', 'mod_interactivebook');
} else {
    $form = new text_item_form($PAGE->url, ['editoroptions' => items::editor_options($context)]);
    $data = $manager->prepare_text_form($chapter->id, $item);
    $heading = get_string($item ? 'edittext' : 'addtext', 'mod_interactivebook');
}
$data->cmid = $cm->id;
$data->type = $type;
$form->set_data($data);

if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($formdata = $form->get_data()) {
    if ($type === items::TYPE_H5P) {
        $manager->save_h5p($chapter->id, $formdata, $id);
    } else if ($type === items::TYPE_QUIZ) {
        $formdata->feedback = quiz_item_form::get_feedback_entries($formdata);
        $saved = (new quizzes($book, $context))->save($chapter->id, $formdata, $id);
        if (!$id) {
            // A new quiz has no questions yet, so go straight to adding them.
            redirect(new moodle_url('/mod/interactivebook/questions.php', ['cmid' => $cm->id, 'itemid' => $saved->id]));
        }
    } else if ($type === items::TYPE_LINK) {
        $manager->save_link($chapter->id, $formdata, $id);
    } else {
        $manager->save_text($chapter->id, $formdata, $id);
    }
    redirect($returnurl);
}

$PAGE->navbar->add(format_string($chapter->title), $returnurl);
$PAGE->navbar->add($heading);

echo $OUTPUT->header();
echo $OUTPUT->heading($heading);
$form->display();
echo $OUTPUT->footer();
