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
 * Adds or edits a block of text in a chapter.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\form\text_item_form;
use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;

$cmid = required_param('cmid', PARAM_INT);           // Course module id.
$chapterid = required_param('chapterid', PARAM_INT); // Chapter the text belongs to.
$id = optional_param('id', 0, PARAM_INT);            // Item id, or 0 to add text.

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:edit', $context);

// Both lookups check that the chapter and item belong to this book.
$chapter = (new chapters($book, $context))->get($chapterid);
$manager = new items($book, $context);
$item = $id ? $manager->get($id) : null;
if ($item && ($item->chapterid != $chapter->id || $item->type !== items::TYPE_TEXT)) {
    throw new moodle_exception('invaliditem', 'mod_interactivebook');
}

$PAGE->set_url('/mod/interactivebook/item.php', ['cmid' => $cm->id, 'chapterid' => $chapter->id, 'id' => $id]);
$PAGE->set_title(format_string($book->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]);

$form = new text_item_form($PAGE->url, ['editoroptions' => items::editor_options($context)]);
$data = $manager->prepare_text_form($chapter->id, $item);
$data->cmid = $cm->id;
$form->set_data($data);

if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($formdata = $form->get_data()) {
    $manager->save_text($chapter->id, $formdata, $id);
    redirect($returnurl);
}

$heading = $item ? get_string('edittext', 'mod_interactivebook') : get_string('addtext', 'mod_interactivebook');
$PAGE->navbar->add(format_string($chapter->title), $returnurl);
$PAGE->navbar->add($heading);

echo $OUTPUT->header();
echo $OUTPUT->heading($heading);
$form->display();
echo $OUTPUT->footer();
