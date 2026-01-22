<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/validation.php';

museum_apply_cors([], ['GET', 'POST', 'OPTIONS']);
museum_apply_rate_limit('auth');

$method = museum_allow_methods(['GET', 'POST']);
$pathInfo = museum_request_path();

try {
    if ($pathInfo === 'csrf-token' && $method === 'GET') {
        $token = museum_csrf_token();
        $response = ['csrf_token' => $token];

        // Im Debug-Modus: DB-Info mitliefern
        if (getenv('MUSEUM_DEBUG') === '1') {
            $response['debug'] = [
                'db' => museum_db_info(),
            ];
        }

        museum_send_json($response);
    }

    if ($pathInfo === 'me' && $method === 'GET') {
        $user = museum_auth_user();
        if ($user === null) {
            museum_send_error('unauthorized', 401);
        }
        museum_send_json($user);
    }

    if ($pathInfo === 'login' && $method === 'POST') {
        museum_apply_rate_limit('auth_login', 5, 60);

        $pdo = museum_pdo();
        $data = museum_read_json_body();
        $fields = [];

        $username = isset($data['username']) ? trim((string) $data['username']) : '';
        if ($username === '') {
            $fields['username'] = 'required';
        }

        $password = isset($data['password']) ? (string) $data['password'] : '';
        if ($password === '') {
            $fields['password'] = 'required';
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        $user = museum_auth_login($pdo, $username, $password);
        if ($user === null) {
            museum_send_error('invalid_credentials', 401);
        }

        museum_log_event('info', 'auth_login', [
            'user_id' => $user['id'],
            'role' => $user['role'],
        ]);

        museum_send_json($user);
    }

    if ($pathInfo === 'logout' && $method === 'POST') {
        museum_csrf_verify();
        $user = museum_auth_user();
        museum_auth_logout();

        if ($user !== null) {
            museum_log_event('info', 'auth_logout', [
                'user_id' => $user['id'],
                'role' => $user['role'],
            ]);
        }

        http_response_code(204);
        exit;
    }

    if ($pathInfo === 'password' && $method === 'POST') {
        museum_csrf_verify();
        $user = museum_require_login();

        $pdo = museum_pdo();
        $data = museum_read_json_body();
        $fields = [];

        $old = isset($data['old_password']) ? (string) $data['old_password'] : '';
        if ($old === '') {
            $fields['old_password'] = 'required';
        }

        $next = isset($data['new_password']) ? (string) $data['new_password'] : '';
        $passwordError = museum_password_validation_error($next, true);
        if ($passwordError !== null) {
            $fields['new_password'] = $passwordError;
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        $stmt = $pdo->prepare('SELECT password_hash FROM `user` WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        $row = $stmt->fetch();
        $hash = is_array($row) ? (string) ($row['password_hash'] ?? '') : '';
        if ($hash === '' || !password_verify($old, $hash)) {
            museum_send_error('old_password_incorrect', 400);
        }

        $newHash = museum_auth_hash_password($next);
        $stmt = $pdo->prepare('UPDATE `user` SET password_hash = :password_hash WHERE id = :id');
        $stmt->execute([
            'id' => $user['id'],
            'password_hash' => $newHash,
        ]);

        museum_log_event('info', 'auth_password_changed', [
            'user_id' => $user['id'],
            'role' => $user['role'],
        ]);

        http_response_code(204);
        exit;
    }

    museum_send_error('not_found', 404);
} catch (Throwable $e) {
    $payload = [];
    if (getenv('MUSEUM_DEBUG') === '1') {
        $payload['detail'] = $e->getMessage();
    }
    museum_log_event('error', 'internal_server_error', [
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ]);
    museum_send_error('internal_server_error', 500, $payload);
}
