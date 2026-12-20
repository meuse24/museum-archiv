<?php
declare(strict_types=1);

require __DIR__ . '/../../src/pdo.php';
require __DIR__ . '/../../src/http.php';
require __DIR__ . '/../../src/log.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/csrf.php';
require __DIR__ . '/../../src/backup.php';
require __DIR__ . '/../../src/storage.php';
require __DIR__ . '/../../src/Speicherstatus.php';
require __DIR__ . '/../../src/bildkompression.php';
require __DIR__ . '/../../src/BeilagenPruefer.php';
require __DIR__ . '/../../src/PruefRepository.php';

museum_apply_cors([], ['GET', 'POST', 'OPTIONS']);
museum_apply_rate_limit('admin');

$method = museum_allow_methods(['GET', 'POST']);
$pathInfo = museum_request_path();

// Schreibende Aktionen ausschließlich per POST mit CSRF-Prüfung.
$schreibend = in_array($pathInfo, ['wartung-ausfuehren', 'systeminitialisierung-ausfuehren'], true);
if (($method === 'POST') !== $schreibend) {
    museum_send_error('method_not_allowed', 405);
}

/**
 * Zeitbudget fuer einen Pruef- oder Aufraeumlauf, in Sekunden.
 *
 * Der Lauf soll sich selbst beenden und Bericht erstatten, statt mitten in
 * einer Dateioperation vom Server abgeschnitten zu werden. Gegen einen
 * Fernspeicher gilt das auch fuer die blosse Anzeige: Jedes Verzeichnis kostet
 * dort eine eigene Anfrage, und schon das Oeffnen des Wartungspanels kann
 * sonst in die Laufzeitgrenze laufen.
 *
 * Gibt null zurueck, wenn die Laufzeitgrenze so knapp ist, dass kein
 * brauchbarer Abstand bleibt - dann ist ein Lauf ueber das Web nicht sinnvoll
 * und der Aufrufer sagt das lieber, als ins offene Messer zu laufen.
 */
function museum_wartung_budget(): ?int
{
    $grenze = (int) ini_get('max_execution_time');
    if ($grenze <= 0) {
        return 60;
    }
    if ($grenze < 20) {
        return null;
    }
    return min(60, $grenze - 10);
}

