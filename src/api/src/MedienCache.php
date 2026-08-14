<?php
declare(strict_types=1);

require_once __DIR__ . '/php_umgebung.php';

final class MuseumMedienCache
{
    private string $root;
    private int $maxBytes;

    public function __construct(
        string $projectRoot,
        private MuseumStorage $storage,
        ?int $maxBytes = null,
    ) {
        $this->root = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '.cache';
        $this->maxBytes = $maxBytes ?? museum_php_env_int('MUSEUM_MEDIA_CACHE_BYTES', 512 * 1024 * 1024, 0);
    }

    /**
     * @return array{path: string, temporary: bool, cache_hit: bool}|null
     */
    public function fetch(string $relativePath, ?string $expectedChecksum): ?array
    {
        $checksum = is_string($expectedChecksum) && preg_match('/^[0-9a-f]{64}$/i', $expectedChecksum)
            ? strtolower($expectedChecksum)
            : null;
        if ($this->maxBytes === 0) {
            return $this->downloadTemporary($relativePath, $checksum, sys_get_temp_dir());
        }

        $key = $checksum ?? hash('sha256', str_replace('\\', '/', $relativePath));
        $directory = $this->root . DIRECTORY_SEPARATOR . substr($key, 0, 2);
        try {
            $this->ensureDirectory($directory);
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'media_cache_unavailable') {
                throw $e;
            }
            // Der Cache ist nur eine Optimierung. Ein fremder Besitzer oder
            // zu enge Rechte unter uploads/.cache duerfen einen vorhandenen
            // Anhang nicht unerreichbar machen.
            return $this->downloadTemporary($relativePath, $checksum, sys_get_temp_dir());
        }
        $target = $directory . DIRECTORY_SEPARATOR . $key . '.bin';
        if ($this->isValid($target, $checksum)) {
            @touch($target);
            return ['path' => $target, 'temporary' => false, 'cache_hit' => true];
        }
        if (is_file($target)) {
            @unlink($target);
        }

        $download = $this->downloadTemporary($relativePath, $checksum, $directory);
        if ($download === null) {
            return null;
        }
        $size = filesize($download['path']);
        if ($size === false) {
            @unlink($download['path']);
            throw new RuntimeException('media_cache_read_failed');
        }
        // Eine einzelne Datei groesser als das gesamte Budget wird sicher
        // ausgeliefert, aber nicht in einen Cache gelegt, den sie sofort
        // wieder komplett verdraengen wuerde.
        if ($size > $this->maxBytes) {
            return $download;
        }

        $lock = $this->lock();
        try {
            // Ein paralleler Request kann denselben Inhalt waehrend unseres
            // Downloads bereits atomar veroeffentlicht haben.
            if ($this->isValid($target, $checksum)) {
                @unlink($download['path']);
            } elseif (!@rename($download['path'], $target)) {
                @unlink($download['path']);
                throw new RuntimeException('media_cache_publish_failed');
            }
            @touch($target);
            $this->evict($target);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return ['path' => $target, 'temporary' => false, 'cache_hit' => false];
    }

    /** @return array{path: string, temporary: bool, cache_hit: bool}|null */
    private function downloadTemporary(string $relativePath, ?string $checksum, string $directory): ?array
    {
        $this->ensureDirectory($directory);
        $temporary = tempnam($directory, '.museum-media-');
        if ($temporary === false) {
            throw new RuntimeException('media_cache_temp_unavailable');
        }
        try {
            if (!$this->storage->copyToFile($relativePath, $temporary)) {
                @unlink($temporary);
                return null;
            }
            if ($checksum !== null && !hash_equals($checksum, (string) hash_file('sha256', $temporary))) {
                throw new RuntimeException('media_cache_checksum_mismatch');
            }
            return ['path' => $temporary, 'temporary' => true, 'cache_hit' => false];
        } catch (Throwable $e) {
            @unlink($temporary);
            throw $e;
        }
    }

    private function isValid(string $path, ?string $checksum): bool
    {
        if (!is_file($path)) {
            return false;
        }
        if ($checksum === null) {
            return true;
        }
        $actual = hash_file('sha256', $path);
        return is_string($actual) && hash_equals($checksum, $actual);
    }

    /** @return resource */
    private function lock()
    {
        $this->ensureDirectory($this->root);
        $handle = @fopen($this->root . DIRECTORY_SEPARATOR . '.lock', 'c+b');
        if (!is_resource($handle) || !flock($handle, LOCK_EX)) {
            if (is_resource($handle)) { fclose($handle); }
            throw new RuntimeException('media_cache_lock_failed');
        }
        return $handle;
    }

    private function evict(string $protectedPath): void
    {
        $files = [];
        $total = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            if (str_starts_with($file->getFilename(), '.museum-media-')) {
                // Nach einem harten Prozessabbruch kann das finally nicht mehr
                // aufraeumen. Aktive Downloads werden durch die Schonfrist
                // nicht beruehrt.
                if ($file->getMTime() < time() - 3600) {
                    @unlink($file->getPathname());
                }
                continue;
            }
            if (str_starts_with($file->getFilename(), '.')) {
                continue;
            }
            $size = $file->getSize();
            $total += $size;
            $files[] = ['path' => $file->getPathname(), 'size' => $size, 'mtime' => $file->getMTime()];
        }
        usort($files, static fn (array $a, array $b): int => $a['mtime'] <=> $b['mtime']);
        foreach ($files as $file) {
            if ($total <= $this->maxBytes) {
                break;
            }
            if ($file['path'] === $protectedPath) {
                continue;
            }
            if (@unlink($file['path'])) {
                $total -= $file['size'];
            }
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if ($directory !== $this->root && str_starts_with($directory, $this->root . DIRECTORY_SEPARATOR)) {
            // mkdir(..., recursive: true) wendet den Modus unter einer umask
            // nicht verlaesslich auf jede Zwischenebene an. Die Cachewurzel
            // daher separat anlegen und fuer Web- und CLI-Benutzer oeffnen.
            $this->ensureDirectory($this->root);
        }
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('media_cache_unavailable');
        }
        if ($directory === $this->root || str_starts_with($directory, $this->root . DIRECTORY_SEPARATOR)) {
            @chmod($directory, 0775);
            clearstatcache(true, $directory);
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('media_cache_unavailable');
        }
    }
}

function museum_media_etag(string $checksum): ?string
{
    return preg_match('/^[0-9a-f]{64}$/i', $checksum)
        ? '"sha256-' . strtolower($checksum) . '"'
        : null;
}

function museum_media_if_none_match(mixed $header, string $etag): bool
{
    if (!is_string($header) || trim($header) === '') {
        return false;
    }
    foreach (explode(',', $header) as $candidate) {
        $candidate = trim($candidate);
        if ($candidate === '*') {
            return true;
        }
        $candidate = preg_replace('/^W\/\s*/i', '', $candidate) ?? $candidate;
        if (hash_equals($etag, trim($candidate))) {
            return true;
        }
    }
    return false;
}

/** Entfernt die lokale Kopie eines endgueltig geloeschten Inhalts. */
function museum_media_cache_invalidate(string $projectRoot, mixed $checksum): void
{
    if (!is_string($checksum) || preg_match('/^[0-9a-f]{64}$/i', $checksum) !== 1) {
        return;
    }
    $key = strtolower($checksum);
    $path = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR . '.cache' . DIRECTORY_SEPARATOR . substr($key, 0, 2)
        . DIRECTORY_SEPARATOR . $key . '.bin';
    if (is_file($path)) {
        @unlink($path);
    }
}
