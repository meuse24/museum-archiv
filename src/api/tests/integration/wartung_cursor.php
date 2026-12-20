<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/http.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/../../src/BeilagenPruefer.php';
require_once __DIR__ . '/../../src/backup.php';

function assertCursor(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

final class DelayedCursorStorage implements MuseumStorage
{
    /** @var array<string, int> */
    public array $checksumCalls = [];

    public function __construct(private MuseumStorage $inner, private int $delayMicroseconds) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array { return $this->inner->metadata($relativePath, $deadline); }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string
    {
        $this->checksumCalls[$relativePath] = ($this->checksumCalls[$relativePath] ?? 0) + 1;
        usleep($this->delayMicroseconds);
        return $this->inner->checksum($relativePath, $deadline);
    }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array
    {
        return $this->inner->listFiles($prefix, $deadline, $cursor);
    }
}

final class ChunkedCursorStorage implements MuseumStorage
{
    /** @var array<string, int> */
    public array $checksumCalls = [];
    /** @param list<array{path: string, modified_at: int}> $firstBatch */
    public function __construct(private MuseumStorage $inner, private array $firstBatch) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array { return $this->inner->metadata($relativePath, $deadline); }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string
    {
        $this->checksumCalls[$relativePath] = ($this->checksumCalls[$relativePath] ?? 0) + 1;
        if (str_starts_with($relativePath, 'beilagen/cursor-orphans/')) { usleep(600_000); }
        return $this->inner->checksum($relativePath, $deadline);
    }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array
    {
        if ($prefix !== 'beilagen') {
            return $this->inner->listFiles($prefix, $deadline, $cursor);
        }
        if (($cursor['step'] ?? null) === 1) {
            return ['files' => [], 'complete' => true, 'cursor' => null];
        }
        // Ein absichtlich grosser Traversalzustand macht sichtbar, falls er
        // doch wieder bei jedem Datei-Fortschritt serialisiert wird.
        $visited = [];
        foreach (range(1, 5000) as $number) { $visited[] = 'beilagen/' . $number; }
        return ['files' => $this->firstBatch, 'complete' => false, 'cursor' => ['step' => 1, 'visited' => $visited]];
    }
}

final class ChunkedQuarantineStorage implements MuseumStorage
{
    public int $quarantineListCalls = 0;
    /** @param list<array{path: string, modified_at: int, size: int}> $files */
    public function __construct(private MuseumStorage $inner, private array $files) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array { return $this->inner->metadata($relativePath, $deadline); }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string { return $this->inner->checksum($relativePath, $deadline); }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array
    {
        if ($prefix !== '.verwaist') { return $this->inner->listFiles($prefix, $deadline, $cursor); }
        $this->quarantineListCalls++;
        if (($cursor['step'] ?? null) === 1) {
            return ['files' => [$this->files[1]], 'complete' => true, 'cursor' => null];
        }
        return ['files' => [$this->files[0]], 'complete' => false, 'cursor' => ['step' => 1]];
    }
}

final class DeadlineCursorStorage implements MuseumStorage
{
    public function __construct(private MuseumStorage $inner, private int $delayMicroseconds) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array
    {
        usleep($this->delayMicroseconds);
        if ($deadline !== null && microtime(true) >= $deadline) {
            throw new RuntimeException('webdav_deadline_exceeded');
        }
        return $this->inner->metadata($relativePath, $deadline);
    }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string { return $this->inner->checksum($relativePath, $deadline); }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array { return $this->inner->listFiles($prefix, $deadline, $cursor); }
}

function cursorTemp(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'museum_cursor_file_');
    if ($path === false || file_put_contents($path, $contents) === false) { throw new RuntimeException('Could not create cursor fixture'); }
    return $path;
}

function cursorRemoveTree(string $directory): void
{
    if (!is_dir($directory)) { return; }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
    }
    @rmdir($directory);
}

