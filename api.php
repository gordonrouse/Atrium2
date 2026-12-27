<?php
// JSON endpoint for the checklist screen. Every reply is the whole view, so the phone just redraws.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function api_reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$user = current_user();
if ($user === null) {
    api_reply(['ok' => false, 'error' => 'You\'re signed out on this phone. Open your personal link again.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) {
    api_reply(['ok' => false, 'error' => 'Please refresh the page and try again.'], 403);
}

$duty = post('duty');
$date = post('date', atrium_today());
if (!checklist_date_allowed($date, $user)) {
    api_reply(['ok' => false, 'error' => 'You can only do today\'s checklist.'], 422);
}
if (!duty_valid($duty)) {
    api_reply(['ok' => false, 'error' => 'Unknown checklist.'], 422);
}
$uid = (int) $user['id'];

try {
    switch (post('action')) {
        case 'view':
            break;
        case 'start':
            run_start($date, $duty, $uid);
            break;
        case 'tick':
            // Ticks can arrive late from a phone that lost signal: start the run if needed so none are lost.
            $run = run_for($date, $duty);
            if ($run === null) {
                $run = run_start($date, $duty, $uid);
            }
            run_tick((int) $run['id'], (int) post('item'), post('state'), post('note'), $uid);
            break;
        case 'finish':
            $run = run_for($date, $duty);
            if ($run === null) {
                $run = run_start($date, $duty, $uid);
            }
            $run = run_finish((int) $run['id'], post('outcome'), post('note'), post('note_for'), $uid);
            issues_from_run($run);
            notify_run_finished($run);
            break;
        case 'reopen':
            $run = run_for($date, $duty);
            if (!is_coordinator($user) || $run === null || $run['completed_at'] === null) {
                api_reply(['ok' => false, 'error' => 'Only co-ordinators can reopen a finished checklist.'], 403);
            }
            run_reopen((int) $run['id']);
            break;
        default:
            api_reply(['ok' => false, 'error' => 'Unknown action.'], 422);
    }
} catch (InvalidArgumentException $e) {
    api_reply(['ok' => false, 'error' => $e->getMessage()] + check_view($date, $duty, $user), 422);
}

api_reply(check_view($date, $duty, $user));
