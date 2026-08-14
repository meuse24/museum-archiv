<?php
declare(strict_types=1);

final class MuseumBildException extends RuntimeException
{
    /** @param array<string, int|string|bool> $details */
    public function __construct(
        public readonly string $error,
        public readonly int $httpStatus,
        public readonly array $details = [],
    ) {
        parent::__construct($error);
    }
}

function museum_bild_env_int(string $name, int $default, int $minimum = 1): int
{
    $raw = getenv($name);
    if ($raw === false || trim((string) $raw) === '') {
        return $default;
    }
    $value = filter_var($raw, FILTER_VALIDATE_INT);
    return $value !== false && (int) $value >= $minimum ? (int) $value : $default;
}

function museum_bild_kompression_aktiv(): bool
{
    $raw = getenv('MUSEUM_IMAGE_COMPRESSION');
    if ($raw === false || trim((string) $raw) === '') {
        return true;
    }
    return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'ja', 'on'], true);
}

function museum_bild_php_bytes(string $value): ?int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return null;
    }
    if (!preg_match('/^(\d+)\s*([kmgt]?)b?$/i', $value, $parts)) {
        return null;
    }
    $bytes = (int) $parts[1];
    $powers = ['' => 0, 'k' => 1, 'm' => 2, 'g' => 3, 't' => 4];
    return $bytes * (1024 ** $powers[strtolower($parts[2])]);
}

/**
 * Konservative Schaetzung fuer GD: Quell- und Zielbitmap, GD-Verwaltung und
 * bei EXIF-Drehung kurzzeitig eine zweite Quellbitmap.
 */
function museum_bild_arbeitsspeicher_bedarf(int $width, int $height, int $targetWidth, int $targetHeight, bool $rotation): int
{
    $source = $width * $height * 4;
    $target = $targetWidth * $targetHeight * 4;
    $estimated = ($source * 1.7) + ($target * 1.7) + (16 * 1024 * 1024);
    if ($rotation) {
        $estimated += $source * 1.2;
    }
    return (int) ceil($estimated);
}

function museum_bild_png_hat_alpha(string $path): bool
{
    $handle = @fopen($path, 'rb');
    if (!is_resource($handle)) {
        throw new MuseumBildException('image_decode_failed', 422);
    }
    try {
        if (fread($handle, 8) !== "\x89PNG\r\n\x1a\n") {
            throw new MuseumBildException('image_decode_failed', 422);
        }
        while (!feof($handle)) {
            $header = fread($handle, 8);
            if (!is_string($header) || strlen($header) !== 8) {
                break;
            }
            $length = unpack('Nlength', substr($header, 0, 4));
            $type = substr($header, 4, 4);
            $chunkLength = (int) ($length['length'] ?? -1);
            if ($chunkLength < 0 || $chunkLength > 64 * 1024 * 1024) {
                throw new MuseumBildException('image_decode_failed', 422);
            }
            if ($type === 'IHDR') {
                $data = fread($handle, $chunkLength);
                if (!is_string($data) || strlen($data) !== $chunkLength || $chunkLength < 10) {
                    throw new MuseumBildException('image_decode_failed', 422);
                }
                $colorType = ord($data[9]);
                if ($colorType === 4 || $colorType === 6) {
                    return true;
                }
            } elseif ($type === 'tRNS') {
                return true;
            } elseif (fseek($handle, $chunkLength, SEEK_CUR) !== 0) {
                break;
            }
            if (fseek($handle, 4, SEEK_CUR) !== 0) {
                break;
            }
            if ($type === 'IDAT' || $type === 'IEND') {
                break;
            }
        }
        return false;
    } finally {
        fclose($handle);
    }
}

function museum_bild_webp_hat_alpha(string $path): bool
{
    $handle = @fopen($path, 'rb');
    if (!is_resource($handle)) {
        throw new MuseumBildException('image_decode_failed', 422);
    }
    try {
        $header = fread($handle, 65536);
    } finally {
        fclose($handle);
    }
    if (!is_string($header) || strlen($header) < 16 || substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WEBP') {
        throw new MuseumBildException('image_decode_failed', 422);
    }
    // VP8X signalisiert Alpha im Flag-Byte; bei einfachem lossy WebP steht
    // der Alphakanal in einem eigenen ALPH-Chunk.
    return (substr($header, 12, 4) === 'VP8X' && strlen($header) > 20 && (ord($header[20]) & 0x10) !== 0)
        || strpos($header, 'ALPH') !== false;
}

