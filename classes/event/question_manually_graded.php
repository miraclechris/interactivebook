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
 * Triggered when a teacher comments on or marks a question in a learner's graded quiz attempt.
 *
 * objectid is the attempt, relateduserid the learner, and other['quizid'] the quiz.
 * other['slot'] is the question's slot in the attempt.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_manually_graded extends \core\event\base {
    /**
     * Sets the basic event properties.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'interactivebook_attempts';
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventquestionmanuallygraded', 'mod_interactivebook');
    }

    /**
     * Returns a description of what happened, for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' marked question slot '{$this->other['slot']}' " .
            "of the attempt with id '$this->objectid' by the user with id '$this->relateduserid' " .
            "in the interactive book with course module id '$this->contextinstanceid'.";
    }

    /**
     * Returns the URL of the attempt's review page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/interactivebook/review.php', [
            'id' => $this->contextinstanceid,
            'attemptid' => $this->objectid,
        ]);
    }

    /**
     * Checks the event data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        if (!isset($this->other['quizid'])) {
            throw new \coding_exception('The \'quizid\' value must be set in other.');
        }
        if (!isset($this->other['slot'])) {
            throw new \coding_exception('The \'slot\' value must be set in other.');
        }
    }

    /**
     * Maps the object id when logs are restored.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'interactivebook_attempts', 'restore' => 'interactivebook_attempt'];
    }

    /**
     * Maps the ids in other when logs are restored.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [
            'quizid' => ['db' => 'interactivebook_quizzes', 'restore' => 'interactivebook_quiz'],
            'slot' => \core\event\base::NOT_MAPPED,
        ];
    }
}
