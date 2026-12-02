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

namespace mod_interactivebook\event;

/**
 * Triggered when a chapter of an interactive book is viewed.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chapter_viewed extends \core\event\base {
    /**
     * Sets the basic event properties.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'interactivebook_chapters';
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventchapterviewed', 'mod_interactivebook');
    }

    /**
     * Returns a description of what happened, for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' viewed the chapter with id '$this->objectid' " .
            "in the interactive book with course module id '$this->contextinstanceid'.";
    }

    /**
     * Returns the URL of the chapter.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/interactivebook/view.php', [
            'id' => $this->contextinstanceid,
            'chapterid' => $this->objectid,
        ]);
    }

    /**
     * Maps the object id when logs are restored.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'interactivebook_chapters', 'restore' => 'interactivebook_chapter'];
    }
}
