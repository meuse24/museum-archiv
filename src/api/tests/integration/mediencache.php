<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/../../src/MedienCache.php';

function assertMediaCache(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function mediaCacheRemoveTree(string $directory): void
{
    if (!is_dir($directory)) { return; }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
    }
    @rmdir($directory);
}

function mediaCacheFixture(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'museum-cache-fixture-');
    if ($path === false || file_put_contents($path, $contents) === false) {
        throw new RuntimeException('Could not create media cache fixture');
    }
    return $path;
}

final class CountingMediaStorage implements MuseumStorage
{
    public int $copies = 0;
    public function __construct(private MuseumStorage $inner) {}
    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void { $this->inner->putFile($relativePath, $localPath, $contentType); }
    public function delete(string $relativePath): void { $this->inner->delete($relativePath); }
    public function stream(string $relativePath): bool { return $this->inner->stream($relativePath); }
    public function copyToFile(string $relativePath, string $localPath): bool { $this->copies++; return $this->inner->copyToFile($relativePath, $localPath); }
    public function metadata(string $relativePath, ?float $deadline = null): ?array { return $this->inner->metadata($relativePath, $deadline); }
    public function exists(string $relativePath, ?float $deadline = null): bool { return $this->inner->exists($relativePath, $deadline); }
    public function move(string $sourcePath, string $targetPath): void { $this->inner->move($sourcePath, $targetPath); }
    public function checksum(string $relativePath, ?float $deadline = null): ?string { return $this->inner->checksum($relativePath, $deadline); }
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array { return $this->inner->listFiles($prefix, $deadline, $cursor); }
}

$root = sys_get_temp_dir() . '/museum-media-cache-' . bin2hex(random_bytes(6));
mkdir($root . '/uploads', 0775, true);
$local = new LocalStorage($root);
$storage = new CountingMediaStorage($local);

try {
    $contentsA = 'aaaa'; $checksumA = hash('sha256', $contentsA); $pathA = 'beilagen/a.bin';
    $contentsB = 'bbbb'; $checksumB = hash('sha256', $contentsB); $pathB = 'beilagen/b.bin';
    $contentsC = 'cccc'; $checksumC = hash('sha256', $contentsC); $pathC = 'beilagen/c.bin';
    $local->putFile($pathA, mediaCacheFixture($contentsA));
    $local->putFile($pathB, mediaCacheFixture($contentsB));
    $local->putFile($pathC, mediaCacheFixture($contentsC));

    $cache = new MuseumMedienCache($root, $storage, 8);
    $first = $cache->fetch($pathA, $checksumA);
    assertMediaCache(is_array($first) && !$first['cache_hit'] && !$first['temporary'], 'First read was not cached');
    assertMediaCache(file_get_contents($first['path']) === $contentsA && $storage->copies === 1, 'Cached bytes are incorrect');
    $second = $cache->fetch($pathA, $checksumA);
    assertMediaCache(is_array($second) && $second['cache_hit'] && $storage->copies === 1, 'Second read did not hit the cache');
    $cacheRoot = $root . '/uploads/.cache';
    clearstatcache(true, $cacheRoot);
    $cacheMode = fileperms($cacheRoot);
    assertMediaCache($cacheMode !== false && ($cacheMode & 0020) === 0020, 'Cache root is not group-writable');

    // Beschaedigte Cachekopien werden nicht ausgeliefert.
    file_put_contents($second['path'], 'xxxx');
    $repaired = $cache->fetch($pathA, $checksumA);
    assertMediaCache(is_array($repaired) && file_get_contents($repaired['path']) === $contentsA && $storage->copies === 2, 'Corrupt cache entry was not repaired');

    $cachedA = $repaired['path'];
    touch($cachedA, time() - 20);
    $cachedB = $cache->fetch($pathB, $checksumB);
    assertMediaCache(is_array($cachedB), 'Second cache entry failed');
    touch($cachedB['path'], time() - 10);
    $staleTemporary = dirname($cachedB['path']) . '/.museum-media-stale';
    file_put_contents($staleTemporary, 'stale');
    touch($staleTemporary, time() - 7200);
    $cachedC = $cache->fetch($pathC, $checksumC);
    assertMediaCache(is_array($cachedC), 'Third cache entry failed');
    assertMediaCache(!is_file($cachedA) && is_file($cachedB['path']) && is_file($cachedC['path']), 'LRU eviction removed the wrong entry');
    assertMediaCache(!is_file($staleTemporary), 'Stale cache temporary file was not removed');

    $disabled = new MuseumMedienCache($root, $storage, 0);
    $temporary = $disabled->fetch($pathA, $checksumA);
    assertMediaCache(is_array($temporary) && $temporary['temporary'], 'Disabled cache did not use a temporary file');
    @unlink($temporary['path']);

    $etag = museum_media_etag($checksumA);
    assertMediaCache(is_string($etag) && str_starts_with($etag, '"sha256-'), 'ETag is not strongly quoted');
    assertMediaCache(museum_media_if_none_match('*', $etag), 'Wildcard If-None-Match failed');
    assertMediaCache(museum_media_if_none_match('"other", W/' . $etag, $etag), 'Weak/list If-None-Match failed');
    assertMediaCache(!museum_media_if_none_match('W/"other"', $etag), 'Unrelated ETag matched');

    museum_media_cache_invalidate($root, $checksumB);
    assertMediaCache(!is_file($cachedB['path']), 'Invalidation kept a deleted attachment in the cache');
    museum_media_cache_invalidate($root, null);

    // Ein strukturell blockierter Cache bildet denselben Kernfall wie ein
    // root:root/0755-Verzeichnis fuer den Webbenutzer deterministisch ab.
    $blockedRoot = $root . '-blocked';
    assertMediaCache(mkdir($blockedRoot . '/uploads', 0775, true), 'Could not create blocked cache fixture');
    file_put_contents($blockedRoot . '/uploads/.cache', 'not-a-directory');
    $blockedLocal = new LocalStorage($blockedRoot);
    $blockedLocal->putFile($pathA, mediaCacheFixture($contentsA));
    $blockedStorage = new CountingMediaStorage($blockedLocal);
    $fallback = (new MuseumMedienCache($blockedRoot, $blockedStorage, 8))->fetch($pathA, $checksumA);
    assertMediaCache(is_array($fallback) && $fallback['temporary'] && !$fallback['cache_hit'], 'Unavailable cache did not fall back to a temporary file');
    assertMediaCache(file_get_contents($fallback['path']) === $contentsA, 'Cache fallback returned incorrect bytes');
    @unlink($fallback['path']);
    mediaCacheRemoveTree($blockedRoot);

    fwrite(STDOUT, "Media cache integration checks passed\n");
} finally {
    mediaCacheRemoveTree($root);
}
