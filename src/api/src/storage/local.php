<?php
declare(strict_types=1);

final class LocalStorage implements MuseumStorage
{
    private string $root;

    public function __construct(string $projectRoot)
    {
        $this->root = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
    }

    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void
    {
        $target = $this->absolutePath($relativePath);
        $dir = dirname($target);
        $this->ensureDirectory($dir);

        if (@rename($localPath, $target)) {
            return;
        }

        if (!@copy($localPath, $target)) {
            throw new RuntimeException('local_storage_write_failed');
        }

        @unlink($localPath);
    }

    public function delete(string $relativePath): void
    {
        $target = $this->absolutePath($relativePath);
        if (is_file($target)) {
            @unlink($target);
        }
    }

    public function stream(string $relativePath): bool
    {
        $target = $this->absolutePath($relativePath);
        if (!is_file($target)) {
            return false;
        }

        $handle = @fopen($target, 'rb');
        if (!is_resource($handle)) {
            throw new RuntimeException('local_storage_read_failed');
        }

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false) {
                    throw new RuntimeException('local_storage_read_failed');
                }
                echo $chunk;
            }
        } finally {
            fclose($handle);
        }

        return true;
    }

    public function copyToFile(string $relativePath, string $localPath): bool
    {
        $source = $this->absolutePath($relativePath);
        if (!is_file($source)) {
            return false;
        }
        if (!@copy($source, $localPath)) {
            throw new RuntimeException('local_storage_read_failed');
        }
        return true;
    }

    public function exists(string $relativePath, ?float $deadline = null): bool
    {
        return is_file($this->absolutePath($relativePath));
    }

    public function metadata(string $relativePath, ?float $deadline = null): ?array
    {
        $target = $this->absolutePath($relativePath);
        if (!is_file($target)) {
            return null;
        }
        $size = filesize($target);
        $modified = filemtime($target);
        if ($size === false || $modified === false) {
            throw new RuntimeException('local_storage_read_failed');
        }
        return ['size' => $size, 'modified_at' => $modified];
    }

    public function move(string $sourcePath, string $targetPath): void
    {
        $source = $this->absolutePath($sourcePath);
        $target = $this->absolutePath($targetPath);
        $dir = dirname($target);
        $this->ensureDirectory($dir);
        if (!is_file($source) || !@rename($source, $target)) {
            throw new RuntimeException('local_storage_move_failed');
        }
    }

    public function checksum(string $relativePath, ?float $deadline = null): ?string
    {
        $target = $this->absolutePath($relativePath);
        if (!is_file($target)) {
            return null;
        }
        $checksum = hash_file('sha256', $target);
        if ($checksum === false) {
            throw new RuntimeException('local_storage_read_failed');
        }
        return $checksum;
    }

    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array
    {
        $base = $this->absolutePath(rtrim($prefix, '/') . '/.scan-root');
        $base = dirname($base);
        if (!is_dir($base)) {
            return ['files' => [], 'complete' => true, 'cursor' => null];
        }
        $all = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1));
            $all[] = ['path' => $relative, 'modified_at' => $file->getMTime(), 'size' => $file->getSize()];
        }
        usort($all, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        $after = is_string($cursor['after'] ?? null) ? $cursor['after'] : '';
        $result = [];
        $last = $after;
        foreach ($all as $file) {
            if ($after !== '' && strcmp($file['path'], $after) <= 0) {
                continue;
            }
            if ($deadline !== null && microtime(true) >= $deadline) {
                return ['files' => $result, 'complete' => false, 'cursor' => ['after' => $last]];
            }
            $result[] = $file;
            $last = $file['path'];
        }
        return ['files' => $result, 'complete' => true, 'cursor' => null];
    }

    private function absolutePath(string $relativePath): string
    {
        $trimmed = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($trimmed === '' || str_contains($trimmed, '..')) {
            throw new RuntimeException('local_storage_invalid_path');
        }
        return $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $trimmed);
    }

    private function ensureDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            $parent = dirname($dir);
            if ($parent !== $dir && str_starts_with($parent, $this->root)) {
                $this->ensureDirectory($parent);
            }
            if (!mkdir($dir, 0775) && !is_dir($dir)) {
                throw new RuntimeException('local_storage_unavailable');
            }
        }

        // Web-Uploads und CLI-Reparaturjobs laufen unter verschiedenen
        // Unix-Benutzern derselben Gruppe. Deshalb wird das Gruppen-Schreibrecht
        // ergaenzt - mkdir() allein genuegt nicht, weil die umask es meist
        // wegmaskiert.
        //
        // Der Versuch ist bewusst folgenlos, wenn er scheitert: Beim Provider
        // gehoert uploads/ dem FTP-Benutzer und PHP laeuft unter einem anderen;
        // dort schlaegt jedes chmod fehl, obwohl ueber die bestehenden
        // Gruppenrechte laengst geschrieben werden koennte. Frueher brach die
        // Storage-Schicht hier ab - jeder Upload waere im 500er geendet.
        // Entscheidend ist allein, ob geschrieben werden kann.
        clearstatcache(true, $dir);
        $permissions = fileperms($dir);
        if ($permissions !== false && ($permissions & 0020) !== 0020) {
            @chmod($dir, ($permissions & 0777) | 0020);
            clearstatcache(true, $dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('local_storage_permissions_failed');
        }
    }
}
