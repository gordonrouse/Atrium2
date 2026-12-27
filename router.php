<?php
// For local testing only: php -S localhost:8080 router.php (does what .htaccess does).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/l/([a-fA-F0-9]{32})/?$~', $path, $m)) {
    $_GET['t'] = $m[1];
    $_SERVER['SCRIPT_NAME'] = '/l.php';
    require __DIR__ . '/l.php';
    return true;
}
if (preg_match('~^/(lib|storage|tests|bin)/|\.(sqlite|md|json)$|^/config~', $path) && $path !== '/manifest.webmanifest') {
    http_response_code(403);
    return true;
}
return false;
