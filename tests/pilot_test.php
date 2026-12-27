<?php
require __DIR__ . '/helpers.php';
fresh_db('2026-12-23 10:00:00'); // Wednesday

$a = person('Ann');
$b = person('Ben');
$c = person('Cal', 'coordinator');
$gone = person('Gil');

// Last week: Ann unlocks Sat and Sun, Ben locks up Sat, Gil locks up Sun (but Gil then leaves)
rota_assign('2026-12-19', 'unlock', (int) $a['id'], '08:30', 'Party');
rota_assign('2026-12-19', 'lockup', (int) $b['id'], null);
rota_assign('2026-12-20', 'unlock', (int) $a['id'], null);
rota_assign('2026-12-20', 'lockup', (int) $gone['id'], null);
user_update((int) $gone['id'], ['name' => 'Gil', 'role' => 'keyholder', 'active' => 0], (int) $c['id']);
// This week Ben has already taken Saturday's unlock, and Sunday's lock-up has a note but no one
rota_assign('2026-12-26', 'unlock', (int) $b['id'], null);
rota_assign('2026-12-27', 'lockup', null, null, 'Carol service');
// A past gap this week stays a gap
rota_assign('2026-12-15', 'unlock', (int) $a['id'], null);

$n = rota_fill_from_week_before('2026-12-21', 14);
check((int) rota_slot('2026-12-26', 'unlock')['user_id'] === (int) $b['id'], 'already assigned duties are left alone');
check((int) rota_slot('2026-12-26', 'lockup')['user_id'] === (int) $b['id'], 'Saturday lock-up copied');
check((int) rota_slot('2026-12-27', 'unlock')['user_id'] === (int) $a['id'], 'Sunday unlock copied');
check(rota_slot('2026-12-27', 'lockup')['user_id'] === null, 'people who have left are not copied');
check(rota_slot('2026-12-22', 'unlock') === null, 'past days are not filled');
// The second week repeats the first
check((int) rota_slot('2027-01-02', 'lockup')['user_id'] === (int) $b['id'] && (int) rota_slot('2027-01-02', 'unlock')['user_id'] === (int) $b['id'], 'second week repeats the first');
check($n === 5, 'five gaps filled, got ' . $n);
check(rota_fill_from_week_before('2026-12-21', 14) === 0, 'running again fills nothing');
check(rota_slot('2026-12-26', 'lockup')['time'] === null, 'times copied as they were');

// Who can open which day's checklist
check(checklist_date_allowed('2026-12-23', $a), 'keyholders: today');
check(!checklist_date_allowed('2026-12-22', $a), 'keyholders: not yesterday');
check(checklist_date_allowed('2026-12-22', $c) && checklist_date_allowed('2026-12-09', $c), 'co-ordinators: last two weeks');
check(!checklist_date_allowed('2026-12-08', $c) && !checklist_date_allowed('2026-12-24', $c), 'co-ordinators: not older, not future');
$GLOBALS['atrium_test_now'] = '2026-12-24 00:20:00';
check(checklist_date_allowed('2026-12-23', $a), 'a lock-up sent just after midnight still counts');
$GLOBALS['atrium_test_now'] = '2026-12-24 07:00:00';
check(!checklist_date_allowed('2026-12-23', $a), 'but not the next morning');

// Co-ordinators can record a missed checklist for an earlier day, and reopen to correct it
$run = run_start('2026-12-22', 'lockup', (int) $c['id']);
check($run['date'] === '2026-12-22', 'run recorded for the earlier day');
run_finish((int) $run['id'], 'cant', 'Recorded afterwards: alarm fault', 'all', (int) $c['id']);
note_dismiss((int) $run['id'], (int) $a['id']);
run_reopen((int) $run['id']);
$r = run_get((int) $run['id']);
check($r['completed_at'] === null && $r['outcome'] === null && $r['note'] === 'Recorded afterwards: alarm fault', 'reopened, note kept');
check(count(notes_for_user($a)) === 0, 'a reopened note isn\'t shown');
run_finish((int) $run['id'], 'cant', 'Alarm fault, engineer booked', 'all', (int) $c['id']);
check(count(notes_for_user($a)) === 1, 'the corrected note shows again, even to people who had dismissed it');
check(check_view('2026-12-22', 'lockup', $c)['canReopen'] && !check_view('2026-12-22', 'lockup', $a)['canReopen'], 'only co-ordinators can reopen');
