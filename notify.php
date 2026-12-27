<?php
// Called by the service worker (sw.js) when a push wakes the phone: which message to show.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
$user = current_user();
$n = $user ? notification_next_for_push((int) $user['id']) : null;
echo json_encode($n ? [
    'title' => $n['title'],
    'body' => $n['body'],
    'url' => $n['url'],
    'tag' => $n['kind'] . '-' . $n['id'],
] : ['title' => setting('org_name'), 'body' => 'Open Atrium to see what\'s new.', 'url' => 'index.php', 'tag' => 'atrium']);
