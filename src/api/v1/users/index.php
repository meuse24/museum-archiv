<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/validation.php';
require_once __DIR__ . '/../../src/BenutzerRepository.php';
require_once __DIR__ . '/../../src/BenutzerTokenService.php';
require_once __DIR__ . '/../../src/Mailer.php';

museum_apply_cors([], ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS']);
museum_apply_rate_limit('users');

$method = museum_allow_methods(['GET', 'POST', 'PATCH', 'DELETE']);
$pathInfo = museum_request_path();
$segments = $pathInfo === '' ? [] : explode('/', $pathInfo);

/** @param array<string, mixed> $user */
function museum_user_invitation_purpose(array $user): ?string
{
    if (!(bool) ($user['password_set'] ?? false)) {
        return 'initial_password';
    }
    if (!(bool) ($user['email_verified'] ?? false)) {
        return 'email_verification';
    }
    return null;
}

/**
 * @param array<string, mixed> $user
 * @return array{email_sent: bool, delivery_status: 'sent'|'cooldown'|'failed'}
 */
function museum_user_send_token(BenutzerTokenService $tokens, array $user, string $purpose, bool $bypassCooldown = false): array
{
    $token = $tokens->ausstellen((int) $user['id'], $purpose, $bypassCooldown);
    if ($token === null) {
        return ['email_sent' => false, 'delivery_status' => 'cooldown'];
    }
    try {
        $username = (string) ($user['username'] ?? '');
        museum_token_mail_senden(
            museum_mailer(),
            (string) $user['email'],
            $purpose,
            museum_token_url($purpose, $token, $username),
            $username
        );
        return ['email_sent' => true, 'delivery_status' => 'sent'];
    } catch (Throwable $e) {
        museum_log_event('error', 'auth_mail_failed', [
            'user_id' => (int) $user['id'],
            'purpose' => $purpose,
            'exception' => $e::class,
        ]);
        return ['email_sent' => false, 'delivery_status' => 'failed'];
    }
}

try {
    $pdo = museum_pdo();
    $repository = new BenutzerRepository($pdo);
    $tokens = new BenutzerTokenService($pdo);
    $actor = museum_require_role(['admin']);

    if ($method === 'GET') {
        if ($segments !== []) {
            museum_send_error('not_found', 404);
        }
        museum_send_json($repository->alle());
    }

    if ($method === 'POST' && $segments === []) {
        museum_csrf_verify();
        $data = museum_read_json_body();
        $fields = [];
        $username = isset($data['username']) ? trim((string) $data['username']) : '';
        if ($username === '') {
            $fields['username'] = 'required';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $fields['username'] = 'invalid';
        }
        $email = museum_normalize_email((string) ($data['email'] ?? ''));
        if (($emailError = museum_email_validation_error($email, true)) !== null) {
            $fields['email'] = $emailError;
        }
        $displayName = isset($data['display_name']) ? trim((string) $data['display_name']) : null;
        if ($displayName === '') {
            $displayName = null;
        } elseif ($displayName !== null && museum_utf8_length($displayName) > 120) {
            $fields['display_name'] = 'too_long';
        }
        if (array_key_exists('password', $data)) {
            $fields['password'] = 'not_allowed';
        }
        $role = isset($data['role']) ? (string) $data['role'] : 'erfasser';
        if (!in_array($role, ['erfasser', 'admin'], true)) {
            $fields['role'] = 'invalid';
        }
        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }
        $id = $repository->anlegen($username, $email, $displayName, $role);
        $user = $repository->nachId($id) ?? ['id' => $id, 'email' => $email, 'username' => $username];
        $delivery = museum_user_send_token($tokens, $user, 'initial_password');
        museum_log_event('info', 'user_created', [
            'user_id' => $id,
            'role' => $role,
            'actor_id' => $actor['id'],
            'invitation_email_sent' => $delivery['email_sent'],
            'invitation_delivery_status' => $delivery['delivery_status'],
        ]);
        museum_send_json($user + [
            'invitation_email_sent' => $delivery['email_sent'],
            'invitation_delivery_status' => $delivery['delivery_status'],
        ], 201);
    }

    if (count($segments) < 1 || count($segments) > 2 || !ctype_digit($segments[0])) {
        museum_send_error('not_found', 404);
    }
    $userId = (int) $segments[0];

    if ($method === 'POST' && count($segments) === 2) {
        museum_csrf_verify();
        $user = $repository->nachId($userId);
        if ($user === null) {
            museum_send_error('not_found', 404);
        }
        if ($segments[1] === 'invitation') {
            if (!(bool) $user['active']) {
                museum_send_error('account_not_ready', 409);
            }
            $data = museum_read_json_body(true);
            $deliver = (string) ($data['deliver'] ?? 'mail');
            if (!in_array($deliver, ['mail', 'link'], true)) {
                museum_send_error('validation_error', 400, ['fields' => ['deliver' => 'invalid']]);
            }
            $purpose = museum_user_invitation_purpose($user);
            if ($purpose === null) {
                museum_send_json(['email_sent' => false, 'already_complete' => true]);
            }
            if ($deliver === 'link') {
                museum_apply_rate_limit('invitation_link', 20, 600);
                $token = $tokens->ausstellen($userId, $purpose, true);
                $url = museum_token_url($purpose, (string) $token, (string) ($user['username'] ?? ''));
                museum_log_event('warn', 'invitation_link_revealed', [
                    'user_id' => $userId,
                    'actor_id' => $actor['id'],
                ]);
                museum_send_json(['invitation_url' => $url]);
            }
            museum_apply_rate_limit('auth_mail', 5, 600);
            $delivery = museum_user_send_token($tokens, $user, $purpose);
            museum_log_event('info', 'invitation_mail_requested', [
                'user_id' => $userId,
                'actor_id' => $actor['id'],
                'email_sent' => $delivery['email_sent'],
                'delivery_status' => $delivery['delivery_status'],
            ]);
            museum_send_json($delivery);
        }
        if ($segments[1] === 'password-reset-email') {
            museum_apply_rate_limit('auth_mail', 5, 600);
            if (!(bool) $user['active'] || !(bool) $user['password_set'] || !(bool) $user['email_verified']) {
                museum_send_error('account_not_ready', 409);
            }
            $delivery = museum_user_send_token($tokens, $user, 'password_reset');
            museum_log_event('info', 'password_reset_mail_requested', [
                'user_id' => $userId,
                'actor_id' => $actor['id'],
                'email_sent' => $delivery['email_sent'],
                'delivery_status' => $delivery['delivery_status'],
            ]);
            museum_send_json($delivery);
        }
        museum_send_error('not_found', 404);
    }

    if (count($segments) !== 1) {
        museum_send_error('not_found', 404);
    }

    if ($method === 'PATCH') {
        museum_csrf_verify();
        $before = $repository->nachId($userId);
        if ($before === null) {
            museum_send_error('not_found', 404);
        }
        $data = museum_read_json_body();
        $fields = [];
        $changes = [];
        if (array_key_exists('password', $data)) {
            $fields['password'] = 'not_allowed';
        }
        if (array_key_exists('email', $data)) {
            $email = museum_normalize_email((string) $data['email']);
            if (($emailError = museum_email_validation_error($email, true)) !== null) {
                $fields['email'] = $emailError;
            } elseif ($email !== (string) $before['email']) {
                $changes['email'] = $email;
            }
        }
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
        $delivery = null;
        if (isset($changes['email'])) {
            $tokens->widerrufen($userId);
            $after = $repository->nachId($userId);
            $purpose = is_array($after) ? museum_user_invitation_purpose($after) : null;
            $delivery = is_array($after) && $purpose !== null
                ? museum_user_send_token($tokens, $after, $purpose, true)
                : ['email_sent' => false, 'delivery_status' => 'failed'];
        }
        museum_log_event('info', 'user_updated', ['user_id' => $userId, 'actor_id' => $actor['id']]);
        $response = $repository->nachId($userId) ?? ['id' => $userId];
        if ($delivery !== null) {
            $response['verification_email_sent'] = $delivery['email_sent'];
            $response['verification_delivery_status'] = $delivery['delivery_status'];
        }
        museum_send_json($response);
    }

    if ($method === 'DELETE') {
        museum_csrf_verify();
        if ($userId === (int) $actor['id']) {
            museum_send_error('cannot_delete_self', 400);
        }
        $tokens->widerrufen($userId);
        if (!$repository->softLoeschen($userId)) {
            museum_send_error('not_found', 404);
        }
        museum_log_event('info', 'user_deleted', ['user_id' => $userId, 'actor_id' => $actor['id']]);
        http_response_code(204);
        exit;
    }
    museum_send_error('not_found', 404);
} catch (BenutzerDuplikatException $e) {
    museum_send_json(['error' => $e->field === 'email' ? 'duplicate_email' : 'duplicate_username'], 409);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        $message = $e->getMessage();
        museum_send_json(['error' => str_contains($message, 'uq_benutzer_email') ? 'duplicate_email' : 'duplicate_username'], 409);
    }
    museum_log_event('error', 'db_error', ['sqlstate' => $e->getCode(), 'message' => $e->getMessage()]);
    throw $e;
} catch (Throwable $e) {
    $payload = museum_debug_enabled() ? ['detail' => $e->getMessage()] : [];
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
