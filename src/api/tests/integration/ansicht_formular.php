<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatService.php';
require_once __DIR__ . '/../../src/ExponatAnsichtRepository.php';

function assertD7(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertD7($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$userId = null;
$exponatId = null;
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    $pdo->prepare("INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'D7-Test', 'erfasser')")
        ->execute(['name' => 'd7_' . strtolower($suffix), 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $service = new ExponatService($pdo);
    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_buch'")->fetchColumn();
    $sachzuordnungId = (int) $pdo->query('SELECT id FROM katalog_sachzuordnung ORDER BY id LIMIT 1')->fetchColumn();
    $epocheId = (int) $pdo->query('SELECT id FROM katalog_epoche WHERE parent_id IS NULL ORDER BY id LIMIT 1')->fetchColumn();
    $standort = $pdo->query(
        'SELECT s.id AS standort_id, r.id AS raum_id FROM katalog_standort s '
        . 'JOIN katalog_raum r ON r.standort_id = s.id ORDER BY s.id, r.id LIMIT 1'
    )->fetch();

    $created = $service->anlegen($userId, [
        'detailtyp_id' => $detailtypId,
        'bezeichnung' => 'D7 Rundlauf ' . $suffix,
        'standort_id' => (int) $standort['standort_id'],
        'raum_id' => (int) $standort['raum_id'],
        'herkunft_name' => 'Nachlass Muster',
        'herkunft_jahr' => 1997,
        'herkunft_akte' => 'AZ 12/1997',
        'ist_versichert' => true,
        'epoche_ids' => [$epocheId],
        'detail' => [
            'werktitel' => 'Ursprungstitel',
            'autor' => 'Erstautor',
            'erscheinungsjahr' => 1950,
            'ist_gebunden' => true,
            'sachzuordnung_id' => $sachzuordnungId,
        ],
        'wert' => ['betrag_eur' => 42.50, 'bewertungsjahr' => 2024],
    ]);
    $exponatId = (int) $created['id'];

    // --- Ansicht: aufgeloest, keine Fremdschluessel ----------------------
    $ansicht = (new ExponatAnsichtRepository($pdo))->finden($exponatId);
    assertD7(is_array($ansicht), 'View model returned nothing');
    assertD7($ansicht['bezeichnung'] === 'D7 Rundlauf ' . $suffix, 'View model lost the label');
    assertD7(is_string($ansicht['standort']) && $ansicht['standort'] !== '', 'View model did not resolve the location');
    assertD7($ansicht['ist_versichert'] === true, 'View model lost the insurance flag');
    assertD7($ansicht['erfasst_von'] === 'D7-Test', 'View model lost the creating user');
    assertD7($ansicht['herkunft_name'] === 'Nachlass Muster', 'View model lost the previous owner');
    assertD7((int) $ansicht['herkunft_jahr'] === 1997, 'View model lost the origin year');
    assertD7($ansicht['herkunft_akte'] === 'AZ 12/1997', 'View model lost the origin file reference');
    assertD7(array_key_exists('standort_id', $ansicht) === false, 'View model leaks raw foreign keys');

    // --- Formular: genau die Form, die aktualisieren() erwartet ----------
    $formular = $service->lesen($exponatId);
    assertD7(is_array($formular), 'Form model returned nothing');
    foreach ([
        'detail', 'epoche_ids', 'zustandsanmerkung_ids', 'verwendungsgruppe_ids',
        'ausruestungsart_ids', 'darstellung_ids', 'dienstgrad_ids', 'wert', 'version',
    ] as $feld) {
        assertD7(array_key_exists($feld, $formular), 'Form model is missing the field ' . $feld);
    }
    assertD7($formular['detail']['werktitel'] === 'Ursprungstitel', 'Form model lost a detail field');
    assertD7($formular['epoche_ids'] === [$epocheId], 'Form model lost the epoch assignment');
    assertD7((float) $formular['wert']['betrag_eur'] === 42.5, 'Form model lost the current valuation');

    // Rundlauf: das gelesene Formular unveraendert zurueckschreiben darf
    // nichts verlieren - genau das tut die Bearbeitungsmaske beim Speichern.
    $zurueck = $service->aktualisieren($userId, $exponatId, [
        'version' => $formular['version'],
        'bezeichnung' => $formular['bezeichnung'],
        'standort_id' => $formular['standort_id'],
        'raum_id' => $formular['raum_id'],
        'ist_versichert' => (bool) $formular['ist_versichert'],
        'herkunft_name' => $formular['herkunft_name'],
        'herkunft_jahr' => $formular['herkunft_jahr'],
        'herkunft_akte' => $formular['herkunft_akte'],
        'epoche_ids' => $formular['epoche_ids'],
        'detail' => $formular['detail'] === null ? [] : array_intersect_key($formular['detail'], array_flip([
            'werktitel', 'autor', 'erscheinungsjahr', 'auflage', 'ausgabe_nr_monat', 'ist_gebunden', 'sachzuordnung_id',
        ])),
    ]);
    assertD7(is_array($zurueck), 'Round trip update failed');
    $nachher = $service->lesen($exponatId);
    assertD7($nachher['detail']['werktitel'] === 'Ursprungstitel', 'Round trip lost the detail field');
    assertD7($nachher['detail']['autor'] === 'Erstautor', 'Round trip lost the author');
    assertD7((int) $nachher['detail']['erscheinungsjahr'] === 1950, 'Round trip lost the year');
    assertD7($nachher['epoche_ids'] === [$epocheId], 'Round trip lost the epoch assignment');
    assertD7($nachher['herkunft_name'] === 'Nachlass Muster', 'Round trip lost the previous owner');
    assertD7((int) $nachher['herkunft_jahr'] === 1997, 'Round trip lost the origin year');
    assertD7($nachher['herkunft_akte'] === 'AZ 12/1997', 'Round trip lost the origin file reference');
    assertD7((int) $nachher['version'] === (int) $formular['version'] + 1, 'Round trip did not raise the version');

    // Eine Bewertung wird beim Rundlauf NICHT dupliziert.
    $bewertungen = (int) $pdo->query('SELECT COUNT(*) FROM exponat_wert_historie WHERE exponat_id = ' . $exponatId)->fetchColumn();
    assertD7($bewertungen === 1, 'Round trip wrote a second valuation');

    // --- Soft geloescht ist fuer beide Lesewege unsichtbar ---------------
    $pdo->prepare('UPDATE exponat SET deleted_at = NOW() WHERE id = :id')->execute(['id' => $exponatId]);
    assertD7((new ExponatAnsichtRepository($pdo))->finden($exponatId) === null, 'View model shows a soft-deleted exhibit');
    assertD7($service->lesen($exponatId) === null, 'Form model shows a soft-deleted exhibit');
    assertD7($service->lesen(999999999) === null, 'Form model invented a missing exhibit');
} finally {
    if ($exponatId !== null) {
        $pdo->prepare('DELETE FROM exponat_wert_historie WHERE exponat_id = :id')->execute(['id' => $exponatId]);
        $pdo->prepare('DELETE FROM exponat_aenderung WHERE exponat_id = :id')->execute(['id' => $exponatId]);
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exponatId]);
    }
    if ($userId !== null) {
        $pdo->prepare('DELETE FROM benutzer WHERE id = :id')->execute(['id' => $userId]);
    }
    $pdo->prepare("UPDATE nummernkreis SET letzter_wert = :value WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))")
        ->execute(['value' => $previousNumber]);
}

fwrite(STDOUT, "D7 view/form OK: resolved view, editable form model and a lossless round trip verified\n");
