<?php
// Checklists, checklist runs (one per unlock or lock-up) and handover notes.

declare(strict_types=1);

const ATRIUM_NOTE_FOR = [
    'next' => 'Next keyholder',
    'coordinators' => 'Co-ordinators',
    'all' => 'Everyone',
];
const ATRIUM_NOTE_DAYS = 14;

// --- Checklist items

function checklist_items(string $duty, bool $activeOnly = true): array
{
    return db_all('SELECT * FROM checklist_items WHERE site_id = 1 AND duty = ?' . ($activeOnly ? ' AND active = 1' : '')
        . ' ORDER BY active DESC, position, id', [$duty]);
}

function item_label_clean(string $label): string
{
    $label = trim(preg_replace('/\s+/', ' ', $label));
    if ($label === '' || mb_strlen($label) > 120) {
        throw new InvalidArgumentException('Items need some words (up to 120 letters).');
    }
    return $label;
}

function item_add(string $duty, string $label): int
{
    if (!duty_valid($duty)) {
        throw new InvalidArgumentException('Unknown checklist.');
    }
    $max = (int) db_one('SELECT COALESCE(MAX(position), 0) AS p FROM checklist_items WHERE site_id = 1 AND duty = ?', [$duty])['p'];
    db_run('INSERT INTO checklist_items (duty, label, position) VALUES (?, ?, ?)', [$duty, item_label_clean($label), $max + 1]);
    return (int) db()->lastInsertId();
}

function item_rename(int $id, string $label): void
{
    db_run('UPDATE checklist_items SET label = ? WHERE id = ?', [item_label_clean($label), $id]);
}

