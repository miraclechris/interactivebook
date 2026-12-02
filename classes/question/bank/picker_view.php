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

namespace mod_interactivebook\question\bank;

use core_question\local\bank\column_base;
use core_question\local\bank\column_manager_base;

/**
 * The question bank, shown on a book quiz's questions page so a teacher can pick questions.
 *
 * It lists one bank at a time, with the core filters. Questions are added with the + icon or
 * by ticking several and pressing "Add selected questions". Both post back to questions.php,
 * which checks capabilities and adds them.
 *
 * When the filters reload the list, core rebuilds this view from the fragment
 * core_question_output_fragment_question_data with the same extraparams, so the view gets the
 * quiz item id from there and not from the page.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class picker_view extends \core_question\local\bank\view {
    /** @var int Questions per page. */
    public const DEFAULT_PAGE_SIZE = 20;

    /** @var string The component using the view. */
    public $component = 'mod_interactivebook';

    /** @var int The quiz item the questions are added to. */
    protected int $itemid;

    /**
     * Constructor.
     *
     * @param \core_question\local\bank\question_edit_contexts $contexts Contexts of the bank shown.
     * @param \moodle_url $pageurl The page URL. Replaced by the questions page URL.
     * @param \stdClass $course The course.
     * @param \stdClass $cm The bank's course module.
     * @param array $params Page variables: cat, qpage, qperpage, filter and so on.
     * @param array $extraparams Must include itemid, the quiz item.
     */
    public function __construct($contexts, $pageurl, $course, $cm, $params, $extraparams) {
        $this->itemid = (int) clean_param($extraparams['itemid'] ?? 0, PARAM_INT);
        if (!$this->itemid) {
            throw new \coding_exception('The question picker needs the quiz item id in extraparams');
        }
        $this->pagesize = self::DEFAULT_PAGE_SIZE;
        // The list's form, sort links and paging always go back to the questions page.
        $pageurl = new \moodle_url('/mod/interactivebook/questions.php', [
            'itemid' => $this->itemid,
            'bankcmid' => $cm->id,
        ]);
        parent::__construct($contexts, $pageurl, $course, $cm, $params, $extraparams);
    }

    /**
     * Uses the base column manager, without per-user column settings.
     *
     * @return void
     */
    protected function init_column_manager(): void {
        $this->columnmanager = new column_manager_base();
    }

    /**
     * Shows no plugin controls, such as "Create a new question".
     *
     * @param \core\context $context The category context.
     * @param int $categoryid The category id.
     * @return string
     */
    protected function get_plugin_controls(\core\context $context, int $categoryid): string {
        return '';
    }

    /**
     * Returns the columns: add, select, type and name.
     *
     * @return column_base[]
     */
    protected function get_question_bank_plugins(): array {
        $columns = [];
        $wanted = [
            add_action_column::class . column_base::ID_SEPARATOR . 'add_action_column',
            'core_question\local\bank\checkbox_column' . column_base::ID_SEPARATOR . 'checkbox_column',
            'qbank_viewquestiontype\question_type_column' . column_base::ID_SEPARATOR . 'question_type_column',
            'qbank_viewquestionname\question_name_idnumber_tags_column' . column_base::ID_SEPARATOR .
                'question_name_idnumber_tags_column',
        ];
        foreach ($wanted as $columnid) {
            [$class, $name] = explode(column_base::ID_SEPARATOR, $columnid, 2);
            if (class_exists($class)) {
                $columns[$columnid] = $class::from_column_name($this, $name);
            }
        }
        return $columns;
    }

    /**
     * The column that holds the question name.
     *
     * @return string
     */
    protected function heading_column(): string {
        return 'qbank_viewquestionname\question_name_idnumber_tags_column';
    }

    /**
     * Sorts by type, then name.
     *
     * @return array
     */
    protected function default_sort(): array {
        return [
            'qbank_viewquestiontype__question_type_column' => SORT_ASC,
            'qbank_viewquestionname__question_name_idnumber_tags_column-name' => SORT_ASC,
        ];
    }

    /**
     * Returns the URL that adds one question to the quiz.
     *
     * @param int $questionid The question id.
     * @return \moodle_url
     */
    public function add_question_url(int $questionid): \moodle_url {
        return new \moodle_url('/mod/interactivebook/questions.php', [
            'itemid' => $this->itemid,
            'bankcmid' => $this->cm->id,
            'add' => $questionid,
            'sesskey' => sesskey(),
        ]);
    }

    /**
     * Shows the "Add selected questions" button instead of the bulk actions.
     *
     * @param \context $catcontext The category context.
     * @return void
     */
    protected function display_bottom_controls(\context $catcontext): void {
        if (!has_capability('moodle/question:useall', $catcontext) && !has_capability('moodle/question:usemine', $catcontext)) {
            return;
        }
        echo \html_writer::start_div('pt-2');
        echo \html_writer::empty_tag('input', [
            'type' => 'submit',
            'name' => 'addselected',
            'class' => 'btn btn-primary',
            'value' => get_string('addselectedquestions', 'mod_interactivebook'),
            'data-action' => 'toggle',
            'data-togglegroup' => 'qbank',
            'data-toggle' => 'action',
            'disabled' => true,
        ]);
        echo \html_writer::end_div();
    }

    /**
     * Shows no "Create a new question" form.
     *
     * @param false|mixed|\stdClass $category The category.
     * @param bool $canadd Whether the user can add questions.
     * @return void
     */
    protected function create_new_question_form($category, $canadd): void {
    }

    /**
     * Shows no bank header: the questions page has its own.
     *
     * @return void
     */
    protected function display_question_bank_header(): void {
    }

    /**
     * Shows the filters and the question list.
     *
     * @return void
     */
    public function display(): void {
        echo \html_writer::start_div('questionbankwindow boxwidthwide boxaligncenter', [
            'data-component' => 'core_question',
            'data-callback' => 'display_question_bank',
            'data-contextid' => $this->contexts->lowest()->id,
        ]);
        $this->wanted_filters();
        $this->display_question_list();
        echo \html_writer::end_div();
    }
}
