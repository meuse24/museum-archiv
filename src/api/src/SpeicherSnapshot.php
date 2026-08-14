<?php
declare(strict_types=1);

require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/storage.php';

/** @return array{path: string, manifest: array<string, mixed>, protokoll: string} */
function museum_snapshot_erstellen(
    PDO $pdo,
    MuseumStorage $storage,
    string $zielRoot,
    ?int $now = null,
    int $aufbewahrungTage = 90,
): array {
    $now ??= time();
    $zielRoot = rtrim($zielRoot, '/\\');
    if ($zielRoot === '') { throw new InvalidArgumentException('snapshot_ziel_fehlt'); }
    if (!is_dir($zielRoot) && !@mkdir($zielRoot, 0775, true) && !is_dir($zielRoot)) {
        throw new RuntimeException('snapshot_ziel_unverfuegbar');
    }
    $name = 'museum-snapshot-' . date('Ymd-His', $now);
    $final = $zielRoot . DIRECTORY_SEPARATOR . $name;
    $temp = $zielRoot . DIRECTORY_SEPARATOR . '.' . $name . '.partial-' . bin2hex(random_bytes(5));
    $laufId = date('Ymd-His', $now) . '-' . bin2hex(random_bytes(4));
    $protokoll = $zielRoot . DIRECTORY_SEPARATOR . 'snapshot-lauf-' . $laufId . '.json';
    $lauf = ['format' => 1, 'lauf_id' => $laufId, 'gestartet' => date(DATE_ATOM, $now), 'status' => 'running', 'snapshot' => $name];
    museum_snapshot_protokoll_schreiben($protokoll, $lauf);

    try {
        if (file_exists($final)) { throw new RuntimeException('snapshot_existiert_bereits'); }
        if (!mkdir($temp . DIRECTORY_SEPARATOR . 'beilagen', 0775, true)) {
            throw new RuntimeException('snapshot_temp_unverfuegbar');
        }
        [$sql, $beilagen] = museum_backup_mit_snapshot(
            $pdo,
            static function (PDO $snapshotPdo): array {
                $rows = $snapshotPdo->query(
                    'SELECT id, relativer_pfad, dateiname, dateigroesse, pruefsumme '
                    . 'FROM exponat_beilage WHERE deleted_at IS NULL AND datei_fehlt = 0 ORDER BY id'
                )->fetchAll(PDO::FETCH_ASSOC);
                return [museum_backup_dump_sql($snapshotPdo), $rows];
            }
        );
        $pruefung = museum_backup_verify_sql($pdo, $sql);
        if (!$pruefung['vollstaendig']) {
            throw new RuntimeException('snapshot_datenbank_unvollstaendig');
        }
        $sqlPath = $temp . DIRECTORY_SEPARATOR . 'database.sql';
        if (file_put_contents($sqlPath, $sql, LOCK_EX) === false) {
            throw new RuntimeException('snapshot_datenbank_schreibfehler');
        }

        $dateien = [];
        foreach ($beilagen as $row) {
            $relative = str_replace('\\', '/', (string) $row['relativer_pfad'] . (string) $row['dateiname']);
            if (!str_starts_with($relative, 'beilagen/') || str_contains($relative, '..')) {
                throw new RuntimeException('snapshot_ungueltiger_pfad_' . (int) $row['id']);
            }
            $local = $temp . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $dir = dirname($local);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException('snapshot_verzeichnis_fehler');
            }
            if (!$storage->copyToFile($relative, $local)) {
                throw new RuntimeException('snapshot_beilage_fehlt_' . (int) $row['id']);
            }
            $bytes = filesize($local);
            $sha256 = hash_file('sha256', $local);
            if ($bytes === false || !is_string($sha256)) {
                throw new RuntimeException('snapshot_beilage_lesefehler_' . (int) $row['id']);
            }
            $erwartet = strtolower((string) ($row['pruefsumme'] ?? ''));
            if ($erwartet !== '' && !hash_equals($erwartet, $sha256)) {
                throw new RuntimeException('snapshot_beilage_pruefsumme_' . (int) $row['id']);
            }
            if ($row['dateigroesse'] !== null && (int) $row['dateigroesse'] !== $bytes) {
                throw new RuntimeException('snapshot_beilage_groesse_' . (int) $row['id']);
            }
            $dateien[] = ['beilage_id' => (int) $row['id'], 'path' => $relative, 'bytes' => $bytes, 'sha256' => $sha256];
        }

        $manifest = [
            'format' => 1,
            'erstellt' => date(DATE_ATOM, $now),
            'datenbank' => [
                'datei' => 'database.sql',
                'bytes' => filesize($sqlPath),
                'sha256' => hash_file('sha256', $sqlPath),
                'tabellen' => $pruefung['tabellen'],
                'views' => $pruefung['views'],
            ],
            'beilagen' => $dateien,
        ];
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($manifestJson) || file_put_contents($temp . DIRECTORY_SEPARATOR . 'manifest.json', $manifestJson . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('snapshot_manifest_fehler');
        }
        if (!@rename($temp, $final)) {
            throw new RuntimeException('snapshot_veroeffentlichen_fehler');
        }
        museum_snapshot_aufbewahrung($zielRoot, $now, $aufbewahrungTage, $final);
        $lauf = [...$lauf, 'status' => 'ok', 'beendet' => date(DATE_ATOM), 'pfad' => $final, 'beilagen' => count($dateien), 'datenbank_sha256' => $manifest['datenbank']['sha256']];
        museum_snapshot_protokoll_schreiben($protokoll, $lauf);
        return ['path' => $final, 'manifest' => $manifest, 'protokoll' => $protokoll];
    } catch (Throwable $e) {
        museum_snapshot_entfernen($temp);
        try {
            museum_snapshot_protokoll_schreiben($protokoll, [...$lauf, 'status' => 'error', 'beendet' => date(DATE_ATOM), 'error' => $e->getMessage()]);
        } catch (Throwable) {}
        throw $e;
    }
}

