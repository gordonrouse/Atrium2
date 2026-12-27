<?php
// First-time setup: php bin/create_admin.php "Your Name" ["Building name"]
// Creates an admin and prints their personal link. Run again to add another admin.

declare(strict_types=1);
require dirname(__DIR__) . '/lib/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit;
}
$name = trim($argv[1] ?? '');
if ($name === '') {
    fwrite(STDERR, "Usage: php bin/create_admin.php \"Your Name\" [\"Building name\"]\n");
    exit(1);
}
if (isset($argv[2]) && trim($argv[2]) !== '') {
    setting_set('org_name', trim($argv[2]));
}
[$id, $token] = user_create(['name' => $name, 'role' => 'admin']);
$base = rtrim((string) atrium_config()['base_url'], '/');
echo "Admin added: $name\n";
echo "Personal link: " . ($base !== '' ? $base : '<your site address>') . "/l/$token\n";
echo "Open it on your phone. Keep it private: it signs you in.\n";
