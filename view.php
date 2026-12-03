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
 * Shows an interactive book: its table of contents and the chapter being read.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;
use mod_interactivebook\output\view_page;

$id = required_param('id', PARAM_INT);                   // Course module id.
$chapterid = optional_param('chapterid', 0, PARAM_INT);  // Chapter to show, or 0 for the first.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:view', $context);

$PAGE->set_url('/mod/interactivebook/view.php', ['id' => $cm->id]);
$PAGE->set_other_editing_capability('mod/interactivebook:edit');

$canedit = has_capability('mod/interactivebook:edit', $context);
$canviewhidden = has_capability('mod/interactivebook:viewhiddenchapters', $context);
$editing = $canedit && $PAGE->user_is_editing();

$manager = new chapters($book, $context);
$visible = $manager->get_visible($canviewhidden);

if ($chapterid) {
    if (!isset($visible[$chapterid])) {
        throw new moodle_exception('chapternotfound', 'mod_interactivebook', $PAGE->url);
    }
    $current = $visible[$chapterid];
} else {
    $current = $visible ? reset($visible) : null;
}

interactivebook_view($book, $course, $cm, $context);
if ($current) {
    interactivebook_chapter_view($current, $context);
    $PAGE->set_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $current->id]);
}

$title = format_string($book->name);
if ($current) {
    $title .= ': ' . format_string($current->title);
}
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

$content = [];
if ($current) {
    $itemmanager = new items($book, $context);
    foreach ($itemmanager->get_for_chapter($current->id) as $item) {
        $html = $itemmanager->format($item, $editing);
        // A link to an activity this user may not see shows nothing; editors still get the item to manage it.
        if ($html === '' && !$editing) {
            continue;
        }
        $content[] = (object) ['id' => $item->id, 'type' => $item->type, 'html' => $html];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render(new view_page($cm, $visible, $current, $editing, $canedit, $content));
echo $OUTPUT->footer();
