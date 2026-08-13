<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/WertRepository.php';
require __DIR__ . '/../../src/PruefRepository.php';

museum_apply_cors([], ['GET', 'OPTIONS']);
museum_apply_rate_limit('berichte');
museum_allow_methods(['GET']);
$segments = ($path = museum_request_path()) === '' ? [] : explode('/', $path);

try {
    // Kein Vergleich mit einem festen Datenbanknamen: Beim Provider heisst
    // die Datenbank anders als lokal, und eine Namenspruefung haette die
    // Berichte dort stumm mit 404 abgewiesen. Welche Datenbank die Anwendung
    // spricht, entscheidet die Konfiguration - nicht dieser Endpunkt.
    $pdo = museum_pdo();
    museum_require_login($pdo);

    if ($segments === ['versicherung']) {
        // false = vorhanden, aber keine Zahl. Frueher fiel dieser Fall durch
        // und der Report lieferte still die Gesamtsumme - der Leser haette sie
        // fuer die Summe eines Standorts gehalten.
        $standortId = filter_input(INPUT_GET, 'standort_id', FILTER_VALIDATE_INT);
        if ($standortId === false || (is_int($standortId) && $standortId < 1)) {
            museum_send_error('validation_error', 400, ['fields' => ['standort_id' => 'invalid']]);
        }
        $report = (new WertRepository($pdo))->versicherungsreport([
            'nur_versichert' => ($_GET['nur_versichert'] ?? null) === '1',
            'standort_id' => is_int($standortId) ? $standortId : null,
        ]);
        museum_send_json($report);
    }

    if ($segments === ['unvollstaendig']) {
        museum_send_json((new PruefRepository($pdo))->unvollstaendig());
    }

    if ($segments === ['konsistenz']) {
        museum_send_json((new PruefRepository($pdo))->konsistenz());
    }

    museum_send_error('not_found', 404);
} catch (Throwable $e) {
    $payload = museum_debug_enabled() ? ['detail' => $e->getMessage()] : [];
    museum_log_event('error', 'internal_server_error', ['exception' => $e::class, 'message' => $e->getMessage()]);
    museum_send_error('internal_server_error', 500, $payload);
}
