<?php
declare(strict_types=1);

/**
 * Gemeinsamer Runner fuer die PHP-Integrationstests.
 *
 * Jeder Test laeuft in einem eigenen PHP-Prozess. Dadurch koennen die
 * eigenstaendigen Testskripte ihre Hilfsfunktionen weiterhin frei benennen,
 * Umgebungsvariablen aendern und temporaere HTTP-Server starten, ohne den
 * naechsten Test zu beeinflussen.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
const MUSEUM_TEST_HELPER = 'testumgebung.php';
const MUSEUM_TEST_SNAPSHOT = 'snapshot_restore.php';

function museum_test_runner_hilfe(): void
{
    fwrite(STDOUT, <<<TEXT
Museum-Archiv PHP-Integrationstests

Aufruf:
  php tests/run.php [Optionen]

Optionen:
  --filter=<text>       Nur Tests ausfuehren, deren Dateiname <text> enthaelt
  --include-snapshot    Snapshot-Restore-Test zusaetzlich ausfuehren
  --list                Gefundene Tests auflisten, aber nicht ausfuehren
  --help                Diese Hilfe anzeigen

Jeder Lauf baut die Testdatenbank museum_test und eine eigene Ablage neu auf.
Dafuer wird MUSEUM_TEST_DB_ROOT_PASS benoetigt. Die Entwicklungsdatenbank
museum_v2 und das Verzeichnis uploads/ bleiben unberuehrt. Der
Snapshot-Restore-Test ist wegen seiner Laufzeit standardmaessig ausgelassen.
TEXT);
}

/** @return array{filter: ?string, include_snapshot: bool, list: bool} */
function museum_test_runner_optionen(array $argumente): array
{
    $optionen = ['filter' => null, 'include_snapshot' => false, 'list' => false];

    foreach (array_slice($argumente, 1) as $argument) {
        if ($argument === '--help') {
            museum_test_runner_hilfe();
            exit(0);
        }
        if ($argument === '--list') {
            $optionen['list'] = true;
            continue;
        }
        if ($argument === '--include-snapshot') {
            $optionen['include_snapshot'] = true;
            continue;
        }
        if (str_starts_with($argument, '--filter=')) {
            $filter = trim(substr($argument, strlen('--filter=')));
            if ($filter === '') {
                throw new InvalidArgumentException('--filter darf nicht leer sein.');
            }
            $optionen['filter'] = $filter;
            continue;
        }

        throw new InvalidArgumentException('Unbekannte Option: ' . $argument);
    }

    return $optionen;
}

/** @return list<string> */
function museum_test_runner_dateien(string $verzeichnis, ?string $filter, bool $includeSnapshot): array
{
    $dateien = glob($verzeichnis . DIRECTORY_SEPARATOR . '*.php') ?: [];
    $dateien = array_values(array_filter(
        $dateien,
        static function (string $datei) use ($filter, $includeSnapshot): bool {
            $name = basename($datei);
            if ($name === MUSEUM_TEST_HELPER) {
                return false;
            }
            if (!$includeSnapshot && $name === MUSEUM_TEST_SNAPSHOT) {
                return false;
            }
            return $filter === null || stripos($name, $filter) !== false;
        }
    ));
    usort($dateien, static fn (string $a, string $b): int => strnatcasecmp(basename($a), basename($b)));
    return $dateien;
}

/** @return array{exit_code: int, stdout: string, stderr: string, duration: float} */
function museum_test_runner_ausfuehren(string $datei): array
{
    $stdoutDatei = tempnam(sys_get_temp_dir(), 'museum-test-out-');
    $stderrDatei = tempnam(sys_get_temp_dir(), 'museum-test-err-');
    if (!is_string($stdoutDatei) || !is_string($stderrDatei)) {
        throw new RuntimeException('Temporaere Ausgabedateien konnten nicht angelegt werden.');
    }

    $start = microtime(true);
    try {
        $prozess = proc_open(
            [PHP_BINARY, $datei],
            [
                0 => ['file', museum_test_runner_nullgeraet(), 'r'],
                1 => ['file', $stdoutDatei, 'w'],
                2 => ['file', $stderrDatei, 'w'],
            ],
            $pipes,
            dirname($datei)
        );
        if (!is_resource($prozess)) {
            throw new RuntimeException('Testprozess konnte nicht gestartet werden: ' . basename($datei));
        }
        $exitCode = proc_close($prozess);

        return [
            'exit_code' => $exitCode,
            'stdout' => (string) file_get_contents($stdoutDatei),
            'stderr' => (string) file_get_contents($stderrDatei),
            'duration' => microtime(true) - $start,
        ];
    } finally {
        @unlink($stdoutDatei);
        @unlink($stderrDatei);
    }
}

