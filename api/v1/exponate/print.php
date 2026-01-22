<?php
declare(strict_types=1);

function museum_exponat_print_response(PDO $pdo, int $exponatId): void
{
    $item = museum_fetch_exponat($pdo, $exponatId);
    if (!$item) {
        museum_send_error('not_found', 404);
    }

    $stmt = $pdo->prepare(
        'SELECT id, dateiname, titel, beschreibung, ist_titelbild, sortierung, mime_typ, dateigroesse, hochgeladen_am FROM exponat_media WHERE exponat_id = :exponat_id ORDER BY ist_titelbild DESC, sortierung ASC, hochgeladen_am DESC'
    );
    $stmt->execute(['exponat_id' => $exponatId]);
    $mediaRows = $stmt->fetchAll();

    $basePath = museum_base_path();
    $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $formatBool = static fn ($value) => $value === true ? 'ja' : ($value === false ? 'nein' : '');

    $detail = is_array($item['detail'] ?? null) ? $item['detail'] : null;
    $detailFields = [];
    $objektTyp = (string) ($item['objekt_typ'] ?? '');

    if ($detail) {
        if ($objektTyp === 'uniform') {
            $detailFields = [
                'Art' => $detail['art'] ?? '',
                'Rang' => $detail['rang'] ?? '',
                'Mannschaft' => $formatBool($detail['mannschaft'] ?? null),
                'Modell' => $detail['modell'] ?? '',
                'Anmerkung' => $detail['anmerkung'] ?? '',
            ];
        } elseif ($objektTyp === 'bewaffnung') {
            $detailFields = [
                'Art' => $detail['art'] ?? '',
                'Modell' => $detail['modell'] ?? '',
                'Anmerkung' => $detail['anmerkung'] ?? '',
            ];
        } elseif ($objektTyp === 'ausruestung') {
            $detailFields = [
                'Tasche' => $formatBool($detail['tasche'] ?? null),
                'Beleuchtung' => $formatBool($detail['beleuchtung'] ?? null),
                'Fesselung' => $formatBool($detail['fesselung'] ?? null),
                'Kommunikation' => $formatBool($detail['kommunikation'] ?? null),
                'Schutzausruestung' => $formatBool($detail['schutzausruestung'] ?? null),
                'Sonstiges' => $formatBool($detail['sonstiges'] ?? null),
                'Anmerkung' => $detail['anmerkung'] ?? '',
            ];
        } elseif ($objektTyp === 'fahrzeug') {
            $detailFields = [
                'Modell' => $detail['modell'] ?? '',
                'Anmerkung' => $detail['anmerkung'] ?? '',
            ];
        } elseif ($objektTyp === 'inventar') {
            $detailFields = [
                'Art' => $detail['art'] ?? '',
                'Modell' => $detail['modell'] ?? '',
                'Anmerkung' => $detail['anmerkung'] ?? '',
            ];
        } elseif ($objektTyp === 'abzeichen') {
            $detailFields = [
                'Art' => $detail['art'] ?? '',
                'Material' => $detail['material'] ?? '',
                'Etui' => $formatBool($detail['etui'] ?? null),
                'Urkunde' => $formatBool($detail['urkunde'] ?? null),
                'Anmerkung' => $detail['anmerkung'] ?? '',
            ];
        } elseif ($objektTyp === 'sonstiges') {
            $detailFields = [
                'Beschreibung' => $detail['beschreibung'] ?? '',
            ];
        }
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8" />';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1" />';
    echo '<title>Exponat ' . $escape($item['id'] ?? '') . '</title>';
    echo '<style>
      body { font-family: Arial, sans-serif; color: #111; margin: 24px; }
      h1 { font-size: 20px; margin: 0; }
      h2 { font-size: 14px; margin: 18px 0 6px; }
      .meta { color: #444; font-size: 12px; margin-bottom: 10px; }
      .print-header { display: flex; align-items: center; gap: 10px; margin: 0 0 8px; }
      .print-header img { width: 22px; height: 22px; object-fit: contain; }
      table { width: 100%; border-collapse: collapse; font-size: 12px; }
      th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #ddd; vertical-align: top; }
      .label { width: 220px; color: #555; }
      .media-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
      .media { border: 1px solid #ddd; padding: 6px; }
      .media img { width: 100%; height: 140px; object-fit: cover; display: block; margin-bottom: 6px; }
      .small { font-size: 11px; color: #444; }
      @media print {
        body { margin: 0; }
        .no-print { display: none; }
        tr { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
      }
      @page { margin: 12mm; }
    </style></head><body>';
    echo '<div class="no-print" style="text-align:right; margin-bottom:8px;"><button onclick="window.print()">Drucken</button></div>';
    echo '<div class="print-header"><img src="' . $escape($basePath . '/ui/img/logo.png') . '" alt="Logo" /><h1>Museum-Archiv</h1></div>';
    echo '<h1>' . $escape($item['titel'] ?? '') . '</h1>';
    echo '<div class="meta">ID: ' . $escape($item['id'] ?? '') . ' | Objekt-Typ: ' . $escape($objektTyp) . '</div>';

    echo '<h2>Stammdaten</h2>';
    echo '<table><tbody>';
    $baseFields = [
        'Inventarnummer' => $item['inventarnummer'] ?? '',
        'Kategorie' => $item['kategorie_name'] ?? '',
        'Aktenzahl' => $item['aktenzahl'] ?? '',
        'Epoche' => $item['epoche'] ?? '',
        'Herkunft' => $item['herkunft'] ?? '',
        'Herkunft Jahr' => $item['herkunft_jahr'] ?? '',
        'Herkunft Notiz' => $item['herkunft_notiz'] ?? '',
        'Standort' => $item['standort'] ?? '',
        'Raum' => $item['raum'] ?? '',
        'Raum Detail' => $item['raum_detail'] ?? '',
        'Zustand' => $item['zustand'] ?? '',
        'Zustand Notiz' => $item['zustand_notiz'] ?? '',
        'Wert' => $item['wert'] ?? '',
        'Wert Jahr' => $item['wert_jahr'] ?? '',
        'Wert Schaetzer' => $item['wert_schaetzer'] ?? '',
        'Wert Notiz' => $item['wert_notiz'] ?? '',
        'Wert Versicherung' => $item['wert_versicherung'] ?? '',
        'Beschreibung' => $item['beschreibung'] ?? '',
    ];
    foreach ($baseFields as $label => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        echo '<tr><td class="label">' . $escape($label) . '</td><td>' . $escape($value) . '</td></tr>';
    }
    echo '</tbody></table>';

    if ($detailFields !== []) {
        echo '<h2>Detail (' . $escape($objektTyp) . ')</h2>';
        echo '<table><tbody>';
        foreach ($detailFields as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            echo '<tr><td class="label">' . $escape($label) . '</td><td>' . $escape($value) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    echo '<h2>Medien</h2>';
    if ($mediaRows === []) {
        echo '<div class="small">Keine Medien vorhanden.</div>';
    } else {
        echo '<div class="media-grid">';
        foreach ($mediaRows as $media) {
            $relative = (string) ($media['dateiname'] ?? '');
            $url = '';
            $mediaId = (int) ($media['id'] ?? 0);
            if ($mediaId > 0) {
                $url = museum_media_proxy_url($exponatId, $mediaId);
            }
            $metaParts = [];
            if (!empty($media['titel'])) $metaParts[] = 'Titel: ' . $media['titel'];
            if (!empty($media['beschreibung'])) $metaParts[] = 'Text: ' . $media['beschreibung'];
            if (isset($media['sortierung'])) $metaParts[] = 'Sort: ' . $media['sortierung'];
            if (!empty($media['ist_titelbild'])) $metaParts[] = 'Titelbild';
            echo '<div class="media">';
            if ($url !== '' && str_starts_with((string) ($media['mime_typ'] ?? ''), 'image/')) {
                echo '<img src="' . $escape($url) . '" alt="" />';
            }
            $fileLabel = $relative !== '' ? basename(str_replace('\\', '/', $relative)) : 'Datei';
            echo '<div class="small">' . $escape($fileLabel) . '</div>';
            if ($metaParts !== []) {
                echo '<div class="small">' . $escape(implode(' | ', $metaParts)) . '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }

    echo '</body></html>';
}
