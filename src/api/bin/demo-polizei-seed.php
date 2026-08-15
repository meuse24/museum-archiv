<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/ExponatService.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

const POLIZEI_SEED_MARKER = '[DEMO-SEED-POLIZEI-100-v1]';

/** @return array<string, int> */
function seedCodes(PDO $pdo, string $table): array
{
    if (!preg_match('/^katalog_[a-z_]+$/', $table)) {
        throw new InvalidArgumentException('Ungueltige Katalogtabelle');
    }
    $result = [];
    foreach ($pdo->query("SELECT id, code FROM $table WHERE aktiv = 1 ORDER BY sortierung, id") as $row) {
        $result[(string) $row['code']] = (int) $row['id'];
    }
    return $result;
}

/**
 * @param array<string, array<string, int>> $catalogs
 * @param array<string, mixed> $meta
 * @return array<string, mixed>
 */
function seedDetail(string $code, int $index, string $name, array $catalogs, array $meta): array
{
    if ($code === 'dt_abzeichen') {
        return [
            'abzeichenart_id' => $catalogs['abzeichenart'][$meta['abzeichenart']],
            'material_id' => $catalogs['abzeichenmaterial']['am_metall'],
            'hat_etui' => $index % 2,
            'hat_urkunde' => ($index + 1) % 2,
        ];
    }
    if (in_array($code, ['dt_uniform', 'dt_kopfbedeckung', 'dt_uniformzubehoer'], true)) {
        return ['uniformart_id' => $catalogs['uniformart'][$meta['uniformart']]];
    }
    if ($code === 'dt_dienstgradabzeichen') {
        return [
            'traeger_id' => $catalogs['abzeichentraeger'][$meta['traeger']],
            'ist_paar' => 1,
            'seite' => null,
        ];
    }
    if ($code === 'dt_ausruestung') {
        return ['taschenart_id' => null];
    }
    if ($code === 'dt_bewaffnung') {
        return ['waffenart_id' => $catalogs['waffenart'][$meta['waffenart']]];
    }
    if ($code === 'dt_inventar') {
        return ['inventarart_id' => $catalogs['inventarart'][$meta['inventarart']]];
    }
    if ($code === 'dt_buch') {
        return ['werktitel' => $name, 'autor' => 'Amtlich unbekannt',
            'erscheinungsjahr' => 1950 + ($index % 76), 'auflage' => 'Demoauflage ' . ($index + 1)];
    }
    if ($code === 'dt_zeitung') {
        return ['werktitel' => $name, 'autor' => 'Redaktion Blaulicht',
            'erscheinungsjahr' => 1950 + ($index % 76),
            'ausgabe_nr_monat' => 'Sondernummer ' . ($index + 1), 'ist_gebunden' => $index % 2];
    }
    if ($code === 'dt_chronik') {
        return ['dienststelle_id' => $catalogs['dienststelle'][$meta['dienststelle']],
            'band' => 'Band ' . (($index % 12) + 1),
            'enthaltene_beilagen' => 'Eine erfundene Lagekarte und drei Kaffeeflecken', 'ist_original' => 0];
    }
    if ($code === 'dt_akte') {
        return ['aktennummer' => 'DEMO-LACH-' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)];
    }
    if ($code === 'dt_foto' || $code === 'dt_karte') {
        return ['ist_farbe' => $index % 2];
    }
    if ($code === 'dt_datentraeger') {
        return ['datentraegerart_id' => $catalogs['datentraegerart'][$meta['datentraegerart']]];
    }
    return [];
}

$apply = in_array('--apply', $argv, true);
$replace = in_array('--replace', $argv, true);
if ($apply && $replace) {
    fwrite(STDERR, '{"status":"error","error":"choose_apply_or_replace"}' . PHP_EOL);
    exit(1);
}
$pdo = museum_pdo();
$hasLock = (int) $pdo->query("SELECT GET_LOCK('museum_demo_polizei_seed', 10)")->fetchColumn() === 1;
if (!$hasLock) {
    fwrite(STDERR, '{"status":"error","error":"seed_lock_timeout"}' . PHP_EOL);
    exit(1);
}

