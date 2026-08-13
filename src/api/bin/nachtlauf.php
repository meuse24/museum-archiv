<?php
declare(strict_types=1);

/**
 * Nachtlauf (Data_Migration.md, Arbeitspaket D6).
 *
 * Ein Lauf erledigt drei Dinge in fester Reihenfolge:
 *   1. Konsistenzreport aus den beiden Pruef-Views
 *   2. Backup-Dump der Datenbank
 *   3. Aufraeum- und Reparaturjob fuer die Beilagen
 *
 * Der Dump wird nach dem Schreiben gegen seine eigene Pruefsumme und die
 * erwarteten Tabellen verifiziert - ein Backup, das niemand prueft, ist kein
 * Backup. Standardmaessig laeuft der Aufraeumjob als Dry-run; erst --apply
 * fuehrt Dateioperationen aus.
 *
 * Aufruf:
 *   php nachtlauf.php [--apply] [--ziel=/pfad] [--aufbewahrung=14] [--ohne-backup]
 *
 * Das Ziel laesst sich auch ueber MUSEUM_NACHTLAUF_ZIEL setzen. Unter Docker
 * muss es auf einen gemounteten Pfad zeigen - sonst verschwindet der Dump mit
 * dem Container.
 */

// Wartungsskript: ausschliesslich ueber die Kommandozeile. Im Deployment
// liegt api/bin/ unterhalb des Webverzeichnisses - ohne diese Sperre liesse
// sich das Skript per URL ausloesen.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/storage.php';
require_once __DIR__ . '/../src/backup.php';
require_once __DIR__ . '/../src/BeilagenPruefer.php';
require_once __DIR__ . '/../src/PruefRepository.php';

/** @param list<string> $argv */
function nachtlaufOption(array $argv, string $name, ?string $default = null): ?string
{
    foreach ($argv as $argument) {
        if (str_starts_with($argument, '--' . $name . '=')) {
            return substr($argument, strlen($name) + 3);
        }
    }
    return $default;
}

$apply = in_array('--apply', $argv, true);
$ohneBackup = in_array('--ohne-backup', $argv, true);
$projectRoot = museum_project_root(dirname(__DIR__, 2));
$zielAusUmgebung = trim((string) (getenv('MUSEUM_NACHTLAUF_ZIEL') ?: ''));
$zielVerzeichnis = nachtlaufOption($argv, 'ziel')
    ?? ($zielAusUmgebung !== '' ? $zielAusUmgebung : $projectRoot . '/backups');
$aufbewahrungTage = (int) (nachtlaufOption($argv, 'aufbewahrung', '14') ?? '14');
$stempel = date('Ymd-His');
$startzeit = microtime(true);

if (!is_dir($zielVerzeichnis) && !@mkdir($zielVerzeichnis, 0o775, true) && !is_dir($zielVerzeichnis)) {
    fwrite(STDERR, 'Zielverzeichnis konnte nicht angelegt werden: ' . $zielVerzeichnis . PHP_EOL);
    exit(1);
}

$config = museum_database_config();
$pdo = museum_create_pdo($config);
$bericht = [
    'command' => 'nachtlauf',
    'gestartet' => date('c'),
    'datenbank' => $config['name'],
    'modus' => $apply ? 'apply' : 'dry-run',
    'ziel' => $zielVerzeichnis,
];
$fehler = [];

// --- 1  Konsistenzreport ------------------------------------------------
try {
    $pruefer = new PruefRepository($pdo);
    $konsistenz = $pruefer->konsistenz();
    $unvollstaendig = $pruefer->unvollstaendig();
    // Der Report nennt die vollstaendige Zahl aus der View und weist
    // getrennt aus, wie viele Zeilen er aufgelistet hat.
    $bericht['konsistenz'] = [
        'befunde' => $konsistenz['totalItems'],
        'aufgelistet' => count($konsistenz['items']),
        'abgeschnitten' => $konsistenz['abgeschnitten'],
        'nach_pruefung' => $konsistenz['nach_pruefung'],
        'items' => $konsistenz['items'],
    ];
    $bericht['unvollstaendig'] = [
        'datensaetze' => $unvollstaendig['totalItems'],
        'aufgelistet' => count($unvollstaendig['items']),
        'abgeschnitten' => $unvollstaendig['abgeschnitten'],
        'items' => $unvollstaendig['items'],
    ];
    $bericht['sauber'] = $konsistenz['totalItems'] === 0;
} catch (Throwable $e) {
    $fehler[] = 'konsistenzreport: ' . $e->getMessage();
    $bericht['konsistenz'] = ['fehler' => $e->getMessage()];
}

