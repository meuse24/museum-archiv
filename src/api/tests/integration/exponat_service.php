<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatService.php';

function assertExponatService(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertExponatService($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$service = new ExponatService($pdo);
$suffix = bin2hex(random_bytes(5));

$pdo->beginTransaction();
try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Test', 'admin')"
    )->execute(['name' => 'test_' . $suffix, 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $types = $pdo->query(
        "SELECT code, id FROM katalog_detailtyp WHERE code IN ('dt_abzeichen', 'dt_buch', 'dt_fahrzeug')"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $created = $service->anlegen($userId, [
        'detailtyp_id' => (int) $types['dt_abzeichen'],
        'bezeichnung' => 'Service-Test',
        'epoche_ids' => [(int) $pdo->query('SELECT id FROM katalog_epoche LIMIT 1')->fetchColumn()],
        'detail' => ['hat_etui' => true],
    ]);
    $id = (int) $created['id'];
    assertExponatService(str_starts_with($created['objektnummer'], 'EXP-'), 'Object number was not allocated');
    assertExponatService((int) $created['detail']['hat_etui'] === 1, 'Initial detail was not written');
    assertExponatService(
        (int) $pdo->query("SELECT COUNT(*) FROM exponat_epoche WHERE exponat_id = $id")->fetchColumn() === 1,
        'Many-to-many values were not written'
    );

    $book = $service->aktualisieren($userId, $id, [
        'version' => 1,
        'detailtyp_id' => (int) $types['dt_buch'],
        'detail' => ['werktitel' => 'Testbuch', 'erscheinungsjahr' => 2026],
        'wert' => ['betrag_eur' => '125.50', 'bewertungsjahr' => 2026, 'schaetzer_id' => '', 'anmerkung' => ' 0 '],
    ]);
    assertExponatService($book !== null && $book['detailtyp_code'] === 'dt_buch', 'Detail type was not changed');
    assertExponatService($book['detail']['werktitel'] === 'Testbuch', 'Replacement detail was not written');
    assertExponatService($book['wert']['anmerkung'] === '0' && $book['wert']['schaetzer_id'] === null,
        'Wizard valuation must normalize empty estimator and preserve zero note');
    assertExponatService((string) $book['wert']['betrag_eur'] === '125.50', 'Value history was not written');
    assertExponatService((int) $pdo->query("SELECT COUNT(*) FROM exponat_abzeichen WHERE exponat_id = $id")->fetchColumn() === 0, 'Old detail row remains');

    $withoutDetail = $service->aktualisieren($userId, $id, [
        'version' => 2,
        'detailtyp_id' => (int) $types['dt_fahrzeug'],
    ]);
    assertExponatService($withoutDetail !== null && $withoutDetail['detail'] === null, 'Tableless detail type created a detail row');
    $problems = $pdo->query(
        "SELECT COUNT(*) FROM v_exponat_konsistenz WHERE exponat_id = $id AND pruefung IN ('detailzeile_fehlt', 'detailzeile_in_falscher_tabelle', 'mehrere_detailzeilen')"
    )->fetchColumn();
    assertExponatService((int) $problems === 0, 'Consistency branches 5-7 found a detail error');

    $historyBeforeRejected = (int) $pdo->query(
        "SELECT COUNT(*) FROM exponat_aenderung WHERE exponat_id = $id"
    )->fetchColumn();
    $pdo->exec('SAVEPOINT rejected_completion');
    try {
        $service->aktualisieren($userId, $id, ['version' => 3, 'erfassungs_status' => 'abgeschlossen']);
        throw new RuntimeException('Incomplete exhibit was completed');
    } catch (ExponatUnvollstaendigException $e) {
        assertExponatService(in_array('Standort', $e->felder(), true), 'Completion error misses Standort');
        assertExponatService(in_array('Zustand', $e->felder(), true), 'Completion error misses Zustand');
        $pdo->exec('ROLLBACK TO SAVEPOINT rejected_completion');
        $pdo->exec('RELEASE SAVEPOINT rejected_completion');
    }
    $afterRejectedCompletion = $pdo->query("SELECT version, erfassungs_status FROM exponat WHERE id = $id")->fetch();
    assertExponatService(
        is_array($afterRejectedCompletion)
        && (int) $afterRejectedCompletion['version'] === 3
        && $afterRejectedCompletion['erfassungs_status'] === 'entwurf',
        'Rejected completion was not rolled back'
    );
    assertExponatService(
        (int) $pdo->query("SELECT COUNT(*) FROM exponat_aenderung WHERE exponat_id = $id")->fetchColumn()
        === $historyBeforeRejected,
        'Rejected completion wrote a history row'
    );

    $historyBeforeConflict = $historyBeforeRejected;
    try {
        $service->aktualisieren($userId, $id, ['version' => 2, 'bezeichnung' => 'Veraltet']);
        throw new RuntimeException('Stale update was accepted');
    } catch (ExponatKonfliktException $e) {
        assertExponatService((int) $e->aktuell()['version'] === 3, 'Conflict does not contain current version');
    }
    assertExponatService(
        (int) $pdo->query("SELECT COUNT(*) FROM exponat_aenderung WHERE exponat_id = $id")->fetchColumn()
        === $historyBeforeConflict,
        'Version conflict wrote a history row'
    );

    assertExponatService($service->loeschen($userId, $id, 3), 'Soft delete failed');
    $deleted = $pdo->query("SELECT deleted_at, version FROM exponat WHERE id = $id")->fetch();
    assertExponatService(is_array($deleted) && $deleted['deleted_at'] !== null, 'Soft delete timestamp is missing');
    assertExponatService((int) $deleted['version'] === 4, 'Soft delete did not increment version');
    $history = $pdo->query(
        "SELECT aktion, benutzer_id, aenderungen FROM exponat_aenderung WHERE exponat_id = $id ORDER BY id"
    )->fetchAll();
    assertExponatService(count($history) === 4, 'Each successful mutation must write exactly one history row');
    assertExponatService(
        array_column($history, 'aktion') === ['anlage', 'aenderung', 'aenderung', 'loeschung'],
        'History actions are wrong'
    );
    foreach ($history as $entry) {
        assertExponatService((int) $entry['benutzer_id'] === $userId, 'History contains wrong user');
        assertExponatService(is_array(json_decode((string) $entry['aenderungen'], true)), 'History diff is not JSON');
    }
} finally {
    $pdo->rollBack();
}

fwrite(STDOUT, "Exhibit service OK: details, locking, completion guard and soft delete\n");
