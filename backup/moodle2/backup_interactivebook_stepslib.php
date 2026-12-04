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
 * Backup structure step for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @category   backup
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines the structure of interactivebook.xml in a backup.
 */
class backup_interactivebook_activity_structure_step extends backup_questions_activity_structure_step {
    /**
     * Builds the backup tree.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $book = new backup_nested_element('interactivebook', ['id'], [
            'name', 'intro', 'introformat', 'timecreated', 'timemodified',
        ]);

        $chapters = new backup_nested_element('chapters');
        $chapter = new backup_nested_element('chapter', ['id'], [
            'sortorder', 'subchapter', 'title', 'hidden', 'timecreated', 'timemodified',
        ]);

        $items = new backup_nested_element('items');
        $item = new backup_nested_element('item', ['id'], [
            'sortorder', 'type', 'content', 'contentformat', 'linkcmid', 'timecreated', 'timemodified',
        ]);

        $quiz = new backup_nested_element('quiz', ['id'], [
            'name', 'graded', 'behaviour', 'grade', 'maxattempts', 'grademethod', 'itemnumber', 'standalone',
            'timeopen', 'timeclose', 'timelimit', 'shufflequestions', 'shuffleanswers', 'reviewafter', 'reviewclosed',
            'reviewduring', 'reviewimmediately', 'password', 'sebmode', 'sebconfigkey', 'sebbrowserkeys', 'sebdownloadlink',
            'timecreated', 'timemodified',
        ]);
        $feedbacks = new backup_nested_element('overallfeedbacks');
        $feedback = new backup_nested_element('overallfeedback', ['id'], ['mingrade', 'feedback', 'feedbackformat']);
        $overrides = new backup_nested_element('overrides');
        $override = new backup_nested_element('override', ['id'], [
            'userid', 'groupid', 'timeopen', 'timeclose', 'timelimit', 'maxattempts', 'password',
        ]);
        $slots = new backup_nested_element('slots');
        $slot = new backup_nested_element('slot', ['id'], ['slot', 'maxmark']);
        $attempts = new backup_nested_element('attempts');
        $attempt = new backup_nested_element('attempt', ['id'], [
            'userid', 'attempt', 'uniqueid', 'state', 'timestart', 'timemodified', 'timefinish', 'graded', 'fraction',
            'timedue',
        ]);

        $book->add_child($chapters);
        $chapters->add_child($chapter);
        $chapter->add_child($items);
        $items->add_child($item);
        $item->add_child($quiz);
        $quiz->add_child($feedbacks);
        $feedbacks->add_child($feedback);
        $quiz->add_child($overrides);
        $overrides->add_child($override);
        $quiz->add_child($slots);
        $slots->add_child($slot);
        // Each slot's question_references row, as the core Quiz does.
        $this->add_question_references($slot, 'mod_interactivebook', 'slot');
        // A random slot's question_set_references row, and the questions it can pick from.
        $this->add_question_set_references($slot, 'mod_interactivebook', 'slot');
        $this->annotate_set_reference_bank_entries(
            $this->task->get_contextid(),
            'mod_interactivebook',
            'slot',
            $this->task->get_backupid()
        );
        $quiz->add_child($attempts);
        $attempts->add_child($attempt);
        // Each attempt's question usage, with the learner's answers.
        $this->add_question_usages($attempt, 'uniqueid');

        $book->set_source_table('interactivebook', ['id' => backup::VAR_ACTIVITYID]);
        $chapter->set_source_table('interactivebook_chapters', ['bookid' => backup::VAR_PARENTID], 'sortorder ASC');
        $item->set_source_table('interactivebook_items', ['chapterid' => backup::VAR_PARENTID], 'sortorder ASC');
        $quiz->set_source_table('interactivebook_quizzes', ['itemid' => backup::VAR_PARENTID]);
        $feedback->set_source_table('interactivebook_feedback', ['quizid' => backup::VAR_PARENTID], 'id ASC');
        $slot->set_source_table('interactivebook_slots', ['quizid' => backup::VAR_PARENTID], 'slot ASC');
        if ($this->get_setting_value('userinfo')) {
            $attempt->set_source_table('interactivebook_attempts', ['quizid' => backup::VAR_PARENTID], 'id ASC');
            $override->set_source_table('interactivebook_overrides', ['quizid' => backup::VAR_PARENTID], 'id ASC');
        } else {
            // Without user data, only group overrides are kept, as in the core Quiz.
            $override->set_source_sql(
                'SELECT * FROM {interactivebook_overrides} WHERE quizid = ? AND groupid IS NOT NULL ORDER BY id',
                [backup::VAR_PARENTID]
            );
        }

        $attempt->annotate_ids('user', 'userid');
        $override->annotate_ids('user', 'userid');
        $override->annotate_ids('group', 'groupid');

        $book->annotate_files('mod_interactivebook', 'intro', null);
        $item->annotate_files('mod_interactivebook', 'item', 'id');
        $quiz->annotate_files('mod_interactivebook', 'sebconfigfile', 'id');

        return $this->prepare_activity_structure($book);
    }
}
