<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/validation.php';
require_once __DIR__ . '/../../src/BenutzerRepository.php';

museum_apply_cors([], ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS']);
museum_apply_rate_limit('users');

$method = museum_allow_methods(['GET', 'POST', 'PATCH', 'DELETE']);
$pathInfo = museum_request_path();
$segments = $pathInfo === '' ? [] : explode('/', $pathInfo);

try {
    $pdo = museum_pdo();
    $repository = new BenutzerRepository($pdo);
    $actor = museum_require_role(['admin']);

    if ($method === 'GET') {
        if ($segments !== []) {
            museum_send_error('not_found', 404);
        }
        museum_send_json($repository->alle());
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

        $displayName = isset($data['display_name']) ? trim((string) $data['display_name']) : null;
        if ($displayName === '') {
            $displayName = null;
        } elseif ($displayName !== null && museum_utf8_length($displayName) > 120) {
            $fields['display_name'] = 'too_long';
        }

        $password = isset($data['password']) ? (string) $data['password'] : '';
        $passwordError = museum_password_validation_error($password, true);
        if ($passwordError !== null) {
            $fields['password'] = $passwordError;
        }

        $role = isset($data['role']) ? (string) $data['role'] : 'erfasser';
        if (!in_array($role, ['erfasser', 'admin'], true)) {
            $fields['role'] = 'invalid';
        }
        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        $id = $repository->anlegen(
            $username,
            museum_auth_hash_password($password),
            $displayName,
            $role
        );
        museum_log_event('info', 'user_created', [
            'user_id' => $id,
            'role' => $role,
            'actor_id' => $actor['id'],
        ]);
        museum_send_json($repository->nachId($id) ?? ['id' => $id], 201);
    }

    if (count($segments) !== 1 || !ctype_digit($segments[0])) {
        museum_send_error('not_found', 404);
    }
    $userId = (int) $segments[0];

    if ($method === 'PATCH') {
        museum_csrf_verify();
        $data = museum_read_json_body();
        $fields = [];
        $changes = [];

        if (array_key_exists('display_name', $data)) {
            $displayName = $data['display_name'] === null ? null : trim((string) $data['display_name']);
            if ($displayName === '') {
                $displayName = null;
            } elseif (museum_utf8_length($displayName) > 120) {
                $fields['display_name'] = 'too_long';
            }
            $changes['display_name'] = $displayName;
        }
        if (array_key_exists('role', $data)) {
            $role = (string) $data['role'];
            if (!in_array($role, ['erfasser', 'admin'], true)) {
                $fields['role'] = 'invalid';
            }
            $changes['role'] = $role;
        }
        if (array_key_exists('active', $data)) {
            if (!is_bool($data['active'])) {
                $fields['active'] = 'invalid';
            } else {
                $changes['active'] = $data['active'];
            }
        }
        if (array_key_exists('password', $data)) {
            $password = (string) $data['password'];
            $passwordError = museum_password_validation_error($password, true);
            if ($passwordError !== null) {
                $fields['password'] = $passwordError;
            } else {
                $changes['password_hash'] = museum_auth_hash_password($password);
            }
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }
        if ($changes === []) {
            museum_send_error('validation_error', 400, ['fields' => ['_schema' => 'empty']]);
        }
        if ($userId === (int) $actor['id']) {
            if (isset($changes['role']) && $changes['role'] !== $actor['role']) {
                museum_send_error('cannot_demote_self', 400);
            }
            if (array_key_exists('active', $changes) && $changes['active'] === false) {
                museum_send_error('cannot_deactivate_self', 400);
            }
        }
        if (!$repository->aktualisieren($userId, $changes)) {
            museum_send_error('not_found', 404);
        }

        museum_log_event('info', 'user_updated', ['user_id' => $userId, 'actor_id' => $actor['id']]);
        museum_send_json($repository->nachId($userId) ?? ['id' => $userId]);
    }

    if ($method === 'DELETE') {
        museum_csrf_verify();
        if ($userId === (int) $actor['id']) {
            museum_send_error('cannot_delete_self', 400);
        }
        if (!$repository->softLoeschen($userId)) {
            museum_send_error('not_found', 404);
        }

        museum_log_event('info', 'user_deleted', ['user_id' => $userId, 'actor_id' => $actor['id']]);
        http_response_code(204);
        exit;
    }

    museum_send_error('not_found', 404);
} catch (BenutzerDuplikatException) {
    museum_send_json(['error' => 'duplicate_username'], 409);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        if (strpos($e->getMessage(), 'uq_benutzer_name') !== false) {
            museum_send_json(['error' => 'duplicate_username'], 409);
        }
        museum_send_json(['error' => 'duplicate'], 409);
    }
    museum_log_event('error', 'db_error', ['sqlstate' => $e->getCode(), 'message' => $e->getMessage()]);
    throw $e;
} catch (Throwable $e) {
    $payload = museum_debug_enabled() ? ['detail' => $e->getMessage()] : [];
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
