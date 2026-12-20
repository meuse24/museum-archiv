<?php
declare(strict_types=1);

function museum_request_id(): string
{
    static $requestId = null;
    if (is_string($requestId)) {
        return $requestId;
    }

    $header = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    $header = trim($header);
    if ($header !== '' && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $header)) {
        $requestId = $header;
        return $requestId;
    }

    $requestId = bin2hex(random_bytes(8));
    return $requestId;
}

function museum_debug_enabled(): bool
{
    $env = getenv('MUSEUM_DEBUG');
    if ($env !== false && $env !== '') {
        $env = strtolower(trim((string) $env));
        return in_array($env, ['1', 'true', 'yes', 'ja', 'on'], true);
    }

    $root = dirname(__DIR__, 2);
    $configFile = $root . '/config/debug.php';
    if (!is_file($configFile)) {
        return false;
    }

    $value = require $configFile;
    if (is_bool($value)) {
        return $value;
    }
    if (is_array($value) && array_key_exists('enabled', $value)) {
        return (bool) $value['enabled'];
    }

    return false;
}

// Mancher Provider zeigt PHP-Warnungen an. In einer API-Antwort zerstoeren sie das
// JSON und verraten Serverpfade. Ob sie protokolliert werden, regelt log_errors.
if (PHP_SAPI !== 'cli' && !museum_debug_enabled()) {
    ini_set('display_errors', '0');
}

function museum_apply_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
    header('X-Request-Id: ' . museum_request_id());
}

function museum_apply_api_deprecation_headers(): void
{
    $enabled = getenv('MUSEUM_API_V0_DEPRECATED');
    $enabled = $enabled !== false && in_array(strtolower(trim((string) $enabled)), ['1', 'true', 'yes', 'ja', 'on'], true);
    if (!$enabled) {
        return;
    }

    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptName = str_replace('\\', '/', $scriptName);

    if (strpos($scriptName, '/api/') === false || strpos($scriptName, '/api/v1/') !== false) {
        return;
    }

    $successor = null;
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if ($requestUri !== '' && strpos($requestUri, '/api/') !== false) {
        $successor = preg_replace('#/api/#', '/api/v1/', $requestUri, 1);
    }

    header('Deprecation: true');

    $sunset = getenv('MUSEUM_API_V0_SUNSET');
    if ($sunset !== false) {
        $sunset = trim((string) $sunset);
        if ($sunset !== '') {
            header('Sunset: ' . $sunset);
        }
    }

    if (is_string($successor) && $successor !== '') {
        header('Link: <' . $successor . '>; rel="successor-version"');
    }
}

