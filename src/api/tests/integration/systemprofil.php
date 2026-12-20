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
