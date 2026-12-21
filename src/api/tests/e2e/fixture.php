<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/../testdatenbank.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const MUSEUM_E2E_USERNAME = 'playwright_e2e';
const MUSEUM_E2E_EMAIL = 'playwright-e2e@example.invalid';

function museum_e2e_cleanup(PDO $pdo): void
{
    $ids = $pdo->query(
        "SELECT id FROM benutzer WHERE benutzername LIKE 'playwright\\_e2e%' ESCAPE '\\\\' FOR UPDATE"
    )->fetchAll(PDO::FETCH_COLUMN);

    $where = "anmerkung LIKE '[PLAYWRIGHT-E2E]%'";
    $params = [];
    if ($ids !== []) {
        $platzhalter = implode(',', array_fill(0, count($ids), '?'));
        // updated_by ist absichtlich kein Kriterium: Ein spaeterer Test darf
        // einen bestehenden Museumsdatensatz bearbeiten, ohne dass das
        // Fixture diesen beim Aufraeumen hart loescht.
        $where .= " OR created_by IN ($platzhalter)";
        $params = array_map('intval', $ids);
    }

    $exponate = $pdo->prepare("SELECT id FROM exponat WHERE $where FOR UPDATE");
    $exponate->execute($params);
    $exponatIds = array_map('intval', $exponate->fetchAll(PDO::FETCH_COLUMN));
    if ($exponatIds !== []) {
        $exponatPlatzhalter = implode(',', array_fill(0, count($exponatIds), '?'));
        $beilagen = $pdo->prepare(
            "SELECT CONCAT(relativer_pfad, dateiname) FROM exponat_beilage WHERE exponat_id IN ($exponatPlatzhalter)"
        );
        $beilagen->execute($exponatIds);
        $storage = museum_storage(museum_project_root(dirname(__DIR__, 4)));
        foreach ($beilagen->fetchAll(PDO::FETCH_COLUMN) as $pfad) {
            $storage->delete((string) $pfad);
        }
        $pdo->prepare("DELETE FROM exponat WHERE id IN ($exponatPlatzhalter)")->execute($exponatIds);
    }

    // Die UI loescht Benutzer nur logisch. Das Fixture entfernt alle eigens
    // praefigierten Konten hart, damit auch ein Browserabbruch folgenlos ist.
    $pdo->exec("DELETE FROM benutzer WHERE benutzername LIKE 'playwright\\_e2e%' ESCAPE '\\\\'");

    // Abhaengige Kataloge muessen von unten nach oben entfernt werden.
    // Automatische Codes können mit dem Elterncode beginnen. Die Markierung
    // steht deshalb auch in der Bezeichnung der Testdaten.
    foreach (['katalog_ablage', 'katalog_raum', 'katalog_standort', 'katalog_zustand',
        'katalog_schaetzer', 'katalog_ausruestungsart', 'katalog_taschenart', 'katalog_epoche',
        'katalog_zustandsanmerkung', 'katalog_uniformart'] as $tabelle) {
        $pdo->exec("DELETE FROM $tabelle WHERE bezeichnung LIKE '[E2E]%' OR code LIKE 'e2e\\_%' ESCAPE '\\\\'");
    }
}

$aktion = $argv[1] ?? '';
if (!in_array($aktion, ['prepare', 'cleanup'], true)) {
    fwrite(STDERR, "Aufruf: php fixture.php prepare|cleanup\n");
    exit(2);
}

// Die Browser-Suite arbeitet nie mit der Entwicklungsdatenbank. Das Backend
// muss mit docker-compose.e2e.yml laufen, das Datenbank und Ablage umlenkt.
$config = museum_database_config();
$wurzel = (string) getenv('MUSEUM_PROJECT_ROOT');
if ($config['name'] !== MUSEUM_E2E_DB || $wurzel === '') {
    fwrite(STDERR, 'E2E-Fixture verweigert Datenbank ' . $config['name'] . '; erwartet wird ' . MUSEUM_E2E_DB
        . ". Backend mit docker-compose.e2e.yml starten (siehe src/scripts/run-e2e.ps1).\n");
    exit(2);
}

if ($aktion === 'prepare') {
    // Jeder Lauf beginnt mit Grunddaten und leerer Ablage, unabhängig vom Vorlauf.
    $rootPasswort = trim((string) getenv('MUSEUM_TEST_DB_ROOT_PASS'));
    if ($rootPasswort === '') {
        fwrite(STDERR, "E2E-Fixture braucht MUSEUM_TEST_DB_ROOT_PASS, um die Testdatenbank aufzubauen.\n");
        exit(2);
    }
    try {
        museum_testlauf_vorbereiten($rootPasswort, MUSEUM_E2E_DB, $wurzel);
    } catch (Throwable $fehler) {
        fwrite(STDERR, 'E2E-Testdatenbank konnte nicht aufgebaut werden: ' . $fehler->getMessage() . PHP_EOL);
        exit(1);
    }
}

$pdo = museum_create_pdo($config);
$pdo->beginTransaction();
try {
    museum_e2e_cleanup($pdo);

    if ($aktion === 'prepare') {
        $passwort = 'E2E-' . bin2hex(random_bytes(12));
        $stmt = $pdo->prepare(
            'INSERT INTO benutzer '
            . '(benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle, aktiv) '
            . "VALUES (:username, :password_hash, :email, CURRENT_TIMESTAMP, 'Playwright E2E', 'admin', 1)"
        );
        $stmt->execute([
            'username' => MUSEUM_E2E_USERNAME,
            'password_hash' => museum_auth_hash_password($passwort),
            'email' => MUSEUM_E2E_EMAIL,
        ]);
        $pdo->commit();
        fwrite(STDOUT, json_encode([
            'username' => MUSEUM_E2E_USERNAME,
            'password' => $passwort,
        ], JSON_THROW_ON_ERROR) . PHP_EOL);
        exit(0);
    }

    $pdo->commit();
    fwrite(STDOUT, "Playwright-E2E-Fixture bereinigt.\n");
} catch (Throwable $fehler) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'E2E-Fixture fehlgeschlagen: ' . $fehler->getMessage() . PHP_EOL);
    exit(1);
}
