<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/storage.php';

function assertStorageProfile(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param mixed $value */
function writeProfile(string $path, $value): void
{
    $export = var_export($value, true);
    if (file_put_contents($path, "<?php\ndeclare(strict_types=1);\nreturn {$export};\n") === false) {
        throw new RuntimeException('Could not write test profile');
    }
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $items = scandir($path);
    if ($items === false) {
        throw new RuntimeException('Could not list test directory');
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $child = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($child) && !is_link($child)) {
            removeTree($child);
        } elseif (!unlink($child)) {
            throw new RuntimeException('Could not remove test file');
        }
    }
    if (!rmdir($path)) {
        throw new RuntimeException('Could not remove test directory');
    }
}

$originalStorageProfile = getenv('MUSEUM_STORAGE_PROFILE');
$originalDatabaseProfile = getenv('MUSEUM_DB_PROFILE');
$root = sys_get_temp_dir() . '/museum-storage-profile-' . bin2hex(random_bytes(6));
$configDir = $root . '/config';

try {
    assertStorageProfile(mkdir($configDir, 0o775, true), 'Could not create test config directory');
    putenv('MUSEUM_STORAGE_PROFILE');
    putenv('MUSEUM_DB_PROFILE');

    assertStorageProfile(museum_storage_profile($root) === 'local', 'Missing configuration must default to local');

    writeProfile($configDir . '/db.profile.php', 'remote');
    assertStorageProfile(museum_storage_profile($root) === 'remote', 'Legacy DB profile fallback is broken');

    writeProfile($configDir . '/storage.profile.php', 'local');
    assertStorageProfile(museum_storage_profile($root) === 'local', 'Storage profile must override legacy DB profile');
    assertStorageProfile(museum_storage($root) instanceof LocalStorage, 'Storage factory did not select local storage');

    writeProfile($configDir . '/storage.profile.php', ['remote']);
    assertStorageProfile(
        museum_storage_profile($root) === 'local',
        'Invalid explicit storage profile must not fall through to remote DB profile'
    );
    writeProfile($configDir . '/storage.profile.php', 'local');

    putenv('MUSEUM_STORAGE_PROFILE= remote ');
    assertStorageProfile(museum_storage_profile($root) === 'remote', 'Storage environment variable must have highest priority');

    file_put_contents(
        $configDir . '/webdav.remote.php',
        "<?php\nreturn ['base_url' => 'https://example.invalid', 'root' => 'museum', 'user' => 'test', 'pass' => 'test', 'timeout' => 1];\n"
    );
    assertStorageProfile(museum_storage($root) instanceof WebDavStorage, 'Storage factory did not select WebDAV storage');

    putenv('MUSEUM_STORAGE_PROFILE');
    putenv('MUSEUM_DB_PROFILE=local');
    writeProfile($configDir . '/storage.profile.php', 'remote');
    assertStorageProfile(museum_storage_profile($root) === 'remote', 'Storage profile must override DB environment variable');

    putenv('MUSEUM_STORAGE_PROFILE=invalid');
    assertStorageProfile(museum_storage_profile($root) === 'local', 'Unknown profile must fail safely to local storage');

    fwrite(STDOUT, "Storage profile integration checks passed\n");
} finally {
    $originalStorageProfile === false
        ? putenv('MUSEUM_STORAGE_PROFILE')
        : putenv('MUSEUM_STORAGE_PROFILE=' . $originalStorageProfile);
    $originalDatabaseProfile === false
        ? putenv('MUSEUM_DB_PROFILE')
        : putenv('MUSEUM_DB_PROFILE=' . $originalDatabaseProfile);
    removeTree($root);
}
