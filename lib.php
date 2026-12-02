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
 * Library of functions Moodle core calls for mod_interactivebook.
 *
 * Keep this file small: core requires these callbacks to live here, but any
 * real logic belongs in autoloaded classes under classes/.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Declares which Moodle features this activity supports.
 *
 * @param string $feature A FEATURE_xx constant.
 * @return mixed True or false for most features, a value for some, null if unknown.
 */
function interactivebook_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_USES_QUESTIONS:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GRADE_OUTCOMES:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_INTERACTIVECONTENT;
        default:
            return null;
    }
}

/**
 * Creates a new interactive book instance.
 *
 * @param stdClass $data Form data from mod_form.php.
 * @param mod_interactivebook_mod_form|null $mform The form, unused for now.
 * @return int The id of the new instance.
 */
function interactivebook_add_instance(stdClass $data, $mform = null): int {
    global $DB;

    $data->timecreated = time();
    $data->timemodified = $data->timecreated;

    return $DB->insert_record('interactivebook', $data);
}

/**
 * Updates an existing interactive book instance.
 *
 * @param stdClass $data Form data from mod_form.php.
 * @param mod_interactivebook_mod_form|null $mform The form, unused for now.
 * @return bool True on success.
 */
function interactivebook_update_instance(stdClass $data, $mform = null): bool {
    global $DB;

    $data->id = $data->instance;
    $data->timemodified = time();

    return $DB->update_record('interactivebook', $data);
}

/**
 * Deletes an interactive book instance and everything that belongs to it.
 *
 * @param int $id The instance id.
 * @return bool True on success, false if the instance does not exist.
 */
function interactivebook_delete_instance($id): bool {
    global $DB;

    if (!$DB->record_exists('interactivebook', ['id' => $id])) {
        return false;
    }

    // Questions in the book's own bank and files are removed with the module context, so only
    // the records and the references to questions in other banks need deleting here.
    $cm = get_coursemodule_from_instance('interactivebook', $id, 0, false, IGNORE_MISSING);
    $context = $cm ? context_module::instance($cm->id, IGNORE_MISSING) : false;
    if ($context) {
        $book = $DB->get_record('interactivebook', ['id' => $id]);
        (new \mod_interactivebook\local\quizzes($book, $context))->delete_all();
    }
    $chapterids = $DB->get_fieldset_select('interactivebook_chapters', 'id', 'bookid = ?', [$id]);
    if ($chapterids) {
        [$insql, $params] = $DB->get_in_or_equal($chapterids);
        $DB->delete_records_select('interactivebook_items', "chapterid $insql", $params);
    }
    $DB->delete_records('interactivebook_chapters', ['bookid' => $id]);
    $DB->delete_records('interactivebook', ['id' => $id]);

    return true;
}

/**
 * Records that the activity was viewed: triggers the event and updates completion.
 *
 * @param stdClass $book The interactivebook record.
 * @param stdClass $course The course record.
 * @param cm_info|stdClass $cm The course module.
 * @param context_module $context The module context.
 * @return void
 */
function interactivebook_view(stdClass $book, stdClass $course, $cm, context_module $context): void {
    global $CFG;
    require_once($CFG->libdir . '/completionlib.php');

    $event = \mod_interactivebook\event\course_module_viewed::create([
        'context' => $context,
        'objectid' => $book->id,
    ]);
    $event->add_record_snapshot('course_modules', $cm);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('interactivebook', $book);
    $event->trigger();

    $completion = new completion_info($course);
    $completion->set_module_viewed($cm);
}

/**
 * Records that a chapter was viewed.
 *
 * @param stdClass $chapter The chapter record.
 * @param context_module $context The module context.
 * @return void
 */
function interactivebook_chapter_view(stdClass $chapter, context_module $context): void {
    $event = \mod_interactivebook\event\chapter_viewed::create([
        'context' => $context,
        'objectid' => $chapter->id,
    ]);
    $event->add_record_snapshot('interactivebook_chapters', $chapter);
    $event->trigger();
}

/**
 * Serves the files embedded in chapter content.
 *
 * A file is only served if the user can view the book and can see the
 * chapter it belongs to, so files in hidden chapters stay hidden.
 *
 * @param stdClass $course The course record.
 * @param cm_info|stdClass $cm The course module.
 * @param context $context The context, which must be the module context.
 * @param string $filearea The file area.
 * @param array $args The remaining path: itemid, then the file path.
 * @param bool $forcedownload Whether the file should be downloaded rather than shown.
 * @param array $options Extra options for send_stored_file().
 * @return bool False if the file is not found or not allowed. Otherwise the file is sent and the script ends.
 */
function interactivebook_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    if ($context->contextlevel != CONTEXT_MODULE || $filearea !== \mod_interactivebook\local\items::FILEAREA) {
        return false;
    }

    require_course_login($course, true, $cm);
    if (!has_capability('mod/interactivebook:view', $context)) {
        return false;
    }

    $itemid = (int) array_shift($args);
    $book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);
    $items = new \mod_interactivebook\local\items($book, $context);
    try {
        $item = $items->get($itemid);
    } catch (dml_missing_record_exception $e) {
        return false;
    }

    $chapters = new \mod_interactivebook\local\chapters($book, $context);
    $visible = $chapters->get_visible(has_capability('mod/interactivebook:viewhiddenchapters', $context));
    if (!isset($visible[$item->chapterid])) {
        return false;
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_interactivebook', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    send_stored_file($file, null, 0, $forcedownload, $options);
}
