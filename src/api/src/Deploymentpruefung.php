<?php
declare(strict_types=1);

require_once __DIR__ . '/pdo.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/Systemprofil.php';

/**
 * Prueft eine Installation vor und nach dem Umschalten eines Releases.
 * Alle Pruefungen lesen nur. Jede Methode liefert eine Liste von Fehlern.
 */
final class Deploymentpruefung
{
    private const ERWEITERUNGEN = ['pdo_mysql', 'fileinfo', 'zip', 'curl', 'openssl'];
    private const DATENTYPEN = '(?:TINY|SMALL|MEDIUM|BIG)?INT|DECIMAL|FLOAT|DOUBLE|(?:VAR)?CHAR|(?:VAR)?BINARY'
        . '|(?:TINY|MEDIUM|LONG)?(?:TEXT|BLOB)|ENUM|SET|JSON|DATE|DATETIME|TIMESTAMP|TIME|YEAR';

    /** @param string $root Wurzel mit api/, config/, database/ und uploads/ */
    public function __construct(private string $root) {}

    /** @return list<string> */
    public function php(): array
    {
        $fehler = PHP_VERSION_ID < 80200 ? ['PHP 8.2 oder neuer erforderlich, gefunden: ' . PHP_VERSION] : [];
        foreach (self::ERWEITERUNGEN as $name) {
            if (!extension_loaded($name)) { $fehler[] = "PHP-Erweiterung fehlt: $name"; }
        }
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

    /** @return array{tabellen: array<string, list<string>>, views: list<string>} */
    public static function sollSchema(string $ddl): array
    {
        preg_match_all('/^CREATE TABLE (\w+) \((.*?)^\) ENGINE=/ms', $ddl, $treffer, PREG_SET_ORDER);
        $tabellen = [];
        foreach ($treffer as [, $name, $rumpf]) {
            // Eine Zeile kann mehrere Spalten enthalten. Der Datentyp trennt sie von Schluesseln und Texten.
            preg_match_all('/(?:^|,)\s*([a-z_][a-z0-9_]*)\s+(?:' . self::DATENTYPEN . ')\b/m', $rumpf, $spalten);
            $tabellen[$name] = $spalten[1];
        }
        preg_match_all('/^CREATE VIEW (\w+) AS/m', $ddl, $views);
        return ['tabellen' => $tabellen, 'views' => $views[1]];
    }

    /** Vergleicht die Datenbank mit dem DDL desselben Releases. */
    public function schema(PDO $pdo): array
    {
        $soll = self::sollSchema((string) @file_get_contents($this->root . '/database/v2/01_ddl.sql'));
        if ($soll['tabellen'] === [] || $soll['views'] === []) { return ['database/v2/01_ddl.sql fehlt oder ist unlesbar.']; }
        $ist = [];
        foreach ($pdo->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_NUM) as [$tabelle, $spalte]) {
            $ist[$tabelle][] = $spalte;
        }
        $fehler = [];
        foreach ($soll['tabellen'] as $tabelle => $spalten) {
            if (!isset($ist[$tabelle])) { $fehler[] = "Tabelle fehlt: $tabelle"; continue; }
            foreach (array_diff($spalten, $ist[$tabelle]) as $spalte) { $fehler[] = "Spalte fehlt: $tabelle.$spalte"; }
        }
        foreach ($soll['views'] as $view) {
            try {
                $pdo->query("SELECT * FROM `$view` LIMIT 0")->closeCursor();
            } catch (PDOException) {
                $fehler[] = "View fehlt oder ist ungueltig: $view";
            }
        }
        if (isset($ist['katalog_detailtyp'])
            && !$pdo->query('SELECT 1 FROM katalog_detailtyp LIMIT 1')->fetchColumn()) {
            $fehler[] = 'Grunddaten fehlen: 02_seed.sql wurde nicht importiert.';
        }
        return $fehler;
    }
}
