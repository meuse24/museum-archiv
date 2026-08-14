<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/storage.php';
require_once __DIR__ . '/../src/SpeicherSnapshot.php';

/** @param list<string> $argv */
function snapshotOption(array $argv, string $name, ?string $default = null): ?string
{
    foreach ($argv as $argument) {
        if (str_starts_with($argument, '--' . $name . '=')) { return substr($argument, strlen($name) + 3); }
    }
    return $default;
}

$ziel = snapshotOption($argv, 'ziel');
if ($ziel === null || trim($ziel) === '') {
    fwrite(STDERR, "Aufruf: php speicher-snapshot.php --ziel=<externes Verzeichnis> [--aufbewahrung=90]\n");
    exit(2);
}
$tage = max(0, (int) snapshotOption($argv, 'aufbewahrung', '90'));
$projectRoot = museum_project_root(dirname(__DIR__, 2));

try {
    $result = museum_snapshot_erstellen(museum_pdo(), museum_storage($projectRoot), $ziel, null, $tage);
    echo json_encode([
        'status' => 'ok', 'snapshot' => $result['path'],
        'protokoll' => $result['protokoll'],
        'beilagen' => count($result['manifest']['beilagen']),
        'datenbank_sha256' => $result['manifest']['datenbank']['sha256'],
        'aufbewahrung_tage' => $tage,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['status' => 'error', 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}
