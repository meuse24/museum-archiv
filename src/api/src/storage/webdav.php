<?php
declare(strict_types=1);

final class WebDavStorage implements MuseumStorage
{
    private string $baseUrl;
    private string $root;
    private string $user;
    private string $pass;
    private int $timeout;

    /**
     * @param array{base_url: string, root: string, user: string, pass: string, timeout: int} $config
     */
    public function __construct(array $config)
    {
        $this->baseUrl = rtrim($config['base_url'], '/');
        $this->root = trim($config['root'], '/');
        $this->user = $config['user'];
        $this->pass = $config['pass'];
        $this->timeout = $config['timeout'];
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
        fclose($handle);

        if ($ok && $status >= 200 && $status < 300) {
            return;
        }

        $message = $error !== '' ? $error : ('webdav_put_failed_' . $status);
        throw new RuntimeException($message);
    }

    public function delete(string $relativePath): void
    {
        $relativePath = $this->normalizePath($relativePath);
        $url = $this->buildUrl($relativePath);
        $ch = $this->initCurl($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_NOBODY, true);

        $result = curl_exec($ch);
        $ok = $result !== false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $ok ? '' : curl_error($ch);
        curl_close($ch);

        if ($status === 404) {
            return;
        }
        if ($ok && $status >= 200 && $status < 300) {
            return;
        }

        $message = $error !== '' ? $error : ('webdav_delete_failed_' . $status);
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

        $ch = $this->initCurl($url);
        curl_setopt($ch, CURLOPT_FILE, $buffer);

        $result = curl_exec($ch);
        $ok = $result !== false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $ok ? '' : curl_error($ch);
        curl_close($ch);

        if (!$ok) {
            fclose($buffer);
            throw new RuntimeException($error !== '' ? $error : 'webdav_stream_failed');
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

        fclose($buffer);
        return false;
    }

    public function exists(string $relativePath): bool
    {
        $relativePath = $this->normalizePath($relativePath);
        $url = $this->buildUrl($relativePath);
        $ch = $this->initCurl($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'HEAD');
        curl_setopt($ch, CURLOPT_NOBODY, true);

        $result = curl_exec($ch);
        $ok = $result !== false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $ok ? '' : curl_error($ch);
        curl_close($ch);

        if ($ok && ($status >= 200 && $status < 300)) {
            return true;
        }
        if ($status === 404) {
            return false;
        }
        if ($status === 405) {
            return true;
        }

        $message = $error !== '' ? $error : ('webdav_head_failed_' . $status);
        throw new RuntimeException($message);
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
        $ch = $this->initCurl($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'MKCOL');
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_FAILONERROR, false);

        $result = curl_exec($ch);
        $ok = $result !== false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $ok ? '' : curl_error($ch);
        curl_close($ch);

        if ($status === 201 || $status === 405) {
            return;
        }

        $message = $error !== '' ? $error : ('webdav_mkcol_failed_' . $status);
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
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            throw new RuntimeException('webdav_invalid_path');
        }
        return $normalized;
    }

    private function initCurl(string $url)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->user . ':' . $this->pass);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        return $ch;
    }
}
