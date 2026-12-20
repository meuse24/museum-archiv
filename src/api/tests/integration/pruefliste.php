<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/PruefRepository.php';

function assertD5(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertD5($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$repository = new PruefRepository($pdo);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$userId = null;
$exhibitIds = [];

/** @param list<array<string, mixed>> $items */
function findeD5(array $items, string $schluessel, string $nummer): ?array
{
    foreach ($items as $item) {
        if (($item[$schluessel] ?? null) === $nummer) {
            return $item;
        }
    }
    return null;
}

try {
    // Ausgangszustand festhalten: die Views duerfen im Normalbetrieb leer
    // sein, muessen es aber nicht - ein Fremdbefund darf den Test nicht
    // faelschlich gruen oder rot faerben.
    $konsistenzVorher = $repository->konsistenz()['totalItems'];

    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'D5-Test', 'erfasser')")
        ->execute(['name' => 'd5_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $detailType = $pdo->query(
        "SELECT id, zuordnung_id FROM katalog_detailtyp WHERE code = 'dt_sonstiges' AND aktiv = 1 AND deleted_at IS NULL"
    )->fetch();
    assertD5(is_array($detailType), 'D5 test requires the detail type dt_sonstiges');

    // Ein Raum, dessen Standort ein anderer ist als der am Exponat gesetzte:
    // genau der Fall, den Pruefzweig 2 finden muss.
    $mismatch = $pdo->query(
        'SELECT r.id AS raum_id, r.standort_id AS echter_standort, '
        . '(SELECT s.id FROM katalog_standort s WHERE s.id <> r.standort_id ORDER BY s.id LIMIT 1) AS fremder_standort '
        . 'FROM katalog_raum r ORDER BY r.id LIMIT 1'
    )->fetch();
    assertD5(is_array($mismatch) && $mismatch['fremder_standort'] !== null, 'D5 test requires two locations with rooms');

    $insert = $pdo->prepare(
        'INSERT INTO exponat (objektnummer, bezeichnung, zuordnung_id, detailtyp_id, standort_id, raum_id, '
        . 'zustand_id, herkunftsart_id, erfassungs_status, created_by, updated_by) '
        . 'VALUES (:number, :name, :assignment, :detail_type, :location, :room, :condition, :origin, '
        . ':status, :created_by, :updated_by)'
    );

    // (a) abgeschlossen und luecken­haft -> v_exponat_unvollstaendig
    $insert->execute([
        'number' => 'D5-' . $suffix . '-A', 'name' => null,
        'assignment' => $detailType['zuordnung_id'], 'detail_type' => $detailType['id'],
        'location' => null, 'room' => null, 'condition' => null, 'origin' => null,
        'status' => 'abgeschlossen', 'created_by' => $userId, 'updated_by' => $userId,
    ]);
    $exhibitIds['unvollstaendig'] = (int) $pdo->lastInsertId();

    // (b) Entwurf mit denselben Luecken -> darf NICHT erscheinen
    $insert->execute([
        'number' => 'D5-' . $suffix . '-B', 'name' => null,
        'assignment' => $detailType['zuordnung_id'], 'detail_type' => $detailType['id'],
        'location' => null, 'room' => null, 'condition' => null, 'origin' => null,
        'status' => 'entwurf', 'created_by' => $userId, 'updated_by' => $userId,
    ]);
    $exhibitIds['entwurf'] = (int) $pdo->lastInsertId();

    // (c) Raum aus einem fremden Standort -> v_exponat_konsistenz, Zweig 2
    $insert->execute([
        'number' => 'D5-' . $suffix . '-C', 'name' => 'D5 Standortwiderspruch',
        'assignment' => $detailType['zuordnung_id'], 'detail_type' => $detailType['id'],
        'location' => (int) $mismatch['fremder_standort'], 'room' => (int) $mismatch['raum_id'],
        'condition' => null, 'origin' => null,
        'status' => 'entwurf', 'created_by' => $userId, 'updated_by' => $userId,
    ]);
    $exhibitIds['konsistenz'] = (int) $pdo->lastInsertId();

    $unvollstaendig = $repository->unvollstaendig();
    $a = findeD5($unvollstaendig['items'], 'objektnummer', 'D5-' . $suffix . '-A');
    assertD5($a !== null, 'D5 incomplete list missed a finished exhibit with gaps');
    assertD5($a['fehlende_felder'] !== [], 'D5 incomplete list returned no missing fields');
    foreach (['Bezeichnung', 'Standort', 'Zustand', 'Herkunft', 'Epoche'] as $erwartet) {
        assertD5(in_array($erwartet, $a['fehlende_felder'], true), 'D5 incomplete list is missing the field ' . $erwartet);
    }
    assertD5($a['hinweise'] === ['kein Titelbild', 'keine Bewertung'], 'D5 hints do not match the expected non-blocking list');
    assertD5(
        findeD5($unvollstaendig['items'], 'objektnummer', 'D5-' . $suffix . '-B') === null,
        'D5 incomplete list exposed a draft'
    );
    assertD5($unvollstaendig['totalItems'] >= count($unvollstaendig['items']), 'D5 incomplete count is below its own item count');
    assertD5($unvollstaendig['abgeschnitten'] === false, 'D5 marked a complete list as truncated');

    // Gekappte Ausgabe muss die vollstaendige Zahl melden und sich als
    // gekappt zu erkennen geben - sonst haelt der Leser sie fuer komplett.
    $gekappt = $repository->unvollstaendig(1);
    assertD5(count($gekappt['items']) === 1, 'D5 limit was ignored');
    assertD5($gekappt['totalItems'] === $unvollstaendig['totalItems'], 'D5 truncated list reported a wrong total');
    assertD5($gekappt['abgeschnitten'] === ($gekappt['totalItems'] > 1), 'D5 truncated list did not flag itself');
    assertD5($gekappt['limit'] === 1, 'D5 did not report the applied limit');

    $konsistenz = $repository->konsistenz();
    $c = findeD5($konsistenz['items'], 'objektnummer', 'D5-' . $suffix . '-C');
    assertD5($c !== null, 'D5 consistency list missed the location contradiction');
    assertD5($c['pruefung'] === 'raum_gehoert_nicht_zum_standort', 'D5 consistency reported the wrong check');
    assertD5(is_string($c['befund']) && $c['befund'] !== '', 'D5 consistency finding has no detail text');
    assertD5($konsistenz['totalItems'] === $konsistenzVorher + 1, 'D5 consistency count did not grow by exactly one');
    $gekapptK = $repository->konsistenz(0);
    assertD5($gekapptK['items'] === [], 'D5 consistency limit 0 still returned rows');
    assertD5($gekapptK['totalItems'] === $konsistenz['totalItems'], 'D5 consistency total collapsed with the page');
    assertD5($gekapptK['abgeschnitten'] === true, 'D5 consistency did not flag the truncation');
    assertD5($gekapptK['nach_pruefung'] !== [], 'D5 consistency grouping vanished with the page');

    $gruppe = null;
    foreach ($konsistenz['nach_pruefung'] as $eintrag) {
        if ($eintrag['pruefung'] === 'raum_gehoert_nicht_zum_standort') {
            $gruppe = $eintrag;
        }
    }
    assertD5($gruppe !== null && $gruppe['anzahl'] >= 1, 'D5 consistency grouping lost the check');

    // Nach dem Aufraeumen muss der Befund wieder verschwinden.
    $pdo->prepare('UPDATE exponat SET raum_id = NULL WHERE id = :id')->execute(['id' => $exhibitIds['konsistenz']]);
    $nachher = $repository->konsistenz();
    assertD5(
        findeD5($nachher['items'], 'objektnummer', 'D5-' . $suffix . '-C') === null,
        'D5 consistency still reports a corrected exhibit'
    );
    assertD5($nachher['totalItems'] === $konsistenzVorher, 'D5 consistency count did not return to its starting value');
} finally {
    if ($exhibitIds !== []) {
        $ids = array_values($exhibitIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare('DELETE FROM exponat WHERE id IN (' . $placeholders . ')')->execute($ids);
    }
    if ($userId !== null) {
        $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]);
    }
}

fwrite(STDOUT, "D5 check lists OK: gaps found, drafts excluded, consistency finding appears and clears\n");
