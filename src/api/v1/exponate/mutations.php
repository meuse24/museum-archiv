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

function museum_exponat_delete(PDO $pdo, int $exponatId, string $projectRoot): void
{
    $routeExponatId = $exponatId;
    $stmt = $pdo->prepare('SELECT id FROM exponat WHERE id = :id');
    $stmt->execute(['id' => $routeExponatId]);
    if (!$stmt->fetchColumn()) {
        museum_send_error('not_found', 404);
    }

    $stmt = $pdo->prepare('SELECT dateiname FROM exponat_media WHERE exponat_id = :exponat_id');
    $stmt->execute(['exponat_id' => $routeExponatId]);
    $mediaPaths = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('DELETE FROM exponat WHERE id = :id');
    $stmt->execute(['id' => $routeExponatId]);
    $pdo->commit();

    museum_log_event('info', 'exponat_deleted', ['id' => $routeExponatId]);

    $storage = museum_storage($projectRoot);
    foreach ($mediaPaths as $path) {
        $relativePath = is_string($path) ? $path : '';
        if ($relativePath !== '' && str_starts_with($relativePath, 'exponate/' . $routeExponatId . '/')) {
            try {
                $storage->delete($relativePath);
            } catch (Throwable $cleanupError) {
                // ignore cleanup errors
            }
        }
    }

    http_response_code(204);
    exit;
}

