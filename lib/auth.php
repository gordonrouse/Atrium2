<?php
// Users, personal links and sign-in.
// Each user has one personal link (/l/<token>). Only a hash of the token is stored, so a link can
// be shown once, when it is made, and reissued later; reissuing signs that person out everywhere.

declare(strict_types=1);

const ATRIUM_ROLES = [
    'admin' => 'Admin',
    'coordinator' => 'Co-ordinator',
    'keyholder' => 'Keyholder',
];
const ATRIUM_COOKIE = 'atrium_sid';
const ATRIUM_SESSION_DAYS = 400;

function token_hash(string $token): string
{
    return hash('sha256', $token);
}

function token_new(): string
{
    return bin2hex(random_bytes(16));
}

function token_valid_shape(string $token): bool
{
    return (bool) preg_match('/^[a-f0-9]{32}$/', $token);
}

function login_url(string $token): string
{
    return rtrim((string) atrium_config()['base_url'], '/') . '/l/' . $token;
}

// --- Users

function user_get(int $id): ?array
{
    return db_one('SELECT * FROM users WHERE id = ?', [$id]);
}

function users_all(bool $activeOnly = false): array
{
    return db_all('SELECT * FROM users' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, name COLLATE NOCASE');
}

function user_clean(array $in): array
{
    $name = trim(preg_replace('/\s+/', ' ', (string) ($in['name'] ?? '')));
    $role = (string) ($in['role'] ?? 'keyholder');
    if ($name === '' || mb_strlen($name) > 80) {
        throw new InvalidArgumentException('Please give a name (up to 80 letters).');
    }
    if (!isset(ATRIUM_ROLES[$role])) {
        throw new InvalidArgumentException('Unknown role.');
    }
    $phone = preg_replace('/[^0-9+ ]/', '', (string) ($in['phone'] ?? ''));
    $email = trim((string) ($in['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('That email address doesn\'t look right.');
    }
    return ['name' => $name, 'role' => $role, 'phone' => trim($phone), 'email' => $email];
}

// Returns [user id, personal link token].
function user_create(array $in): array
{
    $u = user_clean($in);
    $token = token_new();
    db_run('INSERT INTO users (name, phone, email, role, token_hash, token_created_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$u['name'], $u['phone'], $u['email'], $u['role'], token_hash($token), atrium_stamp(), atrium_stamp()]);
    return [(int) db()->lastInsertId(), $token];
}

function user_update(int $id, array $in, int $byUserId): void
{
    $u = user_clean($in);
    $active = !empty($in['active']) ? 1 : 0;
    $old = user_get($id);
    if ($old === null) {
        throw new InvalidArgumentException('No such person.');
    }
    $losingAdmin = $old['role'] === 'admin' && ($u['role'] !== 'admin' || !$active);
    if ($losingAdmin && admins_active_count() <= 1) {
        throw new InvalidArgumentException('There must always be at least one active admin.');
    }
    if ($id === $byUserId && !$active) {
        throw new InvalidArgumentException('You can\'t switch yourself off.');
    }
    db_run('UPDATE users SET name = ?, phone = ?, email = ?, role = ?, active = ? WHERE id = ?',
        [$u['name'], $u['phone'], $u['email'], $u['role'], $active, $id]);
    if (!$active) {
        db_run('DELETE FROM sessions WHERE user_id = ?', [$id]);
    }
}

function admins_active_count(): int
{
    return (int) db_one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin' AND active = 1")['n'];
}

// A new link replaces the old one and signs the person out on every phone.
function user_reissue_link(int $id): string
{
    $token = token_new();
    db_run('UPDATE users SET token_hash = ?, token_created_at = ? WHERE id = ?', [token_hash($token), atrium_stamp(), $id]);
    db_run('DELETE FROM sessions WHERE user_id = ?', [$id]);
    return $token;
}

function user_by_token(string $token): ?array
{
    if (!token_valid_shape($token)) {
        return null;
    }
    return db_one('SELECT * FROM users WHERE token_hash = ? AND active = 1', [token_hash($token)]);
}

function role_at_least(?array $user, string $role): bool
{
    if ($user === null) {
        return false;
    }
    $rank = ['keyholder' => 1, 'coordinator' => 2, 'admin' => 3];
    return ($rank[$user['role']] ?? 0) >= $rank[$role];
}

function is_coordinator(?array $user): bool
{
    return role_at_least($user, 'coordinator');
}

function is_admin(?array $user): bool
{
    return role_at_least($user, 'admin');
}

// --- Sessions (our own table, so a phone stays signed in for months without PHP session GC)

// Returns the raw session id to put in the cookie.
function session_start_for(int $userId, string $userAgent = ''): string
{
    $sid = bin2hex(random_bytes(32));
    db_run('INSERT INTO sessions (id_hash, user_id, csrf, created_at, last_seen, user_agent) VALUES (?, ?, ?, ?, ?, ?)',
        [token_hash($sid), $userId, bin2hex(random_bytes(16)), atrium_stamp(), atrium_stamp(), mb_substr($userAgent, 0, 200)]);
    return $sid;
}

function session_lookup(string $sid): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $sid)) {
        return null;
    }
    $row = db_one('SELECT s.id_hash, s.csrf, s.last_seen, u.* FROM sessions s JOIN users u ON u.id = s.user_id
                   WHERE s.id_hash = ? AND u.active = 1', [token_hash($sid)]);
    if ($row === null) {
        return null;
    }
    $cutoff = atrium_now()->modify('-' . ATRIUM_SESSION_DAYS . ' days')->format('Y-m-d H:i:s');
    if ($row['last_seen'] < $cutoff) {
        db_run('DELETE FROM sessions WHERE id_hash = ?', [$row['id_hash']]);
        return null;
    }
    // Touch at most hourly to keep writes down.
    if ($row['last_seen'] < atrium_now()->modify('-1 hour')->format('Y-m-d H:i:s')) {
        db_run('UPDATE sessions SET last_seen = ? WHERE id_hash = ?', [atrium_stamp(), $row['id_hash']]);
    }
    return $row;
}

function session_end(string $sid): void
{
    db_run('DELETE FROM sessions WHERE id_hash = ?', [token_hash($sid)]);
}

// --- Request helpers (web only)

function current_user(): ?array
{
    static $loaded = false, $user = null;
    if (isset($GLOBALS['atrium_test_user'])) {
        return $GLOBALS['atrium_test_user'];
    }
    if (!$loaded) {
        $loaded = true;
        $sid = (string) ($_COOKIE[ATRIUM_COOKIE] ?? '');
        $user = $sid !== '' ? session_lookup($sid) : null;
    }
    return $user;
}

function auth_set_cookie(string $sid): void
{
    setcookie(ATRIUM_COOKIE, $sid, [
        'expires' => $sid === '' ? time() - 3600 : time() + ATRIUM_SESSION_DAYS * 86400,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function require_user(string $role = 'keyholder'): array
{
    $user = current_user();
    if ($user === null) {
        redirect('index.php');
    }
    if (!role_at_least($user, $role)) {
        http_response_code(403);
        render_page('Not allowed', '<section class="c-card"><h2>Not allowed</h2><p>This page is for '
            . h(strtolower(ATRIUM_ROLES[$role])) . 's.</p><a class="a-btn secondary" href="index.php">Back home</a></section>');
        exit;
    }
    return $user;
}
