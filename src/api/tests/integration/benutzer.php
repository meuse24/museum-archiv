<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/BenutzerRepository.php';
require_once __DIR__ . '/../../src/BenutzerTokenService.php';
require_once __DIR__ . '/../../src/Mailer.php';

function assertBenutzer(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

final class BenutzerTestMailer implements MuseumMailer
{
    public string $text = '';
    public string $html = '';

    public function senden(string $empfaenger, string $betreff, string $text, string $html): void
    {
        $this->text = $text;
        $this->html = $html;
    }
}

$config = museum_database_config();
assertBenutzer($config['name'] === 'museum_test', 'Integration test refused database ' . $config['name']);
$pdo = museum_create_pdo($config);
$repository = new BenutzerRepository($pdo);
$tokens = new BenutzerTokenService($pdo);
$suffix = bin2hex(random_bytes(6));
$username = 'test_' . $suffix;
$email = $username . '@example.invalid';
$password = 'Testpasswort9';

foreach (['initial_password', 'password_reset', 'email_verification'] as $mailPurpose) {
    $testMailer = new BenutzerTestMailer();
    $testUrl = museum_token_url($mailPurpose, 'test-token', $username);
    museum_token_mail_senden($testMailer, $email, $mailPurpose, $testUrl, $username);
    assertBenutzer(
        str_contains($testUrl, '&username=' . rawurlencode($username)),
        $mailPurpose . ' URL omits username'
    );
    assertBenutzer(
        str_contains($testMailer->text, 'Ihr Benutzername: ' . $username),
        $mailPurpose . ' text mail omits username'
    );
    assertBenutzer(
        str_contains($testMailer->text, 'Zugangsdaten sicher'),
        $mailPurpose . ' mail omits credential guidance'
    );
    assertBenutzer(
        str_contains($testMailer->html, '<strong>' . $username . '</strong>'),
        $mailPurpose . ' HTML mail omits username'
    );
}

$pdo->beginTransaction();
try {
    $id = $repository->anlegen($username, $email, 'Integrationstest', 'erfasser');
    $created = $repository->nachId($id);
    assertBenutzer(is_array($created), 'Created user cannot be read');
    assertBenutzer($created['email'] === $email, 'Email mapping is incorrect');
    assertBenutzer(!(bool) $created['email_verified'], 'New email is unexpectedly verified');
    assertBenutzer(!(bool) $created['password_set'], 'New user unexpectedly has a password');
    assertBenutzer(museum_auth_login($pdo, $username, $password) === null, 'Invited user can log in');

    $initial = $tokens->ausstellen($id, 'initial_password', true);
    assertBenutzer(is_string($initial), 'Initial token was not created');
    $tokens->einloesen($initial, 'initial_password', $password);
    $ready = $repository->nachId($id);
    assertBenutzer((bool) $ready['email_verified'], 'Initial token did not verify email');
    assertBenutzer((bool) $ready['password_set'], 'Initial token did not set password');
    assertBenutzer(museum_auth_login($pdo, $username, $password) !== null, 'Ready user cannot log in');

    $previousTimezone = date_default_timezone_get();
    date_default_timezone_set('Pacific/Auckland');
    try {
        $verification = $tokens->ausstellen($id, 'email_verification');
        assertBenutzer(is_string($verification), 'First verification token was not created');
        assertBenutzer(
            $tokens->ausstellen($id, 'email_verification') === null,
            'Cooldown depends on the PHP timezone or did not block a second token'
        );
        $pdo->prepare(
            "UPDATE benutzer_token SET created_at = UTC_TIMESTAMP() - INTERVAL 11 MINUTE "
            . "WHERE benutzer_id = :id AND zweck = 'email_verification'"
        )->execute(['id' => $id]);
        assertBenutzer(
            is_string($tokens->ausstellen($id, 'email_verification')),
            'Cooldown did not expire after ten minutes'
        );
    } finally {
        date_default_timezone_set($previousTimezone);
    }

    $oldVersion = (int) $repository->aktiverNachId($id)['auth_version'];
    $reset = $tokens->ausstellen($id, 'password_reset', true);
    $tokens->einloesen((string) $reset, 'password_reset', $password . 'x');
    assertBenutzer(museum_auth_login($pdo, $username, $password) === null, 'Old password survived reset');
    assertBenutzer(museum_auth_login($pdo, $username, $password . 'x') !== null, 'Reset password does not work');
    assertBenutzer((int) $repository->aktiverNachId($id)['auth_version'] > $oldVersion, 'Reset did not increment auth_version');
    $reused = false;
    try { $tokens->einloesen((string) $reset, 'password_reset', $password); } catch (BenutzerTokenException) { $reused = true; }
    assertBenutzer($reused, 'Reset token was reusable');

    assertBenutzer($repository->aktualisieren($id, ['active' => false]), 'Deactivation failed');
    assertBenutzer($repository->aktiverNachId($id) === null, 'Inactive user remains session-eligible');
    assertBenutzer($repository->aktualisieren($id, ['active' => true]), 'Reactivation failed');
    assertBenutzer($repository->softLoeschen($id), 'Soft delete failed');
    $raw = $pdo->prepare('SELECT email, aktiv, deleted_at FROM benutzer WHERE id = :id');
    $raw->execute(['id' => $id]);
    $deleted = $raw->fetch();
    assertBenutzer(str_ends_with((string) $deleted['email'], '@invalid'), 'Soft delete did not anonymize email');

    $revivedId = $repository->anlegen($username, $email, 'Wiederbelebt', 'admin');
    assertBenutzer($revivedId === $id, 'Deleted username was not revived');
    $revived = $repository->nachId($id);
    assertBenutzer(!(bool) $revived['password_set'], 'Revived account retained password');
    assertBenutzer(!(bool) $revived['email_verified'], 'Revived account retained verification');

    $duplicate = false;
    try { $repository->anlegen($username, 'other_' . $email, 'Zweiter', 'erfasser'); }
    catch (BenutzerDuplikatException) { $duplicate = true; }
    assertBenutzer($duplicate, 'Duplicate username was allowed');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    museum_auth_logout();
}

fwrite(STDOUT, "User integration OK: invitation, verification, reset, active flag and soft delete\n");
