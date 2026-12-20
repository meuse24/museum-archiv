<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatListeRepository.php';

function assertD2(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertD2($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$repository = new ExponatListeRepository($pdo);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$userId = null;
$exhibitIds = [];

try {
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'D2-Test', 'erfasser')")
        ->execute(['name' => 'd2_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $detailType = $pdo->query('SELECT id, zuordnung_id FROM katalog_detailtyp WHERE aktiv = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1')->fetch();
    assertD2(is_array($detailType), 'D2 test requires a detail type');

    $insert = $pdo->prepare(
        'INSERT INTO exponat (objektnummer, bezeichnung, modell, besonderheit, anmerkung, zuordnung_id, detailtyp_id, '
        . 'erfassungs_status, created_by, updated_by, deleted_at) VALUES '
        . '(:number, :name, :model, :feature, :note, :assignment, :detail_type, :status, :user_id, :user_id_2, :deleted_at)'
    );
    $rows = [
        ['Dienstmantel Alpenwache', null, null, null, 'entwurf', null],
        ['Technisches Gerät', 'Feldtelefonmodell Nordstern', null, null, 'abgeschlossen', null],
        ['Ausstellungsstück', null, 'Sonderprägung Morgenrot', null, 'entwurf', null],
        ['Archivobjekt', null, null, 'Fundvermerk Abendstern', 'entwurf', null],
        ['Gelöschter Dienstmantel', null, null, null, 'entwurf', date('Y-m-d H:i:s')],
    ];
    foreach ($rows as $index => [$name, $model, $feature, $note, $status, $deletedAt]) {
        $insert->execute([
            'number' => 'D2-' . $suffix . '-' . ($index + 1),
            'name' => $name,
            'model' => $model,
            'feature' => $feature,
            'note' => $note,
            'assignment' => $detailType['zuordnung_id'],
            'detail_type' => $detailType['id'],
            'status' => $status,
            'user_id' => $userId,
            'user_id_2' => $userId,
            'deleted_at' => $deletedAt,
        ]);
        $exhibitIds[] = (int) $pdo->lastInsertId();
    }

    $mantel = $repository->suchen(['q' => 'Mantel'], 20, 0, 'id', 'asc');
    $mantelIds = array_map(static fn (array $row): int => (int) $row['id'], $mantel['items']);
    assertD2($mantel['searchMode'] === 'fulltext_like', 'D2 did not activate the LIKE fallback');
    assertD2(in_array($exhibitIds[0], $mantelIds, true), 'LIKE fallback did not find Dienstmantel via Mantel');
    assertD2(!in_array($exhibitIds[4], $mantelIds, true), 'D2 search exposed a soft-deleted exhibit');

    foreach ([
        ['query' => 'telefonmodell', 'expected' => $exhibitIds[1]],
        ['query' => 'prägung', 'expected' => $exhibitIds[2]],
        ['query' => 'vermerk', 'expected' => $exhibitIds[3]],
    ] as $case) {
        $result = $repository->suchen(['q' => $case['query']], 20, 0, 'id', 'asc');
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $result['items']);
        assertD2(in_array($case['expected'], $ids, true), 'D2 did not search all four text columns');
    }

    $combined = $repository->suchen(['q' => 'Feldtelefon', 'erfassungs_status' => 'entwurf'], 20, 0, 'id', 'asc');
    assertD2($combined['totalItems'] === 0, 'D2 did not combine fulltext search with D1 filters');
    assertD2($repository->suchen(['q' => '%'], 20, 0, 'id', 'asc')['totalItems'] === 0, 'D2 treated LIKE wildcard input as a wildcard');

    $plan = $repository->erklaerenVolltext(['q' => 'Dienstmantel']);
    $fulltextRows = array_filter($plan, static fn (array $row): bool => strtolower((string) ($row['type'] ?? '')) === 'fulltext');
    assertD2($fulltextRows !== [], 'D2 first stage does not use a FULLTEXT access plan');
    assertD2(
        in_array('ft_exponat_suche', array_column($plan, 'key'), true),
        'D2 first stage did not select ft_exponat_suche'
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

fwrite(STDOUT, "D2 search OK: FULLTEXT, escaped LIKE fallback, all text fields and combined filters verified\n");
