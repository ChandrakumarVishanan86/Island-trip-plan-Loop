<?php
/**
 * Shared top bar for inner pages (dashboard, itinerary).
 * Uses $navUser (falls back to the signed-in user) and optional $subnavActive.
 */
if (!defined('APP_NAME')) { exit('Direct access not allowed'); }
$navUser = $navUser ?? current_user();
$subnavActive = $subnavActive ?? '';
$navFirst = $navUser ? (preg_split('/\s+/', trim((string) $navUser['name']))[0] ?? '') : '';
?>
<header class="subnav" id="subnav">
  <a class="logo" href="<?= e(base_url('index.php')) ?>" aria-label="Island Loop home"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
  <nav class="subnav-links" aria-label="Secondary">
    <?php if ($navUser): ?>
      <a href="<?= e(base_url('dashboard.php')) ?>"<?= $subnavActive === 'dashboard' ? ' class="on" aria-current="page"' : '' ?>>Dashboard</a>
      <a href="<?= e(base_url('index.php#plan')) ?>">Planner</a>
      <a href="<?= e(base_url('index.php#places')) ?>">Places</a>
      <?php if ($navUser['role'] === 'admin'): ?><a href="<?= e(base_url('admin/index.php')) ?>"<?= $subnavActive === 'admin' ? ' class="on" aria-current="page"' : '' ?>>Admin</a><?php endif; ?>
    <?php else: ?>
      <a href="<?= e(base_url('index.php#explore')) ?>">Explore 3D</a>
      <a href="<?= e(base_url('index.php#places')) ?>">Places</a>
      <a href="<?= e(base_url('index.php#faq')) ?>">FAQ</a>
    <?php endif; ?>
  </nav>
  <div class="subnav-actions">
    <?php if ($navUser): ?>
      <a class="user-btn static" href="<?= e(base_url('dashboard.php')) ?>" title="Your dashboard">
        <span class="avatar"><?= e(user_initials((string) $navUser['name'])) ?></span><span class="uname"><?= e($navFirst) ?></span>
      </a>
      <form method="post" action="<?= e(base_url('logout.php')) ?>"><?= csrf_field() ?><button class="btn ghost sm" type="submit">Sign out</button></form>
    <?php else: ?>
      <a class="btn ghost sm" href="<?= e(base_url('login.php')) ?>">Sign in</a>
      <a class="btn sm" href="<?= e(base_url('register.php')) ?>">Join free</a>
    <?php endif; ?>
  </div>
</header>
