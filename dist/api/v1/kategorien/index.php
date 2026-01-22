<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';

museum_apply_cors([], ['GET', 'POST', 'OPTIONS']);
museum_apply_rate_limit('kategorien');

$method = museum_allow_methods(['GET', 'POST']);
$pathInfo = museum_request_path();
$segments = $pathInfo === '' ? [] : explode('/', $pathInfo);

if ($method === 'POST') {
    museum_require_login();
    museum_csrf_verify();
}

$route = 'collection';
$routeId = null;

if (count($segments) === 1 && ctype_digit($segments[0])) {
    $route = 'item';
    $routeId = (int) $segments[0];
}

try {
    $pdo = museum_pdo();
    $cacheTtl = 3600;

    if ($method === 'POST') {
        if ($route !== 'collection') {
            museum_send_error('not_found', 404);
        }

        $data = museum_read_json_body();

        $fields = [];
        $name = isset($data['name']) ? trim((string) $data['name']) : '';
        if ($name === '') {
            $fields['name'] = 'required';
        }

        $beschreibung = isset($data['beschreibung']) ? trim((string) $data['beschreibung']) : null;
        if ($beschreibung === '') {
            $beschreibung = null;
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        $stmt = $pdo->prepare('INSERT INTO kategorie (name, beschreibung) VALUES (:name, :beschreibung)');
        $stmt->execute(['name' => $name, 'beschreibung' => $beschreibung]);

        $id = (int) $pdo->lastInsertId();
        museum_send_api_location('/kategorien/' . $id);

        museum_log_event('info', 'kategorie_created', ['id' => $id]);

        $stmt = $pdo->prepare('SELECT id, name, beschreibung FROM kategorie WHERE id = :id');
        $stmt->execute(['id' => $id]);
        museum_send_json($stmt->fetch() ?: ['id' => $id], 201);
    }

    if ($route === 'item') {
        $stmt = $pdo->prepare('SELECT id, name, beschreibung FROM kategorie WHERE id = :id');
        $stmt->execute(['id' => $routeId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            museum_send_error('not_found', 404);
        }
        museum_send_json_with_etag($row, 200, $cacheTtl);
    }

    $stmt = $pdo->query('SELECT id, name, beschreibung FROM kategorie ORDER BY name ASC, id ASC');
    museum_send_json_with_etag($stmt->fetchAll(), 200, $cacheTtl);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($method === 'POST' && $e->getCode() === '23000') {
        $message = $e->getMessage();
        if (strpos($message, 'uq_kategorie_name') !== false) {
            museum_log_event('warn', 'db_duplicate', ['error' => 'duplicate_name', 'sqlstate' => $e->getCode()]);
            museum_send_json(['error' => 'duplicate_name'], 409);
        }
        museum_log_event('warn', 'db_duplicate', ['error' => 'duplicate', 'sqlstate' => $e->getCode()]);
        museum_send_json(['error' => 'duplicate'], 409);
    }

    museum_log_event('error', 'db_error', ['sqlstate' => $e->getCode(), 'message' => $e->getMessage()]);
    throw $e;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $payload = [];
    if (getenv('MUSEUM_DEBUG') === '1') {
        $payload['detail'] = $e->getMessage();
    }
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
