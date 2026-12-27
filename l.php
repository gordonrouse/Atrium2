<?php
// Personal link: /l/<token> (rewritten to l.php?t=<token>). Signs this phone in and goes home.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$token = strtolower((string) ($_GET['t'] ?? ''));
$user = user_by_token($token);

if ($user === null) {
    http_response_code(404);
    render_page('Link not recognised', '<section class="c-card"><h2>This link doesn\'t work any more</h2>'
        . '<p>It may have been replaced with a new one. Ask your co-ordinator to send you your personal link again.</p></section>');
    exit;
}

$old = (string) ($_COOKIE[ATRIUM_COOKIE] ?? '');
if ($old !== '') {
    session_end($old);
}
auth_set_cookie(session_start_for((int) $user['id'], (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
flash('Welcome, ' . first_name($user['name']) . '. This phone will stay signed in. New here? See More › How it works.');
redirect('index.php');
