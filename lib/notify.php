<?php
// Notifications: one row per person per event, sent once by phone push and/or email.
//
// Push messages carry no content. The phone's service worker (sw.js) wakes, fetches the
// message from notify.php with its own sign-in cookie and shows it. That means no message
// encryption is needed, only a signed VAPID token, which plain PHP and OpenSSL can make.
// Text messages (SMS) can be added later as a third channel here.

declare(strict_types=1);

const ATRIUM_NOTIFY_KINDS = ['reminder', 'nudge', 'alert', 'note', 'test'];

// Create a notification and send it straight away. The key makes it happen once:
// the same person and key never get a second message. Returns true if it was new.
function notify(int $userId, string $key, string $kind, string $title, string $body = '', string $url = 'index.php'): bool
{
    if (!in_array($kind, ATRIUM_NOTIFY_KINDS, true)) {
        throw new InvalidArgumentException('Unknown notification kind');
    }
    $added = db_run('INSERT OR IGNORE INTO notifications (user_id, key, kind, title, body, url, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId, $key, $kind, mb_substr($title, 0, 120), mb_substr($body, 0, 500), $url, atrium_stamp()]) > 0;
    if ($added) {
        notification_deliver((int) db()->lastInsertId());
    }
    return $added;
}

function notify_many(array $userIds, string $key, string $kind, string $title, string $body = '', string $url = 'index.php'): int
{
    $n = 0;
    foreach (array_unique(array_map('intval', $userIds)) as $id) {
        $n += notify($id, $key, $kind, $title, $body, $url) ? 1 : 0;
    }
    return $n;
}

function coordinator_ids(): array
{
    return array_map('intval', array_column(db_all("SELECT id FROM users WHERE active = 1 AND role IN ('admin','coordinator')"), 'id'));
}

function notification_deliver(int $id): void
{
    $n = db_one('SELECT n.*, u.email, u.notify_email, u.name, u.active FROM notifications n JOIN users u ON u.id = n.user_id WHERE n.id = ?', [$id]);
    if ($n === null || !$n['active']) {
        return;
    }
    $subs = db_all('SELECT * FROM push_subs WHERE user_id = ?', [$n['user_id']]);
    $pushed = false;
    foreach ($subs as $sub) {
        $pushed = push_send($sub) || $pushed;
    }
    if ($pushed) {
        db_run('UPDATE notifications SET pushed_at = ? WHERE id = ?', [atrium_stamp(), $id]);
    }
    // Email too, for people who have an address and haven't switched email off. Tests go to phones only.
    if ($n['email'] !== '' && $n['notify_email'] && $n['kind'] !== 'test') {
        if (mail_send($n['email'], $n['title'], notification_email_body($n))) {
            db_run('UPDATE notifications SET emailed_at = ? WHERE id = ?', [atrium_stamp(), $id]);
        }
    }
}

function absolute_url(string $path): string
{
    $base = rtrim((string) atrium_config()['base_url'], '/');
    if ($base === '' && isset($_SERVER['HTTP_HOST'])) {
        $base = (is_https() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(app_base(), '/');
    }
    return $base === '' ? '' : $base . '/' . ltrim($path, '/');
}

function notification_email_body(array $n): string
{
    $lines = ['Hi ' . first_name($n['name']) . ',', '', $n['title'] . '.'];
    if ($n['body'] !== '') {
        $lines[] = $n['body'];
    }
    $url = absolute_url($n['url']);
    if ($url !== '') {
        $lines[] = '';
        $lines[] = 'Open: ' . $url;
    }
    $lines[] = '';
    $lines[] = '— ' . setting('org_name') . ' (Atrium)';
    return implode("\n", $lines);
}

// --- Email (PHP mail(); tests replace it with $GLOBALS['atrium_test_mail'])

function mail_send(string $to, string $subject, string $body): bool
{
    if (isset($GLOBALS['atrium_test_mail'])) {
        return (bool) ($GLOBALS['atrium_test_mail'])($to, $subject, $body);
    }
    $from = (string) (atrium_config()['mail_from'] ?? '');
    if ($from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $headers = [
        'From: ' . mb_encode_mimeheader(setting('org_name'), 'UTF-8') . ' <' . $from . '>',
        'Content-Type: text/plain; charset=UTF-8',
        'Auto-Submitted: auto-generated',
    ];
    return @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $body, implode("\r\n", $headers));
}

// --- Phone push (Web Push with VAPID, no payload)

function b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function b64url_decode(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
}

// The server's push keys, made on first use and kept in settings. Returns [private PEM, public key (base64url)].
function vapid_keys(): array
{
    $pem = setting('vapid_private');
    if ($pem === '') {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($key, $pem);
        setting_set('vapid_private', $pem);
    }
    $d = openssl_pkey_get_details(openssl_pkey_get_private($pem));
    $public = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    return [$pem, b64url($public)];
}

function vapid_public_key(): string
{
    return vapid_keys()[1];
}

// An ES256 JWT for the push service at $audience (scheme://host).
function vapid_jwt(string $audience): string
{
    [$pem] = vapid_keys();
    $contact = (string) (atrium_config()['mail_from'] ?? '');
    $claims = [
        'aud' => $audience,
        'exp' => time() + 12 * 3600,
        'sub' => $contact !== '' ? 'mailto:' . $contact : (absolute_url('') ?: 'mailto:admin@example.org'),
    ];
    $signing = b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64url(json_encode($claims));
    openssl_sign($signing, $der, openssl_pkey_get_private($pem), OPENSSL_ALGO_SHA256);
    return $signing . '.' . b64url(ecdsa_der_to_raw($der));
}

// OpenSSL gives a DER signature; JWTs want r and s as 32 bytes each.
function ecdsa_der_to_raw(string $der): string
{
    $pos = 2;
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$pos + 1]);
        $int = substr($der, $pos + 2, $len);
        $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $len;
    }
    return $out;
}

