<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/KatalogRepository.php';
require_once __DIR__ . '/../../src/KatalogVerwaltungService.php';

function assertKatalogverwaltung(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertKatalogverwaltung($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$verwaltung = new KatalogVerwaltungService($pdo);
$lesen = new KatalogRepository($pdo);
$suffix = bin2hex(random_bytes(5));

try {
    $verwaltung->anlegen('erfasser', 'standorte', [
        'code' => 'test_' . $suffix,
        'bezeichnung' => 'Nicht erlaubt',
    ]);
    throw new RuntimeException('Erfasser was allowed to mutate a catalog');
} catch (KatalogBerechtigungException) {
}

$pdo->beginTransaction();
try {
    $standort = $verwaltung->anlegen('admin', 'standorte', [
        'code' => 'test_st_' . $suffix,
        'bezeichnung' => 'Teststandort',
        'sortierung' => 321,
    ]);
    assertKatalogverwaltung($standort['bezeichnung'] === 'Teststandort', 'Location creation failed');

    $raum = $verwaltung->anlegen('admin', 'raeume', [
        'code' => 'test_ra_' . $suffix,
        'bezeichnung' => 'Testraum',
        'parent_id' => (int) $standort['id'],
    ]);
    $ablage = $verwaltung->anlegen('admin', 'ablagen', [
        'code' => 'test_ab_' . $suffix,
        'bezeichnung' => 'Testablage',
        'parent_id' => (int) $raum['id'],
    ]);
    assertKatalogverwaltung((int) $ablage['active'] === 1, 'Nested catalog creation failed');

    $updated = $verwaltung->aktualisieren('admin', 'standorte', (int) $standort['id'], [
        'bezeichnung' => 'Umbenannter Standort',
        'sortierung' => -25,
    ]);
    assertKatalogverwaltung($updated !== null, 'Location update returned no row');
    assertKatalogverwaltung($updated['bezeichnung'] === 'Umbenannter Standort', 'Rename failed');
    assertKatalogverwaltung((int) $updated['sortierung'] === -25, 'Sorting update failed');

    assertKatalogverwaltung(
        $verwaltung->stilllegen('admin', 'standorte', (int) $standort['id']),
        'Deactivation failed'
    );
    $visibleIds = array_map('intval', array_column($lesen->flach('standorte'), 'id'));
    assertKatalogverwaltung(
        !in_array((int) $standort['id'], $visibleIds, true),
        'Inactive location remains in read API'
    );

    $stillStored = $pdo->prepare('SELECT COUNT(*) FROM katalog_standort WHERE id = :id AND deleted_at IS NULL');
    $stillStored->execute(['id' => $standort['id']]);
    assertKatalogverwaltung((int) $stillStored->fetchColumn() === 1, 'Deactivation deleted the value');
    $adminRows = $verwaltung->auflisten('admin', 'standorte');
    $adminRow = array_values(array_filter(
        $adminRows,
        static fn (array $row): bool => (int) $row['id'] === (int) $standort['id']
    ));
    assertKatalogverwaltung(count($adminRow) === 1, 'Inactive value is missing from administration list');
    assertKatalogverwaltung((int) $adminRow[0]['active'] === 0, 'Administration list hides inactive state');

    try {
        $verwaltung->anlegen('admin', 'raeume', [
            'code' => 'test_blocked_' . $suffix,
            'bezeichnung' => 'Darf nicht entstehen',
            'parent_id' => (int) $standort['id'],
        ]);
        throw new RuntimeException('Child was created below an inactive parent');
    } catch (KatalogValidierungException) {
    }

    assertKatalogverwaltung($verwaltung->stilllegen('admin', 'raeume', (int) $raum['id']), 'Room deactivation failed');
    try {
        $verwaltung->aktualisieren('admin', 'raeume', (int) $raum['id'], ['active' => true]);
        throw new RuntimeException('Child was reactivated below an inactive parent');
    } catch (KatalogValidierungException) {
    }

    $reactivated = $verwaltung->aktualisieren('admin', 'standorte', (int) $standort['id'], ['active' => true]);
    assertKatalogverwaltung($reactivated !== null && (int) $reactivated['active'] === 1, 'Reactivation failed');
    $roomReactivated = $verwaltung->aktualisieren('admin', 'raeume', (int) $raum['id'], ['active' => true]);
    assertKatalogverwaltung($roomReactivated !== null && (int) $roomReactivated['active'] === 1, 'Child reactivation failed');
} finally {
    $pdo->rollBack();
}

fwrite(STDOUT, "Catalog administration OK: authorization, create, rename, sort and deactivate\n");
