<?php
/**
 * installer.php — one-click installer for Island Loop.
 *
 * Web : open  http://localhost/islandloop/installer.php
 * CLI : php installer.php [--force]
 *
 * Creates the database, all tables and the demo data from database/islandloop.sql.
 * Once installed, the web installer refuses to run again unless ?force=1 is
 * confirmed with a POST form (which resets everything back to the demo data).
 */
declare(strict_types=1);

require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/helpers.php';

$isCli   = PHP_SAPI === 'cli';
$sqlFile = __DIR__ . '/database/islandloop.sql';

/* =========================================================================
   Installer functions
   ========================================================================= */

/** Connect to the MySQL server without selecting a database. */
function il_server_pdo(): PDO
{
    return new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
}

/** Detect MySQL availability and whether the app is installed. */
function il_state(): array
{
    $state = ['server' => false, 'db' => false, 'installed' => false, 'users' => 0, 'error' => ''];
    try {
        $pdo = il_server_pdo();
        $state['server'] = true;

        $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
        $st->execute([DB_NAME]);
        if ((int) $st->fetchColumn() > 0) {
            $state['db'] = true;
            $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
            $st->execute([DB_NAME, 'users']);
            if ((int) $st->fetchColumn() > 0) {
                $state['users'] = (int) $pdo->query('SELECT COUNT(*) FROM `' . DB_NAME . '`.`users`')->fetchColumn();
                $state['installed'] = $state['users'] > 0;
            }
        }
    } catch (Throwable $e) {
        $state['error'] = $e->getMessage();
    }
    return $state;
}

/**
 * Split a MySQL dump into individual statements.
 * Understands single / double quoted strings, backtick identifiers and comments.
 */
function il_split_sql(string $sql): array
{
    $out = [];
    $buf = '';
    $len = strlen($sql);
    $in  = ''; // current quote: ', " or `

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $nx = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($in !== '') {
            $buf .= $ch;
            if ($ch === '\\' && $in !== '`' && $nx !== '') {
                $buf .= $nx;
                $i++;
                continue;
            }
            if ($ch === $in) {
                if ($nx === $in) { // doubled quote = literal quote
                    $buf .= $nx;
                    $i++;
                    continue;
                }
                $in = '';
            }
            continue;
        }

        // -- line comment (needs whitespace / EOL after --)
        if ($ch === '-' && $nx === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
            $nl = strpos($sql, "\n", $i);
            if ($nl === false) {
                break;
            }
            $i = $nl;
            $buf .= "\n";
            continue;
        }
        // # line comment
        if ($ch === '#') {
            $nl = strpos($sql, "\n", $i);
            if ($nl === false) {
                break;
            }
            $i = $nl;
            $buf .= "\n";
            continue;
        }
        // /* block comment */
        if ($ch === '/' && $nx === '*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($end === false) {
                break;
            }
            $i = $end + 1;
            continue;
        }
        if ($ch === "'" || $ch === '"' || $ch === '`') {
            $in = $ch;
            $buf .= $ch;
            continue;
        }
        if ($ch === ';') {
            $s = trim($buf);
            if ($s !== '') {
                $out[] = $s;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }

    $s = trim($buf);
    if ($s !== '') {
        $out[] = $s;
    }
    return $out;
}

/** Run database/islandloop.sql against the configured database. */
function il_run_import(string $file): array
{
    $sql = @file_get_contents($file);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException('Cannot read database/' . basename($file) . '. Run: php database/build_seed.php');
    }

    // Point the dump at whatever DB_NAME is configured (dump defaults to islandloop_db).
    $sql = preg_replace('/CREATE DATABASE IF NOT EXISTS `[^`]+`/', 'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '`', $sql, 1);
    $sql = preg_replace('/^USE `[^`]+`;/m', 'USE `' . DB_NAME . '`;', (string) $sql, 1);

    $pdo = il_server_pdo();
    $statements = il_split_sql((string) $sql);
    $pdo->exec('SET NAMES utf8mb4');

    foreach ($statements as $i => $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (Throwable $e) {
            throw new RuntimeException('SQL statement #' . ($i + 1) . ' failed: ' . $e->getMessage(), 0, $e);
        }
    }
    return ['statements' => count($statements)];
}

/** Row counts after install (also acts as a quick sanity check). */
function il_totals(): array
{
    $out = ['users' => 0, 'destinations' => 0, 'bookings' => 0, 'reviews' => 0];
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        foreach (array_keys($out) as $table) {
            $out[$table] = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
        }
    } catch (Throwable $e) {
        // leave zeroes — the page will still show the success state
    }
    return $out;
}