function museum_apply_rate_limit(string $scope, ?int $maxRequests = null, ?int $windowSeconds = null): void
{
    if ($maxRequests === null) {
        $env = getenv('MUSEUM_RATE_LIMIT_PER_MINUTE');
        // Sicherer Default auch unter PHP-FPM/CGI, wo Apache SetEnv nicht
        // zwingend als Prozess-Umgebungsvariable ankommt. Mit 0 explizit
        // deaktivierbar, etwa in isolierten Integrationstests.
        $value = $env === false ? '' : trim((string) $env);
        $maxRequests = $value === '' ? 60 : (int) $value;
    }
    if ($windowSeconds === null) {
        $env = getenv('MUSEUM_RATE_LIMIT_WINDOW_SECONDS');
        $value = $env === false ? '' : trim((string) $env);
        $windowSeconds = $value === '' ? 60 : (int) $value;
    }

    if ($maxRequests <= 0) {
        return;
    }
    if ($windowSeconds < 1) {
        $windowSeconds = 60;
    }

    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if ($ip === '') {
        $ip = 'unknown';
    }

    $key = $scope . '|' . $ip;
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_rl_' . sha1($key) . '.json';

    $now = time();
    $bucket = intdiv($now, $windowSeconds);
    $count = 0;

    if (random_int(1, 100) === 1) {
        $threshold = $now - (2 * $windowSeconds);
        foreach (glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_rl_*.json') ?: [] as $candidate) {
            $mtime = @filemtime($candidate);
            if ($mtime !== false && $mtime < $threshold) {
                @unlink($candidate);
            }
        }
    }

    $fh = @fopen($file, 'c+');
    if (!is_resource($fh)) {
        return;
    }

    try {
        if (@flock($fh, LOCK_EX)) {
            $raw = stream_get_contents($fh);
            $state = $raw !== false ? json_decode($raw, true) : null;
            if (is_array($state) && isset($state['bucket'], $state['count'])) {
                $stateBucket = filter_var($state['bucket'], FILTER_VALIDATE_INT) === false ? null : (int) $state['bucket'];
                $stateCount = filter_var($state['count'], FILTER_VALIDATE_INT) === false ? null : (int) $state['count'];
                if ($stateBucket === $bucket && $stateCount !== null) {
                    $count = $stateCount;
                }
            }

            if ($count >= $maxRequests) {
                $retryAfter = (($bucket + 1) * $windowSeconds) - $now;
                if ($retryAfter < 1) {
                    $retryAfter = 1;
                }

                header('Retry-After: ' . $retryAfter);

                if (function_exists('museum_log_event')) {
                    museum_log_event('warn', 'rate_limited', [
                        'scope' => $scope,
                        'max' => $maxRequests,
                        'window_seconds' => $windowSeconds,
                        'retry_after' => $retryAfter,
                    ]);
                }

                museum_send_error('rate_limited', 429, ['retry_after' => $retryAfter]);
            }

            $count++;
            $newState = json_encode(['bucket' => $bucket, 'count' => $count]);
            if (is_string($newState)) {
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, $newState);
                fflush($fh);
            }

            @flock($fh, LOCK_UN);
        }
    } finally {
        @fclose($fh);
    }
}

function museum_send_json(mixed $payload, int $statusCode = 200): void
{
    museum_apply_security_headers();
    museum_apply_api_deprecation_headers();
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function museum_send_json_with_etag(mixed $payload, int $statusCode = 200, int $maxAgeSeconds = 0): void
{
    museum_apply_security_headers();
    museum_apply_api_deprecation_headers();
    header('Content-Type: application/json; charset=utf-8');

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) {
        $body = 'null';
    }

    $etag = '"' . sha1($body) . '"';
    header('ETag: ' . $etag);
    if ($maxAgeSeconds > 0) {
        header('Cache-Control: public, max-age=' . $maxAgeSeconds);
    } else {
        // Vom Museum pflegbare Listen: zwischenspeichern ja, aber bei jedem
        // Zugriff gegen den ETag pruefen. Mit einem festen max-age zeigt die
        // Erfassungsmaske einen umbenannten Katalogwert sonst noch stundenlang
        // in der alten Fassung - der Browser fragt gar nicht erst nach.
        // Unveraenderte Listen kosten dank ETag weiterhin nur ein 304.
        header('Cache-Control: private, no-cache, must-revalidate');
    }

    $ifNoneMatch = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
    if ($ifNoneMatch !== '') {
        $tokens = array_map('trim', explode(',', $ifNoneMatch));
        if (in_array('*', $tokens, true) || in_array($etag, $tokens, true)) {
            http_response_code(304);
            exit;
        }
    }

    http_response_code($statusCode);
    echo $body;
    exit;
}

function museum_send_error(string $error, int $statusCode, array $extra = []): void
{
    museum_send_json(['error' => $error] + $extra, $statusCode);
}

