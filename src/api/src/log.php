<?php
declare(strict_types=1);

const MUSEUM_LOG_VERSION = 1;
const MUSEUM_LOG_MAX_LINE_BYTES = 16384;
const MUSEUM_LOG_MAX_CONTEXT_DEPTH = 4;
const MUSEUM_LOG_MAX_CONTEXT_ITEMS = 50;
const MUSEUM_LOG_MAX_STRING_BYTES = 1000;
const MUSEUM_LOG_RETENTION_DAYS = 30;

function museum_log_file(): ?string
{
    $file = getenv('MUSEUM_LOG_FILE');
    if ($file !== false && trim((string) $file) !== '') {
        return trim((string) $file);
    }
    $configFile = dirname(__DIR__, 2) . '/config/log.php';
    if (!@is_file($configFile)) { return null; }
    try {
        $config = require $configFile;
    } catch (Throwable $error) {
        error_log('museum_logger_failure: invalid_config');
        return null;
    }
    $configured = is_string($config) ? $config : (is_array($config) ? ($config['file'] ?? null) : null);
    return is_string($configured) && trim($configured) !== '' ? trim($configured) : null;
}

function museum_log_route(): ?string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $path = $uri === '' ? null : parse_url($uri, PHP_URL_PATH);
    if (!is_string($path) || $path === '') { return null; }
    return museum_log_sanitize_route($path);
}

function museum_log_sanitize_route(string $path): string
{
    $path = rawurldecode($path);
    $path = '/' . ltrim(preg_replace('#/+#', '/', $path) ?? $path, '/');
    $segments = explode('/', $path);
    foreach ($segments as &$segment) {
        if ($segment === '') { continue; }
        if (filter_var($segment, FILTER_VALIDATE_EMAIL)) { $segment = ':email'; continue; }
        if (preg_match('/^\d+$/D', $segment) || preg_match('/^[0-9a-f]{8}-[0-9a-f-]{27}$/iD', $segment)) { $segment = ':id'; continue; }
        if (strlen($segment) >= 32 && preg_match('/^[A-Za-z0-9._~-]+$/D', $segment)) { $segment = ':value'; }
    }
    unset($segment);
    return museum_log_limit_string(implode('/', $segments), 300);
}

function museum_log_limit_string(string $value, int $maxBytes = MUSEUM_LOG_MAX_STRING_BYTES): string
{
    return strlen($value) <= $maxBytes ? $value : substr($value, 0, $maxBytes) . '...[truncated]';
}

function museum_log_sensitive_key(string $key): bool
{
    $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $key) ?? $key);
    foreach (['password', 'passwort', 'token', 'secret', 'cookie', 'authorization', 'requestbody', 'body', 'payload', 'postdata', 'formdata', 'email', 'mailadresse', 'apikey', 'credential', 'session'] as $sensitive) {
        if (str_contains($key, $sensitive)) { return true; }
    }
    return false;
}

function museum_log_sanitize_value(mixed $value, int $depth = 0): mixed
{
    if ($depth >= MUSEUM_LOG_MAX_CONTEXT_DEPTH) { return '[depth-limited]'; }
    if (is_string($value)) {
        $value = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '[redacted-email]', $value) ?? $value;
        return museum_log_limit_string($value);
    }
    if (is_int($value) || is_float($value) || is_bool($value) || $value === null) { return $value; }
    if ($value instanceof Throwable) { return $value::class; }
    if (is_object($value)) { $value = get_object_vars($value); }
    if (!is_array($value)) { return museum_log_limit_string(get_debug_type($value)); }

    $clean = [];
    $count = 0;
    foreach ($value as $key => $item) {
        if ($count++ >= MUSEUM_LOG_MAX_CONTEXT_ITEMS) { $clean['_truncated'] = true; break; }
        $key = is_int($key) ? $key : museum_log_limit_string($key, 80);
        if (is_string($key) && museum_log_sensitive_key($key)) { continue; }
        $clean[$key] = museum_log_sanitize_value($item, $depth + 1);
    }
    return $clean;
}

function museum_log_archive_pattern(string $logFile): string
{
    return '/^' . preg_quote(basename($logFile), '/') . '\.\d{8}_\d{6}$/D';
}

/** Muss unter dem exklusiven Lock der zugehoerigen Lockdatei aufgerufen werden. */
function museum_log_rotate_locked(string $logFile): void
{
    if (!@is_file($logFile)) { return; }
    clearstatcache(true, $logFile);
    $size = @filesize($logFile);
    $mtime = @filemtime($logFile);
    $rotate = ($size !== false && $size >= 10 * 1024 * 1024)
        || ($mtime !== false && gmdate('Ymd', $mtime) !== gmdate('Ymd'));
    if (!$rotate) { return; }
    $archive = $logFile . '.' . gmdate('Ymd_His');
    if (@rename($logFile, $archive)) { @chmod($archive, 0640); }
}

