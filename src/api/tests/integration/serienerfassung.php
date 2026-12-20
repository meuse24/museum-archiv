<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/ExponatService.php';

function assertSeries(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function seriesCatalogId(PDO $pdo, string $table, ?string $where = null, array $params = []): int
{
    $sql = 'SELECT id FROM ' . $table . ' WHERE aktiv = 1 AND deleted_at IS NULL';
    if ($where !== null) {
        $sql .= ' AND ' . $where;
    }
    $sql .= ' ORDER BY id LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $id = (int) $stmt->fetchColumn();
    assertSeries($id > 0, 'Missing fixture in ' . $table);
    return $id;
}

$config = museum_database_config();
assertSeries($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$service = new ExponatService($pdo);
$suffix = bin2hex(random_bytes(5));
$createdIds = [];
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'Serie-Test', 'erfasser')"
    )->execute(['name' => 'serie_' . $suffix, 'hash' => password_hash('not-used', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_kopfbedeckung'")->fetchColumn();
    $uniformartId = seriesCatalogId($pdo, 'katalog_uniformart', 'detailtyp_id = :id', ['id' => $detailtypId]);
    $standortId = seriesCatalogId($pdo, 'katalog_standort', 'code = :code', ['code' => 'st_bregenz']);
    $raumId = seriesCatalogId($pdo, 'katalog_raum', 'standort_id = :id', ['id' => $standortId]);
    $ablageId = seriesCatalogId($pdo, 'katalog_ablage', 'raum_id = :id', ['id' => $raumId]);
    $herkunftId = seriesCatalogId($pdo, 'katalog_herkunftsart');
    $epocheId = seriesCatalogId($pdo, 'katalog_epoche');

    $source = $service->anlegen($userId, [
        'detailtyp_id' => $detailtypId,
        'bezeichnung' => 'Tellerkappe Vorlage',
        'standort_id' => $standortId,
        'raum_id' => $raumId,
        'ablage_id' => $ablageId,
        'ablage_fach' => 'Serie 3',
        'herkunftsart_id' => $herkunftId,
        'herkunft_name' => 'Serienspender',
        'epoche_ids' => [$epocheId],
        'detail' => ['uniformart_id' => $uniformartId],
    ]);
    $createdIds[] = (int) $source['id'];

    $started = microtime(true);
    $numbers = [];
    for ($index = 0; $index < 12; $index++) {
        $copy = $service->duplizieren($userId, (int) $source['id']);
        assertSeries(is_array($copy), 'Source was not duplicated');
        $createdIds[] = (int) $copy['id'];
        $numbers[] = $copy['objektnummer'];
        assertSeries((int) $copy['detailtyp_id'] === $detailtypId, 'Detail type was not copied');
        assertSeries($copy['bezeichnung'] === null, 'Description must remain empty');
        assertSeries($copy['erfassungs_status'] === 'entwurf', 'Copy is not a draft');
        assertSeries((int) $copy['standort_id'] === $standortId, 'Location was not copied');
        assertSeries((int) $copy['raum_id'] === $raumId && (int) $copy['ablage_id'] === $ablageId, 'Location cascade was not copied');
        assertSeries($copy['ablage_fach'] === 'Serie 3', 'Shelf was not copied');
        assertSeries((int) $copy['herkunftsart_id'] === $herkunftId, 'Origin was not copied');
        assertSeries($copy['herkunft_name'] === 'Serienspender', 'Origin details were not copied');
        assertSeries($copy['epoche_ids'] === [$epocheId], 'Epochs were not copied');
        assertSeries($copy['detail']['uniformart_id'] === null, 'Detail fields were copied');
        $historyCount = (int) $pdo->query(
            'SELECT COUNT(*) FROM exponat_aenderung WHERE exponat_id = ' . (int) $copy['id'] . " AND aktion = 'anlage'"
        )->fetchColumn();
        assertSeries($historyCount === 1, 'Duplicate has no unique creation history');
    }
    assertSeries(count(array_unique($numbers)) === 12, 'Series object numbers are not unique');
    assertSeries(microtime(true) - $started < 120, 'Twelve duplicates took longer than two minutes');
    assertSeries($service->loeschen($userId, (int) $source['id'], 1), 'Source soft delete failed');
    assertSeries($service->duplizieren($userId, (int) $source['id']) === null, 'Deleted source was duplicated');
} finally {
    foreach (array_reverse($createdIds) as $id) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $id]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername = :name')->execute(['name' => 'serie_' . $suffix]);
    $restore = $pdo->prepare(
        "UPDATE nummernkreis SET letzter_wert = :previous WHERE kreis = CONCAT('objekt-', YEAR(CURDATE())) "
        . 'AND letzter_wert = :consumed'
    );
    $restore->execute(['previous' => $previousNumber, 'consumed' => $previousNumber + count($createdIds)]);
}

fwrite(STDOUT, "Series capture OK: twelve unique prefilled drafts created in under two minutes\n");
