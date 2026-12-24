<?php
/** 403 page (included by require_admin). */
if (!defined('APP_NAME')) { http_response_code(403); exit('Forbidden'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>403 · Admin only — <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="center-page">
  <main class="glass center-card">
    <div class="big-emoji">🔒</div>
    <h1>Admins only</h1>
    <p class="muted">You are signed in, but this area is reserved for the Island Loop team.</p>
    <div class="row gap center">
      <a class="btn" href="<?= e(base_url('index.php')) ?>">Back to the site</a>
      <a class="btn ghost" href="<?= e(base_url('dashboard.php')) ?>">My dashboard</a>
    </div>
  </main>
</body>
</html>
