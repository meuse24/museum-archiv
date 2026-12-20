<?php
declare(strict_types=1);

require_once __DIR__ . '/Initialdaten.php';
require_once __DIR__ . '/Systemprofil.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/MedienCache.php';
require_once __DIR__ . '/SpeicherSnapshot.php';

final class Systeminitialisierung
{
    private const SEED = __DIR__ . '/../../database/v2/02_seed.sql';
    /** Wie bei der Wartung: Darunter ist ein Lauf über das Web nicht sinnvoll. */
    private const MIN_LAUFZEIT = 20;
    /** Ab diesem Alter gelten Zwischendateien als Rest eines abgebrochenen Laufs. */
    private const RESTE_ALTER = 3600;

    public readonly Systemprofil $profil;

    public function __construct(private PDO $pdo, private string $root, private int $admin)
    {
        $this->profil = Systemprofil::laden($root);
    }

    /** Status ohne Bestandsabfrage und ohne Erzeugung eines Reset-Tokens. */
    public function status(): array
    {
        $grund = $this->profil->sperrgrund ?? match (true) {
            getenv('MUSEUM_SYSTEMINIT') === '0' => 'deaktiviert',
            !is_file(self::SEED) => 'grunddaten',
            $this->profil->sicherungsordner === null => 'sicherungsordner',
            default => null,
        };
        return [
            'umgebung' => $this->profil->umgebung,
            'speicher' => museum_storage_profile($this->root),
            'aktiv' => $grund === null,
            'demo' => $grund === null && $this->profil->demo,
            'sperrgrund' => $grund,
        ];
    }

    public function verfuegbar(): bool
    {
        return $this->status()['aktiv'];
    }

    /** Nur das mitgelieferte Skript, nur transaktionale Datenänderungen. */
    private function seed(): array
    {
        $sql = file_get_contents(self::SEED);
        $sql = preg_replace('/[ \t]*--[^\r\n]*/', '', $sql);
        $statements = preg_split('/;\s*(?:\r?\n|$)/', trim($sql), -1, PREG_SPLIT_NO_EMPTY);
        $tabellen = [];
        foreach ($statements as $statement) {
            if (preg_match('/^INSERT INTO (katalog_[a-z_]+|aktenplan|nummernkreis) /', trim($statement), $m)) {
                $tabellen[$m[1]] = true;
            } elseif (!preg_match('/^SET (?:NAMES utf8mb4|@ep_\d+ = )/', trim($statement))) {
                throw new RuntimeException('unexpected_seed_statement');
            }
        }
        if (!isset($tabellen['aktenplan'], $tabellen['katalog_detailtyp'], $tabellen['nummernkreis'])) {
            throw new RuntimeException('incomplete_seed');
        }
        return [array_keys($tabellen), $statements];
    }

