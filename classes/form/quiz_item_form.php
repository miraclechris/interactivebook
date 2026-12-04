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

use mod_interactivebook\local\attempts;
use mod_interactivebook\local\feedback;
use mod_interactivebook\local\review_options;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a quiz's settings: its name, whether it is graded, and how it is attempted.
 *
 * Custom data: context, the module context; feedbackcount, the number of overall feedback entries
 * to show; and behaviour, the quiz's current question behaviour, which is offered even if an
 * administrator has since disabled it.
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

        // The behaviours installed on the site, as in the core Quiz.
        $behaviours = attempts::get_behaviour_options((string) ($this->_customdata['behaviour'] ?? ''));
        $mform->addElement('select', 'behaviour', get_string('quizbehaviour', 'mod_interactivebook'), $behaviours);
        $mform->addHelpButton('behaviour', 'quizbehaviour', 'mod_interactivebook');
        $mform->setDefault('behaviour', attempts::PRACTICE_BEHAVIOUR);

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

        $mform->addElement('float', 'gradepass', get_string('gradepass', 'grades'));
        $mform->addHelpButton('gradepass', 'gradepass', 'grades');
        $mform->setDefault('gradepass', 0);
        $mform->hideIf('gradepass', 'graded', 'eq', 0);

        $mform->addElement('header', 'timinghdr', get_string('timing', 'mod_interactivebook'));
        $mform->addElement('date_time_selector', 'timeopen', get_string('quizopen', 'mod_interactivebook'), ['optional' => true]);
        $mform->addHelpButton('timeopen', 'quizopen', 'mod_interactivebook');
        $mform->addElement('date_time_selector', 'timeclose', get_string('quizclose', 'mod_interactivebook'), ['optional' => true]);
        $mform->addHelpButton('timeclose', 'quizclose', 'mod_interactivebook');
        $mform->addElement('duration', 'timelimit', get_string('timelimit', 'mod_interactivebook'), ['optional' => true]);
        $mform->addHelpButton('timelimit', 'timelimit', 'mod_interactivebook');
        $mform->hideIf('timelimit', 'graded', 'eq', 0);

        // Extra restrictions on attempts at a graded quiz, as in the core Quiz.
        $mform->addElement('header', 'restrictionshdr', get_string('extrarestrictions', 'mod_interactivebook'));
        $mform->addElement('passwordunmask', 'password', get_string('quizpassword', 'mod_interactivebook'));
        $mform->setType('password', PARAM_RAW);
        $mform->addHelpButton('password', 'quizpassword', 'mod_interactivebook');
        $mform->hideIf('password', 'graded', 'eq', 0);

        // Safe Exam Browser, as in the core Quiz's quizaccess_seb, for quizzes on their own page.
        $sebmodes = \mod_interactivebook\local\seb::get_modes((int) ($this->_customdata['sebmode'] ?? 0));
        $mform->addElement('select', 'sebmode', get_string('sebmode', 'mod_interactivebook'), $sebmodes);
        $mform->addHelpButton('sebmode', 'sebmode', 'mod_interactivebook');
        $mform->setDefault('sebmode', \mod_interactivebook\local\seb::MODE_NO);
        $mform->hideIf('sebmode', 'graded', 'eq', 0);
        $mform->addElement(
            'filemanager',
            'sebconfigfile',
            get_string('sebconfigfile', 'mod_interactivebook'),
            null,
            \mod_interactivebook\local\seb::file_options()
        );
        $mform->addHelpButton('sebconfigfile', 'sebconfigfile', 'mod_interactivebook');
        $mform->hideIf('sebconfigfile', 'graded', 'eq', 0);
        $mform->hideIf('sebconfigfile', 'sebmode', 'neq', \mod_interactivebook\local\seb::MODE_UPLOAD);
        $mform->addElement('textarea', 'sebbrowserkeys', get_string('sebbrowserkeys', 'mod_interactivebook'), [
            'rows' => 3,
            'cols' => 70,
        ]);
        $mform->setType('sebbrowserkeys', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('sebbrowserkeys', 'sebbrowserkeys', 'mod_interactivebook');
        $mform->hideIf('sebbrowserkeys', 'graded', 'eq', 0);
        $mform->hideIf('sebbrowserkeys', 'sebmode', 'eq', \mod_interactivebook\local\seb::MODE_NO);
        $mform->addElement('advcheckbox', 'sebdownloadlink', get_string('sebdownloadlink', 'mod_interactivebook'));
        $mform->addHelpButton('sebdownloadlink', 'sebdownloadlink', 'mod_interactivebook');
        $mform->setDefault('sebdownloadlink', 1);
        $mform->hideIf('sebdownloadlink', 'graded', 'eq', 0);
        $mform->hideIf('sebdownloadlink', 'sebmode', 'eq', \mod_interactivebook\local\seb::MODE_NO);

        $mform->addElement('static', 'restrictionspractice', '', get_string('extrarestrictions_practice', 'mod_interactivebook'));
        $mform->hideIf('restrictionspractice', 'graded', 'eq', 1);

        $mform->addElement('header', 'orderhdr', get_string('questionorder', 'mod_interactivebook'));
        $mform->addElement('advcheckbox', 'shufflequestions', get_string('shufflequestions', 'mod_interactivebook'));
        $mform->addHelpButton('shufflequestions', 'shufflequestions', 'mod_interactivebook');
        $mform->addElement('advcheckbox', 'shuffleanswers', get_string('shuffleanswers', 'mod_interactivebook'));
        $mform->addHelpButton('shuffleanswers', 'shuffleanswers', 'mod_interactivebook');
        $mform->setDefault('shuffleanswers', 1);

        // What learners see of their graded attempts, at four times as in the core Quiz.
        $mform->addElement('header', 'reviewhdr', get_string('reviewoptions', 'mod_interactivebook'));
        $mform->addElement('static', 'reviewintro', '', get_string('reviewoptions_desc', 'mod_interactivebook'));
        foreach (review_options::get_times() as $time) {
            $boxes = [];
            foreach (review_options::get_flags($time) as $flag => $string) {
                $boxes[] = $mform->createElement('advcheckbox', $flag, '', get_string($string, 'mod_interactivebook'));
            }
            $mform->addGroup($boxes, $time, get_string($time, 'mod_interactivebook'), '<br>');
            // The default is set on the group, so that a saved quiz's values replace it.
            $default = $time === review_options::DURING ? review_options::DURING_FLAGS : review_options::ALL;
            $mform->setDefault($time, review_options::to_form($default));
            $mform->addHelpButton($time, $time, 'mod_interactivebook');
            $mform->hideIf($time, 'graded', 'eq', 0);

            // Marks are out of the maximum marks, so they need those too.
            $mform->disabledIf($time . '[' . review_options::MARKS . ']', $time . '[' . review_options::MAXMARKS . ']');
            if ($time !== review_options::DURING) {
                // Without the attempt itself, there is nothing to show these on.
                $needattempt = [
                    review_options::CORRECTNESS,
                    review_options::SPECIFICFEEDBACK,
                    review_options::GENERALFEEDBACK,
                    review_options::RIGHTANSWER,
                ];
                foreach ($needattempt as $flag) {
                    $mform->disabledIf($time . '[' . $flag . ']', $time . '[' . review_options::ATTEMPT . ']');
                }
            }
        }
        // During the attempt, behaviours such as deferred feedback show nothing more than the questions.
        // Options that do not apply are hidden rather than disabled, so that they keep their values.
        $during = review_options::DURING;
        foreach (array_keys($behaviours) as $behaviour) {
            $usable = review_options::get_usable_during((string) $behaviour);
            foreach (array_keys(review_options::get_flags($during)) as $flag) {
                if (!($usable & $flag)) {
                    $mform->hideIf($during . '[' . $flag . ']', 'behaviour', 'eq', $behaviour);
                }
            }
        }
        // Without a close date, the quiz never closes.
        $mform->hideIf(review_options::AFTER_CLOSE, 'timeclose[enabled]', 'notchecked');

        // Overall feedback, by the learner's grade.
        $mform->addElement('header', 'feedbackhdr', get_string('overallfeedback', 'mod_interactivebook'));
        $mform->addElement('static', 'feedbackintro', '', get_string('overallfeedback_desc', 'mod_interactivebook'));
        $elements = [
            $mform->createElement('text', 'feedbackboundary', get_string('feedbackboundary', 'mod_interactivebook'), ['size' => 5]),
            $mform->createElement('editor', 'feedbacktext', get_string('feedback'), ['rows' => 3], [
                'maxfiles' => 0,
                'noclean' => false,
                'context' => $this->_customdata['context'] ?? null,
            ]),
        ];
        $this->repeat_elements(
            $elements,
            max(feedback::DEFAULT_COUNT, (int) ($this->_customdata['feedbackcount'] ?? 0)),
            [
                'feedbackboundary' => ['type' => PARAM_RAW_TRIMMED],
                'feedbacktext' => ['type' => PARAM_RAW],
            ],
            'feedbackrepeats',
            'feedbackadd',
            2,
            get_string('addmorefeedback', 'mod_interactivebook'),
            true
        );

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Returns the overall feedback entries from submitted data, for feedback::save().
     *
     * @param \stdClass $data Data from get_data().
     * @return array Entries with mingrade, feedback and feedbackformat.
     */
    public static function get_feedback_entries(\stdClass $data): array {
        $entries = [];
        foreach ($data->feedbacktext ?? [] as $i => $editor) {
            $entries[] = [
                'mingrade' => unformat_float($data->feedbackboundary[$i] ?? '') ?: 0,
                'feedback' => $editor['text'] ?? '',
                'feedbackformat' => $editor['format'] ?? FORMAT_HTML,
            ];
        }
        return $entries;
    }

    /**
     * Returns the form data of a quiz's overall feedback.
     *
     * @param \stdClass[] $entries Feedback records, from feedback::get_all().
     * @return array feedbacktext and feedbackboundary, to merge into the form data.
     */
    public static function prepare_feedback(array $entries): array {
        $data = ['feedbacktext' => [], 'feedbackboundary' => []];
        foreach (array_values($entries) as $i => $entry) {
            $data['feedbacktext'][$i] = ['text' => $entry->feedback, 'format' => $entry->feedbackformat];
            $data['feedbackboundary'][$i] = format_float((float) $entry->mingrade, -1);
        }
        return $data;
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
        $gradepass = $data['gradepass'] ?? 0;
        if (!empty($data['graded']) && isset($data['grade']) && ($gradepass < 0 || $gradepass > $data['grade'])) {
            $errors['gradepass'] = get_string('errorgradepass', 'mod_interactivebook');
        }
        $boundaries = [];
        foreach ($data['feedbacktext'] ?? [] as $i => $editor) {
            $raw = trim((string) ($data['feedbackboundary'][$i] ?? ''));
            if (trim(strip_tags($editor['text'] ?? '', '<img><video><audio>')) === '') {
                continue;
            }
            $value = $raw === '' ? 0 : unformat_float($raw, true);
            if ($value === false || $value === null || $value < 0 || $value > 100) {
                $errors['feedbackboundary[' . $i . ']'] = get_string('errorfeedbackboundary', 'mod_interactivebook');
            } else if (isset($boundaries[(string) $value])) {
                $errors['feedbackboundary[' . $i . ']'] = get_string('errorfeedbackduplicate', 'mod_interactivebook');
            }
            $boundaries[(string) $value] = true;
        }
        if (\core_text::strlen((string) ($data['password'] ?? '')) > \mod_interactivebook\local\quiz_password::MAXLENGTH) {
            $errors['password'] = get_string('errorpasswordlength', 'mod_interactivebook');
        }
        $errors += $this->validate_seb($data);
        if (!empty($data['timelimit']) && $data['timelimit'] < 0) {
            $errors['timelimit'] = get_string('errortimelimit', 'mod_interactivebook');
        }
        return $errors;
    }

    /**
     * Checks the Safe Exam Browser settings of a graded quiz.
     *
     * @param array $data Submitted data.
     * @return array Errors keyed by field name.
     */
    protected function validate_seb(array $data): array {
        global $USER;
        $seb = \mod_interactivebook\local\seb::class;
        $mode = (int) ($data['sebmode'] ?? $seb::MODE_NO);
        if (empty($data['graded']) || $mode === $seb::MODE_NO) {
            return [];
        }
        $errors = [];
        if (empty($data['standalone'])) {
            $errors['sebmode'] = get_string('errorsebstandalone', 'mod_interactivebook');
        }
        try {
            $seb::parse_browser_keys((string) ($data['sebbrowserkeys'] ?? ''));
        } catch (\moodle_exception $e) {
            $errors['sebbrowserkeys'] = $e->getMessage();
        }
        if ($mode === $seb::MODE_UPLOAD) {
            $files = get_file_storage()->get_area_files(
                \context_user::instance($USER->id)->id,
                'user',
                'draft',
                (int) ($data['sebconfigfile'] ?? 0),
                'id',
                false
            );
            if (!$files) {
                $errors['sebconfigfile'] = get_string('errorsebconfigmissing', 'mod_interactivebook');
            } else {
                try {
                    $seb::generate_config_key(reset($files)->get_content());
                } catch (\moodle_exception $e) {
                    $errors['sebconfigfile'] = $e->getMessage();
                }
            }
        }
        return $errors;
    }
}
