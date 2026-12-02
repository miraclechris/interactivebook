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

/**
 * Reads and changes the content items inside the chapters of one interactive book.
 *
 * An item is one block of content in a chapter: a piece of text or an H5P package. Items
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

    /** @var string[] Every item type, used to validate input. */
    public const TYPES = [self::TYPE_TEXT, self::TYPE_H5P];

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
     * @param stdClass $item The item.
     * @return string
     */
    public function format(stdClass $item): string {
        if ($item->type === self::TYPE_H5P) {
            return $this->format_h5p($item);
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
}
