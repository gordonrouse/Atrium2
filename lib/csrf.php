<?php
// CSRF: one token per signed-in phone, kept in its sessions row.
// Forms send it as a hidden "csrf" field; fetch() sends it as an X-CSRF header.

declare(strict_types=1);

function csrf_token(): string
{
    $user = current_user();
    return (string) ($user['csrf'] ?? '');
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    $sent = (string) ($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? ''));
    $expected = csrf_token();
    return $expected !== '' && $sent !== '' && hash_equals($expected, $sent);
}

function csrf_require(): void
{
    if (!csrf_ok()) {
        http_response_code(403);
        exit('This page was open too long. Go back, refresh and try again.');
    }
}
