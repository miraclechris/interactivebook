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
 * Adds or edits a chapter of an interactive book.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\form\chapter_form;
use mod_interactivebook\local\chapters;

$cmid = required_param('cmid', PARAM_INT); // Course module id.
$id = optional_param('id', 0, PARAM_INT);  // Chapter id, or 0 to add a chapter.

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:edit', $context);

$manager = new chapters($book, $context);
$chapter = $id ? $manager->get($id) : null;

$PAGE->set_url('/mod/interactivebook/edit.php', ['cmid' => $cm->id, 'id' => $id]);
$PAGE->set_title(format_string($book->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id]);
if ($chapter) {
    $returnurl->param('chapterid', $chapter->id);
}

$form = new chapter_form($PAGE->url);
$form->set_data([
    'cmid' => $cm->id,
    'id' => $id,
    'title' => $chapter->title ?? '',
    'subchapter' => $chapter->subchapter ?? 0,
]);

if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($data = $form->get_data()) {
    $title = trim($data->title);
    if ($chapter) {
        $saved = $manager->update($chapter->id, $title, (bool) $data->subchapter);
    } else {
        $saved = $manager->add($title, (bool) $data->subchapter);
    }
    redirect(new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $saved->id]));
}

$heading = $chapter ? get_string('editchapter', 'mod_interactivebook') : get_string('addchapter', 'mod_interactivebook');
$PAGE->navbar->add($heading);

echo $OUTPUT->header();
echo $OUTPUT->heading($heading);
$form->display();
echo $OUTPUT->footer();
