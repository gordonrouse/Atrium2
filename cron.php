<?php
// The duty watcher, for a real cron job every 5 minutes:
//   */5 * * * * php /path/to/atrium/cron.php
// or over the web: https://your-site/cron.php?key=<cron_key from config.php>
// Without either, page visits run it instead (see lib/bootstrap.php).

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    $key = (string) (atrium_config()['cron_key'] ?? '');
    if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit('Forbidden');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
$log = duty_watch_tick(true) ?? ['already running'];
echo atrium_stamp() . ' ' . ($log ? implode("\n", $log) : 'nothing to send') . "\n";
