<?php
declare(strict_types=1);

/**
 * Sicherung aus der Oberflaeche: /admin/db-export, /admin/full-backup und
 * /admin/wartung.
 *
 * Grenze dieses Tests: Er spielt den Export nicht probeweise ein - der
 * Anwendungsbenutzer darf keine Datenbank anlegen, und das soll so bleiben.
 * Geprueft wird deshalb der Inhalt des Exports gegen den Ist-Zustand der
 * Datenbank. Das faengt genau den Fehler, an dem der fruehere Export
 * scheiterte: Views wurden nie erzeugt, aber mit INSERTs befuellt.
 */

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/testumgebung.php';

function assertSicherung(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: string, headers: string} */
function sicherungRequest(string $url, string $cookieJar, string $method = 'GET', ?array $body = null, array $headers = []): array
{
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('curl could not be initialized');
    }
    $requestHeaders = ['Accept: */*'];
    foreach ($headers as $name => $value) {
        $requestHeaders[] = $name . ': ' . $value;
    }
    if ($body !== null) {
        $requestHeaders[] = 'Content-Type: application/json';
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($raw)) {
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    return [
        'status' => $status,
        'headers' => substr($raw, 0, $headerSize),
        'body' => substr($raw, $headerSize),
    ];
}

// Prüf- und Aufräumläufe nur in der isolierten Testumgebung, nie gegen uploads/.
require_once __DIR__ . '/../testdatenbank.php';
museum_testlauf_pruefen();
$config = museum_database_config();
$pdo = museum_create_pdo($config);
$suffix = bin2hex(random_bytes(6));
$adminName = 'sich_a_' . $suffix;
$erfasserName = 'sich_e_' . $suffix;
$password = 'Sicherung-Test-' . $suffix;
$adminJar = tempnam(sys_get_temp_dir(), 'museum-sicherung-admin-');
$erfasserJar = tempnam(sys_get_temp_dir(), 'museum-sicherung-erfasser-');
$anonymousJar = tempnam(sys_get_temp_dir(), 'museum-sicherung-anon-');
$serverLog = tempnam(sys_get_temp_dir(), 'museum-sicherung-server-');
assertSicherung(
    is_string($adminJar) && is_string($erfasserJar) && is_string($anonymousJar) && is_string($serverLog),
    'Temporary files could not be created'
);
museum_test_bremse_zuruecksetzen(['auth', 'auth_login', 'admin']);

$port = random_int(19900, 19999);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;

