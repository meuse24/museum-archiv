<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';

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
    $role = $_SESSION['role'] ?? null;

    if ($id === null || $username === null || $role === null) {
        return null;
    }

    return [
        'id' => (int) $id,
        'username' => (string) $username,
        'role' => (string) $role,
    ];
}

function museum_require_login(): array
{
    $user = museum_auth_user();
    if ($user === null) {
        museum_send_error('unauthorized', 401);
    }
    return $user;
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
    $stmt = $pdo->prepare('SELECT id, username, password_hash, role FROM `user` WHERE username = :username');
    $stmt->execute(['username' => $username]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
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
    $_SESSION['role'] = (string) $row['role'];

    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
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
