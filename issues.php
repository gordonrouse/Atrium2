<?php
// Problems: what's open, what's sorted, and "Report a problem".

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    try {
        $photo = photo_save($_FILES['photo'] ?? null);
        $id = issue_create(post('title'), post('text'), (int) $user['id'], $photo);
        flash('Thanks. The co-ordinators have been told.');
        redirect('issue.php?id=' . $id);
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
        redirect('issues.php?report=1');
    }
}

$show = ($_GET['show'] ?? 'open') === 'sorted' ? 'resolved' : 'open';
$issues = issues_list($show);
$open = issues_open_count();
ob_start();
?>
  <details class="c-card c-add"<?= isset($_GET['report']) ? ' open' : '' ?>>
    <summary class="a-btn c-big">Report a problem</summary>
    <form method="post" enctype="multipart/form-data" class="c-form"><?= csrf_field() ?>
      <label>What's wrong? <input name="title" required maxlength="120" placeholder="e.g. Leak under the kitchen sink"></label>
      <label>Details <textarea name="text" rows="3" placeholder="Where, how bad, anything you've done (optional)"></textarea></label>
      <label>Photo <input type="file" name="photo" accept="image/*"></label>
      <button class="a-btn c-big">Send</button>
    </form>
  </details>
  <nav class="c-seg" aria-label="Show">
    <a href="issues.php"<?= $show === 'open' ? ' class="is-on" aria-current="page"' : '' ?>>Open (<?= $open ?>)</a>
    <a href="issues.php?show=sorted"<?= $show === 'resolved' ? ' class="is-on" aria-current="page"' : '' ?>>Sorted</a>
  </nav>
<?php if (!$issues): ?>
  <section class="c-card c-center"><p><?= $show === 'open' ? 'No open problems. 🎉' : 'Nothing sorted yet.' ?></p></section>
<?php endif; ?>
<?php foreach ($issues as $i): ?>
  <a class="c-card c-issue-card<?= $i['owner_id'] ? '' : ' is-unowned' ?>" href="issue.php?id=<?= (int) $i['id'] ?>">
    <strong><?= h($i['title']) ?><?= $i['photos'] ? ' 📷' : '' ?></strong>
<?php if ($i['latest']): ?>
    <span class="c-issue-latest"><?= h(mb_strimwidth($i['latest'], 0, 140, '…')) ?></span>
<?php endif; ?>
    <span class="c-small"><?= $show === 'open'
        ? h(nice_date(substr($i['raised_at'], 0, 10))) . ' · ' . ($i['owner_id'] ? h($i['owner_name']) . ' is on it' : 'Nobody on it yet')
        : 'Sorted ' . h(nice_date(substr((string) $i['resolved_at'], 0, 10))) ?></span>
  </a>
<?php endforeach; ?>
<?php
render_page('Problems', ob_get_clean(), ['tab' => 'issues']);
