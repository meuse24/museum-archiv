<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/KatalogRepository.php';

function assertKataloge(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertKataloge($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$repository = new KatalogRepository($pdo);

assertKataloge(count($repository->flach('zuordnungen')) === 8, 'Expected 8 assignments');
$standorte = array_column($repository->flach('standorte'), 'id', 'code');
foreach (['st_frastanz', 'st_bregenz', 'st_feldkirch', 'st_nenzing'] as $code) {
    assertKataloge(isset($standorte[$code]), 'Missing location ' . $code);
}
assertKataloge(count($repository->flach('ausruestungsarten')) === 10, 'Expected 10 equipment types');

$zuordnung = $pdo->query("SELECT id FROM katalog_zuordnung WHERE code = 'papier_daten'")->fetchColumn();
$detailtypen = $repository->detailtypen((int) $zuordnung);
assertKataloge(count($detailtypen) === 8, 'Expected 8 paper/data detail types');
assertKataloge(!array_key_exists('detail_tabelle', $detailtypen[0]), 'Internal table name leaked');

$standort = $pdo->query("SELECT id FROM katalog_standort WHERE code = 'st_bregenz'")->fetchColumn();
$raeume = $repository->raeume((int) $standort);
assertKataloge(count($raeume) === 3, 'Expected 3 rooms per location');
$ablagen = $repository->ablagen((int) $raeume[0]['id']);
assertKataloge(count($ablagen) === 2, 'Expected 2 storage choices per room');

$gruppe = $pdo->query("SELECT id FROM katalog_verwendungsgruppe WHERE code = 'vg_mannschaft'")->fetchColumn();
assertKataloge(count($repository->dienstgrade((int) $gruppe)) === 4, 'Expected 4 Mannschaft ranks');

$uniform = $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_uniform'")->fetchColumn();
assertKataloge(count($repository->uniformarten((int) $uniform)) === 4, 'Expected 4 uniform types');

$epochen = $repository->epochen();
assertKataloge(count($epochen) === 5, 'Expected 5 root eras');
assertKataloge(isset($epochen[0]['children']), 'Nested eras omit children');

$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO katalog_zustand (code, bezeichnung, aktiv) VALUES ('test_inaktiv', 'Test inaktiv', 0)");
    $codes = array_column($repository->flach('zustaende'), 'code');
    assertKataloge(!in_array('test_inaktiv', $codes, true), 'Inactive catalog value was returned');
} finally {
    $pdo->rollBack();
}

try {
    $repository->flach('nicht_erlaubt');
    throw new RuntimeException('Unknown catalog did not fail closed');
} catch (UnbekannterKatalogException) {
}

fwrite(STDOUT, "Catalog API foundation OK: flat, cascaded, nested and filtered data\n");
