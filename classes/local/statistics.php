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

namespace mod_interactivebook\local;

use context_module;
use stdClass;

/**
 * Statistics of a graded quiz, from its submitted and marked attempts.
 *
 * The quiz figures are the number of attempts and learners, and the mean, median, standard
 * deviation, lowest and highest of the attempt grades, with how many attempts fall in each tenth of
 * the grade. Each question has its facility index (the mean mark, as a percentage of its maximum),
 * the standard deviation of its marks, and its discrimination index: how well it separates
 * learners who did well on the rest of the quiz from those who did not, as the correlation between
 * the mark for the question and the mark for the rest of the attempt, as in the core Quiz. The
 * responses learners gave are counted too.
 *
 * Questions are counted by question bank entry, so shuffled questions, random questions and later
 * versions of a question are counted correctly whatever their position in the attempt. Attempts
 * still waiting for a teacher to mark them are left out.
 *
 * Callers are responsible for capability and group checks.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class statistics {
    /** @var int How many responses to list per question. */
    public const MAX_RESPONSES = 10;

    /** @var int How many bands the grade distribution has. */
    public const BANDS = 10;

    /** @var stdClass The interactivebook record. */
    protected stdClass $book;

    /** @var context_module The module context. */
    protected context_module $context;

    /**
     * Constructor.
     *
     * @param stdClass $book The interactivebook record.
     * @param context_module $context The module context.
     */
    public function __construct(stdClass $book, context_module $context) {
        $this->book = $book;
        $this->context = $context;
    }

    /**
     * Works out the statistics of a quiz from some learners' attempts.
     *
     * @param stdClass $quiz The quiz record. It must be in this book.
     * @param int[] $userids The learners whose attempts to include.
     * @return stdClass With quiz (see summarise) and questions (see question_statistics), in the
     *     order learners first met them.
     */
    public function calculate(stdClass $quiz, array $userids): stdClass {
        global $DB;

        // The quiz must be in this book.
        $quiz = (new quizzes($this->book, $this->context))->get((int) $quiz->id);
        $grades = [];
        $learners = [];
        $rows = [];
        if ($userids) {
            [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED);
            $params += ['quizid' => $quiz->id, 'finished' => attempts::FINISHED];
            $where = "a.quizid = :quizid AND a.graded = 1 AND a.state = :finished AND a.fraction IS NOT NULL
                      AND a.userid $insql";

            $attempts = $DB->get_records_sql("SELECT a.id, a.userid, a.fraction
                                                FROM {" . attempts::TABLE . "} a
                                               WHERE $where", $params);
            foreach ($attempts as $attempt) {
                $grades[] = (float) $attempt->fraction;
                $learners[$attempt->userid] = true;
            }

            // Each question in those attempts, with its mark as it stands after the last step.
            $sql = "SELECT qa.id, a.id AS attemptid, qa.slot, qa.maxmark, qa.responsesummary,
                           qas.fraction, qv.questionbankentryid, q.id AS questionid, q.name, q.qtype
                      FROM {" . attempts::TABLE . "} a
                      JOIN {question_attempts} qa ON qa.questionusageid = a.uniqueid
                      JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                           AND qas.sequencenumber = (
                               SELECT MAX(s.sequencenumber)
                                 FROM {question_attempt_steps} s
                                WHERE s.questionattemptid = qa.id
                           )
                      JOIN {question} q ON q.id = qa.questionid
                      JOIN {question_versions} qv ON qv.questionid = q.id
                     WHERE $where
                  ORDER BY a.id, qa.slot";
            $rows = $DB->get_records_sql($sql, $params);
        }

        return (object) [
            'quiz' => self::summarise($grades, count($learners), (float) $quiz->grade),
            'questions' => self::question_statistics($rows),
        ];
    }

    /**
     * Works out the quiz figures from the attempt grades.
     *
     * @param float[] $fractions Each attempt's grade, as a fraction from 0 to 1.
     * @param int $learners How many learners made the attempts.
     * @param float $maxgrade The quiz's maximum grade.
     * @return stdClass With attempts, learners, and mean, median, sd, min and max as grades out of
     *     the maximum (null with no attempts), and bands: how many attempts are in each tenth.
     */
    public static function summarise(array $fractions, int $learners, float $maxgrade): stdClass {
        $count = count($fractions);
        $bands = array_fill(0, self::BANDS, 0);
        foreach ($fractions as $fraction) {
            // A full mark belongs in the top band.
            $band = min(self::BANDS - 1, max(0, (int) floor($fraction * self::BANDS + 1e-9)));
            $bands[$band]++;
        }
        $summary = (object) [
            'attempts' => $count,
            'learners' => $learners,
            'maxgrade' => $maxgrade,
            'mean' => null,
            'median' => null,
            'sd' => null,
            'min' => null,
            'max' => null,
            'bands' => $bands,
        ];
        if (!$count) {
            return $summary;
        }
        sort($fractions);
        $mean = array_sum($fractions) / $count;
        $middle = intdiv($count, 2);
        $median = $count % 2 ? $fractions[$middle] : ($fractions[$middle - 1] + $fractions[$middle]) / 2;
        $summary->mean = $mean * $maxgrade;
        $summary->median = $median * $maxgrade;
        $summary->sd = $count > 1 ? self::sd($fractions) * $maxgrade : null;
        $summary->min = $fractions[0] * $maxgrade;
        $summary->max = $fractions[$count - 1] * $maxgrade;
        return $summary;
    }

    /**
     * Works out each question's figures from the marks in the attempts.
     *
     * @param stdClass[] $rows One per question per attempt, with attemptid, maxmark, responsesummary,
     *     fraction (null if the learner gave no answer), questionbankentryid, questionid, name and qtype.
     * @return stdClass[] Per question bank entry: name and qtype (of the latest version used),
     *     attempts, facility and sd (percentages), discrimination (a percentage, or null if it
     *     can't be worked out), and responses (the most common, each with response, count and
     *     fraction, the mean mark it got).
     */
    public static function question_statistics(array $rows): array {
        // Each attempt's total and maximum marks, for the rest-of-quiz marks.
        $totals = [];
        foreach ($rows as $row) {
            $attemptid = (int) $row->attemptid;
            $totals[$attemptid] = $totals[$attemptid] ?? ['mark' => 0.0, 'max' => 0.0];
            $totals[$attemptid]['mark'] += (float) $row->fraction * (float) $row->maxmark;
            $totals[$attemptid]['max'] += (float) $row->maxmark;
        }

        $questions = [];
        foreach ($rows as $row) {
            $key = (int) $row->questionbankentryid;
            if (!isset($questions[$key])) {
                $questions[$key] = (object) [
                    'questionid' => 0,
                    'name' => '',
                    'qtype' => '',
                    'scores' => [],
                    'rest' => [],
                    'responses' => [],
                ];
            }
            $question = $questions[$key];
            if ((int) $row->questionid > $question->questionid) {
                $question->questionid = (int) $row->questionid;
                $question->name = $row->name;
                $question->qtype = $row->qtype;
            }
            $fraction = (float) $row->fraction;
            $question->scores[] = $fraction;
            $total = $totals[(int) $row->attemptid];
            $restmax = $total['max'] - (float) $row->maxmark;
            $question->rest[] = $restmax > 0 ? ($total['mark'] - $fraction * (float) $row->maxmark) / $restmax : 0.0;

            $response = $row->fraction === null || $row->responsesummary === null || $row->responsesummary === ''
                ? '' : (string) $row->responsesummary;
            $question->responses[$response] = $question->responses[$response] ?? ['count' => 0, 'sum' => 0.0];
            $question->responses[$response]['count']++;
            $question->responses[$response]['sum'] += $fraction;
        }

        $result = [];
        foreach ($questions as $question) {
            $count = count($question->scores);
            $responses = [];
            foreach ($question->responses as $response => $data) {
                $responses[] = (object) [
                    'response' => (string) $response,
                    'count' => $data['count'],
                    'fraction' => $data['sum'] / $data['count'],
                ];
            }
            usort($responses, fn($a, $b) => [$b->count, $a->response] <=> [$a->count, $b->response]);
            $correlation = self::correlation($question->scores, $question->rest);
            $result[] = (object) [
                'questionid' => $question->questionid,
                'name' => $question->name,
                'qtype' => $question->qtype,
                'attempts' => $count,
                'facility' => 100 * array_sum($question->scores) / $count,
                'sd' => $count > 1 ? 100 * self::sd($question->scores) : null,
                'discrimination' => $correlation === null ? null : 100 * $correlation,
                'responses' => array_slice($responses, 0, self::MAX_RESPONSES),
            ];
        }
        return $result;
    }

    /**
     * Returns the sample standard deviation of some numbers.
     *
     * @param float[] $values At least two numbers.
     * @return float
     */
    protected static function sd(array $values): float {
        $count = count($values);
        $mean = array_sum($values) / $count;
        $sum = 0.0;
        foreach ($values as $value) {
            $sum += ($value - $mean) ** 2;
        }
        return sqrt($sum / ($count - 1));
    }

    /**
     * Returns the correlation between two lists of numbers.
     *
     * @param float[] $x The first list.
     * @param float[] $y The second list, as long as the first.
     * @return float|null From -1 to 1, or null with fewer than two pairs or if either list does not vary.
     */
    protected static function correlation(array $x, array $y): ?float {
        $count = count($x);
        if ($count < 2) {
            return null;
        }
        $meanx = array_sum($x) / $count;
        $meany = array_sum($y) / $count;
        $covariance = 0.0;
        $varx = 0.0;
        $vary = 0.0;
        foreach ($x as $i => $value) {
            $dx = $value - $meanx;
            $dy = $y[$i] - $meany;
            $covariance += $dx * $dy;
            $varx += $dx * $dx;
            $vary += $dy * $dy;
        }
        if ($varx < 1e-12 || $vary < 1e-12) {
            return null;
        }
        return $covariance / sqrt($varx * $vary);
    }
}