/** Render a standalone installer page and stop. */
function il_render(string $title, string $emoji, string $eyebrow, string $heading, string $html, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="center-page">
  <main class="glass center-card">
    <div class="big-emoji"><?= $emoji ?></div>
    <p class="eyebrow center"><?= e($eyebrow) ?></p>
    <h1><?= e($heading) ?></h1>
    <?= $html ?>
  </main>
</body>
</html>
<?php
    exit;
}

/* =========================================================================
   CLI mode
   ========================================================================= */
if ($isCli) {
    $force = in_array('--force', $argv ?? [], true);
    $state = il_state();
    if (!$state['server']) {
        fwrite(STDERR, 'MySQL is not reachable at ' . DB_HOST . ':' . DB_PORT . ' — ' . $state['error'] . PHP_EOL);
        exit(1);
    }
    if ($state['installed'] && !$force) {
        echo 'Island Loop is already installed in `' . DB_NAME . '` (' . $state['users'] . ' users).' . PHP_EOL;
        echo 'Run "php installer.php --force" to reset it back to the demo data.' . PHP_EOL;
        exit(0);
    }
    try {
        $res = il_run_import($sqlFile);
        $t   = il_totals();
        echo 'Installed `' . DB_NAME . '` (' . $res['statements'] . ' statements): '
            . $t['users'] . ' users, ' . $t['destinations'] . ' destinations, '
            . $t['bookings'] . ' bookings, ' . $t['reviews'] . ' reviews.' . PHP_EOL;
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Install failed: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

/* =========================================================================
   Web mode
   ========================================================================= */
if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
    il_render('Invalid database name', '⚠️', 'Configuration', 'Check your database name',
        '<p>The database name <code>' . e(DB_NAME) . '</code> may only contain letters, numbers and underscores.</p>', 500);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$force  = !empty($_GET['force']) || !empty($_POST['force']);
$state  = il_state();

/* 1. MySQL unreachable */
if (!$state['server']) {
    il_render('Database unavailable', '🔌', 'Setup needed', "We can't reach MySQL",
        '<p>Island Loop could not connect to <b>' . e(DB_HOST . ':' . DB_PORT) . '</b> as <b>' . e(DB_USER) . '</b>.</p>'
        . '<ol class="setup-steps">'
        . '<li>Start <b>MySQL / MariaDB</b> in WAMP or XAMPP.</li>'
        . '<li>Check the database settings in <code>includes/config.php</code> (or the <code>ISLANDLOOP_DB_*</code> env variables).</li>'
        . '<li>Reload this page.</li>'
        . '</ol>'
        . ($state['error'] !== '' ? '<p class="muted"><small>' . e($state['error']) . '</small></p>' : '')
        . '<div class="row gap center wrap"><a class="btn" href="' . e(base_url('installer.php')) . '">Try again</a></div>', 503);
}

/* 2. Already installed, no force */
if ($state['installed'] && !$force) {
    il_render('Already installed', '✅', 'All set', 'Island Loop is already installed',
        '<p>The database <b>' . e(DB_NAME) . '</b> already has <b>' . (int) $state['users'] . '</b> user accounts, so the installer is locked.</p>'
        . '<p class="muted">Demo logins: <code>demo@islandloop.lk</code> / <code>Demo@1234</code> · <code>admin@islandloop.lk</code> / <code>Admin@123</code></p>'
        . '<div class="row gap center wrap">'
        . '<a class="btn" href="' . e(base_url('index.php')) . '">Open Island Loop</a>'
        . '<a class="btn ghost" href="' . e(base_url('login.php')) . '">Sign in</a>'
        . '<a class="btn ghost" href="' . e(base_url('admin/index.php')) . '">Admin panel</a>'
        . '</div>'
        . '<p class="muted" style="margin-top:18px"><small>Need a clean demo reset? <a href="' . e(base_url('installer.php?force=1')) . '">Reinstall demo data</a> (asks for confirmation; erases all current data).</small></p>');
}

/* 3. Force reinstall: GET shows a confirmation form */
if ($state['installed'] && $force && $method !== 'POST') {
    il_render('Reinstall demo data', '♻️', 'Danger zone', 'Reset everything to demo data?',
        '<p>This <b>erases all current data</b> in <b>' . e(DB_NAME) . '</b> — users, trips, bookings, reviews, destinations and newsletter sign-ups — and restores the original demo content.</p>'
        . '<form method="post" action="' . e(base_url('installer.php?force=1')) . '" style="margin-top:8px">'
        . csrf_field()
        . '<input type="hidden" name="force" value="1">'
        . '<input type="hidden" name="confirm" value="1">'
        . '<div class="row gap center wrap">'
        . '<button class="btn danger" type="submit">Yes, reset &amp; reinstall</button>'
        . '<a class="btn ghost" href="' . e(base_url('index.php')) . '">Cancel</a>'
        . '</div></form>', 200);
}

/* 4. Force reinstall: POST must carry a valid CSRF token + confirm flag */
if ($state['installed'] && $force && $method === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? '')) {
        il_render('Session expired', '⏳', 'Security check', 'Your session expired',
            '<p>Nothing was changed. Go back, refresh the page and try the reinstall again.</p>'
            . '<div class="row gap center wrap"><a class="btn" href="' . e(base_url('installer.php?force=1')) . '">Back to reinstall</a>'
            . '<a class="btn ghost" href="' . e(base_url('index.php')) . '">Open Island Loop</a></div>', 403);
    }
    if (empty($_POST['confirm'])) {
        il_render('Reinstall cancelled', '👍', 'Nothing changed', 'Reinstall cancelled',
            '<p>No data was touched.</p>'
            . '<div class="row gap center wrap"><a class="btn" href="' . e(base_url('index.php')) . '">Open Island Loop</a></div>');
    }
}

