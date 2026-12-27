<?php
// Admin: people, their roles and their personal links.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$me = require_user('admin');

// Shows a personal link once, straight after it is made. Only its hash is kept, so it can't be shown again later.
function show_link(array $person, string $token, string $heading): never
{
    $url = login_url($token);
    if (!preg_match('~^https?://~', $url)) {
        $url = (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . app_base() . 'l/' . $token;
    }
    $org = setting('org_name');
    $message = 'Hi ' . first_name($person['name']) . ', here is your personal link for the ' . $org . ' rota and checklists. '
        . 'Open it on your phone; it keeps you signed in. Please don\'t share it: ' . $url;
    $sms = $person['phone'] !== '' ? 'sms:' . preg_replace('/\s+/', '', $person['phone']) . '?&body=' . rawurlencode($message) : '';
    ob_start();
    ?>
  <section class="c-card c-form">
    <h2><?= h($heading) ?></h2>
    <p>Send this link to <strong><?= h($person['name']) ?></strong>. It's shown only now; you can make a new one at any time.</p>
    <input type="text" readonly value="<?= h($url) ?>" id="c-link" onclick="this.select()">
    <div class="c-tools">
      <button class="a-btn" type="button" id="c-share" data-text="<?= h($message) ?>" data-url="<?= h($url) ?>">Share…</button>
      <button class="a-btn secondary" type="button" id="c-copy">Copy</button>
<?php if ($sms !== ''): ?>
      <a class="a-btn secondary" href="<?= h($sms) ?>">Text it</a>
<?php endif; ?>
    </div>
    <a class="c-link" href="users.php">‹ Back to people</a>
  </section>
  <script>
  (function () {
    var share = document.getElementById('c-share'), copy = document.getElementById('c-copy'), link = document.getElementById('c-link');
    if (!navigator.share) share.hidden = true;
    share.addEventListener('click', function () { navigator.share({ text: share.dataset.text }).catch(function () {}); });
    copy.addEventListener('click', function () {
      (navigator.clipboard ? navigator.clipboard.writeText(link.value) : Promise.reject()).then(function () { copy.textContent = 'Copied ✓'; },
        function () { link.select(); document.execCommand('copy'); copy.textContent = 'Copied ✓'; });
    });
  })();
  </script>
    <?php
    render_page('Personal link', ob_get_clean(), ['tab' => 'more']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    try {
        switch (post('action')) {
            case 'add':
                [$id, $token] = user_create($_POST);
                show_link(user_get($id), $token, 'Added ' . user_get($id)['name']);
            case 'save':
                user_update((int) post('id'), $_POST, (int) $me['id']);
                flash('Saved.');
                redirect('users.php');
            case 'reissue':
                $id = (int) post('id');
                $token = user_reissue_link($id);
                show_link(user_get($id), $token, 'New link made');
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
        redirect('users.php' . (post('id') !== '' ? '?id=' . (int) post('id') : ''));
    }
    redirect('users.php');
}

function role_select(string $current): string
{
    $out = '<select name="role">';
    foreach (ATRIUM_ROLES as $key => $label) {
        $out .= '<option value="' . $key . '"' . ($key === $current ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $out . '</select>';
}

// Edit one person
if (isset($_GET['id'])) {
    $p = user_get((int) $_GET['id']);
    if ($p === null) {
        redirect('users.php');
    }
    ob_start();
    ?>
  <section class="c-card">
    <form method="post" class="c-form"><?= csrf_field() ?>
      <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
      <label>Name <input name="name" required maxlength="80" value="<?= h($p['name']) ?>" autocomplete="off"></label>
      <label>Role <?= role_select($p['role']) ?></label>
      <label>Mobile <input name="phone" type="tel" inputmode="tel" value="<?= h($p['phone']) ?>"></label>
      <label>Email <input name="email" type="email" value="<?= h($p['email']) ?>"></label>
      <label class="c-check"><input type="checkbox" name="active" value="1"<?= $p['active'] ? ' checked' : '' ?>> Active (can sign in and be on the rota)</label>
      <button class="a-btn c-big">Save</button>
    </form>
  </section>
  <section class="c-card">
    <h2>Personal link</h2>
    <p class="c-small">Made <?= h($p['token_created_at'] ? nice_date(substr($p['token_created_at'], 0, 10), true) : 'never') ?>. A new link stops the old one working and signs <?= h(first_name($p['name'])) ?> out on every phone.</p>
    <form method="post" onsubmit="return confirm('Make a new link? The old one will stop working.')"><?= csrf_field() ?>
      <input type="hidden" name="action" value="reissue"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
      <button class="a-btn secondary c-big">Make a new link</button></form>
  </section>
  <a class="c-link" href="users.php">‹ Back to people</a>
    <?php
    render_page($p['name'], ob_get_clean(), ['tab' => 'more']);
    exit;
}

// The list
$people = users_all();
ob_start();
?>
  <details class="c-card c-add"<?= !$people ? ' open' : '' ?>>
    <summary class="a-btn c-big">Add a person</summary>
    <form method="post" class="c-form"><?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <label>Name <input name="name" required maxlength="80" autocomplete="off"></label>
      <label>Role <?= role_select('keyholder') ?></label>
      <label>Mobile <input name="phone" type="tel" inputmode="tel" placeholder="For texting their link (optional)"></label>
      <label>Email <input name="email" type="email" placeholder="Optional"></label>
      <button class="a-btn c-big">Add and get their link</button>
    </form>
  </details>
  <section class="c-card">
    <div class="c-list">
<?php foreach ($people as $p): ?>
      <a class="c-panel<?= $p['active'] ? '' : ' is-off' ?>" href="users.php?id=<?= (int) $p['id'] ?>">
        <span class="c-panel-name"><span><?= h($p['name']) ?><span class="c-sub"><?= h(role_label($p['role'])) ?><?= $p['active'] ? '' : ' · switched off' ?></span></span></span>
        <span class="c-panel-btn c-btn-quiet">Edit</span>
      </a>
<?php endforeach; ?>
    </div>
  </section>
<?php
render_page('People', ob_get_clean(), ['tab' => 'more']);