function museum_log_cleanup_old_archives(string $logFile, int $maxAgeDays = MUSEUM_LOG_RETENTION_DAYS): int
{
    if ($maxAgeDays < 1) { return 0; }
    $deleted = 0;
    $threshold = time() - ($maxAgeDays * 86400);
    $pattern = museum_log_archive_pattern($logFile);
    foreach (@glob(dirname($logFile) . DIRECTORY_SEPARATOR . basename($logFile) . '.*') ?: [] as $archive) {
        if (!preg_match($pattern, basename($archive)) || @is_link($archive) || !@is_file($archive)) { continue; }
        $mtime = @filemtime($archive);
        if ($mtime !== false && $mtime < $threshold && @unlink($archive)) { $deleted++; }
    }
    return $deleted;
}

function museum_log_failure_marker(string $logFile): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_log_' . sha1($logFile) . '.failed';
}

function museum_log_fallback(string $logFile, string $reason): void
{
    @file_put_contents(museum_log_failure_marker($logFile), gmdate('c') . ' ' . $reason, LOCK_EX);
    error_log('museum_logger_failure: ' . $reason);
}

function museum_log_event(string $level, string $event, array $context = []): void
{
    static $logging = false;
    $logFile = museum_log_file();
    if ($logFile === null || $logging) { return; }
    $logging = true;
    try {
        $level = strtolower(trim($level));
        if (!in_array($level, ['debug', 'info', 'warning', 'warn', 'error', 'critical'], true)) { $level = 'error'; }
        if ($level === 'warn') { $level = 'warning'; }
        $event = strtolower(trim($event));
        if (!preg_match('/^[a-z][a-z0-9_]{0,79}$/D', $event)) { $event = 'invalid_event'; }

        $dir = dirname($logFile);
        if (!@is_dir($dir) && !@mkdir($dir, 0750, true) && !@is_dir($dir)) {
            museum_log_fallback($logFile, 'directory_unavailable'); return;
        }
        @chmod($dir, 0750);

        $requestId = function_exists('museum_request_id') ? museum_request_id() : bin2hex(random_bytes(8));
        $cleanContext = museum_log_sanitize_value($context);
        if (!is_array($cleanContext)) { $cleanContext = []; }
        $payload = ['version' => MUSEUM_LOG_VERSION, 'ts' => gmdate('c'), 'level' => $level, 'event' => $event, 'request_id' => $requestId];
        $method = strtoupper(trim((string) ($_SERVER['REQUEST_METHOD'] ?? '')));
        if ($method !== '' && preg_match('/^[A-Z]{2,10}$/D', $method)) { $payload['method'] = $method; }
        $route = museum_log_route();
        if ($route !== null) { $payload['route'] = $route; }
        if (isset($cleanContext['status']) && is_int($cleanContext['status'])) { $payload['status'] = $cleanContext['status']; unset($cleanContext['status']); }
        if (isset($cleanContext['actor_id']) && is_int($cleanContext['actor_id'])) { $payload['actor_id'] = $cleanContext['actor_id']; unset($cleanContext['actor_id']); }
        if ($cleanContext !== []) { $payload['context'] = $cleanContext; }

        $line = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($line)) { museum_log_fallback($logFile, 'encoding_failed'); return; }
        if (strlen($line) > MUSEUM_LOG_MAX_LINE_BYTES) {
            $payload['context'] = ['_truncated' => true];
            $line = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (!is_string($line)) { museum_log_fallback($logFile, 'encoding_failed'); return; }

        $lock = @fopen($logFile . '.lock', 'c');
        if (is_resource($lock)) {
            // Direkt nach dem Erzeugen haerten. So bleibt die Lockdatei auch
            // dann nicht mit einem grosszuegigen Umask-Modus liegen, wenn der
            // anschliessende Lockversuch fehlschlaegt.
            @chmod($logFile . '.lock', 0640);
        }
        if (!is_resource($lock) || !@flock($lock, LOCK_EX)) {
            if (is_resource($lock)) { @fclose($lock); }
            museum_log_fallback($logFile, 'lock_unavailable'); return;
        }
        try {
            museum_log_rotate_locked($logFile);
            museum_log_cleanup_old_archives($logFile);
            $handle = @fopen($logFile, 'ab');
            if (!is_resource($handle)) { museum_log_fallback($logFile, 'file_unavailable'); return; }
            $content = $line . PHP_EOL;
            $written = @fwrite($handle, $content);
            $flushed = @fflush($handle);
            @fclose($handle);
            if ($written !== strlen($content) || !$flushed) { museum_log_fallback($logFile, 'write_failed'); return; }
            @chmod($logFile, 0640);
            @chmod($logFile . '.lock', 0640);
            @unlink(museum_log_failure_marker($logFile));
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    } catch (Throwable $loggerError) {
        museum_log_fallback($logFile, 'unexpected_' . $loggerError::class);
    } finally {
        $logging = false;
    }
}

function museum_log_register_error_handlers(): void
{
    static $registered = false;
    if ($registered) { return; }
    $registered = true;
    set_exception_handler(static function (Throwable $error): void {
        museum_log_event('critical', 'unhandled_exception', [
            'exception' => $error::class, 'message' => $error->getMessage(),
            'trace' => $error->getTraceAsString(), 'status' => 500,
        ]);
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Unbehandelte Ausnahme: ' . $error::class . PHP_EOL);
            exit(255);
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo '{"error":"internal_server_error"}';
    });
    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if (!is_array($error) || !in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) { return; }
        museum_log_event('critical', 'php_fatal_error', [
            'error_type' => (int) $error['type'], 'message' => (string) $error['message'],
            'file' => (string) $error['file'], 'line' => (int) $error['line'], 'status' => 500,
        ]);
    });
}

