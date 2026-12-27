<?php
// Serves a problem photo to signed-in people only.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

require_user();
$name = (string) ($_GET['f'] ?? '');
$path = photo_dir() . '/' . $name;
if (!photo_name_valid($name) || !is_file($path)) {
    http_response_code(404);
    exit;
}
header_remove('Cache-Control');
header('Cache-Control: private, max-age=86400');
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
readfile($path);
