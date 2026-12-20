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
$ist = Deploymentpruefung::istSchema($pdo);
foreach ([&$soll, &$ist] as &$schema) {
    ksort($schema['tabellen']);
    foreach (['views', 'primaer', 'eindeutig', 'fremdschluessel'] as $teil) { sort($schema[$teil]); }
}
unset($schema);
foreach ($soll as $teil => $werte) {
    pruefeDeployment($werte !== [] && $werte === $ist[$teil], "DDL und Datenbank weichen ab: $teil");
}
$pruefung = new Deploymentpruefung($quelle);
pruefeDeployment($pruefung->schema($pdo) === [] && $pruefung->hinweise === [], 'Vollstaendiges Schema abgelehnt');
// Ohne CASCADE scheitert jeder Reset, ein breiteres Feld darf den Rollback dagegen nicht verhindern.
$pdo->exec('ALTER TABLE exponat_epoche DROP FOREIGN KEY fk_ee_exponat');
$pdo->exec('ALTER TABLE exponat_epoche ADD CONSTRAINT fk_ee_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id)');
$pdo->exec('ALTER TABLE katalog_raum DROP INDEX uq_raum_code');
$pdo->exec('ALTER TABLE exponat_darstellung DROP PRIMARY KEY, ADD KEY idx_probe (exponat_id)');
$pdo->exec('ALTER TABLE exponat MODIFY modell VARCHAR(300) NULL');
try {
    $fehler = implode('|', $pruefung->schema($pdo));
} finally {
    $pdo->exec('ALTER TABLE exponat MODIFY modell VARCHAR(255) NULL');
    $pdo->exec('ALTER TABLE exponat_darstellung ADD PRIMARY KEY (exponat_id, darstellung_id), DROP KEY idx_probe');
    $pdo->exec('ALTER TABLE katalog_raum ADD UNIQUE KEY uq_raum_code (code)');
    $pdo->exec('ALTER TABLE exponat_epoche DROP FOREIGN KEY fk_ee_exponat');
    $pdo->exec('ALTER TABLE exponat_epoche ADD CONSTRAINT fk_ee_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE');
}
pruefeDeployment($fehler === 'Primaerschluessel fehlt: exponat_darstellung(exponat_id,darstellung_id)|Eindeutiger Index fehlt: katalog_raum(code)|Fremdschluessel fehlt: exponat_epoche.exponat_id -> exponat.id CASCADE'
    && count($pruefung->hinweise) === 1 && str_contains($pruefung->hinweise[0], 'exponat.modell'), "Strukturfehler falsch bewertet: $fehler");

// --- PHP-Erweiterungen ---
$ohne = static fn (string $fehlend): callable => static fn (string $name): bool => $name !== $fehlend;
pruefeDeployment($pruefung->php('staging') === [], 'Vollstaendiges PHP abgelehnt');
pruefeDeployment($pruefung->php('production', $ohne('mbstring')) !== [], 'Fehlendes mbstring akzeptiert');
pruefeDeployment($pruefung->php('staging', $ohne('gd')) !== [], 'Fehlendes gd im Testbetrieb akzeptiert');
pruefeDeployment($pruefung->php('production', $ohne('gd')) === [] && str_contains(end($pruefung->hinweise), 'gd'),
    'Fehlendes gd im Echtbetrieb falsch bewertet');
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
/** Ein Aufruf des Deployment-Skripts. Alle Schritte eines Aufrufs tragen dieselbe Vorgangs-ID. */
$vorgang = static fn (string $vorgangsId, string $aktion, string $wurzel, string $id, string ...$rest): array
    => deploymentBefehl(['sh', $skript, $aktion, $wurzel, $id, $vorgangsId, ...$rest]);
