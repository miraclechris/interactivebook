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

use mod_interactivebook\local\overrides;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for one quiz override: a learner or group, and the settings that differ for them.
 *
 * Each setting has an "Override" box. Settings left unticked keep the quiz's own value.
 *
 * Custom data: type ('user' or 'group'), targets (plain text names keyed by user or group id,
 * those the teacher may choose), quiz (the quiz record, for the defaults), and fixedtarget (the
 * name, escaped for HTML, of the user or group of an override being edited).
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class override_form extends \moodleform {
    /**
     * Defines the form fields.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $type = $this->_customdata['type'];
        $quiz = $this->_customdata['quiz'];

        foreach (['id', 'quizid', 'overrideid'] as $field) {
            $mform->addElement('hidden', $field);
            $mform->setType($field, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', $type);
        $mform->setType('type', PARAM_ALPHA);

        $field = $type === 'group' ? 'groupid' : 'userid';
        if (!empty($this->_customdata['fixedtarget'])) {
            $mform->addElement('static', 'target', get_string(
                $type === 'group' ? 'overridegroup' : 'overrideuser',
                'mod_interactivebook'
            ), $this->_customdata['fixedtarget']);
        } else {
            $mform->addElement('autocomplete', $field, get_string(
                $type === 'group' ? 'overridegroup' : 'overrideuser',
                'mod_interactivebook'
            ), $this->_customdata['targets']);
            $mform->setType($field, PARAM_INT);
            $mform->addRule($field, null, 'required', null, 'client');
        }

        $mform->addElement('static', 'overridehelp', '', get_string('overridehelp', 'mod_interactivebook'));

        $mform->addElement('advcheckbox', 'override_timeopen', '', get_string(
            'overridefield',
            'mod_interactivebook',
            get_string('quizopen', 'mod_interactivebook')
        ));
        $mform->addElement('date_time_selector', 'timeopen', get_string('quizopen', 'mod_interactivebook'));
        $mform->setDefault('timeopen', $quiz->timeopen ?: time());
        $mform->hideIf('timeopen', 'override_timeopen');

        $mform->addElement('advcheckbox', 'override_timeclose', '', get_string(
            'overridefield',
            'mod_interactivebook',
            get_string('quizclose', 'mod_interactivebook')
        ));
        $mform->addElement('date_time_selector', 'timeclose', get_string('quizclose', 'mod_interactivebook'), ['optional' => true]);
        $mform->setDefault('timeclose', $quiz->timeclose);
        $mform->hideIf('timeclose', 'override_timeclose');

        if (!empty($quiz->graded)) {
            $mform->addElement('advcheckbox', 'override_timelimit', '', get_string(
                'overridefield',
                'mod_interactivebook',
                get_string('timelimit', 'mod_interactivebook')
            ));
            $mform->addElement('duration', 'timelimit', get_string('timelimit', 'mod_interactivebook'), ['optional' => true]);
            $mform->setDefault('timelimit', $quiz->timelimit);
            $mform->hideIf('timelimit', 'override_timelimit');

            $mform->addElement('advcheckbox', 'override_maxattempts', '', get_string(
                'overridefield',
                'mod_interactivebook',
                get_string('attemptsallowed', 'mod_interactivebook')
            ));
            $attemptoptions = [0 => get_string('unlimited')];
            for ($i = 1; $i <= 10; $i++) {
                $attemptoptions[$i] = $i;
            }
            $mform->addElement('select', 'maxattempts', get_string('attemptsallowed', 'mod_interactivebook'), $attemptoptions);
            $mform->setDefault('maxattempts', $quiz->maxattempts);
            $mform->hideIf('maxattempts', 'override_maxattempts');

            $mform->addElement('advcheckbox', 'override_password', '', get_string(
                'overridefield',
                'mod_interactivebook',
                get_string('quizpassword', 'mod_interactivebook')
            ));
            $mform->addElement('passwordunmask', 'password', get_string('quizpassword', 'mod_interactivebook'));
            $mform->setType('password', PARAM_RAW);
            $mform->addHelpButton('password', 'overridepassword', 'mod_interactivebook');
            $mform->setDefault('password', (string) ($quiz->password ?? ''));
            $mform->hideIf('password', 'override_password');
        }

        $this->add_action_buttons(true, get_string('save', 'admin'));
    }

    /**
     * Checks something is overridden and the dates make sense.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $values = self::get_values((object) $data);
        if (!array_filter($values, fn($value) => $value !== null)) {
            $errors['overridehelp'] = get_string('overridenothing', 'mod_interactivebook');
        }
        $quiz = $this->_customdata['quiz'];
        $open = $values['timeopen'] ?? (int) $quiz->timeopen;
        $close = $values['timeclose'] ?? (int) $quiz->timeclose;
        if ($open && $close && $close <= $open) {
            $errors['timeclose'] = get_string('errorclosebeforeopen', 'mod_interactivebook');
        }
        $password = (string) ($values[overrides::PASSWORD] ?? '');
        if (!empty($data['override_password']) && $password === '') {
            $errors['password'] = get_string('required');
        } else if (\core_text::strlen($password) > \mod_interactivebook\local\quiz_password::MAXLENGTH) {
            $errors['password'] = get_string('errorpasswordlength', 'mod_interactivebook');
        }
        return $errors;
    }

    /**
     * Returns the overridden values from submitted data: null for each setting not overridden.
     *
     * @param \stdClass $data Submitted data.
     * @return array Values keyed by overrides::FIELDS and overrides::PASSWORD.
     */
    public static function get_values(\stdClass $data): array {
        $values = [];
        foreach (overrides::FIELDS as $field) {
            $values[$field] = empty($data->{'override_' . $field}) ? null : (int) ($data->$field ?? 0);
        }
        $field = overrides::PASSWORD;
        $values[$field] = empty($data->{'override_' . $field}) ? null : (string) ($data->$field ?? '');
        return $values;
    }

    /**
     * Returns the form data of an existing override.
     *
     * @param \stdClass $override The override record.
     * @return array Data to merge into the form data.
     */
    public static function prepare(\stdClass $override): array {
        $data = [];
        foreach (overrides::FIELDS as $field) {
            $data['override_' . $field] = $override->$field === null ? 0 : 1;
            if ($override->$field !== null) {
                $data[$field] = (int) $override->$field;
            }
        }
        $field = overrides::PASSWORD;
        $data['override_' . $field] = ($override->$field ?? null) === null ? 0 : 1;
        if (($override->$field ?? null) !== null) {
            $data[$field] = (string) $override->$field;
        }
        return $data;
    }
}
