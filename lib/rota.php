<?php
// The rota: one row per date and duty (unlock / lock-up), with who and when.

declare(strict_types=1);

const ATRIUM_DUTIES = ['unlock' => 'Unlock', 'lockup' => 'Lock-up'];

function duty_valid(string $duty): bool
{
    return isset(ATRIUM_DUTIES[$duty]);
}

function date_valid(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, atrium_tz());
    return $d !== false && $d->format('Y-m-d') === $date;
}

function time_clean(string $time): ?string
{
    $time = trim($time);
    if ($time === '') {
        return null;
    }
    if (!preg_match('/^([01]?\d|2[0-3])[:.]?([0-5]\d)$/', $time, $m)) {
        throw new InvalidArgumentException('Times look like 09:00.');
    }
    return sprintf('%02d:%s', (int) $m[1], $m[2]);
}

function open_days(): array
{
    return array_map('intval', array_filter(explode(',', setting('open_days')), 'strlen'));
}

function rota_slot(string $date, string $duty): ?array
{
    return db_one('SELECT r.*, u.name AS user_name, u.phone AS user_phone FROM rota r LEFT JOIN users u ON u.id = r.user_id
                   WHERE r.site_id = 1 AND r.date = ? AND r.duty = ?', [$date, $duty]);
}

// The time a duty is due: its own time, or the building's default.
function duty_time(?array $slot, string $duty): string
{
    $t = $slot['time'] ?? null;
    return $t !== null && $t !== '' ? $t : setting($duty . '_time');
}

// Days from $from for $count days: open days, plus any day that has something on the rota.
// Returns [date => ['unlock' => row|null, 'lockup' => row|null]].
function rota_range(string $from, int $count): array
{
    $start = new DateTimeImmutable($from, atrium_tz());
    $end = $start->modify('+' . ($count - 1) . ' days');
    $rows = db_all('SELECT r.*, u.name AS user_name, u.phone AS user_phone FROM rota r LEFT JOIN users u ON u.id = r.user_id
                    WHERE r.site_id = 1 AND r.date BETWEEN ? AND ?', [$start->format('Y-m-d'), $end->format('Y-m-d')]);
    $byDay = [];
    foreach ($rows as $row) {
        $byDay[$row['date']][$row['duty']] = $row;
    }
    $open = open_days();
    $days = [];
    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        if (!in_array((int) $d->format('w'), $open, true) && !isset($byDay[$key])) {
            continue;
        }
        $days[$key] = [
            'unlock' => $byDay[$key]['unlock'] ?? null,
            'lockup' => $byDay[$key]['lockup'] ?? null,
        ];
    }
    return $days;
}

// Co-ordinators: set who, when and a note. A null user leaves the duty open.
function rota_assign(string $date, string $duty, ?int $userId, ?string $time, string $note = ''): void
{
    if (!date_valid($date) || !duty_valid($duty)) {
        throw new InvalidArgumentException('Unknown day or duty.');
    }
    if ($userId !== null && (user_get($userId)['active'] ?? 0) != 1) {
        throw new InvalidArgumentException('That person isn\'t active.');
    }
    $note = mb_substr(trim($note), 0, 200);
    db_run('INSERT INTO rota (site_id, date, duty, user_id, time, note) VALUES (1, ?, ?, ?, ?, ?)
            ON CONFLICT (site_id, date, duty) DO UPDATE SET user_id = excluded.user_id, time = excluded.time, note = excluded.note',
        [$date, $duty, $userId, $time, $note]);
    if ($userId !== null) {
        swap_mark_covered($date, $duty, $userId);
    }
}

// Keyholders: take an open duty. First to tap wins; returns false if someone got there first.
function rota_claim(string $date, string $duty, int $userId): bool
{
    if (!date_valid($date) || !duty_valid($duty) || $date < atrium_today()) {
        return false;
    }
    $won = db_run('INSERT INTO rota (site_id, date, duty, user_id) VALUES (1, ?, ?, ?)
                   ON CONFLICT (site_id, date, duty) DO UPDATE SET user_id = excluded.user_id WHERE rota.user_id IS NULL',
        [$date, $duty, $userId]) > 0;
    if ($won) {
        swap_mark_covered($date, $duty, $userId);
    }
    return $won;
}

// Keyholders: give a duty back (today or later only).
function rota_drop(string $date, string $duty, int $userId): bool
{
    if ($date < atrium_today()) {
        return false;
    }
    return db_run('UPDATE rota SET user_id = NULL WHERE site_id = 1 AND date = ? AND duty = ? AND user_id = ?', [$date, $duty, $userId]) > 0;
}

// Co-ordinators: fill each open duty from the same day a week earlier (who, time and note).
// Only gaps from today onwards are filled; nothing already assigned is changed. Returns how many were filled.
function rota_fill_from_week_before(string $from, int $count): int
{
    $filled = 0;
    $start = new DateTimeImmutable(max($from, atrium_today()), atrium_tz());
    $end = (new DateTimeImmutable($from, atrium_tz()))->modify('+' . ($count - 1) . ' days');
    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
        $date = $d->format('Y-m-d');
        foreach (array_keys(ATRIUM_DUTIES) as $duty) {
            $slot = rota_slot($date, $duty);
            if ($slot !== null && $slot['user_id'] !== null) {
                continue;
            }
            $before = db_one('SELECT r.* FROM rota r JOIN users u ON u.id = r.user_id AND u.active = 1
                              WHERE r.site_id = 1 AND r.date = ? AND r.duty = ?', [$d->modify('-7 days')->format('Y-m-d'), $duty]);
            if ($before === null) {
                continue;
            }
            rota_assign($date, $duty, (int) $before['user_id'], $before['time'], $slot['note'] ?? $before['note']);
            $filled++;
        }
    }
    return $filled;
}

// Which dates a person may open a checklist for: keyholders today (and yesterday until 6am), co-ordinators the last two weeks.
function checklist_date_allowed(string $date, ?array $user): bool
{
    if (!date_valid($date) || $date > atrium_today()) {
        return false;
    }
    if ($date === atrium_today()) {
        return true;
    }
    // A late lock-up sent after midnight (e.g. from a phone that had no signal) still counts.
    if ($date === atrium_now()->modify('-1 day')->format('Y-m-d') && (int) atrium_now()->format('G') < 6) {
        return true;
    }
    return is_coordinator($user) && $date >= atrium_now()->modify('-14 days')->format('Y-m-d');
}

function user_upcoming(int $userId, int $limit = 5): array
{
    return db_all("SELECT * FROM rota WHERE site_id = 1 AND user_id = ? AND date >= ?
                   ORDER BY date, CASE duty WHEN 'unlock' THEN 0 ELSE 1 END LIMIT " . (int) $limit, [$userId, atrium_today()]);
}

// The next assigned duty after this one (unlock → same day's lock-up → next day's unlock …), within two weeks.
function slot_after(string $date, string $duty): ?array
{
    $limit = (new DateTimeImmutable($date, atrium_tz()))->modify('+14 days')->format('Y-m-d');
    return db_one("SELECT r.*, u.name AS user_name FROM rota r JOIN users u ON u.id = r.user_id AND u.active = 1
                   WHERE r.site_id = 1 AND r.date <= ? AND (r.date > ? OR (r.date = ? AND ? = 'unlock' AND r.duty = 'lockup'))
                   ORDER BY r.date, CASE r.duty WHEN 'unlock' THEN 0 ELSE 1 END LIMIT 1", [$limit, $date, $date, $duty]);
}

// The Monday on or before a date. (PHP's 'monday this week' gives the next day when run on a Sunday.)
function rota_week_start(string $date): string
{
    $d = new DateTimeImmutable($date, atrium_tz());
    return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d');
}

function nice_date(string $date, bool $withYear = false): string
{
    $d = new DateTimeImmutable($date, atrium_tz());
    $today = atrium_today();
    if ($date === $today) {
        return 'Today';
    }
    if ($date === atrium_now()->modify('+1 day')->format('Y-m-d')) {
        return 'Tomorrow';
    }
    return $d->format($withYear ? 'D j M Y' : 'D j M');
}
