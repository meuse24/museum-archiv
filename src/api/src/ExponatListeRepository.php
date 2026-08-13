<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

final class ExponatListeRepository extends MuseumRepository
{
    /** @var array<string, string> */
    private const SORTIERUNG = [
        'id' => 'e.id',
        'objektnummer' => 'e.objektnummer',
        'bezeichnung' => 'e.bezeichnung',
        'detailtyp' => 'd.bezeichnung',
        'standort' => 's.bezeichnung',
        'zustand' => 'z.bezeichnung',
        'status' => 'e.erfassungs_status',
        'aktualisiert' => 'e.updated_at',
    ];

    /**
     * @param array<string, int|string|null> $filter
     * @return array{items: list<array<string, mixed>>, totalItems: int, searchMode: 'none'|'fulltext'|'fulltext_like'}
     */
    public function suchen(array $filter, int $limit, int $offset, string $sortierung, string $richtung): array
    {
        $searchMode = $this->suchstrategie($filter);
        [$from, $where, $parameter] = $this->abfrageBausteine($filter, $searchMode);
        $sortColumn = self::SORTIERUNG[$sortierung] ?? self::SORTIERUNG['id'];
        $sortDirection = strtoupper($richtung) === 'DESC' ? 'DESC' : 'ASC';

        $count = $this->connection()->prepare('SELECT COUNT(*) ' . $from . ' WHERE ' . implode(' AND ', $where));
        $this->binden($count, $parameter);
        $count->execute();

        $sql = 'SELECT '
            . 'e.id, e.objektnummer, e.bezeichnung, e.zuordnung_id, kz.bezeichnung AS zuordnung_bezeichnung, '
            . 'e.detailtyp_id, d.code AS detailtyp_code, d.bezeichnung AS detailtyp_bezeichnung, '
            . 'e.standort_id, s.bezeichnung AS standort_bezeichnung, '
            . 'e.raum_id, r.bezeichnung AS raum_bezeichnung, '
            . 'e.ablage_id, a.bezeichnung AS ablage_bezeichnung, e.ablage_fach, '
            . 'e.zustand_id, z.bezeichnung AS zustand_bezeichnung, '
            . 'e.erfassungs_status, e.version, e.modell, e.besonderheit, e.anmerkung, '
            . 'e.created_at, e.updated_at '
            . $from
            . ' JOIN katalog_zuordnung kz ON kz.id = e.zuordnung_id '
            . ' JOIN katalog_detailtyp d ON d.id = e.detailtyp_id '
            . ' LEFT JOIN katalog_standort s ON s.id = e.standort_id '
            . ' LEFT JOIN katalog_raum r ON r.id = e.raum_id '
            . ' LEFT JOIN katalog_ablage a ON a.id = e.ablage_id '
            . ' LEFT JOIN katalog_zustand z ON z.id = e.zustand_id '
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $sortColumn . ' ' . $sortDirection;
        if ($sortColumn !== 'e.id') {
            $sql .= ', e.id ASC';
        }
        $sql .= ' LIMIT :limit OFFSET :offset';

        $stmt = $this->connection()->prepare($sql);
        $this->binden($stmt, $parameter);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map([$this, 'praesentieren'], $stmt->fetchAll()),
            'totalItems' => (int) $count->fetchColumn(),
            'searchMode' => $searchMode,
        ];
    }

    /** @return array<string, mixed>|null */
    public function finden(int $id): ?array
    {
        $result = $this->suchen(['id' => $id], 1, 0, 'id', 'asc');
        return $result['items'][0] ?? null;
    }

    /**
     * Liefert den tatsächlichen Plan der ungejointen Filterabfrage für Betriebs- und Integrationstests.
     *
     * @param array<string, int|string|null> $filter
     * @return list<array<string, mixed>>
     */
    public function erklaeren(array $filter): array
    {
        [$from, $where, $parameter] = $this->abfrageBausteine($filter, $this->suchstrategie($filter));
        $stmt = $this->connection()->prepare(
            'EXPLAIN SELECT e.id ' . $from . ' WHERE ' . implode(' AND ', $where) . ' LIMIT 20'
        );
        $this->binden($stmt, $parameter);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Belegt separat, dass die erste Suchstufe den FULLTEXT-Index verwendet.
     *
     * @param array<string, int|string|null> $filter
     * @return list<array<string, mixed>>
     */
    public function erklaerenVolltext(array $filter): array
    {
        [$from, $where, $parameter] = $this->abfrageBausteine($filter, 'fulltext');
        $stmt = $this->connection()->prepare(
            'EXPLAIN SELECT e.id ' . $from . ' WHERE ' . implode(' AND ', $where) . ' LIMIT 20'
        );
        $this->binden($stmt, $parameter);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, int|string|null> $filter
     * @return array{string, list<string>, array<string, int|string>}
     */
    private function abfrageBausteine(array $filter, string $searchMode = 'none'): array
    {
        $query = $this->suchtext($filter);
        $epochId = $filter['epoche_id'] ?? null;
        if ($epochId !== null) {
            $fulltextHint = $query !== null && $searchMode === 'fulltext' ? ' FORCE INDEX (ft_exponat_suche)' : '';
            $from = 'FROM exponat_epoche ee FORCE INDEX (idx_ee_epoche) JOIN exponat e'
                . $fulltextHint . ' ON e.id = ee.exponat_id';
        } elseif ($query !== null && $searchMode === 'fulltext') {
            $from = 'FROM exponat e FORCE INDEX (ft_exponat_suche)';
        } elseif ($query !== null) {
            $from = 'FROM exponat e';
        } else {
            $from = 'FROM exponat e FORCE INDEX (' . $this->indexFuer($filter) . ')';
        }
        $where = ['e.deleted_at IS NULL'];
        $parameter = [];

        foreach (['id', 'zuordnung_id', 'detailtyp_id', 'standort_id', 'raum_id', 'ablage_id', 'zustand_id'] as $feld) {
            if (($filter[$feld] ?? null) !== null) {
                $where[] = 'e.' . $feld . ' = :' . $feld;
                $parameter[$feld] = (int) $filter[$feld];
            }
        }
        if ($epochId !== null) {
            $where[] = 'ee.epoche_id = :epoche_id';
            $parameter['epoche_id'] = (int) $epochId;
        }
        if (($filter['erfassungs_status'] ?? null) !== null) {
            $where[] = 'e.erfassungs_status = :erfassungs_status';
            $parameter['erfassungs_status'] = (string) $filter['erfassungs_status'];
        }
        if ($query !== null) {
            $match = 'MATCH(e.bezeichnung, e.modell, e.besonderheit, e.anmerkung) '
                . 'AGAINST (:suchtext IN NATURAL LANGUAGE MODE)';
            if ($searchMode === 'fulltext_like') {
                $likeParts = [];
                foreach (['bezeichnung', 'modell', 'besonderheit', 'anmerkung'] as $field) {
                    $parameterName = 'suchmuster_' . $field;
                    $likeParts[] = 'COALESCE(e.' . $field . ", '') LIKE :" . $parameterName;
                    $parameter[$parameterName] = '%' . $this->escapeLike($query) . '%';
                }
                $like = implode(' OR ', $likeParts);
                $where[] = '(' . $match . ' OR ' . $like . ')';
            } else {
                $where[] = $match;
            }
            $parameter['suchtext'] = $query;
        }

        return [$from, $where, $parameter];
    }

    /** @param array<string, int|string|null> $filter @return 'none'|'fulltext'|'fulltext_like' */
    private function suchstrategie(array $filter): string
    {
        if ($this->suchtext($filter) === null) {
            return 'none';
        }
        [$from, $where, $parameter] = $this->abfrageBausteine($filter, 'fulltext');
        $stmt = $this->connection()->prepare('SELECT COUNT(*) ' . $from . ' WHERE ' . implode(' AND ', $where));
        $this->binden($stmt, $parameter);
        $stmt->execute();
        return (int) $stmt->fetchColumn() < 20 ? 'fulltext_like' : 'fulltext';
    }

    /** @param array<string, int|string|null> $filter */
    private function suchtext(array $filter): ?string
    {
        $query = trim((string) ($filter['q'] ?? ''));
        return $query === '' ? null : $query;
    }

    private function escapeLike(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
    }

    /** @param array<string, int|string|null> $filter */
    private function indexFuer(array $filter): string
    {
        if (($filter['id'] ?? null) !== null) {
            return 'PRIMARY';
        }
        if (($filter['detailtyp_id'] ?? null) !== null) {
            return 'idx_exponat_detailtyp';
        }
        if (($filter['standort_id'] ?? null) !== null) {
            return 'idx_exponat_standort';
        }
        if (($filter['zustand_id'] ?? null) !== null) {
            return 'idx_exponat_zustand';
        }
        if (($filter['erfassungs_status'] ?? null) !== null) {
            return 'idx_exponat_liste';
        }
        if (($filter['zuordnung_id'] ?? null) !== null) {
            return 'idx_exponat_zuordnung';
        }
        return 'idx_exponat_liste';
    }

    /** @param array<string, int|string> $parameter */
    private function binden(PDOStatement $stmt, array $parameter): void
    {
        foreach ($parameter as $name => $wert) {
            $stmt->bindValue(':' . $name, $wert, is_int($wert) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function praesentieren(array $row): array
    {
        $row['inventarnummer'] = $row['objektnummer'];
        $row['titel'] = $row['bezeichnung'] ?: $row['objektnummer'];
        $row['beschreibung'] = $row['besonderheit'];
        $row['objekt_typ'] = $row['detailtyp_code'];
        $row['kategorie_id'] = $row['zuordnung_id'];
        $row['kategorie_name'] = $row['zuordnung_bezeichnung'];
        $row['aktenzahl'] = null;
        $row['epoche'] = null;
        $row['herkunft'] = null;
        $row['herkunft_jahr'] = null;
        $row['herkunft_notiz'] = null;
        $row['standort'] = $row['standort_bezeichnung'];
        $row['raum'] = $row['raum_bezeichnung'];
        $row['raum_detail'] = $row['ablage_bezeichnung'] ?? $row['ablage_fach'];
        $row['zustand'] = $row['zustand_bezeichnung'];
        $row['zustand_notiz'] = null;
        $row['wert'] = null;
        $row['wert_jahr'] = null;
        $row['wert_schaetzer'] = null;
        $row['wert_notiz'] = null;
        $row['wert_versicherung'] = null;
        $row['erstellt_am'] = $row['created_at'];
        $row['aktualisiert_am'] = $row['updated_at'];
        $row['detail'] = null;
        return $row;
    }
}
