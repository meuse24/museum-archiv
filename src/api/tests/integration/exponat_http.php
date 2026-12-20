<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/storage.php';
require_once __DIR__ . '/testumgebung.php';

function assertExponatHttp(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: mixed} */
function exponatHttpRequest(string $url, string $cookieJar, string $method = 'GET', ?array $body = null, array $headers = []): array
{
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('curl could not be initialized');
    }
    $requestHeaders = ['Accept: application/json'];
    if ($body !== null) {
        $requestHeaders[] = 'Content-Type: application/json';
    }
    foreach ($headers as $name => $value) {
        $requestHeaders[] = $name . ': ' . $value;
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($raw)) {
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    $decoded = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    return ['status' => $status, 'body' => $decoded];
}

/** @return array{status: int, body: mixed} */
function exponatHttpUpload(string $url, string $cookieJar, string $file, string $csrf, array $fields = [], string $mime = 'application/pdf', string $name = 'Inventarkarte.pdf'): array
{
    $handle = curl_init($url);
    $fields['file'] = new CURLFile($file, $mime, $name);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-CSRF-Token: ' . $csrf],
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    return ['status' => $status, 'body' => is_string($raw) && $raw !== '' ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null];
}

/** @return array{status: int, headers: string, body: string} */
function exponatHttpDownload(string $url, string $cookieJar, array $headers = []): array
{
    $handle = curl_init($url);
    $requestHeaders = [];
    foreach ($headers as $name => $value) { $requestHeaders[] = $name . ': ' . $value; }
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $requestHeaders, CURLOPT_COOKIEFILE => $cookieJar, CURLOPT_TIMEOUT => 10]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    curl_close($handle);
    assertExponatHttp(is_string($raw), 'Attachment download failed');
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => substr($raw, $headerSize)];
}

museum_test_bremse_zuruecksetzen();

// Prüf- und Aufräumläufe nur in der isolierten Testumgebung, nie gegen uploads/.
require_once __DIR__ . '/../testdatenbank.php';
museum_testlauf_pruefen();
$config = museum_database_config();
assertExponatHttp($config['name'] === 'museum_test', 'Integration test requires museum_test');
$pdo = museum_create_pdo($config);
$suffix = bin2hex(random_bytes(6));
$username = 'http_' . $suffix;
$password = 'Http-Test-' . $suffix;
$cookieJar = tempnam(sys_get_temp_dir(), 'museum-http-cookie-');
$serverLog = tempnam(sys_get_temp_dir(), 'museum-http-server-');
assertExponatHttp(is_string($cookieJar) && is_string($serverLog), 'Temporary files could not be created');
$port = random_int(18100, 18999);
$baseUrl = 'http://127.0.0.1:' . $port . '/api/v1';
$documentRoot = dirname(__DIR__, 3);
$process = null;
$limitProcess = null;
$exponatId = null;
$duplicateId = null;
$attachmentFile = tempnam(sys_get_temp_dir(), 'museum-http-attachment-');
$secondAttachmentFile = tempnam(sys_get_temp_dir(), 'museum-http-attachment-');
$imageAttachmentFile = tempnam(sys_get_temp_dir(), 'museum-http-image-');
$iniLimitFile = tempnam(sys_get_temp_dir(), 'museum-http-ini-limit-');
$postLimitFile = tempnam(sys_get_temp_dir(), 'museum-http-post-limit-');
$limitServerLog = tempnam(sys_get_temp_dir(), 'museum-http-limit-server-');
$attachmentPaths = [];
$cacheTestPath = null;
$previousNumber = (int) $pdo->query(
    "SELECT letzter_wert FROM nummernkreis WHERE kreis = CONCAT('objekt-', YEAR(CURDATE()))"
)->fetchColumn();

