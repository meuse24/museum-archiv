<?php
declare(strict_types=1);

/** Das PHP-Profil wird auf jeder Installation separat gepflegt. */
final class Systemprofil
{
    private function __construct(
        public readonly string $umgebung,
        public readonly ?string $sicherungsordner,
        public readonly bool $demo,
        public readonly ?string $sperrgrund = null,
    ) {}

    public static function laden(string $root): self
    {
        $datei = dirname(__DIR__, 2) . '/config/system.profile.php';
        // Die Umgebungsvariable zuerst: Beim Provider sperrt open_basedir den Blick auf
        // /.dockerenv, die Warnung landete sonst in der JSON-Antwort.
        $docker = getenv('MUSEUM_DB_PROFILE') === 'local' && is_file('/.dockerenv')
            && museum_database_config()['host'] === 'mariadb';
        $profil = is_file($datei) ? require $datei : ($docker ? [
            'environment' => 'development', 'allow_system_reset' => true,
            'allow_demo_data' => true, 'require_backup' => true,
        ] : []);
        return self::auswerten(
            is_array($profil) ? $profil : [], $docker, $root, $_SERVER['DOCUMENT_ROOT'] ?? ''
        );
    }

    public static function auswerten(array $profil, bool $docker, string $root, string $webroot): self
    {
        $modus = $profil['environment'] ?? null;
        if (!in_array($modus, ['development', 'staging'], true)) {
            return new self('production', null, false, 'echtbetrieb');
        }
        $gesperrt = static fn (string $grund): self => new self($modus, null, false, $grund);
        if (($profil['allow_system_reset'] ?? null) !== true || ($profil['require_backup'] ?? null) !== true) {
            return $gesperrt('freigabe');
        }
        if ($modus === 'development') {
            if (!$docker) { return $gesperrt('docker'); }
            $ordner = $root . '/backups';
        } else {
            // Im Hosting darf selbst ein explizit freigegebener Reset keine
            // ZIP-Datei mit Konten und Beilagen ins Webverzeichnis schreiben.
            $ziel = $profil['backup_root'] ?? null;
            if (!is_string($ziel) || !str_starts_with($ziel, '/') || $webroot === '') { return $gesperrt('sicherungsordner'); }
            $ordner = realpath($ziel);
            if (!$ordner || !is_dir($ordner) || !is_writable($ordner)) { return $gesperrt('sicherungsordner'); }
            foreach ([$webroot, $root] as $basis) {
                $pfad = realpath($basis);
                if (!$pfad || str_starts_with($ordner . '/', rtrim($pfad, '/') . '/')) { return $gesperrt('sicherungsordner'); }
            }
        }
        $ziel = $ordner . '/systeminitialisierung';
        if (is_link($ziel) || (file_exists($ziel) && (!is_dir($ziel) || !is_writable($ziel)))) { return $gesperrt('sicherungsordner'); }
        return new self($modus, $ziel, ($profil['allow_demo_data'] ?? null) === true);
    }
}
