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

use mod_interactivebook\local\review_options;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a quiz's settings: its name, whether it is graded, and how it is attempted.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_item_form extends \moodleform {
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
        $mform->addElement('hidden', 'type', \mod_interactivebook\local\items::TYPE_QUIZ);
        $mform->setType('type', PARAM_ALPHANUM);

        $mform->addElement('text', 'name', get_string('quizname', 'mod_interactivebook'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('select', 'graded', get_string('quizgraded', 'mod_interactivebook'), [
            0 => get_string('quizgradedno', 'mod_interactivebook'),
            1 => get_string('quizgradedyes', 'mod_interactivebook'),
        ]);
        $mform->addHelpButton('graded', 'quizgraded', 'mod_interactivebook');
        $mform->setDefault('graded', 0);

        $mform->addElement('advcheckbox', 'standalone', get_string('quizstandalone', 'mod_interactivebook'));
        $mform->addHelpButton('standalone', 'quizstandalone', 'mod_interactivebook');

        $mform->addElement('select', 'behaviour', get_string('quizbehaviour', 'mod_interactivebook'), [
            'interactive' => get_string('quizbehaviourinteractive', 'mod_interactivebook'),
            'deferredfeedback' => get_string('quizbehaviourdeferred', 'mod_interactivebook'),
        ]);
        $mform->addHelpButton('behaviour', 'quizbehaviour', 'mod_interactivebook');
        $mform->setDefault('behaviour', \mod_interactivebook\local\attempts::PRACTICE_BEHAVIOUR);

        $mform->addElement('float', 'grade', get_string('maximumgrade'));
        $mform->setDefault('grade', 10);
        $mform->hideIf('grade', 'graded', 'eq', 0);

        $attemptoptions = [0 => get_string('unlimited')];
        for ($i = 1; $i <= 10; $i++) {
            $attemptoptions[$i] = $i;
        }
        $mform->addElement('select', 'maxattempts', get_string('attemptsallowed', 'mod_interactivebook'), $attemptoptions);
        $mform->setDefault('maxattempts', 0);
        $mform->hideIf('maxattempts', 'graded', 'eq', 0);

        $methods = \mod_interactivebook\local\grading::get_methods();
        $mform->addElement('select', 'grademethod', get_string('grademethod', 'mod_interactivebook'), $methods);
        $mform->addHelpButton('grademethod', 'grademethod', 'mod_interactivebook');
        $mform->setDefault('grademethod', \mod_interactivebook\local\grading::HIGHEST);
        $mform->hideIf('grademethod', 'graded', 'eq', 0);

        $mform->addElement('header', 'timinghdr', get_string('timing', 'mod_interactivebook'));
        $mform->addElement('date_time_selector', 'timeopen', get_string('quizopen', 'mod_interactivebook'), ['optional' => true]);
        $mform->addHelpButton('timeopen', 'quizopen', 'mod_interactivebook');
        $mform->addElement('date_time_selector', 'timeclose', get_string('quizclose', 'mod_interactivebook'), ['optional' => true]);
        $mform->addHelpButton('timeclose', 'quizclose', 'mod_interactivebook');
        $mform->addElement('duration', 'timelimit', get_string('timelimit', 'mod_interactivebook'), ['optional' => true]);
        $mform->addHelpButton('timelimit', 'timelimit', 'mod_interactivebook');
        $mform->hideIf('timelimit', 'graded', 'eq', 0);

        $mform->addElement('header', 'orderhdr', get_string('questionorder', 'mod_interactivebook'));
        $mform->addElement('advcheckbox', 'shufflequestions', get_string('shufflequestions', 'mod_interactivebook'));
        $mform->addHelpButton('shufflequestions', 'shufflequestions', 'mod_interactivebook');
        $mform->addElement('advcheckbox', 'shuffleanswers', get_string('shuffleanswers', 'mod_interactivebook'));
        $mform->addHelpButton('shuffleanswers', 'shuffleanswers', 'mod_interactivebook');
        $mform->setDefault('shuffleanswers', 1);

        // What learners see of their submitted graded attempts.
        $mform->addElement('header', 'reviewhdr', get_string('reviewoptions', 'mod_interactivebook'));
        $mform->addElement('static', 'reviewintro', '', get_string('reviewoptions_desc', 'mod_interactivebook'));
        foreach (['reviewafter', 'reviewclosed'] as $phase) {
            $boxes = [];
            foreach (review_options::get_flags() as $flag => $string) {
                $boxes[] = $mform->createElement('advcheckbox', $flag, '', get_string($string, 'mod_interactivebook'));
            }
            $mform->addGroup($boxes, $phase, get_string($phase, 'mod_interactivebook'), '<br>');
            // The default is set on the group, so that a saved quiz's values replace it.
            $mform->setDefault($phase, review_options::to_form(review_options::ALL));
            $mform->addHelpButton($phase, $phase, 'mod_interactivebook');
            $mform->hideIf($phase, 'graded', 'eq', 0);
        }
        // Without the attempt itself, there is nothing to show the rest on.
        foreach (['reviewafter', 'reviewclosed'] as $phase) {
            foreach (array_keys(review_options::get_flags()) as $flag) {
                if ($flag !== review_options::ATTEMPT && $flag !== review_options::MARKS) {
                    $mform->disabledIf(
                        $phase . '[' . $flag . ']',
                        $phase . '[' . review_options::ATTEMPT . ']'
                    );
                }
            }
        }

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Makes sure the name is not blank and a graded quiz has marks to give.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['name'] ?? '') === '') {
            $errors['name'] = get_string('required');
        }
        if (!empty($data['graded']) && (!isset($data['grade']) || $data['grade'] <= 0)) {
            $errors['grade'] = get_string('errorgradepositive', 'mod_interactivebook');
        }
        if (!empty($data['timeopen']) && !empty($data['timeclose']) && $data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('errorclosebeforeopen', 'mod_interactivebook');
        }
        if (!empty($data['timelimit']) && $data['timelimit'] < 0) {
            $errors['timelimit'] = get_string('errortimelimit', 'mod_interactivebook');
        }
        return $errors;
    }
}