    /** Der Fingerabdruck bleibt in der Sitzung. Sperren erst beim Ausführen. */
    public function vorschau(bool $sperren = false): array
    {
        [$kataloge] = $this->seed();
        $tabellen = ['benutzer', 'benutzer_token', ...$kataloge, 'exponat', 'exponat_beilage',
            'exponat_wert_historie', 'exponat_aenderung'];
        // Detail- und Zuordnungstabellen kommen aus dem Schema, damit neue Detailtypen nie fehlen.
        // Ohne Primärschlüssel zählt die Tabelle trotzdem mit, sortiert nach exponat_id.
        $details = $this->pdo->query("SELECT t.TABLE_NAME,
                COALESCE(GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX), 'exponat_id')
            FROM information_schema.TABLES t
            LEFT JOIN information_schema.STATISTICS s ON s.TABLE_SCHEMA = t.TABLE_SCHEMA
                AND s.TABLE_NAME = t.TABLE_NAME AND s.INDEX_NAME = 'PRIMARY'
            WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' AND t.TABLE_NAME LIKE 'exponat\\_%'
            GROUP BY t.TABLE_NAME ORDER BY t.TABLE_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
        $details = array_diff_key($details, array_flip($tabellen));
        array_push($tabellen, ...array_keys($details));
        $stand = hash_init('sha256');
        $anzahl = [];
        $geloescht = 0;
        foreach ($tabellen as $tabelle) {
            $anzahl[$tabelle] = 0;
            $sort = match ($tabelle) {
                'nummernkreis' => 'kreis',
                'katalog_dienstgrad_gruppe' => 'dienstgrad_id, verwendungsgruppe_id',
                'aktenplan' => 'aktenzahl',
                default => $details[$tabelle] ?? 'id',
            };
            $stmt = $this->pdo->query("SELECT * FROM $tabelle ORDER BY $sort" . ($sperren ? ' FOR UPDATE' : ''));
            foreach ($stmt as $row) {
                $anzahl[$tabelle]++;
                hash_update($stand, $tabelle . serialize($row));
                if ($tabelle === 'exponat' && $row['deleted_at'] !== null) { $geloescht++; }
            }
        }
        return [
            'stand' => hash_final($stand),
            'exponate' => $anzahl['exponat'], 'geloescht' => $geloescht,
            'beilagen' => $anzahl['exponat_beilage'], 'bewertungen' => $anzahl['exponat_wert_historie'],
            'historie' => $anzahl['exponat_aenderung'], 'konten' => $anzahl['benutzer'] - 1,
            'tokens' => $anzahl['benutzer_token'],
            'kataloge' => array_sum(array_intersect_key($anzahl, array_flip($kataloge))) - $anzahl['nummernkreis'],
        ];
    }

    /** Vorhandene Sicherungen zählen. Gelöscht wird bewusst nur von Hand. */
    public function sicherungen(): array
    {
        $ziel = $this->profil->sicherungsordner;
        $anzahl = 0;
        $bytes = 0;
        foreach ($ziel !== null ? (glob("$ziel/archiv-*.zip") ?: []) : [] as $datei) {
            if (is_file($datei)) {
                $anzahl++;
                $bytes += (int) filesize($datei);
            }
        }
        return ['anzahl' => $anzahl, 'bytes' => $bytes];
    }

    /** Zwischendateien früherer, hart abgebrochener Läufe entfernen. */
    private function resteEntfernen(string $ziel): void
    {
        $grenze = time() - self::RESTE_ALTER;
        foreach (glob("$ziel/archiv-*.zip.tmp") ?: [] as $datei) {
            if (is_file($datei) && !is_link($datei) && filemtime($datei) < $grenze) { @unlink($datei); }
        }
        foreach (glob("$ziel/archiv-*.zip.media", GLOB_ONLYDIR) ?: [] as $ordner) {
            if (!is_link($ordner) && filemtime($ordner) < $grenze) { museum_snapshot_entfernen($ordner); }
        }
    }

