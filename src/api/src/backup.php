<?php
declare(strict_types=1);

/**
 * Backup-Utilities für Museum-Archiv
 *
 * Funktionen zum Erstellen von vollständigen Backups (SQL + Medien)
 */

/**
 * Bringt Views in eine Reihenfolge, in der jede erst nach den Views entsteht,
 * die sie verwendet. v_exponat_unvollstaendig baut auf v_exponat_detailzeile
 * auf - in der falschen Reihenfolge scheitert der Import.
 *
 * @param array<string, string> $definitions View-Name => CREATE VIEW
 * @return list<string> View-Namen in Erzeugungsreihenfolge
 */
function museum_backup_sort_views(array $definitions): array
{
    $names = array_keys($definitions);
    $sorted = [];
    $offen = $names;

    // Wiederholte Durchlaeufe, bis keine View mehr platziert werden kann.
    // Das ist bei einer Handvoll Views guenstiger als ein echter Graph und
    // bricht bei einem Zyklus nicht endlos ab.
    while ($offen !== []) {
        $fortschritt = false;
        foreach ($offen as $index => $name) {
            $abhaengig = false;
            foreach ($offen as $anderer) {
                if ($anderer !== $name && preg_match('/\b' . preg_quote($anderer, '/') . '\b/', $definitions[$name]) === 1) {
                    $abhaengig = true;
                    break;
                }
            }
            if (!$abhaengig) {
                $sorted[] = $name;
                unset($offen[$index]);
                $fortschritt = true;
            }
        }
        $offen = array_values($offen);
        if (!$fortschritt) {
            // Zyklus oder unaufloesbarer Fall: Rest unveraendert anhaengen.
            foreach ($offen as $name) {
                $sorted[] = $name;
            }
            break;
        }
    }

    return $sorted;
}

/**
 * Generiert SQL-Export als String.
 *
 * Tabellen und Views werden getrennt behandelt: eine View hat keine eigenen
 * Daten, aber eine Definition, die nach den Tabellen entstehen muss. Ein Dump
 * ohne die vier Pruef-Views laesst sich zwar importieren, ergibt aber eine
 * funktionsunfaehige Anwendung - der Abschluss-Validator liest
 * v_exponat_unvollstaendig.
 */
/**
 * Fuehrt eine Leseaufgabe auf einem festgehaltenen Stand der Datenbank aus.
 *
 * Ohne gemeinsamen Lesestand kann waehrend des Exports jemand speichern - dann
 * steht das Exponat aus einer Sekunde in der Sicherung, seine Bewertung aber
 * aus der naechsten. Der Import laeuft durch, das Ergebnis waere trotzdem
 * falsch. WITH CONSISTENT SNAPSHOT friert den Lesestand ein; das blockiert
 * keinen Schreibzugriff, sondern blendet ihn nur aus.
 *
 * Verschachtelte Aufrufe teilen sich den aeusseren Snapshot. Das ist keine
 * Bequemlichkeit, sondern noetig: Ein zweites START TRANSACTION loest in
 * MariaDB ein implizites COMMIT aus und ersetzt den Lesestand des aeusseren
 * Aufrufs stillschweigend durch einen neuen.
 *
 * Bewusst nicht ueber PDO::beginTransaction() - das kennt den Zusatz WITH
 * CONSISTENT SNAPSHOT nicht. Der PDO-MySQL-Treiber erkennt die per exec()
 * begonnene Transaktion trotzdem, inTransaction() meldet sie zuverlaessig.
 * Deshalb auch das eigene ROLLBACK: gelesen wird ohnehin nur.
 *
 * @template T
 * @param callable(PDO): T $arbeit
 * @return T
 */
function museum_backup_mit_snapshot(PDO $pdo, callable $arbeit): mixed
{
    $eigener = !$pdo->inTransaction();
    if ($eigener) {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    }

    try {
        return $arbeit($pdo);
    } finally {
        if ($eigener) {
            $pdo->exec('ROLLBACK');
        }
    }
}

function museum_backup_generate_sql(PDO $pdo): string
{
    return museum_backup_mit_snapshot($pdo, museum_backup_dump_sql(...));
}

