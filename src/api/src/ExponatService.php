<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/Detailtypen.php';
require_once __DIR__ . '/NummernkreisService.php';

final class ExponatValidierungException extends InvalidArgumentException
{
}

final class ExponatKonfliktException extends RuntimeException
{
    /** @param array<string, mixed> $aktuell */
    public function __construct(private readonly array $aktuell)
    {
        parent::__construct('Das Exponat wurde zwischenzeitlich geaendert');
    }

    /** @return array<string, mixed> */
    public function aktuell(): array
    {
        return $this->aktuell;
    }
}

final class ExponatUnvollstaendigException extends RuntimeException
{
    /** @param list<string> $felder */
    public function __construct(private readonly array $felder)
    {
        parent::__construct('Das Exponat ist nicht vollstaendig');
    }

    /** @return list<string> */
    public function felder(): array
    {
        return $this->felder;
    }
}

final class ExponatService extends MuseumRepository
{
    /** @var array<string, list<string>> */
    private const DETAIL_SPALTEN = [
        'exponat_abzeichen' => ['abzeichenart_id', 'material_id', 'hat_etui', 'hat_urkunde'],
        'exponat_uniform' => ['uniformart_id'],
        'exponat_dienstgradabzeichen' => ['traeger_id', 'ist_paar', 'seite'],
        'exponat_ausruestung' => ['taschenart_id'],
        'exponat_bewaffnung' => ['waffenart_id'],
        'exponat_inventar' => ['inventarart_id'],
        'exponat_druckwerk' => ['werktitel', 'autor', 'erscheinungsjahr', 'auflage', 'ausgabe_nr_monat', 'ist_gebunden', 'sachzuordnung_id'],
        'exponat_chronik' => ['dienststelle_id', 'band', 'enthaltene_beilagen', 'ist_original'],
        'exponat_akte' => ['aktenzahl', 'aktennummer'],
        'exponat_bildmedium' => ['ist_farbe'],
        'exponat_datentraeger' => ['datentraegerart_id'],
    ];

    private const GRUNDFELDER = [
        'bezeichnung', 'standort_id', 'raum_id', 'ablage_id', 'ablage_fach',
        'verfuegbarkeit_id', 'herkunftsart_id', 'herkunft_name', 'herkunft_jahr',
        'herkunft_akte', 'zustand_id', 'ist_versichert', 'modell', 'besonderheit',
        'anmerkung', 'erfassungs_status',
    ];

    /** @var array<string, array{table: string, column: string}> */
    private const MEHRFACHFELDER = [
        'epoche_ids' => ['table' => 'exponat_epoche', 'column' => 'epoche_id'],
        'zustandsanmerkung_ids' => ['table' => 'exponat_zustandsanmerkung', 'column' => 'zustandsanmerkung_id'],
        'verwendungsgruppe_ids' => ['table' => 'exponat_verwendungsgruppe', 'column' => 'verwendungsgruppe_id'],
        'ausruestungsart_ids' => ['table' => 'exponat_ausruestungsart', 'column' => 'ausruestungsart_id'],
        'darstellung_ids' => ['table' => 'exponat_darstellung', 'column' => 'darstellung_id'],
        'dienstgrad_ids' => ['table' => 'exponat_dienstgrad', 'column' => 'dienstgrad_id'],
    ];

    /** @return array<string, mixed> */
    public function anlegen(int $benutzerId, array $daten): array
    {
        if ($benutzerId < 1) {
            throw new ExponatValidierungException('benutzer_id ist ungueltig');
        }
        $detailtypId = $this->positiveId($daten['detailtyp_id'] ?? null, 'detailtyp_id');

        return $this->transaction(function (PDO $pdo) use ($benutzerId, $daten, $detailtypId): array {
            $detailtyp = $this->detailtyp($pdo, $detailtypId);
            $grunddaten = $this->grunddaten($daten);
            $nummer = (new NummernkreisService($pdo))->naechsteObjektnummer();

            $spalten = ['objektnummer', 'zuordnung_id', 'detailtyp_id', 'created_by', 'updated_by'];
            $parameter = [
                'objektnummer' => $nummer,
                'zuordnung_id' => $detailtyp['zuordnung_id'],
                'detailtyp_id' => $detailtypId,
                'created_by' => $benutzerId,
                'updated_by' => $benutzerId,
            ];
            foreach ($grunddaten as $spalte => $wert) {
                $spalten[] = $spalte;
                $parameter[$spalte] = $wert;
            }
            $platzhalter = array_map(static fn (string $spalte): string => ':' . $spalte, $spalten);
            $stmt = $pdo->prepare(
                'INSERT INTO exponat (' . implode(', ', $spalten) . ') VALUES (' . implode(', ', $platzhalter) . ')'
            );
            $stmt->execute($parameter);
            $id = (int) $pdo->lastInsertId();
            $this->detailErsetzen($pdo, $id, $detailtyp['code'], $daten['detail'] ?? []);
            $this->mehrfachErsetzen($pdo, $id, $daten, true);
            $this->wertSchreiben($pdo, $id, $benutzerId, $daten['wert'] ?? null);
            $created = $this->finden($pdo, $id);
            $this->historieSchreiben($pdo, $id, $benutzerId, 'anlage', $this->diff([], $created));
            return $created;
        });
    }

