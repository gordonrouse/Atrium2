<?php
// The unlock / lock-up checklist for today. The page is drawn by assets/check.js from api.php's JSON.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();
$duty = (string) ($_GET['duty'] ?? '');
if (!duty_valid($duty)) {
    redirect('index.php');
}
$view = check_view(atrium_today(), $duty);

$body = '<div id="c-app" data-csrf="' . h(csrf_token()) . '" data-view="' . h(json_encode($view)) . '" data-me="' . h(first_name($user['name'])) . '">'
    . '<p class="c-error" id="c-error" role="alert" hidden></p>'
    . '<p class="c-notice c-offline" id="c-offline" hidden>No signal: your ticks are saved on this phone and will be sent when you\'re back online.</p>'
    . '<div id="c-screen"><section class="c-card"><p>Loading…</p></section></div>'
    . '</div>'
    . '<noscript><section class="c-card"><p>This checklist needs JavaScript switched on.</p></section></noscript>';

render_page($view['dutyLabel'], $body, [
    'tab' => 'home',
    'heading' => $duty === 'unlock' ? 'Unlocking' : 'Locking up',
    'scripts' => '<script src="assets/check.js?v=' . ATRIUM_ASSET_V . '"></script>',
]);
