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

/** @return array<string, mixed> */
function seedDetail(string $code, int $index, string $name): array
{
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
        return ['band' => 'Band ' . (($index % 12) + 1),
            'enthaltene_beilagen' => 'Eine erfundene Lagekarte und drei Kaffeeflecken', 'ist_original' => 0];
    }
    if ($code === 'dt_akte') {
        return ['aktennummer' => 'DEMO-LACH-' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)];
    }
    if ($code === 'dt_foto' || $code === 'dt_karte') {
        return ['ist_farbe' => $index % 2];
    }
    return [];
}

$apply = in_array('--apply', $argv, true);
$pdo = museum_pdo();
$hasLock = (int) $pdo->query("SELECT GET_LOCK('museum_demo_polizei_seed', 10)")->fetchColumn() === 1;
if (!$hasLock) {
    fwrite(STDERR, '{"status":"error","error":"seed_lock_timeout"}' . PHP_EOL);
    exit(1);
}

try {
    $objects = [
        ['Signalpfeife', 'dt_ausruestung', 'Triller 110'],
        ['Dienstmütze', 'dt_kopfbedeckung', 'Modell Paragraph'],
        ['Handschellen', 'dt_ausruestung', 'Klick & Klack'],
        ['Verkehrskelle', 'dt_ausruestung', 'Halt-o-mat'],
        ['Radarpistolen-Attrappe', 'dt_ausruestung', 'Tempo-Täuscher 80'],
        ['Streifenwagen-Modellauto', 'dt_fahrzeug', 'Blechblitz 1:43'],
        ['Polizeihund-Trainingspokal', 'dt_sonstiges', 'Wuff-Pokal'],
        ['Formularblock', 'dt_papier_sonstiges', 'Antrag auf weniger Anträge'],
        ['Funkgerät', 'dt_ausruestung', 'Rauschmeister 2000'],
        ['Taschenlampe', 'dt_ausruestung', 'Erleuchtung Standard'],
        ['Schreibmaschine', 'dt_inventar', 'Tatort-Tippomat'],
        ['Dienststempel', 'dt_inventar', 'Genehmigt-ish'],
        ['Gummiente in Uniform', 'dt_sonstiges', 'Kommissar Quietsch'],
        ['Kaffeetasse der Nachtschicht', 'dt_inventar', 'Wachbleiber XL'],
        ['Dienstabzeichen', 'dt_abzeichen', 'Glanzstück 08/15'],
        ['Aktenordner', 'dt_akte', 'Vorgang streng gemütlich'],
        ['Einsatzfoto', 'dt_foto', 'Blitzlichtprotokoll'],
        ['Stadtplan', 'dt_karte', 'Einbahnstraßen-Labyrinth'],
        ['Polizeikalender', 'dt_zeitung', 'Zwölf Monate Blaulicht'],
        ['VHS-Kassette', 'dt_datentraeger', 'Zurückspulen vor Dienstende'],
        ['Dienststellenchronik', 'dt_chronik', 'Die lange Nacht der Ablage'],
        ['Dienstvorschrift', 'dt_buch', 'Richtiges Stehen im Regen'],
        ['Uniformjacke', 'dt_uniform', 'Schnitt Strammbequem'],
        ['Schulterklappe', 'dt_dienstgradabzeichen', 'Rangordnung mit Klett'],
        ['Übungs-Holzschwert', 'dt_bewaffnung', 'Deeskalibur'],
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
    $adminId = (int) $pdo->query(
        "SELECT id FROM benutzer WHERE rolle='admin' AND aktiv=1 AND deleted_at IS NULL ORDER BY id LIMIT 1"
    )->fetchColumn();
    if ($adminId < 1 || $states === [] || $originsTypes === [] || $epochs === []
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
    $summary = [
        'status' => 'ok', 'mode' => $apply ? 'apply' : 'plan', 'planned' => 100,
        'active_before' => $active, 'existing_seed_rows' => $existing, 'admin_id' => $adminId,
    ];
    if (!$apply) {
        echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);
    }
    if ($active !== 0) {
        throw new RuntimeException('seed_requires_empty_active_collection');
    }
    if ($existing !== 0) {
        throw new RuntimeException('seed_already_exists');
    }

    $pdo->beginTransaction();
    try {
        $service = new ExponatService($pdo);
        $created = [];
        $distribution = [];
        $index = 0;
        foreach ($objects as [$objectName, $detailCode, $model]) {
            foreach ($situations as [$suffix, $story]) {
                $name = $objectName . ' ' . $suffix;
                $row = $service->anlegen($adminId, [
                    'detailtyp_id' => $detailTypes[$detailCode],
                    'bezeichnung' => $name,
                    'verfuegbarkeit_id' => $availability['vf_bestand'],
                    'herkunftsart_id' => $originsTypes[$index % count($originsTypes)],
                    'herkunft_name' => $origins[$index % count($origins)],
                    'herkunft_jahr' => 1950 + ($index % 76),
                    'zustand_id' => $states[$index % count($states)],
                    'ist_versichert' => $index % 3 === 0,
                    'modell' => $model . ' Nr. ' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'besonderheit' => 'Dieses Polizeiexponat ' . $story . '.',
                    'anmerkung' => POLIZEI_SEED_MARKER
                        . ' Frei erfundener Demo-Datensatz ohne historischen Wahrheitsanspruch.',
                    'erfassungs_status' => 'entwurf',
                    'epoche_ids' => [$epochs[$index % count($epochs)]],
                    'detail' => seedDetail($detailCode, $index, $name),
                ]);
                $created[] = ['id' => (int) $row['id'], 'objektnummer' => (string) $row['objektnummer']];
                $distribution[$detailCode] = ($distribution[$detailCode] ?? 0) + 1;
                $index++;
            }
        }
        if (count($created) !== 100) {
            throw new RuntimeException('seed_count_mismatch');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    echo json_encode($summary + [
        'created' => count($created), 'first' => $created[0],
        'last' => $created[count($created) - 1], 'detailtypen' => $distribution,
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
