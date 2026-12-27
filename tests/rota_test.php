<?php
require __DIR__ . '/helpers.php';
fresh_db('2026-12-19 08:00:00'); // a Saturday

$a = person('Ann');
$b = person('Ben');
$c = person('Cal', 'coordinator');

// First to sign up wins
check(rota_claim('2026-12-20', 'unlock', (int) $a['id']), 'Ann takes the gap');
check(!rota_claim('2026-12-20', 'unlock', (int) $b['id']), 'Ben is too late');
check(rota_slot('2026-12-20', 'unlock')['user_name'] === 'Ann', 'Ann is on it');
check(!rota_claim('2026-12-18', 'lockup', (int) $b['id']), 'no signing up for the past');

// Giving a duty back
check(!rota_drop('2026-12-20', 'unlock', (int) $b['id']), 'Ben can\'t drop Ann\'s duty');
check(rota_drop('2026-12-20', 'unlock', (int) $a['id']), 'Ann drops it');
check(rota_claim('2026-12-20', 'unlock', (int) $b['id']), 'and Ben can take it');

// Co-ordinators assign with a time and note
rota_assign('2026-12-19', 'lockup', (int) $a['id'], time_clean('22.30'), 'Party in main hall');
$s = rota_slot('2026-12-19', 'lockup');
check($s['time'] === '22:30' && $s['note'] === 'Party in main hall', 'time and note saved');
check(duty_time(rota_slot('2026-12-20', 'unlock'), 'unlock') === '09:00', 'blank time uses the default');
throws(fn() => time_clean('25:00'), 'a bad time');

// Open days: only Saturdays and Sundays, plus any day with something on it
setting_set('open_days', '0,6');
rota_assign('2026-12-23', 'unlock', null, '18:00', 'Carols');
$days = array_keys(rota_range('2026-12-21', 14));
check($days === ['2026-12-23', '2026-12-26', '2026-12-27', '2027-01-02', '2027-01-03'], 'open days plus booked days: ' . implode(',', $days));

// Next duty after this one
rota_assign('2026-12-19', 'unlock', (int) $b['id'], null);
check((int) slot_after('2026-12-19', 'unlock')['user_id'] === (int) $a['id'], 'after unlock comes the same day\'s lock-up');
check((int) slot_after('2026-12-19', 'lockup')['user_id'] === (int) $b['id'], 'after lock-up comes the next assigned duty');
check(slot_after('2026-12-20', 'unlock') === null, 'nothing assigned within two weeks');

// Upcoming duties
$up = user_upcoming((int) $a['id']);
check(count($up) === 1 && $up[0]['date'] === '2026-12-19', 'Ann\'s next duties');

// Weeks start on Monday, including when today is Sunday
check(rota_week_start('2026-12-27') === '2026-12-21', 'Sunday belongs to the week before');
check(rota_week_start('2026-12-28') === '2026-12-28', 'Monday starts a week');
check(rota_week_start('2026-12-31') === '2026-12-28', 'midweek');
