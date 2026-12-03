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
 * Lists the questions in a book's quiz and picks more from a question bank.
 *
 * The page deliberately has no "cmid" parameter: core's question bank filters rewrite the
 * browser URL when they see one, which would lose the quiz item.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/question/editlib.php');

use core_question\local\bank\question_bank_helper;
use core_question\local\bank\question_edit_contexts;
use mod_interactivebook\local\chapters;
use mod_interactivebook\local\items;
use mod_interactivebook\local\quizzes;
use mod_interactivebook\question\bank\picker_view;

$itemid = required_param('itemid', PARAM_INT);       // The quiz item.
$bankcmid = optional_param('bankcmid', 0, PARAM_INT); // The bank to pick from.
$add = optional_param('add', 0, PARAM_INT);           // A question to add.
$addnew = optional_param('addnewquestion', 0, PARAM_INT); // A question just created from this page, to add.
$action = optional_param('action', '', PARAM_ALPHA);  // One of moveup, movedown or remove.
$slotid = optional_param('slotid', 0, PARAM_INT);     // The slot the action applies to.

$item = $DB->get_record(items::TABLE, ['id' => $itemid, 'type' => items::TYPE_QUIZ], '*', MUST_EXIST);
$chapter = $DB->get_record(chapters::TABLE, ['id' => $item->chapterid], '*', MUST_EXIST);
$book = $DB->get_record('interactivebook', ['id' => $chapter->bookid], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($book->id, 'interactivebook');

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:edit', $context);

$manager = new quizzes($book, $context);
$quiz = $manager->get_for_item($item->id);

// The banks a teacher can pick from: this book's own, then the shared banks in the course.
$banks = [$cm->id => get_string('thisbookbank', 'mod_interactivebook')];
$shared = question_bank_helper::get_activity_instances_with_shareable_questions(
    [$course->id],
    [],
    ['moodle/question:useall', 'moodle/question:usemine']
);
foreach ($shared as $bank) {
    // Moodle 5.2 returns formatted_bank objects; 5.0 and 5.1 return plain records.
    if ($bank instanceof \core_question\local\bank\formatted_bank) {
        $bank = $bank->get_formatted();
    }
    $banks[$bank->modid] = $bank->name;
}
if (!isset($banks[$bankcmid])) {
    // Default to the first shared bank: that is where most teachers keep their questions.
    $bankcmid = count($banks) > 1 ? array_keys($banks)[1] : $cm->id;
}

$pageurl = new moodle_url('/mod/interactivebook/questions.php', ['itemid' => $item->id, 'bankcmid' => $bankcmid]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($quiz->name) . ' | ' . format_string($book->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

// Changes to the question list.
$added = 0;
if ($add || $addnew) {
    require_sesskey();
    $added = $manager->add_question($quiz->id, $add ?: $addnew) ? 1 : 0;
    if (!$added) {
        redirect(
            $pageurl,
            get_string('questionalreadyinquiz', 'mod_interactivebook'),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    }
} else if (optional_param('addselected', '', PARAM_RAW) !== '' && data_submitted()) {
    require_sesskey();
    foreach ((array) data_submitted() as $key => $value) {
        if (preg_match('/^q(\d+)$/', $key, $matches)) {
            if ($manager->add_question($quiz->id, (int) $matches[1])) {
                $added++;
            }
        }
    }
} else if (optional_param('addrandom', '', PARAM_RAW) !== '' && data_submitted()) {
    require_sesskey();
    // The category comes as "categoryid,contextid", as in core's category menus.
    $randomcategory = (int) explode(',', optional_param('randomcategory', '', PARAM_SEQUENCE))[0];
    $added = $manager->add_random_questions(
        $quiz->id,
        $randomcategory,
        optional_param('randomsubcategories', 0, PARAM_BOOL),
        optional_param('randomcount', 1, PARAM_INT)
    );
} else if ($action && $slotid) {
    require_sesskey();
    if ($action === 'remove') {
        $manager->remove_slot($quiz->id, $slotid);
    } else if ($action === 'moveup' || $action === 'movedown') {
        $manager->move_slot($quiz->id, $slotid, $action === 'moveup');
    }
    redirect($pageurl);
}
if ($added) {
    $message = get_string('questionsadded', 'mod_interactivebook', $added);
    redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

// The questions already in the quiz.
$questions = [];
$slots = $manager->get_slots($quiz->id);
$count = count($slots);
foreach ($slots as $slot) {
    $slotaction = fn(string $name) => (new moodle_url($pageurl, [
        'action' => $name,
        'slotid' => $slot->id,
        'sesskey' => sesskey(),
    ]))->out(false);
    $preview = $manager->get_preview_url($slot);
    if ($slot->random) {
        $name = $manager->describe_random_slot($slot);
        $type = get_string('randomquestion', 'mod_interactivebook');
    } else if ($slot->questionid) {
        $name = format_string($slot->name, true, ['context' => $context, 'escape' => false]);
        $type = question_bank::get_qtype_name($slot->qtype);
    } else {
        $name = get_string('questionmissing', 'mod_interactivebook');
        $type = '';
    }
    $questions[] = [
        'number' => $slot->slot,
        'name' => $name,
        'missing' => !quizzes::is_usable($slot),
        'type' => $type,
        'maxmark' => format_float($slot->maxmark, -1),
        'previewurl' => $preview ? $preview->out(false) : null,
        'moveupurl' => $slot->slot > 1 ? $slotaction('moveup') : null,
        'movedownurl' => $slot->slot < $count ? $slotaction('movedown') : null,
        'removeurl' => $slotaction('remove'),
    ];
}

// The bank to pick from.
$bankcm = get_coursemodule_from_id('', $bankcmid, 0, false, MUST_EXIST);
$bankcontext = context_module::instance($bankcm->id);
$contexts = new question_edit_contexts($bankcontext);
$canpick = $contexts->have_one_cap(['moodle/question:useall', 'moodle/question:usemine']);

$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]);
$PAGE->navbar->add(format_string($chapter->title), $returnurl);
$PAGE->navbar->add(format_string($quiz->name));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_interactivebook/quiz_questions', [
    'name' => format_string($quiz->name, true, ['context' => $context, 'escape' => false]),
    'returnurl' => $returnurl->out(false),
    'questions' => $questions,
    'hasquestions' => !empty($questions),
]);

echo $OUTPUT->heading(get_string('addquestions', 'mod_interactivebook'), 3);
$select = new single_select(
    new moodle_url('/mod/interactivebook/questions.php', ['itemid' => $item->id]),
    'bankcmid',
    $banks,
    $bankcmid,
    null
);
$select->set_label(get_string('questionbank', 'mod_interactivebook'));
echo $OUTPUT->render($select);

if ($canpick) {
    $category = question_get_default_category($bankcontext->id, true);

    // Core's "Create a new question" button. Once saved, the question form returns here with
    // the new question's id in addnewquestion, and it is added to the quiz.
    if (\core\plugininfo\qbank::is_plugin_enabled('qbank_editquestion') && has_capability('moodle/question:add', $bankcontext)) {
        echo $OUTPUT->render(new \qbank_editquestion\output\add_new_question($category->id, [
            'cmid' => $bankcm->id,
            'returnurl' => $pageurl->out_as_local_url(false),
            'appendqnumstring' => 'addnewquestion',
        ], true));
    }

    // The same page variables core's question_build_edit_resources() sets up. The list always
    // opens on the bank's default category; the filters change it without reloading the page.
    $pagevars = [
        'cat' => $category->id . ',' . $bankcontext->id,
        'qpage' => optional_param('qpage', 0, PARAM_INT),
        'qperpage' => picker_view::DEFAULT_PAGE_SIZE,
        'cpage' => 1,
        'tabname' => 'editq',
        'sortdata' => [],
        'jointype' => \core\output\datafilter::JOINTYPE_ALL,
    ];
    // Leave out the "include subcategories" option so the filter reads the teacher's saved
    // preference. Passing core's default sends an empty value back, which core then rejects.
    $pagevars['filter'] = \core_question\local\bank\filter_condition_manager::get_default_filter($pagevars['cat']);
    unset($pagevars['filter']['category']['filteroptions']);
    $view = new picker_view($contexts, $pageurl, $course, $bankcm, $pagevars, ['itemid' => $item->id]);
    $view->display();

    // Random questions: any question from a category, picked when each attempt starts. As in the
    // core Quiz, this needs permission to use every question in the bank.
    if (has_capability('moodle/question:useall', $bankcontext)) {
        $categories = [];
        foreach (\qbank_managecategories\helper::question_category_options([$bankcontext]) as $group) {
            $categories += $group;
        }
        echo $OUTPUT->render_from_template('mod_interactivebook/add_random', [
            'actionurl' => $pageurl->out(false),
            'sesskey' => sesskey(),
            'categories' => array_map(
                fn($value, $label) => ['value' => $value, 'label' => $label, 'selected' => $value === $pagevars['cat']],
                array_keys($categories),
                array_values($categories)
            ),
            'counts' => array_map(fn($n) => ['value' => $n], range(1, 20)),
        ]);
    }
} else {
    echo $OUTPUT->notification(get_string('nobankaccess', 'mod_interactivebook'), 'info', false);
}

echo $OUTPUT->footer();
