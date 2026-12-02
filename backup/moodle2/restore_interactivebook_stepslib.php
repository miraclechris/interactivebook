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
 * Restore structure step for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @category   backup
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Reads interactivebook.xml and recreates the activity.
 */
class restore_interactivebook_activity_structure_step extends restore_activity_structure_step {
    /**
     * Declares the paths to process.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [
            new restore_path_element('interactivebook', '/activity/interactivebook'),
            new restore_path_element('interactivebook_chapter', '/activity/interactivebook/chapters/chapter'),
            new restore_path_element('interactivebook_item', '/activity/interactivebook/chapters/chapter/items/item'),
        ];

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Inserts the restored activity record.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook($data) {
        global $DB;

        $data = (object) $data;
        $data->course = $this->get_courseid();

        $newitemid = $DB->insert_record('interactivebook', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Inserts one restored chapter.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_chapter($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->bookid = $this->get_new_parentid('interactivebook');

        $newitemid = $DB->insert_record('interactivebook_chapters', $data);
        $this->set_mapping('interactivebook_chapter', $oldid, $newitemid);
    }

    /**
     * Inserts one restored content item.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_item($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->chapterid = $this->get_new_parentid('interactivebook_chapter');

        $newitemid = $DB->insert_record('interactivebook_items', $data);
        // True: the item's files are restored under the new id in after_execute().
        $this->set_mapping('interactivebook_item', $oldid, $newitemid, true);
    }

    /**
     * Restores the files in the description and in content items.
     *
     * @return void
     */
    protected function after_execute() {
        $this->add_related_files('mod_interactivebook', 'intro', null);
        $this->add_related_files('mod_interactivebook', 'item', 'interactivebook_item');
    }
}
