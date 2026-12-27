<?php
// The duty watcher. Run every few minutes (cron.php, or piggy-backed on page visits):
//   - the evening before: remind whoever is on, and warn co-ordinators about gaps;
//   - after the due time: nudge the keyholder, then tell the co-ordinators if nothing is ticked off;
//   - when a checklist is finished: pass on notes, "couldn't" alerts, and "all fine now" follow-ups.
// Every message has a key, so running this often never sends anything twice.

declare(strict_types=1);

const ATRIUM_WATCH_MINUTES = 5;   // how often page visits may run the watcher
const ATRIUM_ALERT_WINDOW_H = 12; // don't raise alerts about duties older than this (e.g. after downtime)

function duty_verb(string $duty, string $form): string
{
    $words = [
        'unlock' => ['do' => 'unlock', 'ing' => 'unlocking', 'done' => 'unlocked', 'noun' => 'Unlock'],
        'lockup' => ['do' => 'lock up', 'ing' => 'locking up', 'done' => 'locked up', 'noun' => 'Lock-up'],
    ];
    return $words[$duty][$form];
}

function duty_due_at(string $date, string $duty, ?array $slot): DateTimeImmutable
{
    return new DateTimeImmutable($date . ' ' . duty_time($slot, $duty), atrium_tz());
}

function duty_checks_run(): array
{
    $log = [];
    $now = atrium_now();

    // The evening before
    if (setting('reminders_on') === '1' && $now->format('H:i') >= setting('reminder_time')) {
        $tomorrow = $now->modify('+1 day')->format('Y-m-d');
        foreach (rota_range($tomorrow, 1) as $date => $slots) {
            foreach ($slots as $duty => $slot) {
                $when = nice_date($date) . ' at ' . duty_time($slot, $duty) . ($slot && $slot['note'] !== '' ? ' · ' . $slot['note'] : '');
                if ($slot && $slot['user_id'] !== null) {
                    if (notify((int) $slot['user_id'], "remind:$date:$duty", 'reminder', 'You\'re ' . duty_verb($duty, 'ing') . ' tomorrow', $when, 'index.php')) {
                        $log[] = "reminded {$slot['user_name']} about $duty $date";
                    }
                } elseif (setting('alerts_on') === '1') {
                    $n = notify_many(coordinator_ids(), "gap:$date:$duty", 'alert', 'Nobody is ' . duty_verb($duty, 'ing') . ' tomorrow',
                        $when . '. Tap to fill the gap.', 'rota.php?from=' . rota_week_start($date) . '#d-' . $date);
                    if ($n) {
                        $log[] = "warned $n co-ordinators about the $duty gap on $date";
                    }
                }
            }
        }
    }

    // Missed duties: today, and last night's lock-up in the small hours
    if (setting('alerts_on') === '1') {
        $dates = [$now->format('Y-m-d')];
        if ((int) $now->format('G') < 6) {
            array_unshift($dates, $now->modify('-1 day')->format('Y-m-d'));
        }
        foreach ($dates as $day) {
            foreach (rota_range($day, 1) as $date => $slots) {
                foreach ($slots as $duty => $slot) {
                    $log = array_merge($log, duty_check_missed($date, $duty, $slot, $now));
                }
            }
        }
    }
    return $log;
}

