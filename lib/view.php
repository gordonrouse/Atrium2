<?php
// Page shell, escaping, redirects and one-off messages.
// The look follows Gather Kids: one centred column, cards, big joined buttons. Tabs sit at the bottom.

declare(strict_types=1);

const ATRIUM_ASSET_V = '5';

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    if (!preg_match('~^(https?:)?/~', $to)) {
        $to = app_base() . $to;
    }
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(string $message, string $kind = 'ok'): void
{
    setcookie('atrium_flash', $kind . '|' . $message, ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
}

function flash_take(): ?array
{
    $raw = (string) ($_COOKIE['atrium_flash'] ?? '');
    if ($raw === '') {
        return null;
    }
    setcookie('atrium_flash', '', ['expires' => time() - 3600, 'path' => '/']);
    [$kind, $msg] = array_pad(explode('|', $raw, 2), 2, '');
    return ['kind' => $kind === 'error' ? 'error' : 'ok', 'message' => mb_substr($msg, 0, 300)];
}

function render_page(string $title, string $body, array $opt = []): void
{
    $user = current_user();
    $tab = $opt['tab'] ?? '';
    $org = setting('org_name');
    $flash = flash_take();
    $tabs = [];
    if ($user !== null) {
        $tabs[] = ['home', 'index.php', 'Home', 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z'];
        $tabs[] = ['rota', 'rota.php', 'Rota', 'M4 5h16v15H4zM4 9h16M9 3v4M15 3v4'];
        $tabs[] = ['issues', 'issues.php', 'Problems', 'M12 3l10 18H2zM12 10v4M12 17.5h.01'];
        if (is_coordinator($user)) {
            $tabs[] = ['history', 'history.php', 'History', 'M12 7v5l3 2M3 12a9 9 0 1 0 3-6.7M3 4v4h4'];
        }
        $tabs[] = ['more', 'more.php', 'More', 'M5 12h.01M12 12h.01M19 12h.01'];
    }
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<base href="<?= h(app_base()) ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0e6b68">
<title><?= h($title) ?> · <?= h($org) ?></title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<link rel="preload" href="assets/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/app.css?v=<?= ATRIUM_ASSET_V ?>">
</head>
<body class="a-page<?= $tabs ? ' has-tabs' : '' ?>">
<main class="c-wrap<?= isset($opt['wide']) ? ' c-wide' : '' ?>">
  <header class="c-top">
    <span class="c-org"><?= h($org) ?></span>
    <h1><?= h($opt['heading'] ?? $title) ?></h1>
  </header>
<?php if ($flash): ?>
  <p class="<?= $flash['kind'] === 'error' ? 'c-error' : 'c-notice' ?>" role="<?= $flash['kind'] === 'error' ? 'alert' : 'status' ?>"><?= h($flash['message']) ?></p>
<?php endif; ?>
<?= $body ?>
</main>
<?php if ($tabs): ?>
<nav class="c-tabs" aria-label="Main">
<?php foreach ($tabs as [$key, $href, $label, $path]): ?>
  <a href="<?= h($href) ?>"<?= $key === $tab ? ' class="is-active" aria-current="page"' : '' ?>>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= h($path) ?>"/></svg><span><?= h($label) ?></span>
  </a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<?= $opt['scripts'] ?? '' ?>
</body>
</html>
<?php
}

// The folder the app lives in, with a trailing slash (pages may be reached as /l/<token>).
function app_base(): string
{
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    return rtrim($dir, '/') . '/';
}

function role_label(string $role): string
{
    return ATRIUM_ROLES[$role] ?? $role;
}

function first_name(string $name): string
{
    return explode(' ', trim($name))[0] ?: $name;
}
