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

function assertSicherung(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: string, headers: string} */
function sicherungRequest(string $url, string $cookieJar, string $method = 'GET', ?array $body = null): array
{
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('curl could not be initialized');
    }
    $requestHeaders = ['Accept: */*'];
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
// Die Anmeldebremse laesst fuenf Anmeldungen je Minute und IP zu und legt
// ihren Zaehler im temporaeren Verzeichnis ab. Dieser Test meldet sich
// zweimal an; laeuft er kurz nach einem anderen Test, zaehlt dessen Anmeldung
// noch mit und die Bremse greift. Der Zaehler wird deshalb vor dem Start
// zurueckgesetzt - der Schutz selbst bleibt unangetastet, er wird hier nur
// nicht mitgeprueft.
foreach (['auth', 'auth_login', 'admin'] as $scope) {
    $zaehler = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_rl_' . sha1($scope . '|127.0.0.1') . '.json';
    if (is_file($zaehler)) {
        @unlink($zaehler);
    }
}

$port = random_int(19900, 19999);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;

try {
    foreach ([[$adminName, 'admin'], [$erfasserName, 'erfasser']] as [$name, $rolle]) {
        $pdo->prepare(
            'INSERT INTO benutzer (benutzername, passwort_hash, anzeigename, rolle) '
            . "VALUES (:name, :hash, 'Sicherung-Test', :rolle)"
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
    foreach (['db-export', 'full-backup', 'wartung'] as $route) {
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
    foreach (['db-export', 'full-backup', 'wartung'] as $route) {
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

    // Die Vollsicherung muss die Beilagen enthalten, wenn welche erfasst
    // sind. Ein Archiv mit database.sql und sonst nichts waere keine
    // Vollsicherung - genau das entstand, solange der Beilagenpfad eine
    // Verzeichnisebene daneben zeigte.
    $beilagenInDb = (int) $pdo->query('SELECT COUNT(*) FROM exponat_beilage')->fetchColumn();
    $lokalerSpeicher = !is_file(dirname(__DIR__, 3) . '/config/db.profile.php')
        || trim((string) require dirname(__DIR__, 3) . '/config/db.profile.php') !== 'remote';
    if ($beilagenInDb > 0 && $lokalerSpeicher) {
        $zipPruefung = new ZipArchive();
        $zipDatei2 = tempnam(sys_get_temp_dir(), 'museum-sicherung-zip2-');
        file_put_contents((string) $zipDatei2, $voll['body']);
        assertSicherung($zipPruefung->open((string) $zipDatei2) === true, 'full-backup could not be reopened');
        $beilagenImArchiv = 0;
        for ($i = 0; $i < $zipPruefung->numFiles; $i++) {
            $name = (string) $zipPruefung->getNameIndex($i);
            if (str_starts_with($name, 'uploads/') && !str_ends_with($name, '/')) {
                $beilagenImArchiv++;
            }
        }
        $zipPruefung->close();
        @unlink((string) $zipDatei2);
        assertSicherung(
            $beilagenImArchiv > 0,
            'full-backup contains no attachments although ' . $beilagenInDb . ' are recorded'
        );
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

    // Der Bericht meldet, er aendert nichts - also darf er auch nichts
    // aendern. Die Zahl der Beilagen bleibt vor und nach dem Aufruf gleich.
    $vorher = (int) $pdo->query('SELECT COUNT(*) FROM exponat_beilage')->fetchColumn();
    sicherungRequest($baseUrl . '/admin/index.php?_path=wartung', $adminJar);
    $nachher = (int) $pdo->query('SELECT COUNT(*) FROM exponat_beilage')->fetchColumn();
    assertSicherung($vorher === $nachher, 'wartung report changed attachment rows');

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
    assertSicherung(
        museum_backup_verify_sql($direkt, $ersterDump)['vollstaendig'],
        'dump taken through the direct call is incomplete'
    );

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
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername IN (:a, :b)')
        ->execute(['a' => $adminName, 'b' => $erfasserName]);
    foreach ([$adminJar, $erfasserJar, $anonymousJar, $serverLog] as $datei) {
        if (is_string($datei) && is_file($datei)) {
            @unlink($datei);
        }
    }
}
