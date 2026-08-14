<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/storage.php';

function assertWebDavDownload(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$directory = sys_get_temp_dir() . '/museum-webdav-download-' . bin2hex(random_bytes(6));
$router = $directory . '/router.php';
$counter = $directory . '/flaky-count.txt';
$serverLog = $directory . '/server.log';
$target = $directory . '/target.bin';
$process = null;

try {
    assertWebDavDownload(mkdir($directory, 0775, true), 'Could not create WebDAV test directory');
$routerCode = <<<'PHP'
<?php
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'PROPFIND' && $path === '/museum/slow.bin') {
    usleep(1500000);
    http_response_code(207);
    header('Content-Type: application/xml');
    echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:"></d:multistatus>';
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'PROPFIND' && $path === '/museum') {
    http_response_code(207);
    header('Content-Type: application/xml');
    echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:"><d:response><d:propstat><d:prop><d:quota-used-bytes>2147483648</d:quota-used-bytes><d:quota-available-bytes>8589934592</d:quota-available-bytes></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'PROPFIND' && $path === '/museum/good.bin') {
    http_response_code(207);
    header('Content-Type: application/xml');
    echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:"><d:response><d:propstat><d:prop><d:getcontentlength>11</d:getcontentlength><d:getlastmodified>Fri, 14 Aug 2026 12:00:00 GMT</d:getlastmodified></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
    return;
}
if ($path === '/museum/good.bin') {
    header('Content-Type: application/octet-stream');
    echo 'webdav-good';
    return;
}
if ($path === '/museum/flaky.bin') {
    $counter = (string) getenv('MUSEUM_WEBDAV_TEST_COUNTER');
    $attempt = is_file($counter) ? (int) file_get_contents($counter) : 0;
    file_put_contents($counter, (string) ($attempt + 1));
    if ($attempt === 0) {
        http_response_code(503);
        echo 'retry';
        return;
    }
    echo 'webdav-after-retry';
    return;
}
http_response_code(404);
echo 'missing';
PHP;
    assertWebDavDownload(file_put_contents($router, $routerCode) !== false, 'Could not write WebDAV router');
    $port = random_int(19900, 20799);
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $environment = ['MUSEUM_WEBDAV_TEST_COUNTER' => $counter] + getenv();
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $router], $descriptors, $pipes, $directory, $environment);
    assertWebDavDownload(is_resource($process), 'Could not start WebDAV test server');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        $probe = @file_get_contents('http://127.0.0.1:' . $port . '/museum/good.bin');
        if ($probe === 'webdav-good') { $ready = true; break; }
    }
    assertWebDavDownload($ready, 'WebDAV test server did not become ready');

    $storage = new WebDavStorage([
        'base_url' => 'http://127.0.0.1:' . $port,
        'root' => 'museum',
        'user' => 'test',
        'pass' => 'test',
        'timeout' => 2,
        'retries' => 1,
        'retry_delay_ms' => 0,
    ]);
    assertWebDavDownload($storage->copyToFile('good.bin', $target), 'WebDAV download returned false');
    assertWebDavDownload(file_get_contents($target) === 'webdav-good', 'WebDAV download bytes are incorrect');
    $metadata = $storage->metadata('good.bin');
    assertWebDavDownload(is_array($metadata) && $metadata['size'] === 11 && $metadata['modified_at'] > 0, 'WebDAV metadata is incorrect');
    assertWebDavDownload($storage->metadata('missing.bin') === null, 'WebDAV metadata did not map 404 to null');
    assertWebDavDownload(!$storage->copyToFile('missing.bin', $target), 'WebDAV 404 was not returned as false');
    assertWebDavDownload(!is_file($target), 'WebDAV 404 left a target file');
    assertWebDavDownload($storage->copyToFile('flaky.bin', $target), 'Retryable WebDAV download failed');
    assertWebDavDownload(file_get_contents($target) === 'webdav-after-retry', 'Retry kept bytes from the failed response');
    assertWebDavDownload((int) file_get_contents($counter) === 2, 'WebDAV download was not retried exactly once');
    $quota = $storage->quota();
    assertWebDavDownload($quota === [
        'used_bytes' => 2147483648,
        'available_bytes' => 8589934592,
        'capacity_bytes' => 10737418240,
    ], 'WebDAV quota properties were not parsed correctly');

    $deadlineFailed = false;
    $deadlineStart = microtime(true);
    try {
        $storage->metadata('slow.bin', microtime(true) + 0.15);
    } catch (RuntimeException) {
        $deadlineFailed = true;
    }
    $deadlineDuration = microtime(true) - $deadlineStart;
    assertWebDavDownload($deadlineFailed, 'Slow WebDAV metadata ignored the maintenance deadline');
    assertWebDavDownload($deadlineDuration < 0.8, 'WebDAV metadata exceeded the remaining maintenance time');

    fwrite(STDOUT, "WebDAV download, quota and deadline integration checks passed\n");
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    foreach ([$target, $counter, $router, $serverLog] as $file) { @unlink($file); }
    @rmdir($directory);
}
