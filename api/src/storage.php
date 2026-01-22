<?php
declare(strict_types=1);

require_once __DIR__ . '/storage/local.php';
require_once __DIR__ . '/storage/webdav.php';

interface MuseumStorage
{
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void;
    public function delete(string $relativePath): void;
    public function stream(string $relativePath): bool;
    public function exists(string $relativePath): bool;
}

function museum_storage_profile(string $projectRoot): string
{
    $profile = getenv('MUSEUM_DB_PROFILE');
    $profile = $profile !== false ? trim((string) $profile) : '';

    $profileFile = $projectRoot . '/config/db.profile.php';
    if ($profile === '' && is_file($profileFile)) {
        $selected = require $profileFile;
        if (is_string($selected)) {
            $profile = trim($selected);
        }
    }

    $profile = strtolower($profile);
    return $profile === 'remote' ? 'remote' : 'local';
}

/**
 * @return array{base_url: string, root: string, user: string, pass: string, timeout: int}
 */
function museum_webdav_config(string $projectRoot): array
{
    $configFile = $projectRoot . '/config/webdav.remote.php';
    if (!is_file($configFile)) {
        throw new RuntimeException('webdav_config_missing');
    }

    $config = require $configFile;
    if (!is_array($config)) {
        throw new RuntimeException('webdav_config_invalid');
    }

    $baseUrl = trim((string) ($config['base_url'] ?? ''));
    $root = trim((string) ($config['root'] ?? ''), '/');
    $user = (string) ($config['user'] ?? '');
    $pass = (string) ($config['pass'] ?? '');
    $timeout = (int) ($config['timeout'] ?? 15);

    if ($baseUrl === '' || $root === '' || $user === '' || $pass === '') {
        throw new RuntimeException('webdav_config_incomplete');
    }

    if ($timeout < 1) {
        $timeout = 15;
    }

    return [
        'base_url' => $baseUrl,
        'root' => $root,
        'user' => $user,
        'pass' => $pass,
        'timeout' => $timeout,
    ];
}

function museum_storage(string $projectRoot): MuseumStorage
{
    static $instances = [];
    $profile = museum_storage_profile($projectRoot);
    $key = $profile . '|' . $projectRoot;

    if (isset($instances[$key])) {
        return $instances[$key];
    }

    if ($profile === 'remote') {
        $instances[$key] = new WebDavStorage(museum_webdav_config($projectRoot));
        return $instances[$key];
    }

    $instances[$key] = new LocalStorage($projectRoot);
    return $instances[$key];
}

function museum_media_storage_path(int $exponatId, string $storedName): string
{
    return 'exponate/' . $exponatId . '/' . $storedName;
}

function museum_media_proxy_url(int $exponatId, int $mediaId): string
{
    $path = $exponatId . '/media/' . $mediaId . '/file';
    $query = http_build_query(['_path' => $path]);
    return museum_api_base_path() . '/exponate/index.php?' . $query;
}