/** Der eigentliche Dump. Erwartet einen bereits festgelegten Lesestand. */
function museum_backup_dump_sql(PDO $pdo): string
{
    $output = '';
    $output .= "-- Museum-Archiv Datenbankexport\n";
    $output .= "-- Erstellt am: " . date('c') . "\n\n";
    $output .= "SET FOREIGN_KEY_CHECKS=0;\n";
    $output .= "SET NAMES utf8mb4;\n\n";

    $tables = [];
    $views = [];
    foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
        $name = (string) ($row[0] ?? '');
        if ($name === '') {
            continue;
        }
        if (strtoupper((string) ($row[1] ?? '')) === 'VIEW') {
            $views[] = $name;
        } else {
            $tables[] = $name;
        }
    }

    // Views zuerst entfernen: sie haengen an den Tabellen, die gleich neu
    // entstehen.
    foreach ($views as $view) {
        $output .= "DROP VIEW IF EXISTS `" . $view . "`;\n";
    }
    if ($views !== []) {
        $output .= "\n";
    }

    // Generierte Spalten berechnet MariaDB beim Import selbst.
    $generated = [];
    $columns = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND IS_GENERATED = 'ALWAYS'");
    foreach ($columns->fetchAll(PDO::FETCH_NUM) as [$table, $column]) {
        $generated[$table][$column] = true;
    }

    foreach ($tables as $table) {
        $quoted = '`' . str_replace('`', '``', $table) . '`';

        $stmt = $pdo->query('SHOW CREATE TABLE ' . $quoted);
        $createRow = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        $createSql = is_array($createRow) ? ($createRow['Create Table'] ?? '') : '';
        if ($createSql === '') {
            continue;
        }
        $output .= "DROP TABLE IF EXISTS `" . $table . "`;\n";
        $output .= $createSql . ";\n\n";

        $stmt = $pdo->query('SELECT * FROM ' . $quoted);
        if (!$stmt) {
            continue;
        }
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cols = [];
            $vals = [];
            foreach ($row as $col => $val) {
                if (isset($generated[$table][$col])) {
                    continue;
                }
                $cols[] = '`' . str_replace('`', '``', (string) $col) . '`';
                $vals[] = $val === null ? 'NULL' : $pdo->quote((string) $val);
            }

            if ($cols === []) {
                continue;
            }
            $output .= "INSERT INTO `" . $table . "` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        $output .= "\n";
    }

    $definitions = [];
    foreach ($views as $view) {
        $stmt = $pdo->query('SHOW CREATE VIEW `' . str_replace('`', '``', $view) . '`');
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        $definition = is_array($row) ? (string) ($row['Create View'] ?? '') : '';
        if ($definition !== '') {
            // DEFINER faellt weg: beim Import existiert das Konto der
            // Quellinstanz in der Regel nicht.
            $definitions[$view] = (string) preg_replace(
                '/DEFINER=`[^`]*`@`[^`]*`\s*/',
                '',
                $definition
            );
        }
    }
    foreach (museum_backup_sort_views($definitions) as $view) {
        $output .= $definitions[$view] . ";\n\n";
    }

    $output .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $output;
}

/**
 * Die Sicherung ist unvollstaendig und wurde verworfen.
 *
 * Traegt die fehlenden Objekte mit, damit der Endpunkt sie melden kann -
 * als internal_server_error waere der eigentliche Befund verloren.
 */
final class MuseumBackupUnvollstaendigException extends RuntimeException
{
    /** @param list<string> $fehlend */
    public function __construct(public readonly array $fehlend)
    {
        parent::__construct('Sicherung ist unvollstaendig, es fehlen: ' . implode(', ', $fehlend));
    }
}

/**
 * Prueft einen erzeugten Dump gegen die Quelldatenbank.
 *
 * Ein Backup, das niemand prueft, ist kein Backup - der Fehler faellt sonst
 * erst auf, wenn man es braucht. Geprueft wird gegen den Ist-Zustand der
 * Datenbank, nicht gegen eine fest verdrahtete Liste: eine neue Tabelle soll
 * die Pruefung mitnehmen, ohne dass hier jemand nachtraegt.
 *
 * @return array{vollstaendig: bool, fehlend: list<string>, tabellen: int, views: int, bytes: int}
 */