    private function sichern(MuseumStorage $storage, array $medien): string
    {
        $ziel = $this->profil->sicherungsordner ?? throw new DomainException('Sicherung deaktiviert.');
        if (!is_dir($ziel) && !@mkdir($ziel, 0700, true) && !is_dir($ziel)) {
            throw new DomainException('Das Sicherungsverzeichnis ist nicht beschreibbar.');
        }
        $this->resteEntfernen($ziel);
        $name = 'archiv-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.zip';
        $pfad = "$ziel/$name";
        $temp = null;
        // finally läuft nach einem Laufzeitabbruch nicht mehr, Shutdown-Funktionen schon.
        $reste = [$pfad . '.tmp', $pfad . '.media'];
        $abgebrochen = true;
        register_shutdown_function(static function () use (&$abgebrochen, &$reste): void {
            if (!$abgebrochen) { return; }
            foreach ($reste as $rest) {
                is_dir($rest) ? museum_snapshot_entfernen($rest) : @unlink($rest);
            }
        });
        try {
            $uploads = $this->root . '/uploads';
            if ($storage instanceof WebDavStorage) {
                // WebDAV in einen privaten Zwischenordner kopieren. Der ZIP-Abgleich
                // unten prüft anschließend jede Datei gegen den gesperrten Bestand.
                $uploads = $pfad . '.media';
                if (!mkdir($uploads, 0700)) {
                    throw new DomainException('Kein Platz für die WebDAV-Sicherung.');
                }
                $temp = $uploads;
                foreach ($medien as $relative => $sha) {
                    $datei = $uploads . '/' . $relative;
                    $dir = dirname($datei);
                    if ((!is_dir($dir) && !mkdir($dir, 0700, true))
                        || !$storage->copyToFile($relative, $datei)
                        || !hash_equals($sha, hash_file('sha256', $datei))) {
                        throw new DomainException('Eine WebDAV-Beilage konnte nicht vollständig gesichert werden.');
                    }
                }
            }
            $backup = museum_backup_create_full($this->pdo, $uploads);
            $reste[] = $backup['path'];
            if ($backup['beilagen_fehlend'] || !copy($backup['path'], $pfad . '.tmp')
                || !hash_equals(hash_file('sha256', $backup['path']), hash_file('sha256', $pfad . '.tmp'))) {
                throw new DomainException('Die Vollsicherung ist unvollständig.');
            }
            $zip = new ZipArchive();
            if ($zip->open($pfad . '.tmp', ZipArchive::CHECKCONS) !== true) {
                throw new DomainException('Die ZIP-Datei konnte nicht geprüft werden.');
            }
            try {
                if (!museum_backup_verify_sql($this->pdo, (string) $zip->getFromName('database.sql'))['vollstaendig']) {
                    throw new DomainException('Die Datenbanksicherung ist unvollständig.');
                }
                foreach ($medien as $pfadImArchiv => $checksum) {
                    $stream = $zip->getStream('uploads/' . $pfadImArchiv);
                    if (!$stream) { throw new DomainException('Eine Beilage fehlt in der Sicherung.'); }
                    $hash = hash_init('sha256');
                    hash_update_stream($hash, $stream);
                    fclose($stream);
                    if (!hash_equals($checksum, hash_final($hash))) {
                        throw new DomainException('Eine Beilage hat eine abweichende Prüfsumme.');
                    }
                }
            } finally {
                $zip->close();
            }
            if (!rename($pfad . '.tmp', $pfad)) { throw new RuntimeException('backup_publish_failed'); }
            return $name;
        } finally {
            $abgebrochen = false;
            if (isset($backup)) { @unlink($backup['path']); }
            if ($temp !== null) { museum_snapshot_entfernen($temp); }
            @unlink($pfad . '.tmp');
        }
    }

    private function werkseinstellungen(): void
    {
        $this->pdo->exec('DELETE FROM benutzer_token');
        $this->pdo->prepare('DELETE FROM benutzer WHERE id <> ?')->execute([$this->admin]);
        $this->grunddaten();
    }

    /** Ersetzt Kataloge, Aktenplan und Nummernkreise durch die Grunddaten. Konten bleiben unberührt. */
    private function grunddaten(): void
    {
        [$tabellen, $sql] = $this->seed();
        $this->pdo->exec('UPDATE katalog_epoche SET parent_id = NULL');
        foreach (array_reverse($tabellen) as $tabelle) {
            $this->pdo->exec("DELETE FROM $tabelle");
        }
        foreach ($sql as $statement) {
            $this->pdo->exec($statement);
        }
    }

