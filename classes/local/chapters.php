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
 * Reads and changes the chapters of one interactive book.
 *
 * Chapters are stored in a flat list ordered by sortorder. A chapter with
 * subchapter = 1 belongs to the nearest top-level chapter above it. The first
 * chapter is always top level.
 *
 * Callers are responsible for capability and sesskey checks. This class only
 * keeps the data consistent and triggers the events.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chapters {
    /** @var string The chapters table. */
    public const TABLE = 'interactivebook_chapters';

    /** @var stdClass The interactivebook record. */
    protected stdClass $book;

    /** @var context_module The module context, used for events. */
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
     * Returns every chapter in reading order, keyed by id.
     *
     * @return stdClass[]
     */
    public function get_all(): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['bookid' => $this->book->id], 'sortorder ASC, id ASC');
    }

    /**
     * Returns the chapters a user may see, in reading order, keyed by id.
     *
     * A hidden chapter hides its subchapters too.
     *
     * @param bool $includehidden True for users who can see hidden chapters.
     * @return stdClass[]
     */
    public function get_visible(bool $includehidden): array {
        $chapters = $this->get_all();
        if ($includehidden) {
            return $chapters;
        }

        $visible = [];
        $parenthidden = false;
        foreach ($chapters as $id => $chapter) {
            if (!$chapter->subchapter) {
                $parenthidden = (bool) $chapter->hidden;
            }
            if (!$chapter->hidden && !$parenthidden) {
                $visible[$id] = $chapter;
            }
        }
        return $visible;
    }

    /**
     * Returns one chapter of this book.
     *
     * @param int $id The chapter id.
     * @return stdClass
     * @throws \dml_missing_record_exception If the chapter is not in this book.
     */
    public function get(int $id): stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'bookid' => $this->book->id], '*', MUST_EXIST);
    }

    /**
     * Adds a chapter at the end of the book.
     *
     * @param string $title The chapter title.
     * @param bool $subchapter True to make it a subchapter of the chapter above.
     * @param bool $hidden True to hide it from learners.
     * @return stdClass The new chapter.
     */
    public function add(string $title, bool $subchapter = false, bool $hidden = false): stdClass {
        global $DB;

        $last = (int) $DB->get_field(self::TABLE, 'MAX(sortorder)', ['bookid' => $this->book->id]);
        $now = time();
        $chapter = (object) [
            'bookid' => $this->book->id,
            'sortorder' => $last + 1,
            // The first chapter can never be a subchapter.
            'subchapter' => ($subchapter && $last > 0) ? 1 : 0,
            'title' => $title,
            'hidden' => $hidden ? 1 : 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $chapter->id = $DB->insert_record(self::TABLE, $chapter);

        $this->trigger('chapter_created', $chapter);
        return $chapter;
    }

    /**
     * Changes a chapter's title and level.
     *
     * @param int $id The chapter id.
     * @param string $title The new title.
     * @param bool $subchapter True to make it a subchapter.
     * @return stdClass The updated chapter.
     */
    public function update(int $id, string $title, bool $subchapter): stdClass {
        global $DB;

        $chapter = $this->get($id);
        $chapter->title = $title;
        $chapter->subchapter = $subchapter ? 1 : 0;
        $chapter->timemodified = time();
        $DB->update_record(self::TABLE, $chapter);

        $this->normalise();
        $chapter = $this->get($id);
        $this->trigger('chapter_updated', $chapter);
        return $chapter;
    }

    /**
     * Deletes a chapter and its content. Deleting a top-level chapter also deletes its subchapters.
     *
     * @param int $id The chapter id.
     * @return int[] The ids of every chapter deleted.
     */
    public function delete(int $id): array {
        global $DB;

        $chapter = $this->get($id);
        $ids = [$chapter->id];
        if (!$chapter->subchapter) {
            $ids = array_merge($ids, array_keys($this->get_subchapters($chapter->id)));
        }

        $chapters = $this->get_all();
        $items = new items($this->book, $this->context);
        foreach ($ids as $deleteid) {
            $items->delete_for_chapter($deleteid);
            $DB->delete_records(self::TABLE, ['id' => $deleteid]);
            $this->trigger('chapter_deleted', $chapters[$deleteid]);
        }

        $this->normalise();
        return $ids;
    }

    /**
     * Shows or hides a chapter. Hiding a top-level chapter hides its subchapters
     * from learners too, without changing their own setting.
     *
     * @param int $id The chapter id.
     * @param bool $hidden True to hide, false to show.
     * @return void
     */
    public function set_hidden(int $id, bool $hidden): void {
        global $DB;

        $chapter = $this->get($id);
        $chapter->hidden = $hidden ? 1 : 0;
        $chapter->timemodified = time();
        $DB->update_record(self::TABLE, $chapter);

        $this->trigger('chapter_updated', $chapter);
    }

    /**
     * Moves a chapter one place up or down.
     *
     * A top-level chapter moves together with its subchapters, past the
     * neighbouring chapter and its subchapters. A subchapter moves on its own,
     * but never above the first chapter.
     *
     * @param int $id The chapter id.
     * @param bool $up True to move up, false to move down.
     * @return bool True if anything moved.
     */
    public function move(int $id, bool $up): bool {
        $chapter = $this->get($id);
        $order = array_keys($this->get_all());

        if ($chapter->subchapter) {
            $pos = array_search($chapter->id, $order);
            $swap = $up ? $pos - 1 : $pos + 1;
            if ($swap < 1 || $swap >= count($order)) {
                // Position 0 is always a top-level chapter, so a subchapter cannot go there.
                return false;
            }
            [$order[$pos], $order[$swap]] = [$order[$swap], $order[$pos]];
        } else {
            $blocks = $this->get_blocks();
            $pos = array_search($chapter->id, array_keys($blocks));
            $swap = $up ? $pos - 1 : $pos + 1;
            if ($swap < 0 || $swap >= count($blocks)) {
                return false;
            }
            $blocks = array_values($blocks);
            [$blocks[$pos], $blocks[$swap]] = [$blocks[$swap], $blocks[$pos]];
            $order = array_merge(...$blocks);
        }

        $this->save_order($order);
        $this->trigger('chapter_updated', $this->get($id));
        return true;
    }

    /**
     * Works out the display number of each chapter, such as "2" or "2.1".
     *
     * @param stdClass[] $chapters Chapters in reading order.
     * @return string[] Numbers keyed by chapter id.
     */
    public static function get_numbers(array $chapters): array {
        $numbers = [];
        $chapter = 0;
        $sub = 0;
        foreach ($chapters as $id => $record) {
            if ($record->subchapter && $chapter > 0) {
                $sub++;
                $numbers[$id] = $chapter . '.' . $sub;
            } else {
                $chapter++;
                $sub = 0;
                $numbers[$id] = (string) $chapter;
            }
        }
        return $numbers;
    }

    /**
     * Returns the subchapters that follow a top-level chapter.
     *
     * @param int $id The top-level chapter id.
     * @return stdClass[] Keyed by id.
     */
    protected function get_subchapters(int $id): array {
        $blocks = $this->get_blocks();
        $all = $this->get_all();
        $subs = [];
        foreach (array_slice($blocks[$id] ?? [], 1) as $subid) {
            $subs[$subid] = $all[$subid];
        }
        return $subs;
    }

    /**
     * Groups chapter ids into blocks: a top-level chapter followed by its subchapters.
     *
     * @return array<int, int[]> Lists of ids keyed by the top-level chapter id.
     */
    protected function get_blocks(): array {
        $blocks = [];
        $current = null;
        foreach ($this->get_all() as $id => $chapter) {
            if (!$chapter->subchapter || $current === null) {
                $current = $id;
                $blocks[$current] = [];
            }
            $blocks[$current][] = $id;
        }
        return $blocks;
    }

    /**
     * Rewrites sortorder as 1, 2, 3... and makes sure the first chapter is top level.
     *
     * @return void
     */
    protected function normalise(): void {
        global $DB;

        $chapters = $this->get_all();
        $first = reset($chapters);
        if ($first && $first->subchapter) {
            $DB->set_field(self::TABLE, 'subchapter', 0, ['id' => $first->id]);
        }
        $this->save_order(array_keys($chapters));
    }

    /**
     * Saves a new reading order.
     *
     * @param int[] $order Chapter ids in their new order.
     * @return void
     */
    protected function save_order(array $order): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        foreach (array_values($order) as $index => $id) {
            $DB->set_field(self::TABLE, 'sortorder', $index + 1, ['id' => $id, 'bookid' => $this->book->id]);
        }
        $transaction->allow_commit();
    }

    /**
     * Triggers a chapter event.
     *
     * @param string $name The event class name in \mod_interactivebook\event.
     * @param stdClass $chapter The chapter record.
     * @return void
     */
    protected function trigger(string $name, stdClass $chapter): void {
        $class = '\\mod_interactivebook\\event\\' . $name;
        $event = $class::create([
            'context' => $this->context,
            'objectid' => $chapter->id,
        ]);
        $event->add_record_snapshot(self::TABLE, $chapter);
        $event->trigger();
    }
}
