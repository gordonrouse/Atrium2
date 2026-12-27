<?php
require __DIR__ . '/helpers.php';
fresh_db();

[$id, $token] = user_create(['name' => '  Gordon   Rouse ', 'role' => 'admin', 'phone' => '07700 900123']);
$u = user_get($id);
check($u['name'] === 'Gordon Rouse', 'names are tidied');
check($u['token_hash'] === token_hash($token) && strlen($token) === 32, 'only the hash is stored');
check(user_by_token($token)['id'] == $id, 'the link finds the person');
check(user_by_token('nonsense') === null, 'bad links are ignored');
check(login_url($token) === 'https://atrium.test/l/' . $token, 'link address');

throws(fn() => user_create(['name' => '', 'role' => 'keyholder']), 'an empty name');
throws(fn() => user_create(['name' => 'X', 'role' => 'boss']), 'an unknown role');
throws(fn() => user_create(['name' => 'X', 'role' => 'keyholder', 'email' => 'nope']), 'a bad email');

// Sessions
$sid = session_start_for($id);
check(session_lookup($sid)['id'] == $id, 'a session signs the phone in');
check(session_lookup(str_repeat('a', 64)) === null, 'unknown sessions are ignored');

// A new link stops the old one and signs out every phone
$new = user_reissue_link($id);
check(user_by_token($token) === null, 'the old link stops working');
check(user_by_token($new)['id'] == $id, 'the new link works');
check(session_lookup($sid) === null, 'reissuing signs the person out');

// Long-unused sessions expire
$sid = session_start_for($id);
$GLOBALS['atrium_test_now'] = '2028-03-01 08:00:00';
check(session_lookup($sid) === null, 'sessions expire after 400 days unused');
$GLOBALS['atrium_test_now'] = '2026-12-19 08:00:00';

// There must always be an admin
throws(fn() => user_update($id, ['name' => 'Gordon', 'role' => 'keyholder', 'active' => 1], 99), 'demoting the last admin');
$k = person('Kim');
$sid = session_start_for((int) $k['id']);
user_update((int) $k['id'], ['name' => 'Kim', 'role' => 'keyholder', 'active' => 0], $id);
check(session_lookup($sid) === null, 'switching someone off signs them out');
throws(fn() => user_update($id, ['name' => 'Gordon', 'role' => 'admin', 'active' => 0], $id), 'switching yourself off');

// Roles
$c = person('Cat', 'coordinator');
check(is_coordinator($c) && !is_admin($c), 'co-ordinators rank between');
check(!is_coordinator($k) && is_admin(user_get($id)), 'role ranks');
