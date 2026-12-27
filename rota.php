<?php
// Rota: two weeks of day cards. Keyholders sign up for gaps; co-ordinators assign anyone.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();
$canEdit = is_coordinator($user);
$uid = (int) $user['id'];

// Two-week window starting on a Monday.
$from = (string) ($_GET['from'] ?? '');
if (!date_valid($from)) {
    $from = rota_week_start(atrium_today());
}
$fromDate = new DateTimeImmutable($from, atrium_tz());
$back = 'rota.php?from=' . $from;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $date = post('date');
    $duty = post('duty');
    try {
        switch (post('action')) {
            case 'claim':
                if (rota_claim($date, $duty, $uid)) {
                    flash('Thanks! You\'re on ' . strtolower(ATRIUM_DUTIES[$duty]) . ', ' . nice_date($date) . '.');
                } else {
                    flash('Sorry, someone else just took that one.', 'error');
                }
                break;
            case 'drop':
                if (swap_request($date, $duty, $uid, post('reason')) !== null) {
                    flash($date <= atrium_now()->modify('+' . ATRIUM_SWAP_ASK_DAYS . ' days')->format('Y-m-d')
                        ? 'Done. Everyone has been asked to cover; we\'ll tell you who does.'
                        : 'You\'re off that duty. It\'s now a gap for the co-ordinators to fill.');
                }
                break;
            case 'fill':
                if (!$canEdit) {
                    throw new InvalidArgumentException('Only co-ordinators can fill the rota.');
                }
                $n = rota_fill_from_week_before($from, 14);
                flash($n === 0 ? 'Nothing to fill: no gaps here that were covered the week before.'
                    : 'Filled ' . $n . ($n === 1 ? ' gap' : ' gaps') . ' from the week before. Check them over.');
                redirect($back);
            case 'assign':
                if (!$canEdit) {
                    throw new InvalidArgumentException('Only co-ordinators can change other people\'s duties.');
                }
                $who = post('user') === '' ? null : (int) post('user');
                rota_assign($date, $duty, $who, time_clean(post('time')), post('note'));
                flash('Saved.');
                break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect(post('return') === 'index' ? 'index.php' : $back . '#d-' . $date);
}

// "Can't do it": confirm, with an optional reason, before asking for cover.
$cant = null;
if (preg_match('/^(\d{4}-\d{2}-\d{2}):(unlock|lockup)$/', (string) ($_GET['cant'] ?? ''), $m)) {
    $s = rota_slot($m[1], $m[2]);
    if ($s && (int) $s['user_id'] === $uid && $m[1] >= atrium_today()) {
        $cant = ['date' => $m[1], 'duty' => $m[2], 'slot' => $s];
    }
}

$days = rota_range($from, 14);
$people = $canEdit ? users_all(true) : [];
$today = atrium_today();
ob_start();
?>
  <nav class="c-weeknav">
    <a class="a-btn secondary" href="rota.php?from=<?= $fromDate->modify('-14 days')->format('Y-m-d') ?>" aria-label="Earlier">‹</a>
    <span><?= h($fromDate->format('j M')) ?> – <?= h($fromDate->modify('+13 days')->format('j M')) ?></span>
    <a class="a-btn secondary" href="rota.php?from=<?= $fromDate->modify('+14 days')->format('Y-m-d') ?>" aria-label="Later">›</a>
  </nav>
<?php if ($cant): ?>
  <section class="c-card c-form c-cant-card">
    <h2>Can't do <?= h(strtolower(ATRIUM_DUTIES[$cant['duty']])) ?>, <?= h(nice_date($cant['date'])) ?>?</h2>
    <p class="c-small">We'll take you off and ask everyone else to cover. You'll hear who does.</p>
    <form method="post" class="c-form"><?= csrf_field() ?>
      <input type="hidden" name="action" value="drop"><input type="hidden" name="date" value="<?= h($cant['date']) ?>"><input type="hidden" name="duty" value="<?= h($cant['duty']) ?>">
      <label>Anything to add? <input name="reason" maxlength="300" placeholder="e.g. Away that weekend (optional)"></label>
      <button class="a-btn c-big">Ask for cover</button>
      <a class="a-btn secondary c-big" href="<?= h($back) ?>#d-<?= h($cant['date']) ?>">Keep it</a>
    </form>
  </section>
<?php endif; ?>
<?php if ($canEdit && $fromDate->modify('+13 days')->format('Y-m-d') >= $today): ?>
  <form method="post" class="c-fill" onsubmit="return confirm('Fill every gap from today on with whoever did that duty the week before? Nothing already on the rota changes.')"><?= csrf_field() ?>
    <input type="hidden" name="action" value="fill">
    <button class="a-btn secondary c-big">Fill gaps from the week before</button>
  </form>
<?php endif; ?>
<?php if (!$days): ?>
  <section class="c-card"><p>No open days in these two weeks.<?= is_admin($user) ? ' Choose open days in <a href="settings.php">Settings</a>.' : '' ?></p></section>
<?php endif; ?>
<?php foreach ($days as $date => $slots):
    $d = new DateTimeImmutable($date, atrium_tz());
    $past = $date < $today;
    ?>
  <section class="c-card c-day<?= $date === $today ? ' is-today' : '' ?><?= $past ? ' is-past' : '' ?>" id="d-<?= h($date) ?>">
    <div class="c-day-head">
      <span class="c-date-tile"><b><?= h($d->format('j')) ?></b><?= h($d->format('D')) ?></span>
      <h2><?= h($date === $today ? 'Today' : $d->format('l')) ?> <span class="c-small"><?= h($d->format('j F')) ?></span></h2>
    </div>
<?php foreach (ATRIUM_DUTIES as $duty => $label):
        $slot = $slots[$duty];
        $mine = $slot && (int) $slot['user_id'] === $uid;
        $gap = !$slot || $slot['user_id'] === null;
        $swap = $gap && !$past ? swap_open_for($date, $duty) : null;
        ?>
    <div class="c-duty">
      <div class="c-panel<?= $mine ? ' is-mine' : '' ?><?= $gap ? ' is-gap' : '' ?><?= $swap ? ' is-cover' : '' ?>">
        <span class="c-panel-name"><span><?= h($label) ?> <span class="c-time"><?= h(duty_time($slot, $duty)) ?></span>
          <span class="c-sub"><?= $swap ? 'Needs cover · ' . h(first_name((string) $swap['from_name'])) . ' can\'t make it' : ($gap ? 'Nobody yet' : ($mine ? 'You' : h($slot['user_name']))) ?><?= $slot && $slot['note'] !== '' ? ' · ' . h($slot['note']) : '' ?></span></span></span>
<?php if (!$past && $gap): ?>
        <form method="post" class="c-panel-form"><?= csrf_field() ?>
          <input type="hidden" name="action" value="claim"><input type="hidden" name="date" value="<?= h($date) ?>"><input type="hidden" name="duty" value="<?= $duty ?>">
          <button class="c-panel-btn">Sign up</button></form>
<?php elseif (!$past && $mine): ?>
        <a class="c-panel-btn c-btn-quiet" href="rota.php?from=<?= h($from) ?>&amp;cant=<?= h($date) ?>:<?= $duty ?>">Can't do it</a>
<?php elseif (!$gap && $slot['user_phone'] !== '' && !$mine): ?>
        <a class="c-panel-btn c-btn-quiet" href="tel:<?= h(preg_replace('/\s+/', '', $slot['user_phone'])) ?>">Call</a>
<?php endif; ?>
      </div>
<?php if ($canEdit): ?>
      <details class="c-edit">
        <summary>Change<?php if (checklist_date_allowed($date, $user)): ?> <a class="c-edit-link" href="check.php?duty=<?= $duty ?>&amp;date=<?= h($date) ?>">Checklist ›</a><?php endif; ?></summary>
        <form method="post" class="c-form"><?= csrf_field() ?>
          <input type="hidden" name="action" value="assign"><input type="hidden" name="date" value="<?= h($date) ?>"><input type="hidden" name="duty" value="<?= $duty ?>">
          <label>Who
            <select name="user">
              <option value="">Nobody (leave as a gap)</option>
<?php foreach ($people as $p): ?>
              <option value="<?= (int) $p['id'] ?>"<?= $slot && (int) $slot['user_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= h($p['name']) ?></option>
<?php endforeach; ?>
            </select></label>
          <div class="c-row">
            <label>Time <input type="time" name="time" value="<?= h($slot['time'] ?? '') ?>" placeholder="<?= h(setting($duty . '_time')) ?>"></label>
            <label>Note <input type="text" name="note" maxlength="200" value="<?= h($slot['note'] ?? '') ?>" placeholder="e.g. Party in main hall"></label>
          </div>
          <p class="c-small">Leave the time blank to use the usual <?= h(setting($duty . '_time')) ?>.</p>
          <button class="a-btn">Save</button>
        </form>
      </details>
<?php endif; ?>
    </div>
<?php endforeach; ?>
  </section>
<?php endforeach; ?>
<?php
render_page('Rota', ob_get_clean(), ['tab' => 'rota']);
