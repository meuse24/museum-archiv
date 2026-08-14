<?php
declare(strict_types=1);

/**
 * Technischer, fortsetzbarer Index fuer den rekursiven WebDAV-Abstieg unter
 * `.verwaist/`. Er ist kein Fachdatum: Bei Verlust oder ungueltigem Inhalt
 * beginnt die sichere Bestandsaufnahme von vorn.
 */
final class QuarantaenenInventar
{
    private string $path;
    private string $lockPath;
    private string $generationPath;

    public function __construct(private string $projectRoot)
    {
        $directory = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('quarantine_inventory_unavailable');
        }
        $this->path = $directory . DIRECTORY_SEPARATOR . '.quarantaene-inventar.json';
        $this->lockPath = $directory . DIRECTORY_SEPARATOR . '.quarantaene-inventar.lock';
        $this->generationPath = $directory . DIRECTORY_SEPARATOR . '.quarantaene-inventar.generation';
    }

    /**
     * @return array{files: list<array{path: string, modified_at: int, size: int|null}>, complete: bool, completed_at: int|null, busy: bool}
     */
    public function scan(MuseumStorage $storage, ?float $deadline, int $now, int $ttlSeconds = 86400): array
    {
        $generation = $this->generation();
        $state = $this->load($generation);
        $ttlSeconds = max(60, $ttlSeconds);
        if ($state['status'] === 'complete' && (int) $state['completed_at'] >= $now - $ttlSeconds) {
            return $this->result($state, true, false);
        }

        $lock = @fopen($this->lockPath, 'c+');
        if (is_resource($lock)) { @chmod($this->lockPath, 0666); }
        if (!is_resource($lock) || !@flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) { fclose($lock); }
            return $this->result($state, false, true);
        }

        try {
            // Nach dem Lock erneut laden: Ein anderer Request kann den Scan
            // zwischen dem ersten Lesen und flock bereits fortgesetzt haben.
            $generation = $this->generation();
            $state = $this->load($generation);
            if ($state['status'] === 'complete' && (int) $state['completed_at'] >= $now - $ttlSeconds) {
                return $this->result($state, true, false);
            }
            if ($state['status'] === 'complete') {
                $state = $this->initial($generation);
            }

            $listing = $storage->listFiles(
                '.verwaist',
                $deadline,
                is_array($state['cursor']) ? $state['cursor'] : null,
            );
            $files = [];
            foreach ($state['files'] as $file) { $files[$file['path']] = $file; }
            foreach ($listing['files'] as $file) {
                $path = (string) ($file['path'] ?? '');
                if (!str_starts_with($path, '.verwaist/')) { continue; }
                $files[$path] = [
                    'path' => $path,
                    'modified_at' => (int) ($file['modified_at'] ?? 0),
                    'size' => is_int($file['size'] ?? null) ? max(0, $file['size']) : null,
                ];
            }
            ksort($files, SORT_STRING);

            // Eine Quarantaene-Mutation waehrend des Remote-Abstiegs macht
            // dessen Ergebnis unvollstaendig. Nichts davon als fertig
            // publizieren; der naechste Request startet mit neuer Generation.
            $currentGeneration = $this->generation();
            if (!hash_equals($generation, $currentGeneration)) {
                $state = $this->initial($currentGeneration);
                $this->save($state);
                return $this->result($state, false, false);
            }

            $state['files'] = array_values($files);
            $state['cursor'] = $listing['complete'] ? null : $listing['cursor'];
            $state['status'] = $listing['complete'] ? 'complete' : 'scanning';
            $state['completed_at'] = $listing['complete'] ? $now : null;
            $this->save($state);
            return $this->result($state, $listing['complete'], false);
        } finally {
            @flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Markiert jeden vorhandenen oder laufenden Scan atomar als veraltet. */
    public function invalidate(): void
    {
        $generation = bin2hex(random_bytes(16));
        $temporary = $this->generationPath . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (@file_put_contents($temporary, $generation . PHP_EOL, LOCK_EX) === false || !@rename($temporary, $this->generationPath)) {
                throw new RuntimeException('quarantine_inventory_invalidate_failed');
            }
            @chmod($this->generationPath, 0666);
        } finally {
            if (is_file($temporary)) { @unlink($temporary); }
        }
    }

    /** @return array<string, mixed> */
    private function load(string $generation): array
    {
        if (!is_file($this->path)) { return $this->initial($generation); }
        $raw = @file_get_contents($this->path);
        $state = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($state) || !$this->valid($state) || !hash_equals($generation, (string) $state['generation'])) {
            return $this->initial($generation);
        }
        return $state;
    }

    /** @param array<string, mixed> $state */
    private function save(array $state): void
    {
        $state['updated_at'] = time();
        $json = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json)) { throw new RuntimeException('quarantine_inventory_encode_failed'); }
        $temporary = $this->path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (@file_put_contents($temporary, $json . PHP_EOL, LOCK_EX) === false || !@rename($temporary, $this->path)) {
                throw new RuntimeException('quarantine_inventory_write_failed');
            }
            @chmod($this->path, 0666);
        } finally {
            if (is_file($temporary)) { @unlink($temporary); }
        }
    }

    private function generation(): string
    {
        $generation = is_file($this->generationPath) ? trim((string) @file_get_contents($this->generationPath)) : '';
        return preg_match('/^[0-9a-f]{32}$/', $generation) === 1 ? $generation : str_repeat('0', 32);
    }

    /** @return array{version: int, generation: string, status: string, cursor: null, files: array, completed_at: null, updated_at: int} */
    private function initial(string $generation): array
    {
        return ['version' => 1, 'generation' => $generation, 'status' => 'scanning', 'cursor' => null, 'files' => [], 'completed_at' => null, 'updated_at' => time()];
    }

    /** @param array<string, mixed> $state */
    private function valid(array $state): bool
    {
        if (
            ($state['version'] ?? null) !== 1
            || preg_match('/^[0-9a-f]{32}$/', (string) ($state['generation'] ?? '')) !== 1
            || !in_array($state['status'] ?? null, ['scanning', 'complete'], true)
            || !(is_array($state['cursor'] ?? null) || ($state['cursor'] ?? null) === null)
            || !is_array($state['files'] ?? null)
            || !(is_int($state['completed_at'] ?? null) || ($state['completed_at'] ?? null) === null)
        ) { return false; }
        foreach ($state['files'] as $file) {
            if (
                !is_array($file)
                || !is_string($file['path'] ?? null)
                || !str_starts_with($file['path'], '.verwaist/')
                || !is_int($file['modified_at'] ?? null)
                || !(is_int($file['size'] ?? null) || ($file['size'] ?? null) === null)
            ) { return false; }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $state
     * @return array{files: list<array{path: string, modified_at: int, size: int|null}>, complete: bool, completed_at: int|null, busy: bool}
     */
    private function result(array $state, bool $complete, bool $busy): array
    {
        return ['files' => $state['files'], 'complete' => $complete, 'completed_at' => $state['completed_at'], 'busy' => $busy];
    }
}
