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
      <button class="a-btn c-big">Save</button>
    </form>
  </section>
<?php
render_page('Settings', ob_get_clean(), ['tab' => 'more']);
