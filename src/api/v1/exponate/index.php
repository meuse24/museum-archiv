<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/storage.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/print.php';
require __DIR__ . '/print_list.php';
require __DIR__ . '/media.php';
require __DIR__ . '/beilagen.php';
require __DIR__ . '/mutations.php';
require __DIR__ . '/listing.php';
require __DIR__ . '/listing_v2.php';
require __DIR__ . '/../../src/ExponatCode.php';
require __DIR__ . '/../../src/ExponatService.php';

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
$routeExponatId = null;
$routeMediaId = null;
$routeBeilageId = null;
$routePrintId = null;
$routePrintList = false;

$projectRoot = dirname(__DIR__, 3);
if (basename($projectRoot) === 'src') {
    // Development: API runs from src/, uploads live in repo root.
    $projectRoot = dirname($projectRoot);
}

if (count($segments) === 1 && $segments[0] === 'print') {
    $route = 'print_list';
    $routePrintList = true;
} elseif (count($segments) === 2 && $segments[0] === 'code' && !empty($segments[1])) {
    // Public code route: /code/{code}
    $decodedId = ExponatCode::decode($segments[1]);
    if ($decodedId !== null) {
        $route = 'item';
        $routeExponatId = $decodedId;
    } else {
        museum_send_error('not_found', 404, ['message' => 'Invalid code']);
    }
} elseif (count($segments) === 1 && ctype_digit($segments[0])) {
    $route = 'item';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 2 && ctype_digit($segments[0]) && $segments[1] === 'duplizieren') {
    $route = 'duplicate';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 2 && ctype_digit($segments[0]) && $segments[1] === 'print') {
    $route = 'print';
    $routePrintId = (int) $segments[0];
} elseif (count($segments) === 2 && ctype_digit($segments[0]) && $segments[1] === 'media') {
    $route = 'media';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 3 && ctype_digit($segments[0]) && $segments[1] === 'media' && $segments[2] === 'order') {
    $route = 'media_order';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 3 && ctype_digit($segments[0]) && $segments[1] === 'media' && ctype_digit($segments[2])) {
    $route = 'media_item';
    $routeExponatId = (int) $segments[0];
    $routeMediaId = (int) $segments[2];
} elseif (count($segments) === 4 && ctype_digit($segments[0]) && $segments[1] === 'media' && ctype_digit($segments[2]) && $segments[3] === 'file') {
    $route = 'media_file';
    $routeExponatId = (int) $segments[0];
    $routeMediaId = (int) $segments[2];
} elseif (count($segments) === 2 && ctype_digit($segments[0]) && $segments[1] === 'beilagen') {
    $route = 'beilagen';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 3 && ctype_digit($segments[0]) && $segments[1] === 'beilagen' && $segments[2] === 'order') {
    $route = 'beilagen_order';
    $routeExponatId = (int) $segments[0];
} elseif (count($segments) === 3 && ctype_digit($segments[0]) && $segments[1] === 'beilagen' && ctype_digit($segments[2])) {
    $route = 'beilage_item';
    $routeExponatId = (int) $segments[0];
    $routeBeilageId = (int) $segments[2];
} elseif (count($segments) === 4 && ctype_digit($segments[0]) && $segments[1] === 'beilagen' && ctype_digit($segments[2]) && $segments[3] === 'file') {
    $route = 'beilage_file';
    $routeExponatId = (int) $segments[0];
    $routeBeilageId = (int) $segments[2];
}

try {
    $pdo = museum_pdo();
    $isV2 = museum_database_config()['name'] === 'museum_v2';

    if (str_starts_with($route, 'beilage')) {
        if (!$isV2) { museum_send_error('not_found', 404); }
        if ($route === 'beilagen' && $method === 'GET') { museum_exponat_beilage_list($pdo, $routeExponatId); }
        if ($route === 'beilagen' && $method === 'POST') { museum_exponat_beilage_upload($pdo, $routeExponatId, (int) $actor['id'], $projectRoot); }
        if ($route === 'beilagen_order' && $method === 'PATCH') { museum_exponat_beilage_reorder($pdo, $routeExponatId); }
        if ($route === 'beilage_item') { museum_exponat_beilage_item($pdo, $routeExponatId, $routeBeilageId, $method); }
        if ($route === 'beilage_file' && $method === 'GET') { museum_exponat_beilage_file($pdo, $routeExponatId, $routeBeilageId, $projectRoot); }
        museum_send_error('method_not_allowed', 405);
    }

    if ($route === 'print') {
        if ($method !== 'GET') {
            museum_send_error('method_not_allowed', 405);
        }

        museum_require_login();
        museum_exponat_print_response($pdo, $routePrintId);
        exit;
    }

    if ($route === 'print_list') {
        if ($method !== 'GET') {
            museum_send_error('method_not_allowed', 405);
        }

        museum_require_login();
        museum_exponat_print_list_response($pdo);
        exit;
    }

    if ($route === 'media') {
        if ($method === 'GET') {
            museum_exponat_media_list($pdo, $routeExponatId);
        }

        if ($method === 'POST') {
            museum_exponat_media_upload($pdo, $routeExponatId, $projectRoot);
        }

        museum_send_error('method_not_allowed', 405);
    }

    if ($route === 'media_file') {
        if ($method !== 'GET') {
            museum_send_error('method_not_allowed', 405);
        }
        museum_exponat_media_file($pdo, $routeExponatId, $routeMediaId, $projectRoot);
    }

    if ($route === 'media_order') {
        if ($method !== 'PATCH') {
            museum_send_error('method_not_allowed', 405);
        }

        museum_exponat_media_reorder($pdo, $routeExponatId);
    }

    if ($route === 'media_item') {
        museum_exponat_media_item($pdo, $routeExponatId, $routeMediaId, $projectRoot, $method);
    }

    if ($method === 'DELETE') {
        if ($route !== 'item') {
            museum_send_error('not_found', 404);
        }
        if ($isV2) {
            museum_exponat_delete_v2($pdo, $routeExponatId, (int) $actor['id']);
        }
        museum_exponat_delete($pdo, $routeExponatId, $projectRoot);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        if ($route !== 'item') {
            museum_send_error('not_found', 404);
        }
        if ($isV2) {
            museum_exponat_update_v2($pdo, $routeExponatId, (int) $actor['id']);
        }
        museum_exponat_update($pdo, $routeExponatId, $method);
    }

    if ($method === 'POST') {
        if ($route === 'duplicate') {
            if (!$isV2) {
                museum_send_error('not_found', 404);
            }
            museum_exponat_duplicate_v2($pdo, $routeExponatId, (int) $actor['id']);
        }
        if ($route !== 'collection') {
            museum_send_error('not_found', 404);
        }
        if ($isV2) {
            museum_exponat_create_v2($pdo, (int) $actor['id']);
        }
        museum_exponat_create($pdo);
    }

    if ($isV2) {
        museum_exponat_list_v2($pdo, $route, $routeExponatId);
    }
    museum_exponat_list($pdo, $route, $routeExponatId);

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
        $message = $e->getMessage();
        if (strpos($message, 'uq_exponat_inventarnummer') !== false) {
            $payload = ['error' => 'duplicate_inventarnummer'];
        } elseif (strpos($message, 'uq_media_titelbild') !== false) {
            $payload = ['error' => 'duplicate_titelbild'];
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
