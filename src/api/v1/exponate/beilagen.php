<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bildkompression.php';
require_once __DIR__ . '/../../src/MedienCache.php';

function museum_beilage_url(int $exponatId, int $beilageId, bool $inline = false): string
{
    $path = $exponatId . '/beilagen/' . $beilageId . '/file';
    $query = ['_path' => $path];
    if ($inline) {
        $query['inline'] = '1';
    }
    return museum_api_base_path() . '/exponate/index.php?' . http_build_query($query);
}

function museum_beilage_present(array $row): array
{
    $id = (int) $row['id'];
    $exponatId = (int) $row['exponat_id'];
    return [
        'id' => $id,
        'exponat_id' => $exponatId,
        'originalname' => $row['originalname'],
        'mime_typ' => $row['mime_typ'],
        'dateigroesse' => $row['dateigroesse'] === null ? null : (int) $row['dateigroesse'],
        'beschriftung' => $row['beschriftung'],
        'urheber' => $row['urheber'],
        'aufnahmedatum' => $row['aufnahmedatum'],
        'sortierung' => (int) $row['sortierung'],
        'ist_titelbild' => (bool) $row['ist_titelbild'],
        'datei_fehlt' => (bool) $row['datei_fehlt'],
        'created_at' => $row['created_at'],
        'download_url' => museum_beilage_url($exponatId, $id),
        'preview_url' => museum_beilage_url($exponatId, $id, true),
    ];
}

function museum_beilage_select(PDO $pdo, int $exponatId, ?int $beilageId = null, bool $includeDeleted = false): array|false
{
    $where = 'exponat_id = :exponat_id';
    $params = ['exponat_id' => $exponatId];
    if ($beilageId !== null) {
        $where .= ' AND id = :id';
        $params['id'] = $beilageId;
    }
    if (!$includeDeleted) {
        $where .= ' AND deleted_at IS NULL';
    }
    $stmt = $pdo->prepare('SELECT id, exponat_id, relativer_pfad, dateiname, originalname, mime_typ, dateigroesse, pruefsumme, beschriftung, urheber, aufnahmedatum, sortierung, deleted_at, datei_fehlt, ist_titelbild, created_at FROM exponat_beilage WHERE ' . $where . ' ORDER BY sortierung, id');
    $stmt->execute($params);
    return $beilageId === null ? $stmt->fetchAll() : $stmt->fetch();
}

function museum_exponat_beilage_list(PDO $pdo, int $exponatId): void
{
    $exists = $pdo->prepare('SELECT 1 FROM exponat WHERE id = :id AND deleted_at IS NULL');
    $exists->execute(['id' => $exponatId]);
    if (!$exists->fetchColumn()) { museum_send_error('not_found', 404); }
    $rows = museum_beilage_select($pdo, $exponatId);
    museum_send_json(array_map('museum_beilage_present', is_array($rows) ? $rows : []));
}

function museum_beilage_bool(mixed $value): bool
{
    return in_array($value, [true, 1, '1', 'true', 'on', 'ja'], true);
}

/**
 * Leerer Text wird NULL - "0" aber nicht.
 * `trim($x) ?: null` verschluckt die Null, weil "0" in PHP falsy ist.
 */
function museum_beilage_text(mixed $value): ?string
{
    $text = trim((string) ($value ?? ''));
    return $text === '' ? null : $text;
}

function museum_beilage_date(mixed $value): ?string
{
    $date = trim((string) ($value ?? ''));
    if ($date === '') { return null; }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        museum_send_error('validation_error', 400, ['fields' => ['aufnahmedatum' => 'invalid']]);
    }
    return $date;
}

