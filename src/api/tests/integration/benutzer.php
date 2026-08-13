<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/BenutzerRepository.php';

function assertBenutzer(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertBenutzer(
    $config['name'] === 'museum_v2',
    'Integration test refused database ' . $config['name'] . '; expected museum_v2'
);

$pdo = museum_create_pdo($config);
$repository = new BenutzerRepository($pdo);
$suffix = bin2hex(random_bytes(6));
$username = 'test_' . $suffix;
$password = 'Testpasswort9';

$pdo->beginTransaction();
try {
    $id = $repository->anlegen(
        $username,
        museum_auth_hash_password($password),
        'Integrationstest',
        'erfasser'
    );

    $created = $repository->nachId($id);
    assertBenutzer($created !== null, 'Created user cannot be read');
    assertBenutzer($created['username'] === $username, 'Username mapping is incorrect');
    assertBenutzer($created['display_name'] === 'Integrationstest', 'Display name mapping is incorrect');
    assertBenutzer($created['role'] === 'erfasser', 'Role mapping is incorrect');
    assertBenutzer((int) $created['active'] === 1, 'New user is not active');

    $loggedIn = museum_auth_login($pdo, $username, $password);
    assertBenutzer($loggedIn !== null, 'Active user cannot log in');
    assertBenutzer($loggedIn['display_name'] === 'Integrationstest', 'Login omits display name');
    assertBenutzer($loggedIn['role'] === 'erfasser', 'Login omits role');
    assertBenutzer($repository->aktiverNachId($id) !== null, 'Active session lookup failed');
    $sessionUser = museum_require_login($pdo);
    assertBenutzer($sessionUser['id'] === $id, 'Protected request did not refresh the active session');

    assertBenutzer(
        $repository->aktualisieren($id, ['display_name' => 'Geändert', 'role' => 'admin', 'active' => false]),
        'User update failed'
    );
    assertBenutzer(museum_auth_login($pdo, $username, $password) === null, 'Inactive user can log in');
    assertBenutzer($repository->aktiverNachId($id) === null, 'Inactive user remains session-eligible');

    assertBenutzer($repository->aktualisieren($id, ['active' => true]), 'Reactivation failed');
    assertBenutzer($repository->softLoeschen($id), 'Soft delete failed');
    assertBenutzer($repository->nachId($id) === null, 'Soft-deleted user remains in administration');
    assertBenutzer(museum_auth_login($pdo, $username, $password) === null, 'Soft-deleted user can log in');

    $raw = $pdo->prepare('SELECT aktiv, deleted_at FROM benutzer WHERE id = :id');
    $raw->execute(['id' => $id]);
    $deleted = $raw->fetch();
    assertBenutzer(is_array($deleted), 'Soft delete physically removed the user');
    assertBenutzer((int) $deleted['aktiv'] === 0, 'Soft delete did not deactivate the user');
    assertBenutzer($deleted['deleted_at'] !== null, 'Soft delete did not set deleted_at');

    // Ein geloeschter Name darf nicht verbrannt sein. uq_benutzer_name gilt
    // ueber die ganze Spalte, das Loeschen setzt aber nur deleted_at - ein
    // einfaches INSERT scheiterte hier frueher mit 409 an einem Konto, das
    // die Benutzerverwaltung gar nicht mehr anzeigt.
    $neuerHash = museum_auth_hash_password($password . 'x');
    $wiederId = $repository->anlegen($username, $neuerHash, 'Wiederbelebt', 'admin');
    assertBenutzer($wiederId === $id, 'Reusing a deleted name created a second row instead of reviving it');
    $wieder = $repository->nachId($id);
    assertBenutzer(is_array($wieder), 'Revived user is not visible in administration');
    assertBenutzer($wieder['display_name'] === 'Wiederbelebt', 'Revived user kept the old display name');
    assertBenutzer($wieder['role'] === 'admin', 'Revived user kept the old role');
    assertBenutzer((int) $wieder['active'] === 1, 'Revived user is still inactive');
    assertBenutzer(museum_auth_login($pdo, $username, $password . 'x') !== null, 'Revived user cannot log in');
    museum_auth_logout();

    // Ein aktiver Namensvetter bleibt dagegen ein Konflikt.
    $doppelt = false;
    try {
        $repository->anlegen($username, $neuerHash, 'Zweiter', 'erfasser');
    } catch (BenutzerDuplikatException) {
        $doppelt = true;
    }
    assertBenutzer($doppelt, 'Creating a second active user with the same name was allowed');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    museum_auth_logout();
}

fwrite(STDOUT, "User integration OK: login, roles, active flag and soft delete\n");
