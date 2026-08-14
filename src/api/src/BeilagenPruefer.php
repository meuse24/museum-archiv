<?php
declare(strict_types=1);

require_once __DIR__ . '/WartungsCursor.php';
require_once __DIR__ . '/QuarantaenenInventar.php';
require_once __DIR__ . '/php_umgebung.php';
require_once __DIR__ . '/MedienCache.php';

final class BeilagenPruefer
{
    private bool $abgebrochen = false;
    private int $metadatenGeprueft = 0;
    private int $pruefsummenGeprueft = 0;
    private bool $vollpruefung = false;
    /** @var array{dateien: int, bytes: int, abgelaufen: int, abgelaufene_bytes: int, aufbewahrung_tage: int, loesch_token: string|null, vollstaendig: bool, inventar_erstellt_am: string|null} */
    private array $quarantaene = ['dateien' => 0, 'bytes' => 0, 'abgelaufen' => 0, 'abgelaufene_bytes' => 0, 'aufbewahrung_tage' => 90, 'loesch_token' => null, 'vollstaendig' => false, 'inventar_erstellt_am' => null];

    public function __construct(
        private PDO $pdo,
        private MuseumStorage $storage,
        private string $projectRoot,
    ) {}

    /**
     * Wahr, wenn der letzte Lauf das Zeitbudget ausgeschoepft hat und nicht
     * jede Beilage geprueft wurde. Die gemeldeten Befunde stimmen dann
     * trotzdem - es fehlen nur die noch ungeprueften.
     */
    public function warAbgebrochen(): bool
    {
        return $this->abgebrochen;
    }

    /** @return array{metadaten_geprueft: int, pruefsummen_geprueft: int, vollpruefung: bool, quarantaene: array<string, int|string|bool|null>} */
    public function statistik(): array
    {
        return [
            'metadaten_geprueft' => $this->metadatenGeprueft,
            'pruefsummen_geprueft' => $this->pruefsummenGeprueft,
            'vollpruefung' => $this->vollpruefung,
            'quarantaene' => $this->quarantaene,
        ];
    }

