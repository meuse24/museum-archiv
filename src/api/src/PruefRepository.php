<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

/**
 * Lesezugriff auf die beiden Pruef-Views (Data_Migration.md, Kap. 8.2 und D5).
 *
 * Beide Views sind Wartungsabfragen, nicht Teil des Erfassungspfads. Sie
 * liefern ihre Befunde als kommaseparierte Textspalten; hier werden daraus
 * Listen, damit die Oberflaeche sie einzeln darstellen kann.
 */
final class PruefRepository extends MuseumRepository
{
    /**
     * Abgeschlossene Datensaetze mit fachlichen Luecken.
     *
     * `totalItems` zaehlt die View, nicht die ausgelieferte Seite. Sonst
     * meldete eine gekappte Liste stillschweigend Vollstaendigkeit - der
     * gefaehrlichste Fehler, den eine Pruefliste machen kann.
     *
     * @return array{items: list<array<string, mixed>>, totalItems: int, abgeschnitten: bool, limit: int}
     */
    public function unvollstaendig(int $limit = 500): array
    {
        $gesamt = (int) $this->connection()->query('SELECT COUNT(*) FROM v_exponat_unvollstaendig')->fetchColumn();

        $stmt = $this->connection()->prepare(
            'SELECT id, objektnummer, bezeichnung, detailtyp, fehlende_felder, hinweise '
            . 'FROM v_exponat_unvollstaendig ORDER BY objektnummer LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'objektnummer' => (string) $row['objektnummer'],
                'bezeichnung' => $row['bezeichnung'],
                'detailtyp' => (string) $row['detailtyp'],
                'fehlende_felder' => $this->liste($row['fehlende_felder']),
                'hinweise' => $this->liste($row['hinweise']),
            ];
        }

        return [
            'items' => $items,
            'totalItems' => $gesamt,
            'abgeschnitten' => $gesamt > count($items),
            'limit' => $limit,
        ];
    }

    /**
     * Verstoesse gegen Invarianten, die kein Constraint erzwingen kann.
     * Im Normalbetrieb ist die Liste leer.
     *
     * Zahl und Gruppierung stammen aus der vollstaendigen View; nur die
     * ausgelieferten Zeilen sind begrenzt.
     *
     * @return array{items: list<array<string, mixed>>, totalItems: int, abgeschnitten: bool, limit: int, nach_pruefung: list<array{pruefung: string, anzahl: int}>}
     */
    public function konsistenz(int $limit = 500): array
    {
        $nachPruefung = [];
        $gesamt = 0;
        $gruppen = $this->connection()->query(
            'SELECT pruefung, COUNT(*) AS anzahl FROM v_exponat_konsistenz GROUP BY pruefung ORDER BY pruefung'
        )->fetchAll();
        foreach ($gruppen as $gruppe) {
            $anzahl = (int) $gruppe['anzahl'];
            $nachPruefung[] = ['pruefung' => (string) $gruppe['pruefung'], 'anzahl' => $anzahl];
            $gesamt += $anzahl;
        }

        $stmt = $this->connection()->prepare(
            'SELECT exponat_id, objektnummer, pruefung, befund FROM v_exponat_konsistenz '
            . 'ORDER BY pruefung, objektnummer LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'exponat_id' => (int) $row['exponat_id'],
                'objektnummer' => (string) $row['objektnummer'],
                'pruefung' => (string) $row['pruefung'],
                'befund' => $row['befund'],
            ];
        }

        return [
            'items' => $items,
            'totalItems' => $gesamt,
            'abgeschnitten' => $gesamt > count($items),
            'limit' => $limit,
            'nach_pruefung' => $nachPruefung,
        ];
    }

    /** @return list<string> */
    private function liste(mixed $wert): array
    {
        $text = trim((string) ($wert ?? ''));
        if ($text === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $text)), static fn (string $part): bool => $part !== ''));
    }
}
