<?php
declare(strict_types=1);

function museum_media_attach_url(int $exponatId, array $media): array
{
    $mediaId = (int) ($media['id'] ?? 0);
    if ($mediaId > 0) {
        $media['media_url'] = museum_media_proxy_url($exponatId, $mediaId);
    }
    return $media;
}

function museum_media_is_valid_path(int $exponatId, string $relativePath): bool
{
    $normalized = str_replace('\\', '/', $relativePath);
    if ($normalized === '' || str_contains($normalized, '..')) {
        return false;
    }
    return str_starts_with($normalized, 'exponate/' . $exponatId . '/');
}

function museum_storage_debug_payload(Throwable $e): array
{
    $debug = getenv('MUSEUM_DEBUG');
    if ($debug === '1') {
        return [
            'detail' => $e->getMessage(),
            'exception' => $e::class,
        ];
    }
    return [];
}

function museum_exponat_media_list(PDO $pdo, int $exponatId): void
{
    $stmt = $pdo->prepare(
        'SELECT id, exponat_id, dateiname, titel, beschreibung, ist_titelbild, sortierung, mime_typ, dateigroesse, hochgeladen_am FROM exponat_media WHERE exponat_id = :exponat_id ORDER BY ist_titelbild DESC, sortierung ASC, hochgeladen_am DESC'
    );
    $stmt->execute(['exponat_id' => $exponatId]);
    $rows = $stmt->fetchAll();
    $rows = array_map(static fn (array $row) => museum_media_attach_url($exponatId, $row), $rows);
    museum_send_json($rows);
}

