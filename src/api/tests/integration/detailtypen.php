<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/Detailtypen.php';

function assertDetailtypen(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertDetailtypen(
    $config['name'] === 'museum_test',
    'Integration test refused database ' . $config['name'] . '; expected museum_test'
);

$pdo = museum_create_pdo($config);
$rows = $pdo->query(
    'SELECT code, detail_tabelle '
    . 'FROM katalog_detailtyp '
    . 'WHERE aktiv = 1 AND deleted_at IS NULL '
    . 'ORDER BY code'
)->fetchAll();

$databaseMap = [];
foreach ($rows as $row) {
    $databaseMap[(string) $row['code']] = $row['detail_tabelle'] === null
        ? null
        : (string) $row['detail_tabelle'];
}
ksort($databaseMap);

$allowlist = Detailtypen::alle();
ksort($allowlist);

assertDetailtypen(count($allowlist) === 18, 'Allowlist must contain 18 detail types');
assertDetailtypen(
    $allowlist === $databaseMap,
    'Detail type allowlist differs from active katalog_detailtyp rows'
);

$schema = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$tables = array_values(array_unique(array_filter($allowlist, static fn (?string $table): bool => $table !== null)));
assertDetailtypen(count($tables) === 11, 'Allowlist must reference 11 distinct detail tables');

$tableStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables '
    . 'WHERE table_schema = :schema AND table_name = :table AND table_type = :type'
);
$columnStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.columns '
    . 'WHERE table_schema = :schema AND table_name = :table AND column_name = :column'
);
$foreignKeyStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.key_column_usage '
    . 'WHERE constraint_schema = :schema AND table_name = :table '
    . 'AND column_name = :column AND referenced_table_schema = :referenced_schema '
    . 'AND referenced_table_name = :referenced_table AND referenced_column_name = :referenced_column'
);

foreach ($tables as $table) {
    $tableStatement->execute(['schema' => $schema, 'table' => $table, 'type' => 'BASE TABLE']);
    assertDetailtypen((int) $tableStatement->fetchColumn() === 1, 'Missing detail table: ' . $table);

    $columnStatement->execute(['schema' => $schema, 'table' => $table, 'column' => 'exponat_id']);
    assertDetailtypen((int) $columnStatement->fetchColumn() === 1, 'Missing exponat_id column: ' . $table);

    $foreignKeyStatement->execute([
        'schema' => $schema,
        'table' => $table,
        'column' => 'exponat_id',
        'referenced_schema' => $schema,
        'referenced_table' => 'exponat',
        'referenced_column' => 'id',
    ]);
    assertDetailtypen((int) $foreignKeyStatement->fetchColumn() === 1, 'Missing exponat foreign key: ' . $table);
}

assertDetailtypen(Detailtypen::tabelle('dt_fahrzeug') === null, 'Tableless detail type resolved to a table');

try {
    Detailtypen::tabelle('dt_unbekannt');
    throw new RuntimeException('Unknown detail type did not fail closed');
} catch (UnbekannterDetailtypException) {
    // Erwartet: Es gibt keinen Rueckfall auf katalog_detailtyp.detail_tabelle.
}

fwrite(STDOUT, "Detail type allowlist OK: 18 codes, 11 tables, schema and foreign keys match\n");
