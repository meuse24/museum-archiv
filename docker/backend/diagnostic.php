<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$extensions = ['pdo_mysql', 'gd', 'exif', 'zip', 'curl', 'fileinfo'];
$missing = array_values(array_filter($extensions, static fn (string $name): bool => !extension_loaded($name)));
$database = false;

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        getenv('MUSEUM_DB_HOST') ?: 'mariadb',
        getenv('MUSEUM_DB_PORT') ?: '3306',
        getenv('MUSEUM_DB_NAME') ?: 'museum'
    );
    $pdo = new PDO($dsn, getenv('MUSEUM_DB_USER') ?: '', getenv('MUSEUM_DB_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $database = (int) $pdo->query('SELECT 1')->fetchColumn() === 1;
} catch (Throwable) {
    $database = false;
}

$webp = function_exists('imagecreatefromwebp') && function_exists('imagewebp');
$ok = $database && $missing === [] && $webp;
http_response_code($ok ? 200 : 503);
echo json_encode([
    'ok' => $ok,
    'service' => 'museum-archiv-backend',
    'database' => $database ? 'connected' : 'unavailable',
    'missing_extensions' => $missing,
    'gd_webp' => $webp,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
