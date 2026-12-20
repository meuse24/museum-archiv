<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/WertRepository.php';

function assertD3(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertD3($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$repository = new WertRepository($pdo);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$userId = null;
$exhibitIds = [];

try {
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'D3-Test', 'erfasser')")
        ->execute(['name' => 'd3_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $detailType = $pdo->query(
        'SELECT id, zuordnung_id FROM katalog_detailtyp WHERE aktiv = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1'
    )->fetch();
    assertD3(is_array($detailType), 'D3 test requires a detail type');
    $locations = $pdo->query('SELECT id FROM katalog_standort ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    assertD3(count($locations) === 2, 'D3 test requires two locations');
    $estimator = $pdo->query('SELECT id FROM katalog_schaetzer ORDER BY id LIMIT 1')->fetchColumn();

    // Vier Exponate: zwei je Standort, davon je eines versichert.
    // Das vierte bleibt bewusst ohne Bewertung.
    $insert = $pdo->prepare(
        'INSERT INTO exponat (objektnummer, bezeichnung, zuordnung_id, detailtyp_id, standort_id, '
        . 'ist_versichert, erfassungs_status, created_by, updated_by) '
        . 'VALUES (:number, :name, :assignment, :detail_type, :location, :insured, :status, :created_by, :updated_by)'
    );
    $plan = [
        ['location' => 0, 'insured' => 1],
        ['location' => 0, 'insured' => 0],
        ['location' => 1, 'insured' => 1],
        ['location' => 1, 'insured' => 0],
    ];
    foreach ($plan as $index => $row) {
        $insert->execute([
            'number' => 'D3-' . $suffix . '-' . ($index + 1),
            'name' => 'D3 Bewertung ' . ($index + 1),
            'assignment' => $detailType['zuordnung_id'],
            'detail_type' => $detailType['id'],
            'location' => (int) $locations[$row['location']],
            'insured' => $row['insured'],
            'status' => 'entwurf',
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
        $exhibitIds[] = (int) $pdo->lastInsertId();
    }

    // Exponat 1 wird dreimal bewertet. Nur die juengste Schaetzung darf in
    // die Summe eingehen - genau das trennt eine Historie von einem Feld.
    $repository->anlegen($exhibitIds[0], $userId, ['betrag_eur' => 100.00, 'bewertungsjahr' => 2010]);
    $repository->anlegen($exhibitIds[0], $userId, ['betrag_eur' => 250.50, 'bewertungsjahr' => 2020, 'schaetzer_id' => $estimator ?: null]);
    $repository->anlegen($exhibitIds[0], $userId, ['betrag_eur' => 400.00, 'bewertungsjahr' => 2024, 'anmerkung' => ' Nachbewertung ']);
    $repository->anlegen($exhibitIds[1], $userId, ['betrag_eur' => 60.25, 'bewertungsjahr' => 2024]);
    $repository->anlegen($exhibitIds[2], $userId, ['betrag_eur' => 1000.00, 'bewertungsjahr' => 2023]);

    // Zwei Bewertungen im selben Jahr: der Tie-Breaker der View muss die
    // spaeter erfasste liefern (Kap. 17.1).
    $repository->anlegen($exhibitIds[2], $userId, ['betrag_eur' => 1200.00, 'bewertungsjahr' => 2023]);

    $historie = $repository->historie($exhibitIds[0]);
    assertD3(count($historie) === 3, 'D3 history must keep every valuation');
    assertD3($historie[0]['bewertungsjahr'] === 2024 && $historie[0]['ist_aktuell'] === true, 'D3 newest valuation is not marked current');
    assertD3($historie[1]['ist_aktuell'] === false && $historie[2]['ist_aktuell'] === false, 'D3 marked more than one valuation current');
    assertD3($historie[0]['anmerkung'] === 'Nachbewertung', 'D3 did not trim the note');
    assertD3($historie[1]['schaetzer_id'] !== null || $estimator === false, 'D3 lost the estimator reference');

    $tie = $repository->historie($exhibitIds[2]);
    assertD3($tie[0]['betrag_eur'] === 1200.0 && $tie[0]['ist_aktuell'] === true, 'D3 tie-breaker picked the wrong valuation');

    // Kontrollrechnung von Hand: Standort A = 400,00 + 60,25, Standort B = 1200,00.
    $report = $repository->versicherungsreport();
    $byLocation = [];
    foreach ($report['standorte'] as $row) {
        $byLocation[(int) $row['standort_id']] = $row;
    }
    $a = $byLocation[(int) $locations[0]] ?? null;
    $b = $byLocation[(int) $locations[1]] ?? null;
    assertD3(is_array($a) && is_array($b), 'D3 report is missing a location');
    assertD3(abs($a['summe_eur'] - 460.25) < 0.001, 'D3 sum for location A does not match the manual control total');
    assertD3(abs($a['summe_versichert_eur'] - 400.00) < 0.001, 'D3 insured sum for location A is wrong');
    assertD3(abs($b['summe_eur'] - 1200.00) < 0.001, 'D3 sum for location B does not match the manual control total');
    assertD3($b['anzahl_ohne_bewertung'] >= 1, 'D3 report hides exhibits without a valuation');
    assertD3($a['neuestes_bewertungsjahr'] === 2024, 'D3 report lost the valuation year range');

    $insuredOnly = $repository->versicherungsreport(['nur_versichert' => true]);
    $insuredByLocation = [];
    foreach ($insuredOnly['standorte'] as $row) {
        $insuredByLocation[(int) $row['standort_id']] = $row;
    }
    assertD3(
        abs(($insuredByLocation[(int) $locations[0]]['summe_eur'] ?? 0) - 400.00) < 0.001,
        'D3 insured-only filter did not drop the uninsured exhibit'
    );

    $single = $repository->versicherungsreport(['standort_id' => (int) $locations[1]]);
    assertD3(count($single['standorte']) === 1, 'D3 location filter returned more than one location');

    // Ein geloeschtes Exponat darf keine Versicherungssumme mehr stellen.
    $pdo->prepare('UPDATE exponat SET deleted_at = NOW() WHERE id = :id')->execute(['id' => $exhibitIds[2]]);
    $afterDelete = $repository->versicherungsreport(['standort_id' => (int) $locations[1]]);
    $sumAfterDelete = $afterDelete['standorte'][0]['summe_eur'] ?? 0.0;
    assertD3(abs($sumAfterDelete) < 0.001, 'D3 report still counts a soft-deleted exhibit');

    assertD3($repository->anlegen(0, $userId, ['betrag_eur' => 1, 'bewertungsjahr' => 2024]) === null, 'D3 accepted a valuation for a missing exhibit');

    $rejected = 0;
    foreach ([
        ['betrag_eur' => -1, 'bewertungsjahr' => 2024],
        ['betrag_eur' => 'abc', 'bewertungsjahr' => 2024],
        ['betrag_eur' => 1, 'bewertungsjahr' => 1899],
        ['betrag_eur' => 1, 'bewertungsjahr' => 2201],
        ['betrag_eur' => 1, 'bewertungsjahr' => 2024, 'schaetzer_id' => 0],
    ] as $invalid) {
        try {
            $repository->anlegen($exhibitIds[3], $userId, $invalid);
        } catch (WertValidierungException) {
            $rejected++;
        }
    }
    assertD3($rejected === 5, 'D3 validation accepted an invalid valuation');
} finally {
    if ($exhibitIds !== []) {
        $placeholders = implode(',', array_fill(0, count($exhibitIds), '?'));
        $pdo->prepare('DELETE FROM exponat_wert_historie WHERE exponat_id IN (' . $placeholders . ')')->execute($exhibitIds);
        $pdo->prepare('DELETE FROM exponat WHERE id IN (' . $placeholders . ')')->execute($exhibitIds);
    }
    if ($userId !== null) {
        $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]);
    }
}

fwrite(STDOUT, "D3 valuation OK: history, tie-breaker, manual control total and filters verified\n");
