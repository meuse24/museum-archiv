<?php
declare(strict_types=1);

// Wartungsskript: ausschliesslich ueber die Kommandozeile. Im Deployment
// liegt api/bin/ unterhalb des Webverzeichnisses - ohne diese Sperre liesse
// sich das Skript per URL ausloesen.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/storage.php';
require_once __DIR__ . '/../src/BeilagenPruefer.php';

$apply = in_array('--apply', $argv, true);
$vollpruefung = in_array('--vollpruefung', $argv, true);
$projectRoot = museum_project_root(dirname(__DIR__, 2));
try {
    $pruefer = new BeilagenPruefer(museum_pdo(), museum_storage($projectRoot), $projectRoot);
    $findings = $pruefer->pruefen($apply, null, null, $vollpruefung);
    echo json_encode([
        'command' => 'beilagen:pruefen',
        'mode' => $apply ? 'apply' : 'dry-run',
        'count' => count($findings),
        'pruefung' => $pruefer->statistik(),
        'findings' => $findings,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, json_encode([
        'command' => 'beilagen:pruefen',
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}