function museum_exponat_media_upload(PDO $pdo, int $exponatId, string $projectRoot): void
{
    $uploadRateEnv = getenv('MUSEUM_RATE_LIMIT_UPLOAD_PER_MINUTE');
    $uploadRate = $uploadRateEnv === false ? 0 : (int) $uploadRateEnv;
    if ($uploadRate > 0) {
        museum_apply_rate_limit('exponate_media_upload', $uploadRate);
    }

    $maxUploadBytes = getenv('MUSEUM_MAX_UPLOAD_BYTES');
    $maxUploadBytes = $maxUploadBytes === false ? 0 : (int) $maxUploadBytes;
    if ($maxUploadBytes > 0) {
        $contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
        if ($contentLength !== null && filter_var($contentLength, FILTER_VALIDATE_INT) !== false) {
            if ((int) $contentLength > $maxUploadBytes) {
                museum_send_error('request_too_large', 413, ['max_bytes' => $maxUploadBytes]);
            }
        }
    }

    if (!isset($_FILES['file'])) {
        museum_send_error('missing_file', 400);
    }

    $maxImageLongSidePx = 2048;
    $maxImageBytes = 750 * 1024; // applies to images only
    $envMaxSide = getenv('MUSEUM_MAX_IMAGE_LONG_SIDE_PX');
    if ($envMaxSide !== false && filter_var($envMaxSide, FILTER_VALIDATE_INT) !== false) {
        $maxImageLongSidePx = max(256, (int) $envMaxSide);
    }
    $envMaxBytes = getenv('MUSEUM_MAX_IMAGE_BYTES');
    if ($envMaxBytes !== false && filter_var($envMaxBytes, FILTER_VALIDATE_INT) !== false) {
        $maxImageBytes = max(10240, (int) $envMaxBytes);
    }

    $upload = $_FILES['file'];
    if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['name'])) {
        museum_send_error('invalid_upload', 400);
    }

    if ((int) $upload['error'] !== UPLOAD_ERR_OK) {
        museum_send_error('upload_failed', 400, ['code' => (int) $upload['error']]);
    }

    $tmpName = (string) $upload['tmp_name'];
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        museum_send_error('invalid_upload', 400);
    }

    $stmt = $pdo->prepare('SELECT 1 FROM exponat WHERE id = :id');
    $stmt->execute(['id' => $exponatId]);
    if (!$stmt->fetchColumn()) {
        museum_send_error('not_found', 404);
    }

    $readBoolOrFalse = static function ($value): bool {
        if ($value === null || $value === '') {
            return false;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['1', 'true', 'yes', 'ja', 'on'], true);
    };

    $readIntOrDefault = static function ($value, int $default): int {
        if ($value === null || $value === '') {
            return $default;
        }
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            museum_send_error('validation_error', 400, ['fields' => ['sortierung' => 'invalid']]);
        }
        return (int) $value;
    };

    $readStringOrNull = static function ($value): ?string {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    };

    $titel = $readStringOrNull($_POST['titel'] ?? null);
    $beschreibung = $readStringOrNull($_POST['beschreibung'] ?? null);
    $istTitelbild = $readBoolOrFalse($_POST['ist_titelbild'] ?? null);
    $sortierung = $readIntOrDefault($_POST['sortierung'] ?? null, 0);

    $originalName = (string) $upload['name'];
    $ext = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext !== '' && !preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
        $ext = '';
    }

    $isImage = false;
    $imageType = @exif_imagetype($tmpName);
    if (is_int($imageType)) {
        $isImage = true;
    }

    if ($isImage) {
        $storedName = bin2hex(random_bytes(16)) . '.jpg';
    } else {
        $storedName = bin2hex(random_bytes(16)) . ($ext === '' ? '' : '.' . $ext);
    }

    $relativePath = museum_media_storage_path($exponatId, $storedName);

    $mimeType = null;
    $size = null;
    try {
        $storage = museum_storage($projectRoot);
    } catch (Throwable $e) {
        $payload = museum_storage_debug_payload($e);
        if (function_exists('museum_log_event')) {
            museum_log_event('error', 'media_storage_unavailable', [
                'exponat_id' => $exponatId,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
        museum_send_error('upload_storage_unavailable', 500, $payload);
    }

    if ($isImage) {
        if (!extension_loaded('gd')) {
            museum_send_error('image_processing_unavailable', 500);
        }

        $loadImage = static function (string $path, int $type) {
            if ($type === IMAGETYPE_JPEG) {
                return @imagecreatefromjpeg($path);
            }
            if ($type === IMAGETYPE_PNG) {
                return @imagecreatefrompng($path);
            }
            if ($type === IMAGETYPE_GIF) {
                return @imagecreatefromgif($path);
            }
            if ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
                return @imagecreatefromwebp($path);
            }
            return false;
        };

        $source = $loadImage($tmpName, $imageType);
        if ($source === false) {
            museum_send_error('invalid_image', 400);
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        if ($sourceWidth < 1 || $sourceHeight < 1) {
            imagedestroy($source);
            museum_send_error('invalid_image', 400);
        }

        if ($imageType === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmpName);
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 0) : 0;
            if (in_array($orientation, [3, 6, 8], true)) {
                $angle = 0;
                if ($orientation === 3) {
                    $angle = 180;
                } elseif ($orientation === 6) {
                    $angle = -90;
                } elseif ($orientation === 8) {
                    $angle = 90;
                }
                if ($angle !== 0) {
                    $rotated = @imagerotate($source, $angle, 0);
                    if ($rotated !== false) {
                        imagedestroy($source);
                        $source = $rotated;
                        $sourceWidth = imagesx($source);
                        $sourceHeight = imagesy($source);
                    }
                }
            }
        }

        $writeJpegWithinLimits = static function (
            $sourceImage,
            int $maxLongSidePx,
            int $maxBytes,
            string $destinationPath
        ): void {
            $originalWidth = imagesx($sourceImage);
            $originalHeight = imagesy($sourceImage);

            $attemptLongSide = $maxLongSidePx;
            for ($attempt = 0; $attempt < 6; $attempt++) {
                $longSide = max($originalWidth, $originalHeight);
                $scale = $longSide > $attemptLongSide ? ($attemptLongSide / $longSide) : 1.0;
                $newWidth = max(1, (int) round($originalWidth * $scale));
                $newHeight = max(1, (int) round($originalHeight * $scale));

                $canvas = imagecreatetruecolor($newWidth, $newHeight);
                if ($canvas === false) {
                    museum_send_error('image_processing_failed', 500);
                }
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefilledrectangle($canvas, 0, 0, $newWidth, $newHeight, $white);

                if (!imagecopyresampled($canvas, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $originalWidth, $originalHeight)) {
                    imagedestroy($canvas);
                    museum_send_error('image_processing_failed', 500);
                }

                $written = false;
                for ($quality = 85; $quality >= 50; $quality -= 5) {
                    if (!imagejpeg($canvas, $destinationPath, $quality)) {
                        imagedestroy($canvas);
                        museum_send_error('image_processing_failed', 500);
                    }
                    clearstatcache(true, $destinationPath);
                    $bytes = filesize($destinationPath);
                    if ($bytes !== false && (int) $bytes <= $maxBytes) {
                        $written = true;
                        break;
                    }
                }

                imagedestroy($canvas);

                if ($written) {
                    return;
                }

                $attemptLongSide = (int) floor($attemptLongSide * 0.9);
                if ($attemptLongSide < 256) {
                    break;
                }
            }

            @unlink($destinationPath);
            museum_send_error('image_too_large', 400);
        };

        $tempPath = tempnam(sys_get_temp_dir(), 'museum_img_');
        if ($tempPath === false) {
            imagedestroy($source);
            museum_send_error('image_processing_failed', 500);
        }

        $writeJpegWithinLimits($source, $maxImageLongSidePx, $maxImageBytes, $tempPath);
        imagedestroy($source);

        $mimeType = 'image/jpeg';
        $bytes = filesize($tempPath);
        $size = $bytes === false ? null : (int) $bytes;

        try {
            $storage->putFile($relativePath, $tempPath, $mimeType);
        } catch (Throwable $e) {
            @unlink($tempPath);
            $payload = museum_storage_debug_payload($e);
            if (function_exists('museum_log_event')) {
                museum_log_event('error', 'media_storage_failed', [
                    'exponat_id' => $exponatId,
                    'path' => $relativePath,
                    'message' => $e->getMessage(),
                    'exception' => $e::class,
                ]);
            }
            museum_send_error('upload_storage_failed', 500, $payload);
        }

        @unlink($tempPath);
    } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($tmpName);
        if (is_string($detected) && $detected !== '') {
            $mimeType = $detected;
        }

        $bytes = filesize($tmpName);
        $size = $bytes === false ? null : (int) $bytes;

        try {
            $storage->putFile($relativePath, $tmpName, $mimeType);
        } catch (Throwable $e) {
            $payload = museum_storage_debug_payload($e);
            if (function_exists('museum_log_event')) {
                museum_log_event('error', 'media_storage_failed', [
                    'exponat_id' => $exponatId,
                    'path' => $relativePath,
                    'message' => $e->getMessage(),
                    'exception' => $e::class,
                ]);
            }
            museum_send_error('upload_storage_failed', 500, $payload);
        }
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id FROM exponat WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $exponatId]);

        if ($istTitelbild) {
            $stmt = $pdo->prepare('UPDATE exponat_media SET ist_titelbild = FALSE WHERE exponat_id = :exponat_id');
            $stmt->execute(['exponat_id' => $exponatId]);
        }

        $sql = <<<SQL