    /**
     * @param int|null $zeitbudgetSekunden Obergrenze fuer die Speicherzugriffe.
     *   null laesst den Lauf durchlaufen (Kommandozeile); die Oberflaeche gibt
     *   ein Budget vor, weil ein Webrequest sonst in die Laufzeitgrenze des
     *   Providers laeuft und mittendrin abbricht.
     * @return list<array<string, mixed>>
     */
    public function pruefen(bool $apply = false, ?int $now = null, ?int $zeitbudgetSekunden = null, bool $vollpruefung = false, ?string $quarantaeneToken = null): array
    {
        $now ??= time();
        $this->abgebrochen = false;
        $this->metadatenGeprueft = 0;
        $this->pruefsummenGeprueft = 0;
        $this->vollpruefung = $vollpruefung;
        $this->quarantaene = ['dateien' => 0, 'bytes' => 0, 'abgelaufen' => 0, 'abgelaufene_bytes' => 0, 'aufbewahrung_tage' => museum_php_env_int('MUSEUM_QUARANTINE_RETENTION_DAYS', 90, 1), 'loesch_token' => null, 'vollstaendig' => false, 'inventar_erstellt_am' => null];
        $frist = $zeitbudgetSekunden !== null && $zeitbudgetSekunden > 0
            ? microtime(true) + $zeitbudgetSekunden
            : null;

        // Nur schreibende Laeufe fuehren einen Cursor. Ein Bericht per GET
        // bleibt garantiert lesend. Ein unbudgetierter CLI-Lauf ist dagegen
        // ein ausdruecklicher Vollauf und beginnt nach dem Lock immer bei der
        // Datenbank; sonst koennte sein Bericht einen alten Web-Teilzyklus
        // still als vollstaendige Pruefung ausgeben.
        $cursorStore = $apply ? new WartungsCursor($this->projectRoot) : null;
        if ($cursorStore !== null && $frist === null) {
            $cursorStore->clear();
        }
        $cursor = $cursorStore?->load() ?? [
            'phase' => 'database', 'last_id' => 0, 'storage_cursor' => null,
            'pending_files' => [], 'pending_index' => 0, 'batch_id' => null,
            'storage_complete' => false,
        ];

        // Die Hauptpruefung ist bereits vollstaendig abgeschlossen. Nur der
        // rekursive Quarantaene-Abstieg braucht noch weitere Webbudgets.
        if ($cursorStore !== null && $cursor['phase'] === 'quarantine') {
            $findings = [];
            $this->pruefeQuarantaene($findings, $apply, $now, $frist, $quarantaeneToken);
            if (!$this->abgebrochen) { $cursorStore->clear(); }
            return $findings;
        }

        $stmt = $this->pdo->query('SELECT id, exponat_id, relativer_pfad, dateiname, dateigroesse, pruefsumme, deleted_at, datei_fehlt FROM exponat_beilage ORDER BY id');
        $rows = $stmt->fetchAll();
        $checksumIds = $this->checksumSampleIds($rows, $now, $vollpruefung);

        // Erst den vollstaendigen Sollbestand aufbauen, ohne einen einzigen
        // Zugriff auf den Speicher. Schritt 3 entscheidet allein anhand dieser
        // Liste, ob eine Datei verwaist ist - baute sie sich erst waehrend der
        // Pruefung auf und liefe das Zeitbudget dazwischen aus, wanderten
        // gueltige Beilagen in die Quarantaene.
        $byPath = [];
        foreach ($rows as $row) {
            $byPath[(string) $row['relativer_pfad'] . (string) $row['dateiname']] = $row;
        }

        $missingByChecksum = [];
        $findings = [];

        $databasePhase = $cursor['phase'] === 'database';
        foreach ($databasePhase ? $rows : [] as $row) {
            if ((int) $row['id'] <= (int) $cursor['last_id']) {
                continue;
            }
            if ($frist !== null && microtime(true) >= $frist) {
                $this->abgebrochen = true;
                break;
            }
            try {
            $path = (string) $row['relativer_pfad'] . (string) $row['dateiname'];
            if ($row['deleted_at'] !== null) {
                $deletedAt = strtotime((string) $row['deleted_at']);
                if ($deletedAt !== false && $deletedAt <= $now - 30 * 86400) {
                    if ($this->storage->exists($path, $frist)) {
                        $findings[] = ['typ' => 'aufbewahrung_abgelaufen', 'beilage_id' => (int) $row['id'], 'path' => $path, 'aktion' => $apply ? 'geloescht' : 'loeschen'];
                        if ($apply) {
                            museum_beilage_journal($this->projectRoot, 'delete-expired-soft-delete', ['path' => $path, 'beilage_id' => (int) $row['id']]);
                            $this->storage->delete($path);
                        }
                    }
                    if ($apply) {
                        museum_media_cache_invalidate($this->projectRoot, $row['pruefsumme'] ?? null);
                    }
                }
                $cursor['last_id'] = (int) $row['id'];
                $cursorStore?->save($cursor);
                continue;
            }
            $metadata = $this->storage->metadata($path, $frist);
            $this->metadatenGeprueft++;
            if ($metadata === null) {
                $findings[] = ['typ' => 'datei_fehlt', 'beilage_id' => (int) $row['id'], 'path' => $path, 'aktion' => $apply ? 'markiert' : 'markieren'];
                if (is_string($row['pruefsumme']) && $row['pruefsumme'] !== '') {
                    $missingByChecksum[$row['pruefsumme']][] = $row;
                }
                if ($apply && !(bool) $row['datei_fehlt']) {
                    $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 1 WHERE id = :id')->execute(['id' => $row['id']]);
                }
                $cursor['last_id'] = (int) $row['id'];
                $cursorStore?->save($cursor);
                continue;
            }
            if ((bool) $row['datei_fehlt'] && $apply) {
                $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 0 WHERE id = :id')->execute(['id' => $row['id']]);
            }
            if ($metadata['size'] !== null && $row['dateigroesse'] !== null && (int) $row['dateigroesse'] !== $metadata['size']) {
                $findings[] = [
                    'typ' => 'groessenabweichung', 'beilage_id' => (int) $row['id'], 'path' => $path,
                    'erwartet' => (int) $row['dateigroesse'], 'tatsaechlich' => $metadata['size'], 'aktion' => 'melden',
                ];
            }
            if (isset($checksumIds[(int) $row['id']]) && is_string($row['pruefsumme']) && $row['pruefsumme'] !== '') {
                $actual = $this->storage->checksum($path, $frist);
                $this->pruefsummenGeprueft++;
                if ($actual === null) {
                    $findings[] = ['typ' => 'datei_fehlt', 'beilage_id' => (int) $row['id'], 'path' => $path, 'aktion' => $apply ? 'markiert' : 'markieren'];
                    $missingByChecksum[$row['pruefsumme']][] = $row;
                    if ($apply) {
                        $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 1 WHERE id = :id')->execute(['id' => $row['id']]);
                    }
                } elseif (!hash_equals($row['pruefsumme'], $actual)) {
                    $findings[] = ['typ' => 'pruefsummenabweichung', 'beilage_id' => (int) $row['id'], 'path' => $path, 'erwartet' => $row['pruefsumme'], 'tatsaechlich' => $actual, 'aktion' => 'melden'];
                }
            }
            $cursor['last_id'] = (int) $row['id'];
            $cursorStore?->save($cursor);
            } catch (Throwable $e) {
                if (!$this->istFristablauf($e, $frist)) { throw $e; }
                $this->abgebrochen = true;
                break;
            }
        }

        // Wurde oben abgebrochen, ist $missingByChecksum unvollstaendig. Eine
        // Datei, deren Beilage noch gar nicht geprueft wurde, liesse sich dann
        // nicht mehr ueber ihre Pruefsumme zuordnen und landete in der
        // Quarantaene, obwohl sie gebraucht wird. Verwaiste Dateien sucht
        // deshalb nur der vollstaendige Lauf.
        if ($this->abgebrochen) {
            return $findings;
        }

        if ($databasePhase) {
            $cursor['phase'] = 'storage';
            $cursor['storage_cursor'] = null;
            $cursor['pending_files'] = [];
            $cursor['pending_index'] = 0;
            $cursor['batch_id'] = null;
            $cursor['storage_complete'] = false;
            $cursorStore?->save($cursor);
        }

        // Bei einem fortgesetzten Lauf stammt die Menge der vermissten
        // Dateien aus den im abgeschlossenen DB-Schritt gesetzten Markern.
        if ($apply && $cursorStore !== null) {
            $missingByChecksum = [];
            // Marker, die im gerade abgeschlossenen Teil gesetzt wurden,
            // stehen im urspruenglichen SELECT noch nicht. Neu lesen, bevor
            // die Storage-Phase daraus Wiederherstellungen ableitet.
            $rows = $this->pdo->query('SELECT id, exponat_id, relativer_pfad, dateiname, dateigroesse, pruefsumme, deleted_at, datei_fehlt FROM exponat_beilage ORDER BY id')->fetchAll();
            foreach ($rows as $row) {
                if ($row['deleted_at'] === null && (bool) $row['datei_fehlt'] && is_string($row['pruefsumme']) && $row['pruefsumme'] !== '') {
                    $missingByChecksum[$row['pruefsumme']][] = $row;
                }
            }
        }

        // Die Auflistung bekommt nur einen Teil der Restzeit: Sie liefert
        // nichts, solange sie laeuft, und was sie findet, will danach noch
        // geprueft werden. Ohne diesen Vorbehalt verbraucht das Auflisten das
        // ganze Budget und die eigentliche Arbeit kaeme nie dazu.
        $listenFrist = null;
        if ($frist !== null) {
            $jetzt = microtime(true);
            $listenFrist = $jetzt + ($frist - $jetzt) * 0.6;
        }
        $pendingIndex = (int) ($cursor['pending_index'] ?? 0);
        if ($cursorStore !== null && is_array($cursor['pending_files']) && $pendingIndex < count($cursor['pending_files'])) {
            // Die Auflistung schreitet ihren Verzeichnis-Cursor bereits vor,
            // bevor die gefundenen Dateien verarbeitet sind. Deshalb werden
            // diese Dateien zuerst dauerhaft gepuffert und beim Folgeaufruf
            // abgearbeitet, bevor erneut gelistet wird.
            $dateien = array_slice($cursor['pending_files'], $pendingIndex);
            if (!$cursor['storage_complete']) { $this->abgebrochen = true; }
        } else {
            try {
                $auflistung = $this->storage->listFiles('beilagen', $listenFrist, is_array($cursor['storage_cursor']) ? $cursor['storage_cursor'] : null);
            } catch (Throwable $e) {
                if (!$this->istFristablauf($e, $listenFrist)) { throw $e; }
                $this->abgebrochen = true;
                return $findings;
            }
            $dateien = $auflistung['files'];
            if (!$auflistung['complete']) { $this->abgebrochen = true; }
            if ($cursorStore !== null) {
                $cursor['storage_cursor'] = $auflistung['cursor'];
                $cursor['pending_files'] = $dateien;
                $cursor['pending_index'] = 0;
                $cursor['batch_id'] = bin2hex(random_bytes(8));
                $cursor['storage_complete'] = $auflistung['complete'];
                $cursorStore->save($cursor);
            }
        }

        foreach ($dateien as $file) {
            if ($frist !== null && microtime(true) >= $frist) {
                $this->abgebrochen = true;
                break;
            }
            try {
                $this->pruefeStorageDatei($file, $byPath, $missingByChecksum, $findings, $apply, $now, $frist);
            } catch (Throwable $e) {
                if (!$this->istFristablauf($e, $frist)) { throw $e; }
                $this->abgebrochen = true;
                break;
            }
            // Genau eine Fortschrittsbewegung je vollstaendig behandelter
            // Datei. Neue Zweige in pruefeStorageDatei koennen das nicht
            // versehentlich vergessen oder doppelt ausfuehren.
            $cursorStore?->advancePending($cursor);
        }

        $hauptlaufVollstaendig = $cursor['storage_complete'] && (int) $cursor['pending_index'] === count($cursor['pending_files']);
        if (!$this->abgebrochen && $cursorStore !== null && $hauptlaufVollstaendig) {
            $cursor['phase'] = 'quarantine';
            $cursor['storage_cursor'] = null;
            $cursor['pending_files'] = [];
            $cursor['pending_index'] = 0;
            $cursor['batch_id'] = null;
            $cursorStore->save($cursor);
        }
        if (!$this->abgebrochen) {
            $this->pruefeQuarantaene($findings, $apply, $now, $frist, $quarantaeneToken);
        }
        if ($cursorStore !== null && !$this->abgebrochen) {
            $cursorStore->clear();
        }

        return $findings;
    }

