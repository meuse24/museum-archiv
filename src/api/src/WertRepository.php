<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/KatalogReferenzen.php';

final class WertValidierungException extends InvalidArgumentException
{
}

/**
 * Bewertungshistorie und Versicherungsreport (Data_Migration.md, Kap. 10.3 und D3).
 *
 * Werte werden nie ueberschrieben: jede Schaetzung ist eine neue Zeile in
 * exponat_wert_historie. Fuer Summen zaehlt ausschliesslich die juengste
 * Bewertung je Exponat, und die liefert v_exponat_aktueller_wert eindeutig.
 */
final class WertRepository extends MuseumRepository
{
    /** @return list<array<string, mixed>> */
    public function historie(int $exponatId): array
    {
        $stmt = $this->connection()->prepare(
            'SELECT w.id, w.exponat_id, w.betrag_eur, w.bewertungsjahr, w.schaetzer_id, '
            . 's.bezeichnung AS schaetzer_bezeichnung, w.anmerkung, w.created_at, '
            . 'w.created_by, b.anzeigename AS erfasser, '
            . 'IF(a.id IS NULL, 0, 1) AS ist_aktuell '
            . 'FROM exponat_wert_historie w '
            . 'LEFT JOIN katalog_schaetzer s ON s.id = w.schaetzer_id '
            . 'LEFT JOIN benutzer b ON b.id = w.created_by '
            . 'LEFT JOIN v_exponat_aktueller_wert a ON a.id = w.id '
            . 'WHERE w.exponat_id = :id '
            . 'ORDER BY w.bewertungsjahr DESC, w.created_at DESC, w.id DESC'
        );
        $stmt->execute(['id' => $exponatId]);

        return array_map([$this, 'praesentieren'], $stmt->fetchAll());
    }

