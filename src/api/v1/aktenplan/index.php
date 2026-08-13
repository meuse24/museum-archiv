<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';

museum_apply_cors([], ['GET', 'POST', 'OPTIONS']);
museum_apply_rate_limit('aktenplan');

$method = museum_allow_methods(['GET', 'POST']);
$pathInfo = museum_request_path();
$segments = $pathInfo === '' ? [] : explode('/', $pathInfo);

if ($method === 'POST') {
    museum_require_login();
    museum_csrf_verify();
}

$route = 'collection';
$routeAktenzahl = null;

if (count($segments) === 1 && ctype_digit($segments[0])) {
    $route = 'item';
    $routeAktenzahl = (int) $segments[0];
}

try {
    $pdo = museum_pdo();
    // Der Aktenplan wird nacherfasst und ist damit ebenfalls veraenderlich:
    // ETag-Revalidierung statt fester Haltbarkeit.
    $cacheTtl = 0;

    if ($method === 'POST') {
        if ($route !== 'collection') {
            museum_send_error('not_found', 404);
        }

        $data = museum_read_json_body();

        $fields = [];
        $aktenzahl = $data['aktenzahl'] ?? null;
        if ($aktenzahl === null || filter_var($aktenzahl, FILTER_VALIDATE_INT) === false) {
            $fields['aktenzahl'] = 'required';
            $aktenzahl = null;
        } else {
            $aktenzahl = (int) $aktenzahl;
        }

        $titel = isset($data['titel']) ? trim((string) $data['titel']) : '';
        if ($titel === '') {
            $fields['titel'] = 'required';
        }

        $bemerkung = isset($data['bemerkung']) ? trim((string) $data['bemerkung']) : null;
        if ($bemerkung === '') {
            $bemerkung = null;
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        $stmt = $pdo->prepare('INSERT INTO aktenplan (aktenzahl, titel, bemerkung) VALUES (:aktenzahl, :titel, :bemerkung)');
        $stmt->execute(['aktenzahl' => $aktenzahl, 'titel' => $titel, 'bemerkung' => $bemerkung]);

        museum_send_api_location('/aktenplan/' . $aktenzahl);

        museum_log_event('info', 'aktenplan_created', ['aktenzahl' => $aktenzahl]);

        $stmt = $pdo->prepare('SELECT aktenzahl, titel, bemerkung FROM aktenplan WHERE aktenzahl = :aktenzahl');
        $stmt->execute(['aktenzahl' => $aktenzahl]);
        museum_send_json($stmt->fetch() ?: ['aktenzahl' => $aktenzahl], 201);
    }

    if ($route === 'item') {
        $stmt = $pdo->prepare('SELECT aktenzahl, titel, bemerkung FROM aktenplan WHERE aktenzahl = :aktenzahl');
        $stmt->execute(['aktenzahl' => $routeAktenzahl]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            museum_send_error('not_found', 404);
        }
        museum_send_json_with_etag($row, 200, $cacheTtl);
    }

    $stmt = $pdo->query('SELECT aktenzahl, titel, bemerkung FROM aktenplan ORDER BY aktenzahl ASC');
    museum_send_json_with_etag($stmt->fetchAll(), 200, $cacheTtl);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($method === 'POST' && $e->getCode() === '23000') {
        museum_log_event('warn', 'db_duplicate', ['error' => 'duplicate_aktenzahl', 'sqlstate' => $e->getCode()]);
        museum_send_json(['error' => 'duplicate_aktenzahl'], 409);
    }

    museum_log_event('error', 'db_error', ['sqlstate' => $e->getCode(), 'message' => $e->getMessage()]);
    throw $e;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $payload = [];
    if (museum_debug_enabled()) {
        $payload['detail'] = $e->getMessage();
    }
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
