<?php
// The problem log. Problems come from checklist items ticked "Issue", from "I can't unlock / lock up",
// or from anyone tapping "Report a problem". Each has a timeline of updates, an owner, and is resolved
// with a note of what was done.

declare(strict_types=1);

const ATRIUM_ISSUE_UPDATE_WORDS = [
    'raised' => 'reported it',
    'note' => 'added a note',
    'seen_again' => 'saw it again',
    'taken' => 'is dealing with it',
    'assigned' => 'asked someone to deal with it',
    'resolved' => 'marked it sorted',
    'reopened' => 'reopened it',
];

function issue_get(int $id): ?array
{
    return db_one('SELECT i.*, o.name AS owner_name, r.name AS raised_name FROM issues i
                   LEFT JOIN users o ON o.id = i.owner_id LEFT JOIN users r ON r.id = i.raised_by WHERE i.id = ?', [$id]);
}

function issues_list(string $status): array
{
    $order = $status === 'open' ? 'i.raised_at DESC' : 'i.resolved_at DESC';
    return db_all("SELECT i.*, o.name AS owner_name, r.name AS raised_name,
                     (SELECT COUNT(*) FROM issue_updates u WHERE u.issue_id = i.id AND u.photo IS NOT NULL) AS photos,
                     (SELECT u.text FROM issue_updates u WHERE u.issue_id = i.id AND u.text != '' ORDER BY u.id DESC LIMIT 1) AS latest
                   FROM issues i LEFT JOIN users o ON o.id = i.owner_id LEFT JOIN users r ON r.id = i.raised_by
                   WHERE i.site_id = 1 AND i.status = ? ORDER BY $order LIMIT 200", [$status]);
}

function issues_open_count(): int
{
    return (int) db_one("SELECT COUNT(*) AS n FROM issues WHERE site_id = 1 AND status = 'open'")['n'];
}

function issue_updates(int $id): array
{
    return db_all('SELECT u.*, p.name AS user_name FROM issue_updates u LEFT JOIN users p ON p.id = u.user_id WHERE u.issue_id = ? ORDER BY u.id', [$id]);
}

function open_issue_for_item(int $itemId): ?array
{
    return db_one("SELECT * FROM issues WHERE site_id = 1 AND status = 'open' AND item_id = ? ORDER BY id DESC LIMIT 1", [$itemId]);
}

function issue_add_update(int $issueId, ?int $userId, string $kind, string $text = '', ?string $photo = null): void
{
    db_run('INSERT INTO issue_updates (issue_id, user_id, at, kind, text, photo) VALUES (?, ?, ?, ?, ?, ?)',
        [$issueId, $userId, atrium_stamp(), $kind, mb_substr(trim($text), 0, 2000), $photo]);
}

function issue_create(string $title, string $text, int $raisedBy, ?string $photo = null, ?int $runId = null, ?int $itemId = null, bool $tell = true): int
{
    $title = trim(preg_replace('/\s+/', ' ', $title));
    if ($title === '' || mb_strlen($title) > 120) {
        throw new InvalidArgumentException('Give the problem a short title (up to 120 letters).');
    }
    db_run('INSERT INTO issues (title, raised_by, raised_at, run_id, item_id) VALUES (?, ?, ?, ?, ?)',
        [$title, $raisedBy, atrium_stamp(), $runId, $itemId]);
    $id = (int) db()->lastInsertId();
    issue_add_update($id, $raisedBy, 'raised', $text, $photo);
    if ($tell) {
        $by = user_get($raisedBy);
        notify_many(array_diff(coordinator_ids(), [$raisedBy]), 'issue:' . $id, 'note', 'Problem: ' . $title,
            trim($text) !== '' ? $text : 'Reported by ' . ($by['name'] ?? 'someone') . '.', 'issue.php?id=' . $id);
    }
    return $id;
}

// When a checklist is finished: each "Issue" item becomes a problem, or is added to the one already open for that item.
// "I can't" becomes a problem too (co-ordinators already had an alert, so they aren't told twice).
function issues_from_run(array $run): array
{
    $made = [];
    $by = (int) $run['completed_by'];
    $when = (new DateTimeImmutable($run['date'], atrium_tz()))->format('D j M'); // a fixed date: titles shouldn't say "Today" next week
    foreach (db_all("SELECT * FROM run_items WHERE run_id = ? AND state = 'issue' ORDER BY at", [$run['id']]) as $item) {
        $open = open_issue_for_item((int) $item['item_id']);
        if ($open !== null) {
            issue_add_update((int) $open['id'], $by, 'seen_again', $item['issue_note']);
            continue;
        }
        $made[] = issue_create($item['label_snapshot'], $item['issue_note'] !== '' ? $item['issue_note'] : 'Flagged on the ' . strtolower(ATRIUM_DUTIES[$run['duty']]) . ' checklist, ' . $when . '.',
            $by, null, (int) $run['id'], (int) $item['item_id']);
    }
    if ($run['outcome'] === 'cant') {
        $made[] = issue_create('Couldn\'t ' . duty_verb($run['duty'], 'do') . ' (' . $when . ')', $run['note'], $by, null, (int) $run['id'], null, false);
    }
    return $made;
}

function issue_can_manage(array $issue, array $user): bool
{
    return is_coordinator($user) || (int) $issue['owner_id'] === (int) $user['id'];
}

function issue_take(int $id, int $userId): void
{
    db_run('UPDATE issues SET owner_id = ? WHERE id = ?', [$userId, $id]);
    issue_add_update($id, $userId, 'taken');
}

function issue_assign(int $id, int $ownerId, int $byUserId): void
{
    if ((user_get($ownerId)['active'] ?? 0) != 1) {
        throw new InvalidArgumentException('That person isn\'t active.');
    }
    db_run('UPDATE issues SET owner_id = ? WHERE id = ?', [$ownerId, $id]);
    issue_add_update($id, $byUserId, 'assigned', 'Over to ' . user_get($ownerId)['name'] . '.');
    if ($ownerId !== $byUserId) {
        $issue = issue_get($id);
        notify($ownerId, 'issue-assigned:' . $id . ':' . atrium_stamp(), 'note', 'Can you deal with this?', $issue['title'], 'issue.php?id=' . $id);
    }
}

function issue_resolve(int $id, int $byUserId, string $what, ?string $photo = null): void
{
    if (trim($what) === '') {
        throw new InvalidArgumentException('Say what was done, so others know.');
    }
    $issue = issue_get($id);
    if ($issue === null || $issue['status'] !== 'open') {
        throw new InvalidArgumentException('This problem is already sorted.');
    }
    db_run("UPDATE issues SET status = 'resolved', resolved_at = ? WHERE id = ?", [atrium_stamp(), $id]);
    issue_add_update($id, $byUserId, 'resolved', $what, $photo);
    $tell = array_diff(array_filter([(int) $issue['raised_by'], (int) $issue['owner_id']]), [$byUserId]);
    notify_many($tell, 'issue-sorted:' . $id . ':' . atrium_stamp(), 'note', 'Sorted: ' . $issue['title'], $what, 'issue.php?id=' . $id);
}

function issue_reopen(int $id, int $byUserId, string $why): void
{
    db_run("UPDATE issues SET status = 'open', resolved_at = NULL WHERE id = ?", [$id]);
    issue_add_update($id, $byUserId, 'reopened', $why);
}