function museum_read_json_body(bool $allowEmpty = false): array
{
    $maxBytes = getenv('MUSEUM_MAX_JSON_BYTES');
    $maxBytes = $maxBytes === false ? 0 : (int) $maxBytes;
    if ($maxBytes > 0) {
        $contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
        if ($contentLength !== null && filter_var($contentLength, FILTER_VALIDATE_INT) !== false) {
            if ((int) $contentLength > $maxBytes) {
                museum_send_error('request_too_large', 413, ['max_bytes' => $maxBytes]);
            }
        }
    }

    if ($maxBytes > 0) {
        $handle = fopen('php://input', 'r');
        if (!is_resource($handle)) {
            museum_send_error('invalid_json', 400);
        }
        $rawBody = stream_get_contents($handle, $maxBytes + 1);
        fclose($handle);
        if (!is_string($rawBody)) {
            $rawBody = '';
        }
        if (strlen($rawBody) > $maxBytes) {
            museum_send_error('request_too_large', 413, ['max_bytes' => $maxBytes]);
        }
    } else {
        $rawBody = file_get_contents('php://input') ?: '';
    }

    if ($allowEmpty && $rawBody === '') {
        return [];
    }

    $data = json_decode($rawBody, true);
    if (!is_array($data)) {
        museum_send_error('invalid_json', 400);
    }
    return $data;
}

function museum_allow_methods(array $allowed): string
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowed, true)) {
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowed));
        echo json_encode(['error' => 'method_not_allowed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    return $method;
}

function museum_apply_cors(array $allowedOrigins = [], array $allowedMethods = []): void
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '') {
        return;
    }

    if ($allowedOrigins === []) {
        $raw = trim((string) (getenv('MUSEUM_CORS_ORIGINS') ?: ''));
        if ($raw !== '') {
            $allowedOrigins = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn ($v) => $v !== ''));
        }
    }

    $allowAll = in_array('*', $allowedOrigins, true);
    $isAllowed = $allowAll || in_array($origin, $allowedOrigins, true);
    if (!$isAllowed) {
        return;
    }

    $allowCredentials = getenv('MUSEUM_CORS_CREDENTIALS');
    $allowCredentials = $allowCredentials !== false && in_array(strtolower(trim((string) $allowCredentials)), ['1', 'true', 'yes', 'ja', 'on'], true);

    header('Vary: Origin');
    if ($allowAll && !$allowCredentials) {
        header('Access-Control-Allow-Origin: *');
    } else {
        header('Access-Control-Allow-Origin: ' . $origin);
    }
    if ($allowCredentials) {
        header('Access-Control-Allow-Credentials: true');
    }

    if ($allowedMethods !== []) {
        header('Access-Control-Allow-Methods: ' . implode(', ', $allowedMethods));
    }

    $requestedHeaders = (string) ($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? '');
    if ($requestedHeaders !== '') {
        header('Access-Control-Allow-Headers: ' . $requestedHeaders);
        header('Vary: Access-Control-Request-Headers');
    } else {
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
    }
    header('Access-Control-Max-Age: 600');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        museum_apply_security_headers();
        http_response_code(204);
        exit;
    }
}

function museum_request_path(): string
{
    $pathInfo = (string) ($_SERVER['PATH_INFO'] ?? '');
    $pathInfo = trim($pathInfo, '/');
    if ($pathInfo !== '') {
        return $pathInfo;
    }

    $alt = $_GET['_path'] ?? '';
    if (!is_string($alt)) {
        return '';
    }

    return trim($alt, '/');
}

function museum_base_path(): string
{
    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptName = str_replace('\\', '/', $scriptName);

    $pos = strpos($scriptName, '/api/');
    if ($pos === false) {
        return '';
    }

    return substr($scriptName, 0, $pos);
}

function museum_api_base_path(): string
{
    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptName = str_replace('\\', '/', $scriptName);

    if (strpos($scriptName, '/api/v1/') !== false) {
        return museum_base_path() . '/api/v1';
    }

    return museum_base_path() . '/api';
}

function museum_send_api_location(string $path): void
{
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . $path;
    }

    header('Location: ' . museum_api_base_path() . $path);
}
