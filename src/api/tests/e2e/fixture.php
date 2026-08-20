<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/auth.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const MUSEUM_E2E_USERNAME = 'playwright_e2e';
const MUSEUM_E2E_EMAIL = 'playwright-e2e@example.invalid';

function museum_e2e_cleanup(PDO $pdo): void
{
    $benutzer = $pdo->prepare('SELECT id FROM benutzer WHERE benutzername = :username FOR UPDATE');
    $benutzer->execute(['username' => MUSEUM_E2E_USERNAME]);
    $benutzerId = $benutzer->fetchColumn();
    if ($benutzerId === false) {
        return;
    }

    // Das Konto ist ausschliesslich fuer diesen E2E-Lauf reserviert. Damit
    // verschwinden auch Entwuerfe, falls der Browser vor dem UI-Loeschen
    // abbricht. Abhaengige Exponatdaten besitzen ON DELETE CASCADE.
    $pdo->prepare('DELETE FROM exponat WHERE created_by = :created_by OR updated_by = :updated_by')
        ->execute(['created_by' => (int) $benutzerId, 'updated_by' => (int) $benutzerId]);
    $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => (int) $benutzerId]);
}

$aktion = $argv[1] ?? '';
if (!in_array($aktion, ['prepare', 'cleanup'], true)) {
    fwrite(STDERR, "Aufruf: php fixture.php prepare|cleanup\n");
    exit(2);
}

$config = museum_database_config();
if ($config['name'] !== 'museum_v2') {
    fwrite(STDERR, 'E2E-Fixture verweigert Datenbank ' . $config['name'] . "; erwartet wird museum_v2.\n");
    exit(2);
}

$pdo = museum_create_pdo($config);
$pdo->beginTransaction();
try {
    museum_e2e_cleanup($pdo);

    if ($aktion === 'prepare') {
        $passwort = 'E2E-' . bin2hex(random_bytes(12));
        $stmt = $pdo->prepare(
            'INSERT INTO benutzer '
            . '(benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle, aktiv) '
            . "VALUES (:username, :password_hash, :email, CURRENT_TIMESTAMP, 'Playwright E2E', 'admin', 1)"
        );
        $stmt->execute([
            'username' => MUSEUM_E2E_USERNAME,
            'password_hash' => museum_auth_hash_password($passwort),
            'email' => MUSEUM_E2E_EMAIL,
        ]);
        $pdo->commit();
        fwrite(STDOUT, json_encode([
            'username' => MUSEUM_E2E_USERNAME,
            'password' => $passwort,
        ], JSON_THROW_ON_ERROR) . PHP_EOL);
        exit(0);
    }

    $pdo->commit();
    fwrite(STDOUT, "Playwright-E2E-Fixture bereinigt.\n");
} catch (Throwable $fehler) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'E2E-Fixture fehlgeschlagen: ' . $fehler->getMessage() . PHP_EOL);
    exit(1);
}
