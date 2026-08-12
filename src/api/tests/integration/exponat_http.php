<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';

function assertExponatHttp(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: mixed} */
function exponatHttpRequest(string $url, string $cookieJar, string $method = 'GET', ?array $body = null, array $headers = []): array
{
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('curl could not be initialized');
    }
    $requestHeaders = ['Accept: application/json'];
    if ($body !== null) {
        $requestHeaders[] = 'Content-Type: application/json';
    }
    foreach ($headers as $name => $value) {
        $requestHeaders[] = $name . ': ' . $value;
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($raw)) {
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    $decoded = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    return ['status' => $status, 'body' => $decoded];
}

$config = museum_database_config();
assertExponatHttp($config['name'] === 'museum_v2', 'Integration test requires museum_v2');
$pdo = museum_create_pdo($config);
$suffix = bin2hex(random_bytes(6));
$username = 'http_' . $suffix;
$password = 'Http-Test-' . $suffix;
$cookieJar = tempnam(sys_get_temp_dir(), 'museum-http-cookie-');
$serverLog = tempnam(sys_get_temp_dir(), 'museum-http-server-');
assertExponatHttp(is_string($cookieJar) && is_string($serverLog), 'Temporary files could not be created');
$port = random_int(18100, 18999);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;
$exponatId = null;
$duplicateId = null;
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, anzeigename, rolle) VALUES (:name, :hash, 'HTTP-Test', 'admin')"
    )->execute(['name' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $serverLog, 'a'],
        2 => ['file', $serverLog, 'a'],
    ];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertExponatHttp(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $health = exponatHttpRequest($baseUrl . '/kataloge/index.php?_path=standorte', $cookieJar);
            $ready = $health['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertExponatHttp($ready, 'Temporary HTTP server did not become ready');

    $login = exponatHttpRequest($baseUrl . '/auth/index.php?_path=login', $cookieJar, 'POST', [
        'username' => $username,
        'password' => $password,
    ]);
    assertExponatHttp($login['status'] === 200 && $login['body']['role'] === 'admin', 'Login failed');
    $csrf = exponatHttpRequest($baseUrl . '/auth/index.php?_path=csrf-token', $cookieJar);
    assertExponatHttp($csrf['status'] === 200 && is_string($csrf['body']['csrf_token'] ?? null), 'CSRF request failed');
    $csrfHeaders = ['X-CSRF-Token' => $csrf['body']['csrf_token']];

    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_abzeichen'")->fetchColumn();
    $created = exponatHttpRequest($baseUrl . '/exponate/index.php', $cookieJar, 'POST', [
        'detailtyp_id' => $detailtypId,
        'bezeichnung' => 'HTTP-Integration ' . $suffix,
        'detail' => ['hat_etui' => true],
    ], $csrfHeaders);
    assertExponatHttp($created['status'] === 201 && (int) $created['body']['version'] === 1, 'HTTP create failed');
    $exponatId = (int) $created['body']['id'];

    $duplicated = exponatHttpRequest(
        $baseUrl . '/exponate/index.php?_path=' . $exponatId . '/duplizieren',
        $cookieJar,
        'POST',
        [],
        $csrfHeaders
    );
    assertExponatHttp(
        $duplicated['status'] === 201
        && (int) $duplicated['body']['id'] !== $exponatId
        && (int) $duplicated['body']['detailtyp_id'] === $detailtypId
        && $duplicated['body']['erfassungs_status'] === 'entwurf'
        && $duplicated['body']['detail']['hat_etui'] === null,
        'HTTP duplicate failed'
    );
    $duplicateId = (int) $duplicated['body']['id'];

    $updated = exponatHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId, $cookieJar, 'PATCH', [
        'version' => 1,
        'bezeichnung' => 'HTTP-Integration aktualisiert ' . $suffix,
        'wert' => ['betrag_eur' => '125.50', 'bewertungsjahr' => 2026],
    ], $csrfHeaders);
    assertExponatHttp(
        $updated['status'] === 200
        && (int) $updated['body']['version'] === 2
        && (string) $updated['body']['wert']['betrag_eur'] === '125.50',
        'HTTP update with value history failed'
    );

    $conflict = exponatHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId, $cookieJar, 'PATCH', [
        'version' => 1,
        'bezeichnung' => 'Veraltete Fassung',
    ], $csrfHeaders);
    assertExponatHttp(
        $conflict['status'] === 409
        && $conflict['body']['error'] === 'version_conflict'
        && (int) $conflict['body']['current']['version'] === 2,
        'HTTP version conflict failed'
    );

    $deleted = exponatHttpRequest(
        $baseUrl . '/exponate/index.php?_path=' . $exponatId,
        $cookieJar,
        'DELETE',
        null,
        $csrfHeaders + ['If-Match' => '"2"']
    );
    assertExponatHttp($deleted['status'] === 204, 'HTTP soft delete failed');
    $check = $pdo->query('SELECT version, deleted_at FROM exponat WHERE id = ' . $exponatId)->fetch();
    assertExponatHttp(is_array($check) && (int) $check['version'] === 3 && $check['deleted_at'] !== null, 'Soft delete was not persisted');
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if (is_int($exponatId) && $exponatId > 0) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exponatId]);
    }
    if (is_int($duplicateId) && $duplicateId > 0) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $duplicateId]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername = :name')->execute(['name' => $username]);
    $restoreNumber = $pdo->prepare(
        "UPDATE nummernkreis SET letzter_wert = :previous WHERE kreis = CONCAT('objekt-', YEAR(CURDATE())) "
        . 'AND letzter_wert = :consumed'
    );
    $restoreNumber->execute(['previous' => $previousNumber, 'consumed' => $previousNumber + 2]);
    @unlink($cookieJar);
    @unlink($serverLog);
}

fwrite(STDOUT, "Exhibit HTTP integration OK: login, CSRF, create, duplicate, value history, conflict and soft delete\n");
