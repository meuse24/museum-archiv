<?php
declare(strict_types=1);

function museum_exponat_print_list_response(PDO $pdo): void
{
    $basePath = museum_base_path();
    $allowedObjektTyp = museum_allowed_objekt_typ();
    $allowedEpoche = museum_allowed_epoche();
    $allowedZustand = museum_allowed_zustand();

    $limit = $_GET['limit'] ?? 100;
    if (filter_var($limit, FILTER_VALIDATE_INT) === false) {
        museum_send_error('validation_error', 400, ['fields' => ['limit' => 'invalid']]);
    }
    $limit = (int) $limit;
    if ($limit < 1) {
        $limit = 1;
    }
    if ($limit > 500) {
        $limit = 500;
    }

    $offset = $_GET['offset'] ?? 0;
    if (filter_var($offset, FILTER_VALIDATE_INT) === false) {
        museum_send_error('validation_error', 400, ['fields' => ['offset' => 'invalid']]);
    }
    $offset = (int) $offset;
    if ($offset < 0) {
        $offset = 0;
    }

    $where = [];
    $params = [];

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

    $sql = <<<SQL
SELECT
  e.id,
  e.inventarnummer,
  e.titel,
  e.objekt_typ,
  e.kategorie_id,
  k.name AS kategorie_name,
  e.aktenzahl,
  e.epoche,
  e.standort,
  e.raum
FROM exponat e
LEFT JOIN kategorie k ON k.id = e.kategorie_id
SQL;

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY e.objekt_typ ASC, e.id ASC';
    $sql .= ' LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $filters = [];
    foreach (['q', 'objekt_typ', 'kategorie_id', 'aktenzahl', 'epoche', 'zustand', 'limit', 'offset'] as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $filters[] = $key . '=' . (string) $_GET[$key];
        }
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8" />';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1" />';
    echo '<title>Exponate - Druckliste</title>';
    echo '<style>
      body { font-family: Arial, sans-serif; color: #111; margin: 18px; }
      h1 { font-size: 16px; margin: 0; }
      .meta { color: #444; font-size: 11px; margin-bottom: 8px; }
      .print-header { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; }
      .print-header img { width: 18px; height: 18px; object-fit: contain; }
      table { width: 100%; border-collapse: collapse; font-size: 11px; table-layout: fixed; }
      th, td { text-align: left; padding: 4px 6px; border-bottom: 1px solid #ddd; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
      th { background: #f5f5f5; }
      .mono { font-family: "Courier New", monospace; }
      .nowrap { white-space: nowrap; }
      @media print {
        .no-print { display: none; }
        tr { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
      }
      @page { margin: 10mm; }
    </style></head><body>';
    echo '<div class="no-print" style="text-align:right; margin-bottom:6px;"><button onclick="window.print()">Drucken</button></div>';
    echo '<div class="print-header"><img src="' . $escape($basePath . '/ui/img/logo.png') . '" alt="Logo" /><h1>Museum-Archiv</h1></div>';
    echo '<h1>Exponate - Suchergebnis</h1>';
    echo '<div class="meta">Treffer: ' . count($rows) . ($filters ? ' | ' . $escape(implode(' | ', $filters)) : '') . '</div>';
    echo '<table><thead><tr>';
    echo '<th style="width: 46px;">ID</th>';
    echo '<th>Titel</th>';
    echo '<th style="width: 90px;">Typ</th>';
    echo '<th style="width: 140px;">Kategorie</th>';
    echo '<th style="width: 90px;">Aktenzahl</th>';
    echo '<th style="width: 90px;">Epoche</th>';
    echo '<th style="width: 120px;">Standort</th>';
    echo '<th style="width: 100px;">Raum</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        echo '<td class="mono nowrap">' . $escape($row['id'] ?? '') . '</td>';
        echo '<td>' . $escape($row['titel'] ?? '') . '</td>';
        echo '<td>' . $escape($row['objekt_typ'] ?? '') . '</td>';
        echo '<td>' . $escape($row['kategorie_name'] ?? '') . '</td>';
        echo '<td class="nowrap">' . $escape($row['aktenzahl'] ?? '') . '</td>';
        echo '<td class="nowrap">' . $escape($row['epoche'] ?? '') . '</td>';
        echo '<td>' . $escape($row['standort'] ?? '') . '</td>';
        echo '<td>' . $escape($row['raum'] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></body></html>';
}