    public function ausfuehren(string $modus, string $stand, mixed $daten): array
    {
        if (!$this->verfuegbar() || !in_array($modus, ['leer', 'demo', 'werk', 'json'], true)
            || (!$this->profil->demo && in_array($modus, ['demo', 'json'], true))) {
            throw new DomainException('Diese Initialisierung ist nicht verfügbar.');
        }
        // Ein Abbruch mitten im Lauf hinterließe Zwischendateien. Grenze wenn möglich aufheben.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        $grenze = (int) ini_get('max_execution_time');
        if ($grenze > 0 && $grenze < self::MIN_LAUFZEIT) {
            throw new DomainException('Die PHP-Laufzeitgrenze ist für eine Initialisierung zu knapp.');
        }
        $storage = museum_storage($this->root);
        $neu = [];
        $alt = [];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->beginTransaction();
        try {
            $aktuell = $this->vorschau(true);
            if (!hash_equals($aktuell['stand'], $stand)) {
                throw new DomainException('Der Datenbestand hat sich geändert. Bitte die Vorschau neu laden.');
            }
            $konto = $this->pdo->prepare("SELECT id FROM benutzer WHERE id = ? AND aktiv = 1 AND rolle = 'admin' AND deleted_at IS NULL");
            $konto->execute([$this->admin]);
            if (!$konto->fetchColumn()) { throw new DomainException('Administratorkonto nicht verfügbar.'); }
            // JSON vor der Sicherung prüfen, damit Tippfehler keine Vollsicherung hinterlassen.
            $initial = new Initialdaten($this->pdo, $this->admin);
            if ($modus === 'json') { $initial->pruefen($daten); }

            foreach ($this->pdo->query('SELECT * FROM exponat_beilage') as $row) {
                $dir = museum_beilage_directory((int) $row['exponat_id']);
                $name = $row['dateiname'];
                if (trim($row['relativer_pfad'], '/') !== $dir || !preg_match('/^[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$/D', $name)) {
                    throw new DomainException('Bitte die Beilagenpfade in der Wartung prüfen.');
                }
                $pfad = "$dir/$name";
                if (!$row['deleted_at'] || $storage->exists($pfad)) {
                    $sha = $row['pruefsumme'] ?: $storage->checksum($pfad);
                    if (!$sha) { throw new DomainException('Eine Beilage fehlt. Bitte zuerst die Wartung prüfen.'); }
                    $alt[$pfad] = $sha;
                }
            }
            try {
                $backup = $this->sichern($storage, $alt);
            } catch (RuntimeException $e) {
                throw new DomainException('Die Vollsicherung ist fehlgeschlagen. Bitte Speicher und Beilagen prüfen.', 0, $e);
            }
            // DELETE statt TRUNCATE oder DDL, damit ein Rollback möglich bleibt.
            $this->pdo->exec('DELETE FROM exponat');
            $this->pdo->exec("DELETE FROM nummernkreis WHERE kreis LIKE 'objekt-%'");
            switch ($modus) {
                case 'werk':
                    $this->werkseinstellungen();
                    break;
                case 'demo':
                    // Die Demo braucht einen festen Katalogstand, gepflegte Kataloge gibt es im Testbetrieb nicht.
                    $this->grunddaten();
                    $initial->demo($storage, $neu);
                    break;
                case 'json':
                    $initial->import($daten);
                    break;
            }
            $anzahl = (int) $this->pdo->query('SELECT COUNT(*) FROM exponat')->fetchColumn();
            $soll = match ($modus) { 'demo' => 100, 'json' => count($daten), default => 0 };
            if ($anzahl !== $soll || $this->pdo->query('SELECT 1 FROM v_exponat_konsistenz LIMIT 1')->fetchColumn()
                || $this->pdo->query("SELECT 1 FROM v_exponat_unvollstaendig WHERE fehlende_felder <> '' LIMIT 1")->fetchColumn()) {
                throw new DomainException('Die Konsistenzprüfung der neuen Daten ist fehlgeschlagen.');
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
                foreach ($neu as $pfad) {
                    try { $storage->delete($pfad); } catch (Throwable) { /* Wartung erkennt verbliebene Dateien. */ }
                }
            }
            throw $e;
        }

        // Nur gesicherte und seit dem Backup unveränderte Beilagen entfernen.
        $offen = 0;
        foreach ($alt as $pfad => $sha) {
            try {
                museum_media_cache_invalidate($this->root, $sha);
                if ($storage->checksum($pfad) === $sha) { $storage->delete($pfad); }
                if ($storage->exists($pfad)) { $offen++; }
            } catch (Throwable) {
                $offen++;
            }
        }
        return ['backup' => $backup, 'exponate' => $anzahl, 'offen' => $offen];
    }
}