try {
    foreach ([[$adminName, 'admin'], [$erfasserName, 'erfasser']] as [$name, $rolle]) {
        $pdo->prepare(
            'INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) '
            . "VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Sicherung-Test', :rolle)"
        )->execute([
            'name' => $name,
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'rolle' => $rolle,
        ]);
    }

    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertSicherung(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $health = sicherungRequest($baseUrl . '/kataloge/index.php?_path=standorte', $anonymousJar);
            $ready = $health['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertSicherung($ready, 'Temporary HTTP server did not become ready');

    // Eine Sicherung enthaelt jeden Datensatz und jeden Passwort-Hash. Ohne
    // Sitzung darf keine der Routen etwas herausgeben.
    foreach (['db-export', 'full-backup', 'wartung', 'speicher', 'systemprofil', 'systeminitialisierung'] as $route) {
        $anonymous = sicherungRequest($baseUrl . '/admin/index.php?_path=' . $route, $anonymousJar);
        assertSicherung(
            $anonymous['status'] === 401,
            'Route ' . $route . ' was reachable without a session (status ' . $anonymous['status'] . ')'
        );
    }

    // Auch ein angemeldeter Erfasser darf nicht an die Sicherung - sie
    // enthaelt jeden Datensatz und jeden Passwort-Hash.
    $login = sicherungRequest($baseUrl . '/auth/index.php?_path=login', $erfasserJar, 'POST', [
        'username' => $erfasserName, 'password' => $password,
    ]);
    assertSicherung(
        $login['status'] === 200,
        'Login as erfasser failed with status ' . $login['status'] . ': ' . substr($login['body'], 0, 300)
    );
    foreach (['db-export', 'full-backup', 'wartung', 'speicher', 'systemprofil', 'systeminitialisierung'] as $route) {
        $verwehrt = sicherungRequest($baseUrl . '/admin/index.php?_path=' . $route, $erfasserJar);
        assertSicherung(
            $verwehrt['status'] === 403,
            'Route ' . $route . ' was reachable for role erfasser (status ' . $verwehrt['status'] . ')'
        );
    }

    $login = sicherungRequest($baseUrl . '/auth/index.php?_path=login', $adminJar, 'POST', [
        'username' => $adminName, 'password' => $password,
    ]);
    assertSicherung(
        $login['status'] === 200,
        'Login as admin failed with status ' . $login['status'] . ': ' . substr($login['body'], 0, 300)
    );

    // Das Bestaetigungstoken fuer die Quarantaene ist optional. Der schon
    // zuvor vorhandene POST ohne Body muss fuer alte Browser und Skripte
    // weiterhin funktionieren; CSRF bleibt dabei zwingend.
    $csrf = sicherungRequest($baseUrl . '/auth/index.php?_path=csrf-token', $adminJar);
    $csrfData = json_decode($csrf['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSicherung($csrf['status'] === 200 && is_string($csrfData['csrf_token'] ?? null), 'CSRF token could not be loaded');
    $status = sicherungRequest($baseUrl . '/admin/index.php?_path=systemprofil', $adminJar);
    $profil = json_decode($status['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSicherung($status['status'] === 200 && in_array($profil['umgebung'], ['development', 'staging', 'production'], true)
        && is_bool($profil['aktiv']) && is_bool($profil['demo']) && !isset($profil['token']) && !isset($profil['bestand'])
        && array_key_exists('sperrgrund', $profil), 'Fehlerhafter Profilstatus');
    assertSicherung($profil['umgebung'] !== 'production' || (!$profil['aktiv'] && !$profil['demo']), 'Echtbetrieb nicht gesperrt');
    $resetUrl = $baseUrl . '/admin/index.php?_path=systeminitialisierung-ausfuehren';
    assertSicherung(sicherungRequest($resetUrl, $adminJar)['status'] === 405, 'Reset accepted GET');
    assertSicherung(sicherungRequest($resetUrl, $adminJar, 'POST', [])['status'] === 403, 'Reset accepted missing CSRF');
    $resetHeaders = ['X-CSRF-Token' => $csrfData['csrf_token']];
    assertSicherung(in_array(sicherungRequest($resetUrl, $adminJar, 'POST', ['modus' => 'leer'], $resetHeaders)['status'],
        [400, 403], true), 'Reset accepted missing confirmation');
    assertSicherung(in_array(sicherungRequest($resetUrl, $adminJar, 'POST', [
        'modus' => 'leer', 'bestaetigung' => 'RESET', 'token' => 'invalid',
    ], $resetHeaders)['status'], [409, 403], true), 'Reset accepted missing preview');

    $wartungOhneBody = sicherungRequest(
        $baseUrl . '/admin/index.php?_path=wartung-ausfuehren',
        $adminJar,
        'POST',
        null,
        ['X-CSRF-Token' => $csrfData['csrf_token']]
    );
    assertSicherung(
        $wartungOhneBody['status'] === 200,
        'maintenance POST without body failed with status ' . $wartungOhneBody['status'] . ': '
        . substr($wartungOhneBody['body'], 0, 300)
    );
    $wartungOhneBodyData = json_decode($wartungOhneBody['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSicherung(isset($wartungOhneBodyData['ausgefuehrt_am']), 'maintenance POST without body returned no report');

    // --- Datenbankexport ------------------------------------------------
    $export = sicherungRequest($baseUrl . '/admin/index.php?_path=db-export', $adminJar);
    assertSicherung($export['status'] === 200, 'db-export failed with status ' . $export['status']);
    assertSicherung(
        str_contains($export['headers'], 'Content-Disposition: attachment'),
        'db-export is not delivered as a download'
    );
    $sql = $export['body'];
    assertSicherung(strlen($sql) > 1024, 'db-export is suspiciously small');

    $tabellen = [];
    $views = [];
    foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $zeile) {
        if (strtoupper((string) ($zeile[1] ?? '')) === 'VIEW') {
            $views[] = (string) $zeile[0];
        } else {
            $tabellen[] = (string) $zeile[0];
        }
    }
    assertSicherung($views !== [], 'Test requires the database to contain views');

    foreach ($tabellen as $tabelle) {
        assertSicherung(
            str_contains($sql, 'CREATE TABLE `' . $tabelle . '`'),
            'db-export is missing table ' . $tabelle
        );
    }

    foreach ($views as $view) {
        assertSicherung(
            str_contains($sql, 'VIEW `' . $view . '`'),
            'db-export is missing view ' . $view
        );
        // Der eigentliche Befund: fruehere Fassungen erzeugten die View nie,
        // schrieben aber INSERTs fuer sie. Der Import brach damit ab.
        assertSicherung(
            !str_contains($sql, 'INSERT INTO `' . $view . '`'),
            'db-export writes INSERT statements into view ' . $view
        );
        // Die View muss nach den Tabellen stehen, auf denen sie aufbaut.
        assertSicherung(
            strpos($sql, 'VIEW `' . $view . '`') > strpos($sql, 'CREATE TABLE `exponat`'),
            'View ' . $view . ' is created before the tables it reads'
        );
    }

    assertSicherung(
        !str_contains($sql, 'DEFINER='),
        'db-export keeps a DEFINER clause - the account rarely exists on the target server'
    );

    // --- Vollsicherung --------------------------------------------------
    $voll = sicherungRequest($baseUrl . '/admin/index.php?_path=full-backup', $adminJar);
    assertSicherung($voll['status'] === 200, 'full-backup failed with status ' . $voll['status']);
    assertSicherung(
        str_contains($voll['headers'], 'Content-Disposition: attachment'),
        'full-backup is not delivered as a download'
    );
    assertSicherung(str_starts_with($voll['body'], "PK"), 'full-backup is not a ZIP archive');

    $zipDatei = tempnam(sys_get_temp_dir(), 'museum-sicherung-zip-');
    assertSicherung(is_string($zipDatei), 'Temporary file could not be created');
    file_put_contents($zipDatei, $voll['body']);
    $zip = new ZipArchive();
    assertSicherung($zip->open($zipDatei) === true, 'full-backup could not be opened as ZIP');
    $enthaltenesSql = $zip->getFromName('database.sql');
    $liesmich = $zip->getFromName('README.txt');
    $zip->close();
    @unlink($zipDatei);
    assertSicherung(is_string($enthaltenesSql), 'full-backup contains no database.sql');
    assertSicherung(is_string($liesmich), 'full-backup contains no README.txt');
    foreach ($views as $view) {
        assertSicherung(
            str_contains((string) $enthaltenesSql, 'VIEW `' . $view . '`'),
            'full-backup is missing view ' . $view
        );
    }
    assertSicherung(
        str_contains((string) $liesmich, 'phpMyAdmin'),
        'README does not explain how to restore the backup at a webhoster'
    );

    // --- Beilagen in der Vollsicherung ----------------------------------
    // Der Abgleich muss Pfad fuer Pfad erfolgen. Eine blosse Dateizaehlung
    // liesse sich vom Journal des Beilagenpruefers erfuellen, das ebenfalls
    // unter uploads/ liegt - das Archiv haette dann eine Datei und keine
    // einzige Beilage.
    // Nicht Ebenen abzaehlen: uploads/ und config/ liegen neben src/.
    $projektWurzel = museum_project_root(dirname(__DIR__, 3));
    $lokalerSpeicher = museum_storage_profile($projektWurzel) !== 'remote';

    if ($lokalerSpeicher) {
        $uploadsWurzel = $projektWurzel . '/uploads';
        // Auch mit einer frisch initialisierten Datenbank testen.
        $probe = $pdo->prepare('INSERT INTO exponat (objektnummer, zuordnung_id, detailtyp_id) '
            . 'SELECT ?, zuordnung_id, id FROM katalog_detailtyp WHERE code = \'dt_fahrzeug\'');
        $probe->execute(['SICH-' . $suffix]);
        assertSicherung($probe->rowCount() === 1, 'Missing fixture detail type');
        $probeExponat = (int) $pdo->lastInsertId();

        $probeVerzeichnis = sprintf('beilagen/%03d/%06d', intdiv($probeExponat, 1000), $probeExponat);
        $probeDatei = 'test-' . $suffix . '.txt';
        $zweiteDatei = 'test2-' . $suffix . '.txt';
        $probeInhalt = 'Beilagenprobe ' . $suffix;
        $absolut = $uploadsWurzel . '/' . $probeVerzeichnis;
        if (!is_dir($absolut)) {
            mkdir($absolut, 0o775, true);
        }
        file_put_contents($absolut . '/' . $probeDatei, $probeInhalt);
        file_put_contents($absolut . '/' . $zweiteDatei, 'Zweite ' . $suffix);

        // Eine vorhandene, eine soft geloeschte und eine als fehlend
        // markierte Beilage. Nur die erste darf erwartet werden.
        $einfuegen = $pdo->prepare(
            'INSERT INTO exponat_beilage (exponat_id, relativer_pfad, dateiname, deleted_at, datei_fehlt) '
            . 'VALUES (:exponat_id, :pfad, :name, :geloescht, :fehlt)'
        );
        $einfuegen->execute([
            'exponat_id' => $probeExponat,
            'pfad' => $probeVerzeichnis . '/',
            'name' => $probeDatei,
            'geloescht' => null,
            'fehlt' => 0,
        ]);
        $einfuegen->execute([
            'exponat_id' => $probeExponat,
            'pfad' => $probeVerzeichnis . '/',
            'name' => $zweiteDatei,
            'geloescht' => null,
            'fehlt' => 0,
        ]);
        $einfuegen->execute([
            'exponat_id' => $probeExponat,
            'pfad' => $probeVerzeichnis . '/',
            'name' => 'geloescht-' . $suffix . '.txt',
            'geloescht' => date('Y-m-d H:i:s'),
            'fehlt' => 0,
        ]);
        $einfuegen->execute([
            'exponat_id' => $probeExponat,
            'pfad' => $probeVerzeichnis . '/',
            'name' => 'bekannt-fehlend-' . $suffix . '.txt',
            'geloescht' => null,
            'fehlt' => 1,
        ]);

        try {
            $mitBeilage = sicherungRequest($baseUrl . '/admin/index.php?_path=full-backup', $adminJar);
            assertSicherung(
                $mitBeilage['status'] === 200,
                'full-backup with attachments failed with status ' . $mitBeilage['status'] . ': '
                . substr($mitBeilage['body'], 0, 300)
            );

            $zipDatei2 = tempnam(sys_get_temp_dir(), 'museum-sicherung-zip2-');
            file_put_contents((string) $zipDatei2, $mitBeilage['body']);
            $zipPruefung = new ZipArchive();
            assertSicherung($zipPruefung->open((string) $zipDatei2) === true, 'full-backup could not be reopened');

            $eintrag = 'uploads/' . $probeVerzeichnis . '/' . $probeDatei;
            assertSicherung(
                $zipPruefung->locateName($eintrag) !== false,
                'full-backup does not contain the attachment at ' . $eintrag
            );
            assertSicherung(
                $zipPruefung->getFromName($eintrag) === $probeInhalt,
                'the archived attachment does not match the file on disk'
            );

            // Die soft geloeschte und die bekannt fehlende Beilage duerfen die
            // Sicherung nicht scheitern lassen - beide haben legitim keine
            // Datei. Die bekannt fehlende taucht auch nicht in der Liste der
            // Fehlstellen auf, sonst meldete jede Sicherung denselben, laengst
            // festgehaltenen Verlust erneut.
            $liesmich2 = (string) $zipPruefung->getFromName('README.txt');
            assertSicherung(
                !str_contains($liesmich2, 'bekannt-fehlend-' . $suffix),
                'README reports an attachment that is already recorded as missing'
            );
            assertSicherung(
                str_contains($liesmich2, '2 von 2 erfassten Beilagen'),
                'README does not report the attachment count: ' . substr($liesmich2, 0, 400)
            );
            $zipPruefung->close();
            @unlink((string) $zipDatei2);

            // Teilverlust: Faellt eine von zwei Dateien weg, muss die
            // Sicherung trotzdem entstehen - die uebrigen Daten sind zu
            // schade dafuer - und den Verlust benennen. Meldete sie nur
            // Erfolg, waere der Verlust in der Sicherung unsichtbar.
            unlink($absolut . '/' . $probeDatei);
            $teilweise = sicherungRequest($baseUrl . '/admin/index.php?_path=full-backup', $adminJar);
            assertSicherung(
                $teilweise['status'] === 200,
                'full-backup failed although only one of two attachments is missing (status '
                . $teilweise['status'] . ')'
            );
            $zipDatei3 = tempnam(sys_get_temp_dir(), 'museum-sicherung-zip3-');
            file_put_contents((string) $zipDatei3, $teilweise['body']);
            $zipTeil = new ZipArchive();
            assertSicherung($zipTeil->open((string) $zipDatei3) === true, 'partial backup could not be opened');
            $liesmich3 = (string) $zipTeil->getFromName('README.txt');
            assertSicherung(
                str_contains($liesmich3, '1 von 2 erfassten Beilagen'),
                'README does not report the partial loss: ' . substr($liesmich3, 0, 400)
            );
            assertSicherung(
                str_contains($liesmich3, $probeVerzeichnis . '/' . $probeDatei),
                'README does not name the missing attachment'
            );
            assertSicherung(
                $zipTeil->locateName('uploads/' . $probeVerzeichnis . '/' . $zweiteDatei) !== false,
                'partial backup lost the attachment that is still on disk'
            );
            $zipTeil->close();
            @unlink((string) $zipDatei3);

            // Gegenprobe: Faellt auch die letzte Datei weg, stimmt der Pfad
            // nicht mehr - dann darf die Sicherung nicht als Erfolg gelten.
            unlink($absolut . '/' . $zweiteDatei);
            $ohneDatei = sicherungRequest($baseUrl . '/admin/index.php?_path=full-backup', $adminJar);
            assertSicherung(
                $ohneDatei['status'] === 500,
                'full-backup succeeded although no recorded attachment exists on disk (status '
                . $ohneDatei['status'] . ')'
            );
        } finally {
            $pdo->prepare('DELETE FROM exponat_beilage WHERE exponat_id = :id AND dateiname LIKE :muster')
                ->execute(['id' => $probeExponat, 'muster' => '%' . $suffix . '%']);
            @unlink($absolut . '/' . $probeDatei);
            @unlink($absolut . '/' . $zweiteDatei);
        }
    }

    // --- Wartungsbericht ------------------------------------------------
    $wartung = sicherungRequest($baseUrl . '/admin/index.php?_path=wartung', $adminJar);
    assertSicherung($wartung['status'] === 200, 'wartung failed with status ' . $wartung['status']);
    $bericht = json_decode($wartung['body'], true, 512, JSON_THROW_ON_ERROR);
    foreach (['geprueft_am', 'konsistenz', 'unvollstaendig', 'beilagen'] as $schluessel) {
        assertSicherung(array_key_exists($schluessel, $bericht), 'wartung report lacks ' . $schluessel);
    }
    assertSicherung(is_int($bericht['konsistenz']['befunde']), 'wartung report lacks a consistency count');
    assertSicherung(
        is_int($bericht['unvollstaendig']['datensaetze']),
        'wartung report lacks a count of incomplete records'
    );
    assertSicherung(
        is_int($bericht['beilagen']['pruefung']['metadaten_geprueft'] ?? null)
        && is_int($bericht['beilagen']['pruefung']['pruefsummen_geprueft'] ?? null),
        'wartung report lacks attachment verification statistics'
    );
    $quarantaene = $bericht['beilagen']['pruefung']['quarantaene'] ?? null;
    assertSicherung(
        is_array($quarantaene) && is_int($quarantaene['dateien'] ?? null)
        && is_int($quarantaene['bytes'] ?? null) && is_int($quarantaene['abgelaufen'] ?? null),
        'wartung report lacks quarantine inventory'
    );

    // Der Bericht meldet, er aendert nichts - also darf er auch nichts
    // aendern. Die Zahl der Beilagen bleibt vor und nach dem Aufruf gleich.
    $vorher = (int) $pdo->query('SELECT COUNT(*) FROM exponat_beilage')->fetchColumn();
    sicherungRequest($baseUrl . '/admin/index.php?_path=wartung', $adminJar);
    $nachher = (int) $pdo->query('SELECT COUNT(*) FROM exponat_beilage')->fetchColumn();
    assertSicherung($vorher === $nachher, 'wartung report changed attachment rows');

    // --- Speicherbelegung ----------------------------------------------
    $speicher = sicherungRequest($baseUrl . '/admin/index.php?_path=speicher', $adminJar);
    assertSicherung($speicher['status'] === 200, 'speicher failed with status ' . $speicher['status']);
    $speicher = json_decode($speicher['body'], true, 512, JSON_THROW_ON_ERROR);
    foreach (['mode', 'used_bytes', 'available_bytes', 'capacity_bytes', 'usage_ratio', 'warning', 'source', 'estimated'] as $schluessel) {
        assertSicherung(array_key_exists($schluessel, $speicher), 'storage status lacks ' . $schluessel);
    }
    assertSicherung($speicher['mode'] === 'local' && $speicher['source'] === 'database_sum' && $speicher['estimated'] === true, 'local storage status has the wrong source');
    $erfassteBytes = (int) $pdo->query('SELECT COALESCE(SUM(dateigroesse), 0) FROM exponat_beilage')->fetchColumn();
    assertSicherung($speicher['used_bytes'] === $erfassteBytes, 'local storage status does not describe the attachment inventory');
    assertSicherung($speicher['capacity_bytes'] > $speicher['used_bytes'], 'local storage capacity is invalid');

    // Der Export liest aus einem festgehaltenen Stand. Nachweis: waehrend
    // zwei Exporten hintereinander wird geschrieben - der zweite muss die
    // Aenderung sehen, und beide muessen in sich stimmig sein.
    $vorher = (int) $pdo->query('SELECT COUNT(*) FROM katalog_standort')->fetchColumn();
    $probeName = 'Snapshot-Probe ' . $suffix;
    $pdo->prepare('INSERT INTO katalog_standort (code, bezeichnung, sortierung) VALUES (:c, :b, 9999)')
        ->execute(['c' => 'snap_' . $suffix, 'b' => $probeName]);
    try {
        $zweiter = sicherungRequest($baseUrl . '/admin/index.php?_path=db-export', $adminJar);
        assertSicherung($zweiter['status'] === 200, 'second db-export failed');
        assertSicherung(
            str_contains($zweiter['body'], $probeName),
            'db-export does not contain a row written before it started'
        );
        assertSicherung(
            !str_contains($sql, $probeName),
            'the earlier db-export already contains a row written after it finished'
        );
        assertSicherung($vorher >= 0, 'sanity');
    } finally {
        $pdo->prepare('DELETE FROM katalog_standort WHERE bezeichnung = :b')->execute(['b' => $probeName]);
    }

    // Der Lesestand wird fuer die Dauer des Exports festgehalten. Wichtig ist,
    // dass er danach wieder freigegeben wird: Eine offene Transaktion haelt in
    // InnoDB eine alte Version aller Zeilen fest, und der Export laeuft in
    // einem Webrequest, der sonst nichts mehr aufraeumt.
    require_once dirname(__DIR__, 2) . '/src/backup.php';
    $direkt = museum_create_pdo($config);
    $ersterDump = museum_backup_generate_sql($direkt);
    assertSicherung(
        !$direkt->inTransaction(),
        'museum_backup_generate_sql leaves a transaction open'
    );
    // Der Trennungszustand muss auch danach noch benutzbar sein - ein zweiter
    // Aufruf auf derselben Verbindung darf nicht an einer Resttransaktion
    // scheitern.
    $zweiterDump = museum_backup_generate_sql($direkt);
    assertSicherung(strlen($zweiterDump) > 1024, 'second dump on the same connection is empty');

    // Verschachtelung: Der aeussere Snapshot muss gelten. Wuerde der innere
    // Aufruf ein zweites START TRANSACTION absetzen, loeste MariaDB ein
    // implizites COMMIT aus - der aeussere Lesestand waere still verloren und
    // die Sicherung enthielte Daten aus zwei Zeitpunkten. Der Nachweis: Eine
    // Zeile, die nach dem Oeffnen des aeusseren Snapshots von einer anderen
    // Verbindung geschrieben wird, darf im inneren Dump nicht auftauchen.
    $spaeterName = 'Nach-Snapshot ' . $suffix;
    museum_backup_mit_snapshot($direkt, function (PDO $imSnapshot) use ($pdo, $spaeterName, $suffix): void {
        $pdo->prepare('INSERT INTO katalog_standort (code, bezeichnung, sortierung) VALUES (:c, :b, 9998)')
            ->execute(['c' => 'nachher_' . $suffix, 'b' => $spaeterName]);
        try {
            $innen = museum_backup_generate_sql($imSnapshot);
            assertSicherung(
                !str_contains($innen, $spaeterName),
                'the nested dump sees a row written after the outer snapshot was opened'
            );
        } finally {
            $pdo->prepare('DELETE FROM katalog_standort WHERE bezeichnung = :b')->execute(['b' => $spaeterName]);
        }
    });
    assertSicherung(
        museum_backup_verify_sql($direkt, $ersterDump)['vollstaendig'],
        'dump taken through the direct call is incomplete'
    );

    $ohneView = preg_replace('/^CREATE .*?VIEW `[^\n]+` AS .*$/mi', '', $ersterDump, 1, $entfernt);
    assertSicherung($entfernt === 1 && !museum_backup_verify_sql($direkt, $ohneView)['vollstaendig'],
        'missing CREATE VIEW was not detected');

    echo json_encode([
        'test' => 'sicherung',
        'status' => 'ok',
        'tabellen' => count($tabellen),
        'views' => count($views),
        'export_bytes' => strlen($sql),
        'vollsicherung_bytes' => strlen($voll['body']),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if (isset($probeExponat)) {
        $pdo->prepare('DELETE FROM exponat WHERE id = ? AND objektnummer = ?')
            ->execute([$probeExponat, 'SICH-' . $suffix]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername IN (:a, :b)')
        ->execute(['a' => $adminName, 'b' => $erfasserName]);
    foreach ([$adminJar, $erfasserJar, $anonymousJar, $serverLog] as $datei) {
        if (is_string($datei) && is_file($datei)) {
            @unlink($datei);
        }
    }
}
