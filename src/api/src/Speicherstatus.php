<?php
declare(strict_types=1);

require_once __DIR__ . '/php_umgebung.php';

/**
 * @return array{
 *   mode: string,
 *   used_bytes: int,
 *   available_bytes: int,
 *   capacity_bytes: int,
 *   usage_ratio: float,
 *   warning: bool,
 *   source: string,
 *   estimated: bool,
 *   quota_error?: string
 * }
 */
function museum_speicherstatus(PDO $pdo, MuseumStorage $storage, string $mode, string $projectRoot): array
{
    if ($mode === 'remote' && $storage instanceof MuseumStorageQuota) {
        try {
            $quota = $storage->quota();
            if ($quota !== null && $quota['capacity_bytes'] > 0) {
                return museum_speicherstatus_result($mode, $quota, 'webdav_quota', false);
            }
            $quotaError = 'webdav_quota_unavailable';
        } catch (Throwable $e) {
            $quotaError = $e->getMessage();
        }
        $fallback = museum_speicherstatus_db($pdo);
        $fallback['quota_error'] = $quotaError;
        return $fallback;
    }

    $uploads = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
    $capacity = @disk_total_space($uploads);
    $available = @disk_free_space($uploads);
    if (is_float($capacity) && is_float($available) && $capacity > 0) {
        return museum_speicherstatus_result($mode, [
            'used_bytes' => max(0, (int) ($capacity - $available)),
            'available_bytes' => max(0, (int) $available),
            'capacity_bytes' => (int) $capacity,
        ], 'local_filesystem', false);
    }
    return museum_speicherstatus_db($pdo, $mode);
}

/** @return array{used_bytes: int, available_bytes: int, capacity_bytes: int} */
function museum_speicherstatus_db_values(PDO $pdo): array
{
    $used = (int) $pdo->query('SELECT COALESCE(SUM(dateigroesse), 0) FROM exponat_beilage')->fetchColumn();
    $capacity = museum_php_env_int('MUSEUM_STORAGE_CAPACITY_BYTES', 10 * 1024 * 1024 * 1024, 1);
    return [
        'used_bytes' => max(0, $used),
        'available_bytes' => max(0, $capacity - $used),
        'capacity_bytes' => $capacity,
    ];
}

/** @return array<string, int|float|bool|string> */
function museum_speicherstatus_db(PDO $pdo, string $mode = 'remote'): array
{
    return museum_speicherstatus_result($mode, museum_speicherstatus_db_values($pdo), 'database_sum', true);
}

/**
 * @param array{used_bytes: int, available_bytes: int, capacity_bytes: int} $values
 * @return array<string, int|float|bool|string>
 */
function museum_speicherstatus_result(string $mode, array $values, string $source, bool $estimated): array
{
    $ratio = $values['capacity_bytes'] > 0 ? $values['used_bytes'] / $values['capacity_bytes'] : 0.0;
    return [
        'mode' => $mode,
        ...$values,
        'usage_ratio' => $ratio,
        'warning' => $ratio >= 0.8,
        'source' => $source,
        'estimated' => $estimated,
    ];
}
