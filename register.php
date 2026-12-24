<?php
/**
 * Island Loop — create a free account.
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

$errors = [];
$name   = '';
$email  = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    $name     = trim((string) ($_POST['name'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');

    if (mb_strlen($name) < 2) {
        $errors['name'] = 'Tell us your name (at least 2 characters).';
    } elseif (mb_strlen($name) > 80) {
        $errors['name'] = 'Keep your name under 80 characters.';
    }
    if (!valid_email($email) || strlen($email) > 160) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters for your password.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors['password'] = 'Include at least one letter and one number.';
    } elseif (strlen($password) > 200) {
        $errors['password'] = 'That password is too long.';
    }
    if ($confirm === '') {
        $errors['confirm'] = 'Type your password again to confirm it.';
    } elseif ($password !== '' && !hash_equals($password, $confirm)) {
        $errors['confirm'] = 'The two passwords do not match.';
    }

    if (!$errors) {
        try {
            $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $st->execute([$email]);
            if ($st->fetchColumn()) {
                $errors['email'] = 'An account with this email already exists. Try signing in instead.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                db()->prepare("INSERT INTO users (name, email, password_hash, role, status, created_at) VALUES (?, ?, ?, 'user', 'active', NOW())")
                    ->execute([$name, $email, $hash]);
                $uid = (int) db()->lastInsertId();

                session_regenerate_id(true);
                $_SESSION['uid'] = $uid;
                $first = preg_split('/\s+/', trim($name))[0] ?? $name;
                flash_set('ok', 'Welcome to Island Loop, ' . $first . '! Your account is ready.');
                redirect(base_url($next !== '' ? $next : 'dashboard.php'));
            }
        } catch (Throwable $e) {
            error_log('[IslandLoop register] ' . $e->getMessage());
            $errors['form'] = 'We could not create your account right now. Please try again.';
        }
    }
}

$flash   = flash_get();
$loginUrl = base_url('login.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create account · Island Loop</title>
<meta name="theme-color" content="#04141f">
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
      <p class="eyebrow"><span class="dot"></span> Join Island Loop free</p>
      <h2>Build a loop<br><em>you'll remember.</em></h2>
      <p>One free account keeps your trips, wishlist, reviews and booking requests together — on any device, whenever inspiration strikes.</p>
      <ul class="auth-points">
        <li>💾 Unlimited drafts saved to your account</li>
        <li>⭐ Reviews that help other travellers</li>
        <li>📩 Booking updates from our team</li>
      </ul>
    </div>
    <span class="orb-layer l1"></span>
    <span class="orb-layer l2"></span>
  </aside>

  <section class="auth-panel">
    <div class="auth-card" id="authCard">
      <a class="logo auth-mobile-logo" href="<?= e(base_url('index.php')) ?>"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
      <p class="mini-label">Free account</p>
      <h1>Create your account</h1>
      <p class="auth-sub">Already a member? <a href="<?= e($loginUrl) ?>">Sign in instead</a>.</p>

      <?php if ($flash): ?>
        <div class="auth-flash <?= e($flash['type'] === 'err' ? 'bad' : 'ok') ?>" role="status"><?= e($flash['message']) ?></div>
      <?php endif; ?>
      <?php if (!empty($errors['form'])): ?>
        <div class="auth-flash bad" role="alert"><?= e($errors['form']) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('register.php')) ?>" id="registerForm" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="field">
          <label for="name">Full name</label>
          <input type="text" id="name" name="name" value="<?= e($name) ?>" placeholder="e.g. Nimal Perera" autocomplete="name" maxlength="80" required autofocus class="<?= isset($errors['name']) ? 'invalid' : '' ?>">
          <small class="err" id="e-name"><?= e($errors['name'] ?? '') ?></small>
        </div>
        <div class="field">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="you@example.com" autocomplete="email" inputmode="email" maxlength="160" required class="<?= isset($errors['email']) ? 'invalid' : '' ?>">
          <small class="err" id="e-email"><?= e($errors['email'] ?? '') ?></small>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="pw-wrap">
            <input type="password" id="password" name="password" placeholder="At least 8 characters, letters + numbers" autocomplete="new-password" maxlength="200" required class="<?= isset($errors['password']) ? 'invalid' : '' ?>">
            <button class="pw-toggle" type="button" data-toggle-pw="password" aria-label="Show password" aria-pressed="false">Show</button>
          </div>
          <div class="pw-meter" id="pwMeter" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
          <small class="pw-hint" id="pwHint">Use 8+ characters with a letter and a number.</small>
          <small class="err" id="e-password"><?= e($errors['password'] ?? '') ?></small>
        </div>
        <div class="field">
          <label for="confirm">Confirm password</label>
          <div class="pw-wrap">
            <input type="password" id="confirm" name="confirm" placeholder="Repeat your password" autocomplete="new-password" maxlength="200" required class="<?= isset($errors['confirm']) ? 'invalid' : '' ?>">
            <button class="pw-toggle" type="button" data-toggle-pw="confirm" aria-label="Show password confirmation" aria-pressed="false">Show</button>
          </div>
          <small class="err" id="e-confirm"><?= e($errors['confirm'] ?? '') ?></small>
        </div>
        <button class="btn full lg auth-submit" type="submit" id="registerSubmit">Create free account <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg></button>
      </form>

      <p class="auth-fine">By joining you agree to our friendly-house-rules demo policy: this is a portfolio project, so please don't enter real payment details anywhere.</p>
      <p class="auth-foot"><a href="<?= e(base_url('index.php')) ?>">← Back to the island</a></p>
    </div>
  </section>
</main>

<script src="<?= e(base_url('assets/js/auth.js')) ?>" defer></script>
</body>
</html>