/* 5. Fresh install (GET or POST) or confirmed reinstall → import */
try {
    $res = il_run_import($sqlFile);
    $t   = il_totals();
} catch (Throwable $e) {
    il_render('Install failed', '😕', 'Something went wrong', 'The installer hit a problem',
        '<p>Nothing is broken — fix the issue below and run the installer again.</p>'
        . '<p class="muted"><small>' . e($e->getMessage()) . '</small></p>'
        . '<div class="row gap center wrap"><a class="btn" href="' . e(base_url('installer.php')) . '">Try again</a></div>', 500);
}

il_render('Installed', '🏝️', 'Installation complete', 'Island Loop is ready!',
    '<p>Database <b>' . e(DB_NAME) . '</b> created with <b>' . (int) $t['destinations'] . '</b> destinations, <b>'
    . (int) $t['users'] . '</b> users, <b>' . (int) $t['bookings'] . '</b> bookings and <b>' . (int) $t['reviews'] . '</b> reviews.</p>'
    . '<ol class="setup-steps">'
    . '<li><b>Traveller demo:</b> <code>demo@islandloop.lk</code> / <code>Demo@1234</code></li>'
    . '<li><b>Admin demo:</b> <code>admin@islandloop.lk</code> / <code>Admin@123</code></li>'
    . '<li>Other seeded travellers use <code>kasun@example.com</code> … <code>sofia@example.com</code> with <code>Traveller@123</code>.</li>'
    . '</ol>'
    . '<div class="row gap center wrap">'
    . '<a class="btn" href="' . e(base_url('index.php')) . '">Open Island Loop</a>'
    . '<a class="btn ghost" href="' . e(base_url('login.php')) . '">Sign in</a>'
    . '<a class="btn ghost" href="' . e(base_url('admin/index.php')) . '">Admin panel</a>'
    . '</div>');
