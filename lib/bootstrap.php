<?php
// Loaded first by every page.

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/rota.php';
require_once __DIR__ . '/checklist.php';
require_once __DIR__ . '/view.php';

date_default_timezone_set((string) atrium_config()['timezone']);

if (PHP_SAPI !== 'cli') {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? $v : $default;
}
