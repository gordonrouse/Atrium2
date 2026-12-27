<?php
// One problem: its timeline, who's dealing with it, notes and photos, and "sorted".

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();
$uid = (int) $user['id'];
$issue = issue_get((int) ($_GET['id'] ?? 0));
if ($issue === null) {
    redirect('issues.php');
}
$id = (int) $issue['id'];
$canManage = issue_can_manage($issue, $user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    try {
        switch (post('action')) {
            case 'note':
                $photo = photo_save($_FILES['photo'] ?? null);
                if (trim(post('text')) === '' && $photo === null) {
                    throw new InvalidArgumentException('Write something or add a photo.');
                }
                issue_add_update($id, $uid, 'note', post('text'), $photo);
                break;
            case 'take':
                issue_take($id, $uid);
                flash('Thanks for taking it on.');
                break;
            case 'assign':
                if (!is_coordinator($user)) {
                    throw new InvalidArgumentException('Only co-ordinators can hand problems to others.');
                }
                issue_assign($id, (int) post('owner'), $uid);
                break;
            case 'resolve':
                if (!$canManage) {
                    throw new InvalidArgumentException('Only co-ordinators or whoever is dealing with it can mark it sorted.');
                }
                issue_resolve($id, $uid, post('text'), photo_save($_FILES['photo'] ?? null));
                flash('Marked as sorted.');
                break;
            case 'reopen':
                if (!is_coordinator($user)) {
                    throw new InvalidArgumentException('Only co-ordinators can reopen problems.');
                }
                issue_reopen($id, $uid, post('text'));
                break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('issue.php?id=' . $id);
}

$open = $issue['status'] === 'open';
ob_start();
?>
  <section class="c-card">
    <p class="c-label"><?= $open ? 'Open' : 'Sorted' ?> · reported <?= h(nice_date(substr($issue['raised_at'], 0, 10), true)) ?></p>
    <p class="c-lead"><?= $issue['owner_id'] ? h($issue['owner_name']) . ' is dealing with it' : 'Nobody is dealing with it yet' ?></p>
<?php if ($open && (int) $issue['owner_id'] !== $uid): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="take">
      <button class="a-btn c-big">I'll deal with it</button></form>
<?php endif; ?>
<?php if ($open && is_coordinator($user)): ?>
    <details class="c-edit"><summary>Ask someone else</summary>
      <form method="post" class="c-form"><?= csrf_field() ?><input type="hidden" name="action" value="assign">
        <select name="owner"><?php foreach (users_all(true) as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === (int) $issue['owner_id'] ? ' selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></select>
        <button class="a-btn">Ask them</button>
      </form>
    </details>
<?php endif; ?>
  </section>

  <section class="c-card">
    <h2>What's happened</h2>
    <ol class="c-timeline">
<?php foreach (issue_updates($id) as $u): ?>
      <li class="is-<?= h($u['kind']) ?>">
        <p class="c-small"><strong><?= h($u['user_name'] ?? 'Someone') ?></strong> <?= h(ATRIUM_ISSUE_UPDATE_WORDS[$u['kind']]) ?> · <?= h(nice_date(substr($u['at'], 0, 10))) ?> <?= h(substr($u['at'], 11, 5)) ?></p>
<?php if ($u['text'] !== ''): ?>
        <p class="c-note-text"><?= h($u['text']) ?></p>
<?php endif; ?>
<?php if ($u['photo'] && photo_name_valid($u['photo'])): ?>
        <a href="photo.php?f=<?= h($u['photo']) ?>"><img class="c-photo" src="photo.php?f=<?= h($u['photo']) ?>" alt="Photo" loading="lazy"></a>
<?php endif; ?>
      </li>
<?php endforeach; ?>
    </ol>
  </section>

  <section class="c-card">
    <form method="post" enctype="multipart/form-data" class="c-form"><?= csrf_field() ?>
      <input type="hidden" name="action" value="note">
      <label>Add an update <textarea name="text" rows="2" placeholder="e.g. Plumber booked for Tuesday"></textarea></label>
      <label>Photo <input type="file" name="photo" accept="image/*"></label>
      <button class="a-btn secondary c-big">Add</button>
    </form>
  </section>

<?php if ($open && $canManage): ?>
  <section class="c-card">
    <form method="post" enctype="multipart/form-data" class="c-form"><?= csrf_field() ?>
      <input type="hidden" name="action" value="resolve">
      <label>What was done? <textarea name="text" rows="2" required placeholder="e.g. Replaced the washer; no more leak"></textarea></label>
      <label>Photo (optional) <input type="file" name="photo" accept="image/*"></label>
      <button class="a-btn c-big">Mark as sorted</button>
    </form>
  </section>
<?php elseif (!$open && is_coordinator($user)): ?>
  <section class="c-card">
    <form method="post" class="c-form"><?= csrf_field() ?><input type="hidden" name="action" value="reopen">
      <label>Not fixed after all? <input name="text" placeholder="Why (optional)"></label>
      <button class="a-btn secondary c-big">Reopen</button>
    </form>
  </section>
<?php endif; ?>
  <a class="c-link" href="issues.php">‹ All problems</a>
<?php
render_page($issue['title'], ob_get_clean(), ['tab' => 'issues']);