function museum_bild_exif_orientation(string $path, string $mime): int
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return 1;
    }
    $exif = @exif_read_data($path, 'IFD0', true, false);
    $orientation = is_array($exif) ? (int) ($exif['IFD0']['Orientation'] ?? $exif['Orientation'] ?? 1) : 1;
    return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
}

/** @return array{0: int, 1: int} */
function museum_bild_zielgroesse(int $width, int $height, int $maxEdge, int $orientation): array
{
    $displayWidth = in_array($orientation, [5, 6, 7, 8], true) ? $height : $width;
    $displayHeight = in_array($orientation, [5, 6, 7, 8], true) ? $width : $height;
    $scale = min(1, $maxEdge / max($displayWidth, $displayHeight));
    return [max(1, (int) round($displayWidth * $scale)), max(1, (int) round($displayHeight * $scale))];
}

function museum_bild_orientation_anwenden(GdImage $image, int $orientation): GdImage
{
    if (in_array($orientation, [2, 4, 5, 7], true) && !imageflip($image, IMG_FLIP_HORIZONTAL)) {
        throw new MuseumBildException('image_processing_failed', 422);
    }
    $angle = match ($orientation) {
        3, 4 => 180,
        5, 6 => -90,
        7, 8 => 90,
        default => 0,
    };
    if ($angle === 0) {
        return $image;
    }
    $rotated = @imagerotate($image, $angle, 0);
    if (!$rotated instanceof GdImage) {
        throw new MuseumBildException('image_processing_failed', 422);
    }
    imagedestroy($image);
    return $rotated;
}

function museum_bild_temporaer(): string
{
    $path = tempnam(sys_get_temp_dir(), 'museum_image_');
    if ($path === false) {
        throw new MuseumBildException('image_temp_unavailable', 503);
    }
    return $path;
}

/**
 * @return array{path: string, mime: string, bytes: int, width: int,
 *               height: int, changed: bool}
 */
