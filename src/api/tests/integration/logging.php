<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/http.php';
require_once __DIR__ . '/../../src/log.php';

function assertLogging(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum-logging-' . bin2hex(random_bytes(6));
$logFile = $root . DIRECTORY_SEPARATOR . 'museum.jsonl';
mkdir($root, 0750, true);
putenv('MUSEUM_LOG_FILE=' . $logFile);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/api/v1/exponate/index.php?_path=17&token=secret';
$_SERVER['REMOTE_ADDR'] = '192.0.2.44';
$_SERVER['HTTP_X_REQUEST_ID'] = 'logging-test-request';

try {
    museum_log_event('warn', 'internal_server_error', [
        'actor_id' => 12,
        'status' => 500,
        'password' => 'secret-password',
        'Authorization' => 'Bearer secret-token',
        'email' => 'person@example.invalid',
        'message' => 'Contact person@example.invalid; ' . str_repeat('x', 2000),
        'nested' => ['cookie' => 'session-secret', 'count' => 3],
    ]);

    $raw = (string) file_get_contents($logFile);
    assertLogging(!str_contains($raw, '192.0.2.44'), 'IP address leaked into log');
    assertLogging(!str_contains($raw, 'token=secret') && !str_contains($raw, '?_path='), 'Query string leaked into log');
    assertLogging(!str_contains($raw, 'secret-password') && !str_contains($raw, 'secret-token'), 'Secret leaked into log');
    assertLogging(!str_contains($raw, 'person@example.invalid'), 'Email address leaked into log');
    $entry = json_decode(trim($raw), true, 32, JSON_THROW_ON_ERROR);
    assertLogging($entry['version'] === 1 && $entry['request_id'] === 'logging-test-request', 'Required log fields are missing');
    assertLogging($entry['route'] === '/api/v1/exponate/index.php' && $entry['level'] === 'warning', 'Route or level normalization failed');
    assertLogging($entry['actor_id'] === 12 && $entry['status'] === 500, 'Top-level actor or status missing');
    clearstatcache(true, $logFile . '.lock');
    $lockMode = fileperms($logFile . '.lock');
    assertLogging($lockMode !== false && ($lockMode & 0777) === 0640, 'Logger lock file does not have exact mode 0640');

    $public = museum_log_recent_events();
    assertLogging(count($public) === 1, 'Recent event was not read');
    assertLogging(!array_key_exists('message', $public[0]['context'] ?? []), 'Unknown context reached admin result');
    assertLogging(!array_key_exists('trace', $public[0]['context'] ?? []), 'Trace reached admin result');

    $futureEvent = json_encode([
        'version' => 1, 'ts' => gmdate('c'), 'level' => 'info',
        'event' => 'future_maintenance_event', 'request_id' => 'future-event-test',
    ], JSON_THROW_ON_ERROR);
    assertLogging((museum_log_public_event($futureEvent)['event'] ?? null) === 'future_maintenance_event', 'A new valid event name disappeared from the admin result');
    $invalidEvent = str_replace('future_maintenance_event', 'invalid event!', $futureEvent);
    assertLogging(museum_log_public_event($invalidEvent) === null, 'An invalid event name reached the admin result');

    touch($logFile, time() - 86400);
    museum_log_event('info', 'auth_login', ['actor_id' => 12]);
    $archives = array_values(array_filter(glob($logFile . '.*') ?: [], static fn (string $path): bool => preg_match(museum_log_archive_pattern($logFile), basename($path)) === 1));
    assertLogging(count($archives) === 1, 'Daily rotation did not create exactly one matching archive');
    assertLogging(count(file($logFile, FILE_IGNORE_NEW_LINES) ?: []) === 1, 'New log does not contain exactly the post-rotation event');

    $worker = $root . DIRECTORY_SEPARATOR . 'writer.php';
    file_put_contents($worker, '<?php putenv(' . var_export('MUSEUM_LOG_FILE=' . $logFile, true) . '); require ' . var_export(__DIR__ . '/../../src/log.php', true) . '; for ($i = 0; $i < 25; $i++) { museum_log_event("info", "auth_login", ["actor_id" => $i + 1]); }');
    $processes = [];
    for ($i = 0; $i < 4; $i++) {
        $process = proc_open([PHP_BINARY, $worker], [['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        assertLogging(is_resource($process), 'Parallel writer could not be started');
        $processes[] = [$process, $pipes];
    }
    foreach ($processes as [$process, $pipes]) {
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        assertLogging(proc_close($process) === 0, 'Parallel writer failed');
    }
    assertLogging(count(file($logFile, FILE_IGNORE_NEW_LINES) ?: []) === 101, 'Parallel writers lost or duplicated log lines');

    $exceptionChild = $root . DIRECTORY_SEPARATOR . 'exception.php';
    file_put_contents($exceptionChild, '<?php putenv(' . var_export('MUSEUM_LOG_FILE=' . $logFile, true) . '); require ' . var_export(__DIR__ . '/../../src/log.php', true) . '; throw new RuntimeException("expected child failure");');
    $exceptionProcess = proc_open([PHP_BINARY, $exceptionChild], [['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']], $exceptionPipes);
    assertLogging(is_resource($exceptionProcess), 'Exception child could not be started');
    foreach ($exceptionPipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
    assertLogging(proc_close($exceptionProcess) !== 0, 'Unhandled exception incorrectly exited successfully');
    $unhandled = array_filter(file($logFile, FILE_IGNORE_NEW_LINES) ?: [], static function (string $line): bool {
        $entry = json_decode($line, true);
        return is_array($entry) && ($entry['event'] ?? null) === 'unhandled_exception';
    });
    assertLogging(count($unhandled) === 1, 'Unhandled exception was not logged exactly once');

    $oldArchive = $logFile . '.20200101_000000';
    $unrelated = $logFile . '.unrelated';
    file_put_contents($oldArchive, "old\n"); touch($oldArchive, time() - 40 * 86400);
    file_put_contents($unrelated, "keep\n"); touch($unrelated, time() - 40 * 86400);
    museum_log_cleanup_old_archives($logFile);
    assertLogging(!file_exists($oldArchive) && file_exists($unrelated), 'Retention removed wrong files or kept an old archive');

    $status = museum_log_status();
    assertLogging($status['enabled'] && $status['readable'] && $status['writable'], 'Enabled logger status is incorrect');

    // Eine Provider-Sperre wie open_basedir darf keine Warnung vor das JSON
    // des Admin-Endpunkts schreiben. Der konfigurierte Pfad bleibt erkennbar
    // aktiviert, wird aber korrekt als nicht les-/schreibbar gemeldet.
    $blockedFile = $root . '-outside' . DIRECTORY_SEPARATOR . 'museum.jsonl';
    putenv('MUSEUM_LOG_FILE=' . $blockedFile);
    ini_set('display_errors', '1');
    ini_set('open_basedir', $root);
    ob_start();
    $blockedStatus = museum_log_status();
    $blockedEvents = museum_log_recent_events();
    museum_log_event('error', 'blocked_path_test');
    $warnings = (string) ob_get_clean();
    assertLogging($warnings === '', 'Blocked logger path emitted output into the API response');
    assertLogging($blockedStatus['enabled'] && !$blockedStatus['readable'] && !$blockedStatus['writable'], 'Blocked logger status is incorrect');
    assertLogging($blockedEvents === [], 'Blocked logger path returned events');
    fwrite(STDOUT, "Logging integration checks passed\n");
} finally {
    putenv('MUSEUM_LOG_FILE');
    foreach (glob($root . DIRECTORY_SEPARATOR . '*') ?: [] as $path) { if (is_file($path)) { @unlink($path); } }
    @rmdir($root);
}
