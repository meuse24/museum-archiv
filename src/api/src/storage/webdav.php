<?php
declare(strict_types=1);

final class WebDavStorage implements MuseumStorage, MuseumStorageQuota
{
    private string $baseUrl;
    private string $root;
    private string $user;
    private string $pass;
    private int $timeout;
    private int $retries;
    private int $retryDelayMs;

    /**
     * @param array{
     *   base_url: string,
     *   root: string,
     *   user: string,
     *   pass: string,
     *   timeout: int,
     *   retries?: int,
     *   retry_delay_ms?: int
     * } $config
     */
    public function __construct(array $config)
    {
        $this->baseUrl = rtrim($config['base_url'], '/');
        $this->root = trim($config['root'], '/');
        $this->user = $config['user'];
        $this->pass = $config['pass'];
        $this->timeout = $config['timeout'];
        $this->retries = max(0, (int) ($config['retries'] ?? 2));
        $this->retryDelayMs = max(0, (int) ($config['retry_delay_ms'] ?? 250));
    }

    public function putFile(string $relativePath, string $localPath, ?string $contentType = null): void
    {
        $relativePath = $this->normalizePath($relativePath);
        $dir = dirname($relativePath);
        if ($dir !== '.' && $dir !== '') {
            $this->ensureDirectory($dir);
        }

        $handle = @fopen($localPath, 'rb');
        if (!is_resource($handle)) {
            throw new RuntimeException('webdav_source_unreadable');
        }

        $size = filesize($localPath);
        $url = $this->buildUrl($relativePath);
        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';

        try {
            for ($attempt = 0; $attempt < $attempts; $attempt++) {
                if ($attempt > 0) {
                    $this->sleepBeforeRetry();
                    rewind($handle);
                }

                $ch = $this->initCurl($url);
                curl_setopt($ch, CURLOPT_UPLOAD, true);
                curl_setopt($ch, CURLOPT_INFILE, $handle);
                if ($size !== false) {
                    curl_setopt($ch, CURLOPT_INFILESIZE, (int) $size);
                }
                if ($contentType !== null && $contentType !== '') {
                    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: ' . $contentType]);
                }

                $result = curl_exec($ch);
                $ok = $result !== false;
                $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = $ok ? '' : curl_error($ch);
                curl_close($ch);

                $lastStatus = $status;
                $lastError = $error;

                if ($ok && $status >= 200 && $status < 300) {
                    return;
                }

                if (!$this->shouldRetry($status, $error) || $attempt === $attempts - 1) {
                    break;
                }
            }

            $message = $lastError !== '' ? $lastError : ('webdav_put_failed_' . $lastStatus);
            throw new RuntimeException($message);
        } finally {
            fclose($handle);
        }
    }

    public function delete(string $relativePath): void
    {
        $relativePath = $this->normalizePath($relativePath);
        $url = $this->buildUrl($relativePath);
        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt > 0) {
                $this->sleepBeforeRetry();
            }

            $ch = $this->initCurl($url);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
            curl_setopt($ch, CURLOPT_NOBODY, true);

            $result = curl_exec($ch);
            $ok = $result !== false;
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = $ok ? '' : curl_error($ch);
            curl_close($ch);

            $lastStatus = $status;
            $lastError = $error;

            if ($status === 404) {
                return;
            }
            if ($ok && $status >= 200 && $status < 300) {
                return;
            }

