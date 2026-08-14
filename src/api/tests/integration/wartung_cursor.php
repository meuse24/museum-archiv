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
    public function exists(string $relativePath): bool { return $this->inner->exists($relativePath); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath): ?string
    {
        $this->checksumCalls[$relativePath] = ($this->checksumCalls[$relativePath] ?? 0) + 1;
        usleep($this->delayMicroseconds);
        return $this->inner->checksum($relativePath);
    }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array
    {
        return $this->inner->listFiles($prefix, $deadline, $cursor);
    }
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
assertCursor($config['name'] === 'museum_v2', 'Integration test requires museum_v2');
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

    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, anzeigename, rolle) VALUES (:name, :hash, 'Cursor-Test', 'erfasser')")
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

    // Expliziter Listenvertrag: ein sofortiger Abbruch ist als unvollstaendig
    // erkennbar und sein Cursor kann anschliessend abgeschlossen werden.
    $partial = $storage->listFiles('beilagen', microtime(true) - 1);
    assertCursor($partial['complete'] === false && is_array($partial['cursor']), 'Local listing hid an expired deadline');
    $complete = $storage->listFiles('beilagen', null, $partial['cursor']);
    assertCursor($complete['complete'] === true && count($complete['files']) === 3, 'Local listing cursor did not resume');

    file_put_contents($root . '/uploads/.wartung-cursor.json', '{}');
    file_put_contents($root . '/uploads/.wartung-cursor.lock', '');
    file_put_contents($root . '/uploads/.wartung-cursor.json.aabbcc.tmp', '{}');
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
    $zip->close();

    echo "Maintenance cursor integration checks passed\n";
} finally {
    if ($exhibitId !== null) { $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exhibitId]); }
    if ($userId !== null) { $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]); }
    cursorRemoveTree($root);
}
