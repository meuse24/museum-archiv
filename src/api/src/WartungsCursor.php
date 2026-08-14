<?php
declare(strict_types=1);

/**
 * Kleiner, atomar geschriebener Fortschrittszustand fuer budgetierte
 * Wartungslaeufe. Er ist kein Fachdatum: Geht die Datei verloren, beginnt der
 * Lauf sicher von vorn.
 */
final class WartungsCursor
{
    private string $path;
    /** @var resource|null */
    private $lock = null;

    public function __construct(string $projectRoot)
    {
        $directory = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('wartung_cursor_unavailable');
        }
        $this->path = $directory . DIRECTORY_SEPARATOR . '.wartung-cursor.json';
        $lockPath = $directory . DIRECTORY_SEPARATOR . '.wartung-cursor.lock';
        $handle = @fopen($lockPath, 'c+');
        if (!is_resource($handle) || !@flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) { fclose($handle); }
            throw new RuntimeException('wartung_already_running');
        }
        $this->lock = $handle;
    }

    /** @return array<string, mixed> */
    public function load(): array
    {
        if (!is_file($this->path)) {
            return $this->initial();
        }
        $raw = @file_get_contents($this->path);
        $state = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($state) || !$this->valid($state)) {
            return $this->initial();
        }
        return $state + $this->initial();
    }

    /** @param array<string, mixed> $state */
    public function save(array $state): void
    {
        $state['version'] = 1;
        $state['updated_at'] = date(DATE_ATOM);
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            throw new RuntimeException('wartung_cursor_encode_failed');
        }
        $temp = $this->path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (@file_put_contents($temp, $json . PHP_EOL, LOCK_EX) === false || !@rename($temp, $this->path)) {
                throw new RuntimeException('wartung_cursor_write_failed');
            }
            @chmod($this->path, 0660);
        } finally {
            if (is_file($temp)) { @unlink($temp); }
        }
    }

    public function clear(): void
    {
        if (is_file($this->path) && !@unlink($this->path)) {
            throw new RuntimeException('wartung_cursor_delete_failed');
        }
    }

    public function __destruct()
    {
        if (is_resource($this->lock)) {
            @flock($this->lock, LOCK_UN);
            fclose($this->lock);
        }
    }

    /** @return array<string, mixed> */
    private function initial(): array
    {
        return [
            'version' => 1,
            'phase' => 'database',
            'last_id' => 0,
            'storage_cursor' => null,
            'pending_files' => [],
            'storage_complete' => false,
        ];
    }

    /** @param array<string, mixed> $state */
    private function valid(array $state): bool
    {
        if (
            ($state['version'] ?? null) !== 1
            || !in_array($state['phase'] ?? null, ['database', 'storage'], true)
            || !is_int($state['last_id'] ?? null)
            || $state['last_id'] < 0
            || !(is_array($state['storage_cursor'] ?? null) || ($state['storage_cursor'] ?? null) === null)
            || !is_array($state['pending_files'] ?? null)
            || !is_bool($state['storage_complete'] ?? null)
        ) {
            return false;
        }
        foreach ($state['pending_files'] as $file) {
            if (!is_array($file) || !is_string($file['path'] ?? null) || !is_int($file['modified_at'] ?? null)) {
                return false;
            }
        }
        return true;
    }
}
