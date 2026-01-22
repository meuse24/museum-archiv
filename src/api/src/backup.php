<?php
declare(strict_types=1);

/**
 * Backup-Utilities für Museum-Archiv
 *
 * Funktionen zum Erstellen von vollständigen Backups (SQL + Medien)
 */

/**
 * Generiert SQL-Export als String
 */
function museum_backup_generate_sql(PDO $pdo): string
{
    $output = '';
    $output .= "-- Museum-Archiv Datenbankexport\n";
    $output .= "-- Erstellt am: " . date('c') . "\n\n";
    $output .= "SET FOREIGN_KEY_CHECKS=0;\n";
    $output .= "SET NAMES utf8mb4;\n\n";

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $table = (string) $table;
        if ($table === '') {
            continue;
        }

        // CREATE TABLE Statement
        $stmt = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
        $createRow = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        $createSql = is_array($createRow) ? ($createRow['Create Table'] ?? '') : '';
        if ($createSql !== '') {
            $output .= "DROP TABLE IF EXISTS `" . $table . "`;\n";
            $output .= $createSql . ";\n\n";
        }

        // INSERT Statements
        $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`');
        if (!$stmt) {
            continue;
        }

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cols = [];
            $vals = [];
            foreach ($row as $col => $val) {
                $cols[] = '`' . str_replace('`', '``', (string) $col) . '`';
                if ($val === null) {
                    $vals[] = 'NULL';
                } else {
                    $vals[] = $pdo->quote((string) $val);
                }
            }

            if ($cols === []) {
                continue;
            }
            $output .= "INSERT INTO `" . $table . "` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        $output .= "\n";
    }

    $output .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $output;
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

        if ($item->isDir()) {
            $zip->addEmptyDir($zipPath . $relativePath);
        } else {
            $zip->addFile($itemPath, $zipPath . $relativePath);
            $count++;
        }
    }

    return $count;
}

/**
 * Erstellt vollständiges Backup (SQL + Medien) als ZIP
 *
 * @param PDO $pdo Datenbankverbindung
 * @param string $uploadsPath Absoluter Pfad zum uploads-Ordner
 * @param bool $includeUploads Ob Uploads im ZIP enthalten sein sollen
 * @return array{path: string, size: int, files: int} Backup-Info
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
        // 1. SQL-Export hinzufügen
        $sqlContent = museum_backup_generate_sql($pdo);
        $zip->addFromString('database.sql', $sqlContent);

        // 2. README hinzufügen
        $readme = "Museum-Archiv Vollbackup\n";
        $readme .= "========================\n\n";
        $readme .= "Erstellt: " . date('c') . "\n";
        $readme .= "Inhalt:\n";
        $readme .= "  - database.sql: Kompletter Datenbankexport\n";
        if ($includeUploads) {
            $readme .= "  - uploads/: Alle hochgeladenen Medien-Dateien\n\n";
        } else {
            $readme .= "  - uploads/: NICHT enthalten (Cloud-Backup manuell)\n\n";
        }
        $readme .= "Wiederherstellung:\n";
        $readme .= "1. ZIP entpacken\n";
        $readme .= "2. SQL importieren: mysql -u USER -p museum < database.sql\n";
        if ($includeUploads) {
            $readme .= "3. uploads/ Ordner kopieren nach: /path/to/museum/uploads/\n";
        } else {
            $readme .= "3. Medien aus der Cloud manuell wiederherstellen\n";
        }
        $zip->addFromString('README.txt', $readme);

        // 3. Uploads-Ordner hinzufügen (falls vorhanden)
        $fileCount = 0;
        if ($includeUploads && is_dir($uploadsPath)) {
            $fileCount = museum_backup_add_directory_to_zip($zip, $uploadsPath, 'uploads/');
        }

        $zip->close();

        $size = filesize($tmpFile);
        if ($size === false) {
            throw new RuntimeException('Failed to get backup file size');
        }

        return [
            'path' => $tmpFile,
            'size' => $size,
            'files' => $fileCount,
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
