<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../src/SpeicherSnapshot.php';

$werte = [];
foreach ($argv as $argument) {
    if (preg_match('/^--(quelle|ziel)=(.+)$/', $argument, $match) === 1) { $werte[$match[1]] = $match[2]; }
}
if (empty($werte['quelle']) || empty($werte['ziel'])) {
    fwrite(STDERR, "Aufruf: php snapshot-bereitstellen.php --quelle=<Snapshot> --ziel=<leeres Verzeichnis>\n");
    exit(2);
}
try {
    museum_snapshot_bereitstellen($werte['quelle'], $werte['ziel']);
    echo json_encode(['status' => 'ok', 'ziel' => $werte['ziel']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['status' => 'error', 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}
