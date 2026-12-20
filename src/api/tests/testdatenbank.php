<?php
declare(strict_types=1);

/**
 * Eigene Testdatenbank und eigene Ablage fuer die Integrationstests.
 *
 * Die Tests liefen frueher gegen die Entwicklungsdatenbank museum_v2. Sobald
 * dort Demodaten oder eigene Erfassungen lagen, schlugen Tests mit festen
 * Kontrollsummen fehl. Schlimmer: Beilagen-Prueflaeufe im Ausfuehrungsmodus
 * haetten bei abweichendem Datenbestand fremde Dateien als verwaist in die
 * Quarantaene verschoben. Deshalb bekommt jeder Testlauf beides frisch:
 *
 * - die Datenbank museum_test, aufgebaut wie bei der Docker-Erstinstallation,
 * - eine eigene Projektwurzel (MUSEUM_PROJECT_ROOT) fuer uploads/ und backups/.
 */

require_once __DIR__ . '/../src/pdo.php';

const MUSEUM_TEST_DB = 'museum_test';
/** Die Browser-Suite hat eine eigene Umgebung, damit sie parallel zu den Integrationstests laufen kann. */
const MUSEUM_E2E_DB = 'museum_e2e';
const MUSEUM_TEST_SCHEMA = ['01_ddl.sql', '02_seed.sql', '03_verify.sql', '04_beilagen.sql'];

/** Bricht ab, wenn ein Test nicht in der isolierten Testumgebung laeuft. */
function museum_testlauf_pruefen(): void
{
    $wurzel = (string) getenv('MUSEUM_PROJECT_ROOT');
    $echt = realpath(dirname(__DIR__, 3));
    if (getenv('MUSEUM_DB_NAME') !== MUSEUM_TEST_DB || $wurzel === '' || !is_dir($wurzel . '/uploads')
        || realpath($wurzel) === $echt) {
        throw new RuntimeException('Test nur ueber tests/run.php: eigene Testdatenbank und Ablage fehlen.');
    }
}

/** Zerlegt ein SQL-Skript wie der mariadb-Client, inklusive DELIMITER-Bloecken. */
function museum_test_sql_anweisungen(string $sql): array
{
    $anweisungen = [];
    $delimiter = ';';
    $puffer = '';
    $laenge = strlen($sql);
    $zeilenanfang = true;
    for ($i = 0; $i < $laenge;) {
        if ($zeilenanfang && preg_match('/\G[ \t]*DELIMITER[ \t]+(\S+)[ \t]*(?:\r?\n|$)/Ai', $sql, $m, 0, $i)) {
            $delimiter = $m[1];
            $i += strlen($m[0]);
            continue;
        }
        $zeichen = $sql[$i];
        $naechstes = $sql[$i + 1] ?? '';
        if (($zeichen === '-' && $naechstes === '-' && preg_match('/\G--(?:\s|$)/A', $sql, $m, 0, $i)) || $zeichen === '#') {
            $ende = strpos($sql, "\n", $i);
            $i = $ende === false ? $laenge : $ende;
            continue;
        }
        if ($zeichen === '/' && $naechstes === '*') {
            $ende = strpos($sql, '*/', $i + 2);
            $i = $ende === false ? $laenge : $ende + 2;
            continue;
        }
        if ($zeichen === "'" || $zeichen === '"' || $zeichen === '`') {
            $start = $i++;
            while ($i < $laenge) {
                if ($sql[$i] === '\\' && $zeichen !== '`') { $i += 2; continue; }
                if ($sql[$i] === $zeichen) {
                    if (($sql[$i + 1] ?? '') === $zeichen) { $i += 2; continue; }
                    $i++;
                    break;
                }
                $i++;
            }
            $puffer .= substr($sql, $start, $i - $start);
            $zeilenanfang = false;
            continue;
        }
        if (substr_compare($sql, $delimiter, $i, strlen($delimiter)) === 0) {
            if (trim($puffer) !== '') { $anweisungen[] = trim($puffer); }
            $puffer = '';
            $i += strlen($delimiter);
            continue;
        }
        $puffer .= $zeichen;
        $zeilenanfang = $zeichen === "\n";
        $i++;
    }
    if (trim($puffer) !== '') { $anweisungen[] = trim($puffer); }
    return $anweisungen;
}

