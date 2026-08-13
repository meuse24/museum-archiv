<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/WertRepository.php';

/**
 * Bewertungshistorie eines Exponats (D3). Werte werden nur ergaenzt, nie
 * ueberschrieben - deshalb gibt es hier kein PATCH und kein DELETE.
 */
function museum_exponat_wert_liste(PDO $pdo, int $exponatId): void
{
    $exists = $pdo->prepare('SELECT 1 FROM exponat WHERE id = :id AND deleted_at IS NULL');
    $exists->execute(['id' => $exponatId]);
    if ($exists->fetchColumn() === false) {
        museum_send_error('not_found', 404);
    }
    museum_send_json((new WertRepository($pdo))->historie($exponatId));
}

function museum_exponat_wert_anlegen(PDO $pdo, int $exponatId, int $actorId): void
{
    try {
        $wert = (new WertRepository($pdo))->anlegen($exponatId, $actorId, museum_read_json_body());
    } catch (WertValidierungException $e) {
        museum_send_error('validation_error', 400, ['fields' => ['_schema' => $e->getMessage()]]);
    }
    if ($wert === null) {
        museum_send_error('not_found', 404);
    }
    museum_send_api_location('/exponate/' . $exponatId . '/werte/' . $wert['id']);
    museum_send_json($wert, 201);
}