    /** @return array<string, mixed>|null */
    public function aktualisieren(int $benutzerId, int $id, array $daten): ?array
    {
        if ($benutzerId < 1 || $id < 1) {
            throw new ExponatValidierungException('id ist ungueltig');
        }

        $erwarteteVersion = $this->positiveId($daten['version'] ?? null, 'version');

        return $this->transaction(function (PDO $pdo) use ($benutzerId, $id, $daten, $erwarteteVersion): ?array {
            $current = $pdo->prepare(
                'SELECT detailtyp_id, version, erfassungs_status FROM exponat '
                . 'WHERE id = :id AND deleted_at IS NULL FOR UPDATE'
            );
            $current->execute(['id' => $id]);
            $currentRow = $current->fetch();
            if (!is_array($currentRow)) {
                return null;
            }
            if ((int) $currentRow['version'] !== $erwarteteVersion) {
                throw new ExponatKonfliktException($this->finden($pdo, $id));
            }
            $vorher = $this->finden($pdo, $id);
            $bisherigerDetailtyp = (int) $currentRow['detailtyp_id'];

            $detailtypId = array_key_exists('detailtyp_id', $daten)
                ? $this->positiveId($daten['detailtyp_id'], 'detailtyp_id')
                : $bisherigerDetailtyp;
            $detailtyp = $this->detailtyp($pdo, $detailtypId);
            $grunddaten = $this->grunddaten($daten);
            $set = [
                'zuordnung_id = :zuordnung_id',
                'detailtyp_id = :detailtyp_id',
                'updated_by = :updated_by',
                'version = version + 1',
            ];
            $parameter = [
                'id' => $id,
                'zuordnung_id' => $detailtyp['zuordnung_id'],
                'detailtyp_id' => $detailtypId,
                'updated_by' => $benutzerId,
            ];
            foreach ($grunddaten as $spalte => $wert) {
                $set[] = $spalte . ' = :' . $spalte;
                $parameter[$spalte] = $wert;
            }
            $parameter['expected_version'] = $erwarteteVersion;
            $update = $pdo->prepare(
                'UPDATE exponat SET ' . implode(', ', $set) . ' WHERE id = :id AND version = :expected_version'
            );
            $update->execute($parameter);
            if ($update->rowCount() !== 1) {
                throw new ExponatKonfliktException($this->finden($pdo, $id));
            }

            if ($detailtypId !== $bisherigerDetailtyp || array_key_exists('detail', $daten)) {
                $this->detailErsetzen($pdo, $id, $detailtyp['code'], $daten['detail'] ?? []);
            }
            $this->mehrfachErsetzen($pdo, $id, $daten, false);
            if (array_key_exists('wert', $daten)) {
                $this->wertSchreiben($pdo, $id, $benutzerId, $daten['wert']);
            }
            $status = $daten['erfassungs_status'] ?? $currentRow['erfassungs_status'];
            if ($status === 'abgeschlossen') {
                $this->abschlussPruefen($pdo, $id);
            }
            $aktuell = $this->finden($pdo, $id);
            $aktion = $currentRow['erfassungs_status'] !== 'abgeschlossen' && $status === 'abgeschlossen'
                ? 'abschluss'
                : 'aenderung';
            $this->historieSchreiben($pdo, $id, $benutzerId, $aktion, $this->diff($vorher, $aktuell));
            return $aktuell;
        });
    }

