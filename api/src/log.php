<?php
declare(strict_types=1);

function museum_log_file(): ?string
{
    $file = getenv('MUSEUM_LOG_FILE');
    if ($file === false) {
        return null;
    }

    $file = trim((string) $file);
    if ($file === '') {
        return null;
    }

    return $file;
}

/**
 * Rotiert Log-Dateien basierend auf Größe und Datum
 *
 * @param string $logFile Pfad zur Log-Datei
 * @return void
 */
function museum_log_rotate(string $logFile): void
{
    if (!file_exists($logFile)) {
        return;
    }

    $maxSizeMb = (int) (getenv('MUSEUM_LOG_MAX_SIZE_MB') ?: 10);
    $maxAgeDays = (int) (getenv('MUSEUM_LOG_MAX_AGE_DAYS') ?: 30);
    $maxSizeBytes = $maxSizeMb * 1024 * 1024;

    $shouldRotate = false;
    $reason = '';

    // 1. Prüfe Dateigröße
    $size = @filesize($logFile);
    if ($size !== false && $size > $maxSizeBytes) {
        $shouldRotate = true;
        $reason = 'size';
    }

    // 2. Prüfe Datum (neuer Tag?)
    if (!$shouldRotate) {
        $mtime = @filemtime($logFile);
        if ($mtime !== false) {
            $fileDate = date('Ymd', $mtime);
            $today = date('Ymd');
            if ($fileDate !== $today) {
                $shouldRotate = true;
                $reason = 'date';
            }
        }
    }

    if (!$shouldRotate) {
        return;
    }

    // Rotation durchführen
    $timestamp = date('Ymd_His');
    $archiveName = $logFile . '.' . $timestamp;

    if (!@rename($logFile, $archiveName)) {
        return;
    }

    // Optional: Alte Archive aufräumen
    if ($maxAgeDays > 0) {
        museum_log_cleanup_old_archives($logFile, $maxAgeDays);
    }
}

/**
 * Löscht alte Log-Archive
 *
 * @param string $logFile Basis-Log-Datei
 * @param int $maxAgeDays Maximales Alter in Tagen
 * @return int Anzahl gelöschter Dateien
 */
function museum_log_cleanup_old_archives(string $logFile, int $maxAgeDays): int
{
    $dir = dirname($logFile);
    $basename = basename($logFile);
    $pattern = $dir . DIRECTORY_SEPARATOR . $basename . '.*';

    $deleted = 0;
    $threshold = time() - ($maxAgeDays * 86400);

    foreach (glob($pattern) ?: [] as $archive) {
        $mtime = @filemtime($archive);
        if ($mtime !== false && $mtime < $threshold) {
            if (@unlink($archive)) {
                $deleted++;
            }
        }
    }

    return $deleted;
}

function museum_log_event(string $level, string $event, array $context = []): void
{
    $logFile = museum_log_file();
    if ($logFile === null) {
        return;
    }

    if (!function_exists('museum_request_id')) {
        return;
    }

    $dir = dirname($logFile);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return;
    }

    // Log-Rotation durchführen (wenn nötig)
    museum_log_rotate($logFile);

    $payload = [
        'ts' => gmdate('c'),
        'level' => $level,
        'event' => $event,
        'request_id' => museum_request_id(),
        'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
        'context' => $context,
    ];

    $line = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($line)) {
        return;
    }

    @file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}
