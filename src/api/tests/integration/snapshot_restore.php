<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/../../src/SpeicherSnapshot.php';

function assertSnapshot(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

// Prüf- und Aufräumläufe nur in der isolierten Testumgebung, nie gegen uploads/.
require_once __DIR__ . '/../testdatenbank.php';
museum_testlauf_pruefen();
$config = museum_database_config();
assertSnapshot($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$projectRoot = museum_project_root(dirname(__DIR__, 4));
$storage = new LocalStorage($projectRoot);
$suffix = bin2hex(random_bytes(5));
$backupRoot = sys_get_temp_dir() . '/museum-snapshot-test-' . $suffix;
$restoreRoot = sys_get_temp_dir() . '/museum-restore-test-' . $suffix;
$paths = [];
$userId = null;
$exhibitId = null;
$rootPdo = null;
$restoreDatabase = 'museum_restore_' . $suffix;

try {
    mkdir($backupRoot, 0775, true);
    $old = $backupRoot . '/museum-snapshot-20200101-000000';
    mkdir($old, 0775, true);
    file_put_contents($old . '/manifest.json', '{"format":1}');
    touch($old, time() - 120 * 86400);
    $corrupt = $backupRoot . '/museum-snapshot-20200102-000000';
    mkdir($corrupt, 0775, true);
    file_put_contents($corrupt . '/manifest.json', 'not-json');
    touch($corrupt, time() - 120 * 86400);
    $foreign = $backupRoot . '/fremde-sicherung';
    mkdir($foreign, 0775, true);
    file_put_contents($foreign . '/manifest.json', '{}');
    touch($foreign, time() - 120 * 86400);
    $oldLog = $backupRoot . '/snapshot-lauf-20200101-000000-deadbeef.json';
    file_put_contents($oldLog, '{"format":1,"status":"ok"}');
    touch($oldLog, time() - 120 * 86400);
    $corruptLog = $backupRoot . '/snapshot-lauf-20200102-000000-deadbeef.json';
    file_put_contents($corruptLog, 'not-json');
    touch($corruptLog, time() - 120 * 86400);

    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Snapshot-Test', 'erfasser')")
        ->execute(['name' => 'snapshot_' . $suffix, 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $detail = $pdo->query('SELECT id, zuordnung_id FROM katalog_detailtyp ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $number = 'SNAP-' . strtoupper($suffix);
    $pdo->prepare('INSERT INTO exponat (objektnummer, bezeichnung, zuordnung_id, detailtyp_id, created_by) VALUES (:nummer, :name, :zuordnung, :detailtyp, :user)')
        ->execute(['nummer' => $number, 'name' => 'Restore-Probe', 'zuordnung' => $detail['zuordnung_id'], 'detailtyp' => $detail['id'], 'user' => $userId]);
    $exhibitId = (int) $pdo->lastInsertId();
    $directory = museum_beilage_directory($exhibitId) . '/';
    $fixtures = [
        ['name' => museum_uuid_v4() . '.png', 'mime' => 'image/png', 'bytes' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true)],
        ['name' => museum_uuid_v4() . '.pdf', 'mime' => 'application/pdf', 'bytes' => "%PDF-1.4\nSnapshot restore probe\n%%EOF\n"],
    ];
    $insert = $pdo->prepare('INSERT INTO exponat_beilage (exponat_id, relativer_pfad, dateiname, originalname, mime_typ, dateigroesse, pruefsumme, created_by) VALUES (:exponat, :pfad, :datei, :original, :mime, :bytes, :sha, :user)');
    $ids = [];
    foreach ($fixtures as $index => $fixture) {
        assertSnapshot(is_string($fixture['bytes']), 'Fixture could not be decoded');
        $path = $directory . $fixture['name'];
        $tmp = tempnam(sys_get_temp_dir(), 'snapshot-fixture-');
        file_put_contents($tmp, $fixture['bytes']);
        $storage->putFile($path, $tmp, $fixture['mime']);
        @unlink($tmp);
        $paths[] = $path;
        $insert->execute([
            'exponat' => $exhibitId, 'pfad' => $directory, 'datei' => $fixture['name'],
            'original' => $index === 0 ? 'probe.png' : 'probe.pdf', 'mime' => $fixture['mime'],
            'bytes' => strlen($fixture['bytes']), 'sha' => hash('sha256', $fixture['bytes']), 'user' => $userId,
        ]);
        $ids[] = (int) $pdo->lastInsertId();
    }

    $pdo->exec('UPDATE exponat_beilage SET ist_titelbild = 1 WHERE id = ' . $ids[0]);
    $result = museum_snapshot_erstellen($pdo, $storage, $backupRoot, time(), 90);
    $snapshot = $result['path'];
    assertSnapshot(is_dir($snapshot) && is_file($snapshot . '/manifest.json'), 'Snapshot was not published atomically');
    assertSnapshot(!is_dir($old) && is_dir($corrupt) && is_dir($foreign), 'Retention removed the wrong directory');
    assertSnapshot(!is_file($oldLog) && is_file($corruptLog), 'Retention removed the wrong run log');
    $successLog = json_decode((string) file_get_contents($result['protokoll']), true, 512, JSON_THROW_ON_ERROR);
    assertSnapshot(($successLog['status'] ?? null) === 'ok' && ($successLog['beilagen'] ?? 0) >= 2, 'Successful snapshot run was not logged');
    assertSnapshot(count(glob($backupRoot . '/.*.partial-*', GLOB_ONLYDIR) ?: []) === 0, 'Published snapshot left a partial directory');
    $manifest = museum_snapshot_pruefen($snapshot);
    $fixtureEntries = array_values(array_filter($manifest['beilagen'], static fn (array $file): bool => in_array($file['beilage_id'], $ids, true)));
    assertSnapshot(count($fixtureEntries) === 2, 'Snapshot manifest does not pair both fixture rows with files');
    assertSnapshot(str_contains((string) file_get_contents($snapshot . '/database.sql'), $number), 'Database dump does not contain the restore fixture');

    museum_snapshot_bereitstellen($snapshot, $restoreRoot);
    museum_snapshot_pruefen($restoreRoot);
    foreach ($fixtureEntries as $entry) {
        $restored = $restoreRoot . '/' . $entry['path'];
        assertSnapshot(hash_file('sha256', $restored) === $entry['sha256'], 'Restored attachment checksum differs');
    }
    $blocked = false;
    try { museum_snapshot_bereitstellen($snapshot, $restoreRoot); } catch (RuntimeException $e) { $blocked = $e->getMessage() === 'restore_ziel_nicht_leer'; }
    assertSnapshot($blocked, 'Restore accepted a non-empty target');

    // Auch ein abgebrochener Lauf muss sichtbar bleiben. Dazu wird genau eine
    // bereits im Dump referenzierte Datei nach dem erfolgreichen Teststand
    // absichtlich beschaedigt.
    $brokenPath = $paths[0];
    $brokenTemp = tempnam(sys_get_temp_dir(), 'snapshot-broken-');
    file_put_contents($brokenTemp, 'broken');
    $storage->putFile($brokenPath, $brokenTemp);
    @unlink($brokenTemp);
    $failed = false;
    try { museum_snapshot_erstellen($pdo, $storage, $backupRoot, time() + 1, 90); } catch (RuntimeException $e) { $failed = str_starts_with($e->getMessage(), 'snapshot_beilage_'); }
    assertSnapshot($failed, 'Corrupt attachment did not abort the snapshot');
    $errorLogs = [];
    foreach (glob($backupRoot . '/snapshot-lauf-*.json') ?: [] as $log) {
        try { $entry = json_decode((string) file_get_contents($log), true, 512, JSON_THROW_ON_ERROR); } catch (Throwable) { continue; }
        if (($entry['status'] ?? null) === 'error') { $errorLogs[] = $entry; }
    }
    assertSnapshot(count($errorLogs) === 1 && str_starts_with((string) ($errorLogs[0]['error'] ?? ''), 'snapshot_beilage_'), 'Failed snapshot run was not logged');
    assertSnapshot(count(glob($backupRoot . '/.*.partial-*', GLOB_ONLYDIR) ?: []) === 0, 'Failed snapshot left a partial directory');

    // Der entscheidende Restore-Nachweis: database.sql wird nicht nur auf
    // Textmuster geprueft, sondern in eine wirklich leere MariaDB importiert.
    $rootPassword = (string) getenv('MUSEUM_TEST_DB_ROOT_PASS');
    assertSnapshot($rootPassword !== '', 'Set MUSEUM_TEST_DB_ROOT_PASS for the empty-database restore test');
    $rootPdo = new PDO(
        'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=mysql;charset=utf8mb4',
        'root',
        $rootPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
    );
    $rootPdo->exec('CREATE DATABASE `' . $restoreDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $restorePdo = new PDO(
        'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $restoreDatabase . ';charset=utf8mb4',
        'root',
        $rootPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
    );
    $restorePdo->exec((string) file_get_contents($restoreRoot . '/database.sql'));
    assertSnapshot((int) $restorePdo->query("SELECT COUNT(*) FROM exponat WHERE objektnummer = " . $restorePdo->quote($number))->fetchColumn() === 1, 'Empty-database restore lost the exhibit row');
    assertSnapshot((int) $restorePdo->query('SELECT titelbild_key FROM exponat_beilage WHERE id = ' . $ids[0])->fetchColumn() === 1, 'Restore lost title image');
    $restoredRows = $restorePdo->query('SELECT id, pruefsumme FROM exponat_beilage WHERE exponat_id = ' . $exhibitId . ' ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    assertSnapshot(count($restoredRows) === 2, 'Empty-database restore lost attachment rows');
    foreach ($fixtureEntries as $entry) {
        assertSnapshot(($restoredRows[$entry['beilage_id']] ?? null) === $entry['sha256'], 'Restored database checksum does not match restored file');
    }

    require_once __DIR__ . '/../initialisierung_probe.php';
    pruefeInitialisierung($restorePdo, $restoreRoot, $userId);

    fwrite(STDOUT, "Snapshot restore checks passed: empty MariaDB, PNG and PDF verified by SHA-256\n");
} finally {
    if ($rootPdo instanceof PDO) { try { $rootPdo->exec('DROP DATABASE IF EXISTS `' . $restoreDatabase . '`'); } catch (Throwable) {} }
    foreach ($paths as $path) { try { $storage->delete($path); } catch (Throwable) {} }
    if ($exhibitId !== null) { $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exhibitId]); }
    if ($userId !== null) { $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]); }
    museum_snapshot_entfernen($backupRoot);
    museum_snapshot_entfernen($restoreRoot);
}
