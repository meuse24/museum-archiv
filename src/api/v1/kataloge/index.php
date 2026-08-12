<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/KatalogRepository.php';

museum_apply_cors([], ['GET', 'OPTIONS']);
museum_apply_rate_limit('kataloge');
$method = museum_allow_methods(['GET']);
$segments = ($path = museum_request_path()) === '' ? [] : explode('/', $path);

try {
    $repository = new KatalogRepository(museum_pdo());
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
    museum_send_json_with_etag($result, 200, 86400);
} catch (UnbekannterKatalogException) {
    museum_send_error('not_found', 404);
} catch (Throwable $e) {
    $payload = museum_debug_enabled() ? ['detail' => $e->getMessage()] : [];
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
