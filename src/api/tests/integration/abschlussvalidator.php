<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatService.php';

function assertAbschluss(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function catalogId(PDO $pdo, string $table, ?string $where = null, array $params = []): int
{
    $sql = 'SELECT id FROM ' . $table . ' WHERE aktiv = 1 AND deleted_at IS NULL';
    if ($where !== null) {
        $sql .= ' AND ' . $where;
    }
    $sql .= ' ORDER BY id LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $id = (int) $stmt->fetchColumn();
    assertAbschluss($id > 0, 'Missing fixture in ' . $table);
    return $id;
}

$config = museum_database_config();
assertAbschluss($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$service = new ExponatService($pdo);
$suffix = bin2hex(random_bytes(5));
$createdIds = [];
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Abschluss-Test', 'admin')"
    )->execute(['name' => 'abschluss_' . $suffix, 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $base = [
        'bezeichnung' => 'Vollständiges Testexponat',
        'standort_id' => catalogId($pdo, 'katalog_standort'),
        'zustand_id' => catalogId($pdo, 'katalog_zustand'),
        'herkunftsart_id' => catalogId($pdo, 'katalog_herkunftsart'),
        'epoche_ids' => [catalogId($pdo, 'katalog_epoche')],
    ];
    $simpleIds = [
        'abzeichenart_id' => catalogId($pdo, 'katalog_abzeichenart'),
        'material_id' => catalogId($pdo, 'katalog_abzeichenmaterial'),
        'traeger_id' => catalogId($pdo, 'katalog_abzeichentraeger'),
        'taschenart_id' => catalogId($pdo, 'katalog_taschenart'),
        'waffenart_id' => catalogId($pdo, 'katalog_waffenart'),
        'inventarart_id' => catalogId($pdo, 'katalog_inventarart'),
        'sachzuordnung_id' => catalogId($pdo, 'katalog_sachzuordnung'),
        'dienststelle_id' => catalogId($pdo, 'katalog_dienststelle'),
        'datentraegerart_id' => catalogId($pdo, 'katalog_datentraegerart'),
    ];
    $ausruestungsartId = catalogId($pdo, 'katalog_ausruestungsart');
    $dienstgradId = catalogId($pdo, 'katalog_dienstgrad');

    $types = $pdo->query('SELECT id, code FROM katalog_detailtyp WHERE aktiv = 1 ORDER BY id')->fetchAll();
    assertAbschluss(count($types) === 18, 'Expected 18 active detail types');

    foreach ($types as $type) {
        $typeId = (int) $type['id'];
        $code = (string) $type['code'];

        $incomplete = $service->anlegen($userId, ['detailtyp_id' => $typeId]);
        $createdIds[] = (int) $incomplete['id'];
        try {
            $service->aktualisieren($userId, (int) $incomplete['id'], [
                'version' => 1,
                'erfassungs_status' => 'abgeschlossen',
            ]);
            throw new RuntimeException($code . ': incomplete exhibit was accepted');
        } catch (ExponatUnvollstaendigException $e) {
            assertAbschluss(in_array('Bezeichnung', $e->felder(), true), $code . ': missing field list is wrong');
        }
        $rolledBack = $pdo->query(
            'SELECT version, erfassungs_status FROM exponat WHERE id = ' . (int) $incomplete['id']
        )->fetch();
        assertAbschluss(
            is_array($rolledBack) && (int) $rolledBack['version'] === 1 && $rolledBack['erfassungs_status'] === 'entwurf',
            $code . ': rejected completion was not rolled back'
        );

        $payload = $base + ['detailtyp_id' => $typeId, 'detail' => []];
        $detail = [];
        switch ($code) {
            case 'dt_abzeichen':
                $detail = ['abzeichenart_id' => $simpleIds['abzeichenart_id']];
                break;
            case 'dt_uniform':
            case 'dt_kopfbedeckung':
            case 'dt_uniformzubehoer':
                $detail = ['uniformart_id' => catalogId($pdo, 'katalog_uniformart', 'detailtyp_id = :id', ['id' => $typeId])];
                break;
            case 'dt_dienstgradabzeichen':
                $detail = ['traeger_id' => $simpleIds['traeger_id'], 'ist_paar' => true];
                $payload['dienstgrad_ids'] = [$dienstgradId];
                break;
            case 'dt_ausruestung':
                $payload['ausruestungsart_ids'] = [$ausruestungsartId];
                break;
            case 'dt_bewaffnung':
                $detail = ['waffenart_id' => $simpleIds['waffenart_id']];
                break;
            case 'dt_inventar':
                $detail = ['inventarart_id' => $simpleIds['inventarart_id']];
                break;
            case 'dt_buch':
                $detail = ['werktitel' => 'Testbuch'];
                break;
            case 'dt_zeitung':
                $detail = ['erscheinungsjahr' => 2026];
                break;
            case 'dt_chronik':
                $detail = ['dienststelle_id' => $simpleIds['dienststelle_id']];
                break;
            case 'dt_akte':
                $detail = ['aktennummer' => 'TEST-1'];
                break;
            case 'dt_foto':
            case 'dt_karte':
                $detail = ['ist_farbe' => false];
                break;
            case 'dt_datentraeger':
                $detail = ['datentraegerart_id' => $simpleIds['datentraegerart_id']];
                break;
            case 'dt_fahrzeug':
                $payload['modell'] = 'Testfahrzeug';
                break;
            case 'dt_papier_sonstiges':
            case 'dt_sonstiges':
                $payload['anmerkung'] = 'Vollständige Beschreibung';
                break;
        }
        $payload['detail'] = $detail;
        $completeDraft = $service->anlegen($userId, $payload);
        $createdIds[] = (int) $completeDraft['id'];
        $completed = $service->aktualisieren($userId, (int) $completeDraft['id'], [
            'version' => 1,
            'erfassungs_status' => 'abgeschlossen',
        ]);
        assertAbschluss(
            $completed !== null && $completed['erfassungs_status'] === 'abgeschlossen' && (int) $completed['version'] === 2,
            $code . ': complete exhibit was rejected'
        );
        $actions = $pdo->query(
            'SELECT GROUP_CONCAT(aktion ORDER BY id) FROM exponat_aenderung WHERE exponat_id = ' . (int) $completeDraft['id']
        )->fetchColumn();
        assertAbschluss($actions === 'anlage,abschluss', $code . ': completion history is wrong');
        $viewRow = $pdo->query(
            'SELECT fehlende_felder, hinweise FROM v_exponat_unvollstaendig WHERE id = ' . (int) $completeDraft['id']
        )->fetch();
        assertAbschluss(
            is_array($viewRow)
            && $viewRow['fehlende_felder'] === ''
            && $viewRow['hinweise'] === 'kein Titelbild, keine Bewertung',
            $code . ': recommendations were not separated from required fields'
        );
    }
} finally {
    foreach ($createdIds as $id) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $id]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername = :name')->execute(['name' => 'abschluss_' . $suffix]);
    $restore = $pdo->prepare(
        "UPDATE nummernkreis SET letzter_wert = :previous WHERE kreis = CONCAT('objekt-', YEAR(CURDATE())) "
        . 'AND letzter_wert = :consumed'
    );
    $restore->execute(['previous' => $previousNumber, 'consumed' => $previousNumber + count($createdIds)]);
}

fwrite(STDOUT, "Completion validation OK: incomplete and complete cases for all 18 detail types\n");
