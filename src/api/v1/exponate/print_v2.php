<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/ExponatAnsichtRepository.php';
require_once __DIR__ . '/../../src/ExponatListeRepository.php';

/**
 * Druckansichten fuer das Datenmodell v2 (D4).
 *
 * Die Blaetter werden serverseitig gerendert, damit der Browser sie ohne
 * Anwendung drucken kann. Alle Werte kommen aufgeloest aus
 * ExponatAnsichtRepository - im Druck steht nie eine ID.
 */
function museum_v2_print_escape(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function museum_v2_print_euro(float $value): string
{
    return number_format($value, 2, ',', '.') . ' EUR';
}

function museum_v2_print_styles(): string
{
    return '<style>
      body { font-family: Arial, sans-serif; color: #111; margin: 24px; }
      h1 { font-size: 20px; margin: 0; }
      h2 { font-size: 14px; margin: 18px 0 6px; }
      .meta { color: #444; font-size: 12px; margin-bottom: 10px; }
      .print-header { display: flex; align-items: center; gap: 10px; margin: 0 0 8px; }
      .print-header img { width: 22px; height: 22px; object-fit: contain; }
      table { width: 100%; border-collapse: collapse; font-size: 12px; }
      th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #ddd; vertical-align: top; }
      .label { width: 220px; color: #555; }
      .small { font-size: 11px; color: #444; }
      .entwurf { display: inline-block; border: 1px solid #b26a00; color: #b26a00; border-radius: 3px;
                 padding: 1px 6px; font-size: 11px; margin-left: 8px; }
      @media print {
        body { margin: 0; }
        .no-print { display: none; }
        tr { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
      }
      @page { margin: 12mm; }
    </style>';
}

function museum_v2_print_kopf(string $titel): void
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8" />';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1" />';
    echo '<title>' . museum_v2_print_escape($titel) . '</title>';
    echo museum_v2_print_styles();
    echo '</head><body>';
    echo '<div class="no-print" style="text-align:right; margin-bottom:8px;"><button onclick="window.print()">Drucken</button></div>';
    echo '<div class="print-header"><img src="' . museum_v2_print_escape(museum_base_path() . '/ui/img/logo.png')
        . '" alt="Logo" /><h1>Polizeimuseum Vorarlberg</h1></div>';
}

/** @param list<array{0: string, 1: mixed}> $zeilen */
function museum_v2_print_tabelle(array $zeilen): void
{
    echo '<table><tbody>';
    foreach ($zeilen as [$label, $wert]) {
        if ($wert === null || $wert === '') {
            continue;
        }
        echo '<tr><td class="label">' . museum_v2_print_escape($label) . '</td><td>'
            . museum_v2_print_escape($wert) . '</td></tr>';
    }
    echo '</tbody></table>';
}

function museum_exponat_print_response_v2(PDO $pdo, int $exponatId): void
{
    $item = (new ExponatAnsichtRepository($pdo))->finden($exponatId);
    if ($item === null) {
        museum_send_error('not_found', 404);
    }

    museum_v2_print_kopf('Exponat ' . $item['objektnummer']);
    echo '<h1>' . museum_v2_print_escape($item['bezeichnung'] ?: $item['objektnummer']) . '</h1>';
    echo '<div class="meta">' . museum_v2_print_escape($item['objektnummer'])
        . ' &middot; ' . museum_v2_print_escape($item['zuordnung'])
        . ' / ' . museum_v2_print_escape($item['detailtyp']);
    if ($item['erfassungs_status'] !== 'abgeschlossen') {
        echo '<span class="entwurf">Entwurf</span>';
    }
    echo '</div>';

    $standort = implode(' / ', array_filter([$item['standort'], $item['raum'], $item['ablage'], $item['ablage_fach']]));
    echo '<h2>Grunddaten</h2>';
    museum_v2_print_tabelle([
        ['Objektnummer', $item['objektnummer']],
        ['Bezeichnung', $item['bezeichnung']],
        ['Gruppe', $item['zuordnung']],
        ['Detailtyp', $item['detailtyp']],
        ['Modell', $item['modell']],
        ['Standort', $standort],
        ['Verfügbarkeit', $item['verfuegbarkeit']],
        ['Herkunft', $item['herkunftsart']],
        ['Vorbesitzer/Geber', $item['herkunft_name']],
        ['Herkunftsjahr', $item['herkunft_jahr']],
        ['Herkunftsakte', $item['herkunft_akte']],
        ['Zustand', $item['zustand']],
        ['Versichert', $item['ist_versichert'] === null ? null : ($item['ist_versichert'] ? 'ja' : 'nein')],
        ['Beschreibung (Text Besucherseite)', $item['besonderheit']],
        ['Anmerkung', $item['anmerkung']],
    ]);

    if ($item['detailfelder'] !== []) {
        echo '<h2>Detaildaten (' . museum_v2_print_escape($item['detailtyp']) . ')</h2>';
        museum_v2_print_tabelle(array_map(
            static fn (array $feld): array => [$feld['label'], $feld['wert']],
            $item['detailfelder']
        ));
    }

    if ($item['mehrfachfelder'] !== []) {
        echo '<h2>Zuordnungen</h2>';
        museum_v2_print_tabelle(array_map(
            static fn (array $feld): array => [$feld['label'], implode(', ', $feld['werte'])],
            $item['mehrfachfelder']
        ));
    }

    echo '<h2>Bewertung</h2>';
    if ($item['wert'] === null) {
        echo '<div class="small">Keine Bewertung erfasst.</div>';
    } else {
        museum_v2_print_tabelle([
            ['Aktueller Schätzwert', museum_v2_print_euro((float) $item['wert']['betrag_eur'])],
            ['Bewertungsjahr', $item['wert']['bewertungsjahr']],
            ['Schätzer', $item['wert']['schaetzer']],
            ['Anmerkung zur Bewertung', $item['wert']['anmerkung']],
        ]);
    }

    echo '<h2>Beilagen</h2>';
    if ($item['beilagen'] === []) {
        echo '<div class="small">Keine Beilagen vorhanden.</div>';
    } else {
        echo '<table><thead><tr><th>Beschriftung</th><th>Datei</th><th>Urheber</th><th>Aufnahme</th><th>Titelbild</th></tr></thead><tbody>';
        foreach ($item['beilagen'] as $beilage) {
            echo '<tr>'
                . '<td>' . museum_v2_print_escape($beilage['beschriftung'] ?? '') . '</td>'
                . '<td>' . museum_v2_print_escape($beilage['originalname'] ?? '') . '</td>'
                . '<td>' . museum_v2_print_escape($beilage['urheber'] ?? '') . '</td>'
                . '<td>' . museum_v2_print_escape($beilage['aufnahmedatum'] ?? '') . '</td>'
                . '<td>' . ($beilage['ist_titelbild'] ? 'ja' : '') . '</td>'
                . '</tr>';
        }
        echo '</tbody></table>';
    }

    echo '<div class="small" style="margin-top:16px;">Erfasst von '
        . museum_v2_print_escape($item['erfasst_von'] ?? 'unbekannt') . ' am '
        . museum_v2_print_escape($item['created_at']) . ', zuletzt geändert von '
        . museum_v2_print_escape($item['geaendert_von'] ?? 'unbekannt') . ' am '
        . museum_v2_print_escape($item['updated_at']) . '.</div>';
    echo '</body></html>';
    exit;
}

/**
 * Filter der Listenansicht (D1) fuer Druck und Export uebernehmen, damit
 * gedruckt wird, was auf dem Bildschirm steht.
 *
 * @return array<string, int|string|null>
 */
function museum_v2_print_filter(): array
{
    $filter = [];
    foreach (['zuordnung_id', 'detailtyp_id', 'standort_id', 'raum_id', 'ablage_id', 'epoche_id', 'zustand_id'] as $feld) {
        $filter[$feld] = museum_v2_list_optional_id($feld);
    }
    $status = trim((string) ($_GET['erfassungs_status'] ?? ''));
    if ($status !== '' && !in_array($status, ['entwurf', 'abgeschlossen'], true)) {
        museum_send_error('validation_error', 400, ['fields' => ['erfassungs_status' => 'invalid']]);
    }
    $filter['erfassungs_status'] = $status === '' ? null : $status;
    $query = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($query) > 200) {
        museum_send_error('validation_error', 400, ['fields' => ['q' => 'too_long']]);
    }
    $filter['q'] = $query === '' ? null : $query;
    return $filter;
}

/**
 * Eine Seite der gefilterten Liste.
 *
 * @return array{items: list<array<string, mixed>>, totalItems: int}
 */
function museum_v2_print_seite(PDO $pdo, int $limit, int $offset): array
{
    $repository = new ExponatListeRepository($pdo);
    $result = $repository->suchen(museum_v2_print_filter(), $limit, $offset, 'objektnummer', 'asc');
    return ['items' => $result['items'], 'totalItems' => $result['totalItems']];
}

function museum_exponat_print_list_response_v2(PDO $pdo): void
{
    $limit = museum_v2_list_positive_int('limit', 500, 1, 5000);
    $offset = museum_v2_list_positive_int('offset', 0, 0, PHP_INT_MAX);
    $seite = museum_v2_print_seite($pdo, $limit, $offset);
    $items = $seite['items'];

    museum_v2_print_kopf('Exponatliste');
    echo '<h1>Exponatliste</h1>';
    echo '<div class="meta">' . count($items) . ' von ' . $seite['totalItems']
        . ' Exponaten &middot; Stand ' . date('d.m.Y H:i') . '</div>';
    // Eine gekappte Liste muss das sagen - sonst haelt der Leser sie fuer
    // vollstaendig.
    if (count($items) < $seite['totalItems']) {
        echo '<div class="meta"><strong>Gekürzt:</strong> Es gibt ' . $seite['totalItems']
            . ' Treffer. Für den vollständigen Bestand den CSV-Export verwenden'
            . ' oder <code>limit</code>/<code>offset</code> setzen.</div>';
    }
    echo '<table><thead><tr>'
        . '<th>Objektnummer</th><th>Bezeichnung</th><th>Gruppe</th><th>Detailtyp</th>'
        . '<th>Standort</th><th>Verfügbarkeit</th><th>Herkunft</th><th>Zustand</th>'
        . '<th>Vers.</th><th>Status</th>'
        . '</tr></thead><tbody>';
    foreach ($items as $item) {
        $standort = implode(' / ', array_filter([
            $item['standort_bezeichnung'], $item['raum_bezeichnung'],
            $item['ablage_bezeichnung'] ?? $item['ablage_fach'],
        ]));
        $herkunft = implode(', ', array_filter([
            $item['herkunftsart_bezeichnung'], $item['herkunft_name'], $item['herkunft_jahr'],
        ]));
        echo '<tr>'
            . '<td>' . museum_v2_print_escape($item['objektnummer']) . '</td>'
            . '<td>' . museum_v2_print_escape($item['bezeichnung']) . '</td>'
            . '<td>' . museum_v2_print_escape($item['zuordnung_bezeichnung']) . '</td>'
            . '<td>' . museum_v2_print_escape($item['detailtyp_bezeichnung']) . '</td>'
            . '<td>' . museum_v2_print_escape($standort) . '</td>'
            . '<td>' . museum_v2_print_escape($item['verfuegbarkeit_bezeichnung']) . '</td>'
            . '<td>' . museum_v2_print_escape($herkunft) . '</td>'
            . '<td>' . museum_v2_print_escape($item['zustand_bezeichnung']) . '</td>'
            . '<td>' . ($item['ist_versichert'] === null ? '' : ((int) $item['ist_versichert'] === 1 ? 'ja' : 'nein')) . '</td>'
            . '<td>' . museum_v2_print_escape($item['erfassungs_status']) . '</td>'
            . '</tr>';
    }
    echo '</tbody></table>';
    echo '<div class="small" style="margin-top:12px;">Modell, Beschreibung (Text Besucherseite), Anmerkung, Fach und die Detaildaten'
        . ' stehen auf dem Einzelblatt je Exponat und vollständig im CSV-Export.</div>';
    echo '</body></html>';
    exit;
}

/**
 * Entschaerft Werte, die eine Tabellenkalkulation als Formel liest.
 *
 * Excel und LibreOffice werten eine Zelle aus, die mit =, +, - oder @
 * beginnt. Bezeichnung und Anmerkung sind benutzerkontrollierter Text; ohne
 * dieses Praefix waere der Export ein Einfallstor (CSV Injection).
 */
function museum_v2_csv_zelle(mixed $wert): string
{
    if ($wert === null) {
        return '';
    }
    if (is_bool($wert)) {
        return $wert ? 'ja' : 'nein';
    }
    $text = (string) $wert;
    if ($text !== '' && str_contains("=+-@\t\r", $text[0])) {
        return "'" . $text;
    }
    return $text;
}

/**
 * CSV-Export derselben Auswahl. Semikolon und BOM, weil die Datei in Excel
 * geoeffnet wird und nicht in einem Texteditor.
 *
 * Der Export liest seitenweise bis zum Ende: ein Bestandsexport, der still
 * bei einer festen Obergrenze abbricht, ist schlimmer als gar keiner.
 */
function museum_exponat_export_response_v2(PDO $pdo): void
{
    // Filter fruehzeitig validieren, solange noch Header gesendet werden koennen.
    $erste = museum_v2_print_seite($pdo, 500, 0);

    museum_apply_security_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="exponate-' . date('Ymd-His') . '.csv"');

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Objektnummer', 'Bezeichnung', 'Gruppe', 'Detailtyp', 'Modell',
        'Standort', 'Raum', 'Ablage', 'Fach', 'Verfuegbarkeit',
        'Herkunftsart', 'Herkunft Name', 'Herkunft Jahr', 'Herkunft Akte',
        'Zustand', 'Versichert', 'Status',
        'Beschreibung (Text Besucherseite)', 'Anmerkung', 'Erfasst am', 'Geaendert am',
    ], ';', '"', '');

    $offset = 0;
    $seite = $erste;
    do {
        foreach ($seite['items'] as $item) {
            fputcsv($out, array_map('museum_v2_csv_zelle', [
                $item['objektnummer'], $item['bezeichnung'], $item['zuordnung_bezeichnung'],
                $item['detailtyp_bezeichnung'], $item['modell'],
                $item['standort_bezeichnung'], $item['raum_bezeichnung'], $item['ablage_bezeichnung'],
                $item['ablage_fach'], $item['verfuegbarkeit_bezeichnung'],
                $item['herkunftsart_bezeichnung'], $item['herkunft_name'], $item['herkunft_jahr'],
                $item['herkunft_akte'],
                $item['zustand_bezeichnung'],
                $item['ist_versichert'] === null ? null : ((int) $item['ist_versichert'] === 1 ? 'ja' : 'nein'),
                $item['erfassungs_status'],
                $item['besonderheit'], $item['anmerkung'], $item['created_at'], $item['updated_at'],
            ]), ';', '"', '');
        }
        $gelesen = count($seite['items']);
        $offset += $gelesen;
        if ($gelesen < 500 || $offset >= $seite['totalItems']) {
            break;
        }
        $seite = museum_v2_print_seite($pdo, 500, $offset);
    } while ($seite['items'] !== []);

    fclose($out);
    exit;
}