INSERT INTO exponat_media (
  exponat_id,
  dateiname,
  titel,
  beschreibung,
  ist_titelbild,
  sortierung,
  mime_typ,
  dateigroesse
) VALUES (
  :exponat_id,
  :dateiname,
  :titel,
  :beschreibung,
  :ist_titelbild,
  :sortierung,
  :mime_typ,
  :dateigroesse
)
SQL;

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'exponat_id' => $exponatId,
            'dateiname' => $relativePath,
            'titel' => $titel,
            'beschreibung' => $beschreibung,
            'ist_titelbild' => $istTitelbild ? 1 : 0,
            'sortierung' => $sortierung,
            'mime_typ' => $mimeType,
            'dateigroesse' => $size,
        ]);

        $mediaId = (int) $pdo->lastInsertId();
        $pdo->commit();

        museum_send_api_location('/exponate/' . $exponatId . '/media');

        museum_log_event('info', 'media_created', [
            'exponat_id' => $exponatId,
            'media_id' => $mediaId,
            'ist_titelbild' => $istTitelbild,
        ]);

        $stmt = $pdo->prepare(
            'SELECT id, exponat_id, dateiname, titel, beschreibung, ist_titelbild, sortierung, mime_typ, dateigroesse, hochgeladen_am FROM exponat_media WHERE id = :id'
        );
        $stmt->execute(['id' => $mediaId]);
        $row = $stmt->fetch();
        if (is_array($row)) {
            $row = museum_media_attach_url($exponatId, $row);
        } else {
            $row = ['id' => $mediaId, 'media_url' => museum_media_proxy_url($exponatId, $mediaId)];
        }
        museum_send_json($row, 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        try {
            if (museum_media_is_valid_path($exponatId, $relativePath)) {
                $storage->delete($relativePath);
            }
        } catch (Throwable $cleanupError) {
            // ignore cleanup errors
        }
        throw $e;
    }
}

