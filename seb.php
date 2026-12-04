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
 * Downloads the Safe Exam Browser configuration file of a quiz, to open the quiz in SEB.
 *
 * Opened as a seb:// or sebs:// link, it starts Safe Exam Browser with the configuration. Like the
 * core Quiz's config.php, it needs a user who can see the quiz.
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
$visible = (new chapters($book, $context))->get_visible(has_capability('mod/interactivebook:viewhiddenchapters', $context));
if (!isset($visible[$item->chapterid])) {
    throw new moodle_exception('chapternotfound', 'mod_interactivebook');
}

$file = null;
if (seb::is_required($quiz) && (int) $quiz->sebmode === seb::MODE_UPLOAD) {
    $file = seb::get_config_file($context, (int) $quiz->id);
}
if (!$file) {
    throw new moodle_exception('errorsebnoconfig', 'mod_interactivebook');
}

\core\session\manager::write_close();
send_stored_file($file, 0, 0, true, ['filename' => 'config.seb']);
