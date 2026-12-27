<?php
// Loaded first by every page.

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/rota.php';
require_once __DIR__ . '/checklist.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/duties.php';
require_once __DIR__ . '/photos.php';
require_once __DIR__ . '/issues.php';
require_once __DIR__ . '/swaps.php';

date_default_timezone_set((string) atrium_config()['timezone']);

if (PHP_SAPI !== 'cli') {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    // Without a real cron job, page visits run the duty watcher (at most every few minutes, after the page is sent).
    if (empty(atrium_config()['cron_only']) && !isset($GLOBALS['atrium_test_pdo'])) {
        register_shutdown_function(static function (): void {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                duty_watch_tick();
            } catch (Throwable $e) {
                error_log('Atrium duty watcher: ' . $e->getMessage());
            }
        });
    }
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? $v : $default;
}
