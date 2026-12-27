<?php
// Copy to config.php and fill in. config.php is never committed or served.
return [
    // Which organisation's data to use. One SQLite file per organisation: storage/orgs/<org>.sqlite.
    'org' => 'main',
    // Full address of the app, used in personal links, e.g. https://atrium.example.org
    // Leave blank to work it out from each request.
    'base_url' => '',
    'timezone' => 'Europe/London',
    // Reminders and alerts by email are sent from this address (leave blank for phone notifications only).
    'mail_from' => '',
    // To run checks from a web cron service: https://your-site/cron.php?key=<cron_key>. Make it long and random.
    'cron_key' => '',
    // true if a real cron job runs cron.php, so page visits needn't.
    'cron_only' => false,
    // Where the database lives. Must be writable by the web server. Defaults to ./storage
    // 'storage_dir' => __DIR__ . '/storage',
];
