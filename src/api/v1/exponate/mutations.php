<?php
declare(strict_types=1);

function museum_exponat_create_v2(PDO $pdo, int $benutzerId): never
{
    $row = (new ExponatService($pdo))->anlegen($benutzerId, museum_read_json_body());
    $id = (int) $row['id'];
    museum_send_api_location('/exponate/' . $id);
    museum_log_event('info', 'exponat_created', [
        'id' => $id,
        'detailtyp_id' => (int) $row['detailtyp_id'],
    ]);
    museum_send_json($row, 201);
}

function museum_exponat_update_v2(PDO $pdo, int $exponatId, int $benutzerId): never
{
    $row = (new ExponatService($pdo))->aktualisieren($benutzerId, $exponatId, museum_read_json_body());
    if ($row === null) {
        museum_send_error('not_found', 404);
    }
    museum_log_event('info', 'exponat_updated', [
        'id' => $exponatId,
        'detailtyp_id' => (int) $row['detailtyp_id'],
    ]);
    museum_send_json($row);
}

function museum_exponat_duplicate_v2(PDO $pdo, int $exponatId, int $benutzerId): never
{
    $row = (new ExponatService($pdo))->duplizieren($benutzerId, $exponatId);
    if ($row === null) {
        museum_send_error('not_found', 404);
    }
    $id = (int) $row['id'];
    museum_send_api_location('/exponate/' . $id);
    museum_log_event('info', 'exponat_duplicated', ['id' => $id, 'source_id' => $exponatId]);
    museum_send_json($row, 201);
}

function museum_exponat_delete_v2(PDO $pdo, int $exponatId, int $benutzerId): never
{
    $ifMatch = trim((string) ($_SERVER['HTTP_IF_MATCH'] ?? ''), " \t\n\r\0\x0B\"");
    if (filter_var($ifMatch, FILTER_VALIDATE_INT) === false || (int) $ifMatch < 1) {
        throw new ExponatValidierungException('If-Match muss die aktuelle version enthalten');
    }
    if (!(new ExponatService($pdo))->loeschen($benutzerId, $exponatId, (int) $ifMatch)) {
        museum_send_error('not_found', 404);
    }
    museum_log_event('info', 'exponat_deleted', ['id' => $exponatId]);
    http_response_code(204);
    exit;
}

