<?php
// Tiny test kit: a fresh in-memory database per test file and a fixed clock.

declare(strict_types=1);

$GLOBALS['atrium_test_config'] = ['org' => 'test', 'base_url' => 'https://atrium.test', 'timezone' => 'Europe/London', 'storage_dir' => sys_get_temp_dir()];
require dirname(__DIR__) . '/lib/bootstrap.php';

function fresh_db(string $now = '2026-12-19 08:00:00'): void
{
    $GLOBALS['atrium_test_now'] = $now;
    $GLOBALS['atrium_test_pdo'] = db_open(':memory:');
}

function check(bool $ok, string $what): void
{
    if (!$ok) {
        $at = debug_backtrace()[0];
        fwrite(STDERR, "FAIL: $what (" . basename($at['file']) . ':' . $at['line'] . ")\n");
        exit(1);
    }
}

function throws(callable $fn, string $what): void
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return;
    }
    check(false, $what . ' should have been refused');
}

function person(string $name, string $role = 'keyholder'): array
{
    [$id] = user_create(['name' => $name, 'role' => $role]);
    return user_get($id);
}

function last_of(array $list)
{
    return $list ? $list[count($list) - 1] : null;
}
