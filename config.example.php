<?php
// Copy to config.php and fill in. config.php is never committed or served.
return [
    // Which organisation's data to use. One SQLite file per organisation: storage/orgs/<org>.sqlite.
    'org' => 'main',
    // Full address of the app, used in personal links, e.g. https://atrium.example.org
    // Leave blank to work it out from each request.
    'base_url' => '',
    'timezone' => 'Europe/London',
    // Where the database lives. Must be writable by the web server. Defaults to ./storage
    // 'storage_dir' => __DIR__ . '/storage',
];
