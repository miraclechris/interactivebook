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
 * Moves or deletes a content item in a chapter.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\items;

$cmid = required_param('cmid', PARAM_INT);          // Course module id.
$id = required_param('id', PARAM_INT);              // Item id.
$action = required_param('action', PARAM_ALPHA);    // One of the actions below.
$confirm = optional_param('confirm', 0, PARAM_BOOL);

if (!in_array($action, ['moveup', 'movedown', 'delete'], true)) {
    throw new moodle_exception('invalidaction', 'mod_interactivebook');
}

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:edit', $context);

$manager = new items($book, $context);
$item = $manager->get($id);
$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $item->chapterid]);

// Deleting asks first. The confirmation page itself changes nothing.
if ($action === 'delete' && !$confirm) {
    $PAGE->set_url('/mod/interactivebook/item_action.php', ['cmid' => $cm->id, 'id' => $id, 'action' => $action]);
    $PAGE->set_title(format_string($book->name));
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->activityheader->disable();

    $continue = new moodle_url($PAGE->url, ['confirm' => 1, 'sesskey' => sesskey()]);

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(get_string('confirmdeleteitem', 'mod_interactivebook'), $continue, $returnurl);
    echo $OUTPUT->footer();
    die();
}

require_sesskey();

if ($action === 'delete') {
    $manager->delete($item->id);
} else {
    $manager->move($item->id, $action === 'moveup');
}

redirect($returnurl);
