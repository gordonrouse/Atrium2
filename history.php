<?php
// Co-ordinators: the last 30 days of unlocks and lock-ups, with issues and notes.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

require_user('coordinator');

$runs = history(30);
ob_start();
if (!$runs): ?>
  <section class="c-card"><p>Nothing yet. Finished checklists show here.</p></section>
<?php endif;
$lastDate = null;
foreach ($runs as $run):
    if ($run['date'] !== $lastDate):
        if ($lastDate !== null) { echo "    </div>\n  </section>\n"; }
        $lastDate = $run['date']; ?>
  <section class="c-card">
    <h2><?= h(nice_date($run['date'], true)) ?></h2>
    <div class="c-history">
<?php endif;
    $state = $run['completed_at'] === null ? 'going' : ($run['outcome'] === 'done' ? 'done' : 'cant');
    ?>
      <article class="c-run is-<?= $state ?><?= $run['issues'] ? ' has-issues' : '' ?>">
        <p class="c-run-head"><strong><?php if (checklist_date_allowed($run['date'], current_user())): ?><a href="check.php?duty=<?= h($run['duty']) ?>&amp;date=<?= h($run['date']) ?>"><?= h(ATRIUM_DUTIES[$run['duty']]) ?> ›</a><?php else: ?><?= h(ATRIUM_DUTIES[$run['duty']]) ?><?php endif; ?></strong>
          <span class="c-badge is-<?= $state ?>"><?= $state === 'going' ? 'Started ' . h(substr($run['started_at'], 11, 5)) : ($state === 'done' ? '✓ ' . h(substr($run['completed_at'], 11, 5)) : 'Couldn\'t · ' . h(substr($run['completed_at'], 11, 5))) ?></span></p>
        <p class="c-small">by <?= h($run['by_name'] ?? $run['started_name'] ?? 'someone') ?></p>
<?php foreach ($run['issues'] as $issue): ?>
        <p class="c-issue-line">⚠ <?= h($issue['label_snapshot']) ?><?= $issue['issue_note'] !== '' ? ': ' . h($issue['issue_note']) : '' ?></p>
<?php endforeach; ?>
<?php if ($run['note'] !== ''): ?>
        <p class="c-note-text">“<?= h($run['note']) ?>” <span class="c-small">to <?= h(strtolower(ATRIUM_NOTE_FOR[$run['note_for']] ?? '')) ?></span></p>
<?php endif; ?>
      </article>
<?php endforeach;
if ($lastDate !== null) { echo "    </div>\n  </section>\n"; }
render_page('History', ob_get_clean(), ['tab' => 'history']);
