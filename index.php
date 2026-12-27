<?php
// Home: handover notes, today's unlock and lock-up, and your next duties.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = current_user();

if ($user === null) {
    render_page('Welcome', '<section class="c-card c-center"><div class="c-tick c-tick-key" aria-hidden="true">🔑</div>'
        . '<h2>Sign in with your personal link</h2><p>Each keyholder has their own link. Open it on your phone once and you\'ll stay signed in.</p>'
        . '<p class="c-small">No link? Ask your co-ordinator to send it to you.</p></section>', ['heading' => 'Atrium']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (post('action') === 'dismiss') {
        note_dismiss((int) post('run'), (int) $user['id']);
    }
    if (post('action') === 'seen') {
        alert_seen((int) post('id'), (int) $user['id']);
    }
    redirect('index.php');
}

$today = atrium_today();
ob_start();

// Alerts and nudges (a "couldn't" alert is left out when its handover note is shown below)
$notes = notes_for_user($user);
$noteRuns = array_map(fn($n) => 'run:' . $n['id'] . ':', $notes);
foreach (alerts_for_user((int) $user['id']) as $alert) {
    foreach ($noteRuns as $prefix) {
        if (str_starts_with($alert['key'], $prefix)) {
            continue 2;
        }
    }
    ?>
  <section class="c-card c-alert<?= $alert['kind'] === 'nudge' ? ' is-nudge' : '' ?>">
    <a class="c-alert-main" href="<?= h($alert['url']) ?>">
      <strong><?= h($alert['title']) ?></strong>
      <?php if ($alert['body'] !== ''): ?><span><?= h($alert['body']) ?></span><?php endif; ?>
    </a>
    <div class="c-handover-foot">
      <span class="c-small"><?= h(nice_date(substr($alert['created_at'], 0, 10))) ?> at <?= h(substr($alert['created_at'], 11, 5)) ?></span>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="seen"><input type="hidden" name="id" value="<?= (int) $alert['id'] ?>">
        <button class="a-btn secondary c-btn-sm">Got it</button></form>
    </div>
  </section>
    <?php
}

// Handover notes
foreach ($notes as $note) {
    $who = $note['note_for'] === 'next' ? 'for you as next keyholder' : ($note['note_for'] === 'all' ? 'for everyone' : 'for co-ordinators');
    $issues = db_all("SELECT label_snapshot, issue_note FROM run_items WHERE run_id = ? AND state = 'issue'", [$note['id']]);
    ?>
  <section class="c-card c-handover<?= $note['outcome'] === 'cant' ? ' is-bad' : '' ?>">
    <p class="c-label"><?= h(ATRIUM_DUTIES[$note['duty']]) ?> · <?= h(nice_date($note['date'])) ?> · <?= h($who) ?></p>
    <?php if ($note['outcome'] === 'cant'): ?><p class="c-bad-line">Couldn't <?= $note['duty'] === 'unlock' ? 'unlock' : 'lock up' ?></p><?php endif; ?>
    <p class="c-note-text"><?= h($note['note']) ?></p>
    <?php foreach ($issues as $issue): ?>
      <p class="c-issue-line">⚠ <?= h($issue['label_snapshot']) ?><?= $issue['issue_note'] !== '' ? ': ' . h($issue['issue_note']) : '' ?></p>
    <?php endforeach; ?>
    <div class="c-handover-foot">
      <span class="c-small">From <?= h($note['by_name'] ?? 'someone') ?> at <?= h(substr($note['completed_at'], 11, 5)) ?></span>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dismiss"><input type="hidden" name="run" value="<?= (int) $note['id'] ?>">
        <button class="a-btn secondary c-btn-sm">Got it</button></form>
    </div>
  </section>
    <?php
}

// Can you help? Duties someone can't do, waiting for cover
$asks = array_values(array_filter(swaps_open(), fn($r) => (int) $r['from_user'] !== (int) $user['id']));
if ($asks): ?>
  <section class="c-card c-help">
    <h2>Can you help?</h2>
    <div class="c-list">
<?php foreach (array_slice($asks, 0, 4) as $ask): $slot = rota_slot($ask['date'], $ask['duty']); ?>
      <div class="c-panel is-cover">
        <span class="c-panel-name"><span><?= h(ATRIUM_DUTIES[$ask['duty']]) ?> <span class="c-time"><?= h(nice_date($ask['date'])) ?> · <?= h(duty_time($slot, $ask['duty'])) ?></span>
          <span class="c-sub"><?= h(first_name((string) $ask['from_name'])) ?> can't make it<?= $ask['reason'] !== '' ? ': ' . h($ask['reason']) : '' ?></span></span></span>
        <form method="post" action="rota.php" class="c-panel-form"><?= csrf_field() ?>
          <input type="hidden" name="action" value="claim"><input type="hidden" name="return" value="index">
          <input type="hidden" name="date" value="<?= h($ask['date']) ?>"><input type="hidden" name="duty" value="<?= h($ask['duty']) ?>">
          <button class="c-panel-btn">I'll do it</button></form>
      </div>
<?php endforeach; ?>
    </div>
  </section>
<?php endif;

// Today
?>
  <section class="c-card">
    <h2><?= h(atrium_now()->format('l j F')) ?></h2>
    <div class="c-list">
<?php foreach (ATRIUM_DUTIES as $duty => $label):
    $slot = rota_slot($today, $duty);
    $run = run_for($today, $duty);
    $mine = $slot && (int) $slot['user_id'] === (int) $user['id'];
    $state = 'todo';
    $btn = 'Start';
    if ($run && $run['completed_at'] === null) {
        $state = 'going';
        $btn = 'Continue';
    } elseif ($run && $run['outcome'] === 'done') {
        $state = 'done';
        $btn = '✓ ' . substr($run['completed_at'], 11, 5);
    } elseif ($run && $run['outcome'] === 'cant') {
        $state = 'cant';
        $btn = '⚠ Problem';
    }
    ?>
      <a class="c-panel is-<?= $state ?><?= $mine ? ' is-mine' : '' ?>" href="check.php?duty=<?= $duty ?>">
        <span class="c-panel-name"><span><?= h($label) ?> <span class="c-time"><?= h(duty_time($slot, $duty)) ?></span>
          <span class="c-sub"><?= $mine ? 'You' : h($slot['user_name'] ?? 'Nobody on the rota') ?></span></span></span>
        <span class="c-panel-btn"><?= h($btn) ?></span>
      </a>
<?php endforeach; ?>
    </div>
  </section>
<?php
// Your next duties
$upcoming = user_upcoming((int) $user['id'], 4);
?>
  <section class="c-card">
    <h2>Your next duties</h2>
<?php if (!$upcoming): ?>
    <p class="c-small">Nothing on the rota for you yet.</p>
    <a class="a-btn secondary c-big" href="rota.php">Find a gap to fill</a>
<?php else: ?>
    <ul class="c-duties">
<?php foreach ($upcoming as $d): ?>
      <li><span class="c-date-tile"><b><?= h((new DateTimeImmutable($d['date']))->format('j')) ?></b><?= h((new DateTimeImmutable($d['date']))->format('M')) ?></span>
        <span><strong><?= h(ATRIUM_DUTIES[$d['duty']]) ?></strong> · <?= h(nice_date($d['date'])) ?><br><span class="c-small">at <?= h(duty_time($d, $d['duty'])) ?><?= $d['note'] !== '' ? ' · ' . h($d['note']) : '' ?></span></span></li>
<?php endforeach; ?>
    </ul>
    <a class="c-link" href="rota.php">See the whole rota ›</a>
<?php endif; ?>
  </section>
<?php
// Problems
$openIssues = issues_open_count();
if (is_coordinator($user) && $openIssues > 0):
    $unowned = (int) db_one("SELECT COUNT(*) AS n FROM issues WHERE site_id = 1 AND status = 'open' AND owner_id IS NULL")['n']; ?>
  <a class="c-card c-issue-sum" href="issues.php">
    <strong><?= $openIssues ?> open <?= $openIssues === 1 ? 'problem' : 'problems' ?></strong>
    <span class="c-small"><?= $unowned ? $unowned . ' with nobody dealing with ' . ($unowned === 1 ? 'it' : 'them') : 'All being dealt with' ?> ›</span>
  </a>
<?php endif; ?>
  <p class="c-center"><a class="c-link" href="issues.php?report=1">Report a problem</a></p>
<?php
render_page('Home', ob_get_clean(), ['tab' => 'home', 'heading' => 'Hello, ' . first_name($user['name'])]);
