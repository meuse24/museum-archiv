<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/storage.php';
require __DIR__ . '/print_v2.php';
require __DIR__ . '/beilagen.php';
require __DIR__ . '/werte.php';
require __DIR__ . '/mutations.php';
require __DIR__ . '/listing_v2.php';
require_once __DIR__ . '/../../src/ExponatCode.php';
require_once __DIR__ . '/../../src/ExponatService.php';
// print_v2.php laedt dieselbe Klasse - ohne _once bricht der zweite Include.
require_once __DIR__ . '/../../src/ExponatAnsichtRepository.php';

museum_apply_cors([], ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']);
museum_apply_rate_limit('exponate');

$method = museum_allow_methods(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);
$pathInfo = museum_request_path();
$segments = $pathInfo === '' ? [] : explode('/', $pathInfo);

$actor = null;
if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    $actor = museum_require_login();
    museum_csrf_verify();
}

$route = 'collection';
// Nur die Besucherroute /code/{code} ist oeffentlich. Alle uebrigen
// Leseabfragen liefern die vollstaendige Zeile mit interner Anmerkung,
// Geberdaten und Versicherungsstatus - die verlangen eine Anmeldung.
$oeffentlicherCode = false;
$routeExponatId = null;
$routeBeilageId = null;
$routePrintId = null;

$projectRoot = museum_project_root(dirname(__DIR__, 3));

if (count($segments) === 1 && $segments[0] === 'print') {
    $route = 'print_list';
} elseif (count($segments) === 1 && $segments[0] === 'export') {
    $route = 'export';
} elseif (count($segments) === 2 && $segments[0] === 'code' && !empty($segments[1])) {
    // Oeffentliche Besucherroute: /code/{code}
    $decodedId = ExponatCode::decode($segments[1]);
    if ($decodedId === null) {
        museum_send_error('not_found', 404, ['message' => 'Invalid code']);
    }
    $route = 'item';
    $oeffentlicherCode = true;
    $routeExponatId = $decodedId;
} elseif (count($segments) === 1 && ctype_digit($segments[0])) {
    $route = 'item';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 2 && ctype_digit($segments[0])) {
    $routeExponatId = (int) $segments[0];
    $route = match ($segments[1]) {
        'duplizieren' => 'duplicate',
        'print' => 'print',
        'ansicht' => 'ansicht',
        'formular' => 'formular',
        'werte' => 'werte',
        'beilagen' => 'beilagen',
        default => 'unknown',
    };
    if ($route === 'print') {
        $routePrintId = $routeExponatId;
    }
} elseif (count($segments) === 3 && ctype_digit($segments[0]) && $segments[1] === 'beilagen') {
    $routeExponatId = (int) $segments[0];
    if ($segments[2] === 'order') {
        $route = 'beilagen_order';
    } elseif (ctype_digit($segments[2])) {
        $route = 'beilage_item';
        $routeBeilageId = (int) $segments[2];
    } else {
        $route = 'unknown';
    }
} elseif (count($segments) === 4 && ctype_digit($segments[0]) && $segments[1] === 'beilagen'
    && ctype_digit($segments[2]) && $segments[3] === 'file') {
    $route = 'beilage_file';
    $routeExponatId = (int) $segments[0];
    $routeBeilageId = (int) $segments[2];
} elseif ($segments !== []) {
    $route = 'unknown';
}

