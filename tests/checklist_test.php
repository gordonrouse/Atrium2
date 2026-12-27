<?php
require __DIR__ . '/helpers.php';
fresh_db('2026-12-19 08:40:00');

$a = person('Ann');
$b = person('Ben');
$c = person('Cal', 'coordinator');
$d = person('Dee');
$today = '2026-12-19';
rota_assign($today, 'unlock', (int) $a['id'], '09:00');
rota_assign($today, 'lockup', (int) $b['id'], null);

// Starter items are seeded
$items = checklist_items('unlock');
check(count($items) === 6 && count(checklist_items('lockup')) === 5, 'starter checklists');

// Starting twice gives the same run
$run = run_start($today, 'unlock', (int) $a['id']);
check(run_start($today, 'unlock', (int) $b['id'])['id'] === $run['id'], 'one open run per duty');
check((int) $run['rota_id'] === (int) rota_slot($today, 'unlock')['id'], 'run is linked to the rota');

// Ticks
$rid = (int) $run['id'];
run_tick($rid, (int) $items[0]['id'], 'done', 'ignored', (int) $a['id']);
run_tick($rid, (int) $items[1]['id'], 'issue', 'Key sticks', (int) $a['id']);
$t = run_ticks($rid);
check($t[(int) $items[0]['id']]['issue_note'] === '' && $t[(int) $items[1]['id']]['issue_note'] === 'Key sticks', 'issue notes only on issues');
run_tick($rid, (int) $items[0]['id'], 'todo', '', (int) $a['id']);
check(!isset(run_ticks($rid)[(int) $items[0]['id']]), 'a third tap clears');
throws(fn() => run_tick($rid, (int) checklist_items('lockup')[0]['id'], 'done', '', 1), 'a lock-up item on an unlock run');

// Can't finish until every item is ticked
throws(fn() => run_finish($rid, 'done', '', 'next', (int) $a['id']), 'finishing with items left');
foreach ($items as $i => $item) {
    if ($i !== 1) {
        run_tick($rid, (int) $item['id'], 'done', '', (int) $a['id']);
    }
}
throws(fn() => run_finish($rid, 'done', 'hello', 'nobody', (int) $a['id']), 'a note with no audience');
$done = run_finish($rid, 'done', 'Boiler noisy', 'next', (int) $a['id']);
check($done['outcome'] === 'done' && $done['completed_at'] === '2026-12-19 08:40:00', 'finished');
throws(fn() => run_tick($rid, (int) $items[0]['id'], 'done', '', 1), 'ticking a finished run');

$v = check_view($today, 'unlock');
check($v['run']['finished'] && $v['run']['finishedBy'] === 'Ann' && $v['nextName'] === 'Ben', 'view shows who finished and who is next');

// The note goes to Ben (next keyholder) only, never back to Ann
check(count(notes_for_user($b)) === 1, 'next keyholder sees the note');
check(count(notes_for_user($a)) === 0, 'the writer doesn\'t');
check(count(notes_for_user($c)) === 0, 'co-ordinators don\'t, when someone is next');
check(count(notes_for_user($d)) === 0, 'others don\'t');
note_dismiss($rid, (int) $b['id']);
check(count(notes_for_user($b)) === 0, 'dismissed notes go away');

// Couldn't lock up: needs a note; with nobody next, "next" falls back to co-ordinators
$GLOBALS['atrium_test_now'] = '2026-12-19 22:10:00';
$lock = run_start($today, 'lockup', (int) $b['id']);
throws(fn() => run_finish((int) $lock['id'], 'cant', '', 'next', (int) $b['id']), 'can\'t without saying why');
run_finish((int) $lock['id'], 'cant', 'Alarm won\'t set', 'next', (int) $b['id']);
check(count(notes_for_user($c)) === 1 && count(notes_for_user($d)) === 0, 'no next keyholder: co-ordinators see it');

// "Next" is worked out when read: if someone takes the next duty later, it moves to them
rota_assign('2026-12-20', 'unlock', (int) $d['id'], null);
check(count(notes_for_user($d)) === 1 && count(notes_for_user($c)) === 0, 'the note follows the rota');

// Everyone
$GLOBALS['atrium_test_now'] = '2026-12-20 09:05:00';
$u2 = run_start('2026-12-20', 'unlock', (int) $d['id']);
foreach ($items as $item) {
    run_tick((int) $u2['id'], (int) $item['id'], 'done', '', (int) $d['id']);
}
run_finish((int) $u2['id'], 'done', 'Hall booked all day', 'all', (int) $d['id']);
check(count(notes_for_user($a)) === 1 && count(notes_for_user($d)) === 1, 'everyone sees it except the writer');

// Notes fade after two weeks
$GLOBALS['atrium_test_now'] = '2027-01-10 09:00:00';
check(count(notes_for_user($a)) === 0, 'old notes go');

// History has issues attached
$GLOBALS['atrium_test_now'] = '2026-12-20 10:00:00';
$h = history(30);
check(count($h) === 3, 'three runs in history');
$unlock = array_values(array_filter($h, fn($r) => (int) $r['id'] === $rid))[0];
check(count($unlock['issues']) === 1 && $unlock['issues'][0]['label_snapshot'] === $items[1]['label'], 'issue in history');

// Editing checklists
$new = item_add('unlock', 'Put out the welcome sign');
item_move($new, -1);
$labels = array_column(checklist_items('unlock'), 'label');
check($labels[5] === 'Put out the welcome sign', 'moved up one');
item_set_active($new, false);
check(count(checklist_items('unlock')) === 6 && count(checklist_items('unlock', false)) === 7, 'removed items are kept');
