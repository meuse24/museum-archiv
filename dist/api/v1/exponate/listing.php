<?php
declare(strict_types=1);

function museum_exponat_list(PDO $pdo, string $route, ?int $routeExponatId): void
{
    $allowedObjektTyp = museum_allowed_objekt_typ();
    $allowedEpoche = museum_allowed_epoche();
    $allowedZustand = museum_allowed_zustand();

    $idFilter = $route === 'item' ? $routeExponatId : ($_GET['id'] ?? null);
    if ($idFilter !== null && filter_var($idFilter, FILTER_VALIDATE_INT) === false) {
        museum_send_error('validation_error', 400, ['fields' => ['id' => 'invalid']]);
    }
    $idFilter = $idFilter === null ? null : (int) $idFilter;

    // Pagination: Unterstützt sowohl page/pageSize als auch limit/offset
    $pageSize = null;
    $page = null;
    $usePagination = false;

    // Prüfe ob page/pageSize Parameter vorhanden sind
    if (isset($_GET['pageSize']) || isset($_GET['page'])) {
        $usePagination = true;

        $pageSize = $_GET['pageSize'] ?? 20;
        if (filter_var($pageSize, FILTER_VALIDATE_INT) === false) {
            museum_send_error('validation_error', 400, ['fields' => ['pageSize' => 'invalid']]);
        }
        $pageSize = (int) $pageSize;
        if ($pageSize < 1) {
            $pageSize = 1;
        }
        // Höheres Limit für CSV-Exports erlauben
        $maxPageSize = $pageSize > 500 && $pageSize <= 10000 ? 10000 : 500;
        if ($pageSize > $maxPageSize) {
            $pageSize = $maxPageSize;
        }

        $page = $_GET['page'] ?? 1;
        if (filter_var($page, FILTER_VALIDATE_INT) === false) {
            museum_send_error('validation_error', 400, ['fields' => ['page' => 'invalid']]);
        }
        $page = (int) $page;
        if ($page < 1) {
            $page = 1;
        }
    }

    // Fallback auf limit/offset für Abwärtskompatibilität
    $limit = $pageSize ?? ($_GET['limit'] ?? 100);
    if (!$usePagination && filter_var($limit, FILTER_VALIDATE_INT) === false) {
        museum_send_error('validation_error', 400, ['fields' => ['limit' => 'invalid']]);
    }
    $limit = (int) $limit;
    if ($limit < 1) {
        $limit = 1;
    }
    if ($limit > 500) {
        $limit = 500;
    }

    $offset = $usePagination ? ($page - 1) * $pageSize : ($_GET['offset'] ?? 0);
    if (!$usePagination && filter_var($offset, FILTER_VALIDATE_INT) === false) {
        museum_send_error('validation_error', 400, ['fields' => ['offset' => 'invalid']]);
    }
    $offset = (int) $offset;
    if ($offset < 0) {
        $offset = 0;
    }

    $where = [];
    $params = [];

    if ($idFilter !== null) {
        $limit = 1;
        $offset = 0;

        $where[] = 'e.id = :id';
        $params['id'] = $idFilter;
    }

    $objektTypFilter = $_GET['objekt_typ'] ?? null;
    if ($objektTypFilter !== null && $objektTypFilter !== '') {
        $objektTypFilter = (string) $objektTypFilter;
        if (!in_array($objektTypFilter, $allowedObjektTyp, true)) {
            museum_send_error('validation_error', 400, ['fields' => ['objekt_typ' => 'invalid']]);
        }
        $where[] = 'e.objekt_typ = :objekt_typ';
        $params['objekt_typ'] = $objektTypFilter;
    }

    $kategorieIdFilter = $_GET['kategorie_id'] ?? null;
    if ($kategorieIdFilter !== null && $kategorieIdFilter !== '') {
        if (filter_var($kategorieIdFilter, FILTER_VALIDATE_INT) === false) {
            museum_send_error('validation_error', 400, ['fields' => ['kategorie_id' => 'invalid']]);
        }
        $where[] = 'e.kategorie_id = :kategorie_id';
        $params['kategorie_id'] = (int) $kategorieIdFilter;
    }

    $aktenzahlFilter = $_GET['aktenzahl'] ?? null;
    if ($aktenzahlFilter !== null && $aktenzahlFilter !== '') {
        if (filter_var($aktenzahlFilter, FILTER_VALIDATE_INT) === false) {
            museum_send_error('validation_error', 400, ['fields' => ['aktenzahl' => 'invalid']]);
        }
        $where[] = 'e.aktenzahl = :aktenzahl';
        $params['aktenzahl'] = (int) $aktenzahlFilter;
    }

    $epocheFilter = $_GET['epoche'] ?? null;
    if ($epocheFilter !== null && $epocheFilter !== '') {
        $epocheFilter = (string) $epocheFilter;
        if (!in_array($epocheFilter, $allowedEpoche, true)) {
            museum_send_error('validation_error', 400, ['fields' => ['epoche' => 'invalid']]);
        }
        $where[] = 'e.epoche = :epoche';
        $params['epoche'] = $epocheFilter;
    }

    $zustandFilter = $_GET['zustand'] ?? null;
    if ($zustandFilter !== null && $zustandFilter !== '') {
        $zustandFilter = (string) $zustandFilter;
        if (!in_array($zustandFilter, $allowedZustand, true)) {
            museum_send_error('validation_error', 400, ['fields' => ['zustand' => 'invalid']]);
        }
        $where[] = 'e.zustand = :zustand';
        $params['zustand'] = $zustandFilter;
    }

    $query = $_GET['q'] ?? null;
    if ($query !== null) {
        $query = trim((string) $query);
        if ($query !== '') {
            $where[] = '(e.titel LIKE :q_titel OR e.inventarnummer LIKE :q_inventarnummer)';
            $params['q_titel'] = '%' . $query . '%';
            $params['q_inventarnummer'] = '%' . $query . '%';
        }
    }

    $sortBy = $_GET['sort_by'] ?? null;
    $sortDir = $_GET['sort_dir'] ?? null;
    $orderBy = 'e.erstellt_am';
    $orderDir = 'DESC';
    if ($sortBy !== null && $sortBy !== '') {
        $sortBy = (string) $sortBy;
        $allowedSort = [
            'id' => 'e.id',
            'titel' => 'e.titel',
            'objekt_typ' => 'e.objekt_typ',
            'kategorie' => 'k.name',
        ];
        if (!isset($allowedSort[$sortBy])) {
            museum_send_error('validation_error', 400, ['fields' => ['sort_by' => 'invalid']]);
        }
        $orderBy = $allowedSort[$sortBy];
        $sortDir = $sortDir !== null ? strtolower((string) $sortDir) : 'asc';
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            museum_send_error('validation_error', 400, ['fields' => ['sort_dir' => 'invalid']]);
        }
        $orderDir = strtoupper($sortDir);
    }

    // COUNT-Abfrage für Pagination
    $totalItems = 0;
    if ($usePagination) {
        $countSql = 'SELECT COUNT(*) FROM exponat e';
        if ($where !== []) {
            $countSql .= ' WHERE ' . implode(' AND ', $where);
        }

        $countStmt = $pdo->prepare($countSql);
        foreach ($params as $key => $value) {
            $countStmt->bindValue(':' . $key, $value);
        }
        $countStmt->execute();
        $totalItems = (int) $countStmt->fetchColumn();
    }

    $sql = <<<SQL
    SELECT
      e.id,
      e.inventarnummer,
      e.titel,
      e.beschreibung,
      e.objekt_typ,
      e.kategorie_id,
      k.name AS kategorie_name,
      e.aktenzahl,
      e.epoche,
      e.herkunft,
      e.herkunft_jahr,
      e.herkunft_notiz,
      e.standort,
      e.raum,
      e.raum_detail,
      e.zustand,
      e.zustand_notiz,
      e.wert,
      e.wert_jahr,
      e.wert_schaetzer,
      e.wert_notiz,
      e.wert_versicherung,
      e.erstellt_am,
      e.aktualisiert_am
    FROM exponat e
    LEFT JOIN kategorie k ON k.id = e.kategorie_id
    SQL;

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . $orderBy . ' ' . $orderDir;
    if ($orderBy !== 'e.id') {
        $sql .= ', e.id ASC';
    }
    $sql .= ' LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();

    $detailRowsById = [];
    if ($rows !== []) {
        $idsByType = [
            'uniform' => [],
            'bewaffnung' => [],
            'ausruestung' => [],
            'fahrzeug' => [],
            'inventar' => [],
            'abzeichen' => [],
            'sonstiges' => [],
        ];

        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;
            $objektTyp = (string) ($row['objekt_typ'] ?? '');
            if ($id !== null && isset($idsByType[$objektTyp])) {
                $idsByType[$objektTyp][] = $id;
            }
        }

        $fetchDetail = static function (PDO $pdo, string $sql, array $ids, int $chunkSize = 500): array {
            if ($ids === []) {
                return [];
            }

            if ($chunkSize < 1) {
                $chunkSize = 500;
            }

            $byId = [];
            foreach (array_chunk(array_values($ids), $chunkSize) as $chunk) {
                $placeholders = [];
                $params = [];
                foreach ($chunk as $idx => $id) {
                    $key = ':id' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = $id;
                }

                $stmt = $pdo->prepare(str_replace('/*IDS*/', implode(',', $placeholders), $sql));
                foreach ($params as $key => $value) {
                    $stmt->bindValue($key, (int) $value, PDO::PARAM_INT);
                }
                $stmt->execute();

                foreach ($stmt->fetchAll() as $detailRow) {
                    if (isset($detailRow['exponat_id'])) {
                        $byId[(int) $detailRow['exponat_id']] = $detailRow;
                    }
                }
            }

            return $byId;
        };

        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, art, rang, mannschaft, modell, anmerkung FROM exponat_uniform WHERE exponat_id IN (/*IDS*/)',
            $idsByType['uniform']
        );
        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, art, modell, anmerkung FROM exponat_bewaffnung WHERE exponat_id IN (/*IDS*/)',
            $idsByType['bewaffnung']
        );
        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, tasche, beleuchtung, fesselung, kommunikation, schutzausruestung, sonstiges, anmerkung FROM exponat_ausruestung WHERE exponat_id IN (/*IDS*/)',
            $idsByType['ausruestung']
        );
        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, modell, anmerkung FROM exponat_fahrzeug WHERE exponat_id IN (/*IDS*/)',
            $idsByType['fahrzeug']
        );
        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, art, modell, anmerkung FROM exponat_inventar WHERE exponat_id IN (/*IDS*/)',
            $idsByType['inventar']
        );
        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, art, material, etui, urkunde, anmerkung FROM exponat_abzeichen WHERE exponat_id IN (/*IDS*/)',
            $idsByType['abzeichen']
        );
        $detailRowsById += $fetchDetail(
            $pdo,
            'SELECT exponat_id, beschreibung FROM exponat_sonstiges WHERE exponat_id IN (/*IDS*/)',
            $idsByType['sonstiges']
        );
    }

    foreach ($rows as &$row) {
        $id = isset($row['id']) ? (int) $row['id'] : 0;
        $objektTyp = (string) ($row['objekt_typ'] ?? '');
        $row['detail'] = museum_format_exponat_detail($objektTyp, $detailRowsById[$id] ?? null);
    }
    unset($row);

    if ($idFilter !== null) {
        if ($rows === []) {
            museum_send_error('not_found', 404);
        }
        museum_send_json($rows[0]);
    }

    // Bei aktivierter Pagination: Response mit Metadaten
    if ($usePagination) {
        $totalPages = $pageSize > 0 ? (int) ceil($totalItems / $pageSize) : 0;
        museum_send_json([
            'items' => $rows,
            'currentPage' => $page,
            'pageSize' => $pageSize,
            'totalItems' => $totalItems,
            'totalPages' => $totalPages,
        ]);
    }

    // Ohne Pagination: nur die Items zurückgeben (Abwärtskompatibilität)
    museum_send_json($rows);
}
