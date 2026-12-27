<?php
require __DIR__ . '/helpers.php';
fresh_db('2026-12-19 17:00:00'); // Saturday

$mails = [];
$pushes = [];
$pushStatus = 201;
$GLOBALS['atrium_test_mail'] = function ($to, $subject, $body) use (&$mails) { $mails[] = compact('to', 'subject', 'body'); return true; };
$GLOBALS['atrium_test_push'] = function ($endpoint, $headers) use (&$pushes, &$pushStatus) { $pushes[] = compact('endpoint', 'headers'); return $pushStatus; };

function at(string $t): array { $GLOBALS['atrium_test_now'] = $t; return duty_checks_run(); }
function titles(array $user): array { return array_column(db_all('SELECT title FROM notifications WHERE user_id = ? ORDER BY id', [$user['id']]), 'title'); }
function last_title(array $user): ?string { $t = titles($user); return $t ? $t[count($t) - 1] : null; }
function sub(array $user, string $id): void { push_subscribe((int) $user['id'], 'https://fcm.googleapis.com/fcm/send/' . $id, str_repeat('B', 87), str_repeat('a', 22)); }

[$annId] = user_create(['name' => 'Ann Smith', 'role' => 'keyholder', 'email' => 'ann@example.org', 'phone' => '07700 900111']);
$ann = user_get($annId);
$ben = person('Ben Jones');
$cal = person('Cal', 'coordinator');
[$deeId] = user_create(['name' => 'Dee', 'role' => 'admin', 'email' => 'dee@example.org']);
$dee = user_get($deeId);
sub($ann, 'ann-phone');
sub($cal, 'cal-phone');

setting_set('open_days', '0'); // Sundays only, for now
rota_assign('2026-12-20', 'unlock', (int) $ann['id'], '09:00');   // Sunday unlock: Ann. Sunday lock-up: nobody.

// --- The evening before
check(at('2026-12-19 17:59:00') === [], 'nothing before reminder time');
$log = at('2026-12-19 18:00:00');
check(titles($ann) === ['You\'re unlocking tomorrow'], 'Ann reminded');
check(titles($cal) === ['Nobody is locking up tomorrow'] && titles($dee) === ['Nobody is locking up tomorrow'], 'co-ordinators and admins warned about the gap');
check(titles($ben) === [], 'Ben not bothered');
check(count($pushes) === 2, 'pushed to the two phones');
check(count($mails) === 2 && $mails[0]['to'] === 'ann@example.org', 'emailed people with addresses');
check(str_contains($mails[0]['body'], 'https://atrium.test/index.php'), 'email has a link');
check(at('2026-12-19 18:05:00') === [], 'running again sends nothing new');

// Push request is signed properly
$auth = array_values(array_filter($pushes[0]['headers'], fn($h) => str_starts_with($h, 'Authorization:')))[0];
preg_match('/t=([^,]+), k=(\S+)/', $auth, $m);
[$h64, $c64, $s64] = explode('.', $m[1]);
$claims = json_decode(b64url_decode($c64), true);
check($claims['aud'] === 'https://fcm.googleapis.com' && $claims['exp'] > time(), 'JWT audience and expiry');
$sig = b64url_decode($s64);
check(strlen($sig) === 64, 'raw ES256 signature');
$der = function (string $i) { $i = ltrim($i, "\0"); if (ord($i[0]) > 127) { $i = "\0" . $i; } return "\x02" . chr(strlen($i)) . $i; };
$seq = $der(substr($sig, 0, 32)) . $der(substr($sig, 32));
$pub = openssl_pkey_get_public(openssl_pkey_get_details(openssl_pkey_get_private(setting('vapid_private')))['key']);
check(openssl_verify($h64 . '.' . $c64, "\x30" . chr(strlen($seq)) . $seq, $pub, OPENSSL_ALGO_SHA256) === 1, 'signature verifies');
check(strlen(b64url_decode($m[2])) === 65, 'public key sent');

// The phone fetches its messages in order
$n = notification_next_for_push((int) $ann['id']);
check($n['title'] === 'You\'re unlocking tomorrow' && notification_next_for_push((int) $ann['id']) === null, 'service worker gets each message once');

// --- Missed unlock on Sunday
check(at('2026-12-20 09:10:00') === [], 'not yet');
at('2026-12-20 09:15:00');
check(last_title($ann) === 'Have you unlocked yet?', 'Ann nudged at 15 minutes');
check(count(titles($cal)) === 1, 'co-ordinators not yet');
$GLOBALS['atrium_test_now'] = '2026-12-20 09:20:00';
$run = run_start('2026-12-20', 'unlock', (int) $ann['id']);
at('2026-12-20 09:30:00');
$alert = db_one("SELECT * FROM notifications WHERE user_id = ? AND key = 'missed:2026-12-20:unlock'", [$cal['id']]);
check($alert && str_contains($alert['body'], 'started the checklist at 09:20'), 'co-ordinators told it was started but not finished');
check(db_one("SELECT 1 AS x FROM notifications WHERE user_id = ? AND key LIKE 'missed:%'", [$ann['id']]) === null, 'the keyholder isn\'t sent the escalation');
check(count(alerts_for_user((int) $cal['id'])) === 2, 'alert shows on the co-ordinator\'s home');

