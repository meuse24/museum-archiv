<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/http.php';

function assertRateLimit(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$scope = 'integration_rate_limit_' . bin2hex(random_bytes(8));
$ip = '127.0.0.42';
$bucketFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_rl_' . sha1($scope . '|' . $ip) . '.json';
$childScript = tempnam(sys_get_temp_dir(), 'museum-rate-limit-');
assertRateLimit(is_string($childScript), 'Temporary child script could not be created');

$previousLimit = getenv('MUSEUM_RATE_LIMIT_PER_MINUTE');
$previousWindow = getenv('MUSEUM_RATE_LIMIT_WINDOW_SECONDS');

try {
    putenv('MUSEUM_RATE_LIMIT_PER_MINUTE=2');
    putenv('MUSEUM_RATE_LIMIT_WINDOW_SECONDS=60');
    $_SERVER['REMOTE_ADDR'] = $ip;

    museum_apply_rate_limit($scope);
    museum_apply_rate_limit($scope);

    $httpFile = realpath(__DIR__ . '/../../src/http.php');
    assertRateLimit(is_string($httpFile), 'HTTP helper path could not be resolved');
    $script = sprintf(
        <<<'PHP'
<?php
declare(strict_types=1);
putenv('MUSEUM_RATE_LIMIT_PER_MINUTE=2');
putenv('MUSEUM_RATE_LIMIT_WINDOW_SECONDS=60');
$_SERVER['REMOTE_ADDR'] = %s;
require %s;
register_shutdown_function(static function (): void {
    echo "\n__STATUS__=" . http_response_code();
});
museum_apply_rate_limit(%s);
echo "unexpectedly_allowed";
PHP,
        var_export($ip, true),
        var_export($httpFile, true),
        var_export($scope, true)
    );
    assertRateLimit(file_put_contents($childScript, $script) !== false, 'Child script could not be written');

    $process = proc_open(
        [PHP_BINARY, $childScript],
        [
            0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes
    );
    assertRateLimit(is_resource($process), 'Rate-limit child process could not be started');
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    assertRateLimit($exitCode === 0, 'Rate-limit child failed: ' . trim((string) $stderr));
    assertRateLimit(!str_contains((string) $stdout, 'unexpectedly_allowed'), 'Third request was not rejected');
    assertRateLimit(str_contains((string) $stdout, '"error":"rate_limited"'), 'Rate-limit error payload is missing');
    assertRateLimit(str_contains((string) $stdout, '__STATUS__=429'), 'Rate-limit response status is not 429');

    $payloadText = trim(strtok((string) $stdout, "\n"));
    $payload = json_decode($payloadText, true, 512, JSON_THROW_ON_ERROR);
    assertRateLimit(isset($payload['retry_after']) && $payload['retry_after'] >= 1 && $payload['retry_after'] <= 60, 'Retry interval is invalid');

    fwrite(STDOUT, "Generic rate-limit integration checks passed\n");
} finally {
    @unlink($bucketFile);
    @unlink($childScript);
    $previousLimit === false ? putenv('MUSEUM_RATE_LIMIT_PER_MINUTE') : putenv('MUSEUM_RATE_LIMIT_PER_MINUTE=' . $previousLimit);
    $previousWindow === false ? putenv('MUSEUM_RATE_LIMIT_WINDOW_SECONDS') : putenv('MUSEUM_RATE_LIMIT_WINDOW_SECONDS=' . $previousWindow);
}
