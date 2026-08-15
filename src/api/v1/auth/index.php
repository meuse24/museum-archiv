<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/validation.php';
require_once __DIR__ . '/../../src/BenutzerTokenService.php';
require_once __DIR__ . '/../../src/Mailer.php';

museum_apply_cors([], ['GET', 'POST', 'OPTIONS']);
museum_apply_rate_limit('auth');

$method = museum_allow_methods(['GET', 'POST']);
$pathInfo = museum_request_path();

try {
    if ($pathInfo === 'csrf-token' && $method === 'GET') {
        $token = museum_csrf_token();
        $response = ['csrf_token' => $token];

        // Im Debug-Modus: DB-Info mitliefern
        if (museum_debug_enabled()) {
            $response['debug'] = [
                'db' => museum_db_info(),
            ];
        }

        museum_send_json($response);
    }

    if ($pathInfo === 'me' && $method === 'GET') {
        museum_send_json(museum_require_login());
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

    if ($pathInfo === 'email-verification/request' && $method === 'POST') {
        museum_apply_rate_limit('auth_mail', 5, 600);
        $pdo = museum_pdo();
        $data = museum_read_json_body();
        $identifier = museum_normalize_email((string) ($data['identifier'] ?? $data['email'] ?? $data['username'] ?? ''));
        $repository = new BenutzerRepository($pdo);
        $row = $identifier === '' ? null : $repository->nachKennung($identifier);
        if (is_array($row)) {
            $purpose = !(bool) $row['password_set']
                ? 'initial_password'
                : (!(bool) $row['email_verified'] ? 'email_verification' : null);
            if ($purpose !== null) {
                $tokens = new BenutzerTokenService($pdo);
                $token = $tokens->ausstellen((int) $row['id'], $purpose);
                if ($token !== null) {
                    try {
                        museum_token_mail_senden(
                            museum_mailer(),
                            (string) $row['email'],
                            $purpose,
                            museum_token_url($purpose, $token, (string) ($row['username'] ?? '')),
                            (string) ($row['username'] ?? '')
                        );
                    } catch (Throwable $e) {
                        museum_log_event('error', 'auth_mail_failed', [
                            'user_id' => (int) $row['id'],
                            'purpose' => $purpose,
                            'exception' => $e::class,
                        ]);
                    }
                }
            }
        }
        museum_send_json(['accepted' => true], 202);
    }

    if ($pathInfo === 'password-reset/request' && $method === 'POST') {
        museum_apply_rate_limit('auth_mail', 5, 600);
        $pdo = museum_pdo();
        $data = museum_read_json_body();
        $email = museum_normalize_email((string) ($data['email'] ?? ''));
        $repository = new BenutzerRepository($pdo);
        $row = museum_email_validation_error($email, true) === null
            ? $repository->nachKennung($email)
            : null;
        if (is_array($row) && (bool) $row['password_set'] && (bool) $row['email_verified']) {
            $tokens = new BenutzerTokenService($pdo);
            $token = $tokens->ausstellen((int) $row['id'], 'password_reset');
            if ($token !== null) {
                try {
                    museum_token_mail_senden(
                        museum_mailer(),
                        (string) $row['email'],
                        'password_reset',
                        museum_token_url('password_reset', $token, (string) ($row['username'] ?? '')),
                        (string) ($row['username'] ?? '')
                    );
                } catch (Throwable $e) {
                    museum_log_event('error', 'auth_mail_failed', [
                        'user_id' => (int) $row['id'],
                        'purpose' => 'password_reset',
                        'exception' => $e::class,
                    ]);
                }
            }
        }
        museum_send_json(['accepted' => true], 202);
    }

    $confirmPurposes = [
        'email-verification/confirm' => 'email_verification',
        'initial-password/confirm' => 'initial_password',
        'password-reset/confirm' => 'password_reset',
    ];
    if (isset($confirmPurposes[$pathInfo]) && $method === 'POST') {
        museum_apply_rate_limit('auth_token', 10, 600);
        $data = museum_read_json_body();
        $purpose = $confirmPurposes[$pathInfo];
        $token = (string) ($data['token'] ?? '');
        $password = isset($data['new_password']) ? (string) $data['new_password'] : null;
        try {
            (new BenutzerTokenService(museum_pdo()))->einloesen($token, $purpose, $password);
        } catch (BenutzerTokenException $e) {
            if ($e->getMessage() === 'password_invalid') {
                museum_send_error('validation_error', 400, ['fields' => ['new_password' => 'invalid']]);
            }
            museum_send_error('token_invalid', 400);
        }
        museum_log_event('info', 'auth_token_redeemed', ['purpose' => $purpose]);
        http_response_code(204);
        exit;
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

        $repository = new BenutzerRepository($pdo);
        $hash = $repository->passwortHash((int) $user['id']) ?? '';
        if ($hash === '' || !password_verify($old, $hash)) {
            museum_send_error('old_password_incorrect', 400);
        }

        $newHash = museum_auth_hash_password($next);
        $repository->passwortSetzen((int) $user['id'], $newHash);
        $current = $repository->aktiverNachId((int) $user['id']);
        if (is_array($current)) {
            $_SESSION['auth_version'] = (int) $current['auth_version'];
        }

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
    if (museum_debug_enabled()) {
        $payload['detail'] = $e->getMessage();
    }
    museum_log_event('error', 'internal_server_error', [
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ]);
    museum_send_error('internal_server_error', 500, $payload);
}
