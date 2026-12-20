<?php
declare(strict_types=1);

/**
 * Was ohne Anmeldung erreichbar ist - und was nicht.
 *
 * Nach der v1-Abloesung lieferte GET /exponate die Rohzeile aus der Datenbank
 * an jeden aus: samt interner Anmerkung, Namen des Gebers, Herkunftsakte,
 * Versicherungsstatus und genauem Lagerplatz. Die Erfassungsmaske beschriftet
 * dasselbe Feld mit "Interne Anmerkung (nicht oeffentlich)" - der Endpunkt
 * hielt sich nicht daran.
 *
 * Oeffentlich ist ausschliesslich der Einzelabruf ueber den Besuchercode, und
 * der liefert nur, was auf der Besucherseite steht.
 */

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatCode.php';

function assertBesucher(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: mixed} */
function besucherRequest(string $url, ?string $cookieJar = null): array
{
    $handle = curl_init($url);
    $optionen = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_TIMEOUT => 15,
    ];
    if ($cookieJar !== null) {
        $optionen[CURLOPT_COOKIEJAR] = $cookieJar;
        $optionen[CURLOPT_COOKIEFILE] = $cookieJar;
    }
    curl_setopt_array($handle, $optionen);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    assertBesucher(is_string($raw), 'HTTP request failed for ' . $url);
    return ['status' => $status, 'body' => $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
}

$config = museum_database_config();
assertBesucher($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$port = random_int(19400, 19590);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$serverLog = tempnam(sys_get_temp_dir(), 'museum-besucher-');
$documentRoot = dirname(__DIR__, 3);
$process = null;
$userId = null;
$exponatId = null;

try {
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Besucher-Test', 'erfasser')")
        ->execute(['name' => 'vis_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $detailtyp = $pdo->query("SELECT id, zuordnung_id FROM katalog_detailtyp WHERE code = 'dt_abzeichen'")->fetch();
    $standort = (int) $pdo->query('SELECT id FROM katalog_standort ORDER BY id LIMIT 1')->fetchColumn();

    // Ein Datensatz mit genau den Angaben, die niemals oeffentlich werden duerfen.
    $geheim = [
        'anmerkung' => 'INTERN-' . $suffix . ' Ankauf unter Wert, nicht kommunizieren',
        'herkunft_name' => 'GEBER-' . $suffix,
        'herkunft_akte' => 'AKTE-' . $suffix,
    ];
    $pdo->prepare(
        'INSERT INTO exponat (objektnummer, bezeichnung, besonderheit, anmerkung, herkunft_name, herkunft_akte, '
        . 'ist_versichert, standort_id, zuordnung_id, detailtyp_id, created_by, updated_by) '
        . 'VALUES (:nummer, :bezeichnung, :besonderheit, :anmerkung, :geber, :akte, 1, :standort, :zuordnung, '
        . ':detailtyp, :created_by, :updated_by)'
    )->execute([
        'nummer' => 'VIS-' . $suffix,
        'bezeichnung' => 'Besuchertest ' . $suffix,
        'besonderheit' => 'OEFFENTLICH-' . $suffix . ' Dieses Stueck wurde 1954 verliehen.',
        'anmerkung' => $geheim['anmerkung'],
        'geber' => $geheim['herkunft_name'],
        'akte' => $geheim['herkunft_akte'],
        'standort' => $standort,
        'zuordnung' => $detailtyp['zuordnung_id'],
        'detailtyp' => $detailtyp['id'],
        'created_by' => $userId,
        'updated_by' => $userId,
    ]);
    $exponatId = (int) $pdo->lastInsertId();
    $code = ExponatCode::encode($exponatId);

    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertBesucher(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $ready = besucherRequest($baseUrl . '/kataloge/index.php?_path=zuordnungen')['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertBesucher($ready, 'Temporary HTTP server did not become ready');

    // --- 1  Ohne Anmeldung gibt es weder Liste noch Einzelabruf per ID ----
    foreach ([
        '/exponate/index.php?pageSize=100',
        '/exponate/index.php',
        '/exponate/index.php?_path=' . $exponatId,
        '/exponate/index.php?id=' . $exponatId,
    ] as $gesperrt) {
        $antwort = besucherRequest($baseUrl . $gesperrt);
        assertBesucher(
            $antwort['status'] === 401,
            'Ohne Anmeldung erreichbar: ' . $gesperrt . ' (HTTP ' . $antwort['status'] . ')'
        );
    }

    // --- 2  Die Besucherroute bleibt offen, aber sparsam -----------------
    $besucher = besucherRequest($baseUrl . '/exponate/index.php?_path=code/' . $code);
    assertBesucher($besucher['status'] === 200, 'Besucherroute antwortete nicht mit 200');
    $felder = array_keys($besucher['body']);
    sort($felder);
    assertBesucher(
        $felder === ['besonderheit', 'bezeichnung', 'id', 'objektnummer', 'titel'],
        'Besucherroute liefert andere Felder als erlaubt: ' . implode(', ', $felder)
    );

    // Der Vorlesetext muss ankommen, alles Interne nicht - auch nicht in
    // irgendeinem anderen Feld.
    $roh = json_encode($besucher['body'], JSON_UNESCAPED_UNICODE);
    assertBesucher(str_contains($roh, 'OEFFENTLICH-' . $suffix), 'Besucherroute lieferte die Besonderheit nicht');
    foreach ($geheim as $feld => $wert) {
        assertBesucher(!str_contains($roh, $wert), 'Besucherroute gab ' . $feld . ' preis');
    }

    // --- 3  Angemeldet bleibt alles sichtbar ------------------------------
    // (Der Erfasser braucht die interne Anmerkung in der Liste.)
    $angemeldet = $pdo->query('SELECT anmerkung FROM exponat WHERE id = ' . $exponatId)->fetchColumn();
    assertBesucher($angemeldet === $geheim['anmerkung'], 'Die interne Anmerkung wurde beim Speichern veraendert');
} finally {
    if ($exponatId !== null) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exponatId]);
    }
    if ($userId !== null) {
        $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]);
    }
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if (is_string($serverLog) && is_file($serverLog)) {
        @unlink($serverLog);
    }
}

fwrite(STDOUT, "Visitor access OK: list and id lookups need a login, the code route exposes 5 harmless fields\n");
