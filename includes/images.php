<?php
/**
 * Image processing (GD). Every stored product photo is RE-ENCODED to WebP:
 * this strips metadata and anything embedded in the file, normalises size, and makes
 * pages faster. Two files are written per photo: "<name>.webp" (large) and "<name>-thumb.webp".
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

const IMG_MAX_SIDE = 1600;      // large image: longest side in px
const IMG_THUMB_WIDTH = 600;    // thumbnail width in px (keeps aspect ratio)
const IMG_QUALITY = 82;
const IMG_MAX_SOURCE_PIXELS = 40_000_000; // refuse decompression bombs (e.g. 8000×5000)

function products_image_dir(): string
{
    return APP_ROOT . '/assets/images/products';
}

/**
 * Decode raw bytes into a GD image after strict checks. Returns null if not a real JPEG/PNG/WebP.
 */
function image_from_bytes(string $bytes): ?GdImage
{
    if ($bytes === '' || strlen($bytes) > 20 * 1024 * 1024) {
        return null;
    }
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return null;
    }
    [$w, $h] = $info;
    if ($w < 50 || $h < 50 || $w * $h > IMG_MAX_SOURCE_PIXELS) {
        return null;
    }
    $img = @imagecreatefromstring($bytes);
    if (!$img instanceof GdImage) {
        return null;
    }
    // Respect camera rotation for JPEGs from phones.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($rot) {
            $r = imagerotate($img, $rot, 0);
            if ($r) {
                $img = $r;
            }
        }
    }
    return $img;
}

function image_resize(GdImage $src, int $maxW, int $maxH): GdImage
{
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, $maxW / $w, $maxH / $h);
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $dst;
}

/**
 * Save large + thumb WebP for $bytes at relative path $rel (e.g. "uploads/2026/11/name.webp").
 * Returns the relative path on success, null on failure.
 */
function image_store_webp(string $bytes, string $rel): ?string
{
    if (!preg_match('#^[A-Za-z0-9_\-/]+\.webp$#', $rel) || str_contains($rel, '..')) {
        return null;
    }
    $img = image_from_bytes($bytes);
    if (!$img) {
        return null;
    }
    $abs = products_image_dir() . '/' . $rel;
    $dir = dirname($abs);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    $large = image_resize($img, IMG_MAX_SIDE, IMG_MAX_SIDE);
    $thumb = image_resize($img, IMG_THUMB_WIDTH, IMG_THUMB_WIDTH * 3);
    $ok = imagewebp($large, $abs, IMG_QUALITY)
       && imagewebp($thumb, (string)preg_replace('/\.webp$/', '-thumb.webp', $abs), IMG_QUALITY - 4);
    if (!$ok) {
        @unlink($abs);
        return null;
    }
    @chmod($abs, 0644);
    @chmod((string)preg_replace('/\.webp$/', '-thumb.webp', $abs), 0644);
    return $rel;
}

/** Delete a stored photo and its thumbnail (only inside the products image folder). */
function image_delete(string $rel): void
{
    if (!preg_match('#^[A-Za-z0-9_\-/.]+\.(webp|png|jpe?g)$#i', $rel) || str_contains($rel, '..')) {
        return;
    }
    foreach ([$rel, (string)preg_replace('/\.(webp|png|jpe?g)$/i', '-thumb.webp', $rel)] as $f) {
        $abs = products_image_dir() . '/' . $f;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}
