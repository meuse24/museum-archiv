<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/KatalogRepository.php';
require_once __DIR__ . '/../../src/KatalogVerwaltungService.php';

function assertKatalogverwaltung(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertKatalogverwaltung($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$verwaltung = new KatalogVerwaltungService($pdo);
$lesen = new KatalogRepository($pdo);
$suffix = bin2hex(random_bytes(5));

try {
    $verwaltung->anlegen('erfasser', 'standorte', [
        'code' => 'test_' . $suffix,
        'bezeichnung' => 'Nicht erlaubt',
    ]);
    throw new RuntimeException('Erfasser was allowed to mutate a catalog');
} catch (KatalogBerechtigungException) {
}

$pdo->beginTransaction();
try {
    $frastanz = (int) $pdo->query("SELECT id FROM katalog_standort WHERE code = 'st_frastanz'")->fetchColumn();
    $daten = ['bezeichnung' => 'Ausstellungsraum', 'parent_id' => $frastanz];
    $ausstellung = $verwaltung->anlegen('admin', 'raeume', $daten);
    assertKatalogverwaltung($ausstellung['code'] === 'st_frastanz__ausstellungsraum', 'Standort fehlt im Raumcode');
    $verwaltung->anlegen('admin', 'raeume', ['parent_id' => $frastanz, 'bezeichnung' => 'Depot', 'nur_neu' => true]);
    $tasche = $verwaltung->anlegen('admin', 'ausruestungsarten', [
        'bezeichnung' => 'Spezialtaschen', 'hat_unterart' => true, 'nur_neu' => true,
    ]);
    $arten = array_column($lesen->flach('ausruestungsarten'), 'hat_unterart', 'id');
    assertKatalogverwaltung($tasche['hat_unterart'] === 1 && (int) $arten[$tasche['id']] === 1, 'Taschenart fehlt');
    $regal = $verwaltung->anlegen('admin', 'ablagen', [
        'bezeichnung' => 'Büro / Große KÄSTEN – Öl', 'parent_id' => (int) $ausstellung['id'],
    ]);
    assertKatalogverwaltung($regal['code'] === 'st_frastanz__ausstellungsraum__buero_grosse_kaesten_oel', 'Umschrift oder Hierarchie falsch');
    $neu = $verwaltung->aktualisieren('admin', 'raeume', (int) $ausstellung['id'], ['bezeichnung' => 'Saal']);
    assertKatalogverwaltung($neu['code'] === $ausstellung['code'], 'Umbenennen hat den Code verändert');
    $verwaltung->stilllegen('admin', 'raeume', (int) $ausstellung['id']);
    try {
        $verwaltung->anlegen('admin', 'raeume', ['parent_id' => $frastanz, 'bezeichnung' => 'saal', 'nur_neu' => true]);
        throw new RuntimeException('Stillgelegtes Duplikat über die Schnellanlage angelegt');
    } catch (KatalogDuplikatException) {
    }
    foreach ([2, 3] as $nr) {
        $weiterer = $verwaltung->anlegen('admin', 'raeume', $daten);
        assertKatalogverwaltung($weiterer['code'] === $ausstellung['code'] . '_' . $nr, 'Nummerierung falsch');
    }
    $lang = ['bezeichnung' => str_repeat('Ä', 150)];
    $lang1 = $verwaltung->anlegen('admin', 'standorte', $lang);
    $lang2 = $verwaltung->anlegen('admin', 'standorte', $lang);
    assertKatalogverwaltung(strlen($lang1['code']) === 60 && strlen($lang2['code']) === 60
        && str_ends_with($lang2['code'], '_2'), 'Code zu lang oder Zusatz abgeschnitten');
    $kind = $verwaltung->anlegen('admin', 'raeume', ['bezeichnung' => 'Archiv', 'parent_id' => (int) $lang1['id']]);
    assertKatalogverwaltung(str_ends_with($kind['code'], '__archiv'), 'Langer Standort verdrängt Raumnamen');

    $typ = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_uniform'")->fetchColumn();
    foreach (['zuordnungen', 'epochen', 'verfuegbarkeiten', 'herkunftsarten', 'zustaende', 'zustandsanmerkungen',
        'schaetzer', 'verwendungsgruppen', 'dienstgrade', 'abzeichenarten', 'abzeichenmaterialien', 'uniformarten',
        'abzeichentraeger', 'ausruestungsarten', 'taschenarten', 'waffenarten', 'inventararten', 'sachzuordnungen',
        'dienststellen', 'darstellungen', 'datentraegerarten'] as $name) {
        $eingabe = ['bezeichnung' => 'Ä & ß'];
        if ($name === 'uniformarten') { $eingabe['parent_id'] = $typ; }
        $eintrag = $verwaltung->anlegen('admin', $name, $eingabe);
        assertKatalogverwaltung(str_ends_with($eintrag['code'], 'ae_ss'), "Code für $name falsch");
    }

    $standort = $verwaltung->anlegen('admin', 'standorte', [
        'code' => 'test_st_' . $suffix,
        'bezeichnung' => 'Teststandort',
        'sortierung' => 321,
    ]);
    assertKatalogverwaltung($standort['bezeichnung'] === 'Teststandort', 'Location creation failed');
    assertKatalogverwaltung($standort['code'] === 'test_st_' . $suffix, 'Vorgegebener API-Code geändert');

    $raum = $verwaltung->anlegen('admin', 'raeume', [
        'code' => 'test_ra_' . $suffix,
        'bezeichnung' => 'Testraum',
        'parent_id' => (int) $standort['id'],
    ]);
    $ablage = $verwaltung->anlegen('admin', 'ablagen', [
        'code' => 'test_ab_' . $suffix,
        'bezeichnung' => 'Testablage',
        'parent_id' => (int) $raum['id'],
    ]);
    assertKatalogverwaltung((int) $ablage['active'] === 1, 'Nested catalog creation failed');

    $updated = $verwaltung->aktualisieren('admin', 'standorte', (int) $standort['id'], [
        'bezeichnung' => 'Umbenannter Standort',
        'sortierung' => -25,
    ]);
    assertKatalogverwaltung($updated !== null, 'Location update returned no row');
    assertKatalogverwaltung($updated['bezeichnung'] === 'Umbenannter Standort', 'Rename failed');
    assertKatalogverwaltung((int) $updated['sortierung'] === -25, 'Sorting update failed');

    assertKatalogverwaltung(
        $verwaltung->stilllegen('admin', 'standorte', (int) $standort['id']),
        'Deactivation failed'
    );
    $visibleIds = array_map('intval', array_column($lesen->flach('standorte'), 'id'));
    assertKatalogverwaltung(
        !in_array((int) $standort['id'], $visibleIds, true),
        'Inactive location remains in read API'
    );

    $stillStored = $pdo->prepare('SELECT COUNT(*) FROM katalog_standort WHERE id = :id AND deleted_at IS NULL');
    $stillStored->execute(['id' => $standort['id']]);
    assertKatalogverwaltung((int) $stillStored->fetchColumn() === 1, 'Deactivation deleted the value');
    $adminRows = $verwaltung->auflisten('admin', 'standorte');
    $adminRow = array_values(array_filter(
        $adminRows,
        static fn (array $row): bool => (int) $row['id'] === (int) $standort['id']
    ));
    assertKatalogverwaltung(count($adminRow) === 1, 'Inactive value is missing from administration list');
    assertKatalogverwaltung((int) $adminRow[0]['active'] === 0, 'Administration list hides inactive state');

    try {
        $verwaltung->anlegen('admin', 'raeume', [
            'code' => 'test_blocked_' . $suffix,
            'bezeichnung' => 'Darf nicht entstehen',
            'parent_id' => (int) $standort['id'],
        ]);
        throw new RuntimeException('Child was created below an inactive parent');
    } catch (KatalogValidierungException) {
    }

    assertKatalogverwaltung($verwaltung->stilllegen('admin', 'raeume', (int) $raum['id']), 'Room deactivation failed');
    try {
        $verwaltung->aktualisieren('admin', 'raeume', (int) $raum['id'], ['active' => true]);
        throw new RuntimeException('Child was reactivated below an inactive parent');
    } catch (KatalogValidierungException) {
    }

    $reactivated = $verwaltung->aktualisieren('admin', 'standorte', (int) $standort['id'], ['active' => true]);
    assertKatalogverwaltung($reactivated !== null && (int) $reactivated['active'] === 1, 'Reactivation failed');
    $roomReactivated = $verwaltung->aktualisieren('admin', 'raeume', (int) $raum['id'], ['active' => true]);
    assertKatalogverwaltung($roomReactivated !== null && (int) $roomReactivated['active'] === 1, 'Child reactivation failed');
} finally {
    $pdo->rollBack();
}

fwrite(STDOUT, "Catalog administration OK: authorization, create, rename, sort and deactivate\n");
