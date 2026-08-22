<?php
declare(strict_types=1);

/**
 * Gemeinsamer Bestwert des Dino-Pausengames.
 *
 * Der Wert ist bewusst kein Fachdatum und bekommt deshalb keine Tabelle: Er
 * lebt in einer kleinen, atomar geschriebenen Datei unter uploads/. Dieses
 * Verzeichnis wird vom Deployment nicht uebertragen und ueberlebt damit jedes
 * Release. Geht die Datei verloren, beginnt die Zaehlung bei 0.
 */
final class PausengameHighscore
{
    public const MAX_SCORE = 999999;

    private string $path;

    public function __construct(string $projectRoot)
    {
        $directory = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('pausengame_highscore_unavailable');
        }
        $this->path = $directory . DIRECTORY_SEPARATOR . '.pausengame-highscore.json';
    }

    public function path(): string
    {
        return $this->path;
    }

    /** @return array{high_score: int, updated_at: string|null} */
    public function load(): array
    {
        $handle = @fopen($this->path, 'r');
        if (!is_resource($handle)) {
            return ['high_score' => 0, 'updated_at' => null];
        }

        try {
            if (!@flock($handle, LOCK_SH)) {
                return ['high_score' => 0, 'updated_at' => null];
            }
            $raw = stream_get_contents($handle);
            @flock($handle, LOCK_UN);
        } finally {
            @fclose($handle);
        }

        return $this->decode(is_string($raw) ? $raw : '');
    }

    /**
     * Meldet einen Lauf. Nur ein groesserer Wert wird uebernommen; ein
     * kleinerer ist kein Fehler und laesst den Bestwert unveraendert.
     *
     * @return array{high_score: int, updated_at: string|null}
     */
    public function submit(int $score): array
    {
        if ($score < 0 || $score > self::MAX_SCORE) {
            throw new InvalidArgumentException('pausengame_highscore_out_of_range');
        }

        // 'c+' legt die Datei an, ohne sie zu leeren. Die Sperre umschliesst
        // Lesen, Vergleichen und Schreiben, damit zwei gleichzeitige Laeufe
        // sich nicht gegenseitig ueberschreiben.
        $handle = @fopen($this->path, 'c+');
        if (!is_resource($handle)) {
            throw new RuntimeException('pausengame_highscore_write_failed');
        }

        try {
            if (!@flock($handle, LOCK_EX)) {
                throw new RuntimeException('pausengame_highscore_locked');
            }

            $raw = stream_get_contents($handle);
            $current = $this->decode(is_string($raw) ? $raw : '');
            if ($score <= $current['high_score']) {
                @flock($handle, LOCK_UN);
                return $current;
            }

            $next = ['high_score' => $score, 'updated_at' => date(DATE_ATOM)];
            $json = json_encode(
                ['version' => 1] + $next,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            if (!is_string($json)) {
                throw new RuntimeException('pausengame_highscore_encode_failed');
            }

            // Temporaere Datei und rename halten die sichtbare Datei jederzeit
            // vollstaendig; die offene Sperre bleibt bis danach bestehen.
            $temp = $this->path . '.' . bin2hex(random_bytes(6)) . '.tmp';
            if (@file_put_contents($temp, $json . PHP_EOL) === false) {
                @unlink($temp);
                throw new RuntimeException('pausengame_highscore_write_failed');
            }
            @chmod($temp, 0664);
            if (!@rename($temp, $this->path)) {
                @unlink($temp);
                throw new RuntimeException('pausengame_highscore_write_failed');
            }

            @flock($handle, LOCK_UN);
            return $next;
        } finally {
            @fclose($handle);
        }
    }

    /** @return array{high_score: int, updated_at: string|null} */
    private function decode(string $raw): array
    {
        $state = $raw === '' ? null : json_decode($raw, true);
        if (!is_array($state)) {
            return ['high_score' => 0, 'updated_at' => null];
        }

        $score = filter_var($state['high_score'] ?? null, FILTER_VALIDATE_INT);
        if ($score === false || $score < 0 || $score > self::MAX_SCORE) {
            return ['high_score' => 0, 'updated_at' => null];
        }

        $updatedAt = $state['updated_at'] ?? null;
        if (!is_string($updatedAt) || $updatedAt === '') {
            $updatedAt = null;
        }

        return ['high_score' => (int) $score, 'updated_at' => $updatedAt];
    }
}
