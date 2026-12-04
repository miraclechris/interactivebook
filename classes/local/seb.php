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
 * Safe Exam Browser for graded quizzes on their own page, following the core Quiz's quizaccess_seb rule.
 *
 * Two of the core rule's ways to use Safe Exam Browser (SEB) are offered:
 * - MODE_UPLOAD: the teacher uploads a .seb configuration file. Each request from SEB carries a
 *   hash of the page URL and the configuration's Config Key, which must match.
 * - MODE_CLIENT: learners use the SEB set up on their own computer. Requests must come from SEB.
 * In both modes, the teacher can also list Browser Exam Keys, one of which must match the hash
 * SEB sends of the URL and its Browser Exam Key.
 *
 * As in the core rule, the keys are checked from the X-SafeExamBrowser-* request headers, or by
 * SEB's JavaScript API through the validate_seb_keys web service. Once a request passes, the quiz
 * is open to the learner for the rest of their session, until they submit an attempt. Users with
 * mod/interactivebook:bypassseb do not need SEB.
 *
 * The Config Key is worked out from the configuration file with the core rule's config_key class,
 * so uploading a file needs quizaccess_seb, which comes with Moodle.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seb {
    /** @var int No Safe Exam Browser. */
    public const MODE_NO = 0;

    /** @var int The teacher uploads a configuration file. The same value as the core rule's. */
    public const MODE_UPLOAD = 3;

    /** @var int Learners use their own SEB set up. The same value as the core rule's. */
    public const MODE_CLIENT = 4;

    /** @var string The file area of uploaded configuration files, with the quiz id as item id. */
    public const FILEAREA = 'sebconfigfile';

    /** @var string Why access was refused: not using SEB. */
    public const REASON_NOTSEB = 'notseb';

    /** @var string Why access was refused: a Config Key that does not match. */
    public const REASON_CONFIGKEY = 'configkey';

    /** @var string Why access was refused: a Browser Exam Key that does not match. */
    public const REASON_BROWSERKEY = 'browserkey';

    /** @var string The request header with the hash of the URL and the Config Key. */
    protected const CONFIG_KEY_HEADER = 'HTTP_X_SAFEEXAMBROWSER_CONFIGKEYHASH';

    /** @var string The request header with the hash of the URL and the Browser Exam Key. */
    protected const BROWSER_KEY_HEADER = 'HTTP_X_SAFEEXAMBROWSER_REQUESTHASH';

    /** @var string The session property holding the ids of quizzes this session may use. */
    protected const SESSIONKEY = 'mod_interactivebook_sebaccess';

    /**
     * Returns whether configuration files can be uploaded: the core rule's Config Key class is needed.
     *
     * @return bool
     */
    public static function can_upload(): bool {
        return class_exists('\quizaccess_seb\config_key');
    }

    /**
     * Returns the ways a teacher can choose to use SEB.
     *
     * @param int $current The quiz's current mode, which is offered even if it is no longer available.
     * @return string[] Names keyed by mode.
     */
    public static function get_modes(int $current = self::MODE_NO): array {
        $modes = [self::MODE_NO => get_string('no')];
        if (self::can_upload() || $current === self::MODE_UPLOAD) {
            $modes[self::MODE_UPLOAD] = get_string('sebmodeupload', 'mod_interactivebook');
        }
        $modes[self::MODE_CLIENT] = get_string('sebmodeclient', 'mod_interactivebook');
        return $modes;
    }

    /**
     * Returns whether a quiz needs SEB. Only graded quizzes do, like the password.
     *
     * @param stdClass $quiz The quiz record.
     * @return bool
     */
    public static function is_required(stdClass $quiz): bool {
        return !empty($quiz->graded) && in_array((int) ($quiz->sebmode ?? 0), [self::MODE_UPLOAD, self::MODE_CLIENT], true);
    }

    /**
     * Returns whether the current user may use a quiz without SEB.
     *
     * @param context_module $context The book context.
     * @return bool
     */
    public static function can_bypass(context_module $context): bool {
        return has_capability('mod/interactivebook:bypassseb', $context);
    }

    /**
     * Turns the Browser Exam Keys a teacher entered into a list.
     *
     * @param string $text Keys separated by spaces, commas or new lines.
     * @return string[] The keys, in lower case, without repeats.
     * @throws \moodle_exception If a key is not 64 hexadecimal characters.
     */
    public static function parse_browser_keys(string $text): array {
        $keys = [];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $key) {
            $key = strtolower($key);
            if (!preg_match('/^[a-f0-9]{64}$/', $key)) {
                throw new \moodle_exception('errorsebbrowserkeys', 'mod_interactivebook');
            }
            $keys[$key] = $key;
        }
        return array_values($keys);
    }

    /**
     * Works out the Config Key of a configuration file, with the core rule's config_key class.
     *
     * @param string $xml The unencrypted configuration file, a property list in XML.
     * @return string The Config Key: 64 hexadecimal characters.
     * @throws \moodle_exception If the file is not a valid configuration or keys cannot be worked out.
     */
    public static function generate_config_key(string $xml): string {
        if (!self::can_upload() || trim($xml) === '') {
            throw new \moodle_exception('errorsebconfig', 'mod_interactivebook');
        }
        try {
            return \quizaccess_seb\config_key::generate($xml)->get_hash();
        } catch (\Throwable $e) {
            throw new \moodle_exception('errorsebconfig', 'mod_interactivebook');
        }
    }

    /**
     * Checks a key hash that SEB sent.
     *
     * @param string $key The key it should be made from.
     * @param string|null $hash The hash SEB sent, of the URL followed by the key.
     * @param string $url The URL of the page SEB requested.
     * @return bool
     */
    public static function check_key(string $key, ?string $hash, string $url): bool {
        if ($hash === null || $key === '') {
            return false;
        }
        return hash_equals(hash('sha256', $url . $key), strtolower(trim($hash)));
    }

    /**
     * Checks a request against a quiz's SEB settings.
     *
     * @param stdClass $quiz The quiz record.
     * @param string $url The URL requested, without any fragment.
     * @param string|null $confighash The hash of the URL and the Config Key that SEB sent, if any.
     * @param string|null $browserhash The hash of the URL and the Browser Exam Key that SEB sent, if any.
     * @param string $useragent The browser's user agent.
     * @return string|null Why access is refused, one of the REASON constants, or null if it is allowed.
     */
    public static function check_request(
        stdClass $quiz,
        string $url,
        ?string $confighash,
        ?string $browserhash,
        string $useragent
    ): ?string {
        if (!self::is_required($quiz)) {
            return null;
        }
        $mode = (int) $quiz->sebmode;
        if ($mode === self::MODE_CLIENT && strpos($useragent, 'SEB') === false) {
            return self::REASON_NOTSEB;
        }
        if ($mode === self::MODE_UPLOAD && !self::check_key((string) ($quiz->sebconfigkey ?? ''), $confighash, $url)) {
            return $confighash === null && $browserhash === null ? self::REASON_NOTSEB : self::REASON_CONFIGKEY;
        }
        $browserkeys = self::parse_browser_keys((string) ($quiz->sebbrowserkeys ?? ''));
        if ($browserkeys) {
            $match = false;
            foreach ($browserkeys as $key) {
                $match = self::check_key($key, $browserhash, $url) || $match;
            }
            if (!$match) {
                return $browserhash === null && $mode === self::MODE_CLIENT ? self::REASON_NOTSEB : self::REASON_BROWSERKEY;
            }
        }
        return null;
    }

    /**
     * Checks whether the current request may use a quiz, and if it may, opens the quiz to this session.
     *
     * The session is checked first; otherwise the request headers, against the URL of this request.
     *
     * @param stdClass $quiz The quiz record.
     * @param context_module $context The book context.
     * @return string|null Why access is refused, one of the REASON constants, or null if it is allowed.
     */
    public static function check_access(stdClass $quiz, context_module $context): ?string {
        global $FULLME, $CFG;
        if (!self::is_required($quiz) || self::can_bypass($context) || self::has_session_access((int) $quiz->id)) {
            return null;
        }
        $url = empty($FULLME) ? $CFG->wwwroot : strtok($FULLME, '#');
        $reason = self::check_request(
            $quiz,
            $url,
            self::get_header(self::CONFIG_KEY_HEADER),
            self::get_header(self::BROWSER_KEY_HEADER),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        if ($reason === null) {
            self::grant_session_access((int) $quiz->id);
        }
        return $reason;
    }

    /**
     * Returns a request header, if it was sent.
     *
     * @param string $name The $_SERVER key of the header.
     * @return string|null
     */
    protected static function get_header(string $name): ?string {
        return isset($_SERVER[$name]) ? trim((string) $_SERVER[$name]) : null;
    }

    /**
     * Returns whether this session has passed the SEB checks of a quiz.
     *
     * @param int $quizid The quiz id.
     * @return bool
     */
    public static function has_session_access(int $quizid): bool {
        global $SESSION;
        return !empty($SESSION->{self::SESSIONKEY}[$quizid]);
    }

    /**
     * Opens a quiz to this session, once a request has passed its SEB checks.
     *
     * @param int $quizid The quiz id.
     * @return void
     */
    public static function grant_session_access(int $quizid): void {
        global $SESSION;
        $access = $SESSION->{self::SESSIONKEY} ?? [];
        $access[$quizid] = true;
        $SESSION->{self::SESSIONKEY} = $access;
    }

    /**
     * Closes a quiz to this session, for example once an attempt is submitted, so the next request is checked again.
     *
     * @param int $quizid The quiz id.
     * @return void
     */
    public static function clear_session_access(int $quizid): void {
        global $SESSION;
        if (isset($SESSION->{self::SESSIONKEY})) {
            unset($SESSION->{self::SESSIONKEY}[$quizid]);
        }
    }

    /**
     * Returns a quiz's uploaded configuration file.
     *
     * @param context_module $context The book context.
     * @param int $quizid The quiz id.
     * @return \stored_file|null
     */
    public static function get_config_file(context_module $context, int $quizid): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            $context->id,
            'mod_interactivebook',
            self::FILEAREA,
            $quizid,
            'id',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Saves a quiz's configuration file from a draft area, or from a string, and returns its Config Key.
     *
     * @param context_module $context The book context.
     * @param int $quizid The quiz id.
     * @param int|null $draftitemid A draft area holding the file, or null to use $xml.
     * @param string|null $xml The file's contents, when there is no draft area.
     * @return string The Config Key, or '' if there is no file.
     * @throws \moodle_exception If the file is not a valid configuration.
     */
    public static function save_config(context_module $context, int $quizid, ?int $draftitemid, ?string $xml = null): string {
        if ($draftitemid !== null) {
            file_save_draft_area_files(
                $draftitemid,
                $context->id,
                'mod_interactivebook',
                self::FILEAREA,
                $quizid,
                self::file_options()
            );
        } else if ($xml !== null) {
            $fs = get_file_storage();
            $fs->delete_area_files($context->id, 'mod_interactivebook', self::FILEAREA, $quizid);
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_interactivebook',
                'filearea' => self::FILEAREA,
                'itemid' => $quizid,
                'filepath' => '/',
                'filename' => 'config.seb',
            ], $xml);
        }
        $file = self::get_config_file($context, $quizid);
        return $file ? self::generate_config_key($file->get_content()) : '';
    }

    /**
     * Deletes a quiz's configuration file.
     *
     * @param context_module $context The book context.
     * @param int $quizid The quiz id.
     * @return void
     */
    public static function delete_config(context_module $context, int $quizid): void {
        get_file_storage()->delete_area_files($context->id, 'mod_interactivebook', self::FILEAREA, $quizid);
    }

    /**
     * Returns the file manager options for the configuration file.
     *
     * @return array
     */
    public static function file_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => ['.seb']];
    }

    /**
     * Returns the URL that downloads a quiz's configuration file.
     *
     * @param context_module $context The book context.
     * @param stdClass $quiz The quiz record.
     * @param bool $seb True for a seb:// or sebs:// URL, which opens Safe Exam Browser with the configuration.
     * @return \moodle_url
     */
    public static function config_url(context_module $context, stdClass $quiz, bool $seb): \moodle_url {
        $url = new \moodle_url('/mod/interactivebook/seb.php', ['id' => $context->instanceid, 'itemid' => $quiz->itemid]);
        if ($seb) {
            $url->set_scheme(is_https() ? 'sebs' : 'seb');
        }
        return $url;
    }

    /**
     * Returns the link to download Safe Exam Browser: the core rule's setting if it has one.
     *
     * @return string
     */
    public static function download_link(): string {
        $link = (string) get_config('quizaccess_seb', 'downloadlink');
        return $link !== '' ? $link : 'https://safeexambrowser.org/download_en.html';
    }
}
