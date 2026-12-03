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
    $book = $DB->get_record('interactivebook', ['id' => $id]);
    $cm = get_coursemodule_from_instance('interactivebook', $id, 0, false, IGNORE_MISSING);
    $context = $cm ? context_module::instance($cm->id, IGNORE_MISSING) : false;
    if ($context) {
        (new \mod_interactivebook\local\quizzes($book, $context))->delete_all();
    }
    // Each graded quiz's gradebook item.
    (new \mod_interactivebook\local\gradeitems($book))->delete_all();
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

/**
 * Serves files used by a question in a learner's quiz attempt, such as images in the question text.
 *
 * Called by question_pluginfile() for question usages that belong to this plugin. Learners may
 * see files of their own attempts; teachers who can edit the book may see any attempt's files.
 *
 * @param stdClass $course The course record.
 * @param context $context The context the file belongs to.
 * @param string $component The component the file belongs to.
 * @param string $filearea The file area.
 * @param int $qubaid The question usage id.
 * @param int $slot The slot in the usage.
 * @param array $args The remaining path.
 * @param bool $forcedownload Whether the file should be downloaded rather than shown.
 * @param array $options Extra options for send_stored_file().
 * @return void The file is sent and the script ends, or "not found" is sent.
 */
function interactivebook_question_pluginfile(
    $course,
    $context,
    $component,
    $filearea,
    $qubaid,
    $slot,
    $args,
    $forcedownload,
    array $options = []
) {
    global $DB, $USER;

    $attempt = $DB->get_record(\mod_interactivebook\local\attempts::TABLE, ['uniqueid' => $qubaid]);
    if (!$attempt) {
        send_file_not_found();
    }
    $bookid = $DB->get_field_sql(
        "SELECT c.bookid
           FROM {interactivebook_quizzes} z
           JOIN {interactivebook_items} i ON i.id = z.itemid
           JOIN {interactivebook_chapters} c ON c.id = i.chapterid
          WHERE z.id = ?",
        [$attempt->quizid]
    );
    if (!$bookid) {
        send_file_not_found();
    }
    [$bookcourse, $cm] = get_course_and_cm_from_instance($bookid, 'interactivebook');
    require_login($bookcourse, false, $cm);
    $modcontext = context_module::instance($cm->id);

    // Learners see the files of their own attempts. Teachers see those of the learners whose attempts
    // they can review, which in separate groups mode means only the learners in their groups.
    $own = (int) $attempt->userid === (int) $USER->id && has_capability('mod/interactivebook:attempt', $modcontext);
    $reviewer = has_capability('mod/interactivebook:viewreports', $modcontext) &&
        groups_user_groups_visible($bookcourse, (int) $attempt->userid, $cm);
    if (!$own && !$reviewer && !has_capability('mod/interactivebook:edit', $modcontext)) {
        send_file_not_found();
    }

    $book = $DB->get_record('interactivebook', ['id' => $bookid], '*', MUST_EXIST);
    $attempts = new \mod_interactivebook\local\attempts($book, $modcontext);
    $quba = $attempts->load_usage($attempt);
    $displayoptions = $attempts->get_display_options();
    if (!$reviewer && !has_capability('mod/interactivebook:edit', $modcontext)) {
        // A learner sees only what the review options show of their submitted graded attempt.
        $quiz = $DB->get_record('interactivebook_quizzes', ['id' => $attempt->quizid], '*', MUST_EXIST);
        $quiz = (new \mod_interactivebook\local\overrides($book, $modcontext))->apply($quiz, (int) $attempt->userid);
        $flags = \mod_interactivebook\local\review_options::ALL;
        if ($attempt->state === \mod_interactivebook\local\attempts::FINISHED) {
            $flags = \mod_interactivebook\local\review_options::get_for_attempt($quiz, $attempt, time());
            if (!($flags & \mod_interactivebook\local\review_options::ATTEMPT)) {
                send_file_not_found();
            }
        }
        \mod_interactivebook\local\review_options::apply($displayoptions, $flags);
    }
    if (!$quba->check_file_access($slot, $displayoptions, $component, $filearea, $args, $forcedownload)) {
        send_file_not_found();
    }

    $fullpath = '/' . $context->id . '/' . $component . '/' . $filearea . '/' . implode('/', $args);
    // SHA-1 here is Moodle's file path hash, not a security measure.
    // nosemgrep.
    $file = get_file_storage()->get_file_by_hash(sha1($fullpath));
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Adds the quiz reports to the book's navigation, for teachers who can view them.
 *
 * @param settings_navigation $settings The settings navigation.
 * @param navigation_node $node The book's node.
 * @return void
 */
function interactivebook_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $context = $settings->get_page()->context;
    $cm = $settings->get_page()->cm;
    if (!$cm || !has_capability('mod/interactivebook:viewreports', $context)) {
        return;
    }
    $node->add(
        get_string('reports', 'mod_interactivebook'),
        new moodle_url('/mod/interactivebook/report.php', ['id' => $cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'mod_interactivebook_reports',
        new pix_icon('i/report', '')
    );
}

/**
 * Returns the module context of a book, or null if its course module is missing.
 *
 * @param stdClass $book The interactivebook record.
 * @return context_module|null
 */
function interactivebook_get_context(stdClass $book): ?context_module {
    $cm = get_coursemodule_from_instance('interactivebook', $book->id, $book->course, false, IGNORE_MISSING);
    return $cm ? context_module::instance($cm->id) : null;
}

/**
 * Brings the gradebook items of a book's graded quizzes up to date.
 *
 * Each graded quiz has its own item. The gradebook calls this, with interactivebook_update_grades(),
 * when it needs the book's grades worked out again.
 *
 * @param stdClass $book The interactivebook record.
 * @param mixed $grades Unused. Grades are sent by interactivebook_update_grades().
 * @return int GRADE_UPDATE_OK.
 */
function interactivebook_grade_item_update($book, $grades = null) {
    global $CFG, $DB;
    require_once($CFG->libdir . '/gradelib.php');

    $book = $DB->get_record('interactivebook', ['id' => $book->id], '*', MUST_EXIST);
    $context = interactivebook_get_context($book);
    if ($context) {
        $gradeitems = new \mod_interactivebook\local\gradeitems($book);
        foreach ((new \mod_interactivebook\local\grading($book, $context))->get_quizzes() as $quiz) {
            if ($quiz->graded && $quiz->itemnumber) {
                $gradeitems->update((int) $quiz->itemnumber, $quiz->name, (float) $quiz->grade);
            }
        }
    }
    return GRADE_UPDATE_OK;
}

/**
 * Sends learners' grades for a book's graded quizzes to the gradebook.
 *
 * @param stdClass $book The interactivebook record.
 * @param int $userid One learner, or 0 for everyone.
 * @param bool $nullifnone Unused: a learner with no submitted attempt has no grade anyway.
 * @return void
 */
function interactivebook_update_grades($book, $userid = 0, $nullifnone = true) {
    global $DB;

    $book = $DB->get_record('interactivebook', ['id' => $book->id], '*', MUST_EXIST);
    $context = interactivebook_get_context($book);
    if (!$context) {
        return;
    }
    $grading = new \mod_interactivebook\local\grading($book, $context);
    foreach ($grading->get_quizzes() as $quiz) {
        if ($userid) {
            $grading->update_user($quiz, (int) $userid);
        } else {
            $grading->update_all($quiz);
        }
    }
}

/**
 * Adds the book's options to the course reset form.
 *
 * @param MoodleQuickForm $mform The reset form.
 * @return void
 */
function interactivebook_reset_course_form_definition($mform) {
    $mform->addElement('header', 'interactivebookheader', get_string('modulenameplural', 'mod_interactivebook'));
    $mform->addElement('advcheckbox', 'reset_interactivebook_attempts', get_string('resetattempts', 'mod_interactivebook'));
}

/**
 * Returns the default values of the book's course reset options.
 *
 * @param stdClass $course The course.
 * @return array Option name => default value.
 */
function interactivebook_reset_course_form_defaults($course) {
    return ['reset_interactivebook_attempts' => 1];
}

/**
 * Deletes learners' data from all books in a course when the course is reset.
 *
 * @param stdClass $data The reset form data, with courseid.
 * @return array Status rows for the reset report.
 */
function interactivebook_reset_userdata($data) {
    global $DB;

    $status = [];
    if (empty($data->reset_interactivebook_attempts)) {
        return $status;
    }
    $books = $DB->get_records('interactivebook', ['course' => $data->courseid]);
    foreach ($books as $book) {
        $cm = get_coursemodule_from_instance('interactivebook', $book->id, $data->courseid, false, IGNORE_MISSING);
        if (!$cm) {
            continue;
        }
        $context = context_module::instance($cm->id);
        (new \mod_interactivebook\local\attempts($book, $context))->delete_all();
        // Grades come from the attempts, so they go too, unless the whole gradebook is being reset anyway.
        if (empty($data->reset_gradebook_grades)) {
            $gradeitems = new \mod_interactivebook\local\gradeitems($book);
            foreach ((new \mod_interactivebook\local\grading($book, $context))->get_quizzes() as $quiz) {
                if ($quiz->itemnumber) {
                    $gradeitems->reset((int) $quiz->itemnumber);
                }
            }
        }
    }
    $status[] = [
        'component' => get_string('modulenameplural', 'mod_interactivebook'),
        'item' => get_string('resetattempts', 'mod_interactivebook'),
        'error' => false,
    ];
    return $status;
}