function duty_check_missed(string $date, string $duty, ?array $slot, DateTimeImmutable $now): array
{
    $run = run_for($date, $duty);
    if ($run !== null && $run['completed_at'] !== null) {
        return [];
    }
    $due = duty_due_at($date, $duty, $slot);
    if ($now > $due->modify('+' . ATRIUM_ALERT_WINDOW_H . ' hours')) {
        return [];
    }
    $log = [];
    $assigned = $slot && $slot['user_id'] !== null ? (int) $slot['user_id'] : null;
    $checklist = 'check.php?duty=' . $duty . ($date === atrium_today() ? '' : '&date=' . $date);

    if ($assigned !== null && $run === null && $now >= $due->modify('+' . (int) setting('nudge_minutes') . ' minutes')) {
        if (notify($assigned, "nudge:$date:$duty", 'nudge', 'Have you ' . duty_verb($duty, 'done') . ' yet?',
            duty_verb($duty, 'noun') . ' was due at ' . $due->format('H:i') . '. Tap to open the checklist, or say if you can\'t.', $checklist)) {
            $log[] = "nudged {$slot['user_name']} about $duty $date";
        }
    }

    if ($now >= $due->modify('+' . (int) setting('escalate_minutes') . ' minutes')) {
        $what = duty_verb($duty, 'noun') . ' not ticked off';
        if ($run !== null) {
            $starter = user_get((int) $run['user_id']);
            $body = ($starter['name'] ?? 'Someone') . ' started the checklist at ' . substr($run['started_at'], 11, 5) . ' but hasn\'t finished it.';
        } elseif ($assigned !== null) {
            $body = $slot['user_name'] . ' was due to ' . duty_verb($duty, 'do') . ' at ' . $due->format('H:i') . '.'
                . ($slot['user_phone'] !== '' ? ' Their number: ' . $slot['user_phone'] . '.' : '');
        } else {
            $body = 'Nobody was on the rota to ' . duty_verb($duty, 'do') . ' at ' . $due->format('H:i') . '.';
        }
        $who = array_values(array_diff(coordinator_ids(), [(int) $assigned]));
        $n = notify_many($who, "missed:$date:$duty", 'alert', $what, $body, 'check.php?duty=' . $duty . '&date=' . $date);
        if ($n) {
            $log[] = "alerted $n co-ordinators: $duty $date not done";
        }
    }
    return $log;
}

// After a checklist is finished: pass on its note, raise "couldn't" alerts, and close any "missed" alert.
function notify_run_finished(array $run): void
{
    $run = run_get((int) $run['id']);
    if ($run === null || $run['completed_at'] === null) {
        return;
    }
    $by = user_get((int) $run['completed_by']);
    $byName = $by['name'] ?? 'Someone';
    $key = 'run:' . $run['id'] . ':' . $run['completed_at'];
    $byId = (int) $run['completed_by'];

    $readers = [];
    if ($run['note'] !== '') {
        foreach (users_all(true) as $u) {
            if (note_reaches($run, $u)) {
                $readers[] = (int) $u['id'];
            }
        }
    }

    if ($run['outcome'] === 'cant') {
        $who = array_diff(array_unique(array_merge($readers, coordinator_ids())), [$byId]);
        notify_many($who, $key, 'alert', $byName . ' couldn\'t ' . duty_verb($run['duty'], 'do'), $run['note'], 'index.php');
    } elseif ($readers) {
        $issues = (int) db_one("SELECT COUNT(*) AS n FROM run_items WHERE run_id = ? AND state = 'issue'", [$run['id']])['n'];
        notify_many($readers, $key, 'note', 'Note from ' . first_name($byName) . ' (' . strtolower(duty_verb($run['duty'], 'noun')) . ')',
            $run['note'] . ($issues ? ' · ' . $issues . ($issues === 1 ? ' issue' : ' issues') : ''), 'index.php');
    }

    // Anyone told it was missed hears that it's now done, and the old alert leaves their home screen.
    if ($run['outcome'] === 'done') {
        $missed = db_all('SELECT * FROM notifications WHERE key = ?', ['missed:' . $run['date'] . ':' . $run['duty']]);
        foreach ($missed as $m) {
            alert_seen((int) $m['id'], (int) $m['user_id']);
            notify((int) $m['user_id'], 'sorted:' . $run['id'], 'note', ucfirst(duty_verb($run['duty'], 'done')) . ' after all',
                $byName . ' finished it at ' . substr($run['completed_at'], 11, 5) . '.', 'history.php');
        }
    }
}

// Run the watcher if it hasn't run recently. Safe to call from many requests at once.
function duty_watch_tick(bool $force = false): ?array
{
    $last = setting('last_watch_at');
    if (!$force && $last !== '' && $last > atrium_now()->modify('-' . ATRIUM_WATCH_MINUTES . ' minutes')->format('Y-m-d H:i:s')) {
        return null;
    }
    $lockFile = rtrim((string) atrium_config()['storage_dir'], '/') . '/orgs/' . atrium_org() . '.watch.lock';
    $lock = @fopen($lockFile, 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return null;
    }
    try {
        setting_set('last_watch_at', atrium_stamp());
        return duty_checks_run();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
