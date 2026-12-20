<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/testumgebung.php';

function assertBerichtHttp(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: mixed} */
function berichtHttpRequest(string $url, string $cookieJar, string $method = 'GET', ?array $body = null, array $headers = []): array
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
    return ['status' => $status, 'body' => $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
}

museum_test_bremse_zuruecksetzen();

$config = museum_database_config();
assertBerichtHttp($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = bin2hex(random_bytes(6));
$username = 'rep_' . $suffix;
$password = 'Report-Test-' . $suffix;
$cookieJar = tempnam(sys_get_temp_dir(), 'museum-report-cookie-');
$serverLog = tempnam(sys_get_temp_dir(), 'museum-report-server-');
$anonymousJar = tempnam(sys_get_temp_dir(), 'museum-report-anon-');
assertBerichtHttp(is_string($cookieJar) && is_string($serverLog) && is_string($anonymousJar), 'Temporary files could not be created');
$port = random_int(19100, 19899);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;
$exponatId = null;
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Report-Test', 'admin')"
    )->execute(['name' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);

    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertBerichtHttp(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $health = berichtHttpRequest($baseUrl . '/kataloge/index.php?_path=standorte', $cookieJar);
            $ready = $health['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertBerichtHttp($ready, 'Temporary HTTP server did not become ready');

    // Schaetzwerte sind kein Besucherinhalt: ohne Sitzung muss jede Route
    // der Berichte und der Wertehistorie mit 401 antworten.
    foreach (['/berichte/index.php?_path=versicherung', '/berichte/index.php?_path=unvollstaendig', '/berichte/index.php?_path=konsistenz'] as $guarded) {
        $anonymous = berichtHttpRequest($baseUrl . $guarded, $anonymousJar);
        assertBerichtHttp($anonymous['status'] === 401, 'Report route ' . $guarded . ' was reachable without a session');
    }

    $login = berichtHttpRequest($baseUrl . '/auth/index.php?_path=login', $cookieJar, 'POST', [
        'username' => $username, 'password' => $password,
    ]);
    assertBerichtHttp($login['status'] === 200, 'Login failed');
    $csrf = berichtHttpRequest($baseUrl . '/auth/index.php?_path=csrf-token', $cookieJar);
    assertBerichtHttp($csrf['status'] === 200, 'CSRF request failed');
    $csrfHeaders = ['X-CSRF-Token' => $csrf['body']['csrf_token']];

    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_abzeichen'")->fetchColumn();
    $standortId = (int) $pdo->query('SELECT id FROM katalog_standort ORDER BY id LIMIT 1')->fetchColumn();
    $created = berichtHttpRequest($baseUrl . '/exponate/index.php', $cookieJar, 'POST', [
        'detailtyp_id' => $detailtypId,
        'bezeichnung' => 'Report-Integration ' . $suffix,
        'standort_id' => $standortId,
        'ist_versichert' => true,
    ], $csrfHeaders);
    assertBerichtHttp($created['status'] === 201, 'HTTP create failed');
    $exponatId = (int) $created['body']['id'];

    $empty = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/werte', $cookieJar);
    assertBerichtHttp($empty['status'] === 200 && $empty['body'] === [], 'Valuation list did not start empty');

    $anonymousValues = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/werte', $anonymousJar);
    assertBerichtHttp($anonymousValues['status'] === 401, 'Valuation list was readable without a session');

    $first = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/werte', $cookieJar, 'POST', [
        'betrag_eur' => 150.75, 'bewertungsjahr' => 2020,
    ], $csrfHeaders);
    assertBerichtHttp($first['status'] === 201 && $first['body']['ist_aktuell'] === true, 'First valuation was not created');

    $second = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/werte', $cookieJar, 'POST', [
        'betrag_eur' => 900.00, 'bewertungsjahr' => 2026, 'anmerkung' => 'Neuschaetzung',
    ], $csrfHeaders);
    assertBerichtHttp($second['status'] === 201, 'Second valuation was not created');

    $history = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/werte', $cookieJar);
    assertBerichtHttp($history['status'] === 200 && count($history['body']) === 2, 'Valuation history is incomplete');
    assertBerichtHttp($history['body'][0]['bewertungsjahr'] === 2026, 'Valuation history is not sorted newest first');
    assertBerichtHttp(
        $history['body'][0]['ist_aktuell'] === true && $history['body'][1]['ist_aktuell'] === false,
        'More than one valuation is marked current'
    );

    $invalid = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/werte', $cookieJar, 'POST', [
        'betrag_eur' => -5, 'bewertungsjahr' => 2026,
    ], $csrfHeaders);
    assertBerichtHttp($invalid['status'] === 400, 'A negative amount was accepted');

    $missing = berichtHttpRequest($baseUrl . '/exponate/index.php?_path=999999999/werte', $cookieJar);
    assertBerichtHttp($missing['status'] === 404, 'Valuation list of a missing exhibit did not answer 404');

    $report = berichtHttpRequest($baseUrl . '/berichte/index.php?_path=versicherung&standort_id=' . $standortId, $cookieJar);
    assertBerichtHttp($report['status'] === 200 && count($report['body']['standorte']) === 1, 'Insurance report is malformed');
    assertBerichtHttp(
        (float) $report['body']['standorte'][0]['summe_eur'] >= 900.0,
        'Insurance report did not use the newest valuation'
    );
    assertBerichtHttp(
        (float) $report['body']['gesamt']['summe_versichert_eur'] >= 900.0,
        'Insured total ignored the insured exhibit'
    );

    $checks = berichtHttpRequest($baseUrl . '/berichte/index.php?_path=konsistenz', $cookieJar);
    assertBerichtHttp($checks['status'] === 200 && is_array($checks['body']['items']), 'Consistency report is malformed');
    $incomplete = berichtHttpRequest($baseUrl . '/berichte/index.php?_path=unvollstaendig', $cookieJar);
    assertBerichtHttp($incomplete['status'] === 200 && is_array($incomplete['body']['items']), 'Incomplete report is malformed');

    $unknown = berichtHttpRequest($baseUrl . '/berichte/index.php?_path=gibtsnicht', $cookieJar);
    assertBerichtHttp($unknown['status'] === 404, 'Unknown report route did not answer 404');
} finally {
    if ($exponatId !== null) {
        $pdo->prepare('DELETE FROM exponat_wert_historie WHERE exponat_id = :id')->execute(['id' => $exponatId]);
        $pdo->prepare('DELETE FROM exponat_aenderung WHERE exponat_id = :id')->execute(['id' => $exponatId]);
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exponatId]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername = :name')->execute(['name' => $username]);
    $pdo->prepare("UPDATE nummernkreis SET letzter_wert = :value WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))")
        ->execute(['value' => $previousNumber]);
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    foreach ([$cookieJar, $serverLog, $anonymousJar] as $file) {
        if (is_string($file) && is_file($file)) {
            @unlink($file);
        }
    }
}

fwrite(STDOUT, "D3/D5 HTTP OK: auth gate, valuation history, insurance total and both check lists verified\n");