function museum_exponat_beilage_upload(PDO $pdo, int $exponatId, int $actorId, string $projectRoot): void
{
    $uploadRate = (int) (getenv('MUSEUM_RATE_LIMIT_UPLOAD_PER_MINUTE') ?: 0);
    if ($uploadRate > 0) { museum_apply_rate_limit('exponate_beilage_upload', $uploadRate); }
    $phpLimits = museum_php_runtime_limits();
    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        // Ueberschreitet der gesamte Multipart-Body post_max_size, verwirft
        // PHP _POST und _FILES komplett. Ohne Content-Length-Abgleich saehe
        // das fuer die API faelschlich wie ein vergessenes Dateifeld aus.
        $postMax = $phpLimits['post_max_size_bytes'];
        $contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
        if (museum_php_post_exceeds_limit($contentLength, $postMax)) {
            museum_send_error('request_too_large', 413, [
                'max_bytes' => $postMax,
                'received_bytes' => (int) $contentLength,
                'limit_source' => 'post_max_size',
            ]);
        }
        museum_send_error('missing_file', 400);
    }
    $upload = $_FILES['file'];
    $uploadError = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_OK) {
        $formMax = filter_var($_POST['MAX_FILE_SIZE'] ?? null, FILTER_VALIDATE_INT);
        $failure = museum_php_upload_error($uploadError, $phpLimits, $formMax === false ? null : (int) $formMax);
        museum_send_error($failure['error'], $failure['status'], $failure['details']);
    }
    $source = (string) ($upload['tmp_name'] ?? '');
    if ($source === '' || !is_uploaded_file($source)) {
        museum_send_error('invalid_upload', 400);
    }
    $exists = $pdo->prepare('SELECT 1 FROM exponat WHERE id = :id AND deleted_at IS NULL');
    $exists->execute(['id' => $exponatId]);
    if (!$exists->fetchColumn()) {
        museum_send_error('not_found', 404);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($source);
    $extensions = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'image/gif' => 'gif', 'application/pdf' => 'pdf',
    ];
    if (!isset($extensions[$mime])) {
        museum_send_error('unsupported_file_type', 415, ['allowed' => array_keys($extensions)]);
    }
    $originalSize = filesize($source);
    if ($originalSize === false) {
        museum_send_error('invalid_upload', 400);
    }
    // Anders als `getenv(...) ?: default` respektiert der Parser den bewusst
    // gesetzten Wert "0" und schaltet die Grenze damit wie dokumentiert aus.
    $max = museum_php_application_upload_limit();
    if ($max > 0 && $originalSize > $max) {
        museum_send_error('request_too_large', 413, ['max_bytes' => $max]);
    }
    try {
        $processed = museum_bild_verkleinern($source, $mime);
    } catch (MuseumBildException $e) {
        museum_send_error($e->error, $e->httpStatus, $e->details);
    }
    $processedSource = $processed['path'];
    $mime = $processed['mime'];
    $size = $processed['bytes'];
    try {
        $checksum = hash_file('sha256', $processedSource);
        if ($checksum === false || !isset($extensions[$mime])) {
            if ($processedSource !== $source) { @unlink($processedSource); }
            museum_send_error('invalid_upload', 400);
        }
        $duplicate = $pdo->prepare('SELECT id FROM exponat_beilage WHERE exponat_id = :exponat_id AND pruefsumme = :pruefsumme AND deleted_at IS NULL LIMIT 1');
        $duplicate->execute(['exponat_id' => $exponatId, 'pruefsumme' => $checksum]);
        if ($duplicate->fetchColumn()) {
            if ($processedSource !== $source) { @unlink($processedSource); }
            museum_send_error('duplicate_attachment', 409);
        }
        $isTitle = museum_beilage_bool($_POST['ist_titelbild'] ?? false);
        if ($isTitle) {
            $title = $pdo->prepare('SELECT 1 FROM exponat_beilage WHERE exponat_id = :id AND ist_titelbild = 1 AND deleted_at IS NULL');
            $title->execute(['id' => $exponatId]);
            if ($title->fetchColumn()) {
                if ($processedSource !== $source) { @unlink($processedSource); }
                museum_send_error('duplicate_titelbild', 409);
            }
        }

        $uuid = museum_uuid_v4();
        $storedName = $uuid . '.' . $extensions[$mime];
        $directory = museum_beilage_directory($exponatId);
        $finalPath = $directory . '/' . $storedName;
        $tempPath = $finalPath . '.tmp';
        $handle = @fopen($processedSource, 'ab');
        if (is_resource($handle)) {
            fflush($handle);
            if (function_exists('fsync')) { @fsync($handle); }
            fclose($handle);
        }
        $storage = museum_storage($projectRoot);
        museum_beilage_journal($projectRoot, 'put-temp', [
            'path' => $tempPath,
            'exponat_id' => $exponatId,
            'original_bytes' => $originalSize,
            'stored_bytes' => $size,
            'width' => $processed['width'],
            'height' => $processed['height'],
            'compressed' => $processed['changed'],
        ]);
        $storage->putFile($tempPath, $processedSource, $mime);
    } finally {
        // Der Schutz beginnt unmittelbar nach der Kompression. Damit bleibt
        // das Tempfile auch bei unerwarteten DB-, UUID-, Journal- oder
        // Storage-Exceptions nicht liegen. Bekannte API-Abbrueche raeumen vor
        // museum_send_error() auf, weil PHP bei exit kein finally ausfuehrt.
        if ($processedSource !== $source && is_file($processedSource)) {
            @unlink($processedSource);
        }
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO exponat_beilage (exponat_id, relativer_pfad, dateiname, originalname, mime_typ, dateigroesse, pruefsumme, beschriftung, urheber, aufnahmedatum, sortierung, ist_titelbild, created_by) VALUES (:exponat_id, :pfad, :dateiname, :originalname, :mime, :groesse, :pruefsumme, :beschriftung, :urheber, :aufnahmedatum, :sortierung, :titelbild, :created_by)');
        $stmt->execute([
            'exponat_id' => $exponatId, 'pfad' => $directory . '/', 'dateiname' => $storedName,
            'originalname' => mb_substr(basename(str_replace('\\', '/', (string) ($upload['name'] ?? 'Datei.' . $extensions[$mime]))), 0, 255),
            'mime' => $mime, 'groesse' => $size, 'pruefsumme' => $checksum,
            'beschriftung' => museum_beilage_text($_POST['beschriftung'] ?? null),
            'urheber' => museum_beilage_text($_POST['urheber'] ?? null),
            'aufnahmedatum' => museum_beilage_date($_POST['aufnahmedatum'] ?? null),
            'sortierung' => filter_var($_POST['sortierung'] ?? 100, FILTER_VALIDATE_INT) !== false ? (int) ($_POST['sortierung'] ?? 100) : 100,
            'titelbild' => $isTitle ? 1 : 0, 'created_by' => $actorId,
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        museum_beilage_journal($projectRoot, 'delete-temp-after-db-error', ['path' => $tempPath]);
        $storage->delete($tempPath);
        throw $e;
    }
    try {
        museum_beilage_journal($projectRoot, 'promote-temp', ['from' => $tempPath, 'to' => $finalPath, 'beilage_id' => $id]);
        $storage->move($tempPath, $finalPath);
    } catch (Throwable $e) {
        $pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 1 WHERE id = :id')->execute(['id' => $id]);
        throw $e;
    }
    $row = museum_beilage_select($pdo, $exponatId, $id);
    museum_send_api_location('/exponate/' . $exponatId . '/beilagen/' . $id);
    museum_send_json(museum_beilage_present($row), 201);
}

function museum_exponat_beilage_reorder(PDO $pdo, int $exponatId): void
{
    $data = museum_read_json_body();
    $order = $data['order'] ?? null;
    if (!is_array($order) || count($order) !== count(array_unique($order))) {
        museum_send_error('validation_error', 400, ['fields' => ['order' => 'invalid']]);
    }
    $rows = museum_beilage_select($pdo, $exponatId);
    $existing = array_map(static fn (array $row): int => (int) $row['id'], is_array($rows) ? $rows : []);
    $normalized = array_map('intval', $order);
    sort($existing); $check = $normalized; sort($check);
    if ($existing !== $check) {
        museum_send_error('validation_error', 400, ['fields' => ['order' => 'incomplete']]);
    }
    museum_transaction($pdo, static function () use ($pdo, $exponatId, $normalized): void {
        $stmt = $pdo->prepare('UPDATE exponat_beilage SET sortierung = :sortierung WHERE id = :id AND exponat_id = :exponat_id AND deleted_at IS NULL');
        foreach ($normalized as $index => $id) {
            $stmt->execute(['sortierung' => ($index + 1) * 10, 'id' => $id, 'exponat_id' => $exponatId]);
        }
    });
    museum_exponat_beilage_list($pdo, $exponatId);
}

function museum_exponat_beilage_item(PDO $pdo, int $exponatId, int $beilageId, string $method): void
{
    $row = museum_beilage_select($pdo, $exponatId, $beilageId);
    if (!is_array($row)) { museum_send_error('not_found', 404); }
    if ($method === 'DELETE') {
        $pdo->prepare('UPDATE exponat_beilage SET deleted_at = NOW(), ist_titelbild = 0 WHERE id = :id AND exponat_id = :exponat_id AND deleted_at IS NULL')->execute(['id' => $beilageId, 'exponat_id' => $exponatId]);
        museum_send_json(['deleted' => true]);
    }
    if ($method !== 'PATCH') { museum_send_error('method_not_allowed', 405); }
    $data = museum_read_json_body();
    $allowed = ['beschriftung', 'urheber', 'aufnahmedatum', 'sortierung', 'ist_titelbild'];
    $set = []; $params = ['id' => $beilageId, 'exponat_id' => $exponatId];
    foreach ($allowed as $field) {
        if (!array_key_exists($field, $data)) { continue; }
        if ($field === 'ist_titelbild') {
            $params[$field] = museum_beilage_bool($data[$field]) ? 1 : 0;
        } elseif ($field === 'sortierung') {
            if (filter_var($data[$field], FILTER_VALIDATE_INT) === false) { museum_send_error('validation_error', 400, ['fields' => [$field => 'invalid']]); }
            $params[$field] = (int) $data[$field];
        } else {
            $params[$field] = $field === 'aufnahmedatum'
                ? museum_beilage_date($data[$field])
                : museum_beilage_text($data[$field] ?? null);
        }
        $set[] = $field . ' = :' . $field;
    }
    if ($set === []) { museum_send_error('validation_error', 400, ['fields' => ['_schema' => 'empty']]); }
    try {
        $stmt = $pdo->prepare('UPDATE exponat_beilage SET ' . implode(', ', $set) . ' WHERE id = :id AND exponat_id = :exponat_id AND deleted_at IS NULL');
        $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uq_beilage_titelbild')) { museum_send_error('duplicate_titelbild', 409); }
        throw $e;
    }
    $updated = museum_beilage_select($pdo, $exponatId, $beilageId);
    museum_send_json(museum_beilage_present($updated));
}

function museum_exponat_beilage_file(PDO $pdo, int $exponatId, int $beilageId, string $projectRoot): void
{
    $row = museum_beilage_select($pdo, $exponatId, $beilageId);
    if (!is_array($row) || (bool) $row['datei_fehlt']) { museum_send_error('not_found', 404); }
    $object = $pdo->prepare('SELECT objektnummer FROM exponat WHERE id = :id AND deleted_at IS NULL');
    $object->execute(['id' => $exponatId]);
    $number = $object->fetchColumn();
    if (!is_string($number)) { museum_send_error('not_found', 404); }
    $extension = strtolower((string) pathinfo((string) $row['dateiname'], PATHINFO_EXTENSION));
    $label = trim((string) ($row['beschriftung'] ?? '')) ?: pathinfo((string) ($row['originalname'] ?? 'Beilage'), PATHINFO_FILENAME);
    $safe = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $number . '_' . $label), '_');
    $downloadName = $safe . ($extension === '' ? '' : '.' . $extension);
    $inline = ($_GET['inline'] ?? null) === '1';
    $etag = museum_media_etag((string) ($row['pruefsumme'] ?? ''));
    if ($etag !== null && museum_media_if_none_match($_SERVER['HTTP_IF_NONE_MATCH'] ?? null, $etag)) {
        museum_apply_security_headers();
        header('Cache-Control: private, no-cache');
        header('ETag: ' . $etag);
        http_response_code(304);
        exit;
    }

    $cache = new MuseumMedienCache($projectRoot, museum_storage($projectRoot));
    $cached = $cache->fetch(
        (string) $row['relativer_pfad'] . (string) $row['dateiname'],
        (string) ($row['pruefsumme'] ?? '')
    );
    if ($cached === null) {
        museum_send_error('not_found', 404);
    }
    try {
        $size = filesize($cached['path']);
        if ($size === false) {
            throw new RuntimeException('media_cache_read_failed');
        }
        if ($etag === null) {
            $actualChecksum = hash_file('sha256', $cached['path']);
            if (!is_string($actualChecksum)) {
                throw new RuntimeException('media_cache_read_failed');
            }
            $etag = museum_media_etag($actualChecksum);
        }

        // Erst die lokale Kopie oeffnen, dann den erfolgreichen Binaerstatus
        // senden. Schlaegt das Oeffnen fehl, kann die API noch sauber mit
        // JSON antworten.
        $handle = @fopen($cached['path'], 'rb');
        if (!is_resource($handle)) {
            throw new RuntimeException('media_cache_read_failed');
        }

        museum_apply_security_headers();
        header('Cache-Control: private, no-cache');
        if ($etag !== null) { header('ETag: ' . $etag); }
        header('Content-Type: ' . ((string) ($row['mime_typ'] ?? '') ?: 'application/octet-stream'));
        header('Content-Length: ' . $size);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . addcslashes($downloadName, '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));

        $sent = 0;
        try {
            while (!feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false) {
                    // Nach den Headern darf kein JSON-Fehlerkoerper an die
                    // Bilddaten angehaengt werden. Content-Length sorgt
                    // dafuer, dass der Client den gekuerzten Transfer nicht
                    // als vollstaendige Datei akzeptiert.
                    error_log('media_cache_read_failed');
                    break;
                }
                echo $chunk;
                $sent += strlen($chunk);
            }
        } finally {
            fclose($handle);
        }
        if ($sent !== $size) {
            error_log('media_cache_short_read');
        }
    } finally {
        if ($cached['temporary']) {
            @unlink($cached['path']);
        }
    }
    exit;
}
