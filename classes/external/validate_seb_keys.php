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

namespace mod_interactivebook\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_interactivebook\local\chapters;
use mod_interactivebook\local\quizzes;
use mod_interactivebook\local\seb;

/**
 * Checks the Safe Exam Browser keys that SEB's JavaScript API gives for a quiz's own page.
 *
 * Some versions of SEB do not send their keys in request headers, but make them available to
 * JavaScript as hashes of the page URL and each key, as in the core Quiz's validate_quiz_keys.
 * If the keys are right, the quiz is opened to this session and the page reloads.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validate_seb_keys extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book'),
            'itemid' => new external_value(PARAM_INT, 'The quiz item'),
            'url' => new external_value(PARAM_URL, 'URL of the quiz page the keys were made for'),
            'configkey' => new external_value(PARAM_ALPHANUMEXT, 'Hash of the URL and the Config Key', VALUE_DEFAULT, ''),
            'browserexamkey' => new external_value(
                PARAM_ALPHANUMEXT,
                'Hash of the URL and the Browser Exam Key',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Checks the keys, and opens the quiz to this session if they are right.
     *
     * @param int $cmid Course module id.
     * @param int $itemid The quiz item.
     * @param string $url The quiz page URL.
     * @param string $configkey Hash of the URL and the Config Key.
     * @param string $browserexamkey Hash of the URL and the Browser Exam Key.
     * @return array valid, true if the quiz is open to this session.
     */
    public static function execute(
        int $cmid,
        int $itemid,
        string $url,
        string $configkey = '',
        string $browserexamkey = ''
    ): array {
        global $DB;
        [
            'cmid' => $cmid,
            'itemid' => $itemid,
            'url' => $url,
            'configkey' => $configkey,
            'browserexamkey' => $browserexamkey,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'itemid' => $itemid,
            'url' => $url,
            'configkey' => $configkey,
            'browserexamkey' => $browserexamkey,
        ]);

        [, $cm] = get_course_and_cm_from_cmid($cmid, 'interactivebook');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/interactivebook:view', $context);
        require_capability('mod/interactivebook:attempt', $context);
        $book = $DB->get_record('interactivebook', ['id' => $cm->instance], '*', MUST_EXIST);

        $quiz = (new quizzes($book, $context))->get_for_item($itemid);
        $chapterid = $DB->get_field('interactivebook_items', 'chapterid', ['id' => $quiz->itemid], MUST_EXIST);
        $visible = (new chapters($book, $context))->get_visible(has_capability('mod/interactivebook:viewhiddenchapters', $context));
        if (!isset($visible[$chapterid])) {
            throw new \moodle_exception('chapternotfound', 'mod_interactivebook');
        }

        // The keys must be for this quiz's own page on this site.
        $url = strtok($url, '#');
        $page = quizzes::page_url($context, (object) ['id' => $quiz->itemid])->out(false);
        if ($url !== $page) {
            return ['valid' => false];
        }
        if (!seb::is_required($quiz) || seb::has_session_access((int) $quiz->id)) {
            return ['valid' => true];
        }
        $reason = seb::check_request(
            $quiz,
            $url,
            $configkey === '' ? null : $configkey,
            $browserexamkey === '' ? null : $browserexamkey,
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        if ($reason !== null) {
            return ['valid' => false];
        }
        seb::grant_session_access((int) $quiz->id);
        return ['valid' => true];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'valid' => new external_value(PARAM_BOOL, 'True if the keys are right and the quiz is open to this session'),
        ]);
    }
}
