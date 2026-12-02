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
 * Runs a single chapter action: move, show, hide or delete.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\local\chapters;

$cmid = required_param('cmid', PARAM_INT);          // Course module id.
$id = required_param('id', PARAM_INT);              // Chapter id.
$action = required_param('action', PARAM_ALPHA);    // One of the actions below.
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$allowed = ['moveup', 'movedown', 'show', 'hide', 'delete'];
if (!in_array($action, $allowed, true)) {
    throw new moodle_exception('invalidaction', 'mod_interactivebook');
}

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:edit', $context);

$manager = new chapters($book, $context);
$chapter = $manager->get($id);
$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]);

// Deleting asks first. The confirmation page itself changes nothing.
if ($action === 'delete' && !$confirm) {
    $PAGE->set_url('/mod/interactivebook/action.php', ['cmid' => $cm->id, 'id' => $id, 'action' => $action]);
    $PAGE->set_title(format_string($book->name));
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->activityheader->disable();

    $title = format_string($chapter->title, true, ['context' => $context]);
    $message = $chapter->subchapter
        ? get_string('confirmdeletesubchapter', 'mod_interactivebook', $title)
        : get_string('confirmdeletechapter', 'mod_interactivebook', $title);
    $continue = new moodle_url($PAGE->url, ['confirm' => 1, 'sesskey' => sesskey()]);

    echo $OUTPUT->header();
    echo $OUTPUT->confirm($message, $continue, $returnurl);
    echo $OUTPUT->footer();
    die();
}

require_sesskey();

switch ($action) {
    case 'moveup':
    case 'movedown':
        $manager->move($chapter->id, $action === 'moveup');
        break;
    case 'show':
    case 'hide':
        $manager->set_hidden($chapter->id, $action === 'hide');
        break;
    case 'delete':
        $manager->delete($chapter->id);
        $returnurl->remove_params('chapterid');
        break;
}

redirect($returnurl);
