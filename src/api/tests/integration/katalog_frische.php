<?php
declare(strict_types=1);

/**
 * Kap. 17.2: "Ein neu angelegter Wert erscheint sofort im Dropdown."
 *
 * Dieser Test deckt den Weg ueber HTTP ab, nicht nur das Repository. Er ist
 * entstanden, weil der Katalogendpunkt `Cache-Control: public, max-age=86400`
 * gesendet hat: die Datenbank war korrekt, aber der Browser fragte einen Tag
 * lang nicht mehr nach und zeigte in der Erfassungsmaske weiter den alten
 * Namen.
 */

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/testumgebung.php';

function assertFrische(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, headers: array<string, string>, body: mixed} */
function frischeRequest(string $url, string $cookieJar, string $method = 'GET', ?array $body = null, array $headers = []): array
{
    $handle = curl_init($url);
    $requestHeaders = ['Accept: application/json'];
    if ($body !== null) {
        $requestHeaders[] = 'Content-Type: application/json';
    }
    foreach ($headers as $name => $value) {
        $requestHeaders[] = $name . ': ' . $value;
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    curl_close($handle);
    assertFrische(is_string($raw), 'HTTP request failed for ' . $url);

    $parsed = [];
    foreach (explode("\r\n", substr($raw, 0, $headerSize)) as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $parsed[strtolower(trim($name))] = trim($value);
        }
    }
    $payload = substr($raw, $headerSize);
    return [
        'status' => $status,
        'headers' => $parsed,
        'body' => $payload === '' ? null : json_decode($payload, true, 512, JSON_THROW_ON_ERROR),
    ];
}

museum_test_bremse_zuruecksetzen();

$config = museum_database_config();
assertFrische($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = bin2hex(random_bytes(6));
$username = 'cat_' . $suffix;
$password = 'Catalog-Test-' . $suffix;
$cookieJar = tempnam(sys_get_temp_dir(), 'museum-catalog-cookie-');
$serverLog = tempnam(sys_get_temp_dir(), 'museum-catalog-server-');
$port = random_int(19200, 19390);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;
$standortId = null;

try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Katalog-Test', 'admin')"
    )->execute(['name' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);

    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertFrische(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $ready = frischeRequest($baseUrl . '/kataloge/index.php?_path=standorte', $cookieJar)['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertFrische($ready, 'Temporary HTTP server did not become ready');

    $listUrl = $baseUrl . '/kataloge/index.php?_path=zuordnungen';

    // 1) Der Endpunkt darf keine feste Haltbarkeit setzen.
    $erst = frischeRequest($listUrl, $cookieJar);
    assertFrische($erst['status'] === 200, 'Catalog list did not answer 200');
    $cacheControl = $erst['headers']['cache-control'] ?? '';
    assertFrische($cacheControl !== '', 'Catalog list sent no Cache-Control header');
    assertFrische(
        !preg_match('/max-age=([1-9]\d*)/', $cacheControl),
        'Catalog list still sets a positive max-age (' . $cacheControl . ') - renamed values would stay stale'
    );
    assertFrische(
        str_contains($cacheControl, 'no-cache') || str_contains($cacheControl, 'must-revalidate'),
        'Catalog list does not force revalidation: ' . $cacheControl
    );

    // 2) Unveraendert muss weiterhin billig sein: ETag -> 304.
    $etag = $erst['headers']['etag'] ?? '';
    assertFrische($etag !== '', 'Catalog list sent no ETag');
    $unveraendert = frischeRequest($listUrl, $cookieJar, 'GET', null, ['If-None-Match' => $etag]);
    assertFrische($unveraendert['status'] === 304, 'Unchanged catalog list did not answer 304');

    // 3) Nach einer Umbenennung muss derselbe ETag ungueltig sein und die
    //    Liste sofort den neuen Namen tragen.
    $login = frischeRequest($baseUrl . '/auth/index.php?_path=login', $cookieJar, 'POST', [
        'username' => $username, 'password' => $password,
    ]);
    assertFrische($login['status'] === 200, 'Login failed');
    $csrf = frischeRequest($baseUrl . '/auth/index.php?_path=csrf-token', $cookieJar);
    $csrfHeaders = ['X-CSRF-Token' => $csrf['body']['csrf_token']];

    $standortId = (int) $pdo->query("SELECT id FROM katalog_standort ORDER BY id LIMIT 1")->fetchColumn();
    $alterName = (string) $pdo->query('SELECT bezeichnung FROM katalog_standort WHERE id = ' . $standortId)->fetchColumn();
    $neuerName = 'Frischetest ' . $suffix;

    $standortUrl = $baseUrl . '/kataloge/index.php?_path=standorte';
    $vorher = frischeRequest($standortUrl, $cookieJar);
    $standortEtag = $vorher['headers']['etag'] ?? '';

    $umbenannt = frischeRequest(
        $baseUrl . '/kataloge/index.php?_path=standorte/' . $standortId,
        $cookieJar,
        'PATCH',
        ['bezeichnung' => $neuerName],
        $csrfHeaders
    );
    assertFrische($umbenannt['status'] === 200, 'Rename failed with HTTP ' . $umbenannt['status']);

    $nachher = frischeRequest($standortUrl, $cookieJar, 'GET', null, ['If-None-Match' => $standortEtag]);
    assertFrische($nachher['status'] === 200, 'Renamed catalog still answered 304 - the change would stay invisible');
    $namen = array_column(is_array($nachher['body']) ? $nachher['body'] : [], 'bezeichnung');
    assertFrische(in_array($neuerName, $namen, true), 'Renamed value did not appear in the list');
    assertFrische(!in_array($alterName, $namen, true), 'Old name is still in the list');

    // Zuruecksetzen und pruefen, dass auch das sofort sichtbar ist.
    $zurueck = frischeRequest(
        $baseUrl . '/kataloge/index.php?_path=standorte/' . $standortId,
        $cookieJar,
        'PATCH',
        ['bezeichnung' => $alterName],
        $csrfHeaders
    );
    assertFrische($zurueck['status'] === 200, 'Reset failed');
    $endstand = array_column(frischeRequest($standortUrl, $cookieJar)['body'], 'bezeichnung');
    assertFrische(in_array($alterName, $endstand, true), 'Reset did not become visible');
} finally {
    if ($standortId !== null && isset($alterName)) {
        $pdo->prepare('UPDATE katalog_standort SET bezeichnung = :name WHERE id = :id')
            ->execute(['name' => $alterName, 'id' => $standortId]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername = :name')->execute(['name' => $username]);
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    foreach ([$cookieJar, $serverLog] as $file) {
        if (is_string($file) && is_file($file)) {
            @unlink($file);
        }
    }
}

fwrite(STDOUT, "Catalog freshness OK: revalidation instead of max-age, 304 when unchanged, rename visible at once\n");