// Ann finishes: co-ordinators hear it's sorted and the alert clears
$GLOBALS['atrium_test_now'] = '2026-12-20 09:40:00';
foreach (checklist_items('unlock') as $item) { run_tick((int) $run['id'], (int) $item['id'], 'done', '', (int) $ann['id']); }
notify_run_finished(run_finish((int) $run['id'], 'done', '', 'next', (int) $ann['id']));
check(last_title($cal) === 'Unlocked after all', 'follow-up sent');
check(count(alerts_for_user((int) $cal['id'])) === 1, 'the missed alert left the home screen (the gap warning stays)');

// --- Sunday lock-up: nobody on the rota (default 21:00)
at('2026-12-20 21:30:00');
$a = db_one("SELECT * FROM notifications WHERE user_id = ? AND key = 'missed:2026-12-20:lockup'", [$cal['id']]);
check($a && str_contains($a['body'], 'Nobody was on the rota'), 'unstaffed lock-up flagged');

// Alerts aren't raised about duties long gone (e.g. after the server was down)
setting_set('open_days', '0,1,2,3,4,5,6');
rota_assign('2026-12-21', 'unlock', (int) $ben['id'], '07:00');
at('2026-12-21 20:00:00');
check(db_one("SELECT 1 AS x FROM notifications WHERE key = 'missed:2026-12-21:unlock'") === null, 'no alert 13 hours late');

// A late lock-up is still checked after midnight
rota_assign('2026-12-21', 'lockup', (int) $ben['id'], '23:45');
at('2026-12-22 00:20:00');
check(db_one("SELECT 1 AS x FROM notifications WHERE key = 'missed:2026-12-21:lockup' AND user_id = ?", [$cal['id']]) !== null, 'last night\'s lock-up chased after midnight');

// --- "I can't" goes to co-ordinators straight away, plus whoever the note is for; never back to the writer
rota_assign('2026-12-22', 'unlock', (int) $ann['id'], null);
rota_assign('2026-12-22', 'lockup', (int) $ben['id'], null);
$GLOBALS['atrium_test_now'] = '2026-12-22 08:55:00';
$r = run_start('2026-12-22', 'unlock', (int) $ann['id']);
notify_run_finished(run_finish((int) $r['id'], 'cant', 'Key snapped in the lock', 'next', (int) $ann['id']));
check(last_title($cal) === 'Ann Smith couldn\'t unlock' && last_title($ben) === 'Ann Smith couldn\'t unlock', 'co-ordinators and next keyholder alerted');
check(!in_array('Ann Smith couldn\'t unlock', titles($ann), true), 'not the writer');
check(db_one('SELECT kind FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$ben['id']])['kind'] === 'alert', 'as an alert');

// A normal note to the next keyholder is a note, not an alert
$GLOBALS['atrium_test_now'] = '2026-12-22 22:00:00';
rota_assign('2026-12-23', 'unlock', (int) $ann['id'], null);
$l = run_start('2026-12-22', 'lockup', (int) $ben['id']);
foreach (checklist_items('lockup') as $item) { run_tick((int) $l['id'], (int) $item['id'], 'done', '', (int) $ben['id']); }
notify_run_finished(run_finish((int) $l['id'], 'done', 'Heating left on low', 'next', (int) $ben['id']));
check(last_title($ann) === 'Note from Ben (lock-up)', 'next keyholder gets the note');
check(!in_array('Note from Ben (lock-up)', titles($cal), true), 'co-ordinators don\'t');

// Email can be switched off; a dead phone subscription is removed
db_run('UPDATE users SET notify_email = 0 WHERE id = ?', [$ann['id']]);
$mails = [];
$pushStatus = 410;
notify((int) $ann['id'], 'x1', 'alert', 'Test');
check($mails === [], 'no email when switched off');
check(db_one('SELECT COUNT(*) AS n FROM push_subs WHERE user_id = ?', [$ann['id']])['n'] == 0, 'gone subscription removed');
throws(fn() => push_subscribe((int) $ann['id'], 'http://evil.example/x', 'a', 'b'), 'a bad subscription');

// Switches
$before = db_one('SELECT COUNT(*) AS n FROM notifications')['n'];
setting_set('alerts_on', '0');
setting_set('reminders_on', '0');
rota_assign('2026-12-24', 'unlock', null, null);
at('2026-12-23 19:00:00');
at('2026-12-24 12:00:00');
check(db_one('SELECT COUNT(*) AS n FROM notifications')['n'] == $before, 'nothing sent when switched off');
