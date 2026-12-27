<?php
// More: admin pages, who you are, and signing this phone out.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'email') {
    csrf_require();
    db_run('UPDATE users SET notify_email = ? WHERE id = ?', [post('on') === '1' ? 1 : 0, $user['id']]);
    flash(post('on') === '1' ? 'You\'ll get emails too.' : 'No more emails. You\'ll still see alerts here.');
    redirect('more.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'signout') {
    csrf_require();
    session_end((string) ($_COOKIE[ATRIUM_COOKIE] ?? ''));
    auth_set_cookie('');
    redirect('index.php');
}

ob_start();
?>
  <section class="c-card">
    <p class="c-lead"><?= h($user['name']) ?></p>
    <p class="c-small"><?= h(role_label($user['role'])) ?> · <?= h(setting('org_name')) ?></p>
  </section>
  <a class="c-panel" href="help.php"><span class="c-panel-name">How it works</span><span class="c-panel-btn c-btn-quiet">›</span></a>
<?php if (is_admin($user)): ?>
  <section class="c-card">
    <h2>Admin</h2>
    <div class="c-list">
      <a class="c-panel" href="users.php"><span class="c-panel-name">People and links</span><span class="c-panel-btn c-btn-quiet">›</span></a>
      <a class="c-panel" href="checklists.php"><span class="c-panel-name">Checklists</span><span class="c-panel-btn c-btn-quiet">›</span></a>
      <a class="c-panel" href="settings.php"><span class="c-panel-name">Settings</span><span class="c-panel-btn c-btn-quiet">›</span></a>
    </div>
  </section>
<?php endif; ?>
  <section class="c-card" id="c-push" data-key="<?= h(vapid_public_key()) ?>" data-csrf="<?= h(csrf_token()) ?>">
    <h2>Reminders and alerts</h2>
    <p class="c-small">The evening before your duty, and if a duty looks missed<?= is_coordinator($user) ? ' (co-ordinators: or there\'s a gap tomorrow)' : '' ?>.</p>
    <p class="c-push-state" id="c-push-state">Checking this phone…</p>
    <p class="c-small" id="c-push-ios" hidden>On an iPhone: tap Share › <strong>Add to Home Screen</strong>, open Atrium from there, then come back to this page to switch notifications on.</p>
    <div class="c-tools">
      <button class="a-btn" type="button" id="c-push-on" hidden>Turn on for this phone</button>
      <button class="a-btn secondary" type="button" id="c-push-test" hidden>Send a test</button>
      <button class="a-btn secondary" type="button" id="c-push-off" hidden>Turn off</button>
    </div>
<?php if ($user['email'] !== ''): ?>
    <form method="post" class="c-email-pref"><?= csrf_field() ?>
      <input type="hidden" name="action" value="email"><input type="hidden" name="on" value="<?= $user['notify_email'] ? '0' : '1' ?>">
      <span class="c-small">Email to <?= h($user['email']) ?>: <strong><?= $user['notify_email'] ? 'on' : 'off' ?></strong></span>
      <button class="a-btn secondary c-btn-sm"><?= $user['notify_email'] ? 'Turn off' : 'Turn on' ?></button>
    </form>
<?php else: ?>
    <p class="c-small">No email address on your record, so phone notifications are the way to hear.</p>
<?php endif; ?>
  </section>
  <section class="c-card">
    <h2>This phone</h2>
    <p class="c-small">Tip: add this page to your home screen (Share › Add to Home Screen) to open it like an app.</p>
    <form method="post" onsubmit="return confirm('Sign out on this phone? You\'ll need your personal link to sign back in.')"><?= csrf_field() ?>
      <input type="hidden" name="action" value="signout">
      <button class="a-btn secondary c-big">Sign out on this phone</button></form>
  </section>
  <p class="c-small c-center">Atrium2 <?= h(trim((string) @file_get_contents(__DIR__ . '/VERSION'))) ?></p>
<?php
render_page('More', ob_get_clean(), ['tab' => 'more', 'scripts' => '<script src="assets/push.js?v=' . ATRIUM_ASSET_V . '"></script>']);
