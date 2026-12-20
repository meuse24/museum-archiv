<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Systeminitialisierung.php';

/** Nur für die frisch erstellte Wegwerfkopie des Snapshot-Tests. */
function pruefeInitialisierung(PDO $kopie, string $testRoot, int $admin): void
{
    $db = $kopie->query('SELECT DATABASE()')->fetchColumn();
    if (!preg_match('/^museum_restore_[0-9a-f]{10}$/D', $db)
        || !str_starts_with($testRoot, sys_get_temp_dir() . '/museum-restore-test-')) {
        throw new RuntimeException('Systeminitialisierung nur in einer isolierten Restore-Probe');
    }
    $init = new Systeminitialisierung($kopie, $testRoot, $admin);
    if (!$init->verfuegbar()) {
        fwrite(STDOUT, "Initialisierung deaktiviert.\n");
        return;
    }
    $kopie->exec('DELETE FROM exponat');
    $kopie->prepare("UPDATE benutzer SET rolle = 'admin' WHERE id = ?")->execute([$admin]);
    $stand = $init->vorschau()['stand'];
    $kopie->exec("UPDATE katalog_standort SET bezeichnung = 'Probe' WHERE code = 'st_bregenz'");
    try {
        $init->ausfuehren('leer', $stand, null);
        throw new RuntimeException('Veraltete Vorschau akzeptiert');
    } catch (DomainException $e) {
        assertSnapshot(str_contains($e->getMessage(), 'geändert'), 'Unerwarteter Abbruch');
    }
    $init->ausfuehren('werk', $init->vorschau()['stand'], null);
    assertSnapshot((int) $kopie->query('SELECT COUNT(*) FROM benutzer')->fetchColumn() === 1, 'Konten nicht zurückgesetzt');
    assertSnapshot($kopie->query("SELECT bezeichnung FROM katalog_standort WHERE code = 'st_bregenz'")->fetchColumn() === 'Bregenz LPD',
        'Grunddaten nicht wiederhergestellt');
    // Abweichende Kataloge (wie eine ältere Datenbank ohne st_frastanz) dürfen die Demo nicht verhindern.
    $kopie->exec("DELETE FROM katalog_standort WHERE code = 'st_frastanz'");
    $kopie->exec("UPDATE katalog_zustand SET aktiv = 0 WHERE code = 'zu_4'");
    $kopie->exec("INSERT INTO benutzer (benutzername, email, rolle) VALUES ('probe-erfasser', 'probe@example.invalid', 'erfasser')");
    $init->ausfuehren('demo', $init->vorschau()['stand'], null);
    assertSnapshot((int) $kopie->query("SELECT COUNT(*) FROM katalog_standort WHERE code = 'st_frastanz' AND aktiv = 1")->fetchColumn() === 1
        && (int) $kopie->query("SELECT aktiv FROM katalog_zustand WHERE code = 'zu_4'")->fetchColumn() === 1,
        'Demo hat die Grunddaten nicht wiederhergestellt');
    assertSnapshot((int) $kopie->query('SELECT COUNT(*) FROM benutzer')->fetchColumn() === 2, 'Demo hat Konten gelöscht');
    $demo = $init->vorschau();
    assertSnapshot($demo['exponate'] === 100 && $demo['bewertungen'] === 140 && $demo['beilagen'] === 101,
        'Demo unvollständig');
    assertSnapshot((int) $kopie->query('SELECT COUNT(*) FROM v_exponat_unvollstaendig')->fetchColumn() === 0,
        'Demo erscheint in der Prüfliste');
    assertSnapshot((int) $kopie->query('SELECT COUNT(DISTINCT exponat_id) FROM exponat_beilage WHERE ist_titelbild = 1')->fetchColumn() === 100,
        'Nicht jedes Demo-Exponat hat ein Titelbild');
    assertSnapshot((int) $kopie->query("SELECT COUNT(*) FROM exponat_beilage WHERE beschriftung IS NULL OR beschriftung = ''
        OR urheber IS NULL OR urheber = '' OR aufnahmedatum IS NULL")->fetchColumn() === 0, 'Demo-Beilagen ohne Metadaten');
    assertSnapshot((int) $kopie->query('SELECT ist_titelbild FROM exponat_beilage
        WHERE exponat_id = (SELECT exponat_id FROM exponat_beilage WHERE mime_typ = \'application/pdf\')
        ORDER BY sortierung, id LIMIT 1')->fetchColumn() === 1, 'Titelbild steht nicht vor dem PDF');
    // Direkte Änderungen an Detail- und Zuordnungstabellen müssen die Vorschau ungültig machen.
    foreach (['exponat_bildmedium' => 'UPDATE exponat_bildmedium SET ist_farbe = 1 - COALESCE(ist_farbe, 0) LIMIT 1',
        'exponat_epoche' => 'DELETE FROM exponat_epoche LIMIT 1'] as $tabelle => $sql) {
        $kopie->beginTransaction();
        assertSnapshot($kopie->exec($sql) === 1, "Probe ohne Zeile in $tabelle");
        assertSnapshot($init->vorschau()['stand'] !== $demo['stand'], "Änderung in $tabelle nicht erkannt");
        $kopie->rollBack();
    }
    // Auch ohne Primärschlüssel darf eine Tabelle nicht aus dem Fingerabdruck fallen.
    $kopie->exec('ALTER TABLE exponat_epoche DROP PRIMARY KEY, ADD KEY idx_probe (exponat_id)');
    $ohneSchluessel = $init->vorschau()['stand'];
    $kopie->beginTransaction();
    $kopie->exec('DELETE FROM exponat_epoche LIMIT 1');
    assertSnapshot($init->vorschau()['stand'] !== $ohneSchluessel, 'Tabelle ohne Primärschlüssel nicht erfasst');
    $kopie->rollBack();
    $kopie->exec('ALTER TABLE exponat_epoche ADD PRIMARY KEY (exponat_id, epoche_id), DROP KEY idx_probe');
    $datei = $testRoot . '/uploads/' . $kopie->query('SELECT CONCAT(relativer_pfad, dateiname) FROM exponat_beilage ORDER BY id LIMIT 1')->fetchColumn();
    assertSnapshot(is_file($datei), 'Demokarte fehlt');
    $sicherungen = $init->sicherungen();
    assertSnapshot($sicherungen['anzahl'] >= 2 && $sicherungen['bytes'] > 0, 'Sicherungen nicht gezählt');
    try {
        $init->ausfuehren('json', $demo['stand'], [['bezeichnung' => 'Jahr', 'betrag_eur' => 5, 'bewertungsjahr' => 1800]]);
        throw new RuntimeException('Ungültiges Bewertungsjahr akzeptiert');
    } catch (DomainException $e) {
        assertSnapshot(str_contains($e->getMessage(), 'Eintrag 1'), 'Bewertungsjahr nicht vorab geprüft');
    }
    try {
        $init->ausfuehren('json', $demo['stand'], [['bezeichnung' => 'OK'], ['bezeichnung' => 'Fehler', 'standort' => 'unbekannt']]);
        throw new RuntimeException('Ungültiger Import akzeptiert');
    } catch (DomainException $e) {
        assertSnapshot(str_contains($e->getMessage(), 'Eintrag 2') && $init->vorschau() === $demo && is_file($datei),
            'Fehlerhafter Import hat den Bestand geändert');
    }
    assertSnapshot($init->sicherungen() === $sicherungen, 'Fehlerhafter Import hat eine Sicherung angelegt');

    // Reste abgebrochener Läufe: alte werden entfernt, frische (laufender Vorgang) bleiben.
    $ordner = $testRoot . '/backups/systeminitialisierung';
    $altTmp = "$ordner/archiv-20000101-000000-aaaaaaaaaaaa.zip.tmp";
    $altMedia = "$ordner/archiv-20000101-000000-bbbbbbbbbbbb.zip.media";
    $neuTmp = "$ordner/archiv-20000101-000000-cccccccccccc.zip.tmp";
    file_put_contents($altTmp, 'rest');
    mkdir("$altMedia/beilagen", 0700, true);
    file_put_contents("$altMedia/beilagen/x.png", 'rest');
    file_put_contents($neuTmp, 'laufend');
    touch($altTmp, time() - 7200);
    touch($altMedia, time() - 7200);
    $original = file_get_contents($datei);
    file_put_contents($datei, 'beschädigt');
    try {
        $init->ausfuehren('leer', $demo['stand'], null);
        throw new RuntimeException('Fehlerhafte Sicherung akzeptiert');
    } catch (DomainException $e) {
        assertSnapshot(str_contains($e->getMessage(), 'Prüfsumme') && $init->vorschau() === $demo,
            'Fehlerhafte Sicherung hat den Bestand geändert');
    } finally {
        file_put_contents($datei, $original);
    }
    $result = $init->ausfuehren('json', $demo['stand'], [['bezeichnung' => 'Probe', 'standort' => 'st_bregenz']]);
    assertSnapshot($result['exponate'] === 1 && $result['offen'] === 0 && !is_file($datei), 'Import oder Medienbereinigung fehlgeschlagen');
    assertSnapshot(!file_exists($altTmp) && !file_exists($altMedia), 'Alte Zwischendateien nicht entfernt');
    assertSnapshot(is_file($neuTmp), 'Frische Zwischendatei entfernt');
    unlink($neuTmp);
    $init->ausfuehren('leer', $init->vorschau()['stand'], null);
    assertSnapshot($init->vorschau()['exponate'] === 0, 'Leeres Archiv nicht leer');

    $zip = new ZipArchive();
    assertSnapshot($zip->open($testRoot . '/backups/systeminitialisierung/' . $result['backup']) === true, 'ZIP fehlt');
    $kopie->exec($zip->getFromName('database.sql'));
    assertSnapshot($init->vorschau() === $demo, 'ZIP-Restore weicht vom Demo-Stand ab');
    foreach ($kopie->query('SELECT relativer_pfad, dateiname, pruefsumme FROM exponat_beilage') as $row) {
        $bytes = $zip->getFromName('uploads/' . $row['relativer_pfad'] . $row['dateiname']);
        assertSnapshot(is_string($bytes) && hash('sha256', $bytes) === $row['pruefsumme'], 'ZIP-Medien fehlen');
    }
    $zip->close();
    pruefeWebDavInitialisierung($kopie, $testRoot, $admin);
}

/** Die Probe verwendet ausschließlich einen lokalen WebDAV-Testserver. */
function pruefeWebDavInitialisierung(PDO $kopie, string $testRoot, int $admin): void
{
    $root = $testRoot . '/dav-test';
    mkdir($root . '/config', 0700, true);
    $router = $root . '/router.php';
    file_put_contents($router, <<<'PHP'
<?php
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'MKCOL') { http_response_code(405); return; }
$file = __DIR__ . '/' . hash('sha256', $_SERVER['REQUEST_URI']);
if ($method === 'PUT') {
    file_put_contents($file, file_get_contents('php://input'));
    http_response_code(201);
} elseif (!is_file($file)) {
    http_response_code(404);
} elseif ($method === 'DELETE') {
    unlink($file);
    http_response_code(204);
} else {
    readfile($file);
}
PHP);
    $port = random_int(21000, 29000);
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $router],
        [['pipe', 'r'], ['file', $root . '/log', 'a'], ['file', $root . '/log', 'a']], $pipes, $root);
    assertSnapshot(is_resource($server), 'WebDAV-Testserver konnte nicht starten');
    fclose($pipes[0]);
    $bisher = getenv('MUSEUM_STORAGE_PROFILE');
    try {
        $config = ['base_url' => "http://127.0.0.1:$port", 'root' => 'test', 'user' => 'test', 'pass' => 'test'];
        file_put_contents($root . '/config/webdav.remote.php', '<?php return ' . var_export($config, true) . ';');
        putenv('MUSEUM_STORAGE_PROFILE=remote');
        $init = new Systeminitialisierung($kopie, $root, $admin);
        assertSnapshot($init->status()['speicher'] === 'remote', 'WebDAV-Profil fehlt');
        $kopie->exec('DELETE FROM exponat');
        $init->ausfuehren('demo', $init->vorschau()['stand'], null);
        $files = $kopie->query('SELECT CONCAT(relativer_pfad, dateiname), pruefsumme FROM exponat_beilage')->fetchAll(PDO::FETCH_KEY_PAIR);
        assertSnapshot(count($files) === 101, 'WebDAV-Demo unvollständig');
        $result = $init->ausfuehren('leer', $init->vorschau()['stand'], null);
        $zip = new ZipArchive();
        assertSnapshot($zip->open($root . '/backups/systeminitialisierung/' . $result['backup']) === true, 'WebDAV-ZIP fehlt');
        foreach ($files as $path => $sha) {
            assertSnapshot(hash('sha256', $zip->getFromName('uploads/' . $path)) === $sha, 'WebDAV-Datei nicht gesichert');
            assertSnapshot(!museum_storage($root)->exists($path), 'WebDAV-Datei nicht bereinigt');
        }
        $zip->close();
    } finally {
        putenv($bisher === false ? 'MUSEUM_STORAGE_PROFILE' : "MUSEUM_STORAGE_PROFILE=$bisher");
        proc_terminate($server);
        proc_close($server);
    }
}