try {
    // Der temporaere PHP-Server erbt die Einstellung. So prueft der HTTP-Test
    // mit einer kleinen Fixture trotzdem die harte Kantenbegrenzung.
    putenv('MUSEUM_IMAGE_MAX_EDGE_PX=120');
    $pdo->prepare(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle) VALUES (:name, :hash, CONCAT(UUID(), '@example.invalid'), CURRENT_TIMESTAMP, 'HTTP-Test', 'admin')"
    )->execute(['name' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $serverLog, 'a'],
        2 => ['file', $serverLog, 'a'],
    ];
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot], $descriptors, $pipes);
    assertExponatHttp(is_resource($process), 'Temporary HTTP server could not be started');
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $health = exponatHttpRequest($baseUrl . '/kataloge/index.php?_path=standorte', $cookieJar);
            $ready = $health['status'] === 200;
        } catch (Throwable) {
            $ready = false;
        }
        if ($ready) {
            break;
        }
    }
    assertExponatHttp($ready, 'Temporary HTTP server did not become ready');

    $login = exponatHttpRequest($baseUrl . '/auth/index.php?_path=login', $cookieJar, 'POST', [
        'username' => $username,
        'password' => $password,
    ]);
    assertExponatHttp($login['status'] === 200 && $login['body']['role'] === 'admin', 'Login failed');
    $csrf = exponatHttpRequest($baseUrl . '/auth/index.php?_path=csrf-token', $cookieJar);
    assertExponatHttp($csrf['status'] === 200 && is_string($csrf['body']['csrf_token'] ?? null), 'CSRF request failed');
    $csrfHeaders = ['X-CSRF-Token' => $csrf['body']['csrf_token']];
    $environmentHealth = exponatHttpRequest($baseUrl . '/admin/index.php?_path=webdav-health', $cookieJar);
    assertExponatHttp(
        $environmentHealth['status'] === 200
        && $environmentHealth['body']['mode'] === 'local'
        && $environmentHealth['body']['image_processing']['gd'] === true
        && $environmentHealth['body']['image_processing']['exif'] === true
        && $environmentHealth['body']['image_processing']['webp'] === true
        && $environmentHealth['body']['image_processing']['ready'] === true
        && is_string($environmentHealth['body']['php_limits']['upload_max_filesize'] ?? null)
        && is_int($environmentHealth['body']['php_limits']['upload_max_filesize_bytes'] ?? null)
        && is_string($environmentHealth['body']['php_limits']['post_max_size'] ?? null)
        && is_int($environmentHealth['body']['php_limits']['max_execution_time_seconds'] ?? null),
        'Image-processing health check failed'
    );

    $detailtypId = (int) $pdo->query("SELECT id FROM katalog_detailtyp WHERE code = 'dt_abzeichen'")->fetchColumn();
    $created = exponatHttpRequest($baseUrl . '/exponate/index.php', $cookieJar, 'POST', [
        'detailtyp_id' => $detailtypId,
        'bezeichnung' => 'HTTP-Integration ' . $suffix,
        'detail' => ['hat_etui' => true],
    ], $csrfHeaders);
    assertExponatHttp($created['status'] === 201 && (int) $created['body']['version'] === 1, 'HTTP create failed');
    $exponatId = (int) $created['body']['id'];

    // Eigener Server mit kleinen Grenzen: So prueft der Durchstich die beiden
    // PHP-Ablehnungen real, ohne die regulaeren Uploadtests zu verkleinern.
    $limitPort = random_int(19000, 19899);
    $limitBaseUrl = 'http://127.0.0.1:' . $limitPort . '/api/v1';
    assertExponatHttp(is_string($limitServerLog), 'Limit server log fixture failed');
    $limitDescriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $limitServerLog, 'a'],
        2 => ['file', $limitServerLog, 'a'],
    ];
    $limitProcess = proc_open([
        PHP_BINARY,
        '-d', 'post_max_size=1M',
        '-d', 'upload_max_filesize=512K',
        '-S', '127.0.0.1:' . $limitPort,
        '-t', $documentRoot,
    ], $limitDescriptors, $limitPipes);
    assertExponatHttp(is_resource($limitProcess), 'Limit HTTP server could not be started');
    fclose($limitPipes[0]);
    $limitReady = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        usleep(100_000);
        try {
            $limitHealth = exponatHttpRequest($limitBaseUrl . '/admin/index.php?_path=webdav-health', $cookieJar);
            $limitReady = $limitHealth['status'] === 200;
        } catch (Throwable) {
            $limitReady = false;
        }
        if ($limitReady) {
            break;
        }
    }
    assertExponatHttp($limitReady, 'Limit HTTP server did not become ready');
    assertExponatHttp(
        ($limitHealth['body']['php_limits']['effective_upload_max_bytes'] ?? null) === 512 * 1024,
        'Health check did not report the effective PHP upload limit'
    );
    assertExponatHttp(
        is_string($iniLimitFile) && file_put_contents($iniLimitFile, str_repeat('i', 700 * 1024)) !== false,
        'INI limit fixture failed'
    );
    $iniRejected = exponatHttpUpload(
        $limitBaseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen',
        $cookieJar,
        $iniLimitFile,
        $csrf['body']['csrf_token']
    );
    assertExponatHttp(
        $iniRejected['status'] === 413
        && ($iniRejected['body']['error'] ?? null) === 'request_too_large'
        && ($iniRejected['body']['max_bytes'] ?? null) === 512 * 1024
        && ($iniRejected['body']['php_upload_error'] ?? null) === UPLOAD_ERR_INI_SIZE,
        'upload_max_filesize rejection was not translated end to end'
    );
    assertExponatHttp(
        is_string($postLimitFile) && file_put_contents($postLimitFile, str_repeat('p', 2 * 1024 * 1024)) !== false,
        'POST limit fixture failed'
    );
    $postRejected = exponatHttpUpload(
        $limitBaseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen',
        $cookieJar,
        $postLimitFile,
        $csrf['body']['csrf_token']
    );
    assertExponatHttp(
        $postRejected['status'] === 413
        && ($postRejected['body']['error'] ?? null) === 'request_too_large'
        && ($postRejected['body']['max_bytes'] ?? null) === 1024 * 1024
        && ($postRejected['body']['limit_source'] ?? null) === 'post_max_size'
        && (int) ($postRejected['body']['received_bytes'] ?? 0) > 1024 * 1024,
        'post_max_size rejection was not translated end to end'
    );

    $listed = exponatHttpRequest(
        $baseUrl . '/exponate/index.php?detailtyp_id=' . $detailtypId . '&erfassungs_status=entwurf&page=1&pageSize=20',
        $cookieJar
    );
    assertExponatHttp(
        $listed['status'] === 200
        && (int) $listed['body']['totalItems'] >= 1
        && in_array($exponatId, array_map(static fn (array $row): int => (int) $row['id'], $listed['body']['items']), true),
        'HTTP v2 list filters failed'
    );
    $searched = exponatHttpRequest(
        $baseUrl . '/exponate/index.php?q=' . rawurlencode('Integration ' . $suffix) . '&page=1&pageSize=20',
        $cookieJar
    );
    assertExponatHttp(
        $searched['status'] === 200
        && ($searched['body']['searchMode'] ?? null) === 'fulltext_like'
        && in_array($exponatId, array_map(static fn (array $row): int => (int) $row['id'], $searched['body']['items']), true),
        'HTTP v2 fulltext search failed'
    );
    $tooLongSearch = exponatHttpRequest($baseUrl . '/exponate/index.php?q=' . str_repeat('x', 201), $cookieJar);
    assertExponatHttp(
        $tooLongSearch['status'] === 400 && ($tooLongSearch['body']['fields']['q'] ?? null) === 'too_long',
        'HTTP v2 search length validation failed'
    );
    $listedItem = exponatHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId, $cookieJar);
    assertExponatHttp(
        $listedItem['status'] === 200
        && $listedItem['body']['objektnummer'] === $created['body']['objektnummer']
        && $listedItem['body']['titel'] === $created['body']['bezeichnung'],
        'HTTP v2 list item presentation failed'
    );
    $invalidHierarchy = exponatHttpRequest($baseUrl . '/exponate/index.php?raum_id=1', $cookieJar);
    assertExponatHttp(
        $invalidHierarchy['status'] === 400
        && ($invalidHierarchy['body']['fields']['standort_id'] ?? null) === 'required_for_raum_id',
        'HTTP v2 list hierarchy validation failed'
    );

    assertExponatHttp(is_string($attachmentFile) && file_put_contents($attachmentFile, "%PDF-1.4\nHTTP attachment " . $suffix) !== false, 'Attachment fixture failed');
    $uploaded = exponatHttpUpload(
        $baseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen',
        $cookieJar,
        $attachmentFile,
        $csrf['body']['csrf_token'],
        ['beschriftung' => 'Vorderansicht', 'ist_titelbild' => '1']
    );
    assertExponatHttp($uploaded['status'] === 201 && ($uploaded['body']['ist_titelbild'] ?? false) === true, 'HTTP attachment upload failed');
    assertExponatHttp(!array_key_exists('dateiname', $uploaded['body']) && !array_key_exists('relativer_pfad', $uploaded['body']) && !array_key_exists('pruefsumme', $uploaded['body']), 'HTTP attachment response leaked internal storage data');
    $duplicateUpload = exponatHttpUpload($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen', $cookieJar, $attachmentFile, $csrf['body']['csrf_token']);
    assertExponatHttp($duplicateUpload['status'] === 409 && $duplicateUpload['body']['error'] === 'duplicate_attachment', 'Duplicate checksum was not rejected');

    assertExponatHttp(is_string($imageAttachmentFile), 'Image attachment fixture failed');
    $image = imagecreatetruecolor(600, 300);
    imagefilledrectangle($image, 0, 0, 599, 299, imagecolorallocate($image, 40, 100, 180));
    imagepng($image, $imageAttachmentFile); imagedestroy($image);
    $imageUpload = exponatHttpUpload(
        $baseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen',
        $cookieJar,
        $imageAttachmentFile,
        $csrf['body']['csrf_token'],
        [],
        'image/png',
        'grosses-bild.png'
    );
    assertExponatHttp(
        $imageUpload['status'] === 201
        && $imageUpload['body']['mime_typ'] === 'image/jpeg'
        && (int) $imageUpload['body']['dateigroesse'] > 0,
        'HTTP image compression failed'
    );
    $storedImage = $pdo->prepare('SELECT relativer_pfad, dateiname, mime_typ, dateigroesse, pruefsumme FROM exponat_beilage WHERE id = :id');
    $storedImage->execute(['id' => $imageUpload['body']['id']]);
    $storedImage = $storedImage->fetch();
    $storedImagePath = museum_project_root(dirname(__DIR__, 4)) . '/uploads/' . $storedImage['relativer_pfad'] . $storedImage['dateiname'];
    $storedDimensions = getimagesize($storedImagePath);
    assertExponatHttp(
        str_ends_with($storedImage['dateiname'], '.jpg')
        && $storedImage['mime_typ'] === 'image/jpeg'
        && (int) $storedImage['dateigroesse'] === filesize($storedImagePath)
        && hash_file('sha256', $storedImagePath) === $storedImage['pruefsumme']
        && $storedDimensions[0] === 120
        && $storedDimensions[1] === 60,
        'Stored image metadata/checksum do not describe the compressed file'
    );
    $downloadUrl = 'http://127.0.0.1:' . $port . $uploaded['body']['download_url'];
    $download = exponatHttpDownload($downloadUrl, $cookieJar);
    assertExponatHttp($download['status'] === 200 && str_contains($download['headers'], $created['body']['objektnummer'] . '_Vorderansicht.pdf'), 'Download name does not use current object number');
    assertExponatHttp(!preg_match('/[0-9a-f]{8}-[0-9a-f-]{27}/i', $download['headers']), 'Download exposed UUID');
    assertExponatHttp((bool) preg_match('/^Cache-Control:\s*private,\s*no-cache/im', $download['headers']), 'Download cache policy is missing');
    assertExponatHttp((bool) preg_match('/^ETag:\s*("sha256-[0-9a-f]{64}")/im', $download['headers'], $etagMatch), 'Download ETag is missing or invalid');
    $downloadEtag = $etagMatch[1];
    // Nach dem ersten Abruf darf selbst eine nicht mehr erreichbare Quelle
    // keinen zweiten Storage-Zugriff erzwingen: Die vollstaendige Cachekopie
    // reicht fuer eine erneute 200-Antwort.
    $storedPdf = $pdo->prepare('SELECT CONCAT(relativer_pfad, dateiname) AS path, pruefsumme FROM exponat_beilage WHERE id = :id');
    $storedPdf->execute(['id' => $uploaded['body']['id']]);
    $storedPdf = $storedPdf->fetch();
    $storedPdfPath = museum_project_root(dirname(__DIR__, 4)) . '/uploads/' . (string) $storedPdf['path'];
    $cacheTestPath = museum_project_root(dirname(__DIR__, 4)) . '/uploads/.cache/' . substr((string) $storedPdf['pruefsumme'], 0, 2) . '/' . $storedPdf['pruefsumme'] . '.bin';
    @unlink($storedPdfPath);
    $cachedDownload = exponatHttpDownload($downloadUrl, $cookieJar);
    assertExponatHttp($cachedDownload['status'] === 200 && $cachedDownload['body'] === $download['body'], 'Second download missed the server cache');
    $conditional = exponatHttpDownload($downloadUrl, $cookieJar, ['If-None-Match' => '"unrelated", W/' . $downloadEtag]);
    assertExponatHttp($conditional['status'] === 304 && $conditional['body'] === '', 'Weak/list If-None-Match did not return 304');
    $wildcard = exponatHttpDownload($downloadUrl, $cookieJar, ['If-None-Match' => '*']);
    assertExponatHttp($wildcard['status'] === 304 && $wildcard['body'] === '', 'Wildcard If-None-Match did not return 304');
    $correctedNumber = 'HTTP-CORR-' . strtoupper($suffix);
    $pdo->prepare('UPDATE exponat SET objektnummer = :nummer WHERE id = :id')->execute(['nummer' => $correctedNumber, 'id' => $exponatId]);
    $renamedDownload = exponatHttpDownload($downloadUrl, $cookieJar);
    assertExponatHttp(str_contains($renamedDownload['headers'], $correctedNumber . '_Vorderansicht.pdf'), 'Download did not use corrected current object number');
    assertExponatHttp(is_string($secondAttachmentFile) && file_put_contents($secondAttachmentFile, "%PDF-1.4\nSecond title " . $suffix) !== false, 'Second attachment fixture failed');
    $secondTitle = exponatHttpUpload($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen', $cookieJar, $secondAttachmentFile, $csrf['body']['csrf_token'], ['ist_titelbild' => '1']);
    assertExponatHttp($secondTitle['status'] === 409 && $secondTitle['body']['error'] === 'duplicate_titelbild', 'Second active title image was not rejected');
    $deletedAttachment = exponatHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen/' . $uploaded['body']['id'], $cookieJar, 'DELETE', null, $csrfHeaders);
    assertExponatHttp($deletedAttachment['status'] === 200 && $deletedAttachment['body']['deleted'] === true, 'Attachment soft delete failed');
    $replacementTitle = exponatHttpUpload($baseUrl . '/exponate/index.php?_path=' . $exponatId . '/beilagen', $cookieJar, $secondAttachmentFile, $csrf['body']['csrf_token'], ['ist_titelbild' => '1']);
    assertExponatHttp($replacementTitle['status'] === 201 && $replacementTitle['body']['ist_titelbild'] === true, 'Soft-deleted title image blocked replacement');

    $duplicated = exponatHttpRequest(
        $baseUrl . '/exponate/index.php?_path=' . $exponatId . '/duplizieren',
        $cookieJar,
        'POST',
        [],
        $csrfHeaders
    );
    assertExponatHttp(
        $duplicated['status'] === 201
        && (int) $duplicated['body']['id'] !== $exponatId
        && (int) $duplicated['body']['detailtyp_id'] === $detailtypId
        && $duplicated['body']['erfassungs_status'] === 'entwurf'
        && $duplicated['body']['detail']['hat_etui'] === null,
        'HTTP duplicate failed'
    );
    $duplicateId = (int) $duplicated['body']['id'];

    $updated = exponatHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId, $cookieJar, 'PATCH', [
        'version' => 1,
        'bezeichnung' => 'HTTP-Integration aktualisiert ' . $suffix,
        'wert' => ['betrag_eur' => '125.50', 'bewertungsjahr' => 2026],
    ], $csrfHeaders);
    assertExponatHttp(
        $updated['status'] === 200
        && (int) $updated['body']['version'] === 2
        && (string) $updated['body']['wert']['betrag_eur'] === '125.50',
        'HTTP update with value history failed'
    );

    $conflict = exponatHttpRequest($baseUrl . '/exponate/index.php?_path=' . $exponatId, $cookieJar, 'PATCH', [
        'version' => 1,
        'bezeichnung' => 'Veraltete Fassung',
    ], $csrfHeaders);
    assertExponatHttp(
        $conflict['status'] === 409
        && $conflict['body']['error'] === 'version_conflict'
        && (int) $conflict['body']['current']['version'] === 2,
        'HTTP version conflict failed'
    );

    $deleted = exponatHttpRequest(
        $baseUrl . '/exponate/index.php?_path=' . $exponatId,
        $cookieJar,
        'DELETE',
        null,
        $csrfHeaders + ['If-Match' => '"2"']
    );
    assertExponatHttp($deleted['status'] === 204, 'HTTP soft delete failed');
    $check = $pdo->query('SELECT version, deleted_at FROM exponat WHERE id = ' . $exponatId)->fetch();
    assertExponatHttp(is_array($check) && (int) $check['version'] === 3 && $check['deleted_at'] !== null, 'Soft delete was not persisted');
} finally {
    if (is_resource($limitProcess)) {
        proc_terminate($limitProcess);
        proc_close($limitProcess);
    }
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if (is_int($exponatId) && $exponatId > 0) {
        $pathStmt = $pdo->prepare('SELECT CONCAT(relativer_pfad, dateiname) FROM exponat_beilage WHERE exponat_id = :id');
        $pathStmt->execute(['id' => $exponatId]);
        $attachmentPaths = $pathStmt->fetchAll(PDO::FETCH_COLUMN);
    }
    if (is_int($exponatId) && $exponatId > 0) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $exponatId]);
    }
    if (is_int($duplicateId) && $duplicateId > 0) {
        $pdo->prepare('DELETE FROM exponat WHERE id = :id')->execute(['id' => $duplicateId]);
    }
    $pdo->prepare('DELETE FROM benutzer WHERE benutzername = :name')->execute(['name' => $username]);
    $restoreNumber = $pdo->prepare(
        "UPDATE nummernkreis SET letzter_wert = :previous WHERE kreis = CONCAT('objekt-', YEAR(CURDATE())) "
        . 'AND letzter_wert = :consumed'
    );
    $restoreNumber->execute(['previous' => $previousNumber, 'consumed' => $previousNumber + 2]);
    @unlink($cookieJar);
    @unlink($serverLog);
    if (is_string($limitServerLog)) { @unlink($limitServerLog); }
    if (is_string($attachmentFile)) { @unlink($attachmentFile); }
    if (is_string($secondAttachmentFile)) { @unlink($secondAttachmentFile); }
    if (is_string($imageAttachmentFile)) { @unlink($imageAttachmentFile); }
    if (is_string($iniLimitFile)) { @unlink($iniLimitFile); }
    if (is_string($postLimitFile)) { @unlink($postLimitFile); }
    if (is_string($cacheTestPath)) {
        @unlink($cacheTestPath);
        @rmdir(dirname($cacheTestPath));
    }
    putenv('MUSEUM_IMAGE_MAX_EDGE_PX');
    foreach ($attachmentPaths as $attachmentPath) {
        $absolute = museum_project_root(dirname(__DIR__, 4)) . '/uploads/' . str_replace('\\', '/', (string) $attachmentPath);
        if (is_file($absolute)) { @unlink($absolute); }
    }
}

fwrite(STDOUT, "Exhibit HTTP integration OK: login, CSRF, indexed list/search, create, cached attachment/ETag, PHP upload limits, duplicate, conflict and soft delete\n");
