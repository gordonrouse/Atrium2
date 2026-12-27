<?php
// More: admin pages, who you are, and signing this phone out.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();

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
  <section class="c-card">
    <h2>This phone</h2>
    <p class="c-small">Tip: add this page to your home screen (Share › Add to Home Screen) to open it like an app.</p>
    <form method="post" onsubmit="return confirm('Sign out on this phone? You\'ll need your personal link to sign back in.')"><?= csrf_field() ?>
      <input type="hidden" name="action" value="signout">
      <button class="a-btn secondary c-big">Sign out on this phone</button></form>
  </section>
  <p class="c-small c-center">AtriumV2 <?= h(trim((string) @file_get_contents(__DIR__ . '/VERSION'))) ?></p>
<?php
render_page('More', ob_get_clean(), ['tab' => 'more']);
