<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/KatalogZusammenfuehrenService.php';

require_once __DIR__ . '/../../src/ExponatService.php';

function assertMerge(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertMerge($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$service = new KatalogZusammenfuehrenService($pdo);
$suffix = bin2hex(random_bytes(5));

try {
    $service->zusammenfuehren('erfasser', 'zustaende', 1, 2);
    throw new RuntimeException('Erfasser was allowed to merge catalog values');
} catch (KatalogBerechtigungException) {
}

$pdo->beginTransaction();
try {
    $insertCatalog = $pdo->prepare(
        'INSERT INTO katalog_zustand (code, bezeichnung) VALUES (:code, :bezeichnung)'
    );
    $insertCatalog->execute(['code' => 'test_src_' . $suffix, 'bezeichnung' => 'Quelle']);
    $sourceId = (int) $pdo->lastInsertId();
    $insertCatalog->execute(['code' => 'test_dst_' . $suffix, 'bezeichnung' => 'Ziel']);
    $targetId = (int) $pdo->lastInsertId();

    $zuordnungId = (int) $pdo->query("SELECT id FROM katalog_zuordnung WHERE code = 'fahrzeuge'")->fetchColumn();
    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_fahrzeug'")->fetchColumn();
    $insertExponat = $pdo->prepare(
        'INSERT INTO exponat (objektnummer, zuordnung_id, detailtyp_id, zustand_id) '
        . 'VALUES (:objektnummer, :zuordnung_id, :detailtyp_id, :zustand_id)'
    );
    $exponatIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $insertExponat->execute([
            'objektnummer' => 'MERGE-' . $suffix . '-' . $i,
            'zuordnung_id' => $zuordnungId,
            'detailtyp_id' => $detailtypId,
            'zustand_id' => $sourceId,
        ]);
        $exponatIds[] = (int) $pdo->lastInsertId();
    }

    $result = $service->zusammenfuehren('admin', 'zustaende', $sourceId, $targetId);
    assertMerge($result['references_moved'] === 5, 'Expected exactly five moved references');

    $exponate = new ExponatService($pdo);
    foreach ([1 => ExponatKonfliktException::class, 2 => ExponatValidierungException::class] as $version => $fehler) {
        try {
            $exponate->aktualisieren(1, $exponatIds[0], ['version' => $version, 'zustand_id' => $sourceId]);
            throw new RuntimeException('Merged reference was restored');
        } catch (ExponatKonfliktException|ExponatValidierungException $e) {
            assertMerge($e instanceof $fehler, 'Wrong exception after catalog merge');
        }
    }

    $targetCount = $pdo->prepare('SELECT COUNT(*) FROM exponat WHERE zustand_id = :target_id');
    $targetCount->execute(['target_id' => $targetId]);
    assertMerge((int) $targetCount->fetchColumn() === 5, 'Not all references point to the target');

    $sourceActive = $pdo->prepare('SELECT aktiv FROM katalog_zustand WHERE id = :source_id');
    $sourceActive->execute(['source_id' => $sourceId]);
    assertMerge((int) $sourceActive->fetchColumn() === 0, 'Source catalog value remains active');

    $insertNote = $pdo->prepare(
        'INSERT INTO katalog_zustandsanmerkung (code, bezeichnung) VALUES (:code, :bezeichnung)'
    );
    $insertNote->execute(['code' => 'test_note_src_' . $suffix, 'bezeichnung' => 'Notiz Quelle']);
    $noteSource = (int) $pdo->lastInsertId();
    $insertNote->execute(['code' => 'test_note_dst_' . $suffix, 'bezeichnung' => 'Notiz Ziel']);
    $noteTarget = (int) $pdo->lastInsertId();
    $link = $pdo->prepare(
        'INSERT INTO exponat_zustandsanmerkung (exponat_id, zustandsanmerkung_id) VALUES (:exponat_id, :note_id)'
    );
    $link->execute(['exponat_id' => $exponatIds[0], 'note_id' => $noteSource]);
    $link->execute(['exponat_id' => $exponatIds[0], 'note_id' => $noteTarget]);
    $service->zusammenfuehren('admin', 'zustandsanmerkungen', $noteSource, $noteTarget);

    assertMerge((int) $pdo->query('SELECT version FROM exponat WHERE id = ' . $exponatIds[0])->fetchColumn() === 3,
        'm:n merge did not bump version exactly once');
    $linkCount = $pdo->prepare(
        'SELECT COUNT(*) FROM exponat_zustandsanmerkung '
        . 'WHERE exponat_id = :exponat_id AND zustandsanmerkung_id = :note_id'
    );
    $linkCount->execute(['exponat_id' => $exponatIds[0], 'note_id' => $noteTarget]);
    assertMerge((int) $linkCount->fetchColumn() === 1, 'm:n collision was not collapsed');

    $placeA = (int) $pdo->query("SELECT id FROM katalog_standort WHERE code = 'st_bregenz'")->fetchColumn();
    $placeB = (int) $pdo->query("SELECT id FROM katalog_standort WHERE code = 'st_feldkirch'")->fetchColumn();
    $roomA = (int) $pdo->query("SELECT id FROM katalog_raum WHERE standort_id = $placeA ORDER BY id LIMIT 1")->fetchColumn();
    $roomB = (int) $pdo->query("SELECT id FROM katalog_raum WHERE standort_id = $placeB ORDER BY id LIMIT 1")->fetchColumn();
    try {
        $service->zusammenfuehren('admin', 'raeume', $roomA, $roomB);
        throw new RuntimeException('Rooms from different locations were merged');
    } catch (KatalogValidierungException) {
    }

    $ids = implode(',', array_map('intval', $exponatIds));
    $errors = (int) $pdo->query(
        'SELECT COUNT(*) FROM v_exponat_konsistenz WHERE exponat_id IN (' . $ids . ')'
    )->fetchColumn();
    assertMerge($errors === 0, 'Merged exhibits violate v_exponat_konsistenz');
} finally {
    $pdo->rollBack();
}

fwrite(STDOUT, "Catalog merge OK: five references, m:n collision and hierarchy guard\n");
