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

namespace mod_interactivebook\local;

use context_module;
use stdClass;

defined('MOODLE_INTERNAL') || die();

// For EDITOR_UNLIMITED_FILES, used outside forms too (for example by the data generator).
require_once($CFG->libdir . '/formslib.php');

/**
 * Reads and changes the content items inside the chapters of one interactive book.
 *
 * An item is one block of content in a chapter: a piece of text, an H5P package, a
 * link to another activity in the course or a quiz. Items
 * are kept in order by sortorder within their chapter. Files used by an item
 * live in the "item" file area with the item id as itemid.
 *
 * Callers are responsible for capability and sesskey checks.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class items {
    /** @var string The items table. */
    public const TABLE = 'interactivebook_items';

    /** @var string A block of rich text. */
    public const TYPE_TEXT = 'text';

    /** @var string An H5P package, shown with the core H5P player. */
    public const TYPE_H5P = 'h5p';

    /** @var string A link to another activity in the course, shown as a status card. */
    public const TYPE_LINK = 'link';

    /** @var string A quiz of questions from the question bank. Its settings live in quizzes::TABLE. */
    public const TYPE_QUIZ = 'quiz';

    /** @var string[] Every item type, used to validate input. */
    public const TYPES = [self::TYPE_TEXT, self::TYPE_H5P, self::TYPE_LINK, self::TYPE_QUIZ];

    /** @var string The file area for files embedded in items. */
    public const FILEAREA = 'item';

    /** @var stdClass The interactivebook record. */
    protected stdClass $book;

    /** @var context_module The module context. */
    protected context_module $context;

    /**
     * Constructor.
     *
     * @param stdClass $book The interactivebook record.
     * @param context_module $context The module context.
     */
    public function __construct(stdClass $book, context_module $context) {
        $this->book = $book;
        $this->context = $context;
    }

    /**
     * Returns the editor options for text items.
     *
     * Editing needs mod/interactivebook:edit, which carries RISK_XSS, so the
     * text is not cleaned. This matches the core Book and Page activities.
     *
     * @param context_module $context The module context.
     * @return array
     */
    public static function editor_options(context_module $context): array {
        return [
            'context' => $context,
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'maxbytes' => 0,
            'subdirs' => true,
            'noclean' => true,
        ];
    }

    /**
     * Returns the items of a chapter in order, keyed by id.
     *
     * @param int $chapterid The chapter id. It must belong to this book.
     * @return stdClass[]
     */
    public function get_for_chapter(int $chapterid): array {
        global $DB;
        $this->require_chapter($chapterid);
        return $DB->get_records(self::TABLE, ['chapterid' => $chapterid], 'sortorder ASC, id ASC');
    }

    /**
     * Returns one item of this book.
     *
     * @param int $id The item id.
     * @return stdClass
     * @throws \dml_missing_record_exception If the item is not in this book.
     */
    public function get(int $id): stdClass {
        global $DB;
        $sql = "SELECT i.*
                  FROM {" . self::TABLE . "} i
                  JOIN {" . chapters::TABLE . "} c ON c.id = i.chapterid
                 WHERE i.id = :id AND c.bookid = :bookid";
        return $DB->get_record_sql($sql, ['id' => $id, 'bookid' => $this->book->id], MUST_EXIST);
    }

    /**
     * Prepares a text item, or a new one, for the editor form.
     *
     * @param int $chapterid The chapter the item belongs to.
     * @param stdClass|null $item The item to edit, or null for a new one.
     * @return stdClass Form data with content_editor filled in.
     */
    public function prepare_text_form(int $chapterid, ?stdClass $item): stdClass {
        $data = (object) [
            'id' => $item->id ?? 0,
            'chapterid' => $chapterid,
            'content' => $item->content ?? '',
            'contentformat' => $item->contentformat ?? FORMAT_HTML,
        ];
        return file_prepare_standard_editor(
            $data,
            'content',
            self::editor_options($this->context),
            $this->context,
            'mod_interactivebook',
            self::FILEAREA,
            $item->id ?? null
        );
    }

    /**
     * Saves a text item from the editor form, adding it at the end of the chapter if it is new.
     *
     * @param int $chapterid The chapter id.
     * @param stdClass $formdata Submitted form data with content_editor.
     * @param int $id The item id to update, or 0 to add a new item.
     * @return stdClass The saved item.
     */
    public function save_text(int $chapterid, stdClass $formdata, int $id = 0): stdClass {
        global $DB;
        $this->require_chapter($chapterid);
        $now = time();

        $item = $this->get_or_create($chapterid, self::TYPE_TEXT, $id);

        $formdata = file_postupdate_standard_editor(
            $formdata,
            'content',
            self::editor_options($this->context),
            $this->context,
            'mod_interactivebook',
            self::FILEAREA,
            $item->id
        );

        $item->content = $formdata->content;
        $item->contentformat = $formdata->contentformat;
        $item->timemodified = $now;
        $DB->update_record(self::TABLE, $item);

        $this->chapter_changed($chapterid);
        return $item;
    }

    /**
     * Returns the file manager options for H5P packages.
     *
     * @return array
     */
    public static function h5p_file_options(): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => 0,
            'accepted_types' => ['.h5p'],
        ];
    }

    /**
     * Prepares an H5P item, or a new one, for the upload form.
     *
     * @param int $chapterid The chapter the item belongs to.
     * @param stdClass|null $item The item to edit, or null for a new one.
     * @return stdClass Form data with a draft area id in "package".
     */
    public function prepare_h5p_form(int $chapterid, ?stdClass $item): stdClass {
        $draftid = file_get_submitted_draft_itemid('package');
        file_prepare_draft_area(
            $draftid,
            $this->context->id,
            'mod_interactivebook',
            self::FILEAREA,
            $item->id ?? null,
            self::h5p_file_options()
        );
        return (object) [
            'id' => $item->id ?? 0,
            'chapterid' => $chapterid,
            'package' => $draftid,
        ];
    }

    /**
     * Saves an H5P item from the upload form, adding it at the end of the chapter if it is new.
     *
     * @param int $chapterid The chapter id.
     * @param stdClass $formdata Submitted form data with the draft area id in "package".
     * @param int $id The item id to update, or 0 to add a new item.
     * @return stdClass The saved item.
     */
    public function save_h5p(int $chapterid, stdClass $formdata, int $id = 0): stdClass {
        global $DB;
        $this->require_chapter($chapterid);

        $item = $this->get_or_create($chapterid, self::TYPE_H5P, $id);
        $old = $this->get_h5p_file($item);

        file_save_draft_area_files(
            $formdata->package,
            $this->context->id,
            'mod_interactivebook',
            self::FILEAREA,
            $item->id,
            self::h5p_file_options()
        );

        // If the package was replaced, drop the content core H5P deployed from the old one.
        $new = $this->get_h5p_file($item);
        if ($old && (!$new || $old->get_contenthash() !== $new->get_contenthash())) {
            $this->delete_h5p_content($old);
        }

        $item->timemodified = time();
        $DB->update_record(self::TABLE, $item);

        $this->chapter_changed($chapterid);
        return $item;
    }

    /**
     * Returns the activities a link item can point to, for the link form.
     *
     * Every activity in the course that has a page of its own is offered, including hidden
     * ones, except this book. Activities being deleted are left out.
     *
     * @return string[] Activity names, with their type, keyed by course module id.
     */
    public function get_linkable_activities(): array {
        $modinfo = get_fast_modinfo($this->book->course);
        $options = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->id == $this->context->instanceid || !$cm->url || $cm->deletioninprogress) {
                continue;
            }
            $options[$cm->id] = get_string('linkoption', 'mod_interactivebook', (object) [
                'name' => $cm->get_formatted_name(['escape' => false]),
                'type' => $cm->get_module_type_name(),
            ]);
        }
        return $options;
    }

    /**
     * Prepares a link item, or a new one, for the link form.
     *
     * @param int $chapterid The chapter the item belongs to.
     * @param stdClass|null $item The item to edit, or null for a new one.
     * @return stdClass Form data.
     */
    public function prepare_link_form(int $chapterid, ?stdClass $item): stdClass {
        return (object) [
            'id' => $item->id ?? 0,
            'chapterid' => $chapterid,
            'linkcmid' => $item->linkcmid ?? 0,
        ];
    }

    /**
     * Saves a link item from the link form, adding it at the end of the chapter if it is new.
     *
     * @param int $chapterid The chapter id.
     * @param stdClass $formdata Submitted form data with linkcmid.
     * @param int $id The item id to update, or 0 to add a new item.
     * @return stdClass The saved item.
     * @throws \moodle_exception If the activity cannot be linked from this book.
     */
    public function save_link(int $chapterid, stdClass $formdata, int $id = 0): stdClass {
        global $DB;
        $this->require_chapter($chapterid);

        $linkcmid = (int) $formdata->linkcmid;
        if (!array_key_exists($linkcmid, $this->get_linkable_activities())) {
            throw new \moodle_exception('invalidlink', 'mod_interactivebook');
        }

        $item = $this->get_or_create($chapterid, self::TYPE_LINK, $id);
        $item->linkcmid = $linkcmid;
        $item->timemodified = time();
        $DB->update_record(self::TABLE, $item);

        $this->chapter_changed($chapterid);
        return $item;
    }

    /**
     * Adds a quiz item at the end of a chapter, or records a change to an existing one.
     *
     * The quiz's own settings are saved by quizzes::save(), which calls this.
     *
     * @param int $chapterid The chapter id.
     * @param int $id The item id, or 0 to add a new quiz item.
     * @return stdClass The item.
     */
    public function save_quiz_item(int $chapterid, int $id = 0): stdClass {
        global $DB;
        $this->require_chapter($chapterid);

        $item = $this->get_or_create($chapterid, self::TYPE_QUIZ, $id);
        $item->timemodified = time();
        $DB->update_record(self::TABLE, $item);

        $this->chapter_changed($chapterid);
        return $item;
    }

    /**
     * Returns the package file of an H5P item.
     *
     * @param stdClass $item The item.
     * @return \stored_file|null The .h5p file, or null if there is none.
     */
    public function get_h5p_file(stdClass $item): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            $this->context->id,
            'mod_interactivebook',
            self::FILEAREA,
            $item->id,
            'id',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Deletes an item and its files.
     *
     * @param int $id The item id.
     * @return void
     */
    public function delete(int $id): void {
        global $DB;

        $item = $this->get($id);
        if ($item->type === self::TYPE_H5P && ($file = $this->get_h5p_file($item))) {
            $this->delete_h5p_content($file);
        }
        if ($item->type === self::TYPE_QUIZ) {
            (new quizzes($this->book, $this->context))->delete_for_item($item->id);
        }
        get_file_storage()->delete_area_files($this->context->id, 'mod_interactivebook', self::FILEAREA, $item->id);
        $DB->delete_records(self::TABLE, ['id' => $item->id]);

        $this->save_order($item->chapterid, array_keys($this->get_for_chapter($item->chapterid)));
        $this->chapter_changed($item->chapterid);
    }

    /**
     * Deletes every item in a chapter, with their files. Used when a chapter is deleted.
     *
     * @param int $chapterid The chapter id.
     * @return void
     */
    public function delete_for_chapter(int $chapterid): void {
        global $DB;

        $fs = get_file_storage();
        foreach ($DB->get_records(self::TABLE, ['chapterid' => $chapterid], '', 'id, type') as $item) {
            if ($item->type === self::TYPE_H5P && ($file = $this->get_h5p_file($item))) {
                $this->delete_h5p_content($file);
            }
            if ($item->type === self::TYPE_QUIZ) {
                (new quizzes($this->book, $this->context))->delete_for_item($item->id);
            }
            $fs->delete_area_files($this->context->id, 'mod_interactivebook', self::FILEAREA, $item->id);
        }
        $DB->delete_records(self::TABLE, ['chapterid' => $chapterid]);
    }

    /**
     * Moves an item one place up or down within its chapter.
     *
     * @param int $id The item id.
     * @param bool $up True to move up, false to move down.
     * @return bool True if it moved.
     */
    public function move(int $id, bool $up): bool {
        $item = $this->get($id);
        $order = array_keys($this->get_for_chapter($item->chapterid));
        $pos = array_search($item->id, $order);
        $swap = $up ? $pos - 1 : $pos + 1;
        if ($swap < 0 || $swap >= count($order)) {
            return false;
        }
        [$order[$pos], $order[$swap]] = [$order[$swap], $order[$pos]];

        $this->save_order($item->chapterid, $order);
        $this->chapter_changed($item->chapterid);
        return true;
    }

    /**
     * Returns an item's content as HTML, ready to show.
     *
     * Call it before the page header is printed: quizzes add their JavaScript to the page.
     *
     * @param stdClass $item The item.
     * @param bool $editing True when the user is editing the book, so quizzes show as a summary.
     * @return string
     */
    public function format(stdClass $item, bool $editing = false): string {
        if ($item->type === self::TYPE_H5P) {
            return $this->format_h5p($item);
        }
        if ($item->type === self::TYPE_LINK) {
            return $this->format_link($item);
        }
        if ($item->type === self::TYPE_QUIZ) {
            return $this->format_quiz($item, $editing);
        }

        $content = file_rewrite_pluginfile_urls(
            $item->content,
            'pluginfile.php',
            $this->context->id,
            'mod_interactivebook',
            self::FILEAREA,
            $item->id
        );
        return format_text($content, $item->contentformat, [
            'context' => $this->context,
            'noclean' => true,
            'overflowdiv' => true,
        ]);
    }

    /**
     * Returns the core H5P player for an H5P item.
     *
     * @param stdClass $item The item.
     * @return string HTML: an iframe showing the package, or a notice if the package is missing.
     */
    protected function format_h5p(stdClass $item): string {
        global $OUTPUT;

        $file = $this->get_h5p_file($item);
        if (!$file) {
            return $OUTPUT->notification(get_string('h5pmissing', 'mod_interactivebook'), 'warning', false);
        }

        $url = $this->get_h5p_url($file);
        // Show the H5P frame and copyright button; hide download and embed code, which would let
        // learners take the content out of the book.
        $config = (object) ['frame' => 1, 'copyright' => 1, 'export' => 0, 'embed' => 0];
        return \core_h5p\player::display($url->out(false), $config, true, 'mod_interactivebook');
    }

    /**
     * Returns a quiz item.
     *
     * In edit mode, teachers see a summary of the questions with a link to manage them. Everyone
     * else, teachers included, gets the quiz to try.
     *
     * @param stdClass $item The item.
     * @param bool $editing True when the user is editing the book.
     * @return string HTML.
     */
    protected function format_quiz(stdClass $item, bool $editing): string {
        global $DB, $OUTPUT, $USER;

        $manager = new quizzes($this->book, $this->context);
        $quiz = $manager->get_for_item($item->id);

        if (!$editing || !has_capability('mod/interactivebook:edit', $this->context)) {
            $openurl = $quiz->standalone ? quizzes::page_url($this->context, $item) : null;
            return $OUTPUT->render(new \mod_interactivebook\output\practice_quiz(
                $this->book,
                $this->context,
                $item,
                $quiz,
                (int) $USER->id,
                $openurl
            ));
        }

        $questions = [];
        foreach ($manager->get_slots($quiz->id) as $slot) {
            if ($slot->random) {
                $name = $manager->describe_random_slot($slot);
            } else if ($slot->questionid) {
                $name = format_string($slot->name, true, ['context' => $this->context, 'escape' => false]);
            } else {
                $name = get_string('questionmissing', 'mod_interactivebook');
            }
            $questions[] = [
                'number' => $slot->slot,
                'name' => $name,
                'missing' => !quizzes::is_usable($slot),
            ];
        }
        $canoverride = has_capability('mod/interactivebook:manageoverrides', $this->context);
        return $OUTPUT->render_from_template('mod_interactivebook/quiz_summary', [
            'name' => format_string($quiz->name, true, ['context' => $this->context, 'escape' => false]),
            'typelabel' => get_string($quiz->graded ? 'gradedquiz' : 'practicequiz', 'mod_interactivebook'),
            'grading' => $quiz->graded ? $this->describe_quiz_grading($quiz) : '',
            'standalone' => !empty($quiz->standalone),
            'passwordrequired' => quiz_password::is_required($quiz),
            'sebrequired' => seb::is_required($quiz),
            'timing' => implode(' ', quizzes::describe_timing($quiz)),
            'questions' => $questions,
            'hasquestions' => !empty($questions),
            'overridesurl' => $canoverride ? (new \moodle_url('/mod/interactivebook/overrides.php', [
                'id' => $this->context->instanceid,
                'quizid' => $quiz->id,
            ]))->out(false) : null,
            'overridecount' => $canoverride ? $DB->count_records(overrides::TABLE, ['quizid' => $quiz->id]) : 0,
            'questionsurl' => (new \moodle_url('/mod/interactivebook/questions.php', [
                'cmid' => $this->context->instanceid,
                'itemid' => $item->id,
            ]))->out(false),
        ]);
    }

    /**
     * Returns the status card of a link item for the current user.
     *
     * A learner sees the activity's name, type, dates and their completion status, with a link
     * if they can open it, or why it is not available yet. An activity the learner may not
     * know about (hidden, or restricted with the restriction hidden) shows nothing, as on the
     * course page. Editors also see when the activity is hidden or no longer exists.
     *
     * @param stdClass $item The item.
     * @return string HTML of the card, or an empty string if there is nothing to show.
     */
    protected function format_link(stdClass $item): string {
        global $OUTPUT, $USER;

        $canedit = has_capability('mod/interactivebook:edit', $this->context);
        $modinfo = get_fast_modinfo($this->book->course);
        $cm = $item->linkcmid ? ($modinfo->get_cms()[$item->linkcmid] ?? null) : null;
        if (!$cm || $cm->deletioninprogress) {
            return $canedit ? $OUTPUT->notification(get_string('linkmissing', 'mod_interactivebook'), 'warning', false) : '';
        }
        if (!$cm->uservisible && empty($cm->availableinfo)) {
            return '';
        }

        $name = $cm->get_formatted_name(['escape' => false]);
        $data = [
            'name' => $name,
            'openlabel' => get_string('linkopen', 'mod_interactivebook', $name),
            'type' => $cm->get_module_type_name(),
            'iconurl' => $cm->get_icon_url()->out(false),
            'purpose' => plugin_supports('mod', $cm->modname, FEATURE_MOD_PURPOSE, MOD_PURPOSE_OTHER),
            'url' => $cm->uservisible ? $cm->url->out(false) : null,
            'hidden' => !$cm->visible,
            'restriction' => null,
            'dates' => [],
            'status' => null,
        ];
        if (!empty($cm->availableinfo)) {
            $data['restriction'] = \core_availability\info::format_info($cm->availableinfo, $this->book->course);
        }
        foreach (\core\activity_dates::get_dates_for_module($cm, $USER->id) as $date) {
            $data['dates'][] = ['label' => $date['label'], 'date' => userdate($date['timestamp'])];
        }
        $data['hasdates'] = !empty($data['dates']);
        $data['status'] = $this->get_completion_status($cm);

        return $OUTPUT->render_from_template('mod_interactivebook/link_card', $data);
    }

    /**
     * Returns the current user's completion status for an activity, ready for the link card.
     *
     * @param \cm_info $cm The linked activity.
     * @return array|null Label and badge style, or null if completion is not tracked for this user.
     */
    protected function get_completion_status(\cm_info $cm): ?array {
        global $USER;

        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_NONE || !$completion->is_tracked_user($USER->id)) {
            return null;
        }
        $state = $completion->get_data($cm, false, $USER->id)->completionstate;
        return match ((int) $state) {
            COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS => ['label' => get_string('linkdone', 'mod_interactivebook'),
                'style' => 'success'],
            COMPLETION_COMPLETE_FAIL => ['label' => get_string('linkfailed', 'mod_interactivebook'), 'style' => 'danger'],
            default => ['label' => get_string('linktodo', 'mod_interactivebook'), 'style' => 'secondary'],
        };
    }

    /**
     * Returns the pluginfile URL of an H5P package.
     *
     * @param \stored_file $file The package.
     * @return \moodle_url
     */
    protected function get_h5p_url(\stored_file $file): \moodle_url {
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    /**
     * Deletes the content core H5P deployed from a package, so the h5p tables do not keep orphans.
     *
     * @param \stored_file $file The package.
     * @return void
     */
    protected function delete_h5p_content(\stored_file $file): void {
        \core_h5p\api::delete_content_from_pluginfile_url($this->get_h5p_url($file)->out(false), new \core_h5p\factory());
    }

    /**
     * Returns an existing item to update, or inserts a new empty one at the end of the chapter.
     *
     * @param int $chapterid The chapter id.
     * @param string $type The item type.
     * @param int $id The item id, or 0 for a new item.
     * @return stdClass The item.
     */
    protected function get_or_create(int $chapterid, string $type, int $id): stdClass {
        global $DB;

        if ($id) {
            $item = $this->get($id);
            if ($item->chapterid != $chapterid || $item->type !== $type) {
                throw new \coding_exception('The item does not match the chapter or type');
            }
            return $item;
        }

        $now = time();
        $last = (int) $DB->get_field(self::TABLE, 'MAX(sortorder)', ['chapterid' => $chapterid]);
        $item = (object) [
            'chapterid' => $chapterid,
            'sortorder' => $last + 1,
            'type' => $type,
            'content' => '',
            'contentformat' => FORMAT_HTML,
            'linkcmid' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        // Insert first: the files need the item id.
        $item->id = $DB->insert_record(self::TABLE, $item);
        return $item;
    }

    /**
     * Throws an exception unless the chapter belongs to this book.
     *
     * @param int $chapterid The chapter id.
     * @return void
     */
    protected function require_chapter(int $chapterid): void {
        global $DB;
        if (!$DB->record_exists(chapters::TABLE, ['id' => $chapterid, 'bookid' => $this->book->id])) {
            throw new \dml_missing_record_exception(chapters::TABLE);
        }
    }

    /**
     * Saves a new item order within a chapter.
     *
     * @param int $chapterid The chapter id.
     * @param int[] $order Item ids in their new order.
     * @return void
     */
    protected function save_order(int $chapterid, array $order): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        foreach (array_values($order) as $index => $id) {
            $DB->set_field(self::TABLE, 'sortorder', $index + 1, ['id' => $id, 'chapterid' => $chapterid]);
        }
        $transaction->allow_commit();
    }

    /**
     * Records that a chapter's content changed: updates its time and triggers chapter_updated.
     *
     * @param int $chapterid The chapter id.
     * @return void
     */
    protected function chapter_changed(int $chapterid): void {
        global $DB;

        $DB->set_field(chapters::TABLE, 'timemodified', time(), ['id' => $chapterid]);
        $chapter = $DB->get_record(chapters::TABLE, ['id' => $chapterid], '*', MUST_EXIST);

        $event = \mod_interactivebook\event\chapter_updated::create([
            'context' => $this->context,
            'objectid' => $chapter->id,
        ]);
        $event->add_record_snapshot(chapters::TABLE, $chapter);
        $event->trigger();
    }

    /**
     * Describes how a graded quiz is graded, with its grade to pass, for teachers.
     *
     * @param stdClass $quiz The quiz record.
     * @return string
     */
    protected function describe_quiz_grading(stdClass $quiz): string {
        $text = quizzes::describe_grading($quiz);
        $gradepass = $quiz->itemnumber ? (new gradeitems($this->book))->get_gradepass((int) $quiz->itemnumber) : 0.0;
        if ($gradepass > 0) {
            $text .= ' ' . get_string('gradetopass', 'mod_interactivebook', format_float($gradepass, 2));
        }
        return $text;
    }
}