    public function loeschen(int $benutzerId, int $id, int $erwarteteVersion): bool
    {
        if ($benutzerId < 1 || $id < 1) {
            throw new ExponatValidierungException('id ist ungueltig');
        }

        if ($erwarteteVersion < 1) {
            throw new ExponatValidierungException('version ist ungueltig');
        }

        return $this->transaction(function (PDO $pdo) use ($benutzerId, $id, $erwarteteVersion): bool {
            $current = $pdo->prepare(
                'SELECT version FROM exponat WHERE id = :id AND deleted_at IS NULL FOR UPDATE'
            );
            $current->execute(['id' => $id]);
            $version = $current->fetchColumn();
            if ($version === false) {
                return false;
            }
            if ((int) $version !== $erwarteteVersion) {
                throw new ExponatKonfliktException($this->finden($pdo, $id));
            }
            $stmt = $pdo->prepare(
                'UPDATE exponat SET deleted_at = NOW(), updated_by = :updated_by, version = version + 1 '
                . 'WHERE id = :id AND version = :expected_version AND deleted_at IS NULL'
            );
            $stmt->execute(['id' => $id, 'updated_by' => $benutzerId, 'expected_version' => $erwarteteVersion]);
            if ($stmt->rowCount() !== 1) {
                return false;
            }
            $deletedAt = $pdo->query('SELECT deleted_at FROM exponat WHERE id = ' . $id)->fetchColumn();
            $this->historieSchreiben($pdo, $id, $benutzerId, 'loeschung', [
                'deleted_at' => ['alt' => null, 'neu' => $deletedAt],
            ]);
            return true;
        });
    }

    /**
     * Liest ein Exponat in genau der Form, die anlegen() und aktualisieren()
     * entgegennehmen - inklusive Detailzeile, Mehrfachfeldern und aktuellem
     * Wert. Die Bearbeitungsmaske fuellt sich daraus ohne Umrechnung.
     *
     * @return array<string, mixed>|null
     */
    public function lesen(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $stmt = $this->connection()->prepare('SELECT 1 FROM exponat WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) {
            return null;
        }
        return $this->finden($this->connection(), $id);
    }

