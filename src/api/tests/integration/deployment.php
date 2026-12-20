<?php
declare(strict_types=1);

require_once __DIR__ . '/../testdatenbank.php';
require_once __DIR__ . '/../../src/Deploymentpruefung.php';
museum_testlauf_pruefen();

function pruefeDeployment(bool $bedingung, string $meldung): void
{
    if (!$bedingung) { throw new RuntimeException($meldung); }
}

/** @return array{int, string} */
function deploymentBefehl(array $befehl): array
{
    // Keine MUSEUM_*-Variablen: Beim Provider kommt alles aus config/.
    $umgebung = array_filter(getenv(), static fn (string $name): bool => !str_starts_with($name, 'MUSEUM_'), ARRAY_FILTER_USE_KEY);
    $prozess = proc_open($befehl, [['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, null, $umgebung);
    $ausgabe = (string) stream_get_contents($pipes[1]);
    return [proc_close($prozess), $ausgabe];
}

$quelle = dirname(__DIR__, 3);
$skript = $quelle . '/scripts/world4you-release.sh';
$db = museum_database_config();
$pdo = museum_create_pdo($db);

// --- Schemavergleich: Der Parser muss jede Spalte des DDL finden. ---
$soll = Deploymentpruefung::sollSchema((string) file_get_contents($quelle . '/database/v2/01_ddl.sql'));
$ist = [];
foreach ($pdo->query("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c
    JOIN information_schema.TABLES t USING (TABLE_SCHEMA, TABLE_NAME)
    WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
    ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION")->fetchAll(PDO::FETCH_NUM) as [$tabelle, $spalte]) {
    $ist[$tabelle][] = $spalte;
}
ksort($soll['tabellen']);
ksort($ist);
pruefeDeployment($soll['tabellen'] === $ist && count($soll['views']) === 4, 'DDL und Datenbank weichen ab');
$pruefung = new Deploymentpruefung($quelle);
pruefeDeployment($pruefung->schema($pdo) === [], 'Vollstaendiges Schema abgelehnt');
$pdo->exec('ALTER TABLE exponat_beilage RENAME COLUMN datei_fehlt TO datei_weg');
$pdo->exec('RENAME TABLE exponat_akte TO probe_akte');
try {
    $fehler = implode('|', $pruefung->schema($pdo));
} finally {
    $pdo->exec('RENAME TABLE probe_akte TO exponat_akte');
    $pdo->exec('ALTER TABLE exponat_beilage RENAME COLUMN datei_weg TO datei_fehlt');
}
foreach (['Spalte fehlt: exponat_beilage.datei_fehlt', 'Tabelle fehlt: exponat_akte', 'ungueltig: v_exponat_detailzeile'] as $text) {
    pruefeDeployment(str_contains($fehler, $text), "Schemafehler nicht erkannt: $text");
}

// --- Ablauf auf einem nachgebauten Webspace ---
$root = sys_get_temp_dir() . '/museum-deploy-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
$sh = static fn (string ...$argumente): array => deploymentBefehl(['sh', $skript, ...$argumente]);
$ok = static function (string ...$argumente) use ($sh): void {
    [$code, $ausgabe] = $sh(...$argumente);
    pruefeDeployment($code === 0, $argumente[0] . " fehlgeschlagen: $ausgabe");
};
/** Kleines Release mit echter API und echtem DDL. */
$hochladen = static function (string $id, string $version) use ($root, $quelle): void {
    $neu = "$root/.deploy/$id/neu";
    mkdir("$neu/assets");
    mkdir("$neu/dino");
    mkdir("$neu/database/v2", 0700, true);
    mkdir("$neu/api");
    foreach (['index.html', '.htaccess', 'favicon.png', 'logo.png', "assets/$version.js", 'dino/index.html'] as $datei) {
        file_put_contents("$neu/$datei", $version);
    }
    copy("$quelle/database/v2/01_ddl.sql", "$neu/database/v2/01_ddl.sql");
    exec('cp -r ' . escapeshellarg("$quelle/api/bin") . ' ' . escapeshellarg("$quelle/api/src") . ' ' . escapeshellarg("$neu/api/"));
    $liste = '';
    foreach (['index.html', "assets/$version.js"] as $datei) { $liste .= hash_file('sha256', "$neu/$datei") . "  $datei\n"; }
    file_put_contents("$root/.deploy/$id/release.sha256", $liste);
};
$pruefen = static fn (string $id, string $umgebung): array => $sh('pruefen', $root, $id, PHP_BINARY, $umgebung);

try {
    $a = '20260101-000000-aaaaaaaa';
    pruefeDeployment($sh('vorbereiten', $root, $a, 'aktualisierung')[0] !== 0, 'Aktualisierung ohne Installation akzeptiert');
    pruefeDeployment($sh('vorbereiten', $root, '../x', 'erstinstallation')[0] !== 0, 'Ungueltige ID akzeptiert');
    $ok('vorbereiten', $root, $a, 'erstinstallation');
    pruefeDeployment(str_contains((string) file_get_contents("$root/.deploy/.htaccess"), 'Require all denied'), 'Ablage ungeschuetzt');
    $hochladen($a, 'v1');
    mkdir("$root/.deploy/$a/vorgaben/config", 0700, true);
    mkdir("$root/.deploy/$a/vorgaben/uploads");
    file_put_contents("$root/.deploy/$a/vorgaben/config/db.profile.php", "<?php return 'remote';");
    file_put_contents("$root/.deploy/$a/vorgaben/config/storage.profile.php", "<?php return 'local';");
    file_put_contents("$root/.deploy/$a/vorgaben/config/debug.php", '<?php return false;');
    file_put_contents("$root/.deploy/$a/vorgaben/uploads/.htaccess", "Require all denied\n");
    // Von Hand angelegte Dateien duerfen nie ueberschrieben werden.
    mkdir("$root/config");
    file_put_contents("$root/config/debug.php", '<?php return true;');
    $ok('grundkonfiguration', $root, $a);
    [$code, $ausgabe] = $pruefen($a, 'production');
    pruefeDeployment($code !== 0 && str_contains($ausgabe, 'db.remote.php fehlt') && str_contains($ausgabe, 'debug.php muss false'),
        "Unvollstaendige Konfiguration akzeptiert: $ausgabe");
    file_put_contents("$root/config/debug.php", '<?php return false;');
    file_put_contents("$root/config/db.remote.php", '<?php return ' . var_export($db, true) . ';');
    [$code, $ausgabe] = $pruefen($a, 'production');
    pruefeDeployment($code === 0, "Gueltige Installation abgelehnt: $ausgabe");
    // Ohne Serverprofil gilt production, mit staging-Profil umgekehrt.
    pruefeDeployment($pruefen($a, 'staging')[0] !== 0, 'Falsche Betriebsart (staging) akzeptiert');
    file_put_contents("$root/config/system.profile.php", "<?php return ['environment' => 'staging', 'allow_system_reset' => true];");
    [$code, $ausgabe] = $pruefen($a, 'production');
    pruefeDeployment($code !== 0 && str_contains($ausgabe, 'Betriebsart passt nicht'), 'Produktion auf Staging-Server akzeptiert');
    unlink("$root/config/system.profile.php");
    unlink("$root/uploads/.htaccess");
    pruefeDeployment($pruefen($a, 'production')[0] !== 0, 'Fehlende Upload-Sperre akzeptiert');
    file_put_contents("$root/uploads/.htaccess", "Require all denied\n");
    file_put_contents("$root/.deploy/$a/neu/index.html", 'abgeschnitten');
    pruefeDeployment(str_contains($pruefen($a, 'production')[1], 'beschaedigt: index.html'), 'Beschaedigter Upload akzeptiert');
    file_put_contents("$root/.deploy/$a/neu/index.html", 'v1');
    pruefeDeployment(!is_link("$root/.deploy/$a/neu/config") && !is_link("$root/.deploy/$a/neu/uploads"), 'Verlinkung blieb bestehen');
    $ok('aktivieren', $root, $a);
    $ok('abschliessen', $root, $a);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v1', 'Erstinstallation nicht aktiv');
    pruefeDeployment($sh('vorbereiten', $root, $a, 'erstinstallation')[0] !== 0, 'Erstinstallation ueber Bestand akzeptiert');

    // Aktualisierung: Altdateien verschwinden, junge Assets bleiben fuer offene Fenster.
    file_put_contents("$root/api/entfernt.php", 'alt');
    file_put_contents("$root/assets/uralt.js", 'alt');
    touch("$root/assets/uralt.js", time() - 30 * 86400);
    $b = '20260102-000000-bbbbbbbb';
    $ok('vorbereiten', $root, $b, 'aktualisierung');
    $hochladen($b, 'v2');
    $ok('aktivieren', $root, $b);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v2' && !file_exists("$root/api/entfernt.php")
        && is_file("$root/assets/v1.js") && is_file("$root/assets/v2.js") && !file_exists("$root/assets/uralt.js"),
        'Umschalten fehlerhaft');
    pruefeDeployment(is_file("$root/config/db.remote.php") && is_file("$root/uploads/.htaccess"), 'Konfiguration beruehrt');
    pruefeDeployment($sh('verwerfen', $root, $b)[0] !== 0 && is_file("$root/.deploy/$b/alt/index.html"), 'Vorversion geloescht');
    $ok('zurueck', $root, $b);
    $ok('zurueck', $root, $b);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v1' && is_file("$root/api/entfernt.php")
        && file_get_contents("$root/.deploy/$b/neu/index.html") === 'v2', 'Rollback fehlerhaft');
    $ok('verwerfen', $root, $b);

    // Abbruch mitten im Umschalten: mv scheitert, sobald dino/ an der Reihe ist.
    $c = '20260103-000000-cccccccc';
    $ok('vorbereiten', $root, $c, 'aktualisierung');
    $hochladen($c, 'v3');
    mkdir("$root/mv-bin");
    file_put_contents("$root/mv-bin/mv", "#!/bin/sh\ncase \"\$1\" in */neu/dino) exit 1;; esac\nexec /bin/mv \"\$@\"\n");
    chmod("$root/mv-bin/mv", 0700);
    [$code] = deploymentBefehl(['env', "PATH=$root/mv-bin:" . getenv('PATH'), 'sh', $skript, 'aktivieren', $root, $c]);
    pruefeDeployment($code !== 0, 'Abbruch wurde nicht gemeldet');
    foreach (['index.html', 'dino/index.html'] as $datei) {
        pruefeDeployment(file_get_contents("$root/$datei") === 'v1', "Abbruch liess $datei im falschen Stand");
    }
    pruefeDeployment(is_file("$root/api/entfernt.php") && !is_file("$root/assets/v3.js"), 'Abbruch liess einen Mischstand');
    $ok('verwerfen', $root, $c);
} finally {
    museum_test_verzeichnis_leeren($root);
}
fwrite(STDOUT, "Deployment checks passed\n");