try {
    $objects = [
        ['Signalpfeife', 'dt_ausruestung', 'Triller 110', ['ausruestungsarten' => ['ar_sonderverwendung']]],
        ['Dienstmütze', 'dt_kopfbedeckung', 'Modell Paragraph', ['uniformart' => 'kb_muetze']],
        ['Handschellen', 'dt_ausruestung', 'Klick & Klack', ['ausruestungsarten' => ['ar_fesselung']]],
        ['Verkehrskelle', 'dt_ausruestung', 'Halt-o-mat', ['ausruestungsarten' => ['ar_verkehrsdienst']]],
        ['Radarpistolen-Attrappe', 'dt_ausruestung', 'Tempo-Täuscher 80', ['ausruestungsarten' => ['ar_verkehrsdienst', 'ar_sonderverwendung']]],
        ['Streifenwagen-Modellauto', 'dt_fahrzeug', 'Blechblitz 1:43', []],
        ['Polizeihund-Trainingspokal', 'dt_sonstiges', 'Wuff-Pokal', []],
        ['Formularblock', 'dt_papier_sonstiges', 'Antrag auf weniger Anträge', []],
        ['Funkgerät', 'dt_ausruestung', 'Rauschmeister 2000', ['ausruestungsarten' => ['ar_kommunikation']]],
        ['Taschenlampe', 'dt_ausruestung', 'Erleuchtung Standard', ['ausruestungsarten' => ['ar_beleuchtung']]],
        ['Schreibmaschine', 'dt_inventar', 'Tatort-Tippomat', ['inventarart' => 'iv_einrichtung']],
        ['Dienststempel', 'dt_inventar', 'Genehmigt-ish', ['inventarart' => 'iv_einrichtung']],
        ['Gummiente in Uniform', 'dt_sonstiges', 'Kommissar Quietsch', []],
        ['Kaffeetasse der Nachtschicht', 'dt_inventar', 'Wachbleiber XL', ['inventarart' => 'iv_einrichtung']],
        ['Dienstabzeichen', 'dt_abzeichen', 'Glanzstück 08/15', ['abzeichenart' => 'ab_funktionsabzeichen']],
        ['Aktenordner', 'dt_akte', 'Vorgang streng gemütlich', []],
        ['Einsatzfoto', 'dt_foto', 'Blitzlichtprotokoll', ['darstellung' => 'da_einsatz']],
        ['Stadtplan', 'dt_karte', 'Einbahnstraßen-Labyrinth', []],
        ['Polizeikalender', 'dt_zeitung', 'Zwölf Monate Blaulicht', []],
        ['VHS-Kassette', 'dt_datentraeger', 'Zurückspulen vor Dienstende', ['datentraegerart' => 'dtr_video']],
        ['Dienststellenchronik', 'dt_chronik', 'Die lange Nacht der Ablage', ['dienststelle' => 'ds_gp']],
        ['Dienstvorschrift', 'dt_buch', 'Richtiges Stehen im Regen', []],
        ['Uniformjacke', 'dt_uniform', 'Schnitt Strammbequem', ['uniformart' => 'ua_waffenrock']],
        ['Schulterklappe', 'dt_dienstgradabzeichen', 'Rangordnung mit Klett', ['traeger' => 'tr_zubehoer']],
        ['Übungs-Holzschwert', 'dt_bewaffnung', 'Deeskalibur', ['waffenart' => 'wa_saebel']],
    ];
    $situations = [
        ['mit unerwartetem Eigenleben', 'bewegte sich laut Übergabeprotokoll nur dann, wenn niemand hinsah'],
        ['aus der legendären Nachtschicht', 'soll eine komplette Nachtschicht und sieben Tassen Kaffee überstanden haben'],
        ['mit eingebauter Amtspause', 'funktionierte zuverlässig, außer zwischen sehr dringenden und noch dringenderen Fällen'],
        ['aus dem Büro für besondere Zufälle', 'wurde genau dort gefunden, wo bereits dreimal erfolglos gesucht worden war'],
    ];
    $origins = ['Fundbüro Hintertupfing', 'Polizeimusikkapelle', 'Archiv der langen Wege', 'Anonyme Keksdose'];

    $detailTypes = seedCodes($pdo, 'katalog_detailtyp');
    $states = array_values(seedCodes($pdo, 'katalog_zustand'));
    $originsTypes = array_values(seedCodes($pdo, 'katalog_herkunftsart'));
    $availability = seedCodes($pdo, 'katalog_verfuegbarkeit');
    $epochs = array_values(seedCodes($pdo, 'katalog_epoche'));
    $catalogs = [
        'abzeichenart' => seedCodes($pdo, 'katalog_abzeichenart'),
        'abzeichenmaterial' => seedCodes($pdo, 'katalog_abzeichenmaterial'),
        'uniformart' => seedCodes($pdo, 'katalog_uniformart'),
        'abzeichentraeger' => seedCodes($pdo, 'katalog_abzeichentraeger'),
        'ausruestungsart' => seedCodes($pdo, 'katalog_ausruestungsart'),
        'waffenart' => seedCodes($pdo, 'katalog_waffenart'),
        'inventarart' => seedCodes($pdo, 'katalog_inventarart'),
        'dienststelle' => seedCodes($pdo, 'katalog_dienststelle'),
        'datentraegerart' => seedCodes($pdo, 'katalog_datentraegerart'),
        'darstellung' => seedCodes($pdo, 'katalog_darstellung'),
        'verwendungsgruppe' => seedCodes($pdo, 'katalog_verwendungsgruppe'),
        'dienstgrad' => seedCodes($pdo, 'katalog_dienstgrad'),
        'schaetzer' => seedCodes($pdo, 'katalog_schaetzer'),
    ];
    $locations = $pdo->query(
        'SELECT s.id AS standort_id, r.id AS raum_id, a.id AS ablage_id '
        . 'FROM katalog_standort s '
        . 'JOIN katalog_raum r ON r.standort_id = s.id AND r.aktiv = 1 '
        . 'JOIN katalog_ablage a ON a.raum_id = r.id AND a.aktiv = 1 '
        . 'WHERE s.aktiv = 1 ORDER BY s.sortierung, r.sortierung, a.sortierung'
    )->fetchAll();
    $adminId = (int) $pdo->query(
        "SELECT id FROM benutzer WHERE rolle='admin' AND aktiv=1 AND deleted_at IS NULL ORDER BY id LIMIT 1"
    )->fetchColumn();
    if ($adminId < 1 || $states === [] || $originsTypes === [] || $epochs === [] || $locations === []
        || !isset($availability['vf_bestand'])) {
        throw new RuntimeException('seed_catalog_or_admin_missing');
    }
    foreach ($objects as $object) {
        if (!isset($detailTypes[$object[1]])) {
            throw new RuntimeException('seed_detail_type_missing_' . $object[1]);
        }
    }

    $active = (int) $pdo->query('SELECT COUNT(*) FROM exponat WHERE deleted_at IS NULL')->fetchColumn();
    $marker = $pdo->quote('%' . POLIZEI_SEED_MARKER . '%');
    $existing = (int) $pdo->query("SELECT COUNT(*) FROM exponat WHERE anmerkung LIKE $marker")->fetchColumn();
    $existingActive = (int) $pdo->query(
        "SELECT COUNT(*) FROM exponat WHERE deleted_at IS NULL AND anmerkung LIKE $marker"
    )->fetchColumn();
    $summary = [
        'status' => 'ok', 'mode' => $replace ? 'replace' : ($apply ? 'apply' : 'plan'), 'planned' => 100,
        'active_before' => $active, 'existing_seed_rows' => $existing,
        'existing_active_seed_rows' => $existingActive, 'admin_id' => $adminId,
    ];
    if (!$apply && !$replace) {
        echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);
    }
    if ($apply && $active !== 0) {
        throw new RuntimeException('seed_requires_empty_active_collection');
    }
    if ($apply && $existing !== 0) {
        throw new RuntimeException('seed_already_exists');
    }
    if ($replace && ($active !== 100 || $existing !== 100 || $existingActive !== 100)) {
        throw new RuntimeException('seed_replace_requires_exact_active_seed');
    }

    $pdo->beginTransaction();
    try {
        $service = new ExponatService($pdo);
        $created = [];
        $distribution = [];
        $index = 0;
        $existingRows = $replace
            ? $pdo->query(
                "SELECT id, version FROM exponat WHERE deleted_at IS NULL AND anmerkung LIKE $marker ORDER BY id"
            )->fetchAll()
            : [];
        if ($replace) {
            $seedIdsBeforeReplace = implode(',', array_map(
                static fn (array $row): int => (int) $row['id'],
                $existingRows
            ));
            if ($seedIdsBeforeReplace === '') {
                throw new RuntimeException('seed_replace_row_missing');
            }
            $pdo->exec("DELETE FROM exponat_wert_historie WHERE exponat_id IN ($seedIdsBeforeReplace)");
        }
        foreach ($objects as [$objectName, $detailCode, $model, $meta]) {
            foreach ($situations as [$suffix, $story]) {
                $name = $objectName . ' ' . $suffix;
                $location = $locations[$index % count($locations)];
                $estimatedValue = round(75 + (($index * 137) % 4925) + (($index % 4) * 0.25), 2);
                $equipmentIds = array_map(
                    static fn (string $code): int => $catalogs['ausruestungsart'][$code],
                    $meta['ausruestungsarten'] ?? []
                );
                $usesRank = in_array($detailCode, ['dt_uniform', 'dt_kopfbedeckung', 'dt_dienstgradabzeichen'], true);
                $payload = [
                    'detailtyp_id' => $detailTypes[$detailCode],
                    'bezeichnung' => $name,
                    'standort_id' => (int) $location['standort_id'],
                    'raum_id' => (int) $location['raum_id'],
                    'ablage_id' => (int) $location['ablage_id'],
                    'ablage_fach' => 'Demo-Fach ' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'verfuegbarkeit_id' => $availability['vf_bestand'],
                    'herkunftsart_id' => $originsTypes[$index % count($originsTypes)],
                    'herkunft_name' => $origins[$index % count($origins)],
                    'herkunft_jahr' => 1950 + ($index % 76),
                    'zustand_id' => $states[$index % count($states)],
                    'ist_versichert' => $estimatedValue >= 1000,
                    'modell' => $model . ' Nr. ' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'besonderheit' => 'Dieses Polizeiexponat ' . $story . '.',
                    'anmerkung' => POLIZEI_SEED_MARKER
                        . ' Frei erfundener Demo-Datensatz ohne historischen Wahrheitsanspruch.',
                    'erfassungs_status' => 'entwurf',
                    'epoche_ids' => [$epochs[$index % count($epochs)]],
                    'verwendungsgruppe_ids' => $usesRank
                        ? [$catalogs['verwendungsgruppe']['vg_mannschaft']]
                        : [],
                    'dienstgrad_ids' => $usesRank ? [$catalogs['dienstgrad']['dg_insp']] : [],
                    'ausruestungsart_ids' => $equipmentIds,
                    'darstellung_ids' => $detailCode === 'dt_foto'
                        ? [$catalogs['darstellung'][$meta['darstellung']]]
                        : [],
                    'detail' => seedDetail($detailCode, $index, $name, $catalogs, $meta),
                    'wert' => [
                        'betrag_eur' => $estimatedValue,
                        'bewertungsjahr' => 2022 + ($index % 5),
                        'schaetzer_id' => $catalogs['schaetzer'][$index % 2 === 0 ? 'sch_beyrer' : 'sch_mesmer'],
                        'anmerkung' => POLIZEI_SEED_MARKER . ' Fiktive Bewertung für Demo und Versicherungsreport.',
                    ],
                ];
                if ($replace) {
                    $current = $existingRows[$index] ?? null;
                    if (!is_array($current)) {
                        throw new RuntimeException('seed_replace_row_missing');
                    }
                    $payload['version'] = (int) $current['version'];
                    $row = $service->aktualisieren($adminId, (int) $current['id'], $payload);
                    if (!is_array($row)) {
                        throw new RuntimeException('seed_replace_update_failed');
                    }
                } else {
                    $row = $service->anlegen($adminId, $payload);
                }
                $created[] = ['id' => (int) $row['id'], 'objektnummer' => (string) $row['objektnummer']];
                $distribution[$detailCode] = ($distribution[$detailCode] ?? 0) + 1;
                $index++;
            }
        }
        if (count($created) !== 100) {
            throw new RuntimeException('seed_count_mismatch');
        }
        $seedIds = implode(',', array_map(static fn (array $row): int => $row['id'], $created));
        $pdo->exec("UPDATE exponat SET erfassungs_status = 'abgeschlossen' WHERE id IN ($seedIds)");
        $missingRequired = (int) $pdo->query(
            "SELECT COUNT(*) FROM v_exponat_unvollstaendig WHERE id IN ($seedIds) AND fehlende_felder <> ''"
        )->fetchColumn();
        $pdo->exec("UPDATE exponat SET erfassungs_status = 'entwurf' WHERE id IN ($seedIds)");
        if ($missingRequired !== 0) {
            throw new RuntimeException('seed_required_fields_missing_' . $missingRequired);
        }
        $valuationCount = (int) $pdo->query(
            "SELECT COUNT(*) FROM exponat_wert_historie WHERE exponat_id IN ($seedIds)"
        )->fetchColumn();
        if ($valuationCount !== 100) {
            throw new RuntimeException('seed_valuation_count_mismatch_' . $valuationCount);
        }
        $insurance = $pdo->query(
            "SELECT SUM(e.ist_versichert = 1) AS versichert, "
            . "ROUND(SUM(w.betrag_eur), 2) AS summe_eur, "
            . "ROUND(SUM(IF(e.ist_versichert = 1, w.betrag_eur, 0)), 2) AS versichert_eur "
            . "FROM exponat e JOIN v_exponat_aktueller_wert w ON w.exponat_id = e.id "
            . "WHERE e.id IN ($seedIds)"
        )->fetch();
        if (!is_array($insurance)) {
            throw new RuntimeException('seed_insurance_summary_missing');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    echo json_encode($summary + [
        ($replace ? 'updated' : 'created') => count($created),
        'required_fields_verified' => count($created), 'saved_status' => 'entwurf', 'first' => $created[0],
        'last' => $created[count($created) - 1], 'detailtypen' => $distribution,
        'bewertungen' => 100,
        'versichert' => (int) $insurance['versichert'],
        'summe_eur' => (float) $insurance['summe_eur'],
        'versichert_eur' => (float) $insurance['versichert_eur'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, json_encode(
        ['status' => 'error', 'error' => $e->getMessage()],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . PHP_EOL);
    exit(1);
} finally {
    $pdo->query("SELECT RELEASE_LOCK('museum_demo_polizei_seed')");
}
