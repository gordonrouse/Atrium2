<?php
// Database: one SQLite file per organisation (storage/orgs/<slug>.sqlite).
// Every table carries site_id so an organisation can later have more than one building.

declare(strict_types=1);

const ATRIUM_SCHEMA = [
    // Version 1: sites, settings, users, sessions, rota, checklists, runs and handover notes.
    1 => [
        'CREATE TABLE sites (
            id INTEGER PRIMARY KEY,
            slug TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            logo_path TEXT
        )',
        'CREATE TABLE settings (
            site_id INTEGER NOT NULL DEFAULT 1,
            key TEXT NOT NULL,
            value TEXT NOT NULL,
            PRIMARY KEY (site_id, key)
        )',
        "CREATE TABLE users (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            name TEXT NOT NULL,
            phone TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',
            role TEXT NOT NULL CHECK (role IN ('admin','coordinator','keyholder')),
            token_hash TEXT,
            token_created_at TEXT,
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        )",
        'CREATE UNIQUE INDEX users_token ON users(token_hash)',
        'CREATE TABLE sessions (
            id_hash TEXT PRIMARY KEY,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            csrf TEXT NOT NULL,
            created_at TEXT NOT NULL,
            last_seen TEXT NOT NULL,
            user_agent TEXT NOT NULL DEFAULT \'\'
        )',
        "CREATE TABLE rota (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            date TEXT NOT NULL,
            duty TEXT NOT NULL CHECK (duty IN ('unlock','lockup')),
            user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            time TEXT,
            note TEXT NOT NULL DEFAULT '',
            UNIQUE (site_id, date, duty)
        )",
        "CREATE TABLE checklist_items (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            duty TEXT NOT NULL CHECK (duty IN ('unlock','lockup')),
            label TEXT NOT NULL,
            position INTEGER NOT NULL DEFAULT 0,
            active INTEGER NOT NULL DEFAULT 1
        )",
        "CREATE TABLE runs (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            duty TEXT NOT NULL CHECK (duty IN ('unlock','lockup')),
            date TEXT NOT NULL,
            rota_id INTEGER REFERENCES rota(id) ON DELETE SET NULL,
            user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            started_at TEXT NOT NULL,
            completed_at TEXT,
            completed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            outcome TEXT CHECK (outcome IN ('done','cant')),
            note TEXT NOT NULL DEFAULT '',
            note_for TEXT CHECK (note_for IN ('next','coordinators','all'))
        )",
        'CREATE INDEX runs_day ON runs(site_id, date, duty)',
        "CREATE TABLE run_items (
            run_id INTEGER NOT NULL REFERENCES runs(id) ON DELETE CASCADE,
            item_id INTEGER NOT NULL,
            label_snapshot TEXT NOT NULL,
            state TEXT NOT NULL CHECK (state IN ('done','issue')),
            issue_note TEXT NOT NULL DEFAULT '',
            at TEXT NOT NULL,
            by_user INTEGER,
            PRIMARY KEY (run_id, item_id)
        )",
        'CREATE TABLE note_reads (
            run_id INTEGER NOT NULL REFERENCES runs(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            read_at TEXT NOT NULL,
            PRIMARY KEY (run_id, user_id)
        )',
    ],
    // Version 2: reminders and alerts.
    2 => [
        'ALTER TABLE users ADD COLUMN notify_email INTEGER NOT NULL DEFAULT 1',
        "CREATE TABLE notifications (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            key TEXT NOT NULL,
            kind TEXT NOT NULL CHECK (kind IN ('reminder','nudge','alert','note','test')),
            title TEXT NOT NULL,
            body TEXT NOT NULL DEFAULT '',
            url TEXT NOT NULL DEFAULT 'index.php',
            created_at TEXT NOT NULL,
            pushed_at TEXT,
            push_fetched_at TEXT,
            emailed_at TEXT,
            seen_at TEXT,
            UNIQUE (user_id, key)
        )",
        'CREATE INDEX notifications_user ON notifications(user_id, created_at)',
        'CREATE TABLE push_subs (
            id INTEGER PRIMARY KEY,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            endpoint TEXT NOT NULL UNIQUE,
            p256dh TEXT NOT NULL,
            auth TEXT NOT NULL,
            user_agent TEXT NOT NULL DEFAULT \'\',
            created_at TEXT NOT NULL,
            last_ok TEXT,
            failures INTEGER NOT NULL DEFAULT 0
        )',
    ],
    // Version 3: problem log and swaps.
    3 => [
        "CREATE TABLE issues (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            title TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','resolved')),
            owner_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            raised_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            raised_at TEXT NOT NULL,
            run_id INTEGER REFERENCES runs(id) ON DELETE SET NULL,
            item_id INTEGER,
            resolved_at TEXT
        )",
        'CREATE INDEX issues_status ON issues(site_id, status)',
        "CREATE TABLE issue_updates (
            id INTEGER PRIMARY KEY,
            issue_id INTEGER NOT NULL REFERENCES issues(id) ON DELETE CASCADE,
            user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            at TEXT NOT NULL,
            kind TEXT NOT NULL CHECK (kind IN ('raised','note','seen_again','taken','assigned','resolved','reopened')),
            text TEXT NOT NULL DEFAULT '',
            photo TEXT
        )",
        "CREATE TABLE swap_requests (
            id INTEGER PRIMARY KEY,
            site_id INTEGER NOT NULL DEFAULT 1,
            date TEXT NOT NULL,
            duty TEXT NOT NULL CHECK (duty IN ('unlock','lockup')),
            from_user INTEGER REFERENCES users(id) ON DELETE SET NULL,
            reason TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            covered_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            covered_at TEXT
        )",
        'CREATE INDEX swaps_day ON swap_requests(site_id, date, duty)',
    ],
];