    /** @return array<string, mixed>|null */
    public function duplizieren(int $benutzerId, int $quellId): ?array
    {
        if ($benutzerId < 1 || $quellId < 1) {
            throw new ExponatValidierungException('id ist ungueltig');
        }

        return $this->transaction(function (PDO $pdo) use ($benutzerId, $quellId): ?array {
            $lock = $pdo->prepare('SELECT id FROM exponat WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
            $lock->execute(['id' => $quellId]);
            if ($lock->fetchColumn() === false) {
                return null;
            }

            $quelle = $this->finden($pdo, $quellId);
            $kopie = ['detailtyp_id' => (int) $quelle['detailtyp_id']];
            foreach ([
                'standort_id', 'raum_id', 'ablage_id', 'ablage_fach',
                'herkunftsart_id', 'herkunft_name', 'herkunft_jahr', 'herkunft_akte',
            ] as $feld) {
                $kopie[$feld] = $quelle[$feld] ?? null;
            }
            $kopie['epoche_ids'] = $quelle['epoche_ids'];

            return $this->anlegen($benutzerId, $kopie);
        });
    }

    /** @return array<string, mixed> */
    private function detailtyp(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare(
            'SELECT id, code, zuordnung_id, detail_tabelle FROM katalog_detailtyp '
            . 'WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new ExponatValidierungException('detailtyp_id ist nicht aktiv oder existiert nicht');
        }
        $erwarteteTabelle = Detailtypen::tabelle((string) $row['code']);
        if ($erwarteteTabelle !== $row['detail_tabelle']) {
            throw new LogicException('Detailtyp-Allowlist und Datenbank widersprechen einander');
        }
        return $row;
    }

    /** @return array<string, mixed> */
    private function grunddaten(array $daten): array
    {
        $result = [];
        foreach (self::GRUNDFELDER as $feld) {
            if (array_key_exists($feld, $daten)) {
                $result[$feld] = is_bool($daten[$feld]) ? (int) $daten[$feld] : $daten[$feld];
            }
        }
        if (isset($result['erfassungs_status']) && !in_array($result['erfassungs_status'], ['entwurf', 'abgeschlossen'], true)) {
            throw new ExponatValidierungException('erfassungs_status ist ungueltig');
        }
        return $result;
    }

    private function detailErsetzen(PDO $pdo, int $exponatId, string $detailtypCode, mixed $detail): void
    {
        if (!is_array($detail)) {
            throw new ExponatValidierungException('detail muss ein Objekt sein');
        }
        foreach (self::DETAIL_SPALTEN as $tabelle => $_) {
            $pdo->prepare('DELETE FROM ' . $tabelle . ' WHERE exponat_id = :id')->execute(['id' => $exponatId]);
        }

        $tabelle = Detailtypen::tabelle($detailtypCode);
        if ($tabelle === null) {
            if ($detail !== []) {
                throw new ExponatValidierungException('Dieser Detailtyp kennt keine Detailfelder');
            }
            return;
        }
        $erlaubt = self::DETAIL_SPALTEN[$tabelle];
        $unbekannt = array_diff(array_keys($detail), $erlaubt);
        if ($unbekannt !== []) {
            throw new ExponatValidierungException('Unbekanntes Detailfeld: ' . reset($unbekannt));
        }
        $spalten = ['exponat_id'];
        $parameter = ['exponat_id' => $exponatId];
        foreach ($erlaubt as $spalte) {
            if (array_key_exists($spalte, $detail)) {
                $spalten[] = $spalte;
                $parameter[$spalte] = is_bool($detail[$spalte]) ? (int) $detail[$spalte] : $detail[$spalte];
            }
        }
        $platzhalter = array_map(static fn (string $spalte): string => ':' . $spalte, $spalten);
        $pdo->prepare(
            'INSERT INTO ' . $tabelle . ' (' . implode(', ', $spalten) . ') VALUES (' . implode(', ', $platzhalter) . ')'
        )->execute($parameter);
    }

    /** @return array<string, mixed> */
    private function finden(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare(
            'SELECT e.*, d.code AS detailtyp_code, d.detail_tabelle FROM exponat e '
            . 'JOIN katalog_detailtyp d ON d.id = e.detailtyp_id WHERE e.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Exponat konnte nicht gelesen werden');
        }
        $tabelle = $row['detail_tabelle'];
        $row['detail'] = null;
        if (is_string($tabelle) && isset(self::DETAIL_SPALTEN[$tabelle])) {
            $detail = $pdo->prepare('SELECT * FROM ' . $tabelle . ' WHERE exponat_id = :id');
            $detail->execute(['id' => $id]);
            $detailRow = $detail->fetch();
            $row['detail'] = is_array($detailRow) ? $detailRow : null;
        }
        foreach (self::MEHRFACHFELDER as $feld => $definition) {
            $values = $pdo->prepare(
                'SELECT ' . $definition['column'] . ' FROM ' . $definition['table']
                . ' WHERE exponat_id = :id ORDER BY ' . $definition['column']
            );
            $values->execute(['id' => $id]);
            $row[$feld] = array_map('intval', $values->fetchAll(PDO::FETCH_COLUMN));
        }
        $wert = $pdo->prepare(
            'SELECT betrag_eur, bewertungsjahr, schaetzer_id, anmerkung '
            . 'FROM v_exponat_aktueller_wert WHERE exponat_id = :id'
        );
        $wert->execute(['id' => $id]);
        $wertRow = $wert->fetch();
        $row['wert'] = is_array($wertRow) ? $wertRow : null;
        unset($row['detail_tabelle']);
        return $row;
    }

    private function positiveId(mixed $wert, string $feld): int
    {
        if (filter_var($wert, FILTER_VALIDATE_INT) === false || (int) $wert < 1) {
            throw new ExponatValidierungException($feld . ' ist ungueltig');
        }
        return (int) $wert;
    }

