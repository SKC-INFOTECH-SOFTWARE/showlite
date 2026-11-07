<?php
/**
 * Application error log. Loaded first by config/db.php and config/session.php, so it covers
 * every page and endpoint.
 *
 *   - PHP warnings / notices / deprecations are recorded and the page carries on exactly as
 *     before (nothing is shown to the user).
 *   - Uncaught exceptions and fatal errors are recorded and the user gets a friendly page (or
 *     a JSON message for AJAX) with a reference number, e.g. ERR-1042.
 *   - app_log_exception($e) records an exception a page catches itself (database / PHP
 *     errors only - not the validation exceptions pages throw on purpose).
 *
 * Errors are grouped by fingerprint in app_errors, each occurrence in app_error_events
 * (event_id = the ERR-number). Written over a separate connection, so an error inside a
 * transaction survives its rollback. If the database can't be used, entries go to
 * logs/app_errors.log instead. Viewed on Security & Access > Audit Log > Error Log.
 */

if (defined('APP_ERROR_HANDLER')) {
    return;
}
define('APP_ERROR_HANDLER', 1);

require_once __DIR__ . '/db_config.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', dirname(__DIR__) . '/logs/php_errors.log');

final class AppErrorLog
{
    const FATALS = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    const SENSITIVE = '/pass|pwd|token|secret/i';

    private static $busy = false;       // re-entry guard
    private static $conn = null;        // own connection (false = unavailable this request)
    private static $seen = [];          // fingerprint => ['event_id', 'error_id', 'ref', 'count']
    private static $reserve = null;     // memory freed at shutdown, for out-of-memory fatals
    private static $failed = false;     // friendly output already sent

    public static function boot()
    {
        self::$reserve = str_repeat(' ', 32768);
        set_error_handler([self::class, 'onError']);
        set_exception_handler([self::class, 'onException']);
        register_shutdown_function([self::class, 'onShutdown']);
    }

    // ------------------------------------------------------------------ PHP hooks

