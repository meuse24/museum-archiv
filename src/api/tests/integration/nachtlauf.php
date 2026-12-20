<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';

function assertD6(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function d6Aufraeumen(string $verzeichnis): void
{
    foreach (glob($verzeichnis . '/*') ?: [] as $datei) {
        if (is_file($datei)) {
            @unlink($datei);
        }
    }
    @rmdir($verzeichnis);
}

$config = museum_database_config();
assertD6($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$ziel = sys_get_temp_dir() . '/nachtlauf-test-' . strtolower($suffix);
$skript = dirname(__DIR__, 2) . '/bin/nachtlauf.php';
$userId = null;
$exhibitIds = [];

try {
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'D6-Test', 'erfasser')")
        ->execute(['name' => 'd6_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $detailType = $pdo->query(
        "SELECT id, zuordnung_id FROM katalog_detailtyp WHERE code = 'dt_sonstiges' AND aktiv = 1"
    )->fetch();
    $mismatch = $pdo->query(
        'SELECT r.id AS raum_id, '
        . '(SELECT s.id FROM katalog_standort s WHERE s.id <> r.standort_id ORDER BY s.id LIMIT 1) AS fremder_standort '
        . 'FROM katalog_raum r ORDER BY r.id LIMIT 1'
    )->fetch();
    assertD6(is_array($detailType) && is_array($mismatch), 'D6 test requires seed data');

    $insert = $pdo->prepare(
        'INSERT INTO exponat (objektnummer, bezeichnung, zuordnung_id, detailtyp_id, standort_id, raum_id, '
        . 'erfassungs_status, created_by, updated_by) '
        . 'VALUES (:number, :name, :assignment, :detail_type, :location, :room, :status, :created_by, :updated_by)'
    );
    // (a) Markierungsdatensatz - er muss im Dump wiederauftauchen.
    $insert->execute([
        'number' => 'D6-' . $suffix . '-MARKER', 'name' => 'D6 Nachtlauf Marker ' . $suffix,
        'assignment' => $detailType['zuordnung_id'], 'detail_type' => $detailType['id'],
        'location' => null, 'room' => null, 'status' => 'entwurf',
        'created_by' => $userId, 'updated_by' => $userId,
    ]);
    $exhibitIds[] = (int) $pdo->lastInsertId();

    // (b) gezielter Konsistenzverstoss - er muss im Report stehen.
    $insert->execute([
        'number' => 'D6-' . $suffix . '-DEFEKT', 'name' => 'D6 Standortwiderspruch',
        'assignment' => $detailType['zuordnung_id'], 'detail_type' => $detailType['id'],
        'location' => (int) $mismatch['fremder_standort'], 'room' => (int) $mismatch['raum_id'],
        'status' => 'entwurf', 'created_by' => $userId, 'updated_by' => $userId,
    ]);
    $exhibitIds[] = (int) $pdo->lastInsertId();

    $befehl = escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($skript)
        . ' ' . escapeshellarg('--ziel=' . $ziel) . ' ' . escapeshellarg('--aufbewahrung=0');
    exec($befehl . ' 2>&1', $ausgabe, $exitCode);
    $konsole = implode("\n", $ausgabe);
    assertD6($exitCode === 0, 'Nachtlauf exited with an error: ' . $konsole);

    $zusammenfassung = json_decode($konsole, true, 512, JSON_THROW_ON_ERROR);
    assertD6(is_array($zusammenfassung), 'Nachtlauf did not print a JSON summary');
    assertD6($zusammenfassung['modus'] === 'dry-run', 'Nachtlauf defaulted to apply mode');
    assertD6($zusammenfassung['fehler'] === [], 'Nachtlauf reported errors: ' . json_encode($zusammenfassung['fehler']));

    // --- Report ---------------------------------------------------------
    $berichtPfad = (string) $zusammenfassung['bericht'];
    assertD6(is_file($berichtPfad), 'Nachtlauf report file is missing');
    $bericht = json_decode((string) file_get_contents($berichtPfad), true, 512, JSON_THROW_ON_ERROR);
    foreach (['konsistenz', 'unvollstaendig', 'backup', 'beilagen', 'aufbewahrung'] as $abschnitt) {
        assertD6(isset($bericht[$abschnitt]), 'Nachtlauf report is missing the section ' . $abschnitt);
    }
    assertD6($bericht['datenbank'] === 'museum_test', 'Nachtlauf ran against the wrong database');
    assertD6($bericht['sauber'] === false, 'Nachtlauf called a database with a known defect clean');

    $gefunden = false;
    foreach ($bericht['konsistenz']['items'] as $item) {
        if ($item['objektnummer'] === 'D6-' . $suffix . '-DEFEKT') {
            $gefunden = $item['pruefung'] === 'raum_gehoert_nicht_zum_standort';
        }
    }
    assertD6($gefunden, 'Nachtlauf report did not contain the deliberate consistency violation');

    // --- Dump -----------------------------------------------------------
    $dumpPfad = (string) $bericht['backup']['datei'];
    assertD6(is_file($dumpPfad), 'Nachtlauf dump is missing');
    assertD6($bericht['backup']['wiederherstellbar'] === true, 'Nachtlauf did not mark the dump as restorable');

    $pruefsummeDatei = $dumpPfad . '.sha256';
    assertD6(is_file($pruefsummeDatei), 'Nachtlauf wrote no checksum next to the dump');
    assertD6(
        str_starts_with((string) file_get_contents($pruefsummeDatei), (string) hash_file('sha256', $dumpPfad)),
        'Nachtlauf checksum does not match the dump'
    );

    $dump = (string) file_get_contents($dumpPfad);
    $tabellen = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $views = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_COLUMN);
    assertD6(count($tabellen) === 52, 'The v2 schema no longer has 52 base tables');
    assertD6(count($views) === 4, 'The v2 schema no longer has 4 views');
    foreach ($tabellen as $tabelle) {
        assertD6(
            str_contains($dump, 'CREATE TABLE `' . $tabelle . '`'),
            'Dump is missing the schema of table ' . $tabelle
        );
    }
    foreach ($views as $view) {
        assertD6(str_contains($dump, 'VIEW `' . $view . '`'), 'Dump is missing the view ' . $view);
        assertD6(
            !str_contains($dump, 'INSERT INTO `' . $view . '`'),
            'Dump writes rows into the view ' . $view . ', which would break the import'
        );
    }
    assertD6(!str_contains($dump, 'DEFINER='), 'Dump keeps a DEFINER that will not exist on the target server');
    // v_exponat_detailzeile muss vor den Views stehen, die sie verwenden.
    assertD6(
        strpos($dump, 'VIEW `v_exponat_detailzeile`') < strpos($dump, 'VIEW `v_exponat_unvollstaendig`'),
        'Dump creates a dependent view before the view it builds on'
    );
    assertD6((int) $bericht['backup']['tabellen'] === count($tabellen), 'Dump table count does not match the database');
    assertD6((int) $bericht['backup']['views'] === count($views), 'Dump view count does not match the database');
    assertD6(
        str_contains($dump, 'D6 Nachtlauf Marker ' . $suffix),
        'Dump does not contain the marker row - it would not restore the data'
    );
    assertD6(str_contains($dump, 'SET FOREIGN_KEY_CHECKS=0;'), 'Dump has no foreign key guard and would not import');

    // --- Aufbewahrung ---------------------------------------------------
    // Zweiter Lauf mit --aufbewahrung=0: die Dateien des ersten Laufs bleiben,
    // weil 0 das Abraeumen abschaltet. Die Sekunde muss wechseln, sonst traegt
    // der zweite Lauf denselben Zeitstempel im Dateinamen.
    sleep(1);
    exec($befehl . ' 2>&1', $zweiteAusgabe, $zweiterCode);
    assertD6($zweiterCode === 0, 'Second Nachtlauf failed');
    $dateien = glob($ziel . '/*.sql') ?: [];
    assertD6(count($dateien) === 2, 'Retention 0 unexpectedly removed an earlier dump');

    // Rotation fasst ausschliesslich eigene Dateien an. Ein gemeinsames
    // Backupverzeichnis darf durch --ziel nicht zum Kollateralschaden werden.
    $fremd = $ziel . '/fremdes-backup.sql';
    $fremdJson = $ziel . '/quartalsbericht.json';
    $eigenDump = $ziel . '/museum_test-20200101-000000.sql';
    $eigenReport = $ziel . '/nachtlauf-20200101-000000.json';
    foreach ([$fremd, $fremdJson, $eigenDump, $eigenReport] as $datei) {
        file_put_contents($datei, 'alt');
        touch($datei, time() - 40 * 86400);
    }
    $rotation = escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($skript)
        . ' ' . escapeshellarg('--ziel=' . $ziel) . ' ' . escapeshellarg('--aufbewahrung=14')
        . ' ' . escapeshellarg('--ohne-backup');
    exec($rotation . ' 2>&1', $rotationsAusgabe, $rotationsCode);
    assertD6($rotationsCode === 0, 'Rotation run failed');
    assertD6(is_file($fremd), 'Rotation deleted a foreign SQL file');
    assertD6(is_file($fremdJson), 'Rotation deleted a foreign JSON file');
    assertD6(!is_file($eigenDump), 'Rotation kept its own expired dump');
    assertD6(!is_file($eigenReport), 'Rotation kept its own expired report');

    // Dritter Lauf mit Aufbewahrung 14 Tage entfernt nichts Frisches.
    $mitAufbewahrung = escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($skript)
        . ' ' . escapeshellarg('--ziel=' . $ziel) . ' ' . escapeshellarg('--aufbewahrung=14')
        . ' ' . escapeshellarg('--ohne-backup');
    exec($mitAufbewahrung . ' 2>&1', $dritteAusgabe, $dritterCode);
    assertD6($dritterCode === 0, 'Nachtlauf with --ohne-backup failed');
    $dritte = json_decode(implode("\n", $dritteAusgabe), true, 512, JSON_THROW_ON_ERROR);
    assertD6($dritte['backup'] === 'uebersprungen', '--ohne-backup still wrote a dump');
    assertD6(count(glob($ziel . '/museum_test-*.sql') ?: []) === 2, 'Retention removed a fresh dump');

    // Der Report nennt die vollstaendige Zahl der Befunde, nicht die der
    // aufgelisteten Zeilen.
    $letzterBericht = json_decode((string) file_get_contents((string) json_decode(implode("
", $dritteAusgabe), true, 512, JSON_THROW_ON_ERROR)['bericht']), true, 512, JSON_THROW_ON_ERROR);
    foreach (['konsistenz', 'unvollstaendig'] as $abschnitt) {
        assertD6(array_key_exists('aufgelistet', $letzterBericht[$abschnitt]), 'Report does not separate listed rows from the total');
        assertD6(array_key_exists('abgeschnitten', $letzterBericht[$abschnitt]), 'Report does not flag truncation');
    }
} finally {
    if ($exhibitIds !== []) {
        $placeholders = implode(',', array_fill(0, count($exhibitIds), '?'));
        $pdo->prepare('DELETE FROM exponat WHERE id IN (' . $placeholders . ')')->execute($exhibitIds);
    }
    if ($userId !== null) {
        $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]);
    }
    d6Aufraeumen($ziel);
}

fwrite(STDOUT, "D6 nightly run OK: report contains the planted defect, dump holds all 52 tables and the marker row\n");
