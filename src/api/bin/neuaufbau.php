<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/Deploymentpruefung.php';
require_once __DIR__ . '/../src/backup.php';
require_once __DIR__ . '/../src/sqlskript.php';

// Baut die Datenbank der Erstinstallation auf. Aufruf durch world4you-release.sh:
//   neuaufbau.php --umgebung=staging|production [--paket=<Pruefsummenliste>]
//     Nur eine Datenbank ohne Tabellen wird aufgebaut, eine vorhandene wird geprueft.
//   ... --vorschau            nur staging: zeigt, was ein Reset loescht, und aendert nichts
//   ... --sicherung=<Ordner>  nur staging: sichert Datenbank und WebDAV in den neuen Ordner und leert beides
$optionen = getopt('', ['umgebung:', 'paket:', 'sicherung:', 'vorschau']);
$umgebung = (string) ($optionen['umgebung'] ?? '');
$sicherung = $optionen['sicherung'] ?? null;
$vorschau = isset($optionen['vorschau']);
$reset = $vorschau || $sicherung !== null;
$root = dirname(__DIR__, 2);

$abbruch = static function (string ...$fehler): never {
    fwrite(STDERR, implode("\n", $fehler) . "\n");
    exit(2);
};
if (!in_array($umgebung, ['staging', 'production'], true)) { $abbruch('--umgebung=staging oder --umgebung=production angeben.'); }
if ($reset && $umgebung !== 'staging') { $abbruch('Ein Reset ist nur im Testbetrieb (staging) erlaubt.'); }

try {
    $pruefung = new Deploymentpruefung($root);
    $fehler = [...$pruefung->php($umgebung), ...$pruefung->umgebung($umgebung), ...$pruefung->konfiguration()];
    if (isset($optionen['paket'])) { array_push($fehler, ...$pruefung->paket((string) $optionen['paket'])); }
    if ($fehler === []) { $fehler = $pruefung->speicher(!$reset); }
    $skripte = [];
    foreach (['01_ddl.sql', '02_seed.sql', '03_verify.sql'] as $name) {
        $skripte[$name] = (string) @file_get_contents("$root/database/v2/$name");
        if ($skripte[$name] === '') { $fehler[] = "database/v2/$name fehlt oder ist leer."; }
    }
    if ($fehler !== []) { $abbruch(...$fehler); }

    $pdo = museum_create_pdo(museum_database_config());
    $tabellen = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if (!$reset && $tabellen !== []) {
        $fehler = $pruefung->schema($pdo);
        if ($fehler === []) { $fehler = $pruefung->leererBestand($pdo); }
        if ($fehler !== []) { $abbruch('Kein Neuaufbau einer vorhandenen Datenbank.', ...$fehler); }
        // Auch nach abgebrochenem Import muessen die Grundkataloge vollstaendig sein.
        museum_sql_ausfuehren($pdo, $skripte['03_verify.sql']);
        echo "Vorhandene Datenbank geprueft, kein Neuaufbau.\n";
        exit(0);
    }
    $webdav = null;
    $dateien = [];
    if ($reset) {
        $profil = require "$root/config/system.profile.php";
        if (($profil['allow_system_reset'] ?? false) !== true || ($profil['require_backup'] ?? false) !== true) {
            $abbruch('Das Serverprofil erlaubt keinen Reset mit Sicherung.');
        }
        if ($sicherung !== null) {
            $basis = realpath($profil['backup_root'] ?? '');
            if (empty($profil['backup_root']) || !$basis || !is_dir($basis)
                || realpath(dirname($sicherung)) !== $basis || in_array(basename($sicherung), ['.', '..'], true)) {
                $abbruch('Die Sicherung muss in einem neuen Unterordner von backup_root liegen.');
            }
        }
        // Das DDL ersetzt nur eigene Tabellen. Fremde sprechen fuer eine falsche Datenbank.
        $schema = Deploymentpruefung::sollSchema($skripte['01_ddl.sql']);
        $fremd = array_diff(array_keys(Deploymentpruefung::istSchema($pdo)['tabellen']), array_keys($schema['tabellen']));
        if ($fremd !== []) { $abbruch('Die Datenbank enthaelt fremde Tabellen, nichts wurde geloescht: ' . implode(', ', $fremd)); }
        if (museum_storage_profile($root) === 'remote') {
            $webdav = new WebDavStorage(museum_webdav_config($root));
            $dateien = $webdav->alleDateien();
        }
    }

    if ($vorschau) {
        echo "Der Reset loescht:\n";
        foreach (['exponat' => 'Exponate', 'exponat_beilage' => 'Beilagen und Fotos', 'benutzer' => 'Benutzerkonten'] as $tabelle => $text) {
            $anzahl = in_array($tabelle, $tabellen, true) ? (int) $pdo->query("SELECT COUNT(*) FROM $tabelle")->fetchColumn() : 0;
            echo "  $anzahl $text\n";
        }
        echo "  alle Aenderungen an den Katalogen\n";
        if ($webdav !== null) { echo '  ' . count($dateien) . " Dateien auf WebDAV\n"; }
        echo "  Lokale Dateien in uploads/ bleiben erhalten.\n";
        exit(0);
    }

    if ($sicherung !== null) {
        umask(0077);
        if (file_exists($sicherung) || !mkdir($sicherung, 0700, true)) {
            throw new RuntimeException("Sicherungsordner kann nicht angelegt werden: $sicherung");
        }
        $sql = museum_backup_mit_snapshot($pdo, museum_backup_dump_sql(...));
        if (!museum_backup_verify_sql($pdo, $sql)['vollstaendig']
            || file_put_contents("$sicherung/database.sql", $sql) !== strlen($sql)) {
            throw new RuntimeException('Datenbanksicherung unvollstaendig, nichts wurde geloescht.');
        }
        foreach ($dateien as ['path' => $pfad, 'size' => $bytes]) {
            $ziel = "$sicherung/webdav/$pfad";
            if (!is_dir(dirname($ziel))) { mkdir(dirname($ziel), 0700, true); }
            if (!$webdav->copyToFile($pfad, $ziel) || ($bytes !== null && filesize($ziel) !== $bytes)) {
                throw new RuntimeException("WebDAV-Datei nicht gesichert, nichts wurde geloescht: $pfad");
            }
        }
        echo "Gesichert: Datenbank und " . count($dateien) . " WebDAV-Dateien in $sicherung\n";
    }

    foreach ($skripte as $skript) { museum_sql_ausfuehren($pdo, $skript, ohneLoeschen: !$reset); }
    // Nur die gesicherten Dateien. Was inzwischen dazukam, meldet die folgende Pruefung.
    foreach ($dateien as ['path' => $pfad]) { $webdav->delete($pfad); }
    echo "Datenbank mit Grundkatalogen aufgebaut.\n";
} catch (Throwable $e) {
    $abbruch('Neuaufbau abgebrochen: ' . $e->getMessage());
}
