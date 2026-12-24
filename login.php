<?php
/**
 * Island Loop — sign in page (session + CSRF + simple brute-force lockout).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

if (!db_ready()) {
    require __DIR__ . '/includes/setup-notice.php';
    exit;
}

$next = safe_next($_POST['next'] ?? $_GET['next'] ?? '');
if (current_user()) {
    redirect(base_url($next !== '' ? $next : 'dashboard.php'));
}

$errors   = [];
$email    = '';
$lockLeft = 0;
$fails    = $_SESSION['login_fails'] ?? ['count' => 0, 'until' => 0];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $now      = time();

    if (!empty($fails['until']) && (int) $fails['until'] > $now) {
        $lockLeft = (int) $fails['until'] - $now;
        $errors['form'] = 'Too many attempts. Please try again in ' . $lockLeft . ' second' . ($lockLeft === 1 ? '' : 's') . '.';
    } else {
        if (!valid_email($email) || strlen($email) > 160) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($password === '') {
            $errors['password'] = 'Enter your password.';
        }
        if (!$errors) {
            try {
                $st = db()->prepare('SELECT id, name, email, password_hash, role, status FROM users WHERE email = ?');
                $st->execute([$email]);
                $u = $st->fetch();
                if (!$u || !password_verify($password, (string) $u['password_hash'])) {
                    $count = (int) ($fails['count'] ?? 0) + 1;
                    $fails = ['count' => $count, 'until' => $count >= 5 ? $now + 60 : 0];
                    $_SESSION['login_fails'] = $fails;
                    if ($count >= 5) {
                        $lockLeft = 60;
                        $errors['form'] = 'Too many attempts. Please try again in 60 seconds.';
                    } else {
                        $left = 5 - $count;
                        $errors['form'] = 'Incorrect email or password.' . ($left <= 2 ? ' ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left before a short lock.' : '');
                    }
                } elseif ($u['status'] !== 'active') {
                    $errors['form'] = 'This account has been blocked. Contact support if you think this is a mistake.';
                } else {
                    unset($_SESSION['login_fails']);
                    session_regenerate_id(true);
                    $_SESSION['uid'] = (int) $u['id'];
                    $first = preg_split('/\s+/', trim((string) $u['name']))[0] ?? '';
                    flash_set('ok', 'Welcome back, ' . $first . '!');
                    redirect(base_url($next !== '' ? $next : ($u['role'] === 'admin' ? 'admin/index.php' : 'dashboard.php')));
                }
            } catch (Throwable $e) {
                error_log('[IslandLoop login] ' . $e->getMessage());
                $errors['form'] = 'Something went wrong on our side. Please try again.';
            }
        }
    }
}

$flash   = flash_get();
$locked  = $lockLeft > 0;
$joinUrl = base_url('register.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in · Island Loop</title>
<meta name="theme-color" content="#04141f">
<meta name="robots" content="noindex">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='30' fill='%2304141f'/%3E%3Cpath d='M32 10c8 6 12 14 10 24-2 11-8 18-14 20-6-8-10-17-8-27 1-8 5-14 12-17z' fill='%232ee6c0'/%3E%3Ccircle cx='35' cy='30' r='4' fill='%23ffc857'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="auth-page">
<?php require __DIR__ . '/includes/icons.php'; ?>

<main class="auth-wrap">
  <aside class="auth-art" id="authArt" aria-hidden="true">
    <a class="logo" href="<?= e(base_url('index.php')) ?>"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
    <div class="orb-stage">
      <span class="orb-glow"></span>
      <div class="orb-scene" id="orbScene">
        <span class="orb-isle"></span>
        <span class="orb-shadow"></span>
        <span class="orbit t1"><span class="spinner"><i class="orb-ring"></i><i class="orb-pin" aria-hidden="true">📍</i><i class="orb-dot d1"></i></span></span>
        <span class="orbit t2 rev"><span class="spinner"><i class="orb-ring"></i><i class="orb-pin" aria-hidden="true">🏖️</i><i class="orb-dot d2"></i></span></span>
        <span class="orbit t3"><span class="spinner"><i class="orb-ring"></i><i class="orb-pin" aria-hidden="true">🐘</i><i class="orb-dot d3"></i></span></span>
        <span class="orbit t4 rev"><span class="spinner"><i class="orb-ring"></i><i class="orb-pin" aria-hidden="true">🍃</i></span></span>
      </div>
    </div>
    <div class="auth-art-copy">
      <p class="eyebrow"><span class="dot"></span> Welcome back, traveller</p>
      <h2>Your island<br><em>is waiting.</em></h2>
      <p>Sign in to save trips to your account, keep a wishlist, post reviews and follow every booking request from one dashboard.</p>
      <ul class="auth-points">
        <li>🧭 13 destinations on a live 3D map</li>
        <li>💰 Instant rupee estimates, no hidden fees</li>
        <li>🗓️ Day-by-day itineraries you can print</li>
      </ul>
    </div>
    <span class="orb-layer l1"></span>
    <span class="orb-layer l2"></span>
  </aside>

  <section class="auth-panel">
    <div class="auth-card" id="authCard">
      <a class="logo auth-mobile-logo" href="<?= e(base_url('index.php')) ?>"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
      <p class="mini-label">Account access</p>
      <h1>Sign in</h1>
      <p class="auth-sub">New here? <a href="<?= e($joinUrl) ?>">Create a free account</a> — your guest trips come with you.</p>

      <?php if ($flash): ?>
        <div class="auth-flash <?= e($flash['type'] === 'err' ? 'bad' : 'ok') ?>" role="status"><?= e($flash['message']) ?></div>
      <?php endif; ?>
      <?php if (!empty($errors['form'])): ?>
        <div class="auth-flash bad" role="alert" id="formError"<?= $locked ? ' data-lock="' . (int) $lockLeft . '"' : '' ?>><?= e($errors['form']) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('login.php')) ?>" id="loginForm" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="field">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="you@example.com" autocomplete="email" inputmode="email" maxlength="160" required autofocus class="<?= isset($errors['email']) ? 'invalid' : '' ?>">
          <small class="err" id="e-email"><?= e($errors['email'] ?? '') ?></small>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="pw-wrap">
            <input type="password" id="password" name="password" placeholder="Your password" autocomplete="current-password" maxlength="200" required class="<?= isset($errors['password']) ? 'invalid' : '' ?>">
            <button class="pw-toggle" type="button" data-toggle-pw="password" aria-label="Show password" aria-pressed="false">Show</button>
          </div>
          <small class="err" id="e-password"><?= e($errors['password'] ?? '') ?></small>
        </div>
        <button class="btn full lg auth-submit" type="submit" id="loginSubmit"<?= $locked ? ' disabled' : '' ?>>Sign in <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg></button>
      </form>

      <div class="demo-box">
        <p><b>Just exploring?</b> Use a demo account — one click fills the form.</p>
        <div class="demo-btns">
          <button class="demo-btn" type="button" data-demo-email="demo@islandloop.lk" data-demo-pass="Demo@1234">
            <span class="avatar sm" aria-hidden="true">AR</span>
            <span><b>Traveller demo</b><small>demo@islandloop.lk · Demo@1234</small></span>
          </button>
          <button class="demo-btn" type="button" data-demo-email="admin@islandloop.lk" data-demo-pass="Admin@123">
            <span class="avatar sm gold" aria-hidden="true">AD</span>
            <span><b>Admin demo</b><small>admin@islandloop.lk · Admin@123</small></span>
          </button>
        </div>
      </div>

      <p class="auth-foot"><a href="<?= e(base_url('index.php')) ?>">← Back to the island</a></p>
    </div>
  </section>
</main>

<script src="<?= e(base_url('assets/js/auth.js')) ?>" defer></script>
</body>
</html>
