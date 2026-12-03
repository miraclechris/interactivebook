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
 * Triggered when a teacher views the report of graded quiz attempts.
 *
 * other['quizid'] is the quiz whose attempts were listed, or 0 for the list of quizzes.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_viewed extends \core\event\base {
    /**
     * Sets the basic event properties.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreportviewed', 'mod_interactivebook');
    }

    /**
     * Returns a description of what happened, for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' viewed the quiz report of the interactive book " .
            "with course module id '$this->contextinstanceid'.";
    }

    /**
     * Returns the URL of the report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        $params = ['id' => $this->contextinstanceid];
        if (!empty($this->other['quizid'])) {
            $params['quizid'] = $this->other['quizid'];
        }
        return new \moodle_url('/mod/interactivebook/report.php', $params);
    }

    /**
     * Checks the event data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['quizid'])) {
            throw new \coding_exception('The \'quizid\' value must be set in other.');
        }
    }

    /**
     * Maps the ids in other when logs are restored.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'interactivebook_quizzes', 'restore' => 'interactivebook_quiz']];
    }
}
