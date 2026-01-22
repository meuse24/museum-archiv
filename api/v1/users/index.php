<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/validation.php';

museum_apply_cors([], ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS']);
museum_apply_rate_limit('users');

$method = museum_allow_methods(['GET', 'POST', 'PATCH', 'DELETE']);
$pathInfo = museum_request_path();
$segments = $pathInfo === '' ? [] : explode('/', $pathInfo);

try {
    $pdo = museum_pdo();
    $actor = museum_require_role(['admin']);

    if ($method === 'GET') {
        if ($segments !== []) {
            museum_send_error('not_found', 404);
        }

        $stmt = $pdo->query('SELECT id, username, role, created_at, updated_at FROM `user` ORDER BY username ASC');
        museum_send_json($stmt->fetchAll());
    }

    if ($method === 'POST') {
        museum_csrf_verify();
        if ($segments !== []) {
            museum_send_error('not_found', 404);
        }

        $data = museum_read_json_body();
        $fields = [];

        $username = isset($data['username']) ? trim((string) $data['username']) : '';
        if ($username === '') {
            $fields['username'] = 'required';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $fields['username'] = 'invalid';
        }

        $password = isset($data['password']) ? (string) $data['password'] : '';
        $passwordError = museum_password_validation_error($password, true);
        if ($passwordError !== null) {
            $fields['password'] = $passwordError;
        }

        $role = isset($data['role']) ? (string) $data['role'] : 'user';
        if (!in_array($role, ['user', 'admin'], true)) {
            $fields['role'] = 'invalid';
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        $hash = museum_auth_hash_password($password);

        $stmt = $pdo->prepare('INSERT INTO `user` (username, password_hash, role) VALUES (:username, :password_hash, :role)');
        $stmt->execute([
            'username' => $username,
            'password_hash' => $hash,
            'role' => $role,
        ]);

        $id = (int) $pdo->lastInsertId();

        museum_log_event('info', 'user_created', [
            'user_id' => $id,
            'role' => $role,
            'actor_id' => $actor['id'],
        ]);

        $stmt = $pdo->prepare('SELECT id, username, role, created_at, updated_at FROM `user` WHERE id = :id');
        $stmt->execute(['id' => $id]);
        museum_send_json($stmt->fetch() ?: ['id' => $id], 201);
    }

    if ($segments === [] || !ctype_digit($segments[0])) {
        museum_send_error('not_found', 404);
    }

    $userId = (int) $segments[0];

    if ($method === 'PATCH') {
        museum_csrf_verify();
        $data = museum_read_json_body();
        $fields = [];

        $role = null;
        $password = null;

        if (array_key_exists('role', $data)) {
            $role = (string) $data['role'];
            if (!in_array($role, ['user', 'admin'], true)) {
                $fields['role'] = 'invalid';
            }
        }

        if (array_key_exists('password', $data)) {
            $password = (string) $data['password'];
            $passwordError = museum_password_validation_error($password, true);
            if ($passwordError !== null) {
                $fields['password'] = $passwordError;
            }
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        if ($role === null && $password === null) {
            museum_send_error('validation_error', 400, ['fields' => ['_schema' => 'empty']]);
        }

        if ($userId === (int) $actor['id'] && $role !== null && $role !== $actor['role']) {
            museum_send_error('cannot_demote_self', 400);
        }

        $set = [];
        $params = ['id' => $userId];

        if ($role !== null) {
            $set[] = 'role = :role';
            $params['role'] = $role;
        }
        if ($password !== null) {
            $set[] = 'password_hash = :password_hash';
            $params['password_hash'] = museum_auth_hash_password($password);
        }

        $stmt = $pdo->prepare('UPDATE `user` SET ' . implode(', ', $set) . ' WHERE id = :id');
        $stmt->execute($params);

        if ($stmt->rowCount() === 0) {
            $stmt = $pdo->prepare('SELECT id FROM `user` WHERE id = :id');
            $stmt->execute(['id' => $userId]);
            if (!$stmt->fetch()) {
                museum_send_error('not_found', 404);
            }
        }

        museum_log_event('info', 'user_updated', [
            'user_id' => $userId,
            'actor_id' => $actor['id'],
        ]);

        $stmt = $pdo->prepare('SELECT id, username, role, created_at, updated_at FROM `user` WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        museum_send_json($stmt->fetch() ?: ['id' => $userId]);
    }

    if ($method === 'DELETE') {
        museum_csrf_verify();
        if ($userId === (int) $actor['id']) {
            museum_send_error('cannot_delete_self', 400);
        }

        $stmt = $pdo->prepare('DELETE FROM `user` WHERE id = :id');
        $stmt->execute(['id' => $userId]);

        if ($stmt->rowCount() === 0) {
            museum_send_error('not_found', 404);
        }

        museum_log_event('info', 'user_deleted', [
            'user_id' => $userId,
            'actor_id' => $actor['id'],
        ]);

        http_response_code(204);
        exit;
    }

    museum_send_error('not_found', 404);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getCode() === '23000') {
        $message = $e->getMessage();
        if (strpos($message, 'uq_user_username') !== false) {
            museum_log_event('warn', 'db_duplicate', ['error' => 'duplicate_username', 'sqlstate' => $e->getCode()]);
            museum_send_json(['error' => 'duplicate_username'], 409);
        }
        museum_log_event('warn', 'db_duplicate', ['error' => 'duplicate', 'sqlstate' => $e->getCode()]);
        museum_send_json(['error' => 'duplicate'], 409);
    }

    museum_log_event('error', 'db_error', ['sqlstate' => $e->getCode(), 'message' => $e->getMessage()]);
    throw $e;
} catch (Throwable $e) {
    $payload = [];
    if (getenv('MUSEUM_DEBUG') === '1') {
        $payload['detail'] = $e->getMessage();
    }
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
