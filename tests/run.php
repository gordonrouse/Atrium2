<?php
// php tests/run.php  — runs every tests/*_test.php in its own process.
$failed = 0;
foreach (glob(__DIR__ . '/*_test.php') as $file) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file), $code);
    echo ($code === 0 ? 'ok   ' : 'FAIL ') . basename($file) . "\n";
    $failed += $code === 0 ? 0 : 1;
}
exit($failed ? 1 : 0);
