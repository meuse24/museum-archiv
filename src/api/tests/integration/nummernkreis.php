<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/NummernkreisService.php';

const TEST_JAHR = 2099;
const TEST_ZEITPUNKT = '2099-01-01 00:00:00';

function assertNummernkreis(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function nummernkreisTestPdo(): PDO
{
    $config = museum_database_config();
    assertNummernkreis(
        $config['name'] === 'museum_test',
        'Integration test refused database ' . $config['name'] . '; expected museum_test'
    );

    $pdo = museum_create_pdo($config);
    $pdo->exec("SET timestamp = UNIX_TIMESTAMP('" . TEST_ZEITPUNKT . "')");
    return $pdo;
}

if (in_array('--worker', $argv, true)) {
    $service = new NummernkreisService(nummernkreisTestPdo());
    fwrite(STDOUT, $service->naechsteObjektnummer() . "\n");
    exit(0);
}

$pdo = nummernkreisTestPdo();
$kreis = 'objekt-' . TEST_JAHR;
$delete = $pdo->prepare('DELETE FROM nummernkreis WHERE kreis = :kreis');
$delete->execute(['kreis' => $kreis]);

$processes = [];
$numbers = [];

try {
    for ($i = 0; $i < 4; $i++) {
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, __FILE__, '--worker'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );
        assertNummernkreis(is_resource($process), 'Could not start number allocation worker');
        fclose($pipes[0]);
        $processes[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
    }

    $workerResults = [];
    foreach ($processes as $worker) {
        $stdout = trim((string) stream_get_contents($worker['stdout']));
        $stderr = trim((string) stream_get_contents($worker['stderr']));
        fclose($worker['stdout']);
        fclose($worker['stderr']);
        $exitCode = proc_close($worker['process']);
        $workerResults[] = ['exit_code' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    foreach ($workerResults as $workerResult) {
        assertNummernkreis(
            $workerResult['exit_code'] === 0,
            'Number allocation worker failed: ' . $workerResult['stderr']
        );
        $numbers[] = $workerResult['stdout'];
    }

    sort($numbers);
    assertNummernkreis(
        $numbers === [
            'EXP-2099-0001',
            'EXP-2099-0002',
            'EXP-2099-0003',
            'EXP-2099-0004',
        ],
        'Concurrent allocation was not unique and gapless: ' . implode(', ', $numbers)
    );

    $select = $pdo->prepare(
        'SELECT praefix, letzter_wert, stellen FROM nummernkreis WHERE kreis = :kreis'
    );
    $select->execute(['kreis' => $kreis]);
    $row = $select->fetch();
    assertNummernkreis(is_array($row), 'Year circle was not created automatically');
    assertNummernkreis((string) $row['praefix'] === 'EXP-2099-', 'Unexpected year prefix');
    assertNummernkreis((int) $row['letzter_wert'] === 4, 'Unexpected final counter value');
    assertNummernkreis((int) $row['stellen'] === 4, 'Unexpected number width');
} finally {
    $delete->execute(['kreis' => $kreis]);
}

fwrite(STDOUT, "Number allocation OK: four concurrent requests and automatic year rollover\n");
