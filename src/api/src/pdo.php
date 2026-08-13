<?php
declare(strict_types=1);

/**
 * @return array{host: string, port: string, name: string, user: string, pass: string}
 */
function museum_database_config(): array
{
    $root = dirname(__DIR__, 2);
    // Kein Standard-Datenbankname: Der Name kommt aus config/db.*.php oder aus
    // MUSEUM_DB_NAME. Ein Vorgabewert wuerde bei fehlender Konfiguration eine
    // beliebige Datenbank ansprechen statt den Fehler zu zeigen.
    $config = [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => '',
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

    return $config;
}

/**
 * @param array{host: string, port: string, name: string, user: string, pass: string} $config
 */
function museum_create_pdo(array $config): PDO
{
    $requiredKeys = ['host', 'port', 'name', 'user', 'pass'];
    foreach ($requiredKeys as $key) {
        if (!array_key_exists($key, $config)) {
            throw new InvalidArgumentException('Missing database configuration key: ' . $key);
        }
    }
    if (trim((string) $config['name']) === '') {
        throw new InvalidArgumentException(
            'Kein Datenbankname konfiguriert. Erwartet wird er in config/db.remote.php '
            . '(Profil "remote" in config/db.profile.php) oder in der Umgebungsvariablen MUSEUM_DB_NAME.'
        );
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

    $pdo->exec("SET SESSION sql_mode = CONCAT_WS(',', @@sql_mode, 'STRICT_TRANS_TABLES')");

    return $pdo;
}

function museum_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $pdo = museum_create_pdo(museum_database_config());

    return $pdo;
}

/**
 * Fuehrt eine Arbeitseinheit atomar aus. Liegt bereits eine Transaktion vor,
 * bleibt deren Commit/Rollback bewusst beim aufrufenden Service.
 *
 * @template T
 * @param callable(PDO): T $operation
 * @return T
 */
function museum_transaction(PDO $pdo, callable $operation): mixed
{
    if ($pdo->inTransaction()) {
        return $operation($pdo);
    }

    $pdo->beginTransaction();

    try {
        $result = $operation($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Gibt DB-Verbindungsinfo zurück (ohne Credentials)
 * @return array{host: string, database: string}
 */
function museum_db_info(): array
{
    $config = museum_database_config();

    return [
        'host' => $config['host'],
        'database' => $config['name'],
    ];
}