function museum_exponat_update(PDO $pdo, int $exponatId, string $method): void
{
    $routeExponatId = $exponatId;
    $data = museum_read_json_body();

    $allowedObjektTyp = museum_allowed_objekt_typ();
    $allowedEpoche = museum_allowed_epoche();
    $allowedZustand = museum_allowed_zustand();

    $stmt = $pdo->prepare('SELECT * FROM exponat WHERE id = :id');
    $stmt->execute(['id' => $routeExponatId]);
    $existing = $stmt->fetch();
    if (!is_array($existing)) {
        museum_send_error('not_found', 404);
    }

    $fields = [];
    $detailFields = [];
    $hasChanges = false;

    $readStringOrNull = static function ($value): ?string {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    };

    if ($method === 'PUT' && !array_key_exists('titel', $data)) {
        $fields['titel'] = 'required';
    }
    if ($method === 'PUT' && !array_key_exists('objekt_typ', $data)) {
        $fields['objekt_typ'] = 'required';
    }

    $titel = (string) ($existing['titel'] ?? '');
    if (array_key_exists('titel', $data)) {
        $titel = trim((string) $data['titel']);
        if ($titel === '') {
            $fields['titel'] = 'required';
        } else {
            $hasChanges = true;
        }
    }

    $objektTypExisting = (string) ($existing['objekt_typ'] ?? '');
    $objektTyp = $objektTypExisting;
    if (array_key_exists('objekt_typ', $data)) {
        $objektTyp = (string) $data['objekt_typ'];
        if (!in_array($objektTyp, $allowedObjektTyp, true)) {
            $fields['objekt_typ'] = 'invalid';
        } else {
            $hasChanges = true;
        }
    }

    $inventarnummer = $existing['inventarnummer'] ?? null;
    if (array_key_exists('inventarnummer', $data)) {
        $inventarnummer = trim((string) $data['inventarnummer']);
        if ($inventarnummer === '') {
            $inventarnummer = null;
        }
        $hasChanges = true;
    }

    $beschreibung = $existing['beschreibung'] ?? null;
    if (array_key_exists('beschreibung', $data)) {
        $beschreibung = $readStringOrNull($data['beschreibung']);
        $hasChanges = true;
    }

    $kategorieId = $existing['kategorie_id'] ?? null;
    if (array_key_exists('kategorie_id', $data)) {
        $kategorieId = $data['kategorie_id'];
        if ($kategorieId !== null && filter_var($kategorieId, FILTER_VALIDATE_INT) === false) {
            $fields['kategorie_id'] = 'invalid';
        } else {
            $kategorieId = $kategorieId === null ? null : (int) $kategorieId;
            $hasChanges = true;
        }
    }

    $aktenzahl = $existing['aktenzahl'] ?? null;
    if (array_key_exists('aktenzahl', $data)) {
        $aktenzahl = $data['aktenzahl'];
        if ($aktenzahl !== null && filter_var($aktenzahl, FILTER_VALIDATE_INT) === false) {
            $fields['aktenzahl'] = 'invalid';
        } else {
            $aktenzahl = $aktenzahl === null ? null : (int) $aktenzahl;
            $hasChanges = true;
        }
    }

    $epoche = $existing['epoche'] ?? null;
    if (array_key_exists('epoche', $data)) {
        $epoche = (string) $data['epoche'];
        if ($epoche === '') {
            $epoche = null;
        }
        if ($epoche !== null && !in_array($epoche, $allowedEpoche, true)) {
            $fields['epoche'] = 'invalid';
        } else {
            $hasChanges = true;
        }
    }

    $zustand = $existing['zustand'] ?? null;
    if (array_key_exists('zustand', $data)) {
        $zustand = (string) $data['zustand'];
        if ($zustand === '') {
            $zustand = null;
        }
        if ($zustand !== null && !in_array($zustand, $allowedZustand, true)) {
            $fields['zustand'] = 'invalid';
        } else {
            $hasChanges = true;
        }
    }

    $herkunft = $existing['herkunft'] ?? null;
    if (array_key_exists('herkunft', $data)) {
        $herkunft = $readStringOrNull($data['herkunft']);
        $hasChanges = true;
    }

    $herkunftJahr = $existing['herkunft_jahr'] ?? null;
    if (array_key_exists('herkunft_jahr', $data)) {
        $herkunftJahr = $data['herkunft_jahr'];
        if ($herkunftJahr !== null && filter_var($herkunftJahr, FILTER_VALIDATE_INT) === false) {
            $fields['herkunft_jahr'] = 'invalid';
        } else {
            $herkunftJahr = $herkunftJahr === null ? null : (int) $herkunftJahr;
            $hasChanges = true;
        }
    }

    $herkunftNotiz = $existing['herkunft_notiz'] ?? null;
    if (array_key_exists('herkunft_notiz', $data)) {
        $herkunftNotiz = $readStringOrNull($data['herkunft_notiz']);
        $hasChanges = true;
    }

    $standort = $existing['standort'] ?? null;
    if (array_key_exists('standort', $data)) {
        $standort = $readStringOrNull($data['standort']);
        $hasChanges = true;
    }

    $raum = $existing['raum'] ?? null;
    if (array_key_exists('raum', $data)) {
        $raum = $readStringOrNull($data['raum']);
        $hasChanges = true;
    }

    $raumDetail = $existing['raum_detail'] ?? null;
    if (array_key_exists('raum_detail', $data)) {
        $raumDetail = $readStringOrNull($data['raum_detail']);
        $hasChanges = true;
    }

    $zustandNotiz = $existing['zustand_notiz'] ?? null;
    if (array_key_exists('zustand_notiz', $data)) {
        $zustandNotiz = $readStringOrNull($data['zustand_notiz']);
        $hasChanges = true;
    }

    $wert = $existing['wert'] ?? null;
    if (array_key_exists('wert', $data)) {
        $wert = $data['wert'];
        if ($wert !== null && !is_numeric($wert)) {
            $fields['wert'] = 'invalid';
        } else {
            $wert = $wert === null ? null : (string) $wert;
            $hasChanges = true;
        }
    } elseif ($wert !== null) {
        $wert = (string) $wert;
    }

    $wertJahr = $existing['wert_jahr'] ?? null;
    if (array_key_exists('wert_jahr', $data)) {
        $wertJahr = $data['wert_jahr'];
        if ($wertJahr !== null && filter_var($wertJahr, FILTER_VALIDATE_INT) === false) {
            $fields['wert_jahr'] = 'invalid';
        } else {
            $wertJahr = $wertJahr === null ? null : (int) $wertJahr;
            $hasChanges = true;
        }
    }

    $wertSchaetzer = $existing['wert_schaetzer'] ?? null;
    if (array_key_exists('wert_schaetzer', $data)) {
        $wertSchaetzer = $readStringOrNull($data['wert_schaetzer']);
        $hasChanges = true;
    }

    $wertNotiz = $existing['wert_notiz'] ?? null;
    if (array_key_exists('wert_notiz', $data)) {
        $wertNotiz = $readStringOrNull($data['wert_notiz']);
        $hasChanges = true;
    }

    $wertVersicherung = $existing['wert_versicherung'] ?? null;
    if (array_key_exists('wert_versicherung', $data)) {
        $wertVersicherung = $readStringOrNull($data['wert_versicherung']);
        $hasChanges = true;
    }

    $detailProvided = array_key_exists('detail', $data);
    $detailRaw = $data['detail'] ?? null;
    $detailWantsDelete = false;
    $detailWantsReplace = false;

    if ($detailProvided) {
        if ($detailRaw === null) {
            $detailWantsDelete = true;
            $hasChanges = true;
        } elseif (!is_array($detailRaw)) {
            $fields['detail'] = 'invalid';
        } elseif ($detailRaw !== []) {
            $detailWantsReplace = true;
            $hasChanges = true;
        }
    }

    $detail = is_array($detailRaw) ? $detailRaw : [];

    $detailAllNull = true;
    foreach ($detail as $value) {
        if ($value !== null && $value !== '') {
            $detailAllNull = false;
            break;
        }
    }
    $detailValues = [];
    if ($detailWantsReplace && !$detailAllNull) {
        $detailParsed = museum_parse_exponat_detail_fields($objektTyp, $detail);
        $detailFields = $detailParsed['errors'];
        $detailValues = $detailParsed['values'];
    }

    if ($fields !== []) {
        museum_send_error('validation_error', 400, ['fields' => $fields]);
    }

    if ($detailFields !== []) {
        museum_send_error('validation_error', 400, ['fields' => $detailFields]);
    }

    if (!$hasChanges) {
        museum_send_error('validation_error', 400, ['fields' => ['body' => 'empty']]);
    }

    $pdo->beginTransaction();

    if ($kategorieId !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM kategorie WHERE id = :id');
        $stmt->execute(['id' => $kategorieId]);
        if (!$stmt->fetchColumn()) {
            $pdo->rollBack();
            museum_send_error('validation_error', 400, ['fields' => ['kategorie_id' => 'not_found']]);
        }
    }

    if ($aktenzahl !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM aktenplan WHERE aktenzahl = :aktenzahl');
        $stmt->execute(['aktenzahl' => $aktenzahl]);
        if (!$stmt->fetchColumn()) {
            $pdo->rollBack();
            museum_send_error('validation_error', 400, ['fields' => ['aktenzahl' => 'not_found']]);
        }
    }

    $sql = <<<SQL
UPDATE exponat SET
  inventarnummer = :inventarnummer,
  titel = :titel,
  beschreibung = :beschreibung,
  objekt_typ = :objekt_typ,
  kategorie_id = :kategorie_id,
  aktenzahl = :aktenzahl,
  epoche = :epoche,
  herkunft = :herkunft,
  herkunft_jahr = :herkunft_jahr,
  herkunft_notiz = :herkunft_notiz,
  standort = :standort,
  raum = :raum,
  raum_detail = :raum_detail,
  zustand = :zustand,
  zustand_notiz = :zustand_notiz,
  wert = :wert,
  wert_jahr = :wert_jahr,
  wert_schaetzer = :wert_schaetzer,
  wert_notiz = :wert_notiz,
  wert_versicherung = :wert_versicherung
WHERE id = :id
SQL;

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'id' => $routeExponatId,
        'inventarnummer' => $inventarnummer,
        'titel' => $titel,
        'beschreibung' => $beschreibung,
        'objekt_typ' => $objektTyp,
        'kategorie_id' => $kategorieId,
        'aktenzahl' => $aktenzahl,
        'epoche' => $epoche,
        'herkunft' => $herkunft,
        'herkunft_jahr' => $herkunftJahr,
        'herkunft_notiz' => $herkunftNotiz,
        'standort' => $standort,
        'raum' => $raum,
        'raum_detail' => $raumDetail,
        'zustand' => $zustand,
        'zustand_notiz' => $zustandNotiz,
        'wert' => $wert,
        'wert_jahr' => $wertJahr,
        'wert_schaetzer' => $wertSchaetzer,
        'wert_notiz' => $wertNotiz,
        'wert_versicherung' => $wertVersicherung,
    ]);

    $objektTypChanged = array_key_exists('objekt_typ', $data) && $objektTypExisting !== $objektTyp;

    if ($objektTypChanged || $detailWantsDelete || $detailWantsReplace) {
        $stmt = $pdo->prepare('DELETE FROM exponat_uniform WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);
        $stmt = $pdo->prepare('DELETE FROM exponat_bewaffnung WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);
        $stmt = $pdo->prepare('DELETE FROM exponat_ausruestung WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);
        $stmt = $pdo->prepare('DELETE FROM exponat_fahrzeug WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);
        $stmt = $pdo->prepare('DELETE FROM exponat_inventar WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);
        $stmt = $pdo->prepare('DELETE FROM exponat_abzeichen WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);
        $stmt = $pdo->prepare('DELETE FROM exponat_sonstiges WHERE exponat_id = :id');
        $stmt->execute(['id' => $routeExponatId]);

        if ($detailWantsReplace && !$detailAllNull) {
            if ($objektTyp === 'uniform') {
                $sql = <<<SQL
INSERT INTO exponat_uniform (exponat_id, art, rang, mannschaft, modell, anmerkung)
VALUES (:exponat_id, :art, :rang, :mannschaft, :modell, :anmerkung)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'art' => $detailValues['art'],
                    'rang' => $detailValues['rang'],
                    'mannschaft' => $detailValues['mannschaft'],
                    'modell' => $detailValues['modell'],
                    'anmerkung' => $detailValues['anmerkung'],
                ]);
            } elseif ($objektTyp === 'bewaffnung') {
                $sql = <<<SQL
INSERT INTO exponat_bewaffnung (exponat_id, art, modell, anmerkung)
VALUES (:exponat_id, :art, :modell, :anmerkung)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'art' => $detailValues['art'],
                    'modell' => $detailValues['modell'],
                    'anmerkung' => $detailValues['anmerkung'],
                ]);
            } elseif ($objektTyp === 'ausruestung') {
                $sql = <<<SQL
INSERT INTO exponat_ausruestung (
  exponat_id,
  tasche,
  beleuchtung,
  fesselung,
  kommunikation,
  schutzausruestung,
  sonstiges,
  anmerkung
) VALUES (
  :exponat_id,
  :tasche,
  :beleuchtung,
  :fesselung,
  :kommunikation,
  :schutzausruestung,
  :sonstiges,
  :anmerkung
)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'tasche' => $detailValues['tasche'],
                    'beleuchtung' => $detailValues['beleuchtung'],
                    'fesselung' => $detailValues['fesselung'],
                    'kommunikation' => $detailValues['kommunikation'],
                    'schutzausruestung' => $detailValues['schutzausruestung'],
                    'sonstiges' => $detailValues['sonstiges'],
                    'anmerkung' => $detailValues['anmerkung'],
                ]);
            } elseif ($objektTyp === 'fahrzeug') {
                $sql = <<<SQL
INSERT INTO exponat_fahrzeug (exponat_id, modell, anmerkung)
VALUES (:exponat_id, :modell, :anmerkung)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'modell' => $detailValues['modell'],
                    'anmerkung' => $detailValues['anmerkung'],
                ]);
            } elseif ($objektTyp === 'inventar') {
                $sql = <<<SQL
INSERT INTO exponat_inventar (exponat_id, art, modell, anmerkung)
VALUES (:exponat_id, :art, :modell, :anmerkung)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'art' => $detailValues['art'],
                    'modell' => $detailValues['modell'],
                    'anmerkung' => $detailValues['anmerkung'],
                ]);
            } elseif ($objektTyp === 'abzeichen') {
                $sql = <<<SQL
INSERT INTO exponat_abzeichen (exponat_id, art, material, etui, urkunde, anmerkung)
VALUES (:exponat_id, :art, :material, :etui, :urkunde, :anmerkung)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'art' => $detailValues['art'],
                    'material' => $detailValues['material'],
                    'etui' => $detailValues['etui'],
                    'urkunde' => $detailValues['urkunde'],
                    'anmerkung' => $detailValues['anmerkung'],
                ]);
            } elseif ($objektTyp === 'sonstiges') {
                $sql = <<<SQL
INSERT INTO exponat_sonstiges (exponat_id, beschreibung)
VALUES (:exponat_id, :beschreibung)
SQL;
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'exponat_id' => $routeExponatId,
                    'beschreibung' => $detailValues['beschreibung'],
                ]);
            }
        }
    }

    $pdo->commit();

    museum_log_event('info', 'exponat_updated', [
        'id' => $routeExponatId,
        'objekt_typ_changed' => $objektTypChanged,
        'detail_action' => $detailWantsDelete ? 'delete' : ($detailWantsReplace ? 'replace' : 'none'),
    ]);

    $row = museum_fetch_exponat($pdo, $routeExponatId);
    museum_send_json($row ?? ['id' => $routeExponatId], 200);
}