function museum_bild_verkleinern(string $quelle, string $mime): array
{
    $bytes = @filesize($quelle);
    if ($bytes === false) {
        throw new MuseumBildException('invalid_upload', 400);
    }
    if ($mime === 'application/pdf') {
        return ['path' => $quelle, 'mime' => $mime, 'bytes' => $bytes, 'width' => 0, 'height' => 0, 'changed' => false];
    }

    $info = @getimagesize($quelle);
    if (!is_array($info) || !isset($info[0], $info[1]) || $info[0] < 1 || $info[1] < 1) {
        throw new MuseumBildException('image_decode_failed', 422);
    }
    $width = (int) $info[0];
    $height = (int) $info[1];
    $unchanged = ['path' => $quelle, 'mime' => $mime, 'bytes' => $bytes, 'width' => $width, 'height' => $height, 'changed' => false];

    // Die Pixelgrenze ist eine Eingangsvalidierung, keine Kompressionsoption.
    // Auch GIFs und der Notschalter duerfen eine Dekompressionsbombe nicht an
    // diesem Schutz vorbeischleusen.
    $maxPixels = museum_bild_env_int('MUSEUM_IMAGE_MAX_PIXELS', 40_000_000);
    $pixels = $width * $height;
    if ($pixels > $maxPixels) {
        throw new MuseumBildException('image_too_many_pixels', 413, ['max_pixels' => $maxPixels, 'pixels' => $pixels]);
    }

    if (!museum_bild_kompression_aktiv() || $mime === 'image/gif') {
        return $unchanged;
    }
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new MuseumBildException('unsupported_file_type', 415);
    }
    if (!extension_loaded('gd')) {
        throw new MuseumBildException('image_processing_unavailable', 503, ['gd' => false]);
    }
    if ($mime === 'image/jpeg' && !function_exists('exif_read_data')) {
        throw new MuseumBildException('image_processing_unavailable', 503, ['exif' => false]);
    }
    if ($mime === 'image/webp' && (!function_exists('imagecreatefromwebp') || !function_exists('imagewebp'))) {
        return $unchanged;
    }

    $orientation = museum_bild_exif_orientation($quelle, $mime);
    $maxEdge = museum_bild_env_int('MUSEUM_IMAGE_MAX_EDGE_PX', 2400);
    [$targetWidth, $targetHeight] = museum_bild_zielgroesse($width, $height, $maxEdge, $orientation);
    $needsRotation = $orientation !== 1;
    $needed = museum_bild_arbeitsspeicher_bedarf($width, $height, $targetWidth, $targetHeight, $needsRotation);
    $configuredBudget = museum_bild_env_int('MUSEUM_IMAGE_MEMORY_BUDGET_BYTES', 0, 0);
    $limit = $configuredBudget > 0 ? $configuredBudget : museum_bild_php_bytes((string) ini_get('memory_limit'));
    $available = $limit === null ? null : max(0, $limit - memory_get_usage(true));
    if ($available !== null && $needed > $available) {
        throw new MuseumBildException('image_memory_limit', 413, ['required_bytes' => $needed, 'available_bytes' => $available]);
    }

    $decoder = match ($mime) {
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/webp' => 'imagecreatefromwebp',
    };
    $source = @$decoder($quelle);
    if (!$source instanceof GdImage) {
        throw new MuseumBildException('image_decode_failed', 422);
    }

    $output = null;
    $temp = null;
    try {
        $source = museum_bild_orientation_anwenden($source, $orientation);
        $output = imagecreatetruecolor($targetWidth, $targetHeight);
        if (!$output instanceof GdImage) {
            throw new MuseumBildException('image_processing_failed', 422);
        }

        $pngWithAlpha = $mime === 'image/png' && museum_bild_png_hat_alpha($quelle);
        $preserveAlpha = $pngWithAlpha || ($mime === 'image/webp' && museum_bild_webp_hat_alpha($quelle));
        if ($preserveAlpha) {
            imagealphablending($output, false);
            imagesavealpha($output, true);
            $transparent = imagecolorallocatealpha($output, 0, 0, 0, 127);
            imagefilledrectangle($output, 0, 0, $targetWidth, $targetHeight, $transparent);
        } else {
            $white = imagecolorallocate($output, 255, 255, 255);
            imagefilledrectangle($output, 0, 0, $targetWidth, $targetHeight, $white);
        }
        if (!imagecopyresampled($output, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, imagesx($source), imagesy($source))) {
            throw new MuseumBildException('image_processing_failed', 422);
        }
        if ($pngWithAlpha && $targetWidth === $width && $targetHeight === $height && !$needsRotation) {
            return $unchanged;
        }

        $temp = museum_bild_temporaer();
        if ($pngWithAlpha) {
            if (!@imagepng($output, $temp, 9)) {
                throw new MuseumBildException('image_encode_failed', 422);
            }
            $outputMime = 'image/png';
        } else {
            $qualityStart = min(100, museum_bild_env_int('MUSEUM_IMAGE_JPEG_QUALITY_START', 82));
            $qualityMin = min($qualityStart, museum_bild_env_int('MUSEUM_IMAGE_JPEG_QUALITY_MIN', 60));
            $targetBytes = museum_bild_env_int('MUSEUM_IMAGE_TARGET_BYTES', 819200);
            $encoder = $mime === 'image/webp' ? 'imagewebp' : 'imagejpeg';
            for ($quality = $qualityStart; ; $quality = max($qualityMin, $quality - 4)) {
                if (!@$encoder($output, $temp, $quality)) {
                    throw new MuseumBildException('image_encode_failed', 422);
                }
                clearstatcache(true, $temp);
                $encodedBytes = @filesize($temp);
                if ($encodedBytes === false) {
                    throw new MuseumBildException('image_encode_failed', 422);
                }
                if ($encodedBytes <= $targetBytes || $quality === $qualityMin) {
                    break;
                }
            }
            $outputMime = $mime === 'image/webp' ? 'image/webp' : 'image/jpeg';
        }

        clearstatcache(true, $temp);
        $resultBytes = @filesize($temp);
        if ($resultBytes === false || $resultBytes < 1) {
            throw new MuseumBildException('image_encode_failed', 422);
        }
        $result = ['path' => $temp, 'mime' => $outputMime, 'bytes' => $resultBytes, 'width' => $targetWidth, 'height' => $targetHeight, 'changed' => true];
        $temp = null;
        return $result;
    } finally {
        if ($output instanceof GdImage) { imagedestroy($output); }
        if ($source instanceof GdImage) { imagedestroy($source); }
        if (is_string($temp) && is_file($temp)) { @unlink($temp); }
    }
}

/** @return array{compression_enabled: bool, gd: bool, exif: bool, webp: bool, ready: bool} */
function museum_bild_umgebung(): array
{
    $enabled = museum_bild_kompression_aktiv();
    $gd = extension_loaded('gd');
    $exif = function_exists('exif_read_data');
    $webp = function_exists('imagecreatefromwebp') && function_exists('imagewebp');
    return [
        'compression_enabled' => $enabled,
        'gd' => $gd,
        'exif' => $exif,
        'webp' => $webp,
        'ready' => !$enabled || ($gd && $exif),
    ];
}