function museum_test_sql_ausfuehren(PDO $pdo, string $sql): void
{
    foreach (museum_test_sql_anweisungen($sql) as $anweisung) {
        $stmt = $pdo->query($anweisung);
        // CALL und Pruefprozeduren liefern Ergebnismengen, die abgeholt werden muessen.
        do {
            if ($stmt->columnCount() > 0) { $stmt->fetchAll(); }
        } while ($stmt->nextRowset());
        $stmt->closeCursor();
    }
}

function museum_test_verzeichnis_leeren(string $verzeichnis): void
{
    if (is_link($verzeichnis) || !is_dir($verzeichnis)) { return; }
    $eintraege = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($verzeichnis, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($eintraege as $eintrag) {
        $eintrag->isDir() && !$eintrag->isLink() ? rmdir($eintrag->getPathname()) : unlink($eintrag->getPathname());
    }
    rmdir($verzeichnis);
}

/**
 * Baut Testdatenbank und Testablage neu auf und setzt die Umgebung fuer die
 * Testprozesse. Beides bleibt nach dem Lauf zur Fehlersuche stehen.
 *
 * @return array{datenbank: string, wurzel: string}
 */
function museum_testlauf_vorbereiten(
    string $rootPasswort,
    string $datenbank = MUSEUM_TEST_DB,
    ?string $wurzel = null,
): array {
    // Nur die reservierten Testnamen: Ein DROP DATABASE darf nie museum_v2 treffen.
    if (!in_array($datenbank, [MUSEUM_TEST_DB, MUSEUM_E2E_DB], true)) {
        throw new InvalidArgumentException('Keine Testdatenbank: ' . $datenbank);
    }
    $wurzel ??= sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum-testlauf';
    if (!str_starts_with($wurzel, sys_get_temp_dir() . DIRECTORY_SEPARATOR)) {
        throw new InvalidArgumentException('Die Testablage muss im Temp-Verzeichnis liegen: ' . $wurzel);
    }
    $config = museum_database_config();
    $optionen = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    $server = 'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';charset=utf8mb4';
    $root = new PDO($server, 'root', $rootPasswort, $optionen);
    $root->exec('DROP DATABASE IF EXISTS `' . $datenbank . '`');
    $root->exec('CREATE DATABASE `' . $datenbank . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $hosts = $root->prepare('SELECT Host FROM mysql.user WHERE User = ?');
    $hosts->execute([$config['user']]);
    $hosts = $hosts->fetchAll(PDO::FETCH_COLUMN);
    if ($hosts === []) {
        throw new RuntimeException('Datenbankbenutzer ' . $config['user'] . ' existiert nicht.');
    }
    foreach ($hosts as $host) {
        $root->exec('GRANT ALL PRIVILEGES ON `' . $datenbank . '`.* TO '
            . $root->quote($config['user']) . '@' . $root->quote($host));
    }
    $root->exec('USE `' . $datenbank . '`');
    foreach (MUSEUM_TEST_SCHEMA as $datei) {
        museum_test_sql_ausfuehren($root, (string) file_get_contents(__DIR__ . '/../../database/v2/' . $datei));
    }

    museum_test_verzeichnis_leeren($wurzel);
    if (!mkdir($wurzel . '/uploads', 0700, true)) {
        throw new RuntimeException('Testablage konnte nicht angelegt werden: ' . $wurzel);
    }
    putenv('MUSEUM_DB_NAME=' . $datenbank);
    putenv('MUSEUM_PROJECT_ROOT=' . $wurzel);
    return ['datenbank' => $datenbank, 'wurzel' => $wurzel];
}