$config = museum_database_config();
assertCursor($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$root = sys_get_temp_dir() . '/museum-cursor-' . bin2hex(random_bytes(6));
mkdir($root . '/uploads', 0775, true);
$storage = new LocalStorage($root);
$delayed = new DelayedCursorStorage($storage, 600_000);
$suffix = bin2hex(random_bytes(5));
$userId = null;
$exhibitId = null;
$paths = [];

try {
    // Lock und atomare Zustandsdatei isoliert pruefen.
    $firstLock = new WartungsCursor($root);
    $locked = false;
    try { new WartungsCursor($root); } catch (RuntimeException $e) { $locked = $e->getMessage() === 'wartung_already_running'; }
    assertCursor($locked, 'Concurrent maintenance run was not rejected');
    unset($firstLock);

    file_put_contents($root . '/uploads/.wartung-cursor.json', '{"version":1,"phase":"storage","pending_files":[false]}');
    $corruptReader = new WartungsCursor($root);
    $corrupt = $corruptReader->load();
    unset($corruptReader);
    assertCursor($corrupt['phase'] === 'database' && $corrupt['last_id'] === 0, 'Invalid cursor did not restart safely');

    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Cursor-Test', 'erfasser')")
        ->execute(['name' => 'cursor_' . $suffix, 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $detail = $pdo->query('SELECT id, zuordnung_id FROM katalog_detailtyp ORDER BY id LIMIT 1')->fetch();
    $pdo->prepare('INSERT INTO exponat (objektnummer, zuordnung_id, detailtyp_id, created_by) VALUES (:nummer, :zuordnung, :detailtyp, :user)')
        ->execute(['nummer' => 'CURSOR-' . strtoupper($suffix), 'zuordnung' => $detail['zuordnung_id'], 'detailtyp' => $detail['id'], 'user' => $userId]);
    $exhibitId = (int) $pdo->lastInsertId();
    $directory = museum_beilage_directory($exhibitId);
    $insert = $pdo->prepare('INSERT INTO exponat_beilage (exponat_id, relativer_pfad, dateiname, originalname, mime_typ, dateigroesse, pruefsumme, created_by) VALUES (:exponat_id, :pfad, :dateiname, :originalname, :mime, :groesse, :pruefsumme, :user)');
    $ids = [];
    foreach (range(1, 3) as $number) {
        $contents = '%PDF-cursor-' . $suffix . '-' . $number;
        $name = museum_uuid_v4() . '.pdf';
        $path = $directory . '/' . $name;
        $storage->putFile($path, cursorTemp($contents), 'application/pdf');
        $paths[] = $path;
        $insert->execute([
            'exponat_id' => $exhibitId, 'pfad' => $directory . '/', 'dateiname' => $name,
            'originalname' => 'cursor-' . $number . '.pdf', 'mime' => 'application/pdf',
            'groesse' => strlen($contents), 'pruefsumme' => hash('sha256', $contents), 'user' => $userId,
        ]);
        $ids[] = (int) $pdo->lastInsertId();
    }

    $seed = new WartungsCursor($root);
    $seed->save([
        'phase' => 'database', 'last_id' => $ids[0] - 1, 'storage_cursor' => null,
        'pending_files' => [], 'storage_complete' => false,
    ]);
    unset($seed);

    $first = new BeilagenPruefer($pdo, $delayed, $root);
    $first->pruefen(true, null, 1);
    assertCursor($first->warAbgebrochen(), 'First budgeted run unexpectedly completed');
    $stateReader = new WartungsCursor($root);
    $state = $stateReader->load();
    unset($stateReader);
    assertCursor((int) $state['last_id'] >= $ids[0] && (int) $state['last_id'] < $ids[2], 'Database cursor did not advance to a strict middle position');

    $second = new BeilagenPruefer($pdo, $delayed, $root);
    $second->pruefen(true, null, 1);
    assertCursor(!$second->warAbgebrochen(), 'Second budgeted run did not finish from the cursor');
    assertCursor(!is_file($root . '/uploads/.wartung-cursor.json'), 'Completed cycle kept its cursor');
    foreach ($paths as $path) {
        assertCursor(($delayed->checksumCalls[$path] ?? 0) === 1, 'A resumed run checked an already completed attachment again');
    }

    // Eine im letzten erlaubten Zugriff ablaufende Restfrist ist ein
    // kontrollierter Teilabbruch, kein Speicherausfall. Die betroffene Zeile
    // bleibt offen und wird beim naechsten Aufruf wiederholt.
    $deadlineSeed = new WartungsCursor($root);
    $deadlineSeed->save([
        'phase' => 'database', 'last_id' => $ids[0] - 1, 'storage_cursor' => null,
        'pending_files' => [], 'storage_complete' => false,
    ]);
    unset($deadlineSeed);
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE=0');
    $deadlineRun = new BeilagenPruefer($pdo, new DeadlineCursorStorage($storage, 600_000), $root);
    $deadlineRun->pruefen(true, null, 1);
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE');
    assertCursor($deadlineRun->warAbgebrochen(), 'Deadline exhaustion was not returned as a partial run');
    $deadlineStateReader = new WartungsCursor($root);
    $deadlineState = $deadlineStateReader->load();
    unset($deadlineStateReader);
    assertCursor((int) $deadlineState['last_id'] === $ids[0], 'Deadline cursor advanced past an unfinished attachment');
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE=0');
    $deadlineReport = new BeilagenPruefer($pdo, new DeadlineCursorStorage($storage, 600_000), $root);
    $deadlineReport->pruefen(false, null, 1);
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE');
    assertCursor($deadlineReport->warAbgebrochen(), 'Read-only deadline exhaustion was reported as a storage error');
    $deadlineResume = new BeilagenPruefer($pdo, $storage, $root);
    $deadlineResume->pruefen(true, null, 1);
    assertCursor(!$deadlineResume->warAbgebrochen(), 'Deadline cursor did not resume cleanly');
    assertCursor(!is_file($root . '/uploads/.wartung-cursor.json'), 'Resumed deadline cycle kept its cursor');

    // Der schwierigere Zweig: listFiles liefert einen unvollstaendigen
    // Storage-Batch, dessen Dateien nicht mehr in dasselbe Zeitbudget passen.
    $orphanFiles = [];
    foreach (range(1, 3) as $number) {
        $path = 'beilagen/cursor-orphans/' . $number . '.pdf';
        $storage->putFile($path, cursorTemp('%PDF-orphan-' . $suffix . '-' . $number), 'application/pdf');
        $orphanFiles[] = ['path' => $path, 'modified_at' => time() - 90000];
    }
    $chunked = new ChunkedCursorStorage($storage, $orphanFiles);
    $storageFirst = new BeilagenPruefer($pdo, $chunked, $root);
    $storageFirst->pruefen(true, null, 1);
    assertCursor($storageFirst->warAbgebrochen(), 'Incomplete storage listing unexpectedly completed');
    $mainCursor = (string) file_get_contents($root . '/uploads/.wartung-cursor.json');
    $mainState = json_decode($mainCursor, true, 512, JSON_THROW_ON_ERROR);
    $progressState = json_decode((string) file_get_contents($root . '/uploads/.wartung-cursor.progress.json'), true, 512, JSON_THROW_ON_ERROR);
    assertCursor(count($mainState['pending_files']) === 3, 'Storage batch was not persisted');
    assertCursor($mainState['pending_index'] === 0 && $progressState['pending_index'] > 0 && $progressState['pending_index'] < 3, 'Per-file progress was not separated from the large cursor');
    $mainHash = hash('sha256', $mainCursor);

    $storageSecond = new BeilagenPruefer($pdo, $chunked, $root);
    $storageSecond->pruefen(true, null, 1);
    assertCursor($storageSecond->warAbgebrochen(), 'Drained pending batch hid the still-open directory cursor');
    assertCursor(hash_file('sha256', $root . '/uploads/.wartung-cursor.json') === $mainHash, 'Pending-file progress rewrote the large traversal cursor');

    $storageThird = new BeilagenPruefer($pdo, $chunked, $root);
    $storageThird->pruefen(true, null, 1);
    assertCursor(!$storageThird->warAbgebrochen(), 'Storage traversal cursor did not complete on the next call');
    assertCursor(!is_file($root . '/uploads/.wartung-cursor.json') && !is_file($root . '/uploads/.wartung-cursor.progress.json'), 'Completed storage cycle kept cursor files');
    foreach ($orphanFiles as $file) {
        assertCursor(($chunked->checksumCalls[$file['path']] ?? 0) === 1, 'Pending storage file was processed more than once');
    }

    // Auch die rekursive Quarantaene-Auflistung setzt ueber mehrere
    // Webbudgets fort. Der Hauptlauf ist bereits fertig und wird dabei nicht
    // erneut von der Datenbankphase an gestartet.
    $quarantineNow = strtotime('2026-08-14 12:00:00 UTC');
    $quarantineFiles = [
        ['path' => '.verwaist/20260101/first.bin', 'modified_at' => $quarantineNow - 1000, 'size' => 5],
        ['path' => '.verwaist/20260102/second.bin', 'modified_at' => $quarantineNow - 900, 'size' => 6],
    ];
    (new QuarantaenenInventar($root))->invalidate();
    $quarantineSeed = new WartungsCursor($root);
    $quarantineSeed->save(['phase' => 'quarantine']);
    unset($quarantineSeed);
    $chunkedQuarantine = new ChunkedQuarantineStorage($storage, $quarantineFiles);
    $quarantineFirst = new BeilagenPruefer($pdo, $chunkedQuarantine, $root);
    $quarantineFirst->pruefen(true, $quarantineNow, 1);
    assertCursor($quarantineFirst->warAbgebrochen(), 'Incomplete quarantine inventory was reported as complete');
    assertCursor($quarantineFirst->statistik()['quarantaene']['dateien'] === 1, 'Partial quarantine inventory lost its first batch');
    $quarantineStateReader = new WartungsCursor($root);
    $quarantineState = $quarantineStateReader->load();
    unset($quarantineStateReader);
    assertCursor($quarantineState['phase'] === 'quarantine', 'Main cursor did not remain in quarantine phase');
    $quarantineSecond = new BeilagenPruefer($pdo, $chunkedQuarantine, $root);
    $quarantineFindings = $quarantineSecond->pruefen(true, $quarantineNow, 1);
    $quarantineStats = $quarantineSecond->statistik()['quarantaene'];
    assertCursor(!$quarantineSecond->warAbgebrochen(), 'Quarantine inventory did not resume');
    assertCursor($quarantineStats['vollstaendig'] === true && $quarantineStats['dateien'] === 2, 'Resumed quarantine inventory is incomplete');
    assertCursor(count($quarantineFindings) === 2 && is_string($quarantineStats['loesch_token']), 'Complete quarantine inventory produced no confirmation set');
    assertCursor($chunkedQuarantine->quarantineListCalls === 2, 'Quarantine traversal restarted instead of resuming');
    assertCursor(!is_file($root . '/uploads/.wartung-cursor.json'), 'Completed quarantine phase kept the main cursor');

    // Der lesende GET-Bericht hat absichtlich keinen Hauptcursor, nutzt aber
    // dasselbe technische Inventar. Zwei Berichte setzen den Remote-Abstieg
    // fort; ein dritter liest den frischen Komplettstand ohne neuen Zugriff.
    (new QuarantaenenInventar($root))->invalidate();
    $reportStorage = new ChunkedQuarantineStorage($storage, $quarantineFiles);
    $quarantineReportFirst = new BeilagenPruefer($pdo, $reportStorage, $root);
    $quarantineReportFirst->pruefen(false, $quarantineNow, 1);
    assertCursor($quarantineReportFirst->warAbgebrochen(), 'Read-only quarantine report hid its partial inventory');
    $quarantineReportSecond = new BeilagenPruefer($pdo, $reportStorage, $root);
    $quarantineReportSecond->pruefen(false, $quarantineNow, 1);
    assertCursor(!$quarantineReportSecond->warAbgebrochen(), 'Read-only quarantine report did not resume');
    assertCursor($quarantineReportSecond->statistik()['quarantaene']['dateien'] === 2, 'Read-only resumed inventory lost files');
    $quarantineCachedReport = new BeilagenPruefer($pdo, $reportStorage, $root);
    $quarantineCachedReport->pruefen(false, $quarantineNow, 1);
    assertCursor(!$quarantineCachedReport->warAbgebrochen(), 'Fresh quarantine inventory was not reusable');
    assertCursor($reportStorage->quarantineListCalls === 2, 'Fresh quarantine inventory triggered another WebDAV traversal');

    // Ein expliziter CLI-Vollauf darf einen alten Storage-Cursor nicht als
    // Vorwand nehmen, die Datenbankphase aus seinem Bericht auszulassen.
    $absoluteMismatch = $root . '/uploads/' . $paths[0];
    file_put_contents($absoluteMismatch, 'changed-after-cursor');
    $stale = new WartungsCursor($root);
    $stale->save([
        'phase' => 'storage', 'last_id' => $ids[2], 'storage_cursor' => ['after' => 'beilagen/zzz'],
        'pending_files' => [], 'pending_index' => 0, 'batch_id' => null, 'storage_complete' => false,
    ]);
    unset($stale);
    $fullRun = new BeilagenPruefer($pdo, $storage, $root);
    $fullFindings = $fullRun->pruefen(true);
    assertCursor(
        count(array_filter($fullFindings, static fn (array $finding): bool => ($finding['typ'] ?? null) === 'pruefsummenabweichung' && ($finding['path'] ?? null) === $paths[0])) === 1,
        'Unbudgeted full run silently skipped the database phase'
    );
    assertCursor(!is_file($root . '/uploads/.wartung-cursor.json'), 'Unbudgeted full run kept a stale cursor');

    // Expliziter Listenvertrag: ein sofortiger Abbruch ist als unvollstaendig
    // erkennbar und sein Cursor kann anschliessend abgeschlossen werden.
    $partial = $storage->listFiles('beilagen', microtime(true) - 1);
    assertCursor($partial['complete'] === false && is_array($partial['cursor']), 'Local listing hid an expired deadline');
    $complete = $storage->listFiles('beilagen', null, $partial['cursor']);
    assertCursor($complete['complete'] === true && count($complete['files']) === 3, 'Local listing cursor did not resume');

    file_put_contents($root . '/uploads/.wartung-cursor.json', '{}');
    file_put_contents($root . '/uploads/.wartung-cursor.lock', '');
    file_put_contents($root . '/uploads/.wartung-cursor.json.aabbcc.tmp', '{}');
    file_put_contents($root . '/uploads/.wartung-cursor.progress.json', '{}');
    file_put_contents($root . '/uploads/.wartung-cursor.progress.json.aabbcc.tmp', '{}');
    file_put_contents($root . '/uploads/.quarantaene-inventar.json.aabbcc.tmp', '{}');
    file_put_contents($root . '/uploads/.quarantaene-inventar.generation.aabbcc.tmp', '{}');
    mkdir($root . '/uploads/.cache/aa', 0775, true);
    file_put_contents($root . '/uploads/.cache/aa/cache.bin', 'cache');
    $zipPath = $root . '/cursor-backup.zip';
    $zip = new ZipArchive();
    assertCursor($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Could not create cursor backup fixture');
    museum_backup_add_directory_to_zip($zip, $root . '/uploads', 'uploads/');
    $zip->close();
    $zip = new ZipArchive(); $zip->open($zipPath);
    assertCursor($zip->locateName('uploads/' . $paths[0]) !== false, 'Backup filter removed an attachment');
    assertCursor($zip->locateName('uploads/.wartung-cursor.json') === false, 'Backup contains maintenance cursor');
    assertCursor($zip->locateName('uploads/.wartung-cursor.lock') === false, 'Backup contains maintenance lock');
    assertCursor($zip->locateName('uploads/.wartung-cursor.json.aabbcc.tmp') === false, 'Backup contains cursor temp file');
    assertCursor($zip->locateName('uploads/.wartung-cursor.progress.json') === false, 'Backup contains cursor progress file');
    assertCursor($zip->locateName('uploads/.wartung-cursor.progress.json.aabbcc.tmp') === false, 'Backup contains progress temp file');
    assertCursor($zip->locateName('uploads/.quarantaene-inventar.json') === false, 'Backup contains quarantine inventory');
    assertCursor($zip->locateName('uploads/.quarantaene-inventar.lock') === false, 'Backup contains quarantine inventory lock');
    assertCursor($zip->locateName('uploads/.quarantaene-inventar.generation') === false, 'Backup contains quarantine generation');
    assertCursor($zip->locateName('uploads/.quarantaene-inventar.json.aabbcc.tmp') === false, 'Backup contains quarantine inventory temp file');
    assertCursor($zip->locateName('uploads/.quarantaene-inventar.generation.aabbcc.tmp') === false, 'Backup contains quarantine generation temp file');
    assertCursor($zip->locateName('uploads/.cache/aa/cache.bin') === false, 'Backup contains media cache');
    $zip->close();

    echo "Maintenance cursor integration checks passed\n";
} finally {
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE');
    if ($exhibitId !== null) { $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exhibitId]); }
    if ($userId !== null) { $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]); }
    cursorRemoveTree($root);
}
