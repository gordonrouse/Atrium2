<?php
// Photos on problems. Kept outside the web folder (storage/uploads/<org>/) and served only to signed-in people.
// Photos are shrunk to at most 1600px and re-saved as JPEG, which also strips location data from phone cameras.

declare(strict_types=1);

const ATRIUM_PHOTO_MAX_BYTES = 15 * 1024 * 1024;

function photo_dir(): string
{
    $dir = rtrim((string) atrium_config()['storage_dir'], '/') . '/uploads/' . atrium_org();
    if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the photo folder');
    }
    return $dir;
}

function photo_name_valid(string $name): bool
{
    return (bool) preg_match('/^[a-f0-9]{32}\.jpg$/', $name);
}

// Takes an entry from $_FILES. Returns the saved file name, or null if no photo was sent.
function photo_save(?array $file): ?string
{
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > ATRIUM_PHOTO_MAX_BYTES) {
        throw new InvalidArgumentException('That photo couldn\'t be uploaded. Try a smaller one.');
    }
    return photo_save_path((string) $file['tmp_name']);
}

function photo_save_path(string $path): string
{
    $info = @getimagesize($path);
    $loaders = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
    if ($info === false || !isset($loaders[$info[2]]) || !function_exists($loaders[$info[2]])) {
        throw new InvalidArgumentException('Please send a photo (JPEG, PNG or WebP).');
    }
    if ($info[0] * $info[1] > 60_000_000) {
        throw new InvalidArgumentException('That photo is too big.');
    }
    $img = @($loaders[$info[2]])($path);
    if ($img === false) {
        throw new InvalidArgumentException('That photo couldn\'t be read.');
    }
    // Phones store rotation separately; apply it before the data is stripped.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle !== 0) {
            $img = imagerotate($img, $angle, 0);
        }
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1, 1600 / max($w, $h));
    if ($scale < 1) {
        $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale));
    }
    $name = bin2hex(random_bytes(16)) . '.jpg';
    if (!imagejpeg($img, photo_dir() . '/' . $name, 82)) {
        throw new RuntimeException('Could not save the photo');
    }
    imagedestroy($img);
    return $name;
}
