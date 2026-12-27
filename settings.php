<?php
// Admin: name, open days and usual times.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

require_user('admin');
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    try {
        $name = trim(post('org_name'));
        if ($name === '' || mb_strlen($name) > 60) {
            throw new InvalidArgumentException('Please give a name (up to 60 letters).');
        }
        $days = array_values(array_intersect(array_map('intval', (array) ($_POST['open_days'] ?? [])), array_keys($dayNames)));
        sort($days);
        setting_set('org_name', $name);
        setting_set('open_days', implode(',', $days));
        setting_set('unlock_time', time_clean(post('unlock_time')) ?? ATRIUM_SETTING_DEFAULTS['unlock_time']);
        setting_set('lockup_time', time_clean(post('lockup_time')) ?? ATRIUM_SETTING_DEFAULTS['lockup_time']);
        $nudge = max(5, min(180, (int) post('nudge_minutes')));
        $escalate = max($nudge, min(240, (int) post('escalate_minutes')));
        setting_set('reminders_on', post('reminders_on') === '1' ? '1' : '0');
        setting_set('reminder_time', time_clean(post('reminder_time')) ?? ATRIUM_SETTING_DEFAULTS['reminder_time']);
        setting_set('alerts_on', post('alerts_on') === '1' ? '1' : '0');
        setting_set('nudge_minutes', (string) $nudge);
        setting_set('escalate_minutes', (string) $escalate);
        flash('Settings saved.');
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('settings.php');
}

$open = open_days();
ob_start();
?>
  <section class="c-card">
    <form method="post" class="c-form"><?= csrf_field() ?>
      <label>Name of your building or organisation <input name="org_name" maxlength="60" required value="<?= h(setting('org_name')) ?>"></label>
      <fieldset class="c-days"><legend>Days the building opens</legend>
<?php foreach ($dayNames as $n => $label): ?>
        <label class="c-day-pick"><input type="checkbox" name="open_days[]" value="<?= $n ?>"<?= in_array($n, $open, true) ? ' checked' : '' ?>><span><?= $label ?></span></label>
<?php endforeach; ?>
      </fieldset>
      <div class="c-row">
        <label>Usual unlock time <input type="time" name="unlock_time" value="<?= h(setting('unlock_time')) ?>"></label>
        <label>Usual lock-up time <input type="time" name="lockup_time" value="<?= h(setting('lockup_time')) ?>"></label>
      </div>
      <h2 class="c-form-head">Reminders</h2>
      <label class="c-check"><input type="checkbox" name="reminders_on" value="1"<?= setting('reminders_on') === '1' ? ' checked' : '' ?>> Remind people the evening before their duty</label>
      <label>Send reminders at <input type="time" name="reminder_time" value="<?= h(setting('reminder_time')) ?>"></label>
      <h2 class="c-form-head">Missed duties</h2>
      <label class="c-check"><input type="checkbox" name="alerts_on" value="1"<?= setting('alerts_on') === '1' ? ' checked' : '' ?>> Chase duties that aren't ticked off, and warn co-ordinators about gaps</label>
      <div class="c-row">
        <label>Ask the keyholder after <span class="c-unit"><input type="number" name="nudge_minutes" min="5" max="180" value="<?= h(setting('nudge_minutes')) ?>"> min</span></label>
        <label>Tell co-ordinators after <span class="c-unit"><input type="number" name="escalate_minutes" min="5" max="240" value="<?= h(setting('escalate_minutes')) ?>"> min</span></label>
      </div>
      <p class="c-small">Counted from the time the duty was due. Co-ordinators also hear straight away when someone taps "I can't".</p>
      <button class="a-btn c-big">Save</button>
    </form>
  </section>
  <section class="c-card">
    <h2>Background checks</h2>
    <p class="c-small">Last ran: <?= h(setting('last_watch_at') !== '' ? nice_date(substr(setting('last_watch_at'), 0, 10)) . ' at ' . substr(setting('last_watch_at'), 11, 5) : 'not yet') ?>.
      Reminders and alerts are checked every few minutes while people use Atrium. For reliable alerts at quiet times, ask whoever hosts Atrium to run <code>cron.php</code> every 5 minutes.</p>
  </section>
<?php
render_page('Settings', ob_get_clean(), ['tab' => 'more']);