    /**
     * Legt eine Bewertung an. Der Datensatz selbst bleibt unberuehrt - eine
     * Bewertung ist keine Aenderung am Exponat und beruehrt daher weder
     * version noch updated_at.
     *
     * @param array<string, mixed> $daten
     * @return array<string, mixed>|null null, wenn das Exponat nicht existiert
     */
    public function anlegen(int $exponatId, int $benutzerId, array $daten): ?array
    {
        $neueId = $this->transaction(function (PDO $pdo) use ($exponatId, $benutzerId, $daten): ?int {
            $exists = $pdo->prepare('SELECT 1 FROM exponat WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
            $exists->execute(['id' => $exponatId]);
            if ($exists->fetchColumn() === false) {
                return null;
            }
            return self::schreiben($pdo, $exponatId, $benutzerId, $daten);
        });
        if ($neueId === null) {
            return null;
        }

        foreach ($this->historie($exponatId) as $zeile) {
            if ($zeile['id'] === $neueId) {
                return $zeile;
            }
        }
        throw new RuntimeException('Die angelegte Bewertung konnte nicht gelesen werden');
    }

    /** Gemeinsamer Schreibpfad innerhalb der Transaktion des Aufrufers. */
    public static function schreiben(PDO $pdo, int $exponatId, int $benutzerId, array $daten): int
    {
        $betrag = $daten['betrag_eur'] ?? null;
        if (!is_numeric($betrag) || (float) $betrag < 0) {
            throw new WertValidierungException('betrag_eur ist ungueltig');
        }
        $jahr = $daten['bewertungsjahr'] ?? null;
        if (filter_var($jahr, FILTER_VALIDATE_INT) === false || (int) $jahr < 1900 || (int) $jahr > 2200) {
            throw new WertValidierungException('bewertungsjahr ist ungueltig');
        }
        $schaetzerId = $daten['schaetzer_id'] ?? null;
        if ($schaetzerId !== null && $schaetzerId !== '') {
            if (filter_var($schaetzerId, FILTER_VALIDATE_INT) === false || (int) $schaetzerId < 1) {
                throw new WertValidierungException('schaetzer_id ist ungueltig');
            }
            $schaetzerId = (int) $schaetzerId;
            if (!KatalogReferenzen::aktiv($pdo, 'schaetzer_id', $schaetzerId)) {
                throw new WertValidierungException('schaetzer_id ist nicht aktiv oder existiert nicht');
            }
        } else {
            $schaetzerId = null;
        }
        $anmerkung = $daten['anmerkung'] ?? null;
        if ($anmerkung !== null && !is_string($anmerkung)) {
            throw new WertValidierungException('anmerkung ist ungueltig');
        }
        // Nicht `?: null` - "0" ist in PHP falsy und waere sonst verschwunden.
        $anmerkung = $anmerkung === null ? null : (trim($anmerkung) === '' ? null : trim($anmerkung));

        $stmt = $pdo->prepare(
            'INSERT INTO exponat_wert_historie '
            . '(exponat_id, betrag_eur, bewertungsjahr, schaetzer_id, anmerkung, created_by) '
            . 'VALUES (:exponat_id, :betrag_eur, :bewertungsjahr, :schaetzer_id, :anmerkung, :created_by)'
        );
        $stmt->execute([
            'exponat_id' => $exponatId,
            'betrag_eur' => $betrag,
            'bewertungsjahr' => (int) $jahr,
            'schaetzer_id' => $schaetzerId,
            'anmerkung' => $anmerkung,
            'created_by' => $benutzerId,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * Versicherungsreport: je Standort die Summe der jeweils juengsten
     * Bewertung. Exponate ohne Bewertung erscheinen als anzahl_ohne_bewertung,
     * damit eine zu niedrige Summe erkennbar bleibt und nicht als Tatsache
     * durchgeht.
     *
     * @param array{nur_versichert?: bool, standort_id?: int|null} $filter
     * @return array{standorte: list<array<string, mixed>>, gesamt: array<string, mixed>}
     */
    public function versicherungsreport(array $filter = []): array
    {
        $where = ['e.deleted_at IS NULL'];
        $parameter = [];
        if (($filter['nur_versichert'] ?? false) === true) {
            $where[] = 'e.ist_versichert = 1';
        }
        if (($filter['standort_id'] ?? null) !== null) {
            $where[] = 'e.standort_id = :standort_id';
            $parameter['standort_id'] = (int) $filter['standort_id'];
        }

        $sql = 'SELECT e.standort_id, s.bezeichnung AS standort_bezeichnung, '
            . 'COUNT(*) AS anzahl, '
            . 'COUNT(w.id) AS anzahl_bewertet, '
            . 'COALESCE(SUM(w.betrag_eur), 0) AS summe_eur, '
            . 'COALESCE(SUM(IF(e.ist_versichert = 1, w.betrag_eur, 0)), 0) AS summe_versichert_eur, '
            . 'MIN(w.bewertungsjahr) AS aeltestes_bewertungsjahr, '
            . 'MAX(w.bewertungsjahr) AS neuestes_bewertungsjahr '
            . 'FROM exponat e '
            . 'LEFT JOIN katalog_standort s ON s.id = e.standort_id '
            . 'LEFT JOIN v_exponat_aktueller_wert w ON w.exponat_id = e.id '
            . 'WHERE ' . implode(' AND ', $where) . ' '
            . 'GROUP BY e.standort_id, s.bezeichnung '
            . 'ORDER BY s.bezeichnung IS NULL, s.bezeichnung';

        $stmt = $this->connection()->prepare($sql);
        foreach ($parameter as $name => $wert) {
            $stmt->bindValue(':' . $name, $wert, PDO::PARAM_INT);
        }
        $stmt->execute();

        $standorte = [];
        $gesamt = ['anzahl' => 0, 'anzahl_bewertet' => 0, 'summe_eur' => 0.0, 'summe_versichert_eur' => 0.0];
        foreach ($stmt->fetchAll() as $row) {
            $eintrag = [
                'standort_id' => $row['standort_id'] === null ? null : (int) $row['standort_id'],
                'standort_bezeichnung' => $row['standort_bezeichnung'] ?? null,
                'anzahl' => (int) $row['anzahl'],
                'anzahl_bewertet' => (int) $row['anzahl_bewertet'],
                'anzahl_ohne_bewertung' => (int) $row['anzahl'] - (int) $row['anzahl_bewertet'],
                'summe_eur' => round((float) $row['summe_eur'], 2),
                'summe_versichert_eur' => round((float) $row['summe_versichert_eur'], 2),
                'aeltestes_bewertungsjahr' => $row['aeltestes_bewertungsjahr'] === null ? null : (int) $row['aeltestes_bewertungsjahr'],
                'neuestes_bewertungsjahr' => $row['neuestes_bewertungsjahr'] === null ? null : (int) $row['neuestes_bewertungsjahr'],
            ];
            $standorte[] = $eintrag;
            $gesamt['anzahl'] += $eintrag['anzahl'];
            $gesamt['anzahl_bewertet'] += $eintrag['anzahl_bewertet'];
            $gesamt['summe_eur'] += $eintrag['summe_eur'];
            $gesamt['summe_versichert_eur'] += $eintrag['summe_versichert_eur'];
        }
        $gesamt['anzahl_ohne_bewertung'] = $gesamt['anzahl'] - $gesamt['anzahl_bewertet'];
        $gesamt['summe_eur'] = round($gesamt['summe_eur'], 2);
        $gesamt['summe_versichert_eur'] = round($gesamt['summe_versichert_eur'], 2);

        return ['standorte' => $standorte, 'gesamt' => $gesamt];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function praesentieren(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'exponat_id' => (int) $row['exponat_id'],
            'betrag_eur' => round((float) $row['betrag_eur'], 2),
            'bewertungsjahr' => (int) $row['bewertungsjahr'],
            'schaetzer_id' => $row['schaetzer_id'] === null ? null : (int) $row['schaetzer_id'],
            'schaetzer_bezeichnung' => $row['schaetzer_bezeichnung'],
            'anmerkung' => $row['anmerkung'],
            'erfasser' => $row['erfasser'],
            'created_at' => $row['created_at'],
            'ist_aktuell' => (bool) $row['ist_aktuell'],
        ];
    }
}
