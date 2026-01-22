<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/backup.php';
require __DIR__ . '/../../src/storage.php';

museum_apply_cors([], ['GET', 'OPTIONS']);
museum_apply_rate_limit('admin');

$method = museum_allow_methods(['GET']);
$pathInfo = museum_request_path();

try {
    $actor = museum_require_role(['admin']);
    $pdo = museum_pdo();

    if ($pathInfo === 'webdav-health') {
        $projectRoot = dirname(__DIR__, 3);
        if (basename($projectRoot) === 'src') {
            $projectRoot = dirname($projectRoot);
        }

        if (museum_storage_profile($projectRoot) !== 'remote') {
            museum_send_json([
                'ok' => true,
                'mode' => 'local',
            ]);
        }

        $storage = museum_storage($projectRoot);
        if ($storage instanceof WebDavStorage) {
            $result = $storage->healthCheck();
            $result['mode'] = 'remote';
            museum_send_json($result, $result['ok'] ? 200 : 503);
        }

        museum_send_error('webdav_unavailable', 500);
    }

    if ($pathInfo === 'full-backup') {
        // Vollbackup: SQL + Medien als ZIP
        $projectRoot = dirname(__DIR__, 3);
        if (basename($projectRoot) === 'src') {
            $projectRoot = dirname($projectRoot);
        }

        $uploadsPath = realpath(__DIR__ . '/../../../../uploads');
        if ($uploadsPath === false) {
            $uploadsPath = __DIR__ . '/../../../../uploads';
        }

        museum_log_event('info', 'full_backup_started', [
            'actor_id' => $actor['id'],
            'role' => $actor['role'],
        ]);

        $includeUploads = museum_storage_profile($projectRoot) !== 'remote';
        $backup = museum_backup_create_full($pdo, $uploadsPath, $includeUploads);

        museum_log_event('info', 'full_backup_completed', [
            'actor_id' => $actor['id'],
            'role' => $actor['role'],
            'size' => $backup['size'],
            'files' => $backup['files'],
        ]);

        $timestamp = date('Ymd_His');
        $filename = 'museum_full_backup_' . $timestamp . '.zip';

        museum_backup_stream_and_cleanup($backup['path'], $filename);
        exit;
    }

    if ($pathInfo !== 'db-export') {
        museum_send_error('not_found', 404);
    }

    // Nur SQL-Export (Legacy)

    $timestamp = date('Ymd_His');
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="museum_export_' . $timestamp . '.sql"');

    echo "-- Museum-Archiv Datenbankexport\n";
    echo "-- Erstellt am: " . date('c') . "\n\n";
    echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $table = (string) $table;
        if ($table === '') {
            continue;
        }

        $stmt = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
        $createRow = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        $createSql = is_array($createRow) ? ($createRow['Create Table'] ?? '') : '';
        if ($createSql !== '') {
            echo "DROP TABLE IF EXISTS `" . $table . "`;\n";
            echo $createSql . ";\n\n";
        }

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
            echo "INSERT INTO `" . $table . "` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        echo "\n";
    }

    echo "SET FOREIGN_KEY_CHECKS=1;\n";

    museum_log_event('info', 'db_export', [
        'actor_id' => $actor['id'],
        'role' => $actor['role'],
    ]);
    exit;
} catch (Throwable $e) {
    $payload = [];
    if (museum_debug_enabled()) {
        $payload['detail'] = $e->getMessage();
    }
    museum_log_event('error', 'internal_server_error', [
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ]);
    museum_send_error('internal_server_error', 500, $payload);
}
