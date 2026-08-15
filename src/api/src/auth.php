<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/BenutzerRepository.php';

function museum_auth_session_path(): string
{
    $base = museum_base_path();
    if ($base === '') {
        return '/';
    }
    if (substr($base, -1) !== '/') {
        $base .= '/';
    }
    return $base;
}

function museum_auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $forceSecure = getenv('MUSEUM_FORCE_SECURE_COOKIES');
    $forceSecure = $forceSecure !== false && in_array(strtolower(trim((string) $forceSecure)), ['1', 'true', 'yes', 'ja', 'on'], true);
    $secure = $forceSecure || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    $sameSite = getenv('MUSEUM_SESSION_SAMESITE');
    $sameSite = $sameSite === false ? 'Lax' : trim((string) $sameSite);
    if ($sameSite === '') {
        $sameSite = 'Lax';
    }
    $allowedSameSite = ['Lax', 'Strict', 'None'];
    if (!in_array($sameSite, $allowedSameSite, true)) {
        $sameSite = 'Lax';
    }

    session_name('museum_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => museum_auth_session_path(),
        'secure' => $secure,
        'httponly' => true,
        'samesite' => $sameSite,
    ]);
    session_start();
}

function museum_auth_user(): ?array
{
    museum_auth_start_session();

    $id = $_SESSION['user_id'] ?? null;
    $username = $_SESSION['username'] ?? null;
    $displayName = $_SESSION['display_name'] ?? null;
    $role = $_SESSION['role'] ?? null;

    if ($id === null || $username === null || $role === null) {
        return null;
    }

    return [
        'id' => (int) $id,
        'username' => (string) $username,
        'display_name' => is_string($displayName) ? $displayName : null,
        'role' => (string) $role,
    ];
}

function museum_require_login(?PDO $pdo = null): array
{
    $user = museum_auth_user();
    if ($user === null) {
        museum_send_error('unauthorized', 401);
    }

    $current = (new BenutzerRepository($pdo ?? museum_pdo()))->aktiverNachId((int) $user['id']);
    if ($current === null) {
        museum_auth_logout();
        museum_send_error('unauthorized', 401);
    }

    $sessionVersion = $_SESSION['auth_version'] ?? null;
    $currentVersion = (int) ($current['auth_version'] ?? 1);
    if ($sessionVersion !== null && (int) $sessionVersion !== $currentVersion) {
        museum_auth_logout();
        museum_send_error('unauthorized', 401);
    }

    $_SESSION['username'] = (string) $current['username'];
    $_SESSION['display_name'] = isset($current['display_name']) ? (string) $current['display_name'] : null;
    $_SESSION['role'] = (string) $current['role'];
    $_SESSION['auth_version'] = $currentVersion;

    return [
        'id' => (int) $current['id'],
        'username' => (string) $current['username'],
        'display_name' => isset($current['display_name']) ? (string) $current['display_name'] : null,
        'role' => (string) $current['role'],
    ];
}

function museum_require_role(array $roles): array
{
    $user = museum_require_login();
    if (!in_array($user['role'], $roles, true)) {
        museum_send_error('forbidden', 403);
    }
    return $user;
}

function museum_auth_hash_password(string $password): string
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($hash) || $hash === '') {
        museum_send_error('password_hash_failed', 500);
    }
    return $hash;
}

function museum_auth_login(PDO $pdo, string $username, string $password): ?array
{
    $row = (new BenutzerRepository($pdo))->anmeldedaten($username);
    if ($row === null) {
        return null;
    }

    $hash = (string) ($row['password_hash'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
        return null;
    }

    museum_auth_start_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['username'] = (string) $row['username'];
    $_SESSION['display_name'] = isset($row['display_name']) ? (string) $row['display_name'] : null;
    $_SESSION['role'] = (string) $row['role'];
    $_SESSION['auth_version'] = (int) ($row['auth_version'] ?? 1);

    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'display_name' => isset($row['display_name']) ? (string) $row['display_name'] : null,
        'role' => (string) $row['role'],
    ];
}

function museum_auth_logout(): void
{
    museum_auth_start_session();

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
