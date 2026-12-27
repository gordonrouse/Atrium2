<?php
// This phone's notifications: switch on/off, test, and the email choice.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
$user = current_user();
if ($user === null || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'error' => 'Please refresh the page and try again.']));
}
$uid = (int) $user['id'];
try {
    switch (post('action')) {
        case 'subscribe':
            push_subscribe($uid, post('endpoint'), post('p256dh'), post('auth'), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            break;
        case 'unsubscribe':
            push_unsubscribe($uid, post('endpoint'));
            break;
        case 'test':
            notify($uid, 'test:' . bin2hex(random_bytes(4)), 'test', 'Notifications are working', 'You\'ll get reminders and alerts here.', 'more.php');
            break;
        default:
            throw new InvalidArgumentException('Unknown action.');
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'error' => $e->getMessage()]));
}
echo json_encode(['ok' => true]);