$sh = static fn (string $aktion, string $wurzel, string $id, string ...$rest): array
    => $vorgang(substr($id, -8), $aktion, $wurzel, $id, ...$rest);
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
    [$code, $ausgabe] = $sh('rollback-vorbereiten', $root, $a);
    pruefeDeployment($code !== 0 && str_contains($ausgabe, 'Keine Vorversion') && is_file("$root/index.html")
        && !file_exists("$root/.deploy/sperre"), 'Rollback nach Erstinstallation akzeptiert');
    pruefeDeployment(file_get_contents("$root/index.html") === 'v1', 'Erstinstallation nicht aktiv');
    pruefeDeployment($sh('vorbereiten', $root, $a, 'erstinstallation')[0] !== 0, 'Erstinstallation ueber Bestand akzeptiert');

    // Aktualisierung: Altdateien verschwinden, junge Assets bleiben fuer offene Fenster.
    file_put_contents("$root/api/entfernt.php", 'alt');
    file_put_contents("$root/assets/uralt.js", 'alt');
    touch("$root/assets/uralt.js", time() - 30 * 86400);
    $b = '20260102-000000-bbbbbbbb';
    $ok('vorbereiten', $root, $b, 'aktualisierung');
    // Ein zweites Deployment bekommt die Sperre nicht und laesst das erste unberuehrt.
    $x = '20260102-000000-eeeeeeee';
    [$code, $ausgabe] = $sh('vorbereiten', $root, $x, 'aktualisierung');
    pruefeDeployment($code !== 0 && str_contains($ausgabe, $b) && !file_exists("$root/.deploy/$x")
        && file_get_contents("$root/.deploy/sperre") === "$b bbbbbbbb\n", 'Paralleles Deployment akzeptiert');
    foreach (['aktivieren', 'abschliessen', 'verwerfen', 'zurueck', 'freigeben'] as $aktion) {
        pruefeDeployment($sh($aktion, $root, $x)[0] !== 0, "$aktion ohne Sperre akzeptiert");
    }
    // Halb hochgeladen: Rueckschalten darf die laufende Anwendung nicht wegschieben.
    $ok('zurueck', $root, $b);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v1', 'Rueckschalten ohne Umschalten verschob die Anwendung');
    $hochladen($b, 'v2');
    $ok('aktivieren', $root, $b);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v2' && !file_exists("$root/api/entfernt.php")
        && is_file("$root/assets/v1.js") && is_file("$root/assets/v2.js") && !file_exists("$root/assets/uralt.js"),
        'Umschalten fehlerhaft');
    pruefeDeployment(is_file("$root/config/db.remote.php") && is_file("$root/uploads/.htaccess"), 'Konfiguration beruehrt');
    pruefeDeployment($sh('verwerfen', $root, $b)[0] !== 0 && is_file("$root/.deploy/$b/alt/index.html"), 'Vorversion geloescht');
    $ok('abschliessen', $root, $b);
    $ok('rollback-vorbereiten', $root, $b);
    $ok('vorversion-pruefen', $root, $b, PHP_BINARY, 'production');
    pruefeDeployment($sh('vorversion-pruefen', $root, $b, PHP_BINARY, 'staging')[0] !== 0
        && file_get_contents("$root/index.html") === 'v2', 'Unpassende Vorversion akzeptiert');
    // Vorversion faellt durch: bisheriges Release wieder aktivieren, Rollback bleibt moeglich.
    $ok('zurueck', $root, $b);
    $ok('aktivieren', $root, $b);
    $ok('freigeben', $root, $b);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v2' && !file_exists("$root/.deploy/sperre"), 'Reaktivierung fehlerhaft');
    $ok('rollback-vorbereiten', $root, $b);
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
    [$code] = deploymentBefehl(['env', "PATH=$root/mv-bin:" . getenv('PATH'), 'sh', $skript, 'aktivieren', $root, $c, 'cccccccc']);
    pruefeDeployment($code !== 0, 'Abbruch wurde nicht gemeldet');
    foreach (['index.html', 'dino/index.html'] as $datei) {
        pruefeDeployment(file_get_contents("$root/$datei") === 'v1', "Abbruch liess $datei im falschen Stand");
    }
    pruefeDeployment(is_file("$root/api/entfernt.php") && !is_file("$root/assets/v3.js"), 'Abbruch liess einen Mischstand');
    // Harter Abbruch (SIGKILL) beim selben Schritt, danach -Unlock.
    file_put_contents("$root/mv-bin/mv", "#!/bin/sh\ncase \"\$1\" in */neu/dino) kill -9 \$PPID; exit 1;; esac\nexec /bin/mv \"\$@\"\n");
    deploymentBefehl(['env', "PATH=$root/mv-bin:" . getenv('PATH'), 'sh', $skript, 'aktivieren', $root, $c, 'cccccccc']);
    pruefeDeployment(!file_exists("$root/dino") && is_file("$root/.deploy/sperre"), 'Harter Abbruch nicht nachgestellt');
    $ok('freigeben', $root, $c);
    pruefeDeployment(file_get_contents("$root/dino/index.html") === 'v1' && is_file("$root/api/entfernt.php")
        && !file_exists("$root/.deploy/$c") && !file_exists("$root/.deploy/sperre"), 'Freigabe liess einen Mischstand');

    // Rollback desselben Releases durch einen zweiten Aufruf: waehrend der Abnahme und parallel.
    $d = '20260104-000000-dddddddd';
    $ok('vorbereiten', $root, $d, 'aktualisierung');
    $hochladen($d, 'v4');
    $ok('aktivieren', $root, $d);
    pruefeDeployment($vorgang('1111', 'rollback-vorbereiten', $root, $d)[0] !== 0, 'Rollback waehrend der Abnahme akzeptiert');
    $ok('abschliessen', $root, $d);
    $ok('rollback-vorbereiten', $root, $d);
    foreach (['rollback-vorbereiten', 'zurueck', 'verwerfen'] as $aktion) {
        pruefeDeployment($vorgang('2222', $aktion, $root, $d)[0] !== 0, "Paralleler Aufruf akzeptiert: $aktion");
    }
    pruefeDeployment(file_get_contents("$root/index.html") === 'v4'
        && file_get_contents("$root/.deploy/sperre") === "$d dddddddd\n", 'Paralleler Rollback hat eingegriffen');

    // Vorversion ohne eigenes Pruefskript: Das aktive Release prueft ihr DDL.
    unlink("$root/.deploy/$d/alt/api/bin/deployment-check.php");
    $ok('vorversion-pruefen', $root, $d, PHP_BINARY, 'production');
    $ddl = "$root/.deploy/$d/alt/database/v2/01_ddl.sql";
    file_put_contents($ddl, "CREATE TABLE nur_alt (\n  id INT NOT NULL PRIMARY KEY\n) ENGINE=InnoDB;\n", FILE_APPEND);
    [$code, $ausgabe] = $sh('vorversion-pruefen', $root, $d, PHP_BINARY, 'production');
    pruefeDeployment($code !== 0 && str_contains($ausgabe, 'nur_alt'), 'Unpassendes Schema der Vorversion akzeptiert');
    unlink($ddl);
    pruefeDeployment($sh('vorversion-pruefen', $root, $d, PHP_BINARY, 'production')[0] !== 0, 'Nicht pruefbare Vorversion akzeptiert');

    // Harter Abbruch mitten im Rollback: -Unlock fuehrt ihn zu Ende.
    file_put_contents("$root/mv-bin/mv", "#!/bin/sh\ncase \"\$2\" in */neu/dino) kill -9 \$PPID; exit 1;; esac\nexec /bin/mv \"\$@\"\n");
    deploymentBefehl(['env', "PATH=$root/mv-bin:" . getenv('PATH'), 'sh', $skript, 'zurueck', $root, $d, 'dddddddd']);
    pruefeDeployment(file_get_contents("$root/index.html") === 'v4' && is_file("$root/api/entfernt.php"), 'Mischstand nicht nachgestellt');
    [$code, $ausgabe] = $vorgang('3333', 'freigeben', $root, $d);
    pruefeDeployment($code === 0 && str_contains($ausgabe, 'Vorversion ist aktiv'), "Freigabe fehlgeschlagen: $ausgabe");
    foreach (['index.html', 'dino/index.html', 'favicon.png'] as $datei) {
        pruefeDeployment(file_get_contents("$root/$datei") === 'v1', "Abgebrochener Rollback liess $datei im falschen Stand");
    }
    pruefeDeployment(!file_exists("$root/assets/v4.js") && !file_exists("$root/.deploy/$d") && !file_exists("$root/.deploy/sperre"),
        'Abgebrochener Rollback nicht aufgeraeumt');
} finally {
    museum_test_verzeichnis_leeren($root);
}
fwrite(STDOUT, "Deployment checks passed\n");
