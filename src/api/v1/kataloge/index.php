<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/KatalogRepository.php';
require __DIR__ . '/../../src/KatalogVerwaltungService.php';
require __DIR__ . '/../../src/KatalogZusammenfuehrenService.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';

museum_apply_cors([], ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS']);
museum_apply_rate_limit('kataloge');
$method = museum_allow_methods(['GET', 'POST', 'PATCH', 'DELETE']);
$segments = ($path = museum_request_path()) === '' ? [] : explode('/', $path);

try {
    $pdo = museum_pdo();
    $repository = new KatalogRepository($pdo);

    if ($method === 'GET' && count($segments) === 2 && $segments[1] === 'verwaltung') {
        $actor = museum_require_role(['admin']);
        if ($segments[0] === 'detailtypen') {
            museum_send_json($repository->alleDetailtypen());
        }
        $verwaltung = new KatalogVerwaltungService($pdo);
        museum_send_json($verwaltung->auflisten($actor['role'], $segments[0]));
    }

    if ($method !== 'GET') {
        $actor = museum_require_role(['admin']);
        museum_csrf_verify();
        $verwaltung = new KatalogVerwaltungService($pdo);

        if ($method === 'POST'
            && count($segments) === 3
            && ctype_digit($segments[1])
            && $segments[2] === 'zusammenfuehren') {
            $data = museum_read_json_body();
            $targetId = $data['ziel_id'] ?? null;
            if (filter_var($targetId, FILTER_VALIDATE_INT) === false || (int) $targetId < 1) {
                museum_send_error('validation_error', 400, ['fields' => ['ziel_id' => 'required']]);
            }
            $service = new KatalogZusammenfuehrenService($pdo);
            museum_send_json($service->zusammenfuehren(
                $actor['role'],
                $segments[0],
                (int) $segments[1],
                (int) $targetId
            ));
        }

        if ($method === 'POST' && count($segments) === 1) {
            $created = $verwaltung->anlegen($actor['role'], $segments[0], museum_read_json_body());
            museum_send_json($created, 201);
        }
        if (($method === 'PATCH' || $method === 'DELETE')
            && count($segments) === 2
            && ctype_digit($segments[1])) {
            $id = (int) $segments[1];
            if ($method === 'PATCH') {
                $updated = $verwaltung->aktualisieren($actor['role'], $segments[0], $id, museum_read_json_body());
                if ($updated === null) {
                    museum_send_error('not_found', 404);
                }
                museum_send_json($updated);
            }
            if (!$verwaltung->stilllegen($actor['role'], $segments[0], $id)) {
                museum_send_error('not_found', 404);
            }
            http_response_code(204);
            exit;
        }
        museum_send_error('not_found', 404);
    }

    $result = null;

    if (count($segments) === 1) {
        $name = $segments[0];
        if ($name === 'epochen') {
            $result = $repository->epochen();
        } elseif ($name === 'uniformarten') {
            $detailtypId = filter_input(INPUT_GET, 'detailtyp_id', FILTER_VALIDATE_INT);
            if (!is_int($detailtypId) || $detailtypId < 1) {
                museum_send_error('validation_error', 400, ['fields' => ['detailtyp_id' => 'required']]);
            }
            $result = $repository->uniformarten($detailtypId);
        } else {
            $result = $repository->flach($name);
        }
    } elseif (count($segments) === 3 && ctype_digit($segments[1])) {
        $parentId = (int) $segments[1];
        if ($segments[0] === 'zuordnungen' && $segments[2] === 'detailtypen') {
            $result = $repository->detailtypen($parentId);
        } elseif ($segments[0] === 'standorte' && $segments[2] === 'raeume') {
            $result = $repository->raeume($parentId);
        } elseif ($segments[0] === 'raeume' && $segments[2] === 'ablagen') {
            $result = $repository->ablagen($parentId);
        } elseif ($segments[0] === 'verwendungsgruppen' && $segments[2] === 'dienstgrade') {
            $result = $repository->dienstgrade($parentId);
        }
    }

    if ($result === null) {
        museum_send_error('not_found', 404);
    }
    // Kein max-age: Katalogwerte sind jederzeit vom Museum aenderbar und
    // muessen sofort in Erfassung, Filtern und Berichten ankommen (Kap. 17.2).
    museum_send_json_with_etag($result);
} catch (UnbekannterKatalogException) {
    museum_send_error('not_found', 404);
} catch (KatalogBerechtigungException) {
    museum_send_error('forbidden', 403);
} catch (KatalogDuplikatException) {
    museum_send_error('catalog_duplicate', 409);
} catch (KatalogValidierungException $e) {
    museum_send_error('validation_error', 400, ['fields' => ['_schema' => $e->getMessage()]]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        museum_send_error('catalog_conflict', 409);
    }
    // Kein throw: Ein throw im catch-Block wird vom nachfolgenden
    // catch (Throwable) NICHT mehr gefangen. Jeder andere Datenbankfehler
    // (Deadlock, verlorene Verbindung) haette den Endpunkt ungefangen
    // verlassen - statt der JSON-Fehlerhuelle antwortet dann PHP selbst und
    // gibt bei eingeschaltetem display_errors SQL und Dateipfade preis.
    museum_log_event('error', 'db_error', ['sqlstate' => $e->getCode(), 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, museum_debug_enabled() ? ['detail' => $e->getMessage()] : []);
} catch (Throwable $e) {
    $payload = museum_debug_enabled() ? ['detail' => $e->getMessage()] : [];
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