/** @return array{enabled: bool, readable: bool, writable: bool, size_bytes: int, last_event_at: ?string, retention_days: int, last_write_failed: bool} */
function museum_log_status(): array
{
    $logFile = museum_log_file();
    if ($logFile === null) {
        return ['enabled' => false, 'readable' => false, 'writable' => false, 'size_bytes' => 0, 'last_event_at' => null, 'retention_days' => MUSEUM_LOG_RETENTION_DAYS, 'last_write_failed' => false];
    }
    clearstatcache(true, $logFile);
    // Alle Dateipruefungen bleiben still: Bei Hostern kann open_basedir einen
    // zwar konfigurierten, aber fuer Web-PHP unzulaessigen Pfad sperren. Der
    // Status muss dann fehlerhaftes Logging melden, nicht die JSON-Antwort mit
    // PHP-Warnungen unbrauchbar machen.
    $exists = @is_file($logFile) && !@is_link($logFile);
    $dir = dirname($logFile);
    $lastEventAt = null;
    if ($exists) {
        $mtime = @filemtime($logFile);
        if ($mtime !== false) { $lastEventAt = gmdate('c', $mtime); }
    }
    return [
        'enabled' => true,
        'readable' => $exists && @is_readable($logFile),
        'writable' => $exists ? @is_writable($logFile) : (@is_dir($dir) && @is_writable($dir)),
        'size_bytes' => $exists ? ((int) (@filesize($logFile) ?: 0)) : 0,
        'last_event_at' => $lastEventAt,
        'retention_days' => MUSEUM_LOG_RETENTION_DAYS,
        'last_write_failed' => @is_file(museum_log_failure_marker($logFile)),
    ];
}

function museum_log_path_is_confined(string $path, string $directory): bool
{
    if (@is_link($path)) { return false; }
    $realDirectory = @realpath($directory);
    $realPath = @realpath($path);
    if (!is_string($realDirectory) || !is_string($realPath)) { return false; }
    $prefix = rtrim($realDirectory, '/\\') . DIRECTORY_SEPARATOR;
    return str_starts_with($realPath, $prefix) && dirname($realPath) === $realDirectory;
}

/** @return list<string> */
function museum_log_tail_lines(string $path, int $maxBytes): array
{
    $size = @filesize($path);
    $handle = @fopen($path, 'rb');
    if ($size === false || !is_resource($handle)) { return []; }
    $offset = max(0, $size - $maxBytes);
    if (@fseek($handle, $offset) !== 0) { @fclose($handle); return []; }
    $raw = stream_get_contents($handle, $maxBytes);
    @fclose($handle);
    if (!is_string($raw) || $raw === '') { return []; }
    if ($offset > 0) {
        $newline = strpos($raw, "\n");
        $raw = $newline === false ? '' : substr($raw, $newline + 1);
    }
    // Der Logger beendet jede vollstaendige Zeile mit LF. Ein Rest am Ende
    // stammt daher von einem abgebrochenen Fremdschreiber und wird ignoriert.
    if ($raw !== '' && !str_ends_with($raw, "\n")) {
        $lastNewline = strrpos($raw, "\n");
        $raw = $lastNewline === false ? '' : substr($raw, 0, $lastNewline + 1);
    }
    return array_values(array_filter(preg_split('/\r?\n/', $raw) ?: [], static fn (string $line): bool => $line !== ''));
}

