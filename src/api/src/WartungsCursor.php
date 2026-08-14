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
    private string $progressPath;
    /** @var resource|null */
    private $lock = null;

    public function __construct(string $projectRoot)
    {
        $directory = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('wartung_cursor_unavailable');
        }
        $this->path = $directory . DIRECTORY_SEPARATOR . '.wartung-cursor.json';
        $this->progressPath = $directory . DIRECTORY_SEPARATOR . '.wartung-cursor.progress.json';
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
        $state += $this->initial();
        if (is_string($state['batch_id'])) {
            $rawProgress = @file_get_contents($this->progressPath);
            $progress = is_string($rawProgress) ? json_decode($rawProgress, true) : null;
            if (
                is_array($progress)
                && ($progress['batch_id'] ?? null) === $state['batch_id']
                && is_int($progress['pending_index'] ?? null)
                && $progress['pending_index'] >= 0
                && $progress['pending_index'] <= count($state['pending_files'])
            ) {
                $state['pending_index'] = $progress['pending_index'];
            }
        }
        return $state;
    }

    /** @param array<string, mixed> $state */
    public function save(array $state): void
    {
        $state += $this->initial();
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
            if (is_string($state['batch_id'] ?? null)) {
                $this->writeProgress((string) $state['batch_id'], (int) ($state['pending_index'] ?? 0));
            } elseif (is_file($this->progressPath)) {
                @unlink($this->progressPath);
            }
        } finally {
            if (is_file($temp)) { @unlink($temp); }
        }
    }

    public function clear(): void
    {
        if (is_file($this->path) && !@unlink($this->path)) {
            throw new RuntimeException('wartung_cursor_delete_failed');
        }
        if (is_file($this->progressPath) && !@unlink($this->progressPath)) {
            throw new RuntimeException('wartung_cursor_delete_failed');
        }
    }

    /** @param array<string, mixed> $state */
    public function advancePending(array &$state): void
    {
        if (!is_string($state['batch_id'] ?? null)) {
            throw new RuntimeException('wartung_cursor_batch_missing');
        }
        $next = (int) ($state['pending_index'] ?? 0) + 1;
        if ($next > count($state['pending_files'] ?? [])) {
            throw new RuntimeException('wartung_cursor_progress_invalid');
        }
        $state['pending_index'] = $next;
        // Bewusst nur die zwei kleinen Skalare schreiben. Der grosse
        // Verzeichnis-Cursor bleibt waehrend eines Datei-Batches unveraendert.
        $this->writeProgress($state['batch_id'], $next);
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
            'pending_index' => 0,
            'batch_id' => null,
            'storage_complete' => false,
        ];
    }

    /** @param array<string, mixed> $state */
    private function valid(array $state): bool
    {
        if (
            ($state['version'] ?? null) !== 1
            || !in_array($state['phase'] ?? null, ['database', 'storage', 'quarantine'], true)
            || !is_int($state['last_id'] ?? null)
            || $state['last_id'] < 0
            || !(is_array($state['storage_cursor'] ?? null) || ($state['storage_cursor'] ?? null) === null)
            || !is_array($state['pending_files'] ?? null)
            || !is_int($state['pending_index'] ?? null)
            || $state['pending_index'] < 0
            || $state['pending_index'] > count($state['pending_files'] ?? [])
            || !(is_string($state['batch_id'] ?? null) || ($state['batch_id'] ?? null) === null)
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

    private function writeProgress(string $batchId, int $pendingIndex): void
    {
        $json = json_encode(['batch_id' => $batchId, 'pending_index' => $pendingIndex], JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) { throw new RuntimeException('wartung_cursor_encode_failed'); }
        $temp = $this->progressPath . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (@file_put_contents($temp, $json . PHP_EOL, LOCK_EX) === false || !@rename($temp, $this->progressPath)) {
                throw new RuntimeException('wartung_cursor_write_failed');
            }
            @chmod($this->progressPath, 0660);
        } finally {
            if (is_file($temp)) { @unlink($temp); }
        }
    }
}
