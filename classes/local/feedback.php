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
 * The overall feedback of a quiz, chosen by the learner's grade.
 *
 * Each feedback has a lowest grade, as a percentage. A learner sees the feedback with the
 * highest lowest grade that their grade reaches. Feedback is written by teachers and shown
 * with format_text(), so it is cleaned like other teacher text in the book's quizzes.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback {
    /** @var string The feedback table. */
    public const TABLE = 'interactivebook_feedback';

    /** @var int How many feedback boxes the quiz form shows at first. */
    public const DEFAULT_COUNT = 3;

    /** @var context_module The module context. */
    protected context_module $context;

    /**
     * Constructor.
     *
     * @param context_module $context The book's context.
     */
    public function __construct(context_module $context) {
        $this->context = $context;
    }

    /**
     * Returns a quiz's feedback, highest lowest grade first.
     *
     * @param int $quizid The quiz id.
     * @return stdClass[] Feedback records.
     */
    public function get_all(int $quizid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['quizid' => $quizid], 'mingrade DESC, id'));
    }

    /**
     * Replaces a quiz's feedback.
     *
     * Entries with no text are left out. Two entries for the same lowest grade are refused.
     *
     * @param int $quizid The quiz id.
     * @param array $entries Each with mingrade (a percentage from 0 to 100), feedback (HTML) and feedbackformat.
     * @return void
     */
    public function save(int $quizid, array $entries): void {
        global $DB;
        $records = [];
        $seen = [];
        foreach ($entries as $entry) {
            $entry = (object) $entry;
            if (trim(strip_tags((string) ($entry->feedback ?? ''), '<img><video><audio>')) === '') {
                continue;
            }
            $mingrade = round((float) ($entry->mingrade ?? 0), 5);
            if ($mingrade < 0 || $mingrade > 100) {
                throw new \moodle_exception('errorfeedbackboundary', 'mod_interactivebook');
            }
            $key = (string) $mingrade;
            if (isset($seen[$key])) {
                throw new \moodle_exception('errorfeedbackduplicate', 'mod_interactivebook');
            }
            $seen[$key] = true;
            $records[] = (object) [
                'quizid' => $quizid,
                'mingrade' => $mingrade,
                'feedback' => (string) $entry->feedback,
                'feedbackformat' => (int) ($entry->feedbackformat ?? FORMAT_HTML),
            ];
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['quizid' => $quizid]);
        if ($records) {
            $DB->insert_records(self::TABLE, $records);
        }
        $transaction->allow_commit();
    }

    /**
     * Returns the feedback for a grade, ready to show.
     *
     * @param int $quizid The quiz id.
     * @param float $fraction The grade, from 0 to 1.
     * @return string|null The feedback HTML, or null if no feedback applies.
     */
    public function get_for_fraction(int $quizid, float $fraction): ?string {
        $percent = round($fraction * 100, 5);
        foreach ($this->get_all($quizid) as $entry) {
            if ($percent >= (float) $entry->mingrade) {
                return format_text($entry->feedback, $entry->feedbackformat, ['context' => $this->context]);
            }
        }
        return null;
    }

    /**
     * Deletes the feedback of some quizzes.
     *
     * @param int[] $quizids Quiz ids.
     * @return void
     */
    public static function delete_for_quizzes(array $quizids): void {
        global $DB;
        if (!$quizids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids);
        $DB->delete_records_select(self::TABLE, "quizid $insql", $params);
    }
}
