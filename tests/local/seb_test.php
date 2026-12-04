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

/**
 * Tests for Safe Exam Browser on graded quizzes.
 *
 * @package    mod_interactivebook
 * @category   test
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(seb::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_interactivebook\external\validate_seb_keys::class)]
final class seb_test extends \advanced_testcase {
    /** @var string The URL of the quiz page in these tests. */
    protected const URL = 'https://www.example.com/moodle/mod/interactivebook/quiz.php?id=2&itemid=3';

    /** @var string A Browser Exam Key. */
    protected const BROWSERKEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The interactivebook record, with cmid. */
    protected \stdClass $book;

    /** @var \context_module The book context. */
    protected \context_module $context;

    /** @var \stdClass The chapter. */
    protected \stdClass $chapter;

    /** @var \mod_interactivebook_generator The plugin generator. */
    protected \mod_interactivebook_generator $generator;

    /**
     * Creates a course with a book and a chapter.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->book = $this->getDataGenerator()->create_module('interactivebook', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->book->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivebook');
        $this->chapter = $this->generator->create_chapter(['bookid' => $this->book->id]);
    }

    /**
     * Returns the test configuration file.
     *
     * @return string
     */
    protected function config_xml(): string {
        return file_get_contents(__DIR__ . '/../fixtures/simple.seb');
    }

    /**
     * Creates a graded quiz on its own page.
     *
     * @param array $settings Settings to add.
     * @return \stdClass The quiz record.
     */
    protected function create_quiz(array $settings): \stdClass {
        global $DB;
        $item = $this->generator->create_quiz_item($settings + [
            'chapterid' => $this->chapter->id,
            'graded' => 1,
            'standalone' => 1,
        ]);
        return $DB->get_record(quizzes::TABLE, ['itemid' => $item->id]);
    }

    public function test_parse_browser_keys(): void {
        $upper = strtoupper(self::BROWSERKEY);
        $other = str_repeat('0123456789abcdef', 4);
        $this->assertSame([self::BROWSERKEY, $other], seb::parse_browser_keys(" $upper\n$other, " . self::BROWSERKEY));
        $this->assertSame([], seb::parse_browser_keys(''));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorsebbrowserkeys', 'mod_interactivebook'));
        seb::parse_browser_keys('not-a-key');
    }

    public function test_check_key(): void {
        $hash = hash('sha256', self::URL . self::BROWSERKEY);
        $this->assertTrue(seb::check_key(self::BROWSERKEY, $hash, self::URL));
        $this->assertTrue(seb::check_key(self::BROWSERKEY, strtoupper($hash), self::URL));
        $this->assertFalse(seb::check_key(self::BROWSERKEY, $hash, self::URL . '&x=1'));
        $this->assertFalse(seb::check_key(self::BROWSERKEY, null, self::URL));
        $this->assertFalse(seb::check_key('', hash('sha256', self::URL), self::URL));
    }

    public function test_the_config_key_comes_from_the_uploaded_file(): void {
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_UPLOAD, 'sebconfigxml' => $this->config_xml()]);
        $expected = \quizaccess_seb\config_key::generate($this->config_xml())->get_hash();
        $this->assertSame($expected, $quiz->sebconfigkey);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $quiz->sebconfigkey);
        $this->assertSame($this->config_xml(), seb::get_config_file($this->context, (int) $quiz->id)->get_content());

        // Deleting the quiz deletes its file.
        (new quizzes($this->book, $this->context))->delete_for_item((int) $quiz->itemid);
        $this->assertNull(seb::get_config_file($this->context, (int) $quiz->id));
    }

    public function test_an_uploaded_config_must_be_valid(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorsebconfig', 'mod_interactivebook'));
        $this->create_quiz(['sebmode' => seb::MODE_UPLOAD, 'sebconfigxml' => 'not a property list']);
    }

    public function test_upload_mode_needs_a_file(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorsebconfigmissing', 'mod_interactivebook'));
        $this->create_quiz(['sebmode' => seb::MODE_UPLOAD]);
    }

    public function test_seb_needs_the_quiz_on_its_own_page(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorsebstandalone', 'mod_interactivebook'));
        $this->create_quiz(['sebmode' => seb::MODE_CLIENT, 'standalone' => 0]);
    }

    public function test_practice_quizzes_never_need_seb(): void {
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_CLIENT, 'graded' => 0, 'standalone' => 0]);
        $this->assertFalse(seb::is_required($quiz));
        $this->assertNull(seb::check_request($quiz, self::URL, null, null, 'Firefox'));
    }

    public function test_client_mode_checks_the_browser_and_any_browser_exam_keys(): void {
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_CLIENT]);
        $this->assertTrue(seb::is_required($quiz));
        $this->assertSame(seb::REASON_NOTSEB, seb::check_request($quiz, self::URL, null, null, 'Mozilla/5.0 Firefox/140.0'));
        $this->assertNull(seb::check_request($quiz, self::URL, null, null, 'Mozilla/5.0 SEB/3.9'));

        $quiz = $this->create_quiz(['sebmode' => seb::MODE_CLIENT, 'sebbrowserkeys' => strtoupper(self::BROWSERKEY)]);
        $this->assertSame(self::BROWSERKEY, $quiz->sebbrowserkeys);
        $good = hash('sha256', self::URL . self::BROWSERKEY);
        $this->assertNull(seb::check_request($quiz, self::URL, null, $good, 'SEB/3.9'));
        $this->assertSame(seb::REASON_BROWSERKEY, seb::check_request($quiz, self::URL, null, hash('sha256', 'x'), 'SEB/3.9'));
        $this->assertSame(seb::REASON_NOTSEB, seb::check_request($quiz, self::URL, null, null, 'SEB/3.9'));
    }

    public function test_upload_mode_checks_the_config_key(): void {
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_UPLOAD, 'sebconfigxml' => $this->config_xml()]);
        $good = hash('sha256', self::URL . $quiz->sebconfigkey);
        $this->assertNull(seb::check_request($quiz, self::URL, $good, null, 'SEB'));
        // The hash is of the page's URL, so one made for another page does not work.
        $other = hash('sha256', 'https://www.example.com/other' . $quiz->sebconfigkey);
        $this->assertSame(seb::REASON_CONFIGKEY, seb::check_request($quiz, self::URL, $other, null, 'SEB'));
        $this->assertSame(seb::REASON_NOTSEB, seb::check_request($quiz, self::URL, null, null, 'SEB'));
    }

    public function test_check_access_uses_the_headers_then_the_session(): void {
        global $FULLME;
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_UPLOAD, 'sebconfigxml' => $this->config_xml()]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $FULLME = self::URL;

        $this->assertSame(seb::REASON_NOTSEB, seb::check_access($quiz, $this->context));
        $this->assertFalse(seb::has_session_access((int) $quiz->id));

        $_SERVER['HTTP_X_SAFEEXAMBROWSER_CONFIGKEYHASH'] = hash('sha256', self::URL . $quiz->sebconfigkey);
        try {
            $this->assertNull(seb::check_access($quiz, $this->context));
        } finally {
            unset($_SERVER['HTTP_X_SAFEEXAMBROWSER_CONFIGKEYHASH']);
        }
        $this->assertTrue(seb::has_session_access((int) $quiz->id));
        // Later requests in the session need no headers, until an attempt is submitted.
        $this->assertNull(seb::check_access($quiz, $this->context));
        seb::clear_session_access((int) $quiz->id);
        $this->assertSame(seb::REASON_NOTSEB, seb::check_access($quiz, $this->context));
    }

    public function test_teachers_can_bypass_seb(): void {
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_CLIENT]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertNull(seb::check_access($quiz, $this->context));
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $this->assertSame(seb::REASON_NOTSEB, seb::check_access($quiz, $this->context));
    }

    public function test_the_javascript_api_keys_are_checked_by_the_web_service(): void {
        $quiz = $this->create_quiz(['sebmode' => seb::MODE_UPLOAD, 'sebconfigxml' => $this->config_xml()]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $url = quizzes::page_url($this->context, (object) ['id' => $quiz->itemid])->out(false);
        $call = fn(string $url, string $hash) => \core_external\external_api::clean_returnvalue(
            \mod_interactivebook\external\validate_seb_keys::execute_returns(),
            \mod_interactivebook\external\validate_seb_keys::execute(
                (int) $this->book->cmid,
                (int) $quiz->itemid,
                $url,
                $hash,
                ''
            )
        );

        $this->assertFalse($call($url, hash('sha256', $url . 'wrong'))['valid']);
        $this->assertFalse(seb::has_session_access((int) $quiz->id));
        // Keys made for another page are refused, even if they match it.
        $other = 'https://www.example.com/moodle/other.php';
        $this->assertFalse($call($other, hash('sha256', $other . $quiz->sebconfigkey))['valid']);

        $this->assertTrue($call($url . '#top', hash('sha256', $url . $quiz->sebconfigkey))['valid']);
        $this->assertTrue(seb::has_session_access((int) $quiz->id));
    }

    public function test_backup_and_restore_keep_the_configuration(): void {
        global $DB;
        $quiz = $this->create_quiz([
            'sebmode' => seb::MODE_UPLOAD,
            'sebconfigxml' => $this->config_xml(),
            'sebbrowserkeys' => self::BROWSERKEY,
            'sebdownloadlink' => 0,
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($this->book->cmid);
        $newcm = duplicate_module($this->course, $cm);

        $sql = "SELECT z.*
                  FROM {interactivebook_quizzes} z
                  JOIN {interactivebook_items} i ON i.id = z.itemid
                  JOIN {interactivebook_chapters} c ON c.id = i.chapterid
                 WHERE c.bookid = ?";
        $copy = $DB->get_record_sql($sql, [$newcm->instance], MUST_EXIST);
        $this->assertEquals(seb::MODE_UPLOAD, $copy->sebmode);
        $this->assertSame($quiz->sebconfigkey, $copy->sebconfigkey);
        $this->assertSame(self::BROWSERKEY, $copy->sebbrowserkeys);
        $this->assertEquals(0, $copy->sebdownloadlink);
        $file = seb::get_config_file(\context_module::instance($newcm->id), (int) $copy->id);
        $this->assertSame($this->config_xml(), $file->get_content());
    }
}
