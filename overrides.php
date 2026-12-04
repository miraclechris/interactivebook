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
 * Lets a teacher give learners or groups different dates, a different time limit or more
 * attempts at one quiz.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_interactivebook\form\override_form;
use mod_interactivebook\local\overrides;
use mod_interactivebook\local\quizzes;
use mod_interactivebook\local\report;

$id = required_param('id', PARAM_INT);                     // Course module id.
$quizid = required_param('quizid', PARAM_INT);             // The quiz.
$action = optional_param('action', '', PARAM_ALPHA);       // One of add, edit or delete.
$type = optional_param('type', 'user', PARAM_ALPHA);       // When adding: user or group.
$overrideid = optional_param('overrideid', 0, PARAM_INT);  // The override to edit or delete.

[$course, $cm] = get_course_and_cm_from_cmid($id, 'interactivebook');
$book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/interactivebook:manageoverrides', $context);

$quiz = (new quizzes($book, $context))->get($quizid);
$manager = new overrides($book, $context);
$report = new report($book, $context, $cm);
if (!in_array($type, ['user', 'group'], true)) {
    $type = 'user';
}

// The groups and learners this teacher may give overrides to. In separate groups mode, a teacher
// who cannot access all groups has only their own groups and the learners in them.
$accessall = groups_get_activity_groupmode($cm) != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context);
$groups = [];
foreach (groups_get_all_groups($course->id, $accessall ? 0 : $USER->id, $cm->groupingid) as $group) {
    // Plain text, escaped where it is shown.
    $groups[$group->id] = format_string($group->name, true, ['context' => $context, 'escape' => false]);
}
$learners = [];
$fields = 'u.id, ' . \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
foreach (get_enrolled_users($context, 'mod/interactivebook:attempt', 0, $fields, 'u.lastname, u.firstname', 0, 0, true) as $user) {
    if ($report->can_see_user((int) $user->id)) {
        $learners[$user->id] = fullname($user);
    }
}
$canmanage = function (stdClass $override) use ($groups, $learners): bool {
    return $override->groupid ? isset($groups[$override->groupid]) : isset($learners[$override->userid]);
};

