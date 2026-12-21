<?php
declare(strict_types=1);

require_once __DIR__ . '/bildkompression.php';
require_once __DIR__ . '/pdo.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/Systemprofil.php';

/**
 * Prueft eine Installation vor und nach dem Umschalten eines Releases.
 * Alle Pruefungen lesen nur. Jede Methode liefert eine Liste von Fehlern.
 * Abweichungen, mit denen die Anwendung weiterlaeuft, stehen in $hinweise.
 */
final class Deploymentpruefung
{
    private const ERWEITERUNGEN = ['pdo_mysql', 'mbstring', 'fileinfo', 'zip', 'curl', 'openssl'];
    private const DATENTYPEN = '(?:TINY|SMALL|MEDIUM|BIG)?INT|DECIMAL|FLOAT|DOUBLE|(?:VAR)?CHAR|(?:VAR)?BINARY'
        . '|(?:TINY|MEDIUM|LONG)?(?:TEXT|BLOB)|ENUM|SET|JSON|DATE|DATETIME|TIMESTAMP|TIME|YEAR';

    /** @var list<string> */
    public array $hinweise = [];

    /** @param string $root Wurzel mit api/, config/, database/ und uploads/ */
    public function __construct(private string $root) {}

    /**
     * @param (callable(string): bool)|null $geladen nur fuer Tests
     * @return list<string>
     */
    public function php(string $umgebung, ?callable $geladen = null): array
    {
        $geladen ??= extension_loaded(...);
        $fehler = PHP_VERSION_ID < 80200 ? ['PHP 8.2 oder neuer erforderlich, gefunden: ' . PHP_VERSION] : [];
        foreach (self::ERWEITERUNGEN as $name) {
            if (!$geladen($name)) { $fehler[] = "PHP-Erweiterung fehlt: $name"; }
        }
        // Wie museum_bild_vorbereiten(): Bei aktiver Kompression scheitern Uploads ohne diese
        // Erweiterungen mit 503. Abgeschaltet speichert der Upload Originale.
        $kompression = museum_bild_kompression_aktiv();
        if (!$geladen('gd')) {
            if ($kompression) {
                $fehler[] = 'PHP-Erweiterung fehlt: gd (Upload von JPEG, PNG und WebP)';
            } elseif ($umgebung === 'staging') {
                $fehler[] = 'PHP-Erweiterung fehlt: gd (Titelbilder des Demo-Archivs)';
            } else {
                $this->hinweise[] = 'PHP-Erweiterung gd fehlt: Bilder werden nicht verkleinert.';
            }
        }
        if ($kompression && !$geladen('exif')) { $fehler[] = 'PHP-Erweiterung fehlt: exif (Upload von JPEG)'; }
        return $fehler;
    }

