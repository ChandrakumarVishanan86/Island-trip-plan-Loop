<?php
/**
 * Island Loop admin — layout header.
 * Expects: $page (index|destinations|bookings|users|reviews), $pageTitle, optional $pageSub.
 */
if (!defined('APP_NAME')) { exit('Direct access not allowed'); }
$pdo = db();
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn();
$hiddenReviews = (int) $pdo->query("SELECT COUNT(*) FROM reviews WHERE status = 'hidden'")->fetchColumn();
$flash = $flash ?? flash_get();
$page = $page ?? 'index';
$pageTitle = $pageTitle ?? 'Admin';
$pageSub = $pageSub ?? '';
$nav = [
    'index'        => ['index.php', '📊', 'Dashboard', 0],
    'destinations' => ['destinations.php', '🏝️', 'Destinations', 0],
    'bookings'     => ['bookings.php', '🧾', 'Bookings', $pendingCount],
    'users'        => ['users.php', '👥', 'Users', 0],
    'reviews'      => ['reviews.php', '⭐', 'Reviews', $hiddenReviews],
];
$adminFirst = preg_split('/\s+/', trim((string) $admin['name']))[0] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle) ?> · Admin · Island Loop</title>
<meta name="theme-color" content="#04141f">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='30' fill='%2304141f'/%3E%3Cpath d='M32 10c8 6 12 14 10 24-2 11-8 18-14 20-6-8-10-17-8-27 1-8 5-14 12-17z' fill='%232ee6c0'/%3E%3Ccircle cx='35' cy='30' r='4' fill='%23ffc857'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
<link rel="stylesheet" href="<?= e(base_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
<?php require __DIR__ . '/../includes/icons.php'; ?>
<div class="admin-scrim" id="adminScrim"></div>
<div class="admin-shell">
  <aside class="admin-side" id="adminSide" aria-label="Admin navigation">
    <a class="logo" href="<?= e(base_url('admin/index.php')) ?>"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
    <p class="admin-tag">Admin panel</p>
    <nav class="admin-nav">
      <?php foreach ($nav as $key => [$href, $ic, $label, $badge]): ?>
        <a href="<?= e(base_url('admin/' . $href)) ?>"<?= $page === $key ? ' class="on" aria-current="page"' : '' ?>>
          <span class="an-ic" aria-hidden="true"><?= $ic ?></span><?= e($label) ?>
          <?php if ($badge > 0): ?><span class="pill" title="<?= $key === 'bookings' ? 'Pending bookings' : 'Hidden reviews' ?>"><?= (int) $badge ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-side-foot">
      <a href="<?= e(base_url('index.php')) ?>" target="_blank" rel="noopener"><span class="an-ic" aria-hidden="true">↗</span>View site</a>
      <a href="<?= e(base_url('dashboard.php')) ?>"><span class="an-ic" aria-hidden="true">👤</span>My dashboard</a>
      <form method="post" action="<?= e(base_url('logout.php')) ?>">
        <?= csrf_field() ?>
        <button type="submit"><span class="an-ic" aria-hidden="true">⎋</span>Sign out</button>
      </form>
    </div>
  </aside>

  <div class="admin-main">
    <header class="admin-top">
      <button class="admin-burger" id="adminBurger" type="button" aria-label="Toggle admin menu" aria-controls="adminSide" aria-expanded="false"><span></span><span></span><span></span></button>
      <div class="admin-title">
        <h1><?= e($pageTitle) ?></h1>
        <?php if ($pageSub !== ''): ?><p><?= e($pageSub) ?></p><?php endif; ?>
      </div>
      <div class="admin-user">
        <span class="avatar" aria-hidden="true"><?= e(user_initials((string) $admin['name'])) ?></span>
        <div><b><?= e($adminFirst) ?></b><small><?= e($admin['email']) ?></small></div>
      </div>
    </header>

    <main class="admin-content">
      <?php if ($flash): ?>
        <div class="admin-flash <?= $flash['type'] === 'err' ? 'bad' : 'ok' ?>" role="status">
          <span><?= $flash['type'] === 'err' ? '⚠️' : '✅' ?></span> <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>