function museum_exponat_media_reorder(PDO $pdo, int $exponatId): void
{
    $data = museum_read_json_body();
    $orderRaw = is_array($data) ? ($data['order'] ?? null) : null;
    if (!is_array($orderRaw)) {
        museum_send_error('validation_error', 400, ['fields' => ['order' => 'invalid']]);
    }

    $orderIds = [];
    foreach ($orderRaw as $raw) {
        if (filter_var($raw, FILTER_VALIDATE_INT) === false) {
            museum_send_error('validation_error', 400, ['fields' => ['order' => 'invalid']]);
        }
        $idValue = (int) $raw;
        if ($idValue <= 0) {
            museum_send_error('validation_error', 400, ['fields' => ['order' => 'invalid']]);
        }
        $orderIds[] = $idValue;
    }

    if (count($orderIds) !== count(array_unique($orderIds))) {
        museum_send_error('validation_error', 400, ['fields' => ['order' => 'invalid']]);
    }

    $failOrder = static function () use ($pdo): void {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        museum_send_error('validation_error', 400, ['fields' => ['order' => 'invalid']]);
    };

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id FROM exponat_media WHERE exponat_id = :exponat_id FOR UPDATE');
        $stmt->execute(['exponat_id' => $exponatId]);
        $existingIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $existingIds = array_map('intval', $existingIds);

        if ($existingIds === []) {
            if ($orderIds === []) {
                $pdo->commit();
                museum_send_json([]);
            }
            $failOrder();
        }

        if (count($existingIds) !== count($orderIds)) {
            $failOrder();
        }

        $existingLookup = array_fill_keys($existingIds, true);
        foreach ($orderIds as $idValue) {
            if (!isset($existingLookup[$idValue])) {
                $failOrder();
            }
        }

        $stmt = $pdo->prepare('UPDATE exponat_media SET sortierung = :sortierung WHERE id = :id AND exponat_id = :exponat_id');
        foreach ($orderIds as $index => $idValue) {
            $stmt->execute([
                'sortierung' => $index,
                'id' => $idValue,
                'exponat_id' => $exponatId,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $stmt = $pdo->prepare(
        'SELECT id, exponat_id, dateiname, titel, beschreibung, ist_titelbild, sortierung, mime_typ, dateigroesse, hochgeladen_am FROM exponat_media WHERE exponat_id = :exponat_id ORDER BY ist_titelbild DESC, sortierung ASC, hochgeladen_am DESC'
    );
    $stmt->execute(['exponat_id' => $exponatId]);
    $rows = $stmt->fetchAll();
    $rows = array_map(static fn (array $row) => museum_media_attach_url($exponatId, $row), $rows);
    museum_send_json($rows);
}

function museum_exponat_media_item(PDO $pdo, int $exponatId, int $mediaId, string $projectRoot, string $method): void
{
    if (!in_array($method, ['PATCH', 'DELETE'], true)) {
        museum_send_error('method_not_allowed', 405);
    }

    $stmt = $pdo->prepare('SELECT id, exponat_id, dateiname, ist_titelbild FROM exponat_media WHERE id = :id AND exponat_id = :exponat_id');
    $stmt->execute(['id' => $mediaId, 'exponat_id' => $exponatId]);
    $media = $stmt->fetch();
    if (!is_array($media)) {
        museum_send_error('not_found', 404);
    }

    if ($method === 'PATCH') {
        $data = museum_read_json_body();
        $fields = [];

        $titel = null;
        $beschreibung = null;
        $sortierung = null;
        $istTitelbild = null;

        if (array_key_exists('titel', $data)) {
            $titel = trim((string) $data['titel']);
            if ($titel === '') {
                $titel = null;
            }
        }

        if (array_key_exists('beschreibung', $data)) {
            $beschreibung = trim((string) $data['beschreibung']);
            if ($beschreibung === '') {
                $beschreibung = null;
            }
        }

        if (array_key_exists('sortierung', $data)) {
            if ($data['sortierung'] === null || $data['sortierung'] === '') {
                $sortierung = 0;
            } elseif (filter_var($data['sortierung'], FILTER_VALIDATE_INT) === false) {
                $fields['sortierung'] = 'invalid';
            } else {
                $sortierung = (int) $data['sortierung'];
                if ($sortierung < 0) {
                    $fields['sortierung'] = 'invalid';
                }
            }
        }

        if (array_key_exists('ist_titelbild', $data)) {
            $raw = $data['ist_titelbild'];
            if ($raw === true || $raw === 1 || $raw === '1' || $raw === 'true') {
                $istTitelbild = true;
            } elseif ($raw === false || $raw === 0 || $raw === '0' || $raw === 'false' || $raw === null || $raw === '') {
                $istTitelbild = false;
            } else {
                $fields['ist_titelbild'] = 'invalid';
            }
        }

        if ($fields !== []) {
            museum_send_error('validation_error', 400, ['fields' => $fields]);
        }

        if ($titel === null && $beschreibung === null && $sortierung === null && $istTitelbild === null) {
            museum_send_error('validation_error', 400, ['fields' => ['_schema' => 'empty']]);
        }

        $set = [];
        $params = ['id' => $mediaId, 'exponat_id' => $exponatId];

        if ($titel !== null || array_key_exists('titel', $data)) {
            $set[] = 'titel = :titel';
            $params['titel'] = $titel;
        }
        if ($beschreibung !== null || array_key_exists('beschreibung', $data)) {
            $set[] = 'beschreibung = :beschreibung';
            $params['beschreibung'] = $beschreibung;
        }
        if ($sortierung !== null) {
            $set[] = 'sortierung = :sortierung';
            $params['sortierung'] = $sortierung;
        }
        if ($istTitelbild !== null) {
            $set[] = 'ist_titelbild = :ist_titelbild';
            $params['ist_titelbild'] = $istTitelbild ? 1 : 0;
        }

        $pdo->beginTransaction();
        try {
            if ($istTitelbild) {
                $stmt = $pdo->prepare('UPDATE exponat_media SET ist_titelbild = FALSE WHERE exponat_id = :exponat_id');
                $stmt->execute(['exponat_id' => $exponatId]);
            }

            $stmt = $pdo->prepare('UPDATE exponat_media SET ' . implode(', ', $set) . ' WHERE id = :id AND exponat_id = :exponat_id');
            $stmt->execute($params);

            if ($istTitelbild === false) {
                $stmt = $pdo->prepare('SELECT id FROM exponat_media WHERE exponat_id = :exponat_id AND ist_titelbild = TRUE LIMIT 1');
                $stmt->execute(['exponat_id' => $exponatId]);
                $existingTitle = $stmt->fetchColumn();
                if (!$existingTitle) {
                    $stmt = $pdo->prepare(
                        'SELECT id FROM exponat_media WHERE exponat_id = :exponat_id AND id <> :id ORDER BY sortierung ASC, hochgeladen_am DESC LIMIT 1'
                    );
                    $stmt->execute(['exponat_id' => $exponatId, 'id' => $mediaId]);
                    $nextId = $stmt->fetchColumn();
                    if (!$nextId) {
                        $stmt = $pdo->prepare('SELECT id FROM exponat_media WHERE exponat_id = :exponat_id LIMIT 1');
                        $stmt->execute(['exponat_id' => $exponatId]);
                        $nextId = $stmt->fetchColumn();
                    }
                    if ($nextId) {
                        $stmt = $pdo->prepare('UPDATE exponat_media SET ist_titelbild = TRUE WHERE id = :id');
                        $stmt->execute(['id' => $nextId]);
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        museum_log_event('info', 'media_updated', [
            'exponat_id' => $exponatId,
            'media_id' => $mediaId,
            'ist_titelbild' => $istTitelbild,
        ]);

        $stmt = $pdo->prepare(
            'SELECT id, exponat_id, dateiname, titel, beschreibung, ist_titelbild, sortierung, mime_typ, dateigroesse, hochgeladen_am FROM exponat_media WHERE id = :id'
        );
        $stmt->execute(['id' => $mediaId]);
        $row = $stmt->fetch();
        if (is_array($row)) {
            $row = museum_media_attach_url($exponatId, $row);
        } else {
            $row = ['id' => $mediaId, 'media_url' => museum_media_proxy_url($exponatId, $mediaId)];
        }
        museum_send_json($row);
    }

    $relativePath = (string) ($media['dateiname'] ?? '');
    $relativePath = str_replace('\\', '/', $relativePath);
    if (museum_media_is_valid_path($exponatId, $relativePath)) {
        try {
            $storage = museum_storage($projectRoot);
            $storage->delete($relativePath);
        } catch (Throwable $cleanupError) {
            if (function_exists('museum_log_event')) {
                museum_log_event('warn', 'media_storage_cleanup_failed', [
                    'exponat_id' => $exponatId,
                    'path' => $relativePath,
                    'message' => $cleanupError->getMessage(),
                    'exception' => $cleanupError::class,
                ]);
            }
        }
    }

    $wasTitle = !empty($media['ist_titelbild']);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('DELETE FROM exponat_media WHERE id = :id AND exponat_id = :exponat_id');
        $stmt->execute(['id' => $mediaId, 'exponat_id' => $exponatId]);

        if ($wasTitle) {
            $stmt = $pdo->prepare('SELECT id FROM exponat_media WHERE exponat_id = :exponat_id AND ist_titelbild = TRUE LIMIT 1');
            $stmt->execute(['exponat_id' => $exponatId]);
            $existingTitle = $stmt->fetchColumn();
            if (!$existingTitle) {
                $stmt = $pdo->prepare(
                    'SELECT id FROM exponat_media WHERE exponat_id = :exponat_id ORDER BY sortierung ASC, hochgeladen_am DESC LIMIT 1'
                );
                $stmt->execute(['exponat_id' => $exponatId]);
                $nextId = $stmt->fetchColumn();
                if ($nextId) {
                    $stmt = $pdo->prepare('UPDATE exponat_media SET ist_titelbild = TRUE WHERE id = :id');
                    $stmt->execute(['id' => $nextId]);
                }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    museum_log_event('info', 'media_deleted', [
        'exponat_id' => $exponatId,
        'media_id' => $mediaId,
    ]);

    http_response_code(204);
    exit;
}

function museum_exponat_media_file(PDO $pdo, int $exponatId, int $mediaId, string $projectRoot): void
{
    $stmt = $pdo->prepare(
        'SELECT id, exponat_id, dateiname, mime_typ, dateigroesse FROM exponat_media WHERE id = :id AND exponat_id = :exponat_id'
    );
    $stmt->execute(['id' => $mediaId, 'exponat_id' => $exponatId]);
    $media = $stmt->fetch();
    if (!is_array($media)) {
        museum_send_error('not_found', 404);
    }

    $relativePath = (string) ($media['dateiname'] ?? '');
    $relativePath = str_replace('\\', '/', $relativePath);
    if (!museum_media_is_valid_path($exponatId, $relativePath)) {
        museum_send_error('not_found', 404);
    }

    try {
        $storage = museum_storage($projectRoot);
    } catch (Throwable $e) {
        $payload = museum_storage_debug_payload($e);
        if (function_exists('museum_log_event')) {
            museum_log_event('error', 'media_storage_unavailable', [
                'exponat_id' => $exponatId,
                'path' => $relativePath,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
        museum_send_error('upload_storage_unavailable', 500, $payload);
    }
    try {
        if (!$storage->exists($relativePath)) {
            museum_send_error('not_found', 404);
        }
    } catch (Throwable $e) {
        $payload = museum_storage_debug_payload($e);
        if (function_exists('museum_log_event')) {
            museum_log_event('error', 'media_storage_unavailable', [
                'exponat_id' => $exponatId,
                'path' => $relativePath,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
        museum_send_error('upload_storage_unavailable', 500, $payload);
    }

    $mimeType = (string) ($media['mime_typ'] ?? '');
    if ($mimeType === '') {
        $mimeType = 'application/octet-stream';
    }

    $size = $media['dateigroesse'] ?? null;
    $size = filter_var($size, FILTER_VALIDATE_INT) === false ? null : (int) $size;

    museum_apply_security_headers();
    header('Content-Type: ' . $mimeType);
    if ($size !== null && $size > 0) {
        header('Content-Length: ' . $size);
    }
    header('Cache-Control: private, max-age=3600');

    try {
        $ok = $storage->stream($relativePath);
    } catch (Throwable $e) {
        $payload = museum_storage_debug_payload($e);
        if (function_exists('museum_log_event')) {
            museum_log_event('error', 'media_stream_failed', [
                'exponat_id' => $exponatId,
                'path' => $relativePath,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
        museum_send_error('upload_storage_failed', 500, $payload);
    }

    if (!$ok) {
        http_response_code(404);
    }
    exit;
}
