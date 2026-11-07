<?php
/**
 * One-time (re-runnable) import of this project's PHP errors from Apache's error.log into the
 * application error log (app_errors), so errors from before the error log existed show up on
 * Security & Access > Audit Log > Error Log.
 *
 *   php tools/import_apache_errors.php [path-to-error.log]
 *
 * Grouped exactly like live errors (same fingerprint), with real first/last-seen times and
 * counts. Idempotent: the byte offset reached is stored in rbac_settings (error_import_offset),
 * so a rerun only reads lines added since; if the log was rotated (now smaller), it starts over.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
chdir(dirname(__DIR__));
require './config/db.php';

$log = $argv[1] ?? 'C:/xampp/apache/logs/error.log';
if (!is_readable($log)) {
    fwrite(STDERR, "Can't read $log\n");
    exit(1);
}
$root = str_replace('\\', '/', getcwd()) . '/';
$size = filesize($log);
$row = $conn->query("SELECT setting_value FROM rbac_settings WHERE setting_key = 'error_import_offset'")->fetch_assoc();
$offset = (int)($row['setting_value'] ?? 0);
if ($offset > $size) {
    $offset = 0;                                            // log rotated
}

$levels = ['Fatal error' => 'fatal', 'Parse error' => 'fatal', 'Warning' => 'warning', 'Notice' => 'notice', 'Deprecated' => 'deprecated'];
$groups = [];
$lines = 0;
$fh = fopen($log, 'rb');
fseek($fh, $offset);
while (($line = fgets($fh)) !== false) {
    // [Fri Jul 17 18:27:01.656630 2026] [php:error] ... PHP Fatal error:  <message> in C:\\...\\file.php:358\n...
    if (!preg_match('/^\[(\w{3} \w{3} +\d+ [\d:]+)\.\d+ (\d{4})\].*? PHP (Fatal error|Parse error|Warning|Notice|Deprecated):\s+(.*)$/', rtrim($line), $m)) {
        continue;
    }
    $text = str_replace(['\\\\', '\\n'], ['/', "\n"], $m[4]);           // escaped paths / newlines
    $text = preg_replace('/, referer: \S+$/', '', $text);
    if (!preg_match('#^(.*?) in ([A-Za-z]:/\S+?\.php)(?: on line |:)(\d+)#s', $text, $p)) {
        continue;
    }
    $file = str_replace('\\', '/', $p[2]);
    if (stripos($file, $root) !== 0) {
        continue;                                           // another project
    }
    $file = substr($file, strlen($root));
    $message = trim(preg_replace('/^PHP /', '', $p[1]));
    $level = $levels[$m[3]];
    if ($level === 'fatal' && strpos($message, 'Uncaught ') === 0) {
        $level = 'exception';
        $message = preg_replace('/^Uncaught /', '', $message);
    }
    $time = date('Y-m-d H:i:s', strtotime("$m[1] $m[2]"));
    $normal = preg_replace(["/'[^']*'/", '/"[^"]*"/', '/\d+/'], ["'#'", '"#"', '#'], $message);
    $fp = md5("$level|$file|{$p[3]}|$normal");
    $g = &$groups[$fp];
    $g = $g ?? ['level' => $level, 'message' => mb_substr($message, 0, 2000), 'file' => $file, 'line' => (int)$p[3], 'n' => 0, 'first' => $time, 'last' => $time];
    $g['n']++;
    $g['first'] = min($g['first'], $time);
    $g['last'] = max($g['last'], $time);
    unset($g);
    $lines++;
}
$new_offset = ftell($fh);
fclose($fh);

$stmt = $conn->prepare("INSERT INTO app_errors (fingerprint, level, message, file, line, first_page, occurrences, first_seen, last_seen, status, note)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', 'Imported from the Apache error log.')
    ON DUPLICATE KEY UPDATE occurrences = occurrences + VALUES(occurrences),
        first_seen = LEAST(first_seen, VALUES(first_seen)), last_seen = GREATEST(last_seen, VALUES(last_seen))");
foreach ($groups as $fp => $g) {
    $page = basename($g['file']);
    $stmt->bind_param("ssssisiss", $fp, $g['level'], $g['message'], $g['file'], $g['line'], $page, $g['n'], $g['first'], $g['last']);
    $stmt->execute();
}
$stmt->close();
$off = (string)$new_offset;
$st = $conn->prepare("INSERT INTO rbac_settings (setting_key, setting_value) VALUES ('error_import_offset', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
$st->bind_param("s", $off);
$st->execute();

echo "Read " . number_format($new_offset - $offset) . " bytes: $lines error line(s) from this project in " . count($groups) . " group(s).\n";