function item_set_active(int $id, bool $active): void
{
    db_run('UPDATE checklist_items SET active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
}

// Move an item up (-1) or down (+1) among the active items of its checklist.
function item_move(int $id, int $dir): void
{
    $item = db_one('SELECT * FROM checklist_items WHERE id = ?', [$id]);
    if ($item === null) {
        return;
    }
    $ids = array_column(checklist_items($item['duty']), 'id');
    $i = array_search($id, array_map('intval', $ids), true);
    $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
    if ($j === false || $j < 0 || $j >= count($ids)) {
        return;
    }
    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
    foreach ($ids as $pos => $itemId) {
        db_run('UPDATE checklist_items SET position = ? WHERE id = ?', [$pos + 1, $itemId]);
    }
}

// --- Runs

function run_get(int $id): ?array
{
    return db_one('SELECT * FROM runs WHERE id = ?', [$id]);
}

// The run for a day's duty: the open one if there is one, otherwise the latest finished one.
function run_for(string $date, string $duty): ?array
{
    return db_one('SELECT * FROM runs WHERE site_id = 1 AND date = ? AND duty = ?
                   ORDER BY completed_at IS NULL DESC, id DESC LIMIT 1', [$date, $duty]);
}

function run_start(string $date, string $duty, int $userId): array
{
    if (!date_valid($date) || !duty_valid($duty)) {
        throw new InvalidArgumentException('Unknown day or duty.');
    }
    $open = db_one('SELECT * FROM runs WHERE site_id = 1 AND date = ? AND duty = ? AND completed_at IS NULL ORDER BY id DESC LIMIT 1', [$date, $duty]);
    if ($open !== null) {
        return $open;
    }
    $slot = rota_slot($date, $duty);
    db_run('INSERT INTO runs (duty, date, rota_id, user_id, started_at) VALUES (?, ?, ?, ?, ?)',
        [$duty, $date, $slot['id'] ?? null, $userId, atrium_stamp()]);
    return run_get((int) db()->lastInsertId());
}

// state: 'todo' clears the tick, 'done' or 'issue' sets it.
function run_tick(int $runId, int $itemId, string $state, string $issueNote, int $userId): void
{
    $run = run_get($runId);
    if ($run === null || $run['completed_at'] !== null) {
        throw new InvalidArgumentException('This checklist is already finished.');
    }
    $item = db_one('SELECT * FROM checklist_items WHERE id = ? AND duty = ?', [$itemId, $run['duty']]);
    if ($item === null) {
        throw new InvalidArgumentException('That item isn\'t on this checklist.');
    }
    if ($state === 'todo') {
        db_run('DELETE FROM run_items WHERE run_id = ? AND item_id = ?', [$runId, $itemId]);
        return;
    }
    if (!in_array($state, ['done', 'issue'], true)) {
        throw new InvalidArgumentException('Unknown state.');
    }
    $issueNote = $state === 'issue' ? mb_substr(trim($issueNote), 0, 500) : '';
    db_run('INSERT INTO run_items (run_id, item_id, label_snapshot, state, issue_note, at, by_user) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT (run_id, item_id) DO UPDATE SET state = excluded.state, issue_note = excluded.issue_note,
            label_snapshot = excluded.label_snapshot, at = excluded.at, by_user = excluded.by_user',
        [$runId, $itemId, $item['label'], $state, $issueNote, atrium_stamp(), $userId]);
}

function run_ticks(int $runId): array
{
    $out = [];
    foreach (db_all('SELECT * FROM run_items WHERE run_id = ?', [$runId]) as $row) {
        $out[(int) $row['item_id']] = $row;
    }
    return $out;
}

function run_finish(int $runId, string $outcome, string $note, string $noteFor, int $userId): array
{
    $run = run_get($runId);
    if ($run === null || $run['completed_at'] !== null) {
        throw new InvalidArgumentException('This checklist is already finished.');
    }
    if (!in_array($outcome, ['done', 'cant'], true)) {
        throw new InvalidArgumentException('Unknown outcome.');
    }
    if ($outcome === 'done') {
        $ticks = run_ticks($runId);
        foreach (checklist_items($run['duty']) as $item) {
            if (!isset($ticks[(int) $item['id']])) {
                throw new InvalidArgumentException('Tick every item as done or an issue first.');
            }
        }
    }
    $note = mb_substr(trim($note), 0, 1000);
    if ($note !== '' && !isset(ATRIUM_NOTE_FOR[$noteFor])) {
        throw new InvalidArgumentException('Choose who the note is for.');
    }
    if ($outcome === 'cant' && $note === '') {
        throw new InvalidArgumentException('Please say what\'s wrong, so someone can help.');
    }
    db_run('UPDATE runs SET completed_at = ?, completed_by = ?, outcome = ?, note = ?, note_for = ? WHERE id = ?',
        [atrium_stamp(), $userId, $outcome, $note, $note === '' ? null : $noteFor, $runId]);
    return run_get($runId);
}

// Co-ordinators: open a finished checklist again to correct it. Its note stays, ready to edit.
function run_reopen(int $runId): void
{
    db_run('UPDATE runs SET completed_at = NULL, completed_by = NULL, outcome = NULL WHERE id = ?', [$runId]);
    db_run('DELETE FROM note_reads WHERE run_id = ?', [$runId]);
}

// Everything the checklist screen needs, as plain data for JSON.
function check_view(string $date, string $duty, ?array $viewer = null): array
{
    $slot = rota_slot($date, $duty);
    $run = run_for($date, $duty);
    $ticks = $run ? run_ticks((int) $run['id']) : [];
    $items = [];
    foreach (checklist_items($duty) as $item) {
        $t = $ticks[(int) $item['id']] ?? null;
        $known = open_issue_for_item((int) $item['id']);
        $items[] = [
            'reported' => $known ? 'Already reported ' . lcfirst_day(nice_date(substr($known['raised_at'], 0, 10))) . ' and not sorted yet. Add anything new.' : null,
            'id' => (int) $item['id'],
            'label' => $item['label'],
            'state' => $t['state'] ?? 'todo',
            'note' => $t['issue_note'] ?? '',
        ];
    }
    $next = slot_after($date, $duty);
    $by = $run && $run['completed_by'] ? user_get((int) $run['completed_by']) : null;
    return [
        'ok' => true,
        'date' => $date,
        'dateLabel' => nice_date($date),
        'duty' => $duty,
        'dutyLabel' => ATRIUM_DUTIES[$duty],
        'due' => duty_time($slot, $duty),
        'assigned' => $slot['user_name'] ?? null,
        'nextName' => $next['user_name'] ?? null,
        'run' => $run ? [
            'id' => (int) $run['id'],
            'finished' => $run['completed_at'] !== null,
            'outcome' => $run['outcome'],
            'finishedAt' => $run['completed_at'] ? substr($run['completed_at'], 11, 5) : null,
            'finishedBy' => $by['name'] ?? null,
            'note' => $run['note'],
            'noteFor' => $run['note_for'],
        ] : null,
        'items' => $items,
        'isToday' => $date === atrium_today(),
        'canReopen' => is_coordinator($viewer),
    ];
}

// --- Handover notes

// Who a note goes to. 'next' means whoever has the next duty; with nobody on it, it goes to the co-ordinators.
function note_reaches(array $run, array $user): bool
{
    if ((int) $run['completed_by'] === (int) $user['id']) {
        return false;
    }
    switch ($run['note_for']) {
        case 'all':
            return true;
        case 'coordinators':
            return is_coordinator($user);
        case 'next':
            $next = slot_after($run['date'], $run['duty']);
            return $next === null ? is_coordinator($user) : (int) $next['user_id'] === (int) $user['id'];
    }
    return false;
}

function notes_for_user(array $user): array
{
    $since = atrium_now()->modify('-' . ATRIUM_NOTE_DAYS . ' days')->format('Y-m-d');
    $runs = db_all("SELECT r.*, u.name AS by_name FROM runs r LEFT JOIN users u ON u.id = r.completed_by
                    WHERE r.site_id = 1 AND r.completed_at IS NOT NULL AND r.note != '' AND r.date >= ?
                    AND NOT EXISTS (SELECT 1 FROM note_reads n WHERE n.run_id = r.id AND n.user_id = ?)
                    ORDER BY r.completed_at DESC", [$since, $user['id']]);
    return array_values(array_filter($runs, fn($r) => note_reaches($r, $user)));
}

function note_dismiss(int $runId, int $userId): void
{
    db_run('INSERT OR IGNORE INTO note_reads (run_id, user_id, read_at) VALUES (?, ?, ?)', [$runId, $userId, atrium_stamp()]);
}

// --- History (co-ordinators)

function history(int $days = 30): array
{
    $since = atrium_now()->modify('-' . $days . ' days')->format('Y-m-d');
    $runs = db_all('SELECT r.*, s.name AS started_name, c.name AS by_name FROM runs r
                    LEFT JOIN users s ON s.id = r.user_id LEFT JOIN users c ON c.id = r.completed_by
                    WHERE r.site_id = 1 AND r.date >= ? ORDER BY r.date DESC, r.started_at DESC', [$since]);
    $issues = [];
    foreach (db_all("SELECT ri.* FROM run_items ri JOIN runs r ON r.id = ri.run_id WHERE r.date >= ? AND ri.state = 'issue'", [$since]) as $row) {
        $issues[(int) $row['run_id']][] = $row;
    }
    foreach ($runs as &$run) {
        $run['issues'] = $issues[(int) $run['id']] ?? [];
    }
    return $runs;
}
