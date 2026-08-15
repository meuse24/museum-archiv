<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/BenutzerTokenService.php';
require_once __DIR__ . '/testumgebung.php';

function assertEmailHttp(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

/** @return array{status:int, body:mixed} */
function emailHttpRequest(string $url, string $cookie, string $method = 'GET', ?array $body = null, array $headers = []): array
{
    $handle = curl_init($url);
    $requestHeaders = ['Accept: application/json'];
    if ($body !== null) $requestHeaders[] = 'Content-Type: application/json';
    foreach ($headers as $name => $value) $requestHeaders[] = $name . ': ' . $value;
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($raw)) throw new RuntimeException('HTTP failed: ' . $error);
    return ['status' => $status, 'body' => $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
}

museum_test_bremse_zuruecksetzen();
putenv('MUSEUM_MAIL_TRANSPORT=null');
$pdo = museum_create_pdo(museum_database_config());
$suffix = bin2hex(random_bytes(5));
$adminName = 'mail_admin_' . $suffix;
$newName = 'mail_user_' . $suffix;
$adminPassword = 'Admin-Test-9';
$newPassword = 'Einladung9';
$resetPassword = 'Resetpass9';
$adminId = null;
$newId = null;
$cookieAdmin = tempnam(sys_get_temp_dir(), 'mail-admin-');
$cookieUser = tempnam(sys_get_temp_dir(), 'mail-user-');
$cookiePublic = tempnam(sys_get_temp_dir(), 'mail-public-');
$serverLog = tempnam(sys_get_temp_dir(), 'mail-server-');
$port = random_int(19900, 20799);
$base = 'http://127.0.0.1:' . $port . '/api/v1';
$process = null;

try {
    $insert = $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) "
        . "VALUES (:name, :hash, :email, CURRENT_TIMESTAMP, 'Mail-Test', 'admin')"
    );
    $insert->execute(['name' => $adminName, 'hash' => password_hash($adminPassword, PASSWORD_DEFAULT), 'email' => $adminName . '@example.invalid']);
    $adminId = (int) $pdo->lastInsertId();

    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', dirname(__DIR__, 3)], [
        0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a'],
    ], $pipes);
    assertEmailHttp(is_resource($process), 'Server start failed');
    fclose($pipes[0]);
    for ($i = 0; $i < 30; $i++) {
        usleep(100_000);
        try { if (emailHttpRequest($base . '/auth/index.php?_path=csrf-token', $cookieAdmin)['status'] === 200) break; } catch (Throwable) {}
    }
    $login = emailHttpRequest($base . '/auth/index.php?_path=login', $cookieAdmin, 'POST', ['username' => $adminName, 'password' => $adminPassword]);
    assertEmailHttp($login['status'] === 200, 'Admin login failed');
    $csrf = emailHttpRequest($base . '/auth/index.php?_path=csrf-token', $cookieAdmin)['body']['csrf_token'];
    $csrfHeader = ['X-CSRF-Token' => $csrf];

    $created = emailHttpRequest($base . '/users/index.php', $cookieAdmin, 'POST', [
        'username' => $newName, 'email' => $newName . '@example.invalid', 'display_name' => 'Eingeladen', 'role' => 'erfasser',
    ], $csrfHeader);
    $newId = isset($created['body']['id']) ? (int) $created['body']['id'] : null;
    assertEmailHttp($created['status'] === 201 && !(bool) ($created['body']['password_set'] ?? true), 'Invitation account was not created');

    $forbiddenPassword = emailHttpRequest($base . '/users/index.php', $cookieAdmin, 'POST', [
        'username' => $newName . '_2', 'email' => $newName . '_2@example.invalid', 'password' => 'Forbidden9', 'role' => 'erfasser',
    ], $csrfHeader);
    assertEmailHttp($forbiddenPassword['status'] === 400, 'Admin API accepted password');

    $link = emailHttpRequest($base . '/users/index.php?_path=' . $newId . '/invitation', $cookieAdmin, 'POST', ['deliver' => 'link'], $csrfHeader);
    assertEmailHttp($link['status'] === 200 && isset($link['body']['invitation_url']), 'Invitation link missing');
    $fragment = parse_url((string) $link['body']['invitation_url'], PHP_URL_FRAGMENT);
    parse_str((string) $fragment, $fragmentData);
    $token = (string) ($fragmentData['token'] ?? '');
    assertEmailHttp(($fragmentData['username'] ?? null) === $newName, 'Invitation link omits username');
    $confirmed = emailHttpRequest($base . '/auth/index.php?_path=initial-password/confirm', $cookiePublic, 'POST', ['token' => $token, 'new_password' => $newPassword]);
    assertEmailHttp($confirmed['status'] === 204, 'Initial password token failed');

    $userLogin = emailHttpRequest($base . '/auth/index.php?_path=login', $cookieUser, 'POST', ['username' => $newName, 'password' => $newPassword]);
    assertEmailHttp($userLogin['status'] === 200, 'Invited user cannot login');
    $unknown = emailHttpRequest($base . '/auth/index.php?_path=password-reset/request', $cookiePublic, 'POST', ['email' => 'missing@example.invalid']);
    $known = emailHttpRequest($base . '/auth/index.php?_path=password-reset/request', $cookiePublic, 'POST', ['email' => $newName . '@example.invalid']);
    assertEmailHttp($unknown['status'] === 202 && $known['status'] === 202 && $unknown['body'] === $known['body'], 'Reset request leaks account existence');

    $resetToken = (new BenutzerTokenService($pdo))->ausstellen($newId, 'password_reset', true);
    $reset = emailHttpRequest($base . '/auth/index.php?_path=password-reset/confirm', $cookiePublic, 'POST', ['token' => $resetToken, 'new_password' => $resetPassword]);
    assertEmailHttp($reset['status'] === 204, 'Password reset failed');
    assertEmailHttp(emailHttpRequest($base . '/auth/index.php?_path=me', $cookieUser)['status'] === 401, 'Old session survived reset');
    assertEmailHttp(emailHttpRequest($base . '/auth/index.php?_path=login', $cookieUser, 'POST', ['username' => $newName, 'password' => $resetPassword])['status'] === 200, 'Reset password cannot login');
} finally {
    if (is_resource($process)) proc_terminate($process);
    if ($newId !== null) $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $newId]);
    if ($adminId !== null) $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $adminId]);
    foreach ([$cookieAdmin, $cookieUser, $cookiePublic, $serverLog] as $file) if (is_string($file) && is_file($file)) @unlink($file);
    putenv('MUSEUM_MAIL_TRANSPORT');
}

fwrite(STDOUT, "Email auth HTTP OK: invitation, neutral request, reset and session invalidation\n");
