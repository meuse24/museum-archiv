<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatAnsichtRepository.php';
require_once __DIR__ . '/testumgebung.php';

function assertD4(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: string} */
function d4HttpGet(string $url, string $cookieJar): array
{
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: */*'],
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    assertD4(is_string($raw), 'HTTP request failed for ' . $url);
    return ['status' => $status, 'body' => $raw];
}

/** @return array{status: int, body: mixed} */
function d4HttpJson(string $url, string $cookieJar, string $method = 'GET', ?array $body = null, array $headers = []): array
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
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    assertD4(is_string($raw), 'HTTP request failed for ' . $url);
    return ['status' => $status, 'body' => $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
}

museum_test_bremse_zuruecksetzen();

$config = museum_database_config();
assertD4($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = bin2hex(random_bytes(6));
$username = 'prn_' . $suffix;
$password = 'Print-Test-' . $suffix;
$cookieJar = tempnam(sys_get_temp_dir(), 'museum-print-cookie-');
$serverLog = tempnam(sys_get_temp_dir(), 'museum-print-server-');
$port = random_int(19900, 19990);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;
$exponatId = null;
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Druck-Test', 'admin')"
    )->execute(['name' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);

    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertD4(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $ready = d4HttpJson($baseUrl . '/kataloge/index.php?_path=standorte', $cookieJar)['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertD4($ready, 'Temporary HTTP server did not become ready');

    $anonymous = d4HttpGet($baseUrl . '/exponate/index.php?_path=print', $cookieJar . '.anon');
    assertD4($anonymous['status'] === 401, 'Print list was reachable without a session');

    $login = d4HttpJson($baseUrl . '/auth/index.php?_path=login', $cookieJar, 'POST', [
        'username' => $username, 'password' => $password,
    ]);
    assertD4($login['status'] === 200, 'Login failed');
    $csrf = d4HttpJson($baseUrl . '/auth/index.php?_path=csrf-token', $cookieJar);
    $csrfHeaders = ['X-CSRF-Token' => $csrf['body']['csrf_token']];

    // Ein Druckwerk deckt Text-, Zahl-, Boolean- und Katalogfelder in einer
    // einzigen Detailmaske ab - damit prueft ein Blatt alle vier Feldarten.
    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_buch'")->fetchColumn();
    $standort = $pdo->query(
        'SELECT s.id AS standort_id, s.bezeichnung AS standort, r.id AS raum_id, r.bezeichnung AS raum, '
        . 'a.id AS ablage_id, a.bezeichnung AS ablage '
        . 'FROM katalog_standort s JOIN katalog_raum r ON r.standort_id = s.id '
        . 'JOIN katalog_ablage a ON a.raum_id = r.id ORDER BY s.id, r.id, a.id LIMIT 1'
    )->fetch();
    assertD4(is_array($standort), 'D4 test requires a full location cascade');
    $zustand = $pdo->query('SELECT id, bezeichnung FROM katalog_zustand ORDER BY id LIMIT 1')->fetch();
    $herkunft = $pdo->query('SELECT id, bezeichnung FROM katalog_herkunftsart ORDER BY id LIMIT 1')->fetch();
    $epoche = $pdo->query('SELECT id, bezeichnung FROM katalog_epoche WHERE parent_id IS NULL ORDER BY id LIMIT 1')->fetch();
    $sachzuordnung = $pdo->query('SELECT id, bezeichnung FROM katalog_sachzuordnung ORDER BY id LIMIT 1')->fetch();

    $created = d4HttpJson($baseUrl . '/exponate/index.php', $cookieJar, 'POST', [
        'detailtyp_id' => $detailtypId,
        'bezeichnung' => 'Druckprobe ' . $suffix,
        'modell' => 'Modellangabe ' . $suffix,
        'standort_id' => (int) $standort['standort_id'],
        'raum_id' => (int) $standort['raum_id'],
        'ablage_id' => (int) $standort['ablage_id'],
        'ablage_fach' => 'Fach 7',
        'zustand_id' => (int) $zustand['id'],
        'herkunftsart_id' => (int) $herkunft['id'],
        'herkunft_name' => '=HYPERLINK("http://boese","Nachlass Muster")',
        'herkunft_jahr' => 1997,
        'herkunft_akte' => 'AZ 12/1997',
        'ist_versichert' => true,
        'besonderheit' => 'Widmung auf der Innenseite',
        'anmerkung' => 'Zweitexemplar vorhanden',
        'epoche_ids' => [(int) $epoche['id']],
        'detail' => [
            'werktitel' => 'Handbuch der Gendarmerie',
            'autor' => 'Muster, Anton',
            'erscheinungsjahr' => 1954,
            'auflage' => '2. Auflage',
            'ist_gebunden' => true,
            'sachzuordnung_id' => (int) $sachzuordnung['id'],
        ],
        'wert' => ['betrag_eur' => 275.50, 'bewertungsjahr' => 2025],
    ], $csrfHeaders);
    assertD4($created['status'] === 201, 'HTTP create failed');
    $exponatId = (int) $created['body']['id'];
    $objektnummer = (string) $created['body']['objektnummer'];

    // 1) Lesemodell: alles aufgeloest, keine rohen Fremdschluessel.
    $ansicht = (new ExponatAnsichtRepository($pdo))->finden($exponatId);
    assertD4(is_array($ansicht), 'View model returned nothing');
    assertD4($ansicht['standort'] === $standort['standort'], 'View model did not resolve the location');
    assertD4($ansicht['zustand'] === $zustand['bezeichnung'], 'View model did not resolve the condition');
    $detailLabels = array_column($ansicht['detailfelder'], 'wert', 'label');
    assertD4(($detailLabels['Werktitel'] ?? null) === 'Handbuch der Gendarmerie', 'View model lost a text detail field');
    assertD4(($detailLabels['Erscheinungsjahr'] ?? null) === '1954', 'View model lost a numeric detail field');
    assertD4(($detailLabels['Gebunden'] ?? null) === 'ja', 'View model did not render a boolean as ja/nein');
    assertD4(($detailLabels['Sachzuordnung'] ?? null) === $sachzuordnung['bezeichnung'], 'View model did not resolve a detail catalog');
    assertD4($ansicht['mehrfachfelder'] !== [], 'View model lost the multi-value fields');
    assertD4((float) $ansicht['wert']['betrag_eur'] === 275.5, 'View model lost the current valuation');

    // 2) Einzelblatt: alle Grunddaten muessen darauf stehen.
    $sheet = d4HttpGet($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/print', $cookieJar);
    assertD4($sheet['status'] === 200, 'Print sheet did not answer 200');
    foreach ([
        $objektnummer, 'Druckprobe ' . $suffix, 'Modellangabe ' . $suffix,
        $standort['standort'], $standort['raum'], $standort['ablage'], 'Fach 7',
        $zustand['bezeichnung'], $herkunft['bezeichnung'], 'Nachlass Muster', '1997', 'AZ 12/1997',
        'Widmung auf der Innenseite', 'Zweitexemplar vorhanden',
        'Handbuch der Gendarmerie', 'Muster, Anton', '1954', '2. Auflage',
        $sachzuordnung['bezeichnung'], $epoche['bezeichnung'], '275,50 EUR', '2025',
    ] as $erwartet) {
        assertD4(str_contains($sheet['body'], htmlspecialchars((string) $erwartet, ENT_QUOTES, 'UTF-8')),
            'Print sheet is missing the value: ' . $erwartet);
    }
    assertD4(str_contains($sheet['body'], 'Entwurf'), 'Print sheet does not mark a draft as such');
    assertD4(
        str_contains($sheet['body'], 'Beschreibung (Text Besucherseite)'),
        'Print sheet does not use the public-description label'
    );
    assertD4(!str_contains($sheet['body'], 'detailtyp_id'), 'Print sheet leaked a raw foreign key name');

    $missingSheet = d4HttpGet($baseUrl . '/exponate/index.php?_path=999999999/print', $cookieJar);
    assertD4($missingSheet['status'] === 404, 'Print sheet of a missing exhibit did not answer 404');

    // 3) Liste: derselbe Datensatz, gefiltert wie am Bildschirm.
    $list = d4HttpGet($baseUrl . '/exponate/index.php?_path=print&detailtyp_id=' . $detailtypId, $cookieJar);
    assertD4($list['status'] === 200 && str_contains($list['body'], $objektnummer), 'Print list is missing the exhibit');
    foreach (['Verfügbarkeit', 'Herkunft', 'Vers.'] as $spalte) {
        assertD4(str_contains($list['body'], $spalte), 'Print list is missing the column: ' . $spalte);
    }
    // Eine gekappte Liste muss das sagen. Wie viele Exponate insgesamt
    // vorhanden sind, haengt vom Bestand ab - der Hinweis darf nur dann
    // fehlen, wenn gar nichts weggelassen wurde.
    $gesamtBestand = (int) $pdo->query('SELECT COUNT(*) FROM exponat WHERE deleted_at IS NULL')->fetchColumn();
    $gekappt = d4HttpGet($baseUrl . '/exponate/index.php?_path=print&limit=1', $cookieJar);
    assertD4(str_contains($gekappt['body'], '1 von ' . $gesamtBestand), 'Print list does not state how much it shows');
    assertD4(
        str_contains($gekappt['body'], 'Gekürzt:') === ($gesamtBestand > 1),
        'Truncation notice does not match the actual truncation'
    );
    $filteredOut = d4HttpGet($baseUrl . '/exponate/index.php?_path=print&erfassungs_status=abgeschlossen', $cookieJar);
    assertD4(!str_contains($filteredOut['body'], $objektnummer), 'Print list ignored the status filter');

    // 4) CSV: Semikolon, BOM und dieselben Grunddaten.
    $csv = d4HttpGet($baseUrl . '/exponate/index.php?_path=export&detailtyp_id=' . $detailtypId, $cookieJar);
    assertD4($csv['status'] === 200, 'CSV export did not answer 200');
    assertD4(str_starts_with($csv['body'], "\xEF\xBB\xBF"), 'CSV export has no UTF-8 BOM');
    assertD4(str_contains($csv['body'], 'Objektnummer;Bezeichnung;'), 'CSV export has no semicolon header');
    assertD4(
        str_contains($csv['body'], 'Beschreibung (Text Besucherseite)'),
        'CSV export does not use the public-description column'
    );
    foreach ([
        $objektnummer, 'Druckprobe ' . $suffix, $standort['standort'], $zustand['bezeichnung'], 'entwurf',
        $herkunft['bezeichnung'], 'AZ 12/1997', '1997',
    ] as $erwartet) {
        assertD4(str_contains($csv['body'], (string) $erwartet), 'CSV export is missing the value: ' . $erwartet);
    }
    foreach (['Verfuegbarkeit', 'Herkunftsart', 'Herkunft Name', 'Herkunft Jahr', 'Herkunft Akte', 'Versichert'] as $spalte) {
        assertD4(str_contains($csv['body'], $spalte), 'CSV export is missing the column: ' . $spalte);
    }
    // Formelschutz: ein Wert, der mit = beginnt, darf von Excel nicht
    // ausgewertet werden.
    assertD4(
        str_contains($csv['body'], "'=HYPERLINK") && !preg_match('/(^|;|")=HYPERLINK/m', $csv['body']),
        'CSV export did not neutralise a formula-looking value'
    );
    // Der Export darf nicht still bei einer festen Obergrenze abbrechen.
    // Die Zeilen werden zeilenendenunabhaengig gezaehlt (\R), damit der Test
    // nicht davon abhaengt, wie die Quelldatei ausgecheckt wurde.
    $alle = d4HttpGet($baseUrl . '/exponate/index.php?_path=export', $cookieJar);
    assertD4($alle['status'] === 200, 'Full CSV export answered HTTP ' . $alle['status']);
    $zeilen = preg_split('/\R/', trim($alle['body'])) ?: [];
    $datenzeilen = max(0, count($zeilen) - 1);
    $gesamt = (int) $pdo->query('SELECT COUNT(*) FROM exponat WHERE deleted_at IS NULL')->fetchColumn();
    assertD4(
        $datenzeilen === $gesamt,
        'CSV export row count does not match the database: ' . $datenzeilen . ' vs ' . $gesamt
    );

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
    foreach ([$cookieJar, $cookieJar . '.anon', $serverLog] as $file) {
        if (is_string($file) && is_file($file)) {
            @unlink($file);
        }
    }
}

fwrite(STDOUT, "D4 print/export OK: view model resolved, single sheet, filtered list and CSV verified\n");
