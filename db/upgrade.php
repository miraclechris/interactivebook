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
 * Upgrade steps for mod_interactivebook.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs the upgrade steps between the installed version and this one.
 *
 * Every schema change gets a step here as well as in install.xml, ending
 * with upgrade_mod_savepoint(), so existing test sites upgrade cleanly.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool Always true.
 */
function xmldb_interactivebook_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120300) {
        // Define table interactivebook_chapters to be created.
        $table = new xmldb_table('interactivebook_chapters');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('bookid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('subchapter', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('hidden', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('bookid', XMLDB_KEY_FOREIGN, ['bookid'], 'interactivebook', ['id']);

        $table->add_index('bookid-sortorder', XMLDB_INDEX_NOTUNIQUE, ['bookid', 'sortorder']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026120300, 'interactivebook');
    }

    if ($oldversion < 2026120400) {
        // Define table interactivebook_items to be created.
        $table = new xmldb_table('interactivebook_items');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('chapterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('content', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('contentformat', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('chapterid', XMLDB_KEY_FOREIGN, ['chapterid'], 'interactivebook_chapters', ['id']);

        $table->add_index('chapterid-sortorder', XMLDB_INDEX_NOTUNIQUE, ['chapterid', 'sortorder']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026120400, 'interactivebook');
    }

    if ($oldversion < 2026120600) {
        // Define field linkcmid to be added to interactivebook_items.
        $table = new xmldb_table('interactivebook_items');
        $field = new xmldb_field('linkcmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'contentformat');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026120600, 'interactivebook');
    }

    if ($oldversion < 2026120700) {
        // Define table interactivebook_quizzes to be created.
        $table = new xmldb_table('interactivebook_quizzes');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('itemid', XMLDB_KEY_FOREIGN_UNIQUE, ['itemid'], 'interactivebook_items', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table interactivebook_slots to be created.
        $table = new xmldb_table('interactivebook_slots');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('slot', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('maxmark', XMLDB_TYPE_NUMBER, '12, 7', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'interactivebook_quizzes', ['id']);

        $table->add_index('quizid-slot', XMLDB_INDEX_UNIQUE, ['quizid', 'slot']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026120700, 'interactivebook');
    }

    if ($oldversion < 2026120800) {
        // Define table interactivebook_attempts to be created.
        $table = new xmldb_table('interactivebook_attempts');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('uniqueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('state', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'inprogress');
        $table->add_field('timestart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timefinish', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'interactivebook_quizzes', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('uniqueid', XMLDB_KEY_FOREIGN_UNIQUE, ['uniqueid'], 'question_usages', ['id']);

        $table->add_index('quizid-userid-attempt', XMLDB_INDEX_UNIQUE, ['quizid', 'userid', 'attempt']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026120800, 'interactivebook');
    }

    if ($oldversion < 2026120900) {
        // Grading settings of quizzes.
        $table = new xmldb_table('interactivebook_quizzes');
        $fields = [
            new xmldb_field('graded', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'timemodified'),
            new xmldb_field('behaviour', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'interactive', 'graded'),
            new xmldb_field('grade', XMLDB_TYPE_NUMBER, '10, 5', null, XMLDB_NOTNULL, null, '10', 'behaviour'),
            new xmldb_field('maxattempts', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '0', 'grade'),
            new xmldb_field('grademethod', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'maxattempts'),
            new xmldb_field('itemnumber', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'grademethod'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // Whether each attempt counts towards the grade, and the result of each submitted graded attempt.
        $table = new xmldb_table('interactivebook_attempts');
        $fields = [
            new xmldb_field('graded', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'timefinish'),
            new xmldb_field('fraction', XMLDB_TYPE_NUMBER, '12, 7', null, null, null, null, 'graded'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026120900, 'interactivebook');
    }

    if ($oldversion < 2026121000) {
        // Quizzes can be shown on their own page.
        $table = new xmldb_table('interactivebook_quizzes');
        $field = new xmldb_field('standalone', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'itemnumber');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121000, 'interactivebook');
    }

    if ($oldversion < 2026121300) {
        // Quizzes can open and close on set dates, and graded attempts can have a time limit.
        $table = new xmldb_table('interactivebook_quizzes');
        $fields = [
            new xmldb_field('timeopen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'standalone'),
            new xmldb_field('timeclose', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timeopen'),
            new xmldb_field('timelimit', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timeclose'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // When each attempt in progress is submitted automatically.
        $table = new xmldb_table('interactivebook_attempts');
        $field = new xmldb_field('timedue', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'fraction');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('state-timedue', XMLDB_INDEX_NOTUNIQUE, ['state', 'timedue']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Questions and their choices can be shuffled, and teachers choose what learners see
        // of their submitted graded attempts.
        $table = new xmldb_table('interactivebook_quizzes');
        $fields = [
            new xmldb_field('shufflequestions', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'timelimit'),
            new xmldb_field('shuffleanswers', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'shufflequestions'),
            new xmldb_field('reviewafter', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '63', 'shuffleanswers'),
            new xmldb_field('reviewclosed', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '63', 'reviewafter'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026121300, 'interactivebook');
    }

    if ($oldversion < 2026121400) {
        // Overall feedback: a new review option, on by default as the others are, and its table.
        $table = new xmldb_table('interactivebook_quizzes');
        foreach (['reviewafter' => 'shuffleanswers', 'reviewclosed' => 'reviewafter'] as $name => $previous) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '127', $previous);
            $dbman->change_field_default($table, $field);
        }
        // Quizzes saved with every option on keep every option on.
        $DB->execute("UPDATE {interactivebook_quizzes} SET reviewafter = 127 WHERE reviewafter = 63");
        $DB->execute("UPDATE {interactivebook_quizzes} SET reviewclosed = 127 WHERE reviewclosed = 63");

        $table = new xmldb_table('interactivebook_feedback');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('mingrade', XMLDB_TYPE_NUMBER, '10, 5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('feedback', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('feedbackformat', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'interactivebook_quizzes', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026121400, 'interactivebook');
    }

    if ($oldversion < 2026121500) {
        // Different dates, time limit or attempts for one learner or group.
        $table = new xmldb_table('interactivebook_overrides');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timeopen', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timeclose', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timelimit', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('maxattempts', XMLDB_TYPE_INTEGER, '6', null, null, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'interactivebook_quizzes', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('groupid', XMLDB_KEY_FOREIGN, ['groupid'], 'groups', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026121500, 'interactivebook');
    }

    if ($oldversion < 2026121800) {
        // Review options as in the core Quiz: during the attempt and immediately after it, and maximum marks.
        $table = new xmldb_table('interactivebook_quizzes');
        foreach (['reviewafter' => 'shuffleanswers', 'reviewclosed' => 'reviewafter'] as $name => $previous) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '255', $previous);
            $dbman->change_field_default($table, $field);
        }
        $fields = [
            new xmldb_field('reviewduring', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '190', 'reviewclosed'),
            new xmldb_field('reviewimmediately', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '255', 'reviewduring'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // Maximum marks were always shown before, so they stay shown. Immediately after submitting
        // shows what was shown after submitting, and during the attempt everything was shown.
        $DB->execute("UPDATE {interactivebook_quizzes} SET reviewafter = reviewafter + 128 WHERE reviewafter < 128");
        $DB->execute("UPDATE {interactivebook_quizzes} SET reviewclosed = reviewclosed + 128 WHERE reviewclosed < 128");
        $DB->execute("UPDATE {interactivebook_quizzes} SET reviewimmediately = reviewafter, reviewduring = 190");

        upgrade_mod_savepoint(true, 2026121800, 'interactivebook');
    }

    if ($oldversion < 2026121900) {
        // A password to attempt a graded quiz, for the quiz and in overrides, as in the core Quiz.
        $table = new xmldb_table('interactivebook_quizzes');
        $field = new xmldb_field('password', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'reviewimmediately');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('interactivebook_overrides');
        $field = new xmldb_field('password', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'maxattempts');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121900, 'interactivebook');
    }

    if ($oldversion < 2026122000) {
        // Safe Exam Browser for graded quizzes on their own page.
        $table = new xmldb_table('interactivebook_quizzes');
        $fields = [
            new xmldb_field('sebmode', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'password'),
            new xmldb_field('sebconfigkey', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null, 'sebmode'),
            new xmldb_field('sebbrowserkeys', XMLDB_TYPE_TEXT, null, null, null, null, null, 'sebconfigkey'),
            new xmldb_field('sebdownloadlink', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'sebbrowserkeys'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026122000, 'interactivebook');
    }

    return true;
}
