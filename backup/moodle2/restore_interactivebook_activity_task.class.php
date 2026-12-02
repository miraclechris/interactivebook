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
 * Restore task for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @category   backup
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/interactivebook/backup/moodle2/restore_interactivebook_stepslib.php');

/**
 * Provides the steps to restore one interactive book.
 */
class restore_interactivebook_activity_task extends restore_activity_task {
    /**
     * This activity has no restore settings of its own.
     *
     * @return void
     */
    protected function define_my_settings() {
    }

    /**
     * Adds the step that reads interactivebook.xml.
     *
     * @return void
     */
    protected function define_my_steps() {
        $this->add_step(new restore_interactivebook_activity_structure_step('interactivebook_structure', 'interactivebook.xml'));
    }

    /**
     * Points link items at the restored copies of the activities they link to.
     *
     * This runs once every activity in the restore exists. A link to an activity that was
     * not restored is kept if that activity is in the target course (as when duplicating
     * the book), and otherwise set to 0, which shows as a missing activity.
     *
     * @return void
     */
    public function after_restore() {
        global $DB;

        $courseid = $this->get_courseid();
        $sql = "SELECT i.id, i.linkcmid
                  FROM {interactivebook_items} i
                  JOIN {interactivebook_chapters} c ON c.id = i.chapterid
                 WHERE c.bookid = :bookid AND i.type = :type AND i.linkcmid > 0";
        $items = $DB->get_records_sql($sql, ['bookid' => $this->get_activityid(), 'type' => 'link']);
        foreach ($items as $item) {
            $cmid = $item->linkcmid;
            if ($mapped = restore_dbops::get_backup_ids_record($this->get_restoreid(), 'course_module', $cmid)) {
                $cmid = $mapped->newitemid;
            }
            if (!$DB->record_exists('course_modules', ['id' => $cmid, 'course' => $courseid])) {
                $cmid = 0;
            }
            if ($cmid != $item->linkcmid) {
                $DB->set_field('interactivebook_items', 'linkcmid', $cmid, ['id' => $item->id]);
            }
        }
    }

    /**
     * Lists the fields whose links need decoding after restore.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('interactivebook', ['intro'], 'interactivebook'),
            new restore_decode_content('interactivebook_items', ['content'], 'interactivebook_item'),
        ];
    }

    /**
     * Lists the rules that turn encoded links back into URLs.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('INTERACTIVEBOOKVIEWBYID', '/mod/interactivebook/view.php?id=$1', 'course_module'),
            new restore_decode_rule('INTERACTIVEBOOKINDEX', '/mod/interactivebook/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Legacy log rules. This plugin only uses the standard log, so there are none.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules() {
        return [];
    }

    /**
     * Legacy course log rules. This plugin only uses the standard log, so there are none.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules_for_course() {
        return [];
    }
}
