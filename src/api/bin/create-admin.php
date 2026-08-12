<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/validation.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Dieser Befehl darf nur ueber die Kommandozeile laufen.\n");
    exit(1);
}

$username = trim((string) (getenv('MUSEUM_ADMIN_USERNAME') ?: 'admin'));
$displayName = trim((string) (getenv('MUSEUM_ADMIN_DISPLAY_NAME') ?: 'Administrator'));
$password = (string) (getenv('MUSEUM_ADMIN_PASSWORD') ?: '');

if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    fwrite(STDERR, "MUSEUM_ADMIN_USERNAME ist ungueltig.\n");
    exit(1);
}
if (museum_utf8_length($displayName) > 120) {
    fwrite(STDERR, "MUSEUM_ADMIN_DISPLAY_NAME ist zu lang.\n");
    exit(1);
}
if (museum_password_validation_error($password, true) !== null) {
    fwrite(STDERR, "MUSEUM_ADMIN_PASSWORD muss mindestens 8 Zeichen sowie Buchstaben und Zahlen enthalten.\n");
    exit(1);
}

$config = museum_database_config();
if ($config['name'] !== 'museum_v2') {
    fwrite(STDERR, 'Admin-Bootstrap verweigert Datenbank ' . $config['name'] . "; erwartet museum_v2.\n");
    exit(1);
}

$pdo = museum_create_pdo($config);
$hash = museum_auth_hash_password($password);
$stmt = $pdo->prepare(
    'INSERT INTO benutzer (benutzername, passwort_hash, anzeigename, rolle, aktiv, deleted_at) '
    . "VALUES (:username, :password_hash, :display_name, 'admin', 1, NULL) "
    . "ON DUPLICATE KEY UPDATE passwort_hash = VALUES(passwort_hash), "
    . "anzeigename = VALUES(anzeigename), rolle = 'admin', aktiv = 1, deleted_at = NULL"
);
$stmt->execute([
    'username' => $username,
    'password_hash' => $hash,
    'display_name' => $displayName === '' ? null : $displayName,
]);

fwrite(STDOUT, 'Admin-Konto bereit: ' . $username . "\n");
