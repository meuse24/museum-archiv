<?php
declare(strict_types=1);

require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/storage.php';
require __DIR__ . '/../../src/PausengameHighscore.php';

// Das Pausengame ist oeffentlich und kennt keine Sitzung. Der Endpunkt
// verlangt deshalb weder Login noch CSRF-Token: Es gibt keine fremde
// Berechtigung, die ein Aufruf ausnutzen koennte, und keine personenbezogenen
// Daten. Missbrauch beschraenkt sich auf einen zu hohen Zahlenwert und wird
// durch Rate-Limit und Wertebereich begrenzt.
museum_apply_cors([], ['GET', 'POST', 'OPTIONS']);
museum_apply_rate_limit('pausengame');

$method = museum_allow_methods(['GET', 'POST']);

try {
    $highscore = new PausengameHighscore(museum_project_root(dirname(__DIR__, 3)));

    if ($method === 'GET') {
        museum_send_json_with_etag($highscore->load());
    }

    $data = museum_read_json_body();
    $score = filter_var($data['score'] ?? null, FILTER_VALIDATE_INT);
    if ($score === false || $score === null || $score < 0 || $score > PausengameHighscore::MAX_SCORE) {
        museum_send_error('validation_failed', 422, [
            'fields' => ['score' => 'invalid'],
            'max_score' => PausengameHighscore::MAX_SCORE,
        ]);
    }

    museum_send_json($highscore->submit((int) $score));
} catch (InvalidArgumentException $exception) {
    museum_send_error('validation_failed', 422, ['fields' => ['score' => 'invalid']]);
} catch (Throwable $exception) {
    if (function_exists('museum_log_event')) {
        museum_log_event('error', 'pausengame_highscore_failed', ['message' => $exception->getMessage()]);
    }
    museum_send_error('server_error', 500);
}
