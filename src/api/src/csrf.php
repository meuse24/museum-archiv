<?php
declare(strict_types=1);

/**
 * CSRF-Schutz für Museum-API
 *
 * Schützt vor Cross-Site Request Forgery Angriffen durch:
 * - Token-Generation bei Session-Start
 * - Token-Validierung bei State-Changing Requests
 * - Secure-Hash-Vergleich (Timing-Attack-Safe)
 */

function museum_csrf_token(): string
{
    if (!function_exists('museum_auth_start_session')) {
        throw new RuntimeException('museum_auth_start_session() not available');
    }

    museum_auth_start_session();

    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_created'] = time();
    }

    // Token-Rotation nach 24h (Security Best Practice)
    $tokenAge = time() - ($_SESSION['csrf_token_created'] ?? 0);
    if ($tokenAge > 86400) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_created'] = time();
    }

    return $_SESSION['csrf_token'];
}

function museum_csrf_verify(): void
{
    if (!function_exists('museum_auth_start_session')) {
        throw new RuntimeException('museum_auth_start_session() not available');
    }

    museum_auth_start_session();

    // Token aus verschiedenen Quellen akzeptieren (Header bevorzugt)
    $token = '';

    // 1. HTTP Header (bevorzugt für AJAX)
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = trim((string) $_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    // 2. POST-Body (Fallback für Form-Submits)
    if ($token === '' && isset($_POST['csrf_token'])) {
        $token = trim((string) $_POST['csrf_token']);
    }

    $expected = (string) ($_SESSION['csrf_token'] ?? '');

    // Leere Tokens sind ungültig
    if ($token === '' || $expected === '') {
        if (function_exists('museum_log_event')) {
            museum_log_event('warn', 'csrf_missing_token', [
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
        }
        museum_send_error('csrf_token_missing', 403, [
            'detail' => 'CSRF token missing. Include X-CSRF-Token header or csrf_token field.',
        ]);
    }

    // Timing-Attack-Safe Vergleich
    if (!hash_equals($expected, $token)) {
        if (function_exists('museum_log_event')) {
            museum_log_event('warn', 'csrf_invalid_token', [
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
        }
        museum_send_error('csrf_token_invalid', 403, [
            'detail' => 'CSRF token invalid. Token may have expired or is incorrect.',
        ]);
    }
}

/**
 * Prüft ob Request eine State-Changing Operation ist
 */
function museum_csrf_is_mutation_request(): bool
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    return in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
}

/**
 * Automatische CSRF-Prüfung für Mutation-Requests
 * Optional verwendbar, um CSRF-Check zentral zu aktivieren
 */
function museum_csrf_auto_verify(): void
{
    if (museum_csrf_is_mutation_request()) {
        museum_csrf_verify();
    }
}
