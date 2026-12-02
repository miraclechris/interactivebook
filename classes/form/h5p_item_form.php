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
 * Form for adding or replacing an H5P package in a chapter.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p_item_form extends \moodleform {
    /**
     * Defines the form fields.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['cmid', 'chapterid', 'id'] as $field) {
            $mform->addElement('hidden', $field);
            $mform->setType($field, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', \mod_interactivebook\local\items::TYPE_H5P);
        $mform->setType('type', PARAM_ALPHANUM);

        $mform->addElement(
            'filemanager',
            'package',
            get_string('h5ppackage', 'mod_interactivebook'),
            null,
            \mod_interactivebook\local\items::h5p_file_options()
        );
        $mform->addHelpButton('package', 'h5ppackage', 'mod_interactivebook');
        $mform->addRule('package', null, 'required');

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Makes sure exactly one .h5p file was uploaded.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);

        $usercontext = \context_user::instance($USER->id);
        $draftfiles = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $data['package'], 'id', false);
        if (count($draftfiles) !== 1) {
            $errors['package'] = get_string('h5pneedsonefile', 'mod_interactivebook');
        }
        return $errors;
    }
}