    /** Vergleicht die uebertragenen Dateien mit der Pruefsummenliste des Builds. */
    public function paket(string $liste): array
    {
        $zeilen = is_file($liste) ? file($liste, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
        if (!$zeilen) { return ['Pruefsummenliste des Pakets fehlt.']; }
        $fehler = [];
        foreach ($zeilen as $zeile) {
            if (!preg_match('/^([0-9a-f]{64})  (.+)$/D', $zeile, $m) || preg_match('#(^|/)\.\.(/|$)#', $m[2])) {
                return ['Pruefsummenliste des Pakets ist ungueltig.'];
            }
            // Diese Vorgaben ueberschreiben nie die Dateien des Servers.
            if (preg_match('#^(?:config|uploads)/#', $m[2])) { continue; }
            $datei = $this->root . '/' . $m[2];
            if (!is_file($datei) || !hash_equals($m[1], (string) hash_file('sha256', $datei))) {
                $fehler[] = 'Datei fehlt oder ist beschaedigt: ' . $m[2];
            }
        }
        return $fehler;
    }

    /** Das Serverprofil entscheidet. Ohne Profil gilt production. */
    public function umgebung(string $erwartet): array
    {
        $ist = Systemprofil::laden($this->root)->umgebung;
        return $ist === $erwartet ? [] : [
            "Betriebsart passt nicht: DEPLOY_ENVIRONMENT=$erwartet, Server (config/system.profile.php)=$ist.",
        ];
    }

    /** @return list<string> */
    public function konfiguration(): array
    {
        $config = $this->root . '/config';
        $fehler = [];
        if (!is_file("$config/db.remote.php")) { $fehler[] = 'config/db.remote.php fehlt.'; }
        if (!is_file("$config/db.profile.php") || (require "$config/db.profile.php") !== 'remote') {
            $fehler[] = "config/db.profile.php muss 'remote' liefern.";
        }
        // Ohne Datei folgt die Ablage dem Datenbankprofil und damit ungewollt WebDAV.
        if (!is_file("$config/storage.profile.php")
            || !in_array(require "$config/storage.profile.php", ['local', 'remote'], true)) {
            $fehler[] = "config/storage.profile.php muss 'local' oder 'remote' liefern.";
        }
        if (is_file("$config/debug.php") && (require "$config/debug.php") !== false) {
            $fehler[] = 'config/debug.php muss false liefern.';
        }
        if (museum_storage_profile($this->root) === 'remote') {
            try {
                museum_webdav_config($this->root);
            } catch (RuntimeException $e) {
                $fehler[] = 'WebDAV-Konfiguration unbrauchbar: ' . $e->getMessage();
            }
        }
        $uploads = $this->root . '/uploads';
        if (!is_dir($uploads) || !is_writable($uploads)) { $fehler[] = 'uploads/ fehlt oder ist nicht beschreibbar.'; }
        if (!preg_match('/^\s*(?:Require all denied|Deny from all)\s*$/mi', (string) @file_get_contents("$uploads/.htaccess"))) {
            $fehler[] = 'uploads/.htaccess mit Zugriffssperre fehlt.';
        }
        return $fehler;
    }

    /**
     * Erreicht die Medienablage mit den hinterlegten Zugangsdaten. Eine Erstinstallation
     * braucht Ordner ohne Dateien, sonst mischen sich Beilagen eines anderen Bestands darunter.
     */
    public function speicher(bool $leer): array
    {
        if (museum_storage_profile($this->root) !== 'remote') {
            $beilagen = $this->root . '/uploads/beilagen';
            if (!$leer || !is_dir($beilagen)) { return []; }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($beilagen, FilesystemIterator::SKIP_DOTS)) as $datei) {
                return ['In uploads/beilagen/ liegen bereits Dateien. Eine Erstinstallation braucht leere Ordner.'];
            }
            return [];
        }
        try {
            $webdav = new WebDavStorage(museum_webdav_config($this->root));
            $erreichbar = $webdav->healthCheck();
            if ($erreichbar['status'] === 404) {
                return ['Das WebDAV-Verzeichnis aus config/webdav.remote.php existiert nicht.'];
            }
            if (!$erreichbar['ok']) { throw new RuntimeException($erreichbar['error'] ?: 'HTTP ' . $erreichbar['status']); }
            $belegt = $leer && $webdav->istLeer() !== true;
        } catch (RuntimeException $e) {
            return ['WebDAV nicht erreichbar oder Anmeldung abgelehnt: ' . $e->getMessage()];
        }
        return $belegt ? ['Im WebDAV-Verzeichnis liegen bereits Dateien. Eine Erstinstallation braucht leere Ordner.'] : [];
    }

    /** Eine Erstinstallation beginnt mit den Grundkatalogen, aber ohne Exponate und Beilagen. */
    public function leererBestand(PDO $pdo): array
    {
        $fehler = [];
        foreach (['exponat', 'exponat_beilage', 'benutzer'] as $tabelle) {
            if ($pdo->query("SELECT 1 FROM $tabelle LIMIT 1")->fetchColumn() !== false) {
                $fehler[] = "Die Tabelle $tabelle enthaelt bereits Daten. Eine Erstinstallation braucht eine frische Datenbank.";
            }
        }
        return $fehler;
    }

    /** INT-Breiten unterscheiden sich je nach Server und haben keine Wirkung. */
    private static function spaltentyp(string $typ, bool $pflicht): string
    {
        $typ = preg_replace('/int\(\d+\)/', 'int', strtolower($typ));
        return $typ . ($pflicht ? ' not null' : '');
    }

    /**
     * @return array{tabellen: array<string, array<string, string>>, views: list<string>,
     *   primaer: list<string>, eindeutig: list<string>, fremdschluessel: list<string>}
     */
    public static function sollSchema(string $ddl): array
    {
        $soll = ['tabellen' => [], 'views' => [], 'primaer' => [], 'eindeutig' => [], 'fremdschluessel' => []];
        preg_match_all('/^CREATE TABLE (\w+) \((.*?)^\) ENGINE=/ms', $ddl, $treffer, PREG_SET_ORDER);
        foreach ($treffer as [, $name, $rumpf]) {
            // Eine Zeile kann mehrere Spalten enthalten. Der Datentyp trennt sie von Schluesseln und Texten.
            preg_match_all('/(?:^|,)\s*([a-z_][a-z0-9_]*)\s+((?:' . self::DATENTYPEN . ')\b(?:\([^)]*\))?(?: UNSIGNED)?)'
                . '(\s+(?:NOT NULL|(?:AUTO_INCREMENT )?PRIMARY KEY))?/m', $rumpf, $spalten, PREG_SET_ORDER);
            foreach ($spalten as $spalte) {
                $soll['tabellen'][$name][$spalte[1]] = self::spaltentyp($spalte[2], isset($spalte[3]));
            }
            // Einspaltige Primaerschluessel stehen an der Spalte, mehrspaltige am Ende der Tabelle.
            if (preg_match('/PRIMARY KEY \(([^)]+)\)/', $rumpf, $primaer)
                || preg_match('/(?:^|,)\s*([a-z_][a-z0-9_]*)\s+(?:' . self::DATENTYPEN
                    . ')\b(?:\([^)]*\))?[A-Z_ ]* PRIMARY KEY/m', $rumpf, $primaer)) {
                $soll['primaer'][] = $name . '(' . str_replace(' ', '', $primaer[1]) . ')';
            }
            preg_match_all('/UNIQUE KEY \w+ \(([^)]+)\)/', $rumpf, $schluessel);
            foreach ($schluessel[1] as $liste) {
                $soll['eindeutig'][] = $name . '(' . str_replace(' ', '', $liste) . ')';
            }
            preg_match_all('/FOREIGN KEY \((\w+)\)\s+REFERENCES (\w+)\((\w+)\)(?:\s+ON DELETE (CASCADE|SET NULL))?/',
                $rumpf, $fremd, PREG_SET_ORDER);
            foreach ($fremd as $f) {
                $soll['fremdschluessel'][] = "$name.$f[1] -> $f[2].$f[3]" . (isset($f[4]) ? " $f[4]" : '');
            }
        }
        preg_match_all('/^CREATE VIEW (\w+) AS/m', $ddl, $views);
        $soll['views'] = $views[1];
        return $soll;
    }

    /** Derselbe Aufbau wie sollSchema(), gelesen aus der Datenbank. */
    public static function istSchema(PDO $pdo): array
    {
        $ist = ['tabellen' => [], 'views' => [], 'primaer' => [], 'eindeutig' => [], 'fremdschluessel' => []];
        foreach ($pdo->query("SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE, c.IS_NULLABLE
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
            ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION")->fetchAll(PDO::FETCH_NUM) as [$tabelle, $spalte, $typ, $null]) {
            $ist['tabellen'][$tabelle][$spalte] = self::spaltentyp($typ, $null === 'NO');
        }
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $art]) {
            if ($art === 'VIEW') { $ist['views'][] = $name; }
        }
        foreach ($pdo->query("SELECT INDEX_NAME,
                CONCAT(TABLE_NAME, '(', GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX), ')')
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0
            GROUP BY TABLE_NAME, INDEX_NAME")->fetchAll(PDO::FETCH_NUM) as [$index, $spalten]) {
            $ist[$index === 'PRIMARY' ? 'primaer' : 'eindeutig'][] = $spalten;
        }
        $ist['fremdschluessel'] = $pdo->query("SELECT CONCAT(k.TABLE_NAME, '.', k.COLUMN_NAME, ' -> ',
                k.REFERENCED_TABLE_NAME, '.', k.REFERENCED_COLUMN_NAME,
                IF(r.DELETE_RULE IN ('RESTRICT', 'NO ACTION'), '', CONCAT(' ', r.DELETE_RULE)))
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
                AND r.TABLE_NAME = k.TABLE_NAME AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        return $ist;
    }

    /**
     * Vergleicht die Datenbank mit dem DDL desselben Releases. Zusaetzliche
     * Objekte sind erlaubt. Abweichende Spaltentypen sind nur Hinweise: Nach einer
     * Erweiterung muss der Rollback auf die Vorversion moeglich bleiben.
     *
     * @param string|null $ddl DDL eines anderen Releases statt des eigenen
     */
    public function schema(PDO $pdo, ?string $ddl = null): array
    {
        $soll = self::sollSchema((string) @file_get_contents($ddl ?? $this->root . '/database/v2/01_ddl.sql'));
        if ($soll['tabellen'] === [] || $soll['views'] === []) { return ['database/v2/01_ddl.sql fehlt oder ist unlesbar.']; }
        $ist = self::istSchema($pdo);
        $fehler = [];
        foreach ($soll['tabellen'] as $tabelle => $spalten) {
            if (!isset($ist['tabellen'][$tabelle])) { $fehler[] = "Tabelle fehlt: $tabelle"; continue; }
            foreach ($spalten as $spalte => $typ) {
                $vorhanden = $ist['tabellen'][$tabelle][$spalte] ?? null;
                if ($vorhanden === null) {
                    $fehler[] = "Spalte fehlt: $tabelle.$spalte";
                } elseif ($vorhanden !== $typ) {
                    $this->hinweise[] = "Spaltentyp weicht ab: $tabelle.$spalte ist $vorhanden, erwartet $typ";
                }
            }
        }
        foreach (array_diff($soll['primaer'], $ist['primaer']) as $name) { $fehler[] = "Primaerschluessel fehlt: $name"; }
        foreach (array_diff($soll['eindeutig'], $ist['eindeutig']) as $name) { $fehler[] = "Eindeutiger Index fehlt: $name"; }
        foreach (array_diff($soll['fremdschluessel'], $ist['fremdschluessel']) as $name) { $fehler[] = "Fremdschluessel fehlt: $name"; }
        foreach ($soll['views'] as $view) {
            try {
                $pdo->query("SELECT * FROM `$view` LIMIT 0")->closeCursor();
            } catch (PDOException) {
                $fehler[] = "View fehlt oder ist ungueltig: $view";
            }
        }
        if (isset($ist['tabellen']['katalog_detailtyp'])
            && !$pdo->query('SELECT 1 FROM katalog_detailtyp LIMIT 1')->fetchColumn()) {
            $fehler[] = 'Grunddaten fehlen: 02_seed.sql wurde nicht importiert.';
        }
        return $fehler;
    }
}
