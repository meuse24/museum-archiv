<?php
declare(strict_types=1);

function assertUploadsBlocked(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$uploads = dirname(__DIR__, 4) . '/uploads';
$name = '.http-access-probe-' . bin2hex(random_bytes(6)) . '.sql';
$path = $uploads . '/' . $name;
$secret = '-- Museum-Archiv Klartextprobe ' . bin2hex(random_bytes(12));

try {
    assertUploadsBlocked(file_put_contents($path, $secret) !== false, 'Could not create uploads access probe');
    $body = false; $status = 0; $error = '';
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $ch = curl_init('http://127.0.0.1/uploads/' . rawurlencode($name));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 200);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        if ($body !== false) { break; }
        usleep(100_000);
    }
    assertUploadsBlocked($body !== false, 'HTTP probe failed: ' . $error);
    assertUploadsBlocked($status === 403, 'Direct uploads access returned HTTP ' . $status . ' instead of 403');
    assertUploadsBlocked(!str_contains((string) $body, $secret), 'Direct uploads response exposed the probe contents');
    fwrite(STDOUT, "Apache uploads access checks passed: direct request is 403\n");
} finally {
    @unlink($path);
}
