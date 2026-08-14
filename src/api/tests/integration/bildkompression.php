<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bildkompression.php';

function assertImage(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function imageTemp(string $suffix): string
{
    $path = tempnam(sys_get_temp_dir(), 'museum_image_test_');
    if ($path === false) { throw new RuntimeException('Could not create fixture'); }
    $target = $path . '.' . $suffix;
    if (!rename($path, $target)) { throw new RuntimeException('Could not name fixture'); }
    return $target;
}

/** @param list<string> $paths */
function removeImages(array $paths): void
{
    foreach (array_unique($paths) as $path) {
        if (is_file($path)) { @unlink($path); }
    }
}

function makeJpeg(int $width, int $height): string
{
    $path = imageTemp('jpg');
    $image = imagecreatetruecolor($width, $height);
    $blue = imagecolorallocate($image, 20, 80, 180);
    imagefilledrectangle($image, 0, 0, $width, $height, $blue);
    imagejpeg($image, $path, 95);
    imagedestroy($image);
    return $path;
}

function addExifOrientation(string $path, int $orientation): void
{
    $jpeg = file_get_contents($path);
    if (!is_string($jpeg) || substr($jpeg, 0, 2) !== "\xff\xd8") {
        throw new RuntimeException('Invalid JPEG fixture');
    }
    $entry = pack('nnNn', 0x0112, 3, 1, $orientation) . pack('n', 0);
    $tiff = "MM\x00\x2a" . pack('N', 8) . pack('n', 1) . $entry . pack('N', 0);
    $data = "Exif\x00\x00" . $tiff;
    $segment = "\xff\xe1" . pack('n', strlen($data) + 2) . $data;
    file_put_contents($path, substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));
}