$listurl = new moodle_url('/mod/interactivebook/overrides.php', ['id' => $cm->id, 'quizid' => $quiz->id]);
$PAGE->set_url($listurl);
$PAGE->set_title(get_string('overrides', 'mod_interactivebook') . ' | ' . format_string($quiz->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->navbar->add(format_string($quiz->name));
$PAGE->navbar->add(get_string('overrides', 'mod_interactivebook'), $listurl);

if ($action === 'delete' && $overrideid) {
    $override = $manager->get($quiz->id, $overrideid);
    if (!$canmanage($override)) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('overrides', 'mod_interactivebook'));
    }
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $manager->delete($quiz->id, $override->id);
        redirect($listurl, get_string('overridedeleted', 'mod_interactivebook'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $target = s($override->groupid ? $groups[$override->groupid] : $learners[$override->userid]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('overridedeleteconfirm', 'mod_interactivebook', $target),
        new moodle_url($listurl, ['action' => 'delete', 'overrideid' => $override->id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $listurl
    );
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'add' || ($action === 'edit' && $overrideid)) {
    $override = $action === 'edit' ? $manager->get($quiz->id, $overrideid) : null;
    if ($override) {
        if (!$canmanage($override)) {
            throw new moodle_exception('nopermissions', 'error', '', get_string('overrides', 'mod_interactivebook'));
        }
        $type = $override->groupid ? 'group' : 'user';
    }
    $targets = $type === 'group' ? $groups : $learners;
    $formurl = new moodle_url($listurl, ['action' => $action, 'type' => $type, 'overrideid' => $overrideid]);
    $form = new override_form($formurl, [
        'type' => $type,
        'quiz' => $quiz,
        'targets' => $targets,
        'fixedtarget' => $override ? s($override->groupid ? $groups[$override->groupid] : $learners[$override->userid]) : null,
    ]);
    $data = ['id' => $cm->id, 'quizid' => $quiz->id, 'overrideid' => $overrideid];
    if ($override) {
        $data += override_form::prepare($override);
    }
    $form->set_data($data);

    if ($form->is_cancelled()) {
        redirect($listurl);
    } else if ($formdata = $form->get_data()) {
        $save = (object) override_form::get_values($formdata);
        if (!$override) {
            $target = (int) ($formdata->{$type === 'group' ? 'groupid' : 'userid'} ?? 0);
            if (!isset($targets[$target])) {
                throw new moodle_exception('nopermissions', 'error', '', get_string('overrides', 'mod_interactivebook'));
            }
            $save->{$type === 'group' ? 'groupid' : 'userid'} = $target;
        }
        try {
            $manager->save($quiz->id, $save, $override ? (int) $override->id : 0);
            redirect($listurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
        } catch (moodle_exception $e) {
            if ($e->errorcode !== 'overrideexists') {
                throw $e;
            }
            \core\notification::error(get_string('overrideexists', 'mod_interactivebook'));
        }
    }

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string(
        $override ? 'overrideedit' : ($type === 'group' ? 'addgroupoverride' : 'adduseroverride'),
        'mod_interactivebook'
    ));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

// The list of overrides.
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('overridesfor', 'mod_interactivebook', format_string($quiz->name)));
echo html_writer::tag('p', get_string('overrides_desc', 'mod_interactivebook'), ['class' => 'text-muted']);

$list = array_filter($manager->get_all($quiz->id), $canmanage);
if (!$list) {
    echo $OUTPUT->notification(get_string('nooverrides', 'mod_interactivebook'), 'info', false);
} else {
    $keep = html_writer::span(get_string('overridekeep', 'mod_interactivebook'), 'text-muted');
    $table = new html_table();
    $table->attributes['class'] = 'generaltable mod_interactivebook-overrides';
    $table->head = [
        get_string('overridetarget', 'mod_interactivebook'),
        get_string('quizopen', 'mod_interactivebook'),
        get_string('quizclose', 'mod_interactivebook'),
        get_string('timelimit', 'mod_interactivebook'),
        get_string('attemptsallowed', 'mod_interactivebook'),
        get_string('overridepassword', 'mod_interactivebook'),
        '',
    ];
    foreach ($list as $override) {
        $target = $override->groupid
            ? get_string('overridegroupx', 'mod_interactivebook', s($groups[$override->groupid]))
            : s($learners[$override->userid]);
        $edit = new moodle_url($listurl, ['action' => 'edit', 'overrideid' => $override->id]);
        $delete = new moodle_url($listurl, ['action' => 'delete', 'overrideid' => $override->id]);
        $table->data[] = [
            $target,
            $override->timeopen === null ? $keep : userdate($override->timeopen),
            $override->timeclose === null ? $keep : ($override->timeclose ? userdate($override->timeclose)
                : get_string('overridenoclose', 'mod_interactivebook')),
            $override->timelimit === null ? $keep : ($override->timelimit ? format_time($override->timelimit)
                : get_string('overridenolimit', 'mod_interactivebook')),
            $override->maxattempts === null ? $keep : ($override->maxattempts ? (int) $override->maxattempts
                : get_string('unlimited')),
            // The password itself is only shown in the form.
            $override->password === null ? $keep : get_string('overridepasswordset', 'mod_interactivebook'),
            html_writer::link($edit, get_string('edit'), ['class' => 'me-2']) .
                html_writer::link($delete, get_string('delete')),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}

$buttons = html_writer::link(
    new moodle_url($listurl, ['action' => 'add', 'type' => 'user']),
    get_string('adduseroverride', 'mod_interactivebook'),
    ['class' => 'btn btn-primary me-2']
);
if ($groups) {
    $buttons .= html_writer::link(
        new moodle_url($listurl, ['action' => 'add', 'type' => 'group']),
        get_string('addgroupoverride', 'mod_interactivebook'),
        ['class' => 'btn btn-secondary me-2']
    );
}
$returnurl = new moodle_url('/mod/interactivebook/view.php', ['id' => $cm->id, 'chapterid' => $quiz->chapterid]);
$buttons .= html_writer::link($returnurl, get_string('backtochapter', 'mod_interactivebook'), ['class' => 'btn btn-link']);
echo html_writer::div($buttons, 'mt-3');
echo $OUTPUT->footer();
