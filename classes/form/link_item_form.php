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

namespace mod_interactivebook\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for linking a chapter to another activity in the course.
 *
 * Expects customdata 'activities': activity names keyed by course module id.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class link_item_form extends \moodleform {
    /**
     * Defines the form fields.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $activities = $this->_customdata['activities'];

        foreach (['cmid', 'chapterid', 'id'] as $field) {
            $mform->addElement('hidden', $field);
            $mform->setType($field, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', \mod_interactivebook\local\items::TYPE_LINK);
        $mform->setType('type', PARAM_ALPHANUM);

        if (!$activities) {
            $mform->addElement('static', 'noactivities', '', get_string('linknoactivities', 'mod_interactivebook'));
            $mform->addElement('cancel');
            return;
        }

        $mform->addElement(
            'autocomplete',
            'linkcmid',
            get_string('linkactivity', 'mod_interactivebook'),
            $activities
        );
        $mform->setType('linkcmid', PARAM_INT);
        $mform->addHelpButton('linkcmid', 'linkactivity', 'mod_interactivebook');
        $mform->addRule('linkcmid', null, 'required');

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Makes sure the chosen activity is one of those offered.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!array_key_exists((int) ($data['linkcmid'] ?? 0), $this->_customdata['activities'])) {
            $errors['linkcmid'] = get_string('invalidlink', 'mod_interactivebook');
        }
        return $errors;
    }
}