    private function abschlussPruefen(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare(
            'SELECT fehlende_felder FROM v_exponat_unvollstaendig WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $fehlend = $stmt->fetchColumn();
        if (!is_string($fehlend) || trim($fehlend) === '') {
            return;
        }
        $felder = array_values(array_filter(array_map('trim', explode(',', $fehlend))));
        throw new ExponatUnvollstaendigException($felder);
    }

    private function mehrfachErsetzen(PDO $pdo, int $exponatId, array $daten, bool $fehlendAlsLeer): void
    {
        foreach (self::MEHRFACHFELDER as $feld => $definition) {
            if (!$fehlendAlsLeer && !array_key_exists($feld, $daten)) {
                continue;
            }
            $ids = $daten[$feld] ?? [];
            if (!is_array($ids)) {
                throw new ExponatValidierungException($feld . ' muss eine Liste sein');
            }
            $normalisiert = [];
            foreach ($ids as $id) {
                $normalisiert[] = $this->positiveId($id, $feld);
            }
            $normalisiert = array_values(array_unique($normalisiert));
            $pdo->prepare('DELETE FROM ' . $definition['table'] . ' WHERE exponat_id = :id')
                ->execute(['id' => $exponatId]);
            if ($normalisiert === []) {
                continue;
            }
            $insert = $pdo->prepare(
                'INSERT INTO ' . $definition['table'] . ' (exponat_id, ' . $definition['column'] . ') '
                . 'VALUES (:exponat_id, :catalog_id)'
            );
            foreach ($normalisiert as $catalogId) {
                $insert->execute(['exponat_id' => $exponatId, 'catalog_id' => $catalogId]);
            }
        }
    }

    /** @return array<string, array{alt: mixed, neu: mixed}> */
    private function diff(array $vorher, array $aktuell): array
    {
        $ignorieren = ['id', 'created_at', 'created_by', 'updated_at', 'updated_by', 'version', 'detailtyp_code'];
        $keys = array_unique(array_merge(array_keys($vorher), array_keys($aktuell)));
        $diff = [];
        foreach ($keys as $key) {
            if (in_array($key, $ignorieren, true)) {
                continue;
            }
            $alt = $vorher[$key] ?? null;
            $neu = $aktuell[$key] ?? null;
            if ($alt !== $neu) {
                $diff[$key] = ['alt' => $alt, 'neu' => $neu];
            }
        }
        return $diff;
    }

    /** @param array<string, array{alt: mixed, neu: mixed}> $aenderungen */
    private function historieSchreiben(
        PDO $pdo,
        int $exponatId,
        int $benutzerId,
        string $aktion,
        array $aenderungen
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO exponat_aenderung (exponat_id, benutzer_id, aktion, aenderungen) '
            . 'VALUES (:exponat_id, :benutzer_id, :aktion, :aenderungen)'
        );
        $stmt->execute([
            'exponat_id' => $exponatId,
            'benutzer_id' => $benutzerId,
            'aktion' => $aktion,
            'aenderungen' => json_encode($aenderungen, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function wertSchreiben(PDO $pdo, int $exponatId, int $benutzerId, mixed $wert): void
    {
        if ($wert === null) {
            return;
        }
        if (!is_array($wert)) {
            throw new ExponatValidierungException('wert muss ein Objekt sein');
        }
        $betrag = $wert['betrag_eur'] ?? null;
        if (!is_numeric($betrag) || (float) $betrag < 0) {
            throw new ExponatValidierungException('wert.betrag_eur ist ungueltig');
        }
        $jahr = $this->positiveId($wert['bewertungsjahr'] ?? null, 'wert.bewertungsjahr');
        if ($jahr < 1900 || $jahr > 2200) {
            throw new ExponatValidierungException('wert.bewertungsjahr ist ungueltig');
        }
        $schaetzerId = $wert['schaetzer_id'] ?? null;
        if ($schaetzerId !== null) {
            $schaetzerId = $this->positiveId($schaetzerId, 'wert.schaetzer_id');
        }
        $anmerkung = $wert['anmerkung'] ?? null;
        if ($anmerkung !== null && !is_string($anmerkung)) {
            throw new ExponatValidierungException('wert.anmerkung ist ungueltig');
        }
        $stmt = $pdo->prepare(
            'INSERT INTO exponat_wert_historie '
            . '(exponat_id, betrag_eur, bewertungsjahr, schaetzer_id, anmerkung, created_by) '
            . 'VALUES (:exponat_id, :betrag_eur, :bewertungsjahr, :schaetzer_id, :anmerkung, :created_by)'
        );
        $stmt->execute([
            'exponat_id' => $exponatId,
            'betrag_eur' => $betrag,
            'bewertungsjahr' => $jahr,
            'schaetzer_id' => $schaetzerId,
            'anmerkung' => $anmerkung === null ? null : trim($anmerkung),
            'created_by' => $benutzerId,
        ]);
    }
}