    /** @param list<array<string, mixed>> $findings */
    private function pruefeQuarantaene(array &$findings, bool $apply, int $now, ?float $deadline, ?string $bestaetigungsToken): void
    {
        $inventar = new QuarantaenenInventar($this->projectRoot);
        try {
            $auflistung = $inventar->scan(
                $this->storage,
                $deadline,
                $now,
                museum_php_env_int('MUSEUM_QUARANTINE_SCAN_TTL_SECONDS', 86400, 60),
            );
        } catch (Throwable $e) {
            if (!$this->istFristablauf($e, $deadline)) { throw $e; }
            $this->abgebrochen = true;
            return;
        }
        $this->quarantaene['vollstaendig'] = $auflistung['complete'];
        $this->quarantaene['inventar_erstellt_am'] = is_int($auflistung['completed_at']) ? date(DATE_ATOM, $auflistung['completed_at']) : null;
        $abgelaufen = [];
        $grenze = date('Ymd', $now - $this->quarantaene['aufbewahrung_tage'] * 86400);
        foreach ($auflistung['files'] as $file) {
            $bytes = is_int($file['size'] ?? null) ? max(0, $file['size']) : 0;
            $this->quarantaene['dateien']++;
            $this->quarantaene['bytes'] += $bytes;
            if (preg_match('#^\.verwaist/(\d{8})/[^/]+$#', (string) $file['path'], $match) !== 1) { continue; }
            $datum = DateTimeImmutable::createFromFormat('!Ymd', $match[1]);
            if (!$datum || $datum->format('Ymd') !== $match[1] || $match[1] > $grenze) { continue; }
            $abgelaufen[] = ['path' => (string) $file['path'], 'bytes' => $bytes, 'size' => is_int($file['size'] ?? null) ? $file['size'] : null, 'modified_at' => (int) ($file['modified_at'] ?? 0)];
            $this->quarantaene['abgelaufen']++;
            $this->quarantaene['abgelaufene_bytes'] += $bytes;
        }
        if (!$auflistung['complete']) {
            $this->abgebrochen = true;
            return;
        }
        usort($abgelaufen, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
        $token = hash('sha256', (string) json_encode($abgelaufen, JSON_UNESCAPED_SLASHES));
        $this->quarantaene['loesch_token'] = $abgelaufen === [] ? null : $token;
        $darfLoeschen = $apply && $abgelaufen !== [] && is_string($bestaetigungsToken) && hash_equals($token, $bestaetigungsToken);
        if ($darfLoeschen) {
            try {
                foreach ($abgelaufen as $datei) {
                    $metadata = $this->storage->metadata($datei['path'], $deadline);
                    if (
                        $metadata === null
                        || ($datei['size'] !== null && $metadata['size'] !== null && $metadata['size'] !== $datei['size'])
                        || ($datei['modified_at'] > 0 && $metadata['modified_at'] > 0 && $metadata['modified_at'] !== $datei['modified_at'])
                    ) {
                        $darfLoeschen = false;
                        $inventar->invalidate();
                        break;
                    }
                }
            } catch (Throwable $e) {
                if (!$this->istFristablauf($e, $deadline)) { throw $e; }
                $this->abgebrochen = true;
                return;
            }
        }
        if ($darfLoeschen) { $inventar->invalidate(); }
        foreach ($abgelaufen as $datei) {
            if ($deadline !== null && microtime(true) >= $deadline) { $this->abgebrochen = true; break; }
            $findings[] = ['typ' => 'quarantaene_abgelaufen', 'path' => $datei['path'], 'bytes' => $datei['bytes'], 'aktion' => $darfLoeschen ? 'geloescht' : 'bestaetigen'];
            if ($darfLoeschen) {
                museum_beilage_journal($this->projectRoot, 'delete-expired-quarantine', ['path' => $datei['path'], 'bytes' => $datei['bytes']]);
                $this->storage->delete($datei['path']);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, true>
     */
    private function checksumSampleIds(array $rows, int $now, bool $vollpruefung): array
    {
        $candidates = array_values(array_filter($rows, static fn (array $row): bool =>
            $row['deleted_at'] === null && is_string($row['pruefsumme']) && $row['pruefsumme'] !== ''
        ));
        if (!$vollpruefung) {
            $sampleSize = museum_php_env_int('MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE', 10, 0);
            if ($sampleSize === 0) { return []; }
            if ($sampleSize >= count($candidates)) {
                return array_fill_keys(array_map(static fn (array $row): int => (int) $row['id'], $candidates), true);
            }
            $salt = gmdate('Y-m-d', $now);
            foreach ($candidates as &$candidate) {
                $candidate['_sample_key'] = hash('sha256', $salt . ':' . (int) $candidate['id']);
            }
            unset($candidate);
            usort($candidates, static fn (array $a, array $b): int =>
                strcmp($a['_sample_key'], $b['_sample_key']) ?: ((int) $a['id'] <=> (int) $b['id'])
            );
            $candidates = array_slice($candidates, 0, $sampleSize);
        }
        return array_fill_keys(array_map(static fn (array $row): int => (int) $row['id'], $candidates), true);
    }

    private function istFristablauf(Throwable $e, ?float $deadline): bool
    {
        if ($deadline === null) { return false; }
        $message = strtolower($e->getMessage());
        if (str_contains($message, 'deadline')) { return true; }
        if (microtime(true) < $deadline - 0.05) { return false; }
        return str_contains($message, 'timed out')
            || str_contains($message, 'timeout')
            || preg_match('/^webdav_.*_failed_0$/', $message) === 1;
    }

    /**
     * @param array{path: string, modified_at: int} $file
     * @param array<string, array<string, mixed>> $byPath
     * @param array<string, list<array<string, mixed>>> $missingByChecksum
     * @param list<array<string, mixed>> $findings
     */
    private function pruefeStorageDatei(array $file, array $byPath, array &$missingByChecksum, array &$findings, bool $apply, int $now, ?float $deadline): void
    {
        $path = $file['path'];
        if (isset($byPath[$path])) { return; }

        // Eine Dateioperation kann erfolgreich gewesen sein, waehrend der
        // Prozess vor dem Cursor-Write abbrach. Der fehlende Quellpfad ist
        // dann bereits erledigt, kein neuer Verlust.
        if (!$this->storage->exists($path, $deadline)) { return; }

        if (str_ends_with($path, '.tmp')) {
            if ($this->tempdateiBefoerdern($path, $byPath, $findings, $apply, $deadline)) { return; }
            if ($file['modified_at'] <= $now - 86400) {
                $findings[] = ['typ' => 'alte_tempdatei', 'path' => $path, 'aktion' => $apply ? 'geloescht' : 'loeschen'];
                if ($apply) {
                    museum_beilage_journal($this->projectRoot, 'delete-old-temp', ['path' => $path]);
                    $this->storage->delete($path);
                }
            }
            return;
        }

        $checksum = $this->storage->checksum($path, $deadline);
        $match = $checksum !== null && !empty($missingByChecksum[$checksum]) ? array_shift($missingByChecksum[$checksum]) : null;
        if (is_array($match)) {
            $target = (string) $match['relativer_pfad'] . (string) $match['dateiname'];
            $findings[] = ['typ' => 'verwaiste_datei', 'path' => $path, 'checksum_treffer' => (int) $match['id'], 'aktion' => $apply ? 'wiederhergestellt' : 'wiederherstellen'];
            if ($apply) {
                museum_beilage_journal($this->projectRoot, 'restore-by-checksum', ['from' => $path, 'to' => $target, 'beilage_id' => (int) $match['id']]);
                $this->storage->move($path, $target);
                $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 0 WHERE id = :id')->execute(['id' => $match['id']]);
            }
            return;
        }

        $target = '.verwaist/' . date('Ymd', $now) . '/' . museum_uuid_v4() . '.' . (pathinfo($path, PATHINFO_EXTENSION) ?: 'bin');
        $findings[] = ['typ' => 'verwaiste_datei', 'path' => $path, 'aktion' => $apply ? 'verschoben' : 'verschieben', 'ziel' => $target];
        if ($apply) {
            museum_beilage_journal($this->projectRoot, 'quarantine-orphan', ['from' => $path, 'to' => $target]);
            $this->storage->move($path, $target);
            (new QuarantaenenInventar($this->projectRoot))->invalidate();
        }
    }

    /**
     * Befoerdert eine liegengebliebene Temporaerdatei auf ihren Endnamen.
     *
     * Der Upload legt erst `<endname>.tmp` ab, schreibt dann die Zeile und
     * benennt zuletzt um. Bricht der letzte Schritt ab, bleibt die fertige
     * Datei unter dem Temporaernamen liegen. Der Name sagt genau, wohin sie
     * gehoert - die Pruefsumme sagt, ob sie vollstaendig ist. Nur beides
     * zusammen rechtfertigt das Umbenennen: Ein mittendrin abgebrochener
     * Upload hat denselben Namen, aber nicht denselben Inhalt, und darf
     * niemals als gueltige Beilage durchgehen.
     *
     * @param array<string, array<string, mixed>> $byPath
     * @param list<array<string, mixed>>          $findings
     */
    private function tempdateiBefoerdern(string $path, array $byPath, array &$findings, bool $apply, ?float $deadline): bool
    {
        $ziel = substr($path, 0, -4);
        $row = $byPath[$ziel] ?? null;
        if (!is_array($row) || $row['deleted_at'] !== null) {
            return false;
        }
        if (!is_string($row['pruefsumme']) || $row['pruefsumme'] === '') {
            return false;
        }
        // Liegt am Zielort bereits etwas, ist der Fall keine unterbrochene
        // Befoerderung mehr. Dann entscheidet die uebliche Pruefung.
        if ($this->storage->exists($ziel, $deadline)) {
            return false;
        }
        $checksum = $this->storage->checksum($path, $deadline);
        if ($checksum === null || !hash_equals($row['pruefsumme'], $checksum)) {
            return false;
        }

        $findings[] = [
            'typ' => 'upload_unvollendet',
            'beilage_id' => (int) $row['id'],
            'path' => $path,
            'ziel' => $ziel,
            'aktion' => $apply ? 'befoerdert' : 'befoerdern',
        ];
        if ($apply) {
            museum_beilage_journal($this->projectRoot, 'promote-abandoned-temp', ['from' => $path, 'to' => $ziel, 'beilage_id' => (int) $row['id']]);
            $this->storage->move($path, $ziel);
            $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 0 WHERE id = :id')->execute(['id' => $row['id']]);
        }
        return true;
    }
}
