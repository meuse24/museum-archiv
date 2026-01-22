<?php
declare(strict_types=1);

function museum_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $root = dirname(__DIR__, 2);
    $config = [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'museum',
        'user' => 'root',
        'pass' => '',
    ];

    $profile = getenv('MUSEUM_DB_PROFILE');
    $profile = $profile !== false ? trim((string) $profile) : '';

    $profile_file = $root . '/config/db.profile.php';
    if ($profile === '' && is_file($profile_file)) {
        $selected = require $profile_file;
        if (is_string($selected)) {
            $profile = trim($selected);
        }
    }

    $profile = strtolower($profile);
    $config_file = $profile === 'remote' ? $root . '/config/db.remote.php' : $root . '/config/db.local.php';
    if (is_file($config_file)) {
        $local = require $config_file;
        if (is_array($local)) {
            $config = array_merge($config, $local);
        }
    }

    $env = [
        'host' => getenv('MUSEUM_DB_HOST'),
        'port' => getenv('MUSEUM_DB_PORT'),
        'name' => getenv('MUSEUM_DB_NAME'),
        'user' => getenv('MUSEUM_DB_USER'),
        'pass' => getenv('MUSEUM_DB_PASS'),
    ];
    foreach ($env as $key => $value) {
        if ($value !== false && $value !== '') {
            $config[$key] = $value;
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['name']
    );

    $pdo = new PDO($dsn, $config['user'], $config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

/**
 * Gibt DB-Verbindungsinfo zurück (ohne Credentials)
 * @return array{host: string, database: string}
 */
function museum_db_info(): array
{
    $root = dirname(__DIR__, 2);
    $config = [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'museum',
        'user' => 'root',
        'pass' => '',
    ];

    $profile = getenv('MUSEUM_DB_PROFILE');
    $profile = $profile !== false ? trim((string) $profile) : '';

    $profile_file = $root . '/config/db.profile.php';
    if ($profile === '' && is_file($profile_file)) {
        $selected = require $profile_file;
        if (is_string($selected)) {
            $profile = trim($selected);
        }
    }

    $profile = strtolower($profile);
    $config_file = $profile === 'remote' ? $root . '/config/db.remote.php' : $root . '/config/db.local.php';
    if (is_file($config_file)) {
        $local = require $config_file;
        if (is_array($local)) {
            $config = array_merge($config, $local);
        }
    }

    $env = [
        'host' => getenv('MUSEUM_DB_HOST'),
        'port' => getenv('MUSEUM_DB_PORT'),
        'name' => getenv('MUSEUM_DB_NAME'),
        'user' => getenv('MUSEUM_DB_USER'),
        'pass' => getenv('MUSEUM_DB_PASS'),
    ];
    foreach ($env as $key => $value) {
        if ($value !== false && $value !== '') {
            $config[$key] = $value;
        }
    }

    return [
        'host' => $config['host'],
        'database' => $config['name'],
    ];
}