/** @return array<string, int|float|bool|string|null> */
function museum_log_public_context(mixed $context): array
{
    if (!is_array($context)) { return []; }
    $allowed = ['size', 'files', 'befunde', 'beilagen_erwartet', 'beilagen_fehlend', 'tabellen', 'views', 'max', 'window_seconds', 'retry_after', 'source_id', 'error_type', 'line'];
    $clean = [];
    foreach ($context as $key => $value) {
        if (!is_string($key) || (!str_ends_with($key, '_id') && !in_array($key, $allowed, true))) { continue; }
        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) { $clean[$key] = $value; }
        elseif (is_string($value) && strlen($value) <= 100 && preg_match('/^[A-Za-z0-9_.:-]*$/D', $value)) { $clean[$key] = $value; }
    }
    return $clean;
}

/** @return array<string, mixed>|null */
function museum_log_public_event(string $line): ?array
{
    if (strlen($line) > MUSEUM_LOG_MAX_LINE_BYTES) { return null; }
    $event = json_decode($line, true);
    if (!is_array($event) || (int) ($event['version'] ?? 0) !== MUSEUM_LOG_VERSION) { return null; }
    if (!in_array($event['level'] ?? null, ['debug', 'info', 'warning', 'error', 'critical'], true)) { return null; }
    // Event-Namen stammen beim Schreiben nicht aus Nutzereingaben und werden
    // dort bereits auf dasselbe enge Format begrenzt. Eine zweite, manuell zu
    // pflegende Allowlist wuerde neue gueltige Events sonst lautlos aus der
    // Adminansicht verschwinden lassen.
    if (!is_string($event['event'] ?? null) || !preg_match('/^[a-z][a-z0-9_]{0,79}$/D', $event['event'])) { return null; }
    if (!is_string($event['ts'] ?? null) || !is_string($event['request_id'] ?? null)) { return null; }
    $public = [
        'ts' => museum_log_limit_string($event['ts'], 40),
        'level' => $event['level'],
        'event' => $event['event'],
        'request_id' => museum_log_limit_string($event['request_id'], 64),
    ];
    if (is_string($event['method'] ?? null) && preg_match('/^[A-Z]{2,10}$/D', $event['method'])) { $public['method'] = $event['method']; }
    if (is_string($event['route'] ?? null) && str_starts_with($event['route'], '/')) { $public['route'] = museum_log_sanitize_route($event['route']); }
    if (is_int($event['status'] ?? null) && $event['status'] >= 100 && $event['status'] <= 599) { $public['status'] = $event['status']; }
    if (is_int($event['actor_id'] ?? null) && $event['actor_id'] > 0) { $public['actor_id'] = $event['actor_id']; }
    $context = museum_log_public_context($event['context'] ?? null);
    if ($context !== []) { $public['context'] = $context; }
    return $public;
}

/** @return list<array<string, mixed>> */
function museum_log_recent_events(int $limit = 100, int $maxBytes = 262144): array
{
    $logFile = museum_log_file();
    if ($logFile === null || $limit < 1 || $maxBytes < 1) { return []; }
    $directory = dirname($logFile);
    $paths = [];
    if (@is_file($logFile) && museum_log_path_is_confined($logFile, $directory)) { $paths[] = $logFile; }
    $archives = [];
    foreach (@glob($directory . DIRECTORY_SEPARATOR . basename($logFile) . '.*') ?: [] as $archive) {
        if (preg_match(museum_log_archive_pattern($logFile), basename($archive)) && museum_log_path_is_confined($archive, $directory)) { $archives[] = $archive; }
    }
    rsort($archives, SORT_STRING);
    if (isset($archives[0])) { $paths[] = $archives[0]; }

    $events = [];
    $remainingBytes = $maxBytes;
    foreach ($paths as $path) {
        if ($remainingBytes < 1 || count($events) >= $limit) { break; }
        $readBytes = min($remainingBytes, (int) (@filesize($path) ?: 0));
        $remainingBytes -= $readBytes;
        $lines = array_reverse(museum_log_tail_lines($path, $readBytes));
        foreach ($lines as $line) {
            $event = museum_log_public_event($line);
            if ($event !== null) { $events[] = $event; }
            if (count($events) >= $limit) { break 2; }
        }
    }
    return $events;
}

museum_log_register_error_handlers();
