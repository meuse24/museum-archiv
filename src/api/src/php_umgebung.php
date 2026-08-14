<?php
declare(strict_types=1);

function museum_php_env_int(string $name, int $default, int $minimum = 1): int
{
    $raw = getenv($name);
    if ($raw === false || trim((string) $raw) === '') {
        return $default;
    }
    $value = filter_var($raw, FILTER_VALIDATE_INT);
    return $value !== false && (int) $value >= $minimum ? (int) $value : $default;
}

function museum_php_application_upload_limit(): int
{
    return museum_php_env_int('MUSEUM_MAX_UPLOAD_BYTES', 25 * 1024 * 1024, 0);
}

function museum_php_ini_bytes(string $value): ?int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return null;
    }
    if (!preg_match('/^(\d+)\s*([kmgt]?)b?$/i', $value, $parts)) {
        return null;
    }
    $bytes = (int) $parts[1];
    $powers = ['' => 0, 'k' => 1, 'm' => 2, 'g' => 3, 't' => 4];
    return $bytes * (1024 ** $powers[strtolower($parts[2])]);
}

/** @param list<?int> $limits */
function museum_php_smallest_positive_limit(array $limits): ?int
{
    $positive = array_values(array_filter($limits, static fn (?int $value): bool => $value !== null && $value > 0));
    return $positive === [] ? null : min($positive);
}

function museum_php_post_exceeds_limit(mixed $contentLength, ?int $postMaxBytes): bool
{
    $validated = filter_var($contentLength, FILTER_VALIDATE_INT);
    return $validated !== false
        && $postMaxBytes !== null
        && $postMaxBytes > 0
        && (int) $validated > $postMaxBytes;
}

/**
 * Nicht geheime PHP-Grenzen fuer Diagnose und Uploadfehlermeldungen.
 *
 * @return array{
 *   upload_max_filesize: string, upload_max_filesize_bytes: int|null,
 *   post_max_size: string, post_max_size_bytes: int|null,
 *   memory_limit: string, memory_limit_bytes: int|null,
 *   max_execution_time_seconds: int, application_upload_max_bytes: int|null,
 *   effective_upload_max_bytes: int|null
 * }
 */
function museum_php_runtime_limits(): array
{
    $uploadRaw = (string) ini_get('upload_max_filesize');
    $postRaw = (string) ini_get('post_max_size');
    $memoryRaw = (string) ini_get('memory_limit');
    $applicationLimit = museum_php_application_upload_limit();
    $applicationLimit = $applicationLimit > 0 ? $applicationLimit : null;
    $uploadLimit = museum_php_ini_bytes($uploadRaw);
    $postLimit = museum_php_ini_bytes($postRaw);

    return [
        'upload_max_filesize' => $uploadRaw,
        'upload_max_filesize_bytes' => $uploadLimit,
        'post_max_size' => $postRaw,
        'post_max_size_bytes' => $postLimit,
        'memory_limit' => $memoryRaw,
        'memory_limit_bytes' => museum_php_ini_bytes($memoryRaw),
        'max_execution_time_seconds' => (int) ini_get('max_execution_time'),
        'application_upload_max_bytes' => $applicationLimit,
        'effective_upload_max_bytes' => museum_php_smallest_positive_limit([
            $uploadLimit,
            $postLimit,
            $applicationLimit,
        ]),
    ];
}

/**
 * @param array<string, mixed> $limits
 * @return array{error: string, status: int, details: array<string, mixed>}
 */
function museum_php_upload_error(int $code, array $limits, ?int $formMaxBytes = null): array
{
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        $effectiveLimit = is_int($limits['effective_upload_max_bytes'] ?? null)
            ? $limits['effective_upload_max_bytes']
            : null;
        $maxBytes = $code === UPLOAD_ERR_FORM_SIZE
            ? museum_php_smallest_positive_limit([$formMaxBytes, $effectiveLimit])
            : $effectiveLimit;
        return [
            'error' => 'request_too_large',
            'status' => 413,
            'details' => array_filter([
                'max_bytes' => is_int($maxBytes) ? $maxBytes : null,
                'php_upload_error' => $code,
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }
    return match ($code) {
        UPLOAD_ERR_NO_FILE => ['error' => 'missing_file', 'status' => 400, 'details' => []],
        UPLOAD_ERR_PARTIAL => ['error' => 'upload_incomplete', 'status' => 400, 'details' => ['php_upload_error' => $code]],
        UPLOAD_ERR_NO_TMP_DIR => ['error' => 'upload_temp_unavailable', 'status' => 503, 'details' => ['php_upload_error' => $code]],
        UPLOAD_ERR_CANT_WRITE => ['error' => 'upload_write_failed', 'status' => 500, 'details' => ['php_upload_error' => $code]],
        UPLOAD_ERR_EXTENSION => ['error' => 'upload_rejected', 'status' => 400, 'details' => ['php_upload_error' => $code]],
        default => ['error' => 'upload_failed', 'status' => 400, 'details' => ['php_upload_error' => $code]],
    };
}
