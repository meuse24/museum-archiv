<?php
declare(strict_types=1);

require_once __DIR__ . '/WartungsCursor.php';

final class BeilagenPruefer
{
    private bool $abgebrochen = false;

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

    /**
     * @param int|null $zeitbudgetSekunden Obergrenze fuer die Speicherzugriffe.
     *   null laesst den Lauf durchlaufen (Kommandozeile); die Oberflaeche gibt
     *   ein Budget vor, weil ein Webrequest sonst in die Laufzeitgrenze des
     *   Providers laeuft und mittendrin abbricht.
     * @return list<array<string, mixed>>
     */
    public function pruefen(bool $apply = false, ?int $now = null, ?int $zeitbudgetSekunden = null): array
    {
        $now ??= time();
        $this->abgebrochen = false;
        $frist = $zeitbudgetSekunden !== null && $zeitbudgetSekunden > 0
            ? microtime(true) + $zeitbudgetSekunden
            : null;

        // Nur schreibende Laeufe fuehren einen Cursor. Ein Bericht per GET
        // bleibt garantiert lesend. Auch die CLI nimmt einen begonnenen
        // Weblauf auf, statt parallel einen zweiten Zyklus zu starten.
        $cursorStore = $apply ? new WartungsCursor($this->projectRoot) : null;
        $cursor = $cursorStore?->load() ?? [
            'phase' => 'database', 'last_id' => 0, 'storage_cursor' => null,
            'pending_files' => [], 'storage_complete' => false,
        ];

        $stmt = $this->pdo->query('SELECT id, exponat_id, relativer_pfad, dateiname, pruefsumme, deleted_at, datei_fehlt FROM exponat_beilage ORDER BY id');
        $rows = $stmt->fetchAll();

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
            $path = (string) $row['relativer_pfad'] . (string) $row['dateiname'];
            if ($row['deleted_at'] !== null) {
                $deletedAt = strtotime((string) $row['deleted_at']);
                if ($deletedAt !== false && $deletedAt <= $now - 30 * 86400 && $this->storage->exists($path)) {
                    $findings[] = ['typ' => 'aufbewahrung_abgelaufen', 'beilage_id' => (int) $row['id'], 'path' => $path, 'aktion' => $apply ? 'geloescht' : 'loeschen'];
                    if ($apply) {
                        museum_beilage_journal($this->projectRoot, 'delete-expired-soft-delete', ['path' => $path, 'beilage_id' => (int) $row['id']]);
                        $this->storage->delete($path);
                    }
                }
                $cursor['last_id'] = (int) $row['id'];
                $cursorStore?->save($cursor);
                continue;
            }
            $actual = $this->storage->checksum($path);
            if ($actual === null) {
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
            if (is_string($row['pruefsumme']) && $row['pruefsumme'] !== '' && !hash_equals($row['pruefsumme'], $actual)) {
                $findings[] = ['typ' => 'pruefsummenabweichung', 'beilage_id' => (int) $row['id'], 'path' => $path, 'erwartet' => $row['pruefsumme'], 'tatsaechlich' => $actual, 'aktion' => 'melden'];
            }
            $cursor['last_id'] = (int) $row['id'];
            $cursorStore?->save($cursor);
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
            $rows = $this->pdo->query('SELECT id, exponat_id, relativer_pfad, dateiname, pruefsumme, deleted_at, datei_fehlt FROM exponat_beilage ORDER BY id')->fetchAll();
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
        if ($cursorStore !== null && is_array($cursor['pending_files']) && $cursor['pending_files'] !== []) {
            // Die Auflistung schreitet ihren Verzeichnis-Cursor bereits vor,
            // bevor die gefundenen Dateien verarbeitet sind. Deshalb werden
            // diese Dateien zuerst dauerhaft gepuffert und beim Folgeaufruf
            // abgearbeitet, bevor erneut gelistet wird.
            $dateien = $cursor['pending_files'];
            if (!$cursor['storage_complete']) { $this->abgebrochen = true; }
        } else {
            $auflistung = $this->storage->listFiles('beilagen', $listenFrist, is_array($cursor['storage_cursor']) ? $cursor['storage_cursor'] : null);
            $dateien = $auflistung['files'];
            if (!$auflistung['complete']) { $this->abgebrochen = true; }
            if ($cursorStore !== null) {
                $cursor['storage_cursor'] = $auflistung['cursor'];
                $cursor['pending_files'] = $dateien;
                $cursor['storage_complete'] = $auflistung['complete'];
                $cursorStore->save($cursor);
            }
        }

        foreach ($dateien as $file) {
            if ($frist !== null && microtime(true) >= $frist) {
                $this->abgebrochen = true;
                break;
            }
            $path = $file['path'];
            if (isset($byPath[$path])) {
                if ($cursorStore !== null) {
                    array_shift($cursor['pending_files']);
                    $cursorStore->save($cursor);
                }
                continue;
            }
            // Eine Dateioperation kann erfolgreich gewesen sein, waehrend
            // der Prozess vor dem Cursor-Write abbrach. Ein nicht mehr
            // vorhandener Quellpfad ist dann bereits erledigt, kein Fehler.
            if (!$this->storage->exists($path)) {
                if ($cursorStore !== null) { array_shift($cursor['pending_files']); $cursorStore->save($cursor); }
                continue;
            }
            if (str_ends_with($path, '.tmp')) {
                // Ein fehlgeschlagener MOVE laesst genau diesen Zustand
                // zurueck: Die Datei traegt noch den Temporaernamen, der
                // Eintrag zeigt schon auf den Endnamen und ist als fehlend
                // markiert. Wer hier nur die 24-Stunden-Regel anwendet,
                // loescht das einzige Exemplar einer Beilage, die die
                // Datenbank noch erwartet.
                if ($this->tempdateiBefoerdern($path, $byPath, $findings, $apply)) {
                    if ($cursorStore !== null) { array_shift($cursor['pending_files']); $cursorStore->save($cursor); }
                    continue;
                }
                if ($file['modified_at'] <= $now - 86400) {
                    $findings[] = ['typ' => 'alte_tempdatei', 'path' => $path, 'aktion' => $apply ? 'geloescht' : 'loeschen'];
                    if ($apply) {
                        museum_beilage_journal($this->projectRoot, 'delete-old-temp', ['path' => $path]);
                        $this->storage->delete($path);
                    }
                }
                if ($cursorStore !== null) { array_shift($cursor['pending_files']); $cursorStore->save($cursor); }
                continue;
            }
            $checksum = $this->storage->checksum($path);
            $match = $checksum !== null && !empty($missingByChecksum[$checksum]) ? array_shift($missingByChecksum[$checksum]) : null;
            if (is_array($match)) {
                $target = (string) $match['relativer_pfad'] . (string) $match['dateiname'];
                $findings[] = ['typ' => 'verwaiste_datei', 'path' => $path, 'checksum_treffer' => (int) $match['id'], 'aktion' => $apply ? 'wiederhergestellt' : 'wiederherstellen'];
                if ($apply) {
                    museum_beilage_journal($this->projectRoot, 'restore-by-checksum', ['from' => $path, 'to' => $target, 'beilage_id' => (int) $match['id']]);
                    $this->storage->move($path, $target);
                    $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 0 WHERE id = :id')->execute(['id' => $match['id']]);
                }
                if ($cursorStore !== null) { array_shift($cursor['pending_files']); $cursorStore->save($cursor); }
                continue;
            }
            $target = '.verwaist/' . date('Ymd', $now) . '/' . museum_uuid_v4() . '.' . (pathinfo($path, PATHINFO_EXTENSION) ?: 'bin');
            $findings[] = ['typ' => 'verwaiste_datei', 'path' => $path, 'aktion' => $apply ? 'verschoben' : 'verschieben', 'ziel' => $target];
            if ($apply) {
                museum_beilage_journal($this->projectRoot, 'quarantine-orphan', ['from' => $path, 'to' => $target]);
                $this->storage->move($path, $target);
            }
            if ($cursorStore !== null) { array_shift($cursor['pending_files']); $cursorStore->save($cursor); }
        }

        if ($cursorStore !== null && $cursor['storage_complete'] && $cursor['pending_files'] === [] && !$this->abgebrochen) {
            $cursorStore->clear();
        }

        return $findings;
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
    private function tempdateiBefoerdern(string $path, array $byPath, array &$findings, bool $apply): bool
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
        if ($this->storage->exists($ziel)) {
            return false;
        }
        $checksum = $this->storage->checksum($path);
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
