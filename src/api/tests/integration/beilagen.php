<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/http.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/../../src/BeilagenPruefer.php';
require_once __DIR__ . '/../../v1/exponate/beilagen.php';

function assertAttachment(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function attachmentTemp(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'museum_attachment_');
    if ($path === false || file_put_contents($path, $contents) === false) { throw new RuntimeException('Could not create fixture'); }
    return $path;
}

final class VanishingChecksumStorage implements MuseumStorage
{
    private bool $removed = false;
    public function __construct(private MuseumStorage $inner, private string $target) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array { return $this->inner->metadata($relativePath, $deadline); }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string
    {
        if (!$this->removed && $relativePath === $this->target) {
            $this->removed = true;
            $this->inner->delete($relativePath);
        }
        return $this->inner->checksum($relativePath, $deadline);
    }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array { return $this->inner->listFiles($prefix, $deadline, $cursor); }
}

// Prüf- und Aufräumläufe nur in der isolierten Testumgebung, nie gegen uploads/.
require_once __DIR__ . '/../testdatenbank.php';
museum_testlauf_pruefen();
$config = museum_database_config();
assertAttachment($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$projectRoot = museum_project_root(dirname(__DIR__, 4));
$storage = museum_storage($projectRoot);
$suffix = bin2hex(random_bytes(5));
$paths = [];
$orphanTargets = [];

try {
    $column = $pdo->query("SHOW COLUMNS FROM exponat_beilage LIKE 'datei_fehlt'")->fetchColumn();
    assertAttachment($column !== false, 'Apply src/database/v2/04_beilagen.sql before running this test');
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Beilagen-Test', 'erfasser')")
        ->execute(['name' => 'beilage_' . $suffix, 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $detail = $pdo->query('SELECT id, zuordnung_id FROM katalog_detailtyp ORDER BY id LIMIT 1')->fetch();
    $objectNumber = 'TEST-C-' . strtoupper($suffix);
    $pdo->prepare('INSERT INTO exponat (objektnummer, zuordnung_id, detailtyp_id, created_by) VALUES (:nummer, :zuordnung, :detailtyp, :user)')
        ->execute(['nummer' => $objectNumber, 'zuordnung' => $detail['zuordnung_id'], 'detailtyp' => $detail['id'], 'user' => $userId]);
    $exhibitId = (int) $pdo->lastInsertId();
    $directory = museum_beilage_directory($exhibitId);
    assertAttachment((bool) preg_match('#^beilagen/[0-9]{3}/[0-9]{6}$#', $directory), 'ID path convention is wrong');

    $insert = $pdo->prepare('INSERT INTO exponat_beilage (exponat_id, relativer_pfad, dateiname, originalname, mime_typ, dateigroesse, pruefsumme, ist_titelbild, deleted_at, created_by) VALUES (:exponat_id, :pfad, :dateiname, :originalname, :mime, :groesse, :checksum, :titel, :deleted_at, :user)');
    $addRow = static function (string $name, string $checksum, bool $title = false, ?string $deletedAt = null) use ($pdo, $insert, $exhibitId, $directory, $userId): int {
        $insert->execute(['exponat_id' => $exhibitId, 'pfad' => $directory . '/', 'dateiname' => $name, 'originalname' => 'sichtbarer-name.pdf', 'mime' => 'application/pdf', 'groesse' => 10, 'checksum' => $checksum, 'titel' => $title ? 1 : 0, 'deleted_at' => $deletedAt, 'user' => $userId]);
        return (int) $pdo->lastInsertId();
    };

    $missingName = museum_uuid_v4() . '.pdf';
    $missingId = $addRow($missingName, hash('sha256', 'never-found'));
    $restoreName = museum_uuid_v4() . '.pdf';
    $restoreContents = '%PDF-restore-' . $suffix;
    $restoreId = $addRow($restoreName, hash('sha256', $restoreContents));
    $mismatchName = museum_uuid_v4() . '.pdf';
    $mismatchId = $addRow($mismatchName, hash('sha256', 'expected'));
    $mismatchPath = $directory . '/' . $mismatchName;
    $storage->putFile($mismatchPath, attachmentTemp('different'), 'application/pdf'); $paths[] = $mismatchPath;
    $nullSizeName = museum_uuid_v4() . '.pdf';
    $nullSizeContents = '%PDF-size-unknown-' . $suffix;
    $nullSizeId = $addRow($nullSizeName, hash('sha256', $nullSizeContents));
    $pdo->prepare('UPDATE exponat_beilage SET dateigroesse = NULL WHERE id = :id')->execute(['id' => $nullSizeId]);
    $nullSizePath = $directory . '/' . $nullSizeName;
    $storage->putFile($nullSizePath, attachmentTemp($nullSizeContents), 'application/pdf'); $paths[] = $nullSizePath;
    $expiredName = museum_uuid_v4() . '.pdf';
    $expiredContents = 'expired123';
    $expiredChecksum = hash('sha256', $expiredContents);
    $addRow($expiredName, $expiredChecksum, false, date('Y-m-d H:i:s', time() - 31 * 86400));
    $expiredPath = $directory . '/' . $expiredName;
    $storage->putFile($expiredPath, attachmentTemp($expiredContents), 'application/pdf'); $paths[] = $expiredPath;
    $expiredCached = (new MuseumMedienCache($projectRoot, $storage))->fetch($expiredPath, $expiredChecksum);
    assertAttachment(is_array($expiredCached) && is_file($expiredCached['path']), 'Expired attachment was not cached for invalidation test');
    // Entscheidend ist, dass geschrieben werden kann - nicht ein bestimmter
    // Rechtemodus. Frueher wurde hier "weltweit schreibbar" verlangt und die
    // Storage-Schicht warf eine Ausnahme, wenn ein chmod scheiterte. Beim
    // Provider gehoert uploads/ dem FTP-Benutzer, PHP laeuft unter einem
    // anderen: Dort schlaegt jedes chmod fehl, obwohl ueber die Gruppenrechte
    // laengst geschrieben werden koennte. Jeder Upload waere im 500er geendet.
    $attachmentDirectory = $projectRoot . '/uploads/' . $directory;
    clearstatcache(true, $attachmentDirectory);
    assertAttachment(is_writable($attachmentDirectory), 'Attachment directory is not writable');
    $attachmentDirectoryMode = fileperms($attachmentDirectory);
    assertAttachment(
        $attachmentDirectoryMode !== false && ($attachmentDirectoryMode & 0020) === 0020,
        'Attachment directory is not group-writable, CLI repair jobs would lock out the web user'
    );
    assertAttachment(
        ($attachmentDirectoryMode & 0002) === 0,
        'Attachment directory is world-writable'
    );

    $orphanMatch = 'beilagen/999/' . museum_uuid_v4() . '.pdf';
    $storage->putFile($orphanMatch, attachmentTemp($restoreContents), 'application/pdf'); $paths[] = $orphanMatch;
    $orphan = 'beilagen/999/' . museum_uuid_v4() . '.pdf';
    $storage->putFile($orphan, attachmentTemp('%PDF-orphan-' . $suffix), 'application/pdf'); $paths[] = $orphan;
    $oldTemp = $directory . '/' . museum_uuid_v4() . '.pdf.tmp';
    $storage->putFile($oldTemp, attachmentTemp('old-temp'), 'application/pdf'); $paths[] = $oldTemp;
    $oldTempAbsolute = $projectRoot . '/uploads/' . $oldTemp;
    touch($oldTempAbsolute, time() - 90000);

    // Zustand nach einem fehlgeschlagenen MOVE: Die fertige Datei liegt noch
    // unter dem Temporaernamen, der Eintrag zeigt schon auf den Endnamen.
    // Ohne gezielte Behandlung faellt sie unter die 24-Stunden-Regel fuer
    // Uploadreste - und mit ihr das einzige Exemplar der Beilage.
    $promoteContents = '%PDF-promote-' . $suffix;
    $promoteName = museum_uuid_v4() . '.pdf';
    $promoteId = $addRow($promoteName, hash('sha256', $promoteContents));
    $pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 1 WHERE id = :id')->execute(['id' => $promoteId]);
    $promoteTemp = $directory . '/' . $promoteName . '.tmp';
    $storage->putFile($promoteTemp, attachmentTemp($promoteContents), 'application/pdf'); $paths[] = $promoteTemp;
    touch($projectRoot . '/uploads/' . $promoteTemp, time() - 90000);

    // Gegenprobe: gleicher Aufbau, aber die Uebertragung brach mittendrin ab.
    // Der Inhalt passt nicht zur Pruefsumme, also darf nichts befoerdert
    // werden - ein halber Upload ist keine gueltige Beilage.
    $halfName = museum_uuid_v4() . '.pdf';
    $halfId = $addRow($halfName, hash('sha256', '%PDF-complete-' . $suffix));
    $pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 1 WHERE id = :id')->execute(['id' => $halfId]);
    $halfTemp = $directory . '/' . $halfName . '.tmp';
    $storage->putFile($halfTemp, attachmentTemp('%PDF-comp'), 'application/pdf'); $paths[] = $halfTemp;
    touch($projectRoot . '/uploads/' . $halfTemp, time() - 90000);

    $titleOne = $addRow(museum_uuid_v4() . '.jpg', hash('sha256', 'title-one'), true);
    $duplicateRejected = false;
    try { $addRow(museum_uuid_v4() . '.jpg', hash('sha256', 'title-two'), true); } catch (PDOException $e) { $duplicateRejected = $e->getCode() === '23000'; }
    assertAttachment($duplicateRejected, 'Second active title image was not rejected');
    $pdo->prepare('UPDATE exponat_beilage SET deleted_at = NOW() WHERE id = :id')->execute(['id' => $titleOne]);
    $titleTwo = $addRow(museum_uuid_v4() . '.jpg', hash('sha256', 'title-two'), true);
    assertAttachment($titleTwo > 0, 'Soft-deleted title image still blocks a new title image');

    $presented = museum_beilage_present(museum_beilage_select($pdo, $exhibitId, $missingId));
    assertAttachment(!array_key_exists('dateiname', $presented) && !array_key_exists('relativer_pfad', $presented) && !array_key_exists('pruefsumme', $presented), 'Internal UUID/path/checksum leaked through API representation');

    $journal = $projectRoot . '/uploads/.beilagen-operations.jsonl';
    museum_beilage_journal($projectRoot, 'permissions-new-file', ['beilage_id' => $missingId]);
    @chmod($journal, 0666);
    museum_beilage_journal($projectRoot, 'permissions-existing-file', ['beilage_id' => $missingId]);
    clearstatcache(true, $journal);
    $repairedJournalMode = fileperms($journal);
    assertAttachment($repairedJournalMode !== false && ($repairedJournalMode & 0777) === 0660, 'Existing open journal was not repaired to mode 0660');
    $journalBefore = is_file($journal) ? filesize($journal) : 0;
    $pdo->prepare('UPDATE exponat SET objektnummer = :nummer WHERE id = :id')->execute(['nummer' => $objectNumber . '-KORR', 'id' => $exhibitId]);
    assertAttachment($storage->exists($mismatchPath), 'Object number change moved an attachment');
    clearstatcache(true, $journal);
    assertAttachment((is_file($journal) ? filesize($journal) : 0) === $journalBefore, 'Object number change caused a file operation');

    $pruefer = new BeilagenPruefer($pdo, $storage, $projectRoot);
    $findings = $pruefer->pruefen(true, null, null, true);
    // Ohne Zeitbudget muss der Lauf vollstaendig sein. Meldete er sich als
    // abgebrochen, wuerde die Oberflaeche zum Nachfassen auffordern, obwohl
    // nichts offen ist - und die Suche nach verwaisten Dateien fiele aus.
    assertAttachment(!$pruefer->warAbgebrochen(), 'Unbudgeted run reported itself as incomplete');
    clearstatcache(true, $journal);
    $journalMode = fileperms($journal);
    assertAttachment($journalMode !== false && ($journalMode & 0777) === 0660, 'Operations journal does not have exact mode 0660');
    $types = array_unique(array_column($findings, 'typ'));
    foreach (['datei_fehlt', 'verwaiste_datei', 'groessenabweichung', 'pruefsummenabweichung', 'alte_tempdatei', 'upload_unvollendet'] as $type) {
        assertAttachment(in_array($type, $types, true), 'Repair job missed finding type ' . $type);
    }
    assertAttachment(
        count(array_filter($findings, static fn (array $finding): bool => ($finding['typ'] ?? '') === 'groessenabweichung' && ($finding['beilage_id'] ?? null) === $nullSizeId)) === 0,
        'Unknown database size was treated as a zero-byte expectation'
    );
    $fullStats = $pruefer->statistik();
    assertAttachment($fullStats['vollpruefung'] && $fullStats['pruefsummen_geprueft'] > 0, 'Full checksum verification was not executed');

    // Die unterbrochene Befoerderung wurde nachgeholt: Datei am Zielort,
    // Eintrag nicht mehr als fehlend markiert.
    $promotedPath = $directory . '/' . $promoteName; $paths[] = $promotedPath;
    assertAttachment($storage->exists($promotedPath), 'Abandoned temp file was not promoted to its final name');
    assertAttachment(!$storage->exists($promoteTemp), 'Temp file remained after promotion');
    assertAttachment((int) $pdo->query('SELECT datei_fehlt FROM exponat_beilage WHERE id = ' . $promoteId)->fetchColumn() === 0, 'Promoted row is still marked as missing');

    // Der halbe Upload dagegen wurde geloescht und nicht befoerdert.
    assertAttachment(!$storage->exists($directory . '/' . $halfName), 'Incomplete upload was promoted despite a checksum mismatch');
    assertAttachment(!$storage->exists($halfTemp), 'Incomplete temp file was not cleaned up');
    assertAttachment((int) $pdo->query('SELECT datei_fehlt FROM exponat_beilage WHERE id = ' . $halfId)->fetchColumn() === 1, 'Incomplete upload was marked as present');
    assertAttachment((int) $pdo->query('SELECT datei_fehlt FROM exponat_beilage WHERE id = ' . $missingId)->fetchColumn() === 1, 'Missing row was not marked');
    assertAttachment((int) $pdo->query('SELECT datei_fehlt FROM exponat_beilage WHERE id = ' . $restoreId)->fetchColumn() === 0, 'Checksum match was not restored');
    $restoredPath = $directory . '/' . $restoreName; $paths[] = $restoredPath;
    assertAttachment($storage->exists($restoredPath), 'Checksum match was not moved to expected path');
    assertAttachment(!$storage->exists($oldTemp), 'Old temp file was not deleted');
    assertAttachment(!$storage->exists($expiredPath), 'Expired soft-deleted attachment was not removed');
    assertAttachment(!is_file($expiredCached['path']), 'Expired attachment remained in the media cache');
    $orphanFinding = array_values(array_filter($findings, static fn (array $finding): bool => ($finding['typ'] ?? '') === 'verwaiste_datei' && ($finding['path'] ?? '') === $orphan))[0] ?? null;
    assertAttachment(is_array($orphanFinding) && $storage->exists((string) $orphanFinding['ziel']), 'Unmatched orphan was not quarantined');
    $orphanTargets[] = (string) $orphanFinding['ziel'];
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE=1');
    $regular = new BeilagenPruefer($pdo, $storage, $projectRoot);
    $regular->pruefen(false);
    $regularStats = $regular->statistik();
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE');
    assertAttachment(!$regularStats['vollpruefung'], 'Regular run was reported as full verification');
    assertAttachment($regularStats['pruefsummen_geprueft'] <= 1, 'Regular run exceeded its checksum sample');
    assertAttachment($regularStats['metadaten_geprueft'] > $regularStats['pruefsummen_geprueft'], 'Regular run did not prefer metadata checks');

    // Verschwindet eine Datei zwischen PROPFIND und der Stichprobe, muss der
    // Lauf den gerade noch bestaetigten Marker wieder auf fehlend setzen.
    $raceName = museum_uuid_v4() . '.pdf';
    $raceContents = '0123456789';
    $raceId = $addRow($raceName, hash('sha256', $raceContents));
    $racePath = $directory . '/' . $raceName; $paths[] = $racePath;
    $storage->putFile($racePath, attachmentTemp($raceContents), 'application/pdf');
    $racePruefer = new BeilagenPruefer($pdo, new VanishingChecksumStorage($storage, $racePath), $projectRoot);
    $raceFindings = $racePruefer->pruefen(true, null, null, true);
    assertAttachment(
        count(array_filter($raceFindings, static fn (array $finding): bool => ($finding['typ'] ?? '') === 'datei_fehlt' && ($finding['beilage_id'] ?? null) === $raceId)) === 1,
        'Checksum race did not report the vanished file'
    );
    assertAttachment((int) $pdo->query('SELECT datei_fehlt FROM exponat_beilage WHERE id = ' . $raceId)->fetchColumn() === 1, 'Checksum race did not mark the vanished file');

    $second = (new BeilagenPruefer($pdo, $storage, $projectRoot))->pruefen(true);
    assertAttachment(count(array_filter($second, static fn (array $finding): bool => in_array($finding['typ'] ?? '', ['verwaiste_datei', 'alte_tempdatei'], true))) === 0, 'Repair job is not idempotent');

    // Quarantaene wird sichtbar gezaehlt, aber erst nach einem Bericht mit
    // exakt demselben Bestand geloescht. Ein direkter oder veralteter POST
    // kann daher keine zuvor ungesehenen Dateien entfernen.
    $quarantineNow = strtotime('2026-08-14 12:00:00 UTC');
    $oldQuarantine = '.verwaist/20260501/' . museum_uuid_v4() . '.bin';
    $freshQuarantine = '.verwaist/20260814/' . museum_uuid_v4() . '.bin';
    $storage->putFile($oldQuarantine, attachmentTemp('old-quarantine'));
    $storage->putFile($freshQuarantine, attachmentTemp('fresh-quarantine'));
    (new QuarantaenenInventar($projectRoot))->invalidate();
    $paths[] = $oldQuarantine; $paths[] = $freshQuarantine;
    $quarantineReport = new BeilagenPruefer($pdo, $storage, $projectRoot);
    $quarantineFindings = $quarantineReport->pruefen(false, $quarantineNow);
    $quarantineStats = $quarantineReport->statistik()['quarantaene'];
    assertAttachment($quarantineStats['dateien'] >= 2 && $quarantineStats['bytes'] >= 30, 'Quarantine inventory or byte count is missing');
    assertAttachment($quarantineStats['abgelaufen'] === 1 && is_string($quarantineStats['loesch_token']), 'Expired quarantine file was not offered for confirmation');
    assertAttachment(count(array_filter($quarantineFindings, static fn (array $finding): bool => ($finding['typ'] ?? '') === 'quarantaene_abgelaufen')) === 1, 'Expired quarantine finding is missing');
    (new BeilagenPruefer($pdo, $storage, $projectRoot))->pruefen(true, $quarantineNow, null, false, 'stale-token');
    assertAttachment($storage->exists($oldQuarantine), 'Stale confirmation deleted a quarantine file');
    $storage->putFile($oldQuarantine, attachmentTemp('changed-after-report'));
    (new BeilagenPruefer($pdo, $storage, $projectRoot))->pruefen(true, $quarantineNow, null, false, $quarantineStats['loesch_token']);
    assertAttachment($storage->exists($oldQuarantine), 'Changed quarantine file was deleted from a stale inventory');
    $refreshedReport = new BeilagenPruefer($pdo, $storage, $projectRoot);
    $refreshedReport->pruefen(false, $quarantineNow);
    $refreshedToken = $refreshedReport->statistik()['quarantaene']['loesch_token'];
    (new BeilagenPruefer($pdo, $storage, $projectRoot))->pruefen(true, $quarantineNow, null, false, $refreshedToken);
    assertAttachment(!$storage->exists($oldQuarantine), 'Confirmed expired quarantine file was not deleted');
    assertAttachment($storage->exists($freshQuarantine), 'Fresh quarantine file was deleted before retention elapsed');
} finally {
    putenv('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE');
    foreach (array_unique(array_merge($paths, $orphanTargets)) as $path) { try { $storage->delete($path); } catch (Throwable) {} }
    if (isset($exhibitId)) { $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exhibitId]); }
    if (isset($userId)) { $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]); }
}

fwrite(STDOUT, "Attachments OK: ID paths, no UUID leak, title uniqueness and all repair findings verified\n");
