<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Systemprofil.php';

$root = sys_get_temp_dir() . '/museum-profil-' . bin2hex(random_bytes(6));
mkdir($root . '/web/archiv', 0700, true);
mkdir($root . '/backup', 0700);
try {
    $profil = [
        'environment' => 'staging', 'allow_system_reset' => true, 'allow_demo_data' => false,
        'require_backup' => true, 'backup_root' => $root . '/backup',
    ];
    $pruefen = static function (array $werte, bool $lokal = false) use ($root, $profil): Systemprofil {
        return Systemprofil::auswerten($werte + $profil, $lokal, $root . '/web/archiv', $root . '/web');
    };
    foreach ([
        ['environment' => 'production'], ['environment' => 'falsch'], ['environment' => 'development'],
        ['allow_system_reset' => false], ['require_backup' => false],
        ['backup_root' => $root . '/web'], ['backup_root' => $root . '/web/archiv'],
    ] as $verboten) {
        if ($pruefen($verboten)->sicherungsordner !== null) {
            throw new RuntimeException('Unsicheres Profil akzeptiert');
        }
    }
    if ($pruefen([])->demo || $pruefen([])->sicherungsordner !== $root . '/backup/systeminitialisierung'
        || !$pruefen(['allow_demo_data' => true])->demo
        || !$pruefen(['environment' => 'development'], true)->sicherungsordner) {
        throw new RuntimeException('Profilfreigabe fehlerhaft');
    }
} finally {
    rmdir($root . '/web/archiv');
    rmdir($root . '/web');
    rmdir($root . '/backup');
    rmdir($root);
}

// Beim Provider sind nur Webverzeichnis und tmp/ lesbar, und PHP zeigt Warnungen an.
$basis = dirname(__DIR__, 3);
$umgebung = array_filter(getenv(), static fn (string $name): bool => !str_starts_with($name, 'MUSEUM_'), ARRAY_FILTER_USE_KEY);
$php = [PHP_BINARY, '-d', 'display_errors=1', '-d', 'html_errors=0', '-d', 'open_basedir=' . $basis . ':' . sys_get_temp_dir()];
$prozess = proc_open([...$php, '-r', 'require $argv[1] . "/api/src/pdo.php"; require $argv[1] . "/api/src/Systemprofil.php";'
    . ' echo Systemprofil::laden($argv[1])->umgebung;', '--', $basis], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $umgebung);
$ausgabe = stream_get_contents($pipes[1]);
proc_close($prozess);
if (!in_array($ausgabe, ['development', 'staging', 'production'], true)) {
    throw new RuntimeException('Systemprofil erzeugt unter open_basedir Ausgaben: ' . $ausgabe);
}

// Jede andere Warnung darf die Antwort ebenfalls nicht erreichen.
$router = tempnam(sys_get_temp_dir(), 'museum-router-');
file_put_contents($router, '<?php require ' . var_export($basis . '/api/src/http.php', true) . '; is_file("/.dockerenv"); echo "{}";');
$port = random_int(21000, 29000);
$server = proc_open([...$php, '-S', "127.0.0.1:$port", $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
    $pipes, null, $umgebung + ['MUSEUM_DEBUG' => '0']);
try {
    $antwort = false;
    for ($versuch = 0; $antwort === false && $versuch < 100; $versuch++) {
        $antwort = @file_get_contents("http://127.0.0.1:$port/");
        if ($antwort === false) { usleep(50000); }
    }
    if ($antwort !== '{}') { throw new RuntimeException('PHP-Warnung in der Antwort: ' . var_export($antwort, true)); }
} finally {
    proc_terminate($server);
    proc_close($server);
    unlink($router);
}