function museum_test_runner_nullgeraet(): string
{
    return PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
}

function museum_test_runner_ausgabe(string $ausgabe): void
{
    $ausgabe = trim($ausgabe);
    if ($ausgabe === '') {
        return;
    }
    foreach (preg_split('/\R/', $ausgabe) ?: [] as $zeile) {
        fwrite(STDOUT, '      ' . $zeile . PHP_EOL);
    }
}

try {
    $optionen = museum_test_runner_optionen($argv);
    $verzeichnis = __DIR__ . DIRECTORY_SEPARATOR . 'integration';
    $tests = museum_test_runner_dateien($verzeichnis, $optionen['filter'], $optionen['include_snapshot']);

    if ($tests === []) {
        throw new RuntimeException('Keine passenden Integrationstests gefunden.');
    }

    if ($optionen['list']) {
        foreach ($tests as $test) {
            fwrite(STDOUT, basename($test) . PHP_EOL);
        }
        exit(0);
    }

    // Die Tests laufen nie gegen die Entwicklungsdatenbank, sondern gegen eine
    // frisch aufgebaute Testdatenbank mit eigener Ablage.
    $rootPasswort = trim((string) getenv('MUSEUM_TEST_DB_ROOT_PASS'));
    if ($rootPasswort === '') {
        throw new RuntimeException('MUSEUM_TEST_DB_ROOT_PASS fehlt: Ohne Root-Zugang kann die Testdatenbank nicht aufgebaut werden.');
    }
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'testdatenbank.php';
    $umgebung = museum_testlauf_vorbereiten($rootPasswort);

    fwrite(STDOUT, sprintf(
        "PHP-Integrationssuite: %d Tests\nTestdatenbank %s neu aufgebaut, Ablage %s\n\n",
        count($tests), $umgebung['datenbank'], $umgebung['wurzel']
    ));
    $start = microtime(true);
    $bestanden = 0;
    $fehlgeschlagen = [];

    foreach ($tests as $test) {
        $name = basename($test);
        $ergebnis = museum_test_runner_ausfuehren($test);
        if ($ergebnis['exit_code'] === 0) {
            $bestanden++;
            fwrite(STDOUT, sprintf("PASS  %-38s %7.2f s\n", $name, $ergebnis['duration']));
            continue;
        }

        $fehlgeschlagen[] = $name;
        fwrite(STDOUT, sprintf("FAIL  %-38s %7.2f s (Exit %d)\n", $name, $ergebnis['duration'], $ergebnis['exit_code']));
        museum_test_runner_ausgabe($ergebnis['stdout']);
        museum_test_runner_ausgabe($ergebnis['stderr']);
    }

    $dauer = microtime(true) - $start;
    fwrite(STDOUT, PHP_EOL . sprintf(
        '%d bestanden, %d fehlgeschlagen, %.2f s',
        $bestanden,
        count($fehlgeschlagen),
        $dauer
    ) . PHP_EOL);

    if (!$optionen['include_snapshot']) {
        fwrite(STDOUT, "Snapshot-Restore ausgelassen (mit --include-snapshot aktivieren).\n");
    }
    if ($fehlgeschlagen !== []) {
        fwrite(STDOUT, 'Fehlgeschlagen: ' . implode(', ', $fehlgeschlagen) . PHP_EOL);
        exit(1);
    }
} catch (Throwable $fehler) {
    fwrite(STDERR, 'Test-Runner: ' . $fehler->getMessage() . PHP_EOL);
    exit(2);
}