function museum_backup_verify_sql(PDO $pdo, string $sql): array
{
    $tabellen = [];
    $views = [];
    foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $zeile) {
        $name = (string) ($zeile[0] ?? '');
        if ($name === '') {
            continue;
        }
        if (strtoupper((string) ($zeile[1] ?? '')) === 'VIEW') {
            $views[] = $name;
        } else {
            $tabellen[] = $name;
        }
    }

    $fehlend = [];
    foreach ($tabellen as $tabelle) {
        if (!str_contains($sql, 'CREATE TABLE `' . $tabelle . '`')) {
            $fehlend[] = $tabelle;
        }
    }
    // Views muessen mit: ein Dump ohne die Pruef-Views importiert zwar, laesst
    // aber Prueflisten und Wertbericht danach ins Leere laufen.
    foreach ($views as $view) {
        $pattern = '/^CREATE\h+(?:ALGORITHM\h*=\h*\w+\h+)?(?:SQL SECURITY (?:DEFINER|INVOKER)\h+)?VIEW `'
            . preg_quote($view, '/') . '`\h+AS\h+/mi';
        if (!preg_match($pattern, $sql)) {
            $fehlend[] = $view . ' (View)';
        }
    }

    return [
        'vollstaendig' => $fehlend === [],
        'fehlend' => $fehlend,
        'tabellen' => count($tabellen),
        'views' => count($views),
        'bytes' => strlen($sql),
    ];
}

/**
 * Die Beilagen, deren Datei im Archiv liegen muss.
 *
 * Soft geloeschte Zeilen zaehlen nicht - ihre Datei ist bereits weggeraeumt.
 * Ebenso wenig die vom Reparaturjob als datei_fehlt markierten: dort ist der
 * Verlust schon bekannt und festgehalten, die Sicherung soll ihn nicht erneut
 * als eigenen Fehler melden.
 *
 * @return list<string> Pfade relativ zu uploads/
 */
function museum_backup_aktive_beilagen(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT relativer_pfad, dateiname FROM exponat_beilage '
        . 'WHERE deleted_at IS NULL AND datei_fehlt = 0'
    );

    $pfade = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $zeile) {
        $verzeichnis = trim((string) $zeile['relativer_pfad'], '/');
        $dateiname = (string) $zeile['dateiname'];
        if ($dateiname === '') {
            continue;
        }
        $pfade[] = ($verzeichnis === '' ? '' : $verzeichnis . '/') . $dateiname;
    }

    return $pfade;
}

/**
 * Welche der erwarteten Beilagen fehlen im Archiv?
 *
 * Bekommt die Liste uebergeben, statt sie selbst zu lesen: Sie muss aus
 * demselben Lesestand stammen wie database.sql, sonst vergleicht die Pruefung
 * zwei verschiedene Zeitpunkte miteinander.
 *
 * @param list<string> $erwartet Pfade relativ zu uploads/
 * @return list<string> Pfade relativ zu uploads/
 */
function museum_backup_fehlende_beilagen(array $erwartet, ZipArchive $zip): array
{
    $fehlend = [];
    foreach ($erwartet as $pfad) {
        if ($zip->locateName('uploads/' . $pfad) === false) {
            $fehlend[] = $pfad;
        }
    }

    return $fehlend;
}

/**
 * Fügt Verzeichnis rekursiv zu ZIP hinzu
 *
 * @param ZipArchive $zip ZIP-Archive
 * @param string $sourcePath Absoluter Pfad zum Quellverzeichnis
 * @param string $zipPath Pfad im ZIP (z.B. 'uploads/')
 */
function museum_backup_add_directory_to_zip(ZipArchive $zip, string $sourcePath, string $zipPath): int
{
    $count = 0;

    if (!is_dir($sourcePath)) {
        return 0;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourcePath, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $itemPath = $item->getPathname();
        $relativePath = substr($itemPath, strlen($sourcePath) + 1);
        $relativePath = str_replace('\\', '/', $relativePath);

        // Technischer, jederzeit neu erzeugbarer Wartungsfortschritt ist kein
        // Bestandteil eines fachlichen Backups. Insbesondere die Lockdatei
        // darf bei einem Restore keinen scheinbar laufenden Job hinterlassen.
        if (
            $relativePath === '.cache'
            || str_starts_with($relativePath, '.cache/')
            || $relativePath === '.wartung-cursor.json'
            || $relativePath === '.wartung-cursor.lock'
            || preg_match('/^\.wartung-cursor\.json\.[0-9a-f]+\.tmp$/', $relativePath)
            || $relativePath === '.wartung-cursor.progress.json'
            || preg_match('/^\.wartung-cursor\.progress\.json\.[0-9a-f]+\.tmp$/', $relativePath)
            || $relativePath === '.quarantaene-inventar.json'
            || $relativePath === '.quarantaene-inventar.lock'
            || $relativePath === '.quarantaene-inventar.generation'
            || preg_match('/^\.quarantaene-inventar\.(?:json|generation)\.[0-9a-f]+\.tmp$/', $relativePath)
        ) {
            continue;
        }

        if ($item->isDir()) {
            $zip->addEmptyDir($zipPath . $relativePath);
            continue;
        }

        // Rueckgabewert pruefen: Eine nicht lesbare Datei meldet ZipArchive
        // mit false. Wer den Zaehler trotzdem erhoeht, meldet am Ende eine
        // Dateizahl, die im Archiv nicht steht.
        if ($zip->addFile($itemPath, $zipPath . $relativePath) === false) {
            throw new RuntimeException('Beilage konnte nicht gesichert werden: ' . $relativePath);
        }
        $count++;
    }

    return $count;
}

