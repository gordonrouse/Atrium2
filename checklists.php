<?php
// Admin: the unlock and lock-up checklists.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

require_user('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = (int) post('id');
    try {
        switch (post('action')) {
            case 'add':
                item_add(post('duty'), post('label'));
                break;
            case 'rename':
                item_rename($id, post('label'));
                flash('Saved.');
                break;
            case 'up':
            case 'down':
                item_move($id, post('action') === 'up' ? -1 : 1);
                break;
            case 'retire':
                item_set_active($id, false);
                flash('Taken off the checklist. Past checklists still show it.');
                break;
            case 'restore':
                item_set_active($id, true);
                break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('checklists.php#' . (post('duty') ?: 'unlock'));
}

ob_start();
foreach (ATRIUM_DUTIES as $duty => $label):
    $items = checklist_items($duty, false);
    ?>
  <section class="c-card" id="<?= $duty ?>">
    <h2><?= h($label) ?> checklist</h2>
    <div class="c-list">
<?php foreach ($items as $i => $item): ?>
<?php if (!$item['active']) { continue; } ?>
      <div class="c-edit-item">
        <form method="post" class="c-inline-form"><?= csrf_field() ?>
          <input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="duty" value="<?= $duty ?>">
          <input name="label" value="<?= h($item['label']) ?>" maxlength="120" aria-label="Item text" onchange="this.form.submit()">
        </form>
        <form method="post" class="c-item-tools"><?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="duty" value="<?= $duty ?>">
          <button class="c-icon-btn" name="action" value="up" aria-label="Move up">↑</button>
          <button class="c-icon-btn" name="action" value="down" aria-label="Move down">↓</button>
          <button class="c-icon-btn" name="action" value="retire" aria-label="Remove" onclick="return confirm('Take this off the checklist?')">✕</button>
        </form>
      </div>
<?php endforeach; ?>
    </div>
    <form method="post" class="c-inline-form c-add-item"><?= csrf_field() ?>
      <input type="hidden" name="action" value="add"><input type="hidden" name="duty" value="<?= $duty ?>">
      <input name="label" maxlength="120" placeholder="Add an item…" required>
      <button class="a-btn">Add</button>
    </form>
<?php $retired = array_filter($items, fn($it) => !$it['active']); if ($retired): ?>
    <details class="c-retired"><summary>Removed items (<?= count($retired) ?>)</summary>
<?php foreach ($retired as $item): ?>
      <form method="post" class="c-retired-row"><?= csrf_field() ?>
        <input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="duty" value="<?= $duty ?>">
        <span><?= h($item['label']) ?></span><button class="a-btn secondary c-btn-sm">Put back</button></form>
<?php endforeach; ?>
    </details>
<?php endif; ?>
  </section>
<?php endforeach;
render_page('Checklists', ob_get_clean(), ['tab' => 'more']);
