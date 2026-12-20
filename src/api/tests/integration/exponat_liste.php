<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatListeRepository.php';

function assertD1(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertD1($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$repository = new ExponatListeRepository($pdo);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$userId = null;
$exhibitIds = [];

try {
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'D1-Test', 'erfasser')")
        ->execute(['name' => 'd1_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $detailTypes = $pdo->query(
        'SELECT id, zuordnung_id FROM katalog_detailtyp WHERE aktiv = 1 AND deleted_at IS NULL '
        . 'ORDER BY zuordnung_id, id LIMIT 2'
    )->fetchAll();
    assertD1(count($detailTypes) === 2, 'D1 test requires two detail types');
    $locations = $pdo->query(
        'SELECT s.id AS standort_id, r.id AS raum_id, a.id AS ablage_id '
        . 'FROM katalog_standort s JOIN katalog_raum r ON r.standort_id = s.id '
        . 'JOIN katalog_ablage a ON a.raum_id = r.id ORDER BY s.id, r.id, a.id LIMIT 2'
    )->fetchAll();
    assertD1(count($locations) === 2, 'D1 test requires two locations');
    $epochs = array_map('intval', $pdo->query('SELECT id FROM katalog_epoche ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN));
    $conditions = array_map('intval', $pdo->query('SELECT id FROM katalog_zustand ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN));
    assertD1(count($epochs) === 2 && count($conditions) === 2, 'D1 test requires epochs and conditions');

    $insert = $pdo->prepare(
        'INSERT INTO exponat (objektnummer, bezeichnung, zuordnung_id, detailtyp_id, standort_id, raum_id, '
        . 'ablage_id, zustand_id, erfassungs_status, created_by, updated_by, deleted_at) '
        . 'VALUES (:number, :name, :assignment, :detail_type, :location, :room, :shelf, :condition, '
        . ':status, :created_by, :updated_by, :deleted_at)'
    );
    for ($index = 0; $index < 3; $index++) {
        $source = min($index, 1);
        $insert->execute([
            'number' => 'D1-' . $suffix . '-' . ($index + 1),
            'name' => 'D1 Listenfilter ' . ($index + 1),
            'assignment' => $detailTypes[$source]['zuordnung_id'],
            'detail_type' => $detailTypes[$source]['id'],
            'location' => $locations[$source]['standort_id'],
            'room' => $locations[$source]['raum_id'],
            'shelf' => $locations[$source]['ablage_id'],
            'condition' => $conditions[$source],
            'status' => $source === 0 ? 'entwurf' : 'abgeschlossen',
            'created_by' => $userId,
            'updated_by' => $userId,
            'deleted_at' => $index === 2 ? date('Y-m-d H:i:s') : null,
        ]);
        $exhibitIds[] = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO exponat_epoche (exponat_id, epoche_id) VALUES (:exhibit, :epoch)')
            ->execute(['exhibit' => end($exhibitIds), 'epoch' => $epochs[$source]]);
    }

    $cases = [
        ['filter' => ['zuordnung_id' => (int) $detailTypes[0]['zuordnung_id']], 'expected' => $exhibitIds[0]],
        ['filter' => ['detailtyp_id' => (int) $detailTypes[1]['id']], 'expected' => $exhibitIds[1]],
        ['filter' => ['standort_id' => (int) $locations[0]['standort_id'], 'raum_id' => (int) $locations[0]['raum_id'], 'ablage_id' => (int) $locations[0]['ablage_id']], 'expected' => $exhibitIds[0]],
        ['filter' => ['epoche_id' => $epochs[1]], 'expected' => $exhibitIds[1]],
        ['filter' => ['zustand_id' => $conditions[0]], 'expected' => $exhibitIds[0]],
        ['filter' => ['erfassungs_status' => 'abgeschlossen'], 'expected' => $exhibitIds[1]],
    ];
    foreach ($cases as $case) {
        $result = $repository->suchen($case['filter'], 20, 0, 'id', 'asc');
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $result['items']);
        assertD1(in_array($case['expected'], $ids, true), 'D1 filter missed its matching exhibit');
        assertD1(!in_array($exhibitIds[2], $ids, true), 'D1 list exposed a soft-deleted exhibit');

        foreach ($repository->erklaeren($case['filter']) as $planRow) {
            assertD1(strtoupper((string) ($planRow['type'] ?? '')) !== 'ALL', 'D1 filter caused a full table scan');
            assertD1(($planRow['key'] ?? null) !== null, 'D1 filter did not use an index');
        }
    }

    $page = $repository->suchen([], 1, 1, 'id', 'asc');
    assertD1(count($page['items']) === 1 && $page['totalItems'] >= 2, 'D1 pagination metadata is wrong');
    $presented = $repository->finden($exhibitIds[0]);
    assertD1(
        is_array($presented)
        && $presented['titel'] === 'D1 Listenfilter 1'
        && is_string($presented['detailtyp_bezeichnung'])
        && !array_key_exists('inventarnummer', $presented)
        && !array_key_exists('kategorie_name', $presented),
        'D1 presentation is incomplete or still carries the v1 aliases'
    );
} finally {
    if ($exhibitIds !== []) {
        $placeholders = implode(',', array_fill(0, count($exhibitIds), '?'));
        $pdo->prepare('DELETE FROM exponat WHERE id IN (' . $placeholders . ')')->execute($exhibitIds);
    }
    if ($userId !== null) {
        $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]);
    }
}

fwrite(STDOUT, "D1 list OK: seven filters, hierarchy, pagination and indexed plans verified\n");