            if (!$this->shouldRetry($status, $error) || $attempt === $attempts - 1) {
                break;
            }
        }

        $message = $lastError !== '' ? $lastError : ('webdav_delete_failed_' . $lastStatus);
        throw new RuntimeException($message);
    }

    public function stream(string $relativePath): bool
    {
        $relativePath = $this->normalizePath($relativePath);
        $url = $this->buildUrl($relativePath);

        $buffer = fopen('php://temp', 'w+b');
        if (!is_resource($buffer)) {
            throw new RuntimeException('webdav_stream_buffer_failed');
        }

        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt > 0) {
                $this->sleepBeforeRetry();
                ftruncate($buffer, 0);
                rewind($buffer);
            }

            $ch = $this->initCurl($url);
            curl_setopt($ch, CURLOPT_FILE, $buffer);

            $result = curl_exec($ch);
            $ok = $result !== false;
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = $ok ? '' : curl_error($ch);
            curl_close($ch);

            $lastStatus = $status;
            $lastError = $error;

            if (!$ok) {
                if (!$this->shouldRetry($status, $error) || $attempt === $attempts - 1) {
                    fclose($buffer);
                    throw new RuntimeException($error !== '' ? $error : 'webdav_stream_failed');
                }
                continue;
            }

            if ($status >= 200 && $status < 300) {
                rewind($buffer);
                while (!feof($buffer)) {
                    $chunk = fread($buffer, 8192);
                    if ($chunk === false) {
                        fclose($buffer);
                        throw new RuntimeException('webdav_stream_failed');
                    }
                    echo $chunk;
                }
                fclose($buffer);
                return true;
            }

            if ($status === 404) {
                fclose($buffer);
                return false;
            }

            if (!$this->shouldRetry($status, '') || $attempt === $attempts - 1) {
                fclose($buffer);
                throw new RuntimeException('webdav_stream_failed_' . $status);
            }
        }

        fclose($buffer);
        $message = $lastError !== '' ? $lastError : ('webdav_stream_failed_' . $lastStatus);
        throw new RuntimeException($message);
    }

    public function copyToFile(string $relativePath, string $localPath): bool
    {
        $relativePath = $this->normalizePath($relativePath);
        $buffer = @fopen($localPath, 'w+b');
        if (!is_resource($buffer)) {
            throw new RuntimeException('webdav_download_target_unwritable');
        }

        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';
        try {
            for ($attempt = 0; $attempt < $attempts; $attempt++) {
                if ($attempt > 0) {
                    $this->sleepBeforeRetry();
                    if (!ftruncate($buffer, 0) || rewind($buffer) === false) {
                        throw new RuntimeException('webdav_download_target_unwritable');
                    }
                }

                $ch = $this->initCurl($this->buildUrl($relativePath));
                curl_setopt($ch, CURLOPT_FILE, $buffer);
                $result = curl_exec($ch);
                $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = $result === false ? curl_error($ch) : '';
                curl_close($ch);
                $lastStatus = $status;
                $lastError = $error;

                if ($result !== false && $status >= 200 && $status < 300) {
                    if (!fflush($buffer)) {
                        throw new RuntimeException('webdav_download_target_unwritable');
                    }
                    return true;
                }
                if ($status === 404) {
                    return false;
                }
                if (!$this->shouldRetry($status, $error) || $attempt === $attempts - 1) {
                    break;
                }
            }
        } finally {
            fclose($buffer);
            if ($lastStatus === 404 || $lastStatus < 200 || $lastStatus >= 300) {
                @unlink($localPath);
            }
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'webdav_download_failed_' . $lastStatus);
    }

    public function exists(string $relativePath, ?float $deadline = null): bool
    {
        $relativePath = $this->normalizePath($relativePath);
        $url = $this->buildUrl($relativePath);
        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt > 0) {
                $this->sleepBeforeRetry($deadline);
            }

            $ch = $this->initCurl($url, $deadline);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'HEAD');
            curl_setopt($ch, CURLOPT_NOBODY, true);

            $result = curl_exec($ch);
            $ok = $result !== false;
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = $ok ? '' : curl_error($ch);
            curl_close($ch);

            $lastStatus = $status;
            $lastError = $error;

            if ($ok && ($status >= 200 && $status < 300)) {
                return true;
            }
            if ($status === 404) {
                return false;
            }
            if ($status === 405) {
                return true;
            }

            if (!$this->shouldRetry($status, $error) || $attempt === $attempts - 1) {
                break;
            }
        }

        $message = $lastError !== '' ? $lastError : ('webdav_head_failed_' . $lastStatus);
        throw new RuntimeException($message);
    }

    public function metadata(string $relativePath, ?float $deadline = null): ?array
    {
        $relativePath = $this->normalizePath($relativePath);
        $ch = $this->initCurl($this->buildUrl($relativePath), $deadline);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PROPFIND');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Depth: 0', 'Content-Type: application/xml']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '<?xml version="1.0"?><propfind xmlns="DAV:"><prop><getcontentlength/><getlastmodified/></prop></propfind>');
        curl_setopt($ch, CURLOPT_FAILONERROR, false);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        if ($status === 404) {
            return null;
        }
        if (!is_string($body) || $status !== 207) {
            throw new RuntimeException($error !== '' ? $error : 'webdav_metadata_failed_' . $status);
        }
        $xml = @simplexml_load_string($body);
        if ($xml === false) {
            throw new RuntimeException('webdav_metadata_invalid_xml');
        }
        $xml->registerXPathNamespace('d', 'DAV:');
        $size = $this->davIntegerProperty($xml, 'getcontentlength');
        $modified = $this->davStringProperty($xml, 'getlastmodified');
        return ['size' => $size, 'modified_at' => strtotime($modified ?? '') ?: 0];
    }

    public function move(string $sourcePath, string $targetPath): void
    {
        $sourcePath = $this->normalizePath($sourcePath);
        $targetPath = $this->normalizePath($targetPath);
        $this->ensureDirectory(dirname($targetPath));
        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt > 0) {
                $this->sleepBeforeRetry();
            }
            $ch = $this->initCurl($this->buildUrl($sourcePath));
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'MOVE');
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Destination: ' . $this->buildUrl($targetPath), 'Overwrite: F']);
            curl_setopt($ch, CURLOPT_FAILONERROR, false);
            $result = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = $result === false ? curl_error($ch) : '';
            curl_close($ch);
            $lastStatus = $status;
            $lastError = $error;

            if ($result !== false && in_array($status, [201, 204], true)) {
                return;
            }

            $retryable = $this->shouldRetry($status, $error);
            // MOVE ist atomar, seine Antwort kann aber verloren gehen. Liegt
            // danach das Ziel vor und ist die Quelle verschwunden, hat dieser
            // oder ein paralleler identischer Lauf die Beförderung bereits
            // erfolgreich abgeschlossen. Overwrite: F verhindert dabei,
            // dass ein fremdes Ziel ueberschrieben wird.
            if ($retryable || in_array($status, [404, 409, 412], true)) {
                try {
                    $targetExists = $this->exists($targetPath);
                    $sourceExists = $this->exists($sourcePath);
                    if ($targetExists && !$sourceExists) {
                        return;
                    }
                    // Ziel und Quelle gleichzeitig bedeuten eine echte
                    // Kollision. Ein Retry koennte daran nichts aendern.
                    if ($targetExists) {
                        break;
                    }
                } catch (Throwable) {
                    // Die Zustandspruefung kann am selben transienten Fehler
                    // scheitern. Dann bleibt fuer retrybare Antworten der
                    // normale Wiederholungsweg erhalten.
                }
            }

            if (!$retryable || $attempt === $attempts - 1) {
                break;
            }
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'webdav_move_failed_' . $lastStatus);
    }

    public function checksum(string $relativePath, ?float $deadline = null): ?string
    {
        $buffer = tmpfile();
        if (!is_resource($buffer)) {
            throw new RuntimeException('webdav_checksum_buffer_failed');
        }
        try {
            $ch = $this->initCurl($this->buildUrl($this->normalizePath($relativePath)), $deadline);
            curl_setopt($ch, CURLOPT_FILE, $buffer);
            $result = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($status === 404) {
                return null;
            }
            if ($result === false || $status < 200 || $status >= 300) {
                throw new RuntimeException('webdav_checksum_failed_' . $status);
            }
            rewind($buffer);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $buffer);
            return hash_final($hash);
        } finally {
            fclose($buffer);
        }
    }

    /**
     * Listet rekursiv auf - Verzeichnis fuer Verzeichnis mit `Depth: 1`.
     *
     * Ein einzelnes `Depth: infinity` waere weniger Code und weniger Anfragen,
     * scheitert bei Nextcloud/SabreDAV aber grundsaetzlich mit 412 ("Depth
     * infinity not supported"); World4You betreibt genau das. Der Abstieg von
     * Hand ist daher kein Umweg, sondern der einzige Weg, der dort ueberhaupt
     * eine Liste liefert.
     */
    public function listFiles(string $prefix, ?float $deadline = null, ?array $cursor = null): array
    {
        $prefix = $this->normalizePath($prefix);
        $rootPath = rtrim(rawurldecode((string) parse_url($this->buildUrl(''), PHP_URL_PATH)), '/');

        $files = [];
        $offen = isset($cursor['queue']) && is_array($cursor['queue'])
            ? array_values(array_filter($cursor['queue'], 'is_string'))
            : [$prefix];
        // Ein Verzeichnis, das sich selbst enthaelt, gaebe es nur bei einer
        // fehlerhaften Gegenstelle - eine Endlosschleife im Wartungslauf waere
        // aber teuer genug, um sie auszuschliessen.
        $besucht = isset($cursor['visited']) && is_array($cursor['visited'])
            ? array_fill_keys(array_values(array_filter($cursor['visited'], 'is_string')), true)
            : [];

        while ($offen !== []) {
            // Jedes Verzeichnis kostet eine eigene Anfrage. Ein Bestand mit
            // vielen Exponaten sprengt damit die Laufzeit eines Webrequests,
            // lange bevor der Aufrufer die erste Datei zu sehen bekommt.
            if ($deadline !== null && microtime(true) >= $deadline) {
                break;
            }

            $verzeichnis = array_shift($offen);
            if (isset($besucht[$verzeichnis])) {
                continue;
            }
            $besucht[$verzeichnis] = true;

            $antwort = $this->propfindDepthOne($verzeichnis, $deadline);
            if ($antwort === null) {
                continue;
            }

            foreach ($antwort->xpath('//d:response') ?: [] as $response) {
                $href = (string) ($response->xpath('d:href')[0] ?? '');
                if ($href === '') {
                    continue;
                }
                $urlPath = rtrim(rawurldecode((string) parse_url($href, PHP_URL_PATH)), '/');
                if ($urlPath !== $rootPath && !str_starts_with($urlPath, $rootPath . '/')) {
                    continue;
                }
                $path = ltrim(substr($urlPath, strlen($rootPath)), '/');
                // Jede Antwort enthaelt das abgefragte Verzeichnis selbst.
                // Ohne diese Zeile stiege der Lauf endlos in denselben Ordner.
                if ($path === $verzeichnis || $path === '') {
                    continue;
                }

                $collections = $response->xpath('.//d:resourcetype/d:collection');
                if ($collections !== false && count($collections) > 0) {
                    $offen[] = $path;
                    continue;
                }

                $modified = (string) ($response->xpath('.//d:getlastmodified')[0] ?? '');
                $sizeRaw = trim((string) ($response->xpath('.//d:getcontentlength')[0] ?? ''));
                $files[] = [
                    'path' => $path,
                    'modified_at' => strtotime($modified) ?: 0,
                    'size' => preg_match('/^[0-9]+$/', $sizeRaw) ? (int) $sizeRaw : null,
                ];
            }
        }

        usort($files, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
        if ($offen === []) {
            return ['files' => $files, 'complete' => true, 'cursor' => null];
        }
        return [
            'files' => $files,
            'complete' => false,
            'cursor' => ['queue' => array_values($offen), 'visited' => array_keys($besucht)],
        ];
    }

    /**
     * Ein PROPFIND mit `Depth: 1`. Gibt null zurueck, wenn das Verzeichnis
     * nicht existiert - ein noch nie bespieltes `beilagen/` ist kein Fehler,
     * sondern eine leere Liste.
     */
    private function propfindDepthOne(string $relativeDir, ?float $deadline = null): ?SimpleXMLElement
    {
        $ch = $this->initCurl($this->buildUrl($relativeDir), $deadline);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PROPFIND');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Depth: 1', 'Content-Type: application/xml']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '<?xml version="1.0"?><propfind xmlns="DAV:"><prop><resourcetype/><getlastmodified/><getcontentlength/></prop></propfind>');
        curl_setopt($ch, CURLOPT_FAILONERROR, false);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status === 404) {
            return null;
        }
        if (!is_string($body) || $status !== 207) {
            throw new RuntimeException('webdav_list_failed_' . $status);
        }

        $xml = @simplexml_load_string($body);
        if ($xml === false) {
            throw new RuntimeException('webdav_list_invalid_xml');
        }
        $xml->registerXPathNamespace('d', 'DAV:');
        return $xml;
    }

    /**
     * @return array{ok: bool, status: int, error: string, duration_ms: int}
     */
    public function healthCheck(): array
    {
        $url = $this->buildUrl('');
        $ch = $this->initCurl($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PROPFIND');
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Depth: 0']);
        curl_setopt($ch, CURLOPT_FAILONERROR, false);

        $start = microtime(true);
        $result = curl_exec($ch);
        $duration = (int) round((microtime(true) - $start) * 1000);
        $ok = $result !== false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $ok ? '' : curl_error($ch);
        curl_close($ch);

        $success = $ok && in_array($status, [200, 204, 207], true);

        return [
            'ok' => $success,
            'status' => (int) $status,
            'error' => $error,
            'duration_ms' => $duration,
        ];
    }

    /** Enthaelt das Verzeichnis keine Datei? Ordner sind erlaubt. null = es existiert nicht. */
    public function istLeer(): ?bool
    {
        if ($this->propfindDepthOne('') === null) { return null; }
        // listFiles() lehnt die Wurzel als Praefix ab, als Startpunkt des Laufs ist sie gueltig.
        $liste = $this->listFiles('beilagen', microtime(true) + 60, ['queue' => ['']]);
        return $liste['files'] === [] && $liste['complete'];
    }

    /** @return list<array{path: string, modified_at: int, size: int|null}> alle Dateien ab der Wurzel, ohne Zeitgrenze */
    public function alleDateien(): array
    {
        return $this->listFiles('beilagen', null, ['queue' => ['']])['files'];
    }

    /** @return array{used_bytes: int, available_bytes: int, capacity_bytes: int}|null */
    public function quota(): ?array
    {
        $ch = $this->initCurl($this->buildUrl(''));
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PROPFIND');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Depth: 0', 'Content-Type: application/xml']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '<?xml version="1.0"?><propfind xmlns="DAV:"><prop><quota-used-bytes/><quota-available-bytes/></prop></propfind>');
        curl_setopt($ch, CURLOPT_FAILONERROR, false);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $body === false ? curl_error($ch) : '';
        curl_close($ch);

        if (!is_string($body) || $status !== 207) {
            throw new RuntimeException($error !== '' ? $error : 'webdav_quota_failed_' . $status);
        }
        $xml = @simplexml_load_string($body);
        if ($xml === false) {
            throw new RuntimeException('webdav_quota_invalid_xml');
        }
        $xml->registerXPathNamespace('d', 'DAV:');
        $used = $this->davIntegerProperty($xml, 'quota-used-bytes');
        $available = $this->davIntegerProperty($xml, 'quota-available-bytes');
        if ($used === null || $available === null || $used > PHP_INT_MAX - $available) {
            return null;
        }
        return [
            'used_bytes' => $used,
            'available_bytes' => $available,
            'capacity_bytes' => $used + $available,
        ];
    }

    private function davIntegerProperty(SimpleXMLElement $xml, string $property): ?int
    {
        $value = $this->davStringProperty($xml, $property);
        if ($value === null) { return null; }
        if (!preg_match('/^[0-9]+$/', $value)) {
            return null;
        }
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        return is_int($integer) ? $integer : null;
    }

    private function davStringProperty(SimpleXMLElement $xml, string $property): ?string
    {
        $values = $xml->xpath('//d:propstat[contains(d:status, " 200 ")]/d:prop/d:' . $property);
        if ($values === false || !isset($values[0])) {
            return null;
        }
        return trim((string) $values[0]);
    }

    private function ensureDirectory(string $relativeDir): void
    {
        $relativeDir = trim($relativeDir, '/');
        if ($relativeDir === '') {
            return;
        }

        $segments = array_filter(explode('/', $relativeDir), static fn ($segment) => $segment !== '');
        $path = '';
        foreach ($segments as $segment) {
            $path = $path === '' ? $segment : $path . '/' . $segment;
            $this->mkcol($path);
        }
    }

    private function mkcol(string $relativeDir): void
    {
        $url = $this->buildUrl($relativeDir);
        $attempts = $this->retries + 1;
        $lastStatus = 0;
        $lastError = '';

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt > 0) {
                $this->sleepBeforeRetry();
            }

            $ch = $this->initCurl($url);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'MKCOL');
            curl_setopt($ch, CURLOPT_NOBODY, true);
            curl_setopt($ch, CURLOPT_FAILONERROR, false);

            $result = curl_exec($ch);
            $ok = $result !== false;
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = $ok ? '' : curl_error($ch);
            curl_close($ch);

            $lastStatus = $status;
            $lastError = $error;

            if ($status === 201 || $status === 405) {
                return;
            }

            if (!$this->shouldRetry($status, $error) || $attempt === $attempts - 1) {
                break;
            }
        }

        $message = $lastError !== '' ? $lastError : ('webdav_mkcol_failed_' . $lastStatus);
        throw new RuntimeException($message);
    }

    private function buildUrl(string $relativePath): string
    {
        $path = $this->root;
        if ($relativePath !== '') {
            $path .= '/' . ltrim($relativePath, '/');
        }
        return $this->baseUrl . '/' . $path;
    }

    private function normalizePath(string $relativePath): string
    {
        $decoded = rawurldecode($relativePath);
        if (str_contains($decoded, "\0")) {
            throw new RuntimeException('webdav_invalid_path');
        }

        $normalized = ltrim(str_replace('\\', '/', $decoded), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            throw new RuntimeException('webdav_invalid_path');
        }
        return $normalized;
    }

    /**
     * @return CurlHandle|resource
     */
    private function initCurl(string $url, ?float $deadline = null)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->user . ':' . $this->pass);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        if ($deadline === null) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        } else {
            $remainingMs = (int) floor(($deadline - microtime(true)) * 1000);
            if ($remainingMs <= 0) {
                curl_close($ch);
                throw new RuntimeException('webdav_deadline_exceeded');
            }
            $timeoutMs = max(1, min($this->timeout * 1000, $remainingMs));
            curl_setopt($ch, CURLOPT_TIMEOUT_MS, $timeoutMs);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, $timeoutMs);
        }
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        return $ch;
    }

    private function shouldRetry(int $status, string $error): bool
    {
        if ($error !== '') {
            return true;
        }
        if (in_array($status, [408, 429], true)) {
            return true;
        }
        return $status >= 500 && $status <= 599;
    }

    private function sleepBeforeRetry(?float $deadline = null): void
    {
        if ($this->retryDelayMs <= 0) {
            return;
        }
        $delayMicroseconds = $this->retryDelayMs * 1000;
        if ($deadline !== null) {
            $remainingMicroseconds = (int) floor(($deadline - microtime(true)) * 1_000_000);
            if ($remainingMicroseconds <= $delayMicroseconds) {
                throw new RuntimeException('webdav_deadline_exceeded');
            }
        }
        usleep($delayMicroseconds);
    }
}