try {
    if ($route === 'unknown') {
        museum_send_error('not_found', 404);
    }
    $pdo = museum_pdo();

    if (str_starts_with($route, 'beilage')) {
        if ($route === 'beilagen' && $method === 'GET') { museum_exponat_beilage_list($pdo, $routeExponatId); }
        if ($route === 'beilagen' && $method === 'POST') { museum_exponat_beilage_upload($pdo, $routeExponatId, (int) $actor['id'], $projectRoot); }
        if ($route === 'beilagen_order' && $method === 'PATCH') { museum_exponat_beilage_reorder($pdo, $routeExponatId); }
        if ($route === 'beilage_item') { museum_exponat_beilage_item($pdo, $routeExponatId, $routeBeilageId, $method); }
        if ($route === 'beilage_file' && $method === 'GET') { museum_exponat_beilage_file($pdo, $routeExponatId, $routeBeilageId, $projectRoot); }
        museum_send_error('method_not_allowed', 405);
    }

    if ($route === 'werte') {
        // Schaetzwerte sind kein Besucherinhalt - anders als die Beilagenliste
        // verlangt schon das Lesen eine Anmeldung.
        if ($method === 'GET') {
            museum_require_login();
            museum_exponat_wert_liste($pdo, $routeExponatId);
        }
        if ($method === 'POST') { museum_exponat_wert_anlegen($pdo, $routeExponatId, (int) $actor['id']); }
        museum_send_error('method_not_allowed', 405);
    }

    if ($route === 'ansicht') {
        if ($method !== 'GET') { museum_send_error('method_not_allowed', 405); }
        museum_require_login();
        $ansicht = (new ExponatAnsichtRepository($pdo))->finden($routeExponatId);
        if ($ansicht === null) { museum_send_error('not_found', 404); }
        museum_send_json($ansicht);
    }

    if ($route === 'formular') {
        if ($method !== 'GET') { museum_send_error('method_not_allowed', 405); }
        museum_require_login();
        $formular = (new ExponatService($pdo))->lesen($routeExponatId);
        if ($formular === null) { museum_send_error('not_found', 404); }
        museum_send_json($formular);
    }

    if ($route === 'print') {
        if ($method !== 'GET') { museum_send_error('method_not_allowed', 405); }
        museum_require_login();
        museum_exponat_print_response_v2($pdo, $routePrintId);
    }

    if ($route === 'print_list') {
        if ($method !== 'GET') { museum_send_error('method_not_allowed', 405); }
        museum_require_login();
        museum_exponat_print_list_response_v2($pdo);
    }

    if ($route === 'export') {
        if ($method !== 'GET') { museum_send_error('method_not_allowed', 405); }
        museum_require_login();
        museum_exponat_export_response_v2($pdo);
    }

    if ($method === 'DELETE') {
        if ($route !== 'item') { museum_send_error('not_found', 404); }
        museum_exponat_delete_v2($pdo, $routeExponatId, (int) $actor['id']);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        if ($route !== 'item') { museum_send_error('not_found', 404); }
        museum_exponat_update_v2($pdo, $routeExponatId, (int) $actor['id']);
    }

    if ($method === 'POST') {
        if ($route === 'duplicate') {
            museum_exponat_duplicate_v2($pdo, $routeExponatId, (int) $actor['id']);
        }
        if ($route !== 'collection') { museum_send_error('not_found', 404); }
        museum_exponat_create_v2($pdo, (int) $actor['id']);
    }

    if ($route === 'duplicate') { museum_send_error('method_not_allowed', 405); }
    if (!$oeffentlicherCode) {
        museum_require_login();
    }
    museum_exponat_list_v2($pdo, $route, $routeExponatId, $oeffentlicherCode);

} catch (ExponatUnvollstaendigException $e) {
    museum_send_error('incomplete_exhibit', 422, ['fields' => $e->felder()]);
} catch (ExponatKonfliktException $e) {
    museum_send_error('version_conflict', 409, ['current' => $e->aktuell()]);
} catch (ExponatValidierungException $e) {
    museum_send_error('validation_error', 400, ['fields' => ['_schema' => $e->getMessage()]]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH'], true) && $e->getCode() === '23000') {
        $payload = ['error' => 'duplicate'];
        if (str_contains($e->getMessage(), 'uq_beilage_titelbild')) {
            $payload = ['error' => 'duplicate_titelbild'];
        } elseif (str_contains($e->getMessage(), 'uq_exponat_objektnummer')) {
            $payload = ['error' => 'duplicate_objektnummer'];
        }
        museum_log_event('warn', 'db_duplicate', [
            'error' => $payload['error'],
            'sqlstate' => $e->getCode(),
        ]);
        museum_send_json($payload, 409);
    }

    museum_log_event('error', 'db_error', [
        'sqlstate' => $e->getCode(),
        'message' => $e->getMessage(),
    ]);
    throw $e;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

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