/**
 * Erstellt vollständiges Backup (SQL + Medien) als ZIP
 *
 * @param PDO $pdo Datenbankverbindung
 * @param string $uploadsPath Absoluter Pfad zum uploads-Ordner
 * @param bool $includeUploads Ob Uploads im ZIP enthalten sein sollen
 * @return array{path: string, size: int, files: int, beilagen_erwartet: int, beilagen_fehlend: list<string>} Backup-Info
 * @throws RuntimeException Bei Fehler
 */
function museum_backup_create_full(PDO $pdo, string $uploadsPath, bool $includeUploads = true): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive extension not available');
    }

    $zip = new ZipArchive();
    $timestamp = date('Ymd_His');
    $tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_backup_' . $timestamp . '_' . bin2hex(random_bytes(4)) . '.zip';

    $result = $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($result !== true) {
        throw new RuntimeException('Failed to create ZIP archive: ' . $result);
    }

    try {
        // Ein Lesestand fuer den ganzen Vorgang: database.sql, die Pruefung
        // und die Liste der erwarteten Beilagen stammen aus demselben
        // Augenblick. Getrennt gelesen koennten sie verschiedene Staende
        // zeigen, sobald jemand waehrend der Sicherung eine Beilage anlegt
        // oder loescht - die Pruefung verglich dann zwei Zeitpunkte
        // miteinander.
        [$sqlContent, $pruefung, $erwarteteBeilagen] = museum_backup_mit_snapshot(
            $pdo,
            static function (PDO $pdo): array {
                $sql = museum_backup_generate_sql($pdo);
                return [$sql, museum_backup_verify_sql($pdo, $sql), museum_backup_aktive_beilagen($pdo)];
            }
        );

        // 1. SQL-Export hinzufügen
        if (!$pruefung['vollstaendig']) {
            throw new MuseumBackupUnvollstaendigException($pruefung['fehlend']);
        }
        if ($zip->addFromString('database.sql', $sqlContent) === false) {
            throw new RuntimeException('database.sql konnte nicht ins Archiv geschrieben werden');
        }

        // 2. Beilagen hinzufuegen
        $fileCount = 0;
        $fehlendeBeilagen = [];
        if ($includeUploads) {
            $fileCount = is_dir($uploadsPath)
                ? museum_backup_add_directory_to_zip($zip, $uploadsPath, 'uploads/')
                : 0;
            $fehlendeBeilagen = museum_backup_fehlende_beilagen($erwarteteBeilagen, $zip);

            // Eine blosse Dateizaehlung genuegt hier nicht: Unter uploads/
            // liegt auch das Journal des Beilagenpruefers. Es allein wuerde
            // eine Sicherung ohne eine einzige Beilage als vollstaendig
            // durchgehen lassen. Verglichen wird deshalb Pfad fuer Pfad.
            //
            // Fehlt jede erwartete Datei, stimmt der Pfad nicht - dann ist die
            // "Vollsicherung" eine Sicherung ohne die Dateien, die sie
            // verspricht, und das darf nicht stillschweigend durchgehen.
            // Einzelne Fehlstellen brechen dagegen nicht ab: dort ist die
            // Datei schon vor der Sicherung verloren gegangen, und eine
            // Sicherung zu verweigern macht das nicht besser. Sie werden in
            // der README benannt.
            $anzahlErwartet = count($erwarteteBeilagen);
            if ($anzahlErwartet > 0 && count($fehlendeBeilagen) === $anzahlErwartet) {
                throw new RuntimeException(
                    'Keine der ' . $anzahlErwartet . ' erfassten Beilagen gesichert - erwartet unter: '
                    . $uploadsPath
                );
            }
        }

        // 3. README hinzufügen - zuletzt, weil sie den Befund zu den Beilagen
        //    mit aufnimmt.
        $readme = "Museum-Archiv - Sicherung\n";
        $readme .= "=========================\n\n";
        $readme .= "Erstellt: " . date('c') . "\n\n";
        $readme .= "Inhalt\n";
        $readme .= "------\n";
        $readme .= "  database.sql  Datenbank: " . $pruefung['tabellen'] . " Tabellen, "
            . $pruefung['views'] . " Views.\n";
        $readme .= "                Beim Erstellen geprueft: jede Tabelle und jede View\n";
        $readme .= "                der Quelldatenbank ist enthalten.\n";
        if ($includeUploads) {
            $readme .= "  uploads/      " . (count($erwarteteBeilagen) - count($fehlendeBeilagen))
                . " von " . count($erwarteteBeilagen) . " erfassten Beilagen.\n";
            if ($fehlendeBeilagen !== []) {
                $readme .= "\nFEHLENDE DATEIEN\n";
                $readme .= "----------------\n";
                $readme .= "Zu diesen Beilagen gibt es einen Eintrag in der Datenbank, aber keine\n";
                $readme .= "Datei auf dem Server. Sie fehlen auch in dieser Sicherung:\n";
                foreach ($fehlendeBeilagen as $pfad) {
                    $readme .= "  " . $pfad . "\n";
                }
            }
            $readme .= "\n";
        } else {
            $readme .= "  uploads/      NICHT enthalten. Die Beilagen liegen nicht auf diesem\n";
            $readme .= "                Server, sondern im eingerichteten Fernspeicher (WebDAV).\n";
            $readme .= "                Diese Sicherung deckt sie nicht ab - sie muessen dort\n";
            $readme .= "                getrennt gesichert werden.\n\n";
        }
        $readme .= "Wiederherstellung\n";
        $readme .= "-----------------\n";
        $readme .= "1. ZIP entpacken.\n";
        $readme .= "2. database.sql in eine leere Datenbank einspielen. Beim Webhoster ueber\n";
        $readme .= "   phpMyAdmin (Reiter Importieren), lokal mit:\n";
        $readme .= "     mariadb -u BENUTZER -p DATENBANKNAME < database.sql\n";
        $readme .= "   Das Skript loescht die enthaltenen Tabellen vorab - ein Einspielen in\n";
        $readme .= "   eine Datenbank mit anderen Daten ueberschreibt diese.\n";
        if ($includeUploads) {
            $readme .= "3. Den Ordner uploads/ in das Verzeichnis der Anwendung kopieren,\n";
            $readme .= "   neben api/ und index.html.\n";
        } else {
            $readme .= "3. Die Beilagen aus dem Fernspeicher zurueckholen.\n";
        }
        $readme .= "4. In config/ die Zugangsdaten eintragen - sie sind aus gutem Grund\n";
        $readme .= "   nicht Teil dieser Sicherung.\n";
        if ($zip->addFromString('README.txt', $readme) === false) {
            throw new RuntimeException('README.txt konnte nicht ins Archiv geschrieben werden');
        }

        if ($zip->close() === false) {
            throw new RuntimeException('Das Archiv konnte nicht geschrieben werden');
        }

        $size = filesize($tmpFile);
        if ($size === false) {
            throw new RuntimeException('Failed to get backup file size');
        }

        return [
            'path' => $tmpFile,
            'size' => $size,
            'files' => $fileCount,
            'beilagen_erwartet' => count($erwarteteBeilagen),
            'beilagen_fehlend' => $fehlendeBeilagen,
        ];
    } catch (Throwable $e) {
        $zip->close();
        if (file_exists($tmpFile)) {
            @unlink($tmpFile);
        }
        throw $e;
    }
}

/**
 * Streamt Datei zum Client und löscht sie danach
 */
function museum_backup_stream_and_cleanup(string $filePath, string $downloadName): void
{
    if (!file_exists($filePath)) {
        throw new RuntimeException('Backup file not found');
    }

    $size = filesize($filePath);
    if ($size === false) {
        throw new RuntimeException('Failed to get file size');
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . $size);
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: no-cache');

    $handle = fopen($filePath, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Failed to open backup file');
    }

    $readError = false;
    try {
        while (!feof($handle)) {
            $chunk = fread($handle, 8192);
            if ($chunk === false) {
                $readError = true;
                break;
            }
            echo $chunk;
            if (connection_aborted()) {
                break;
            }
            flush();
        }
    } finally {
        fclose($handle);
        @unlink($filePath);
    }

    if ($readError) {
        throw new RuntimeException('Failed to read backup file');
    }
}