function museum_exponat_create(PDO $pdo): void
{
    $data = museum_read_json_body();

    $allowedObjektTyp = museum_allowed_objekt_typ();
    $allowedEpoche = museum_allowed_epoche();
    $allowedZustand = museum_allowed_zustand();

    $fields = [];
    $detailFields = [];

    $titel = isset($data['titel']) ? trim((string) $data['titel']) : '';
    if ($titel === '') {
        $fields['titel'] = 'required';
    }

    $objektTyp = isset($data['objekt_typ']) ? (string) $data['objekt_typ'] : '';
    if (!in_array($objektTyp, $allowedObjektTyp, true)) {
        $fields['objekt_typ'] = 'invalid';
    }

    $inventarnummer = isset($data['inventarnummer']) ? trim((string) $data['inventarnummer']) : null;
    if ($inventarnummer === '') {
        $inventarnummer = null;
    }

    $beschreibung = isset($data['beschreibung']) ? trim((string) $data['beschreibung']) : null;
    if ($beschreibung === '') {
        $beschreibung = null;
    }

    $kategorieId = $data['kategorie_id'] ?? null;
    if ($kategorieId !== null && filter_var($kategorieId, FILTER_VALIDATE_INT) === false) {
        $fields['kategorie_id'] = 'invalid';
    } else {
        $kategorieId = $kategorieId === null ? null : (int) $kategorieId;
    }

    $aktenzahl = $data['aktenzahl'] ?? null;
    if ($aktenzahl !== null && filter_var($aktenzahl, FILTER_VALIDATE_INT) === false) {
        $fields['aktenzahl'] = 'invalid';
    } else {
        $aktenzahl = $aktenzahl === null ? null : (int) $aktenzahl;
    }

    $epoche = isset($data['epoche']) ? (string) $data['epoche'] : null;
    if ($epoche === '') {
        $epoche = null;
    }
    if ($epoche !== null && !in_array($epoche, $allowedEpoche, true)) {
        $fields['epoche'] = 'invalid';
    }

    $zustand = isset($data['zustand']) ? (string) $data['zustand'] : null;
    if ($zustand === '') {
        $zustand = null;
    }
    if ($zustand !== null && !in_array($zustand, $allowedZustand, true)) {
        $fields['zustand'] = 'invalid';
    }

    $herkunft = isset($data['herkunft']) ? trim((string) $data['herkunft']) : null;
    if ($herkunft === '') {
        $herkunft = null;
    }

    $herkunftJahr = $data['herkunft_jahr'] ?? null;
    if ($herkunftJahr !== null && filter_var($herkunftJahr, FILTER_VALIDATE_INT) === false) {
        $fields['herkunft_jahr'] = 'invalid';
    } else {
        $herkunftJahr = $herkunftJahr === null ? null : (int) $herkunftJahr;
    }

    $herkunftNotiz = isset($data['herkunft_notiz']) ? trim((string) $data['herkunft_notiz']) : null;
    if ($herkunftNotiz === '') {
        $herkunftNotiz = null;
    }

    $standort = isset($data['standort']) ? trim((string) $data['standort']) : null;
    if ($standort === '') {
        $standort = null;
    }

    $raum = isset($data['raum']) ? trim((string) $data['raum']) : null;
    if ($raum === '') {
        $raum = null;
    }

    $raumDetail = isset($data['raum_detail']) ? trim((string) $data['raum_detail']) : null;
    if ($raumDetail === '') {
        $raumDetail = null;
    }

    $zustandNotiz = isset($data['zustand_notiz']) ? trim((string) $data['zustand_notiz']) : null;
    if ($zustandNotiz === '') {
        $zustandNotiz = null;
    }

    $wert = $data['wert'] ?? null;
    if ($wert !== null && !is_numeric($wert)) {
        $fields['wert'] = 'invalid';
    } else {
        $wert = $wert === null ? null : (string) $wert;
    }

    $wertJahr = $data['wert_jahr'] ?? null;
    if ($wertJahr !== null && filter_var($wertJahr, FILTER_VALIDATE_INT) === false) {
        $fields['wert_jahr'] = 'invalid';
    } else {
        $wertJahr = $wertJahr === null ? null : (int) $wertJahr;
    }

    $wertSchaetzer = isset($data['wert_schaetzer']) ? trim((string) $data['wert_schaetzer']) : null;
    if ($wertSchaetzer === '') {
        $wertSchaetzer = null;
    }

    $wertNotiz = isset($data['wert_notiz']) ? trim((string) $data['wert_notiz']) : null;
    if ($wertNotiz === '') {
        $wertNotiz = null;
    }

    $wertVersicherung = isset($data['wert_versicherung']) ? trim((string) $data['wert_versicherung']) : null;
    if ($wertVersicherung === '') {
        $wertVersicherung = null;
    }

    $detail = $data['detail'] ?? null;
    if ($detail !== null && !is_array($detail)) {
        $fields['detail'] = 'invalid';
        $detail = null;
    }

    $detail = is_array($detail) ? $detail : [];

    $detailAllNull = true;
    foreach ($detail as $value) {
        if ($value !== null && $value !== '') {
            $detailAllNull = false;
            break;
        }
    }
    $detailValues = [];
    if (!$detailAllNull) {
        $detailParsed = museum_parse_exponat_detail_fields($objektTyp, $detail);
        $detailFields = $detailParsed['errors'];
        $detailValues = $detailParsed['values'];
    }

    if ($fields !== []) {
        museum_send_error('validation_error', 400, ['fields' => $fields]);
    }

    if ($detailFields !== []) {
        museum_send_error('validation_error', 400, ['fields' => ['detail' => $detailFields]]);
    }

    $pdo->beginTransaction();

    if ($kategorieId !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM kategorie WHERE id = :id');
        $stmt->execute(['id' => $kategorieId]);
        if (!$stmt->fetchColumn()) {
            $pdo->rollBack();
            museum_send_error('validation_error', 400, ['fields' => ['kategorie_id' => 'not_found']]);
        }
    }

    if ($aktenzahl !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM aktenplan WHERE aktenzahl = :aktenzahl');
        $stmt->execute(['aktenzahl' => $aktenzahl]);
        if (!$stmt->fetchColumn()) {
            $pdo->rollBack();
            museum_send_error('validation_error', 400, ['fields' => ['aktenzahl' => 'not_found']]);
        }
    }

    $sql = <<<SQL
INSERT INTO exponat (
  inventarnummer,
  titel,
  beschreibung,
  objekt_typ,
  kategorie_id,
  aktenzahl,
  epoche,
  herkunft,
  herkunft_jahr,
  herkunft_notiz,
  standort,
  raum,
  raum_detail,
  zustand,
  zustand_notiz,
  wert,
  wert_jahr,
  wert_schaetzer,
  wert_notiz,
  wert_versicherung
) VALUES (
  :inventarnummer,
  :titel,
  :beschreibung,
  :objekt_typ,
  :kategorie_id,
  :aktenzahl,
  :epoche,
  :herkunft,
  :herkunft_jahr,
  :herkunft_notiz,
  :standort,
  :raum,
  :raum_detail,
  :zustand,
  :zustand_notiz,
  :wert,
  :wert_jahr,
  :wert_schaetzer,
  :wert_notiz,
  :wert_versicherung
)
SQL;

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'inventarnummer' => $inventarnummer,
        'titel' => $titel,
        'beschreibung' => $beschreibung,
        'objekt_typ' => $objektTyp,
        'kategorie_id' => $kategorieId,
        'aktenzahl' => $aktenzahl,
        'epoche' => $epoche,
        'herkunft' => $herkunft,
        'herkunft_jahr' => $herkunftJahr,
        'herkunft_notiz' => $herkunftNotiz,
        'standort' => $standort,
        'raum' => $raum,
        'raum_detail' => $raumDetail,
        'zustand' => $zustand,
        'zustand_notiz' => $zustandNotiz,
        'wert' => $wert,
        'wert_jahr' => $wertJahr,
        'wert_schaetzer' => $wertSchaetzer,
        'wert_notiz' => $wertNotiz,
        'wert_versicherung' => $wertVersicherung,
    ]);

    $id = (int) $pdo->lastInsertId();

    if (!$detailAllNull) {
        if ($objektTyp === 'uniform') {
            $sql = <<<SQL
INSERT INTO exponat_uniform (exponat_id, art, rang, mannschaft, modell, anmerkung)
VALUES (:exponat_id, :art, :rang, :mannschaft, :modell, :anmerkung)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'art' => $detailValues['art'],
                'rang' => $detailValues['rang'],
                'mannschaft' => $detailValues['mannschaft'],
                'modell' => $detailValues['modell'],
                'anmerkung' => $detailValues['anmerkung'],
            ]);
        } elseif ($objektTyp === 'bewaffnung') {
            $sql = <<<SQL
INSERT INTO exponat_bewaffnung (exponat_id, art, modell, anmerkung)
VALUES (:exponat_id, :art, :modell, :anmerkung)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'art' => $detailValues['art'],
                'modell' => $detailValues['modell'],
                'anmerkung' => $detailValues['anmerkung'],
            ]);
        } elseif ($objektTyp === 'ausruestung') {
            $sql = <<<SQL
INSERT INTO exponat_ausruestung (
  exponat_id,
  tasche,
  beleuchtung,
  fesselung,
  kommunikation,
  schutzausruestung,
  sonstiges,
  anmerkung
) VALUES (
  :exponat_id,
  :tasche,
  :beleuchtung,
  :fesselung,
  :kommunikation,
  :schutzausruestung,
  :sonstiges,
  :anmerkung
)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'tasche' => $detailValues['tasche'],
                'beleuchtung' => $detailValues['beleuchtung'],
                'fesselung' => $detailValues['fesselung'],
                'kommunikation' => $detailValues['kommunikation'],
                'schutzausruestung' => $detailValues['schutzausruestung'],
                'sonstiges' => $detailValues['sonstiges'],
                'anmerkung' => $detailValues['anmerkung'],
            ]);
        } elseif ($objektTyp === 'fahrzeug') {
            $sql = <<<SQL
INSERT INTO exponat_fahrzeug (exponat_id, modell, anmerkung)
VALUES (:exponat_id, :modell, :anmerkung)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'modell' => $detailValues['modell'],
                'anmerkung' => $detailValues['anmerkung'],
            ]);
        } elseif ($objektTyp === 'inventar') {
            $sql = <<<SQL
INSERT INTO exponat_inventar (exponat_id, art, modell, anmerkung)
VALUES (:exponat_id, :art, :modell, :anmerkung)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'art' => $detailValues['art'],
                'modell' => $detailValues['modell'],
                'anmerkung' => $detailValues['anmerkung'],
            ]);
        } elseif ($objektTyp === 'abzeichen') {
            $sql = <<<SQL
INSERT INTO exponat_abzeichen (exponat_id, art, material, etui, urkunde, anmerkung)
VALUES (:exponat_id, :art, :material, :etui, :urkunde, :anmerkung)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'art' => $detailValues['art'],
                'material' => $detailValues['material'],
                'etui' => $detailValues['etui'],
                'urkunde' => $detailValues['urkunde'],
                'anmerkung' => $detailValues['anmerkung'],
            ]);
        } elseif ($objektTyp === 'sonstiges') {
            $sql = <<<SQL
INSERT INTO exponat_sonstiges (exponat_id, beschreibung)
VALUES (:exponat_id, :beschreibung)
SQL;
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'exponat_id' => $id,
                'beschreibung' => $detailValues['beschreibung'],
            ]);
        }
    }

    $pdo->commit();

    museum_send_api_location('/exponate/' . $id);

    museum_log_event('info', 'exponat_created', [
        'id' => $id,
        'objekt_typ' => $objektTyp,
    ]);

    $row = museum_fetch_exponat($pdo, $id);
    museum_send_json($row ?? ['id' => $id], 201);
}
