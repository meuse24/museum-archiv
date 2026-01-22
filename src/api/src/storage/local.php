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
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('local_storage_unavailable');
        }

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

    public function exists(string $relativePath): bool
    {
        return is_file($this->absolutePath($relativePath));
    }

    private function absolutePath(string $relativePath): string
    {
        $trimmed = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($trimmed === '' || str_contains($trimmed, '..')) {
            throw new RuntimeException('local_storage_invalid_path');
        }
        return $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $trimmed);
    }
}
