<?php
require __DIR__ . '/helpers.php';
$tmp = sys_get_temp_dir() . '/atrium-test-' . bin2hex(random_bytes(4));
mkdir($tmp);
$GLOBALS['atrium_test_config']['storage_dir'] = $tmp;
fresh_db('2026-12-20 09:10:00'); // Sunday
$GLOBALS['atrium_test_mail'] = fn() => true;
$GLOBALS['atrium_test_push'] = fn() => 201;
function titles(array $u): array { return array_column(db_all('SELECT title FROM notifications WHERE user_id = ? ORDER BY id', [$u['id']]), 'title'); }

$ann = person('Ann Smith');
$ben = person('Ben Jones');
$cal = person('Cal', 'coordinator');
$items = checklist_items('unlock');

function finish_with_issue(array $who, string $date, array $items, int $flag, string $note): array {
    $run = run_start($date, 'unlock', (int) $who['id']);
    foreach ($items as $i => $item) {
        run_tick((int) $run['id'], (int) $item['id'], $i === $flag ? 'issue' : 'done', $note, (int) $who['id']);
    }
    $run = run_finish((int) $run['id'], 'done', '', 'next', (int) $who['id']);
    return [$run, issues_from_run($run)];
}

// --- Checklist issues become problems
[$run, $made] = finish_with_issue($ann, '2026-12-20', $items, 1, 'Lock very stiff');
check(count($made) === 1, 'one problem made');
$issue = issue_get($made[0]);
check($issue['title'] === $items[1]['label'] && $issue['status'] === 'open' && (int) $issue['item_id'] === (int) $items[1]['id'], 'problem from the item');
check(issue_updates($made[0])[0]['text'] === 'Lock very stiff', 'note becomes the first update');
check(in_array('Problem: ' . $items[1]['label'], titles($cal), true) && !in_array('Problem: ' . $items[1]['label'], titles($ann), true), 'co-ordinators told, not the reporter');
check(str_contains((string) check_view('2026-12-21', 'unlock')['items'][1]['reported'], 'Already reported'), 'next checklist shows it\'s already reported');

// Same item flagged again: added to the open problem, not a new one
$GLOBALS['atrium_test_now'] = '2026-12-21 09:10:00';
[, $again] = finish_with_issue($ben, '2026-12-21', $items, 1, 'Still stiff');
check($again === [] && issues_open_count() === 1, 'no duplicate');
check(last_of(issue_updates($made[0]))['kind'] === 'seen_again', 'seen again recorded');

// "I can't" makes a problem, without a second message to co-ordinators
$before = count(titles($cal));
$GLOBALS['atrium_test_now'] = '2026-12-21 22:10:00';
$l = run_start('2026-12-21', 'lockup', (int) $ben['id']);
$l = run_finish((int) $l['id'], 'cant', 'Alarm panel dead', 'coordinators', (int) $ben['id']);
$made2 = issues_from_run($l);
check(issue_get($made2[0])['title'] === 'Couldn\'t lock up (Mon 21 Dec)', 'can\'t becomes a problem, titled with a fixed date');
check(count(titles($cal)) === $before, 'no extra message for it');

// Taking, asking someone else, sorting, reopening
$id = $made[0];
check(!issue_can_manage(issue_get($id), $ben), 'keyholders can\'t sort others\' problems');
issue_take($id, (int) $ben['id']);
check(issue_can_manage(issue_get($id), $ben), 'unless they\'re dealing with it');
issue_assign($id, (int) $ann['id'], (int) $cal['id']);
check((int) issue_get($id)['owner_id'] === (int) $ann['id'] && last_of(titles($ann)) === 'Can you deal with this?', 'asked Ann');
throws(fn() => issue_resolve($id, (int) $ann['id'], '  '), 'sorting without saying what was done');
issue_resolve($id, (int) $ann['id'], 'Oiled the lock');
check(issue_get($id)['status'] === 'resolved' && issues_open_count() === 1, 'sorted');
check(last_of(titles($ann)) !== 'Sorted: ' . $items[1]['label'], 'the person who sorted it isn\'t told');
throws(fn() => issue_resolve($id, (int) $ann['id'], 'again'), 'sorting twice');
issue_reopen($id, (int) $cal['id'], 'Stuck again');
check(issue_get($id)['status'] === 'open', 'reopened');
check(count(issues_list('open')) === 2 && count(issues_list('resolved')) === 0, 'lists');