/** @param array<string, mixed> $inhalt */
function museum_snapshot_protokoll_schreiben(string $path, array $inhalt): void
{
    $json = json_encode($inhalt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $temp = $path . '.tmp-' . bin2hex(random_bytes(4));
    if (!is_string($json) || file_put_contents($temp, $json . PHP_EOL, LOCK_EX) === false || !@rename($temp, $path)) {
        @unlink($temp);
        throw new RuntimeException('snapshot_protokoll_fehler');
    }
}

/** @return array<string, mixed> */
function museum_snapshot_pruefen(string $snapshot): array
{
    $snapshot = rtrim($snapshot, '/\\');
    $manifestPath = $snapshot . DIRECTORY_SEPARATOR . 'manifest.json';
    $manifest = is_file($manifestPath)
        ? json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR)
        : null;
    if (!is_array($manifest) || ($manifest['format'] ?? null) !== 1) {
        throw new RuntimeException('snapshot_manifest_ungueltig');
    }
    $eintraege = array_merge([$manifest['datenbank'] ?? []], $manifest['beilagen'] ?? []);
    foreach ($eintraege as $eintrag) {
        $relative = (string) ($eintrag['datei'] ?? $eintrag['path'] ?? '');
        if ($relative === '' || str_contains($relative, '..')) { throw new RuntimeException('snapshot_manifest_ungueltig'); }
        $path = $snapshot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $bytes = is_file($path) ? filesize($path) : false;
        $sha256 = is_file($path) ? hash_file('sha256', $path) : false;
        if ($bytes === false || $bytes !== (int) ($eintrag['bytes'] ?? -1) || !is_string($sha256)
            || !hash_equals((string) ($eintrag['sha256'] ?? ''), $sha256)) {
            throw new RuntimeException('snapshot_pruefung_fehlgeschlagen_' . $relative);
        }
    }
    return $manifest;
}

/** Stellt einen geprueften Snapshot ausschliesslich in ein leeres Ziel bereit. */
function museum_snapshot_bereitstellen(string $snapshot, string $ziel): void
{
    $manifest = museum_snapshot_pruefen($snapshot);
    $ziel = rtrim($ziel, '/\\');
    if ($ziel === '' || (is_dir($ziel) && (new FilesystemIterator($ziel))->valid())) {
        throw new RuntimeException('restore_ziel_nicht_leer');
    }
    if (!is_dir($ziel) && !@mkdir($ziel, 0775, true) && !is_dir($ziel)) {
        throw new RuntimeException('restore_ziel_unverfuegbar');
    }
    $relativePaths = ['database.sql'];
    foreach ($manifest['beilagen'] as $datei) { $relativePaths[] = (string) $datei['path']; }
    foreach ($relativePaths as $relative) {
        $source = rtrim($snapshot, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $target = $ziel . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new RuntimeException('restore_verzeichnis_fehler');
        }
        if (!copy($source, $target)) { throw new RuntimeException('restore_kopierfehler_' . $relative); }
    }
    if (!copy(rtrim($snapshot, '/\\') . DIRECTORY_SEPARATOR . 'manifest.json', $ziel . DIRECTORY_SEPARATOR . 'manifest.json')) {
        throw new RuntimeException('restore_manifest_kopierfehler');
    }
    museum_snapshot_pruefen($ziel);
}

function museum_snapshot_aufbewahrung(string $root, int $now, int $tage, string $geschuetzt): void
{
    if ($tage <= 0) { return; }
    $grenze = $now - $tage * 86400;
    foreach (glob($root . DIRECTORY_SEPARATOR . 'museum-snapshot-*', GLOB_ONLYDIR) ?: [] as $dir) {
        if ($dir === $geschuetzt || preg_match('/^museum-snapshot-\d{8}-\d{6}$/', basename($dir)) !== 1) { continue; }
        $manifestPath = $dir . DIRECTORY_SEPARATOR . 'manifest.json';
        if (!is_file($manifestPath) || filemtime($dir) >= $grenze) { continue; }
        try {
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            continue;
        }
        if (is_array($manifest) && ($manifest['format'] ?? null) === 1) {
            museum_snapshot_entfernen($dir);
        }
    }
    foreach (glob($root . DIRECTORY_SEPARATOR . 'snapshot-lauf-*.json') ?: [] as $log) {
        if (!is_file($log) || filemtime($log) >= $grenze || preg_match('/^snapshot-lauf-\d{8}-\d{6}-[0-9a-f]{8}\.json$/', basename($log)) !== 1) { continue; }
        try { $inhalt = json_decode((string) file_get_contents($log), true, 512, JSON_THROW_ON_ERROR); } catch (Throwable) { continue; }
        if (is_array($inhalt) && ($inhalt['format'] ?? null) === 1 && in_array($inhalt['status'] ?? null, ['ok', 'error'], true)) { @unlink($log); }
    }
}

function museum_snapshot_entfernen(string $directory): void
{
    if (!is_dir($directory)) { return; }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname()); }
    @rmdir($directory);
}