try {
    $actor = museum_require_role(['admin']);

    if ($pathInfo === 'logs') {
        // Keine Anfrageparameter beeinflussen Pfad, Umfang oder Filterung.
        // Auch ein erfolgreicher Aufruf wird nicht selbst protokolliert.
        header('Cache-Control: no-store');
        museum_send_json([
            'logging' => museum_log_status(),
            'events' => museum_log_recent_events(100, 256 * 1024),
        ]);
    }

    $pdo = museum_pdo();
    // Nicht von Hand ausrechnen: im Repository liegt der Code unter src/, im
    // Deployment eine Ebene hoeher direkt im Webverzeichnis. Wer die Ebenen
    // abzaehlt, trifft nur eines von beiden.
    $projectRoot = museum_project_root(dirname(__DIR__, 3));

    if (in_array($pathInfo, ['systemprofil', 'systeminitialisierung', 'systeminitialisierung-ausfuehren'], true)) {
        require_once __DIR__ . '/../../src/Systeminitialisierung.php';
        header('Cache-Control: no-store');
        $init = new Systeminitialisierung($pdo, $projectRoot, (int) $actor['id']);
        $profil = $init->status();
        if ($pathInfo === 'systemprofil') {
            museum_send_json($profil);
        }
        if (!$profil['aktiv']) {
            unset($_SESSION['initialisierung']);
            if ($schreibend) { museum_send_error('initialisierung_deaktiviert', 403); }
            museum_send_json($profil);
        }
        if (!$schreibend) {
            $info = $init->vorschau();
            $token = bin2hex(random_bytes(24));
            $_SESSION['initialisierung'] = [
                'profil' => $profil, 'token' => $token, 'stand' => $info['stand'], 'admin' => $actor['id'], 'bis' => time() + 300,
            ];
            unset($info['stand']);
            museum_send_json($profil + ['token' => $token, 'bestand' => $info, 'sicherungen' => $init->sicherungen()]);
        }
        museum_csrf_verify();
        $body = museum_read_json_body();
        $vorschau = $_SESSION['initialisierung'] ?? null;
        if (($body['bestaetigung'] ?? null) !== 'RESET' || !is_string($body['modus'] ?? null)) {
            museum_send_error('bestaetigung_fehlt', 400);
        }
        if (!$vorschau || ($vorschau['profil'] ?? null) !== $profil || $vorschau['admin'] !== $actor['id'] || $vorschau['bis'] < time()
            || !is_string($body['token'] ?? null) || !hash_equals($vorschau['token'], $body['token'])) {
            museum_send_error('vorschau_abgelaufen', 409);
        }
        unset($_SESSION['initialisierung']);
        try {
            $ergebnis = $init->ausfuehren($body['modus'], $vorschau['stand'], $body['daten'] ?? null);
        } catch (DomainException $e) {
            museum_send_error('initialisierung_abgelehnt', 422, ['hinweis' => $e->getMessage()]);
        }
        museum_log_event('info', 'system_initialisiert', ['actor_id' => $actor['id'], 'modus' => $body['modus']]);
        museum_send_json($ergebnis);
    }

    if ($pathInfo === 'webdav-health') {
        $imageProcessing = museum_bild_umgebung();
        $phpLimits = museum_php_runtime_limits();
        if (museum_storage_profile($projectRoot) !== 'remote') {
            museum_send_json([
                'ok' => $imageProcessing['ready'],
                'mode' => 'local',
                'image_processing' => $imageProcessing,
                'php_limits' => $phpLimits,
            ], $imageProcessing['ready'] ? 200 : 503);
        }

        $storage = museum_storage($projectRoot);
        if ($storage instanceof WebDavStorage) {
            $result = $storage->healthCheck();
            $result['mode'] = 'remote';
            $result['image_processing'] = $imageProcessing;
            $result['php_limits'] = $phpLimits;
            $result['ok'] = (bool) $result['ok'] && $imageProcessing['ready'];
            museum_send_json($result, $result['ok'] ? 200 : 503);
        }

        museum_send_error('webdav_unavailable', 500);
    }

    if ($pathInfo === 'speicher') {
        $mode = museum_storage_profile($projectRoot);
        museum_send_json(museum_speicherstatus($pdo, museum_storage($projectRoot), $mode, $projectRoot));
    }

    if ($pathInfo === 'full-backup') {
        // Vollsicherung: Datenbank + Beilagen als ZIP
        $uploadsPath = $projectRoot . '/uploads';

        museum_log_event('info', 'full_backup_started', [
            'actor_id' => $actor['id'],
            'role' => $actor['role'],
        ]);

        $includeUploads = museum_storage_profile($projectRoot) !== 'remote';
        $backup = museum_backup_create_full($pdo, $uploadsPath, $includeUploads);

        museum_log_event('info', 'full_backup_completed', [
            'actor_id' => $actor['id'],
            'role' => $actor['role'],
            'size' => $backup['size'],
            'files' => $backup['files'],
            'beilagen_erwartet' => $backup['beilagen_erwartet'],
            'beilagen_fehlend' => count($backup['beilagen_fehlend']),
        ]);

        $timestamp = date('Ymd_His');
        $filename = 'museum_full_backup_' . $timestamp . '.zip';

        museum_backup_stream_and_cleanup($backup['path'], $filename);
        exit;
    }

    if ($pathInfo === 'wartung') {
        // Dieselben Befunde wie der Aufraeumlauf, aber ohne Dateioperationen.
        // Was hier steht, ist ein Bericht - ausgefuehrt wird erst ueber
        // wartung-ausfuehren.
        $pruefer = new PruefRepository($pdo);
        $konsistenz = $pruefer->konsistenz();
        $unvollstaendig = $pruefer->unvollstaendig();

        $beilagen = ['befunde' => 0, 'nach_typ' => (object) [], 'items' => [], 'abgebrochen' => false];
        try {
            $budget = museum_wartung_budget();
            if ($budget === null) {
                throw new RuntimeException('max_execution_time zu knapp fuer eine Pruefung ueber das Web');
            }
            $beilagenPruefer = new BeilagenPruefer($pdo, museum_storage($projectRoot), $projectRoot);
            $befunde = $beilagenPruefer->pruefen(false, null, $budget);
            $nachTyp = [];
            foreach ($befunde as $befund) {
                $typ = (string) $befund['typ'];
                $nachTyp[$typ] = ($nachTyp[$typ] ?? 0) + 1;
            }
            $beilagen = [
                'befunde' => count($befunde),
                'nach_typ' => (object) $nachTyp,
                'items' => $befunde,
                'pruefung' => $beilagenPruefer->statistik(),
                // Auch die Anzeige kann unvollstaendig sein. Wer das
                // verschweigt, laesst "keine Befunde" und "nicht zu Ende
                // geprueft" gleich aussehen.
                'abgebrochen' => $beilagenPruefer->warAbgebrochen(),
            ];
        } catch (Throwable $e) {
            // Ein nicht erreichbarer Fernspeicher darf die uebrigen Zahlen
            // nicht verschlucken - er wird als Befund gemeldet.
            $beilagen = ['fehler' => $e->getMessage()];
        }

        museum_send_json([
            'geprueft_am' => date('c'),
            'konsistenz' => [
                'befunde' => $konsistenz['totalItems'],
                'items' => $konsistenz['items'],
                'abgeschnitten' => $konsistenz['abgeschnitten'],
            ],
            'unvollstaendig' => [
                'datensaetze' => $unvollstaendig['totalItems'],
                'abgeschnitten' => $unvollstaendig['abgeschnitten'],
            ],
            'beilagen' => $beilagen,
        ]);
    }

    if ($pathInfo === 'wartung-ausfuehren') {
        museum_csrf_verify();
        // Der Endpunkt bestand bereits ohne Request-Body. Das optionale
        // Quarantaene-Token darf alte Clients und curl-Abnahmen nicht
        // ausschliessen; ein vorhandener, aber ungueltiger Body bleibt 400.
        $wartungsDaten = museum_read_json_body(true);
        $quarantaeneToken = is_string($wartungsDaten['quarantaene_token'] ?? null)
            ? $wartungsDaten['quarantaene_token']
            : null;

        // Dieselbe Pruefung wie die Anzeige, nur mit Dateioperationen. Bis
        // hier war der Wartungslauf ein Kommandozeilenwerkzeug - ohne Cronjob
        // und ohne SSH gaebe es beim Provider sonst niemanden, der geloeschte
        // Beilagen jemals aus dem Speicher entfernt.
        //
        // Das Zeitbudget bleibt unter der Laufzeitgrenze des Servers, damit
        // der Lauf sich selbst beendet und Bericht erstattet, statt mitten in
        // einer Dateioperation abgeschnitten zu werden. Was er nicht schafft,
        // holt der naechste Aufruf.
        $budget = museum_wartung_budget();
        if ($budget === null) {
            museum_send_error('runtime_too_short', 503, ['max_execution_time' => (int) ini_get('max_execution_time')]);
        }

        $pruefer = new BeilagenPruefer($pdo, museum_storage($projectRoot), $projectRoot);
        try {
            $befunde = $pruefer->pruefen(true, null, $budget, false, $quarantaeneToken);
        } catch (Throwable $e) {
            if ($e->getMessage() === 'wartung_already_running') {
                museum_send_error('maintenance_in_progress', 409);
            }
            // Ein Ausfall des Fernspeichers ist kein Programmfehler. Was bis
            // dahin ausgefuehrt wurde, steht im Journal und bleibt gueltig.
            museum_log_event('error', 'wartung_abgebrochen', [
                'actor_id' => $actor['id'],
                'message' => $e->getMessage(),
            ]);
            museum_send_error('storage_unavailable', 503, museum_debug_enabled() ? ['detail' => $e->getMessage()] : []);
        }

        $nachTyp = [];
        foreach ($befunde as $befund) {
            $typ = (string) $befund['typ'];
            $nachTyp[$typ] = ($nachTyp[$typ] ?? 0) + 1;
        }

        museum_log_event('info', 'wartung_ausgefuehrt', [
            'actor_id' => $actor['id'],
            'role' => $actor['role'],
            'befunde' => count($befunde),
            'nach_typ' => $nachTyp,
            'abgebrochen' => $pruefer->warAbgebrochen(),
            'pruefung' => $pruefer->statistik(),
        ]);

        museum_send_json([
            'ausgefuehrt_am' => date('c'),
            'befunde' => count($befunde),
            // Als Objekt, nicht als Array: json_encode macht aus einem leeren
            // PHP-Array `[]`, und genau das ist der haeufigste Fall - ein Lauf
            // ohne Befunde. Die Oberflaeche erwartet dort eine Zuordnung und
            // wiese die Antwort sonst als schemawidrig zurueck.
            'nach_typ' => (object) $nachTyp,
            'items' => $befunde,
            'abgebrochen' => $pruefer->warAbgebrochen(),
            'pruefung' => $pruefer->statistik(),
        ]);
    }

    if ($pathInfo !== 'db-export') {
        museum_send_error('not_found', 404);
    }

    // Nur die Datenbank, ohne Beilagen. Erzeugt wird derselbe gepruefte Dump
    // wie fuer die Vollsicherung: die frueher hier stehende zweite Fassung
    // kannte keine Views, schrieb aber INSERTs fuer sie - der Export liess
    // sich nicht einspielen.
    $sql = museum_backup_generate_sql($pdo);
    $pruefung = museum_backup_verify_sql($pdo, $sql);
    if (!$pruefung['vollstaendig']) {
        throw new MuseumBackupUnvollstaendigException($pruefung['fehlend']);
    }

    museum_log_event('info', 'db_export', [
        'actor_id' => $actor['id'],
        'role' => $actor['role'],
        'tabellen' => $pruefung['tabellen'],
        'views' => $pruefung['views'],
    ]);

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="museum_export_' . date('Ymd_His') . '.sql"');
    header('Content-Length: ' . strlen($sql));
    echo $sql;
    exit;
} catch (MuseumBackupUnvollstaendigException $e) {
    // Eigener Zweig vor dem allgemeinen Fang: Als internal_server_error waere
    // nicht mehr erkennbar, was fehlt - und die Oberflaeche koennte es dem
    // Benutzer nicht sagen.
    museum_log_event('error', 'backup_incomplete', ['fehlend' => $e->fehlend]);
    museum_send_error('backup_incomplete', 500, ['fehlend' => $e->fehlend]);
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