// Manual report
$m = issue_create('Leak under the sink', 'Kitchen', (int) $ben['id']);
check(issues_open_count() === 3, 'reported by hand');
throws(fn() => issue_create('', 'x', (int) $ben['id']), 'a problem with no title');

// --- Photos: shrunk, re-saved as JPEG
$src = $tmp . '/big.png';
$img = imagecreatetruecolor(3200, 1800);
imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
imagepng($img, $src);
$name = photo_save_path($src);
check(photo_name_valid($name), 'saved with a random name');
[$w, $h, $type] = getimagesize(photo_dir() . '/' . $name);
check($w === 1600 && $h === 900 && $type === IMAGETYPE_JPEG, 'shrunk to 1600px JPEG');
file_put_contents($tmp . '/fake.jpg', '<?php echo 1;');
throws(fn() => photo_save_path($tmp . '/fake.jpg'), 'a file that isn\'t a picture');
check(!photo_name_valid('../config.php') && !photo_name_valid('abc.jpg'), 'only our own photo names');

// --- Swaps
$GLOBALS['atrium_test_now'] = '2026-12-22 12:00:00';
rota_assign('2026-12-27', 'unlock', (int) $ann['id'], '09:30');
check(swap_request('2026-12-27', 'unlock', (int) $ben['id']) === null, 'can\'t give away someone else\'s duty');
$sid = swap_request('2026-12-27', 'unlock', (int) $ann['id'], 'Away that weekend');
check($sid !== null && rota_slot('2026-12-27', 'unlock')['user_id'] === null, 'duty given back');
check(last_of(titles($ben)) === 'Can you unlock on Sun 27 Dec?' && last_of(titles($cal)) === 'Can you unlock on Sun 27 Dec?', 'everyone else asked');
check(!in_array('Can you unlock on Sun 27 Dec?', titles($ann), true), 'not Ann');
$open = swaps_open();
check(count($open) === 1 && $open[0]['from_name'] === 'Ann Smith' && $open[0]['reason'] === 'Away that weekend', 'shows as needing cover');
check(rota_claim('2026-12-27', 'unlock', (int) $ben['id']), 'Ben takes it');
check(last_of(titles($ann)) === 'Covered: Unlock on Sun 27 Dec', 'Ann told Ben is covering');
check(swaps_open() === [] && swap_open_for('2026-12-27', 'unlock') === null, 'request closed');
check(rota_slot('2026-12-27', 'unlock')['time'] === '09:30', 'the time stays');

// A co-ordinator filling the gap also counts
rota_assign('2026-12-28', 'lockup', (int) $ben['id'], null);
swap_request('2026-12-28', 'lockup', (int) $ben['id']);
rota_assign('2026-12-28', 'lockup', (int) $cal['id'], null);
check(swaps_open() === [] && last_of(titles($ben)) === 'Covered: Lock-up on Mon 28 Dec', 'co-ordinator cover closes it');

// Far ahead: just a gap, nobody is messaged
rota_assign('2027-02-07', 'unlock', (int) $ann['id'], null);
$n = db_one('SELECT COUNT(*) AS n FROM notifications')['n'];
swap_request('2027-02-07', 'unlock', (int) $ann['id']);
check(db_one('SELECT COUNT(*) AS n FROM notifications')['n'] == $n, 'no messages for far-off duties');

array_map('unlink', glob($tmp . '/uploads/test/*') ?: []);
