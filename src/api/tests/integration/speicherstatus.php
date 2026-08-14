<?php
declare(strict_types=1);

require_once __DIR__ . '/testumgebung.php';
require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/../../src/Speicherstatus.php';

function assertSpeicherstatus(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

final class QuotaTestStorage implements MuseumStorage, MuseumStorageQuota
{
    /** @param array{used_bytes: int, available_bytes: int, capacity_bytes: int}|null $quota */
    public function __construct(private MuseumStorage $inner, private ?array $quota) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array { return $this->inner->metadata($relativePath, $deadline); }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string { return $this->inner->checksum($relativePath, $deadline); }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array { return $this->inner->listFiles($prefix, $deadline, $cursor); }
    public function quota(): ?array { return $this->quota; }
}

$pdo = museum_pdo();
$root = sys_get_temp_dir() . '/museum-storage-status-' . bin2hex(random_bytes(6));
mkdir($root . '/uploads', 0775, true);
$local = new LocalStorage($root);

try {
    $exact = museum_speicherstatus($pdo, new QuotaTestStorage($local, [
        'used_bytes' => 8,
        'available_bytes' => 2,
        'capacity_bytes' => 10,
    ]), 'remote', $root);
    assertSpeicherstatus($exact['source'] === 'webdav_quota' && $exact['estimated'] === false, 'Exact quota source was not selected');
    assertSpeicherstatus($exact['usage_ratio'] === 0.8 && $exact['warning'] === true, '80 percent quota warning is incorrect');

    putenv('MUSEUM_STORAGE_CAPACITY_BYTES=10737418240');
    $fallback = museum_speicherstatus($pdo, new QuotaTestStorage($local, null), 'remote', $root);
    $expected = (int) $pdo->query('SELECT COALESCE(SUM(dateigroesse), 0) FROM exponat_beilage')->fetchColumn();
    assertSpeicherstatus($fallback['source'] === 'database_sum' && $fallback['estimated'] === true, 'Database fallback was not selected');
    assertSpeicherstatus($fallback['used_bytes'] === $expected, 'Database fallback sum is incorrect');
    assertSpeicherstatus($fallback['quota_error'] === 'webdav_quota_unavailable', 'Quota fallback reason is missing');

    $localStatus = museum_speicherstatus($pdo, $local, 'local', $root);
    assertSpeicherstatus($localStatus['mode'] === 'local' && $localStatus['source'] === 'database_sum', 'Local database status is incorrect');
    assertSpeicherstatus($localStatus['estimated'] === true && $localStatus['used_bytes'] === $expected, 'Local archive usage is incorrect');

    fwrite(STDOUT, "Storage status integration checks passed\n");
} finally {
    putenv('MUSEUM_STORAGE_CAPACITY_BYTES');
    @rmdir($root . '/uploads');
    @rmdir($root);
}