// Starter checklists. Lock-up items are the ones Atrium uses today.
const ATRIUM_STARTER_ITEMS = [
    'unlock' => [
        'Alarm turned off',
        'Front door unlocked',
        'Fire exits unlocked and clear',
        'Lights on in the rooms being used',
        'Heating checked',
        'Toilets checked',
    ],
    'lockup' => [
        'All lights are off',
        'All internal fire doors are closed',
        'All windows are closed and locked',
        'Alarm will be enabled',
        'Front door will be locked with key',
    ],
];

function atrium_config(): array
{
    static $config = null;
    if (isset($GLOBALS['atrium_test_config'])) {
        return $GLOBALS['atrium_test_config'];
    }
    if ($config === null) {
        $file = dirname(__DIR__) . '/config.php';
        $config = is_file($file) ? (array) require $file : [];
        $config += [
            'org' => 'main',
            'base_url' => '',
            'timezone' => 'Europe/London',
            'storage_dir' => dirname(__DIR__) . '/storage',
        ];
    }
    return $config;
}

// The organisation whose data this request uses. Phase 9 will choose it from the subdomain.
function atrium_org(): string
{
    $org = (string) (atrium_config()['org'] ?? 'main');
    if (!preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $org)) {
        throw new RuntimeException('Bad organisation name in config.php');
    }
    return $org;
}

function db(): PDO
{
    static $pdos = [];
    if (isset($GLOBALS['atrium_test_pdo'])) {
        return $GLOBALS['atrium_test_pdo'];
    }
    $org = atrium_org();
    if (!isset($pdos[$org])) {
        $dir = rtrim((string) atrium_config()['storage_dir'], '/') . '/orgs';
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create the storage folder');
        }
        $pdos[$org] = db_open($dir . '/' . $org . '.sqlite');
    }
    return $pdos[$org];
}

function db_open(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    if ($path !== ':memory:') {
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    db_migrate($pdo);
    return $pdo;
}

function db_migrate(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_version (version INTEGER NOT NULL)');
    $current = (int) $pdo->query('SELECT COALESCE(MAX(version), 0) FROM schema_version')->fetchColumn();
    foreach (ATRIUM_SCHEMA as $version => $statements) {
        if ($version <= $current) {
            continue;
        }
        $pdo->beginTransaction();
        try {
            foreach ($statements as $sql) {
                $pdo->exec($sql);
            }
            if ($version === 1) {
                db_seed($pdo);
            }
            $pdo->prepare('INSERT INTO schema_version (version) VALUES (?)')->execute([$version]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

function db_seed(PDO $pdo): void
{
    $pdo->prepare('INSERT INTO sites (id, slug, name) VALUES (1, ?, ?)')->execute(['main', 'Our building']);
    $add = $pdo->prepare('INSERT INTO checklist_items (duty, label, position) VALUES (?, ?, ?)');
    foreach (ATRIUM_STARTER_ITEMS as $duty => $labels) {
        foreach ($labels as $i => $label) {
            $add->execute([$duty, $label, $i + 1]);
        }
    }
}

function db_one(string $sql, array $args = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($args);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $args = []): array
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function db_run(string $sql, array $args = []): int
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}

// --- Time: everything is local building time. Tests can fix the clock with $GLOBALS['atrium_test_now'].

function atrium_tz(): DateTimeZone
{
    return new DateTimeZone((string) (atrium_config()['timezone'] ?? 'Europe/London'));
}

function atrium_now(): DateTimeImmutable
{
    if (isset($GLOBALS['atrium_test_now'])) {
        return new DateTimeImmutable((string) $GLOBALS['atrium_test_now'], atrium_tz());
    }
    return new DateTimeImmutable('now', atrium_tz());
}

function atrium_today(): string
{
    return atrium_now()->format('Y-m-d');
}

function atrium_stamp(): string
{
    return atrium_now()->format('Y-m-d H:i:s');
}

// --- Settings

const ATRIUM_SETTING_DEFAULTS = [
    'org_name' => 'Our building',
    'open_days' => '0,1,2,3,4,5,6',   // 0 = Sunday … 6 = Saturday (PHP 'w')
    'unlock_time' => '09:00',
    'lockup_time' => '21:00',
    'reminders_on' => '1',
    'reminder_time' => '18:00',    // day-before reminder
    'alerts_on' => '1',
    'nudge_minutes' => '15',       // after the due time, ask the keyholder
    'escalate_minutes' => '30',    // after the due time, tell the co-ordinators
];

function setting(string $key): string
{
    $row = db_one('SELECT value FROM settings WHERE site_id = 1 AND key = ?', [$key]);
    return $row['value'] ?? (ATRIUM_SETTING_DEFAULTS[$key] ?? '');
}

function setting_set(string $key, string $value): void
{
    db_run('INSERT INTO settings (site_id, key, value) VALUES (1, ?, ?)
            ON CONFLICT (site_id, key) DO UPDATE SET value = excluded.value', [$key, $value]);
}
