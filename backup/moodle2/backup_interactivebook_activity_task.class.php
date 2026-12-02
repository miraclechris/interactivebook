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
 * Backup task for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @category   backup
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/interactivebook/backup/moodle2/backup_interactivebook_stepslib.php');

/**
 * Provides the steps to back up one interactive book.
 */
class backup_interactivebook_activity_task extends backup_activity_task {
    /**
     * This activity has no backup settings of its own.
     *
     * @return void
     */
    protected function define_my_settings() {
    }

    /**
     * Adds the step that writes interactivebook.xml.
     *
     * @return void
     */
    protected function define_my_steps() {
        $this->add_step(new backup_interactivebook_activity_structure_step('interactivebook_structure', 'interactivebook.xml'));
    }

    /**
     * Encodes links to this activity so they can be rewritten on restore.
     *
     * @param string $content HTML that may contain links to this activity.
     * @return string The content with links encoded.
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '/');

        $search = '/(' . $base . '\/mod\/interactivebook\/index.php\?id\=)([0-9]+)/';
        $content = preg_replace($search, '$@INTERACTIVEBOOKINDEX*$2@$', $content);

        $search = '/(' . $base . '\/mod\/interactivebook\/view.php\?id\=)([0-9]+)/';
        $content = preg_replace($search, '$@INTERACTIVEBOOKVIEWBYID*$2@$', $content);

        return $content;
    }
}