    public static function onError($errno, $errstr, $errfile = '', $errline = 0)
    {
        if (!(error_reporting() & $errno)) {
            return false;                                   // silenced with @
        }
        if ($errno === E_USER_ERROR) {                      // stops the script, as PHP would
            self::record('fatal', $errstr, $errfile, $errline, self::trace(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 17), 1));
            return false;
        }
        $level = in_array($errno, [E_DEPRECATED, E_USER_DEPRECATED], true) ? 'deprecated'
            : (in_array($errno, [E_NOTICE, E_USER_NOTICE], true) ? 'notice' : 'warning');
        self::record($level, $errstr, $errfile, $errline, self::trace(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 17), 1));
        return true;                                        // carry on exactly as before
    }

    public static function onException($e)
    {
        $ref = self::record('exception', get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine(), self::trace($e->getTrace()));
        self::fail($ref);
    }

    public static function onShutdown()
    {
        self::$reserve = null;
        $err = error_get_last();
        if ($err && in_array($err['type'], self::FATALS, true)) {
            $ref = self::record('fatal', $err['message'], $err['file'], (int)$err['line'], '');
            self::fail($ref);
        }
        self::flush();
    }

    // ------------------------------------------------------------------ recording

    /** Records one error; returns its reference ("ERR-1042"), or null. Never throws. */
    public static function record($level, $message, $file, $line, $trace, $handled = false)
    {
        if (self::$busy) {
            return null;
        }
        self::$busy = true;
        try {
            $file = self::rel($file);
            $message = (string)$message;
            $normal = preg_replace(["/'[^']*'/", '/"[^"]*"/', '/\d+/'], ["'#'", '"#"', '#'], $message);
            $fp = md5("$level|$file|$line|$normal");
            if (isset(self::$seen[$fp])) {                  // same error again in this request
                self::$seen[$fp]['count']++;
                return self::$seen[$fp]['ref'];
            }
            $ctx = self::context();
            $stored = self::storeDb($fp, $level, $message, $file, (int)$line, $trace, $handled, $ctx)
                ?? self::storeFile($fp, $level, $message, $file, (int)$line, $trace, $handled, $ctx);
            self::$seen[$fp] = $stored + ['count' => 1];
            return $stored['ref'];
        } catch (Throwable $t) {
            return null;
        } finally {
            self::$busy = false;
        }
    }

    private static function storeDb($fp, $level, $message, $file, $line, $trace, $handled, $ctx)
    {
        $db = self::db();
        if (!$db) {
            return null;
        }
        try {
            $page = $ctx['page'];
            $stmt = $db->prepare("INSERT INTO app_errors (fingerprint, level, message, file, line, first_page, occurrences, first_seen, last_seen, status)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), NOW(), 'open')
                ON DUPLICATE KEY UPDATE occurrences = occurrences + 1, last_seen = NOW(),
                    regressed = IF(status = 'resolved', 1, regressed),
                    status = IF(status = 'resolved', 'open', status),
                    error_id = LAST_INSERT_ID(error_id)");
            $msg = mb_substr($message, 0, 2000);
            $stmt->bind_param("ssssis", $fp, $level, $msg, $file, $line, $page);
            $stmt->execute();
            $error_id = (int)$db->insert_id;
            $stmt->close();

            $h = $handled ? 1 : 0;
            $stmt = $db->prepare("INSERT INTO app_error_events (error_id, created_at, page, method, uri, request_data, user_id, username, ip, user_agent, trace, count_in_request, handled)
                VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");
            $stmt->bind_param("issssissssi", $error_id, $ctx['page'], $ctx['method'], $ctx['uri'], $ctx['request_data'],
                $ctx['user_id'], $ctx['username'], $ctx['ip'], $ctx['user_agent'], $trace, $h);
            $stmt->execute();
            $event_id = (int)$db->insert_id;
            $stmt->close();

            if (mt_rand(1, 100) === 1) {
                self::cleanup($db);
            }
            return ['event_id' => $event_id, 'error_id' => $error_id, 'ref' => 'ERR-' . $event_id];
        } catch (Throwable $t) {
            return null;                                    // e.g. tables not created yet
        }
    }

    private static function storeFile($fp, $level, $message, $file, $line, $trace, $handled, $ctx)
    {
        $ref = 'ERR-F' . strtoupper(substr(md5($fp . microtime()), 0, 6));
        $row = ['ref' => $ref, 'time' => date('Y-m-d H:i:s'), 'fingerprint' => $fp, 'level' => $level, 'message' => $message,
                'file' => $file, 'line' => $line, 'handled' => $handled, 'trace' => $trace] + $ctx;
        $dir = dirname(__DIR__) . '/logs';
        if (is_dir($dir)) {
            @file_put_contents("$dir/app_errors.log", json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        }
        return ['event_id' => null, 'error_id' => null, 'ref' => $ref];
    }

    /** Adds the repeat counts of errors seen more than once in this request. */
    private static function flush()
    {
        $db = null;
        foreach (self::$seen as $s) {
            if ($s['count'] > 1 && $s['event_id'] && ($db = $db ?: self::db())) {
                try {
                    $extra = $s['count'] - 1;
                    $db->query("UPDATE app_error_events SET count_in_request = {$s['count']} WHERE event_id = " . (int)$s['event_id']);
                    $db->query("UPDATE app_errors SET occurrences = occurrences + $extra WHERE error_id = " . (int)$s['error_id']);
                } catch (Throwable $t) {
                }
            }
        }
        self::$seen = [];
    }

    /** Keeps 90 days and at most 50 occurrences per error. */
    public static function cleanup($db = null)
    {
        $db = $db ?: self::db();
        if (!$db) {
            return;
        }
        try {
            $db->query("DELETE FROM app_error_events WHERE created_at < NOW() - INTERVAL 90 DAY");
            $db->query("DELETE e FROM app_error_events e JOIN (
                    SELECT event_id FROM (SELECT event_id, ROW_NUMBER() OVER (PARTITION BY error_id ORDER BY event_id DESC) AS rn
                                          FROM app_error_events) ranked WHERE rn > 50) old USING (event_id)");
        } catch (Throwable $t) {
        }
    }

    /** The logger's own connection, opened on first use. */
    private static function db()
    {
        if (self::$conn === null) {
            self::$conn = false;
            try {
                $db = mysqli_init();
                $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
                if (@$db->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME)) {
                    $db->set_charset('utf8mb4');
                    self::$conn = $db;
                }
            } catch (Throwable $t) {
            }
        }
        return self::$conn ?: null;
    }

    // ------------------------------------------------------------------ context

    private static function context()
    {
        $sess = session_status() === PHP_SESSION_ACTIVE ? $_SESSION : [];
        $cli = PHP_SAPI === 'cli' && empty($_SERVER['REQUEST_METHOD']);
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        if (($q = strpos($uri, '?')) !== false) {
            parse_str(substr($uri, $q + 1), $query);
            $uri = substr($uri, 0, $q) . '?' . http_build_query(self::mask($query));
        }
        $data = json_encode(array_filter(['get' => self::mask($_GET ?? []), 'post' => self::mask($_POST ?? [])]),
                            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($data) > 4096) {
            $data = substr($data, 0, 4080) . '...(cut)';
        }
        return [
            'page'         => basename((string)($_SERVER['PHP_SELF'] ?? $_SERVER['SCRIPT_NAME'] ?? '')),
            'method'       => $cli ? 'CLI' : substr((string)($_SERVER['REQUEST_METHOD'] ?? ''), 0, 10),
            'uri'          => mb_substr($uri, 0, 500),
            'request_data' => $data === '[]' ? null : $data,
            'user_id'      => isset($sess['user_id']) ? (int)$sess['user_id'] : null,
            'username'     => isset($sess['username']) ? mb_substr((string)$sess['username'], 0, 100) : null,
            'ip'           => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'user_agent'   => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ];
    }

    /** Masks secrets, shortens long values, limits size. */
    private static function mask($data, $depth = 0)
    {
        if (!is_array($data)) {
            return is_string($data) ? mb_substr($data, 0, 200) : $data;
        }
        $out = [];
        foreach (array_slice($data, 0, 50, true) as $k => $v) {
            $out[$k] = preg_match(self::SENSITIVE, (string)$k) ? '***' : ($depth < 3 ? self::mask($v, $depth + 1) : '...');
        }
        return $out;
    }

    public static function trace(array $frames, $skip = 0)
    {
        $lines = [];
        foreach (array_slice($frames, $skip, 15) as $i => $f) {
            $where = isset($f['file']) ? self::rel($f['file']) . ':' . ($f['line'] ?? '?') : '[internal]';
            $lines[] = "#$i $where " . ($f['class'] ?? '') . ($f['type'] ?? '') . ($f['function'] ?? '') . '()';
        }
        return implode("\n", $lines);
    }

    private static function rel($file)
    {
        $file = str_replace('\\', '/', (string)$file);
        $root = str_replace('\\', '/', dirname(__DIR__)) . '/';
        return stripos($file, $root) === 0 ? substr($file, strlen($root)) : $file;
    }

    // ------------------------------------------------------------------ friendly output

    private static function wantsJson()
    {
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
            || (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']))) {
            return true;
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'json') !== false) {
                return true;
            }
        }
        return function_exists('rbac_wants_json') && rbac_wants_json();
    }

    /** Ends the request with a friendly message carrying the reference number. */
    private static function fail($ref)
    {
        if (self::$failed) {
            return;
        }
        self::$failed = true;
        $ref = $ref ?: 'ERR-?';
        $message = "Something went wrong. Please try again or report reference $ref.";
        if (PHP_SAPI === 'cli' && empty($_SERVER['REQUEST_METHOD'])) {
            fwrite(STDERR, "Error ($ref) - see Security & Access > Audit Log > Error Log.\n");
            return;
        }
        $json = self::wantsJson();
        $payload = json_encode(['status' => 'error', 'success' => false, 'code' => 500, 'message' => $message]);
        if (!headers_sent()) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            http_response_code(500);
            if ($json) {
                header('Content-Type: application/json');
                echo $payload;
                return;
            }
            header('Content-Type: text/html; charset=utf-8');
            $error_ref = $ref;
            include dirname(__DIR__) . '/includes/error_page.php';
            return;
        }
        echo $json ? $payload
            : '<div style="margin:16px;padding:12px 16px;border:1px solid #fca5a5;background:#fef2f2;color:#991b1b;border-radius:8px;font:14px sans-serif">'
              . htmlspecialchars($message) . '</div>';
    }
}

/**
 * Records an exception a page caught itself. Only real faults are kept: database errors
 * (except duplicate entry 1062 and row-in-use 1451, which pages turn into friendly
 * messages) and PHP errors. Plain Exceptions thrown on purpose as validation messages are
 * ignored. Returns the reference number, or null.
 */
function app_log_exception(Throwable $e)
{
    if ($e instanceof mysqli_sql_exception) {
        if (in_array((int)$e->getCode(), [1062, 1451], true)) {
            return null;
        }
    } elseif (!($e instanceof Error)) {
        return null;
    }
    return AppErrorLog::record('exception', get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine(),
                               AppErrorLog::trace($e->getTrace()), true);
}

AppErrorLog::boot();
