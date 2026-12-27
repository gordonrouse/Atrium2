<?php
// Swaps: "I can't do it" gives the duty back and asks everyone for cover.
// The first person to sign up takes it, and the person who asked is told who's covering.

declare(strict_types=1);

const ATRIUM_SWAP_ASK_DAYS = 21; // further ahead than this, a dropped duty is just a gap for the co-ordinators

function swap_request(string $date, string $duty, int $userId, string $reason = ''): ?int
{
    if (!rota_drop($date, $duty, $userId)) {
        return null;
    }
    $reason = mb_substr(trim($reason), 0, 300);
    db_run('INSERT INTO swap_requests (date, duty, from_user, reason, created_at) VALUES (?, ?, ?, ?, ?)',
        [$date, $duty, $userId, $reason, atrium_stamp()]);
    $id = (int) db()->lastInsertId();
    if ($date <= atrium_now()->modify('+' . ATRIUM_SWAP_ASK_DAYS . ' days')->format('Y-m-d')) {
        $who = user_get($userId);
        $slot = rota_slot($date, $duty);
        $others = array_diff(array_map('intval', array_column(users_all(true), 'id')), [$userId]);
        notify_many($others, 'swap:' . $id, 'note',
            'Can you ' . duty_verb($duty, 'do') . ' ' . lcfirst_day(nice_date($date)) . '?',
            first_name($who['name']) . ' can\'t make it (' . duty_time($slot, $duty) . ').' . ($reason !== '' ? ' ' . $reason : '') . ' Tap to sign up.',
            'rota.php?from=' . rota_week_start($date) . '#d-' . $date);
    }
    return $id;
}

// "Today"/"Tomorrow" read better in lower case mid-sentence; dates stay as they are.
function lcfirst_day(string $label): string
{
    return in_array($label, ['Today', 'Tomorrow'], true) ? strtolower($label) : 'on ' . $label;
}

// Called whenever someone is put on a duty: closes any open request for it and tells the person who asked.
function swap_mark_covered(string $date, string $duty, int $userId): void
{
    $open = db_all('SELECT * FROM swap_requests WHERE site_id = 1 AND date = ? AND duty = ? AND covered_at IS NULL', [$date, $duty]);
    foreach ($open as $req) {
        db_run('UPDATE swap_requests SET covered_by = ?, covered_at = ? WHERE id = ?', [$userId, atrium_stamp(), $req['id']]);
        if ((int) $req['from_user'] !== $userId && $req['from_user'] !== null) {
            $cover = user_get($userId);
            notify((int) $req['from_user'], 'swap-covered:' . $req['id'], 'note', 'Covered: ' . duty_verb($duty, 'noun') . ' ' . lcfirst_day(nice_date($date)),
                $cover['name'] . ' is doing it for you. Thank you for letting people know.', 'rota.php?from=' . rota_week_start($date) . '#d-' . $date);
        }
    }
}

// Requests still waiting for someone, today onwards (for the "Can you help?" card).
function swaps_open(): array
{
    return db_all("SELECT s.*, u.name AS from_name FROM swap_requests s LEFT JOIN users u ON u.id = s.from_user
                   JOIN rota r ON r.site_id = s.site_id AND r.date = s.date AND r.duty = s.duty AND r.user_id IS NULL
                   WHERE s.site_id = 1 AND s.covered_at IS NULL AND s.date >= ?
                   GROUP BY s.date, s.duty ORDER BY s.date, CASE s.duty WHEN 'unlock' THEN 0 ELSE 1 END", [atrium_today()]);
}

function swap_open_for(string $date, string $duty): ?array
{
    return db_one('SELECT s.*, u.name AS from_name FROM swap_requests s LEFT JOIN users u ON u.id = s.from_user
                   WHERE s.site_id = 1 AND s.date = ? AND s.duty = ? AND s.covered_at IS NULL ORDER BY s.id DESC LIMIT 1', [$date, $duty]);
}
