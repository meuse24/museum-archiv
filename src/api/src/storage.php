<?php
declare(strict_types=1);

require_once __DIR__ . '/storage/local.php';
require_once __DIR__ . '/storage/webdav.php';

interface MuseumStorage
{
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void;
    public function delete(string $relativePath): void;
    public function stream(string $relativePath): bool;
    /** Kopiert eine Datei vollstaendig in einen lokalen Pfad. false = 404. */
    public function copyToFile(string $relativePath, string $localPath): bool;
    /** @return array{size: int|null, modified_at: int}|null null = 404 */
    public function metadata(string $relativePath, ?float $deadline = null): ?array;
    public function exists(string $relativePath, ?float $deadline = null): bool;
    public function move(string $sourcePath, string $targetPath): void;
    public function checksum(string $relativePath, ?float $deadline = null): ?string;
    /**
     * @param float|null $deadline Zeitpunkt aus microtime(true), ab dem die
     *   Auflistung kontrolliert abbricht.
     * @param array<string, mixed>|null $cursor Vom vorigen Aufruf gelieferter
     *   Fortschritt. Ein unbekannter/ungueltiger Cursor beginnt von vorn.
     * @return array{
     *   files: list<array{path: string, modified_at: int, size: int|null}>,
     *   complete: bool,
     *   cursor: array<string, mixed>|null
     * }
     */
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array;
}

interface MuseumStorageQuota
{
    /** @return array{used_bytes: int, available_bytes: int, capacity_bytes: int}|null */
    public function quota(): ?array;
}

/**
 * Normalisiert die Projektwurzel.
 *
 * Der Code liegt unter src/, uploads/ und config/ liegen daneben im
 * Repositorywurzelverzeichnis. Wer die Wurzel aus __DIR__ ableitet, landet
 * je nach Startpunkt auf src/ - und sucht uploads/ dann an einer Stelle, an
 * der es nicht existiert.
 *
 * MUSEUM_PROJECT_ROOT lenkt uploads/ und backups/ in eine andere Wurzel um.
 * Gesetzt wird es ausschließlich vom Test-Runner, damit Prüf- und Aufräumläufe
 * der Tests nie die Ablage der Entwicklungsumgebung berühren.
 */
function museum_project_root(string $candidate): string
{
    $umgelenkt = getenv('MUSEUM_PROJECT_ROOT');
    if (is_string($umgelenkt) && $umgelenkt !== '') {
        return rtrim($umgelenkt, '/\\');
    }
    $candidate = rtrim($candidate, '/\\');
    return basename($candidate) === 'src' ? dirname($candidate) : $candidate;
}

function museum_storage_profile(string $projectRoot): string
{
    $profile = getenv('MUSEUM_STORAGE_PROFILE');
    $profile = $profile !== false ? trim((string) $profile) : '';

    $profileFile = $projectRoot . '/config/storage.profile.php';
    if ($profile === '' && is_file($profileFile)) {
        $selected = require $profileFile;
        // Eine ausdruecklich angelegte, aber defekte Datei darf nicht
        // unbemerkt das Legacy-DB-Profil (und damit eventuell WebDAV)
        // aktivieren. Ungueltige Werte fallen unten sicher auf local.
        $profile = is_string($selected) ? trim($selected) : 'invalid';
    }

    // Rueckwaertskompatibel fuer bestehende Installationen: Solange kein
    // eigenes Speicherprofil gesetzt ist, folgt die Ablage weiterhin dem
    // Datenbankprofil. Neue Installationen sollten diese Kopplung vermeiden.
    if ($profile === '') {
        $profile = getenv('MUSEUM_DB_PROFILE');
        $profile = $profile !== false ? trim((string) $profile) : '';
    }

    $legacyProfileFile = $projectRoot . '/config/db.profile.php';
    if ($profile === '' && is_file($legacyProfileFile)) {
        $selected = require $legacyProfileFile;
        if (is_string($selected)) {
            $profile = trim($selected);
        }
    }

    $profile = strtolower($profile);
    return $profile === 'remote' ? 'remote' : 'local';
}

/**
 * @return array{base_url: string, root: string, user: string, pass: string, timeout: int}
 */
function museum_webdav_config(string $projectRoot): array
{
    $configFile = $projectRoot . '/config/webdav.remote.php';
    if (!is_file($configFile)) {
        throw new RuntimeException('webdav_config_missing');
    }

    $config = require $configFile;
    if (!is_array($config)) {
        throw new RuntimeException('webdav_config_invalid');
    }

    $baseUrl = trim((string) ($config['base_url'] ?? ''));
    $root = trim((string) ($config['root'] ?? ''), '/');
    $user = (string) ($config['user'] ?? '');
    $pass = (string) ($config['pass'] ?? '');
    $timeout = (int) ($config['timeout'] ?? 15);

    if ($baseUrl === '' || $root === '' || $user === '' || $pass === '') {
        throw new RuntimeException('webdav_config_incomplete');
    }

    if ($timeout < 1) {
        $timeout = 15;
    }

    return [
        'base_url' => $baseUrl,
        'root' => $root,
        'user' => $user,
        'pass' => $pass,
        'timeout' => $timeout,
    ];
}

function museum_storage(string $projectRoot): MuseumStorage
{
    static $instances = [];
    $profile = museum_storage_profile($projectRoot);
    $key = $profile . '|' . $projectRoot;

    if (isset($instances[$key])) {
        return $instances[$key];
    }

    if ($profile === 'remote') {
        $instances[$key] = new WebDavStorage(museum_webdav_config($projectRoot));
        return $instances[$key];
    }

    $instances[$key] = new LocalStorage($projectRoot);
    return $instances[$key];
}

function museum_beilage_directory(int $exponatId): string
{
    if ($exponatId < 1) {
        throw new InvalidArgumentException('invalid_exponat_id');
    }
    return sprintf('beilagen/%03d/%06d', intdiv($exponatId, 1000), $exponatId);
}

function museum_beilage_storage_path(int $exponatId, string $storedName): string
{
    if (!preg_match('/^[0-9a-f-]{36}\.[a-z0-9]+(?:\.tmp)?$/i', $storedName)) {
        throw new InvalidArgumentException('invalid_beilage_name');
    }
    return museum_beilage_directory($exponatId) . '/' . $storedName;
}

function museum_uuid_v4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function museum_beilage_journal(string $projectRoot, string $operation, array $context): void
{
    $dir = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('beilage_journal_unavailable');
    }
    $line = json_encode(['at' => date(DATE_ATOM), 'operation' => $operation, 'context' => $context], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $journal = $dir . '/.beilagen-operations.jsonl';
    if (!is_string($line) || file_put_contents($journal, $line . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
        throw new RuntimeException('beilage_journal_write_failed');
    }
    // CLI-Reparaturjobs und Webserver teilen die Gruppe. Rechte fuer andere
    // Benutzer werden nach jedem erfolgreichen Schreiben entfernt. Scheitert
    // das optionale chmod, bleibt die erfolgreiche Operation trotzdem gueltig.
    @chmod($journal, 0660);
}