// Wake one phone. Returns true if the push service accepted it. Gone subscriptions are removed.
function push_send(array $sub): bool
{
    $parts = parse_url($sub['endpoint']);
    if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
        return false;
    }
    $headers = [
        'TTL: 86400',
        'Urgency: high',
        'Content-Length: 0',
        'Authorization: vapid t=' . vapid_jwt('https://' . $parts['host']) . ', k=' . vapid_public_key(),
    ];
    if (isset($GLOBALS['atrium_test_push'])) {
        $status = (int) ($GLOBALS['atrium_test_push'])($sub['endpoint'], $headers);
    } else {
        $ch = curl_init($sub['endpoint']);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    }
    if ($status >= 200 && $status < 300) {
        db_run('UPDATE push_subs SET last_ok = ?, failures = 0 WHERE id = ?', [atrium_stamp(), $sub['id']]);
        return true;
    }
    if ($status === 404 || $status === 410) {
        db_run('DELETE FROM push_subs WHERE id = ?', [$sub['id']]);
    } else {
        db_run('UPDATE push_subs SET failures = failures + 1 WHERE id = ?', [$sub['id']]);
        db_run('DELETE FROM push_subs WHERE id = ? AND failures >= 20', [$sub['id']]);
    }
    return false;
}

function push_subscribe(int $userId, string $endpoint, string $p256dh, string $auth, string $ua = ''): void
{
    $host = (string) parse_url($endpoint, PHP_URL_HOST);
    if (!str_starts_with($endpoint, 'https://') || $host === '' || strlen($endpoint) > 1000
        || !preg_match('/^[A-Za-z0-9_-]{20,200}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{8,100}$/', $auth)) {
        throw new InvalidArgumentException('That doesn\'t look like a phone notification address.');
    }
    db_run('INSERT INTO push_subs (user_id, endpoint, p256dh, auth, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT (endpoint) DO UPDATE SET user_id = excluded.user_id, p256dh = excluded.p256dh, auth = excluded.auth, failures = 0',
        [$userId, $endpoint, $p256dh, $auth, mb_substr($ua, 0, 200), atrium_stamp()]);
}

function push_unsubscribe(int $userId, string $endpoint): void
{
    db_run('DELETE FROM push_subs WHERE user_id = ? AND endpoint = ?', [$userId, $endpoint]);
}

// The service worker asks for the next message it was woken for.
function notification_next_for_push(int $userId): ?array
{
    $since = atrium_now()->modify('-1 day')->format('Y-m-d H:i:s');
    $n = db_one('SELECT * FROM notifications WHERE user_id = ? AND push_fetched_at IS NULL AND pushed_at IS NOT NULL AND created_at >= ?
                 ORDER BY id LIMIT 1', [$userId, $since]);
    if ($n !== null) {
        db_run('UPDATE notifications SET push_fetched_at = ? WHERE id = ?', [atrium_stamp(), $n['id']]);
    }
    return $n;
}

// Alerts and nudges stay on the home screen until "Got it".
function alerts_for_user(int $userId): array
{
    $since = atrium_now()->modify('-2 days')->format('Y-m-d H:i:s');
    return db_all("SELECT * FROM notifications WHERE user_id = ? AND kind IN ('alert','nudge') AND seen_at IS NULL AND created_at >= ?
                   ORDER BY id DESC", [$userId, $since]);
}

function alert_seen(int $id, int $userId): void
{
    db_run('UPDATE notifications SET seen_at = ? WHERE id = ? AND user_id = ?', [atrium_stamp(), $id, $userId]);
}