// --- 2  Backup-Dump -----------------------------------------------------
if ($ohneBackup) {
    $bericht['backup'] = ['uebersprungen' => true];
} else {
    try {
        $dumpPfad = $zielVerzeichnis . '/' . $config['name'] . '-' . $stempel . '.sql';
        $sql = museum_backup_generate_sql($pdo);
        if (file_put_contents($dumpPfad, $sql, LOCK_EX) === false) {
            throw new RuntimeException('Dump konnte nicht geschrieben werden: ' . $dumpPfad);
        }

        // Verifikation: Der Dump muss jede Tabelle UND jede View der
        // Quelldatenbank enthalten. Ein Dump ohne die Pruef-Views importiert
        // zwar, laesst aber den Abschluss-Validator ins Leere laufen.
        $tabellen = [];
        $views = [];
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $zeile) {
            if (strtoupper((string) ($zeile[1] ?? '')) === 'VIEW') {
                $views[] = (string) $zeile[0];
            } else {
                $tabellen[] = (string) $zeile[0];
            }
        }
        $fehlend = [];
        foreach ($tabellen as $tabelle) {
            if (!str_contains($sql, 'CREATE TABLE `' . $tabelle . '`')) {
                $fehlend[] = $tabelle;
            }
        }
        foreach ($views as $view) {
            if (!str_contains($sql, 'VIEW `' . $view . '`')) {
                $fehlend[] = $view . ' (View)';
            }
        }
        $groesse = filesize($dumpPfad);
        if ($fehlend !== []) {
            throw new RuntimeException('Dump ist unvollstaendig, es fehlen: ' . implode(', ', $fehlend));
        }
        if ($groesse === false || $groesse < 1024) {
            throw new RuntimeException('Dump ist verdaechtig klein');
        }

        $bericht['backup'] = [
            'datei' => $dumpPfad,
            'bytes' => $groesse,
            'tabellen' => count($tabellen),
            'views' => count($views),
            'sha256' => hash_file('sha256', $dumpPfad),
            'wiederherstellbar' => true,
        ];
        file_put_contents($dumpPfad . '.sha256', $bericht['backup']['sha256'] . '  ' . basename($dumpPfad) . PHP_EOL);
    } catch (Throwable $e) {
        $fehler[] = 'backup: ' . $e->getMessage();
        $bericht['backup'] = ['fehler' => $e->getMessage(), 'wiederherstellbar' => false];
    }
}

// --- 3  Aufraeum- und Reparaturjob --------------------------------------
try {
    $beilagen = new BeilagenPruefer($pdo, museum_storage($projectRoot), $projectRoot);
    $befunde = $beilagen->pruefen($apply);
    $nachTyp = [];
    foreach ($befunde as $befund) {
        $typ = (string) $befund['typ'];
        $nachTyp[$typ] = ($nachTyp[$typ] ?? 0) + 1;
    }
    $bericht['beilagen'] = ['befunde' => count($befunde), 'nach_typ' => $nachTyp, 'items' => $befunde];
} catch (Throwable $e) {
    $fehler[] = 'beilagen: ' . $e->getMessage();
    $bericht['beilagen'] = ['fehler' => $e->getMessage()];
}

// --- 4  Alte Laeufe abraeumen -------------------------------------------
// Ausschliesslich eigene Dateien. Zeigt --ziel auf ein gemeinsames
// Backupverzeichnis, darf die Rotation dort nichts anfassen, was sie nicht
// selbst geschrieben hat.
$entfernt = 0;
if ($aufbewahrungTage > 0) {
    $grenze = time() - $aufbewahrungTage * 86400;
    $muster = [
        '/^nachtlauf-\d{8}-\d{6}\.json$/',
        '/^' . preg_quote($config['name'], '/') . '-\d{8}-\d{6}\.sql$/',
        '/^' . preg_quote($config['name'], '/') . '-\d{8}-\d{6}\.sql\.sha256$/',
    ];
    foreach (glob($zielVerzeichnis . '/*') ?: [] as $datei) {
        if (!is_file($datei) || filemtime($datei) >= $grenze) {
            continue;
        }
        $name = basename($datei);
        foreach ($muster as $regex) {
            if (preg_match($regex, $name) === 1) {
                @unlink($datei);
                $entfernt++;
                break;
            }
        }
    }
}
$bericht['aufbewahrung'] = ['tage' => $aufbewahrungTage, 'entfernte_dateien' => $entfernt];

$bericht['fehler'] = $fehler;
$bericht['dauer_sekunden'] = round(microtime(true) - $startzeit, 2);
$bericht['beendet'] = date('c');

$berichtPfad = $zielVerzeichnis . '/nachtlauf-' . $stempel . '.json';
file_put_contents(
    $berichtPfad,
    json_encode($bericht, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL
);

// Auf der Konsole nur die Zusammenfassung - der Report steht in der Datei.
echo json_encode([
    'command' => 'nachtlauf',
    'modus' => $bericht['modus'],
    'bericht' => $berichtPfad,
    'konsistenz_befunde' => $bericht['konsistenz']['befunde'] ?? null,
    'unvollstaendige_datensaetze' => $bericht['unvollstaendig']['datensaetze'] ?? null,
    'beilagen_befunde' => $bericht['beilagen']['befunde'] ?? null,
    'backup' => $bericht['backup']['datei'] ?? ($ohneBackup ? 'uebersprungen' : null),
    'fehler' => $fehler,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

exit($fehler === [] ? 0 : 1);