$paths = [];
$outputs = [];
try {
    putenv('MUSEUM_IMAGE_MAX_EDGE_PX=120');
    putenv('MUSEUM_IMAGE_TARGET_BYTES=819200');
    putenv('MUSEUM_IMAGE_MAX_PIXELS=40000000');
    putenv('MUSEUM_IMAGE_MEMORY_BUDGET_BYTES=0');
    putenv('MUSEUM_IMAGE_COMPRESSION=1');

    $landscape = makeJpeg(300, 150); $paths[] = $landscape;
    $result = museum_bild_verkleinern($landscape, 'image/jpeg'); $outputs[] = $result['path'];
    assertImage($result['changed'] && $result['mime'] === 'image/jpeg', 'Landscape JPEG was not encoded');
    assertImage($result['width'] === 120 && $result['height'] === 60, 'Landscape JPEG dimensions are wrong');

    $oriented = makeJpeg(80, 40); $paths[] = $oriented;
    addExifOrientation($oriented, 6);
    assertImage(museum_bild_exif_orientation($oriented, 'image/jpeg') === 6, 'EXIF fixture has no orientation');
    $result = museum_bild_verkleinern($oriented, 'image/jpeg'); $outputs[] = $result['path'];
    assertImage($result['width'] === 40 && $result['height'] === 80, 'EXIF portrait was not rotated');

    // Kleine Dateigroesse ist kein Grund, uebergrosse Abmessungen zu behalten.
    $largeEdge = makeJpeg(600, 100); $paths[] = $largeEdge;
    assertImage(filesize($largeEdge) < 819200, 'Large-edge fixture is unexpectedly large');
    $result = museum_bild_verkleinern($largeEdge, 'image/jpeg'); $outputs[] = $result['path'];
    assertImage($result['width'] === 120 && $result['height'] === 20, 'Max edge was not enforced');

    $alphaPath = imageTemp('png'); $paths[] = $alphaPath;
    $alpha = imagecreatetruecolor(200, 100);
    imagealphablending($alpha, false); imagesavealpha($alpha, true);
    $transparent = imagecolorallocatealpha($alpha, 0, 0, 0, 127);
    imagefilledrectangle($alpha, 0, 0, 199, 99, $transparent);
    $red = imagecolorallocatealpha($alpha, 220, 20, 20, 0);
    imagefilledrectangle($alpha, 50, 25, 150, 75, $red);
    imagepng($alpha, $alphaPath); imagedestroy($alpha);
    $result = museum_bild_verkleinern($alphaPath, 'image/png'); $outputs[] = $result['path'];
    assertImage($result['mime'] === 'image/png' && $result['width'] === 120, 'Alpha PNG changed format or size incorrectly');
    $decoded = imagecreatefrompng($result['path']);
    $alphaValue = (imagecolorat($decoded, 0, 0) >> 24) & 0x7f;
    imagedestroy($decoded);
    assertImage($alphaValue === 127, 'PNG transparency was lost');

    $opaquePath = imageTemp('png'); $paths[] = $opaquePath;
    $opaque = imagecreatetruecolor(160, 80);
    imagefilledrectangle($opaque, 0, 0, 159, 79, imagecolorallocate($opaque, 240, 240, 240));
    imagepng($opaque, $opaquePath); imagedestroy($opaque);
    $result = museum_bild_verkleinern($opaquePath, 'image/png'); $outputs[] = $result['path'];
    assertImage($result['mime'] === 'image/jpeg', 'Opaque PNG was not converted to JPEG');

    // Die Qualitaetsschleife muss bei verfehltem Ziel wirklich bis unter die
    // Startqualitaet gehen; nur Start- und Endergebnis zu testen wuerde einen
    // wirkungslosen Loop nicht erkennen.
    $noisePath = imageTemp('jpg'); $paths[] = $noisePath;
    $noise = imagecreatetruecolor(400, 400);
    mt_srand(12345);
    for ($y = 0; $y < 400; $y++) {
        for ($x = 0; $x < 400; $x++) {
            imagesetpixel($noise, $x, $y, imagecolorallocate($noise, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
    }
    imagejpeg($noise, $noisePath, 95); imagedestroy($noise);
    putenv('MUSEUM_IMAGE_MAX_EDGE_PX=400');
    putenv('MUSEUM_IMAGE_TARGET_BYTES=1000');
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_START=82');
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_MIN=82');
    $startOnly = museum_bild_verkleinern($noisePath, 'image/jpeg'); $outputs[] = $startOnly['path'];
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_MIN=60');
    $qualityLoop = museum_bild_verkleinern($noisePath, 'image/jpeg'); $outputs[] = $qualityLoop['path'];
    assertImage($startOnly['bytes'] > 1000 && $qualityLoop['bytes'] < $startOnly['bytes'], 'JPEG quality loop did not reduce an oversized encoding');
    putenv('MUSEUM_IMAGE_MAX_EDGE_PX=120');
    putenv('MUSEUM_IMAGE_TARGET_BYTES=819200');
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_START');
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_MIN');

    // Zwei Bildbloecke: die Datei ist animiert und muss bytegleich bleiben.
    $gifPath = imageTemp('gif'); $paths[] = $gifPath;
    $frame = "\x21\xf9\x04\x00\x0a\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00";
    $gif = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff" . $frame . $frame . "\x3b";
    file_put_contents($gifPath, $gif);
    assertImage(substr_count($gif, "\x2c") === 2, 'GIF fixture is not animated');
    $result = museum_bild_verkleinern($gifPath, 'image/gif');
    assertImage(!$result['changed'] && hash_file('sha256', $result['path']) === hash('sha256', $gif), 'Animated GIF was modified');

    $largeGifPath = imageTemp('gif'); $paths[] = $largeGifPath;
    $largeGif = imagecreate(20, 10);
    imagecolorallocate($largeGif, 0, 0, 0);
    imagegif($largeGif, $largeGifPath); imagedestroy($largeGif);

    $pdfPath = imageTemp('pdf'); $paths[] = $pdfPath;
    file_put_contents($pdfPath, "%PDF-1.4\nphase-2-test\n%%EOF");
    $result = museum_bild_verkleinern($pdfPath, 'application/pdf');
    assertImage(!$result['changed'] && $result['bytes'] === filesize($pdfPath), 'PDF was modified');

    $broken = imageTemp('jpg'); $paths[] = $broken;
    file_put_contents($broken, 'not a jpeg');
    try {
        museum_bild_verkleinern($broken, 'image/jpeg');
        throw new RuntimeException('Broken image was accepted');
    } catch (MuseumBildException $e) {
        assertImage($e->error === 'image_decode_failed', 'Broken image returned wrong error');
    }

    putenv('MUSEUM_IMAGE_MAX_PIXELS=100');
    putenv('MUSEUM_IMAGE_COMPRESSION=0');
    try {
        museum_bild_verkleinern($landscape, 'image/jpeg');
        throw new RuntimeException('Pixel bomb bypassed the disabled compression switch');
    } catch (MuseumBildException $e) {
        assertImage($e->error === 'image_too_many_pixels', 'Disabled compression bypassed the pixel limit');
    }
    putenv('MUSEUM_IMAGE_COMPRESSION=1');
    try {
        museum_bild_verkleinern($largeGifPath, 'image/gif');
        throw new RuntimeException('GIF pixel bomb was accepted');
    } catch (MuseumBildException $e) {
        assertImage($e->error === 'image_too_many_pixels', 'GIF bypassed the pixel limit');
    }
    putenv('MUSEUM_IMAGE_MAX_PIXELS=40000000');
    putenv('MUSEUM_IMAGE_MEMORY_BUDGET_BYTES=1024');
    try {
        museum_bild_verkleinern($landscape, 'image/jpeg');
        throw new RuntimeException('Memory-heavy image was accepted');
    } catch (MuseumBildException $e) {
        assertImage($e->error === 'image_memory_limit', 'Memory estimate returned wrong error');
    }
    putenv('MUSEUM_IMAGE_MEMORY_BUDGET_BYTES=0');

    putenv('MUSEUM_MAX_UPLOAD_BYTES=0');
    assertImage(museum_bild_env_int('MUSEUM_MAX_UPLOAD_BYTES', 25 * 1024 * 1024, 0) === 0, 'Upload limit cannot be disabled with zero');
    putenv('MUSEUM_MAX_UPLOAD_BYTES');

    if (function_exists('imagewebp') && function_exists('imagecreatefromwebp')) {
        $webpPath = imageTemp('webp'); $paths[] = $webpPath;
        $webp = imagecreatetruecolor(200, 100);
        imagealphablending($webp, false); imagesavealpha($webp, true);
        imagefilledrectangle($webp, 0, 0, 199, 99, imagecolorallocatealpha($webp, 0, 0, 0, 127));
        imagefilledrectangle($webp, 50, 25, 150, 75, imagecolorallocatealpha($webp, 30, 160, 60, 0));
        imagewebp($webp, $webpPath, 90); imagedestroy($webp);
        $result = museum_bild_verkleinern($webpPath, 'image/webp'); $outputs[] = $result['path'];
        assertImage($result['mime'] === 'image/webp' && $result['width'] === 120, 'WebP was not resized');
        $decodedWebp = imagecreatefromwebp($result['path']);
        $webpAlpha = (imagecolorat($decodedWebp, 0, 0) >> 24) & 0x7f;
        imagedestroy($decodedWebp);
        assertImage($webpAlpha > 100, 'WebP transparency was lost');
    }

    $environment = museum_bild_umgebung();
    assertImage($environment['gd'] && $environment['exif'], 'Required image extensions are missing');
    echo "Bildkompression integration checks passed\n";
} finally {
    putenv('MUSEUM_IMAGE_MAX_EDGE_PX');
    putenv('MUSEUM_IMAGE_TARGET_BYTES');
    putenv('MUSEUM_IMAGE_MAX_PIXELS');
    putenv('MUSEUM_IMAGE_MEMORY_BUDGET_BYTES');
    putenv('MUSEUM_IMAGE_COMPRESSION');
    putenv('MUSEUM_MAX_UPLOAD_BYTES');
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_START');
    putenv('MUSEUM_IMAGE_JPEG_QUALITY_MIN');
    removeImages(array_merge($paths, $outputs));
}
