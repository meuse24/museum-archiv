<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/Deploymentpruefung.php';

// Aufruf: deployment-check.php --umgebung=staging|production [--paket=<Pruefsummenliste>] [--ddl=<DDL der Vorversion>]
//   [--speicher=erreichbar|leer]  prueft zusaetzlich die Verbindung zu WebDAV. leer gilt fuer die
//   Erstinstallation: keine Beilagen in der Ablage, keine Exponate in der Datenbank
$optionen = getopt('', ['umgebung:', 'paket:', 'ddl:', 'speicher:']);
$umgebung = $optionen['umgebung'] ?? null;
if (!in_array($umgebung, ['staging', 'production'], true)) {
    fwrite(STDERR, "--umgebung=staging oder --umgebung=production angeben.\n");
    exit(1);
}

$speicher = $optionen['speicher'] ?? null;
if (!in_array($speicher, [null, 'erreichbar', 'leer'], true)) {
    fwrite(STDERR, "--speicher=erreichbar oder --speicher=leer angeben.\n");
    exit(1);
}

$pruefung = new Deploymentpruefung(dirname(__DIR__, 2));
try {
    $fehler = $pruefung->php($umgebung);
    if (isset($optionen['paket'])) { array_push($fehler, ...$pruefung->paket((string) $optionen['paket'])); }
    array_push($fehler, ...$pruefung->umgebung($umgebung), ...$pruefung->konfiguration());
    if ($speicher !== null) { array_push($fehler, ...$pruefung->speicher($speicher === 'leer')); }
    try {
        $pdo = museum_create_pdo(museum_database_config());
        $schema = $pruefung->schema($pdo, $optionen['ddl'] ?? null);
        array_push($fehler, ...$schema);
        if ($speicher === 'leer' && $schema === []) { array_push($fehler, ...$pruefung->leererBestand($pdo)); }
    } catch (PDOException | InvalidArgumentException $e) {
        $fehler[] = 'Datenbank nicht erreichbar: ' . $e->getMessage();
    }
} catch (Throwable $e) {
    $fehler = ['Pruefung abgebrochen: ' . $e->getMessage()];
}
fwrite(STDOUT, json_encode(
    ['status' => $fehler === [] ? 'ok' : 'error', 'umgebung' => $umgebung, 'fehler' => $fehler,
        'hinweise' => $pruefung->hinweise],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
) . PHP_EOL);
exit($fehler === [] ? 0 : 2);
