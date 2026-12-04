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
class restore_interactivebook_activity_structure_step extends restore_questions_activity_structure_step {
    /** @var stdClass|null The attempt being restored, waiting for its question usage. */
    protected $currentattempt = null;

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
            new restore_path_element('interactivebook_quiz', '/activity/interactivebook/chapters/chapter/items/item/quiz'),
            new restore_path_element(
                'interactivebook_override',
                '/activity/interactivebook/chapters/chapter/items/item/quiz/overrides/override'
            ),
            new restore_path_element(
                'interactivebook_feedback',
                '/activity/interactivebook/chapters/chapter/items/item/quiz/overallfeedbacks/overallfeedback'
            ),
        ];
        $slot = new restore_path_element(
            'interactivebook_slot',
            '/activity/interactivebook/chapters/chapter/items/item/quiz/slots/slot'
        );
        $paths[] = $slot;
        $this->add_question_references($slot, $paths);
        $this->add_question_set_references($slot, $paths);

        if ($this->get_setting_value('userinfo')) {
            $attempt = new restore_path_element(
                'interactivebook_attempt',
                '/activity/interactivebook/chapters/chapter/items/item/quiz/attempts/attempt'
            );
            $paths[] = $attempt;
            $this->add_question_usages($attempt, $paths);
        }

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
     * Inserts one restored quiz.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_quiz($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->itemid = $this->get_new_parentid('interactivebook_item');
        // Dates move with the course start date when a course is restored as a new one.
        $data->timeopen = $this->apply_date_offset($data->timeopen ?? 0);
        $data->timeclose = $this->apply_date_offset($data->timeclose ?? 0);
        if (!isset($data->reviewduring)) {
            // A backup from before version 0.16.0, which always showed maximum marks and everything
            // during an attempt, and the same immediately after submitting as later.
            foreach (['reviewafter', 'reviewclosed'] as $field) {
                if (isset($data->$field)) {
                    $data->$field = (int) $data->$field | \mod_interactivebook\local\review_options::MAXMARKS;
                }
            }
            $data->reviewduring = \mod_interactivebook\local\review_options::DURING_FLAGS;
            $data->reviewimmediately = $data->reviewafter ?? \mod_interactivebook\local\review_options::ALL;
        }

        // A backup from before version 0.17.0 has no password.
        $data->password = (string) ($data->password ?? '');
        // Nor Safe Exam Browser, from before 0.18.0.
        $data->sebmode = (int) ($data->sebmode ?? 0);
        $data->sebconfigkey = (string) ($data->sebconfigkey ?? '');
        $data->sebdownloadlink = (int) ($data->sebdownloadlink ?? 1);

        $newid = $DB->insert_record('interactivebook_quizzes', $data);
        // True: the quiz's Safe Exam Browser configuration file is restored in after_execute().
        $this->set_mapping('interactivebook_quiz', $oldid, $newid, true);
    }

    /**
     * Inserts one restored override, if its user or group was restored too.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_override($data) {
        global $DB;

        $data = (object) $data;
        $data->quizid = $this->get_new_parentid('interactivebook_quiz');
        if (!empty($data->userid)) {
            $data->userid = $this->get_mappingid('user', $data->userid, 0);
            if (!$data->userid) {
                return;
            }
        }
        if (!empty($data->groupid)) {
            $data->groupid = $this->get_mappingid('group', $data->groupid, 0);
            if (!$data->groupid) {
                return;
            }
        }
        foreach (['timeopen', 'timeclose'] as $field) {
            if (!empty($data->$field)) {
                $data->$field = $this->apply_date_offset($data->$field);
            }
        }
        $DB->insert_record('interactivebook_overrides', $data);
    }

    /**
     * Inserts one restored overall feedback of a quiz.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_feedback($data) {
        global $DB;

        $data = (object) $data;
        $data->quizid = $this->get_new_parentid('interactivebook_quiz');
        $DB->insert_record('interactivebook_feedback', $data);
    }

    /**
     * Inserts one restored quiz slot.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_slot($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->quizid = $this->get_new_parentid('interactivebook_quiz');

        $newid = $DB->insert_record('interactivebook_slots', $data);
        $this->set_mapping('interactivebook_slot', $oldid, $newid);
    }

    /**
     * Inserts a slot's question reference, pointing at the restored question if it was in the backup.
     *
     * Core's version assumes the parent is a core Quiz slot, so this one names the book's slot.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    public function process_question_reference($data) {
        global $DB;

        $data = (object) $data;
        $data->usingcontextid = $this->get_mappingid('context', $data->usingcontextid);
        $data->itemid = $this->get_new_parentid('interactivebook_slot');
        if ($entry = $this->get_mappingid('question_bank_entry', $data->questionbankentryid)) {
            $data->questionbankentryid = $entry;
        }
        $DB->insert_record('question_references', $data);
    }

    /**
     * Inserts a random slot's question set reference, pointing at the restored bank if it was in the backup.
     *
     * Core's version assumes the parent is a core Quiz slot, so this one names the book's slot.
     * Otherwise it does the same: it maps the bank's context and lets each question bank filter
     * map its part of the filter condition, such as the category.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    public function process_question_set_reference($data) {
        global $DB;

        $data = (object) $data;
        $data->usingcontextid = $this->get_mappingid('context', $data->usingcontextid);
        $data->itemid = $this->get_new_parentid('interactivebook_slot');

        $originalbankinbackup = (bool) restore_dbops::get_backup_ids_record(
            $this->get_restoreid(),
            'questionbank',
            $data->questionscontextid
        );
        if ($context = $this->get_mappingid('context', $data->questionscontextid)) {
            $data->questionscontextid = $context;
        }

        $filtercondition = json_decode($data->filtercondition, true) ?: [];
        if (!isset($filtercondition['filter'])) {
            $filtercondition = \core_question\question_reference_manager::convert_legacy_set_reference_filter_condition(
                $filtercondition,
                false
            );
        }
        foreach (\core\component::get_plugin_list_with_class('qbank', 'plugin_feature') as $featureclass) {
            foreach ((new $featureclass())->get_question_filters() as $filter) {
                $filtercondition = $filter->restore_filtercondition($filtercondition, $data, $this, $originalbankinbackup);
            }
        }
        $data->filtercondition = json_encode($filtercondition);

        $DB->insert_record('question_set_references', $data);
    }

    /**
     * Reads one learner's quiz attempt. Attempts of users not in the restore are skipped.
     *
     * @param array $data The data from the backup file.
     * @return void
     */
    protected function process_interactivebook_attempt($data) {
        $data = (object) $data;
        $data->quizid = $this->get_new_parentid('interactivebook_quiz');
        $data->userid = $this->get_mappingid('user', $data->userid, 0);
        $data->timedue = $this->apply_date_offset($data->timedue ?? 0);
        // The attempt is saved in inform_new_usage_id(), once its question usage is restored.
        $this->currentattempt = $data->userid ? $data : null;
    }

    /**
     * Saves the attempt being restored, now that its question usage has its new id.
     *
     * @param int $newusageid The new usage id.
     * @return void
     */
    protected function inform_new_usage_id($newusageid) {
        global $DB;

        $data = $this->currentattempt;
        if ($data === null) {
            return;
        }
        $oldid = $data->id;
        unset($data->id);
        $data->uniqueid = $newusageid;
        $newid = $DB->insert_record('interactivebook_attempts', $data);
        // Restored logs of reviewing and marking attempts refer to the attempt.
        $this->set_mapping('interactivebook_attempt', $oldid, $newid);
        $this->currentattempt = null;
    }

    /**
     * Restores the files in the description and in content items.
     *
     * @return void
     */
    protected function after_execute() {
        $this->add_related_files('mod_interactivebook', 'intro', null);
        $this->add_related_files('mod_interactivebook', 'item', 'interactivebook_item');
        $this->add_related_files('mod_interactivebook', 'sebconfigfile', 'interactivebook_quiz');
    }
}
