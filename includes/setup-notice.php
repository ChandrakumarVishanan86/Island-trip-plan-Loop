<?php
/** Friendly setup screen shown when the database has not been installed yet. */
if (!defined('APP_NAME')) { exit('Direct access not allowed'); }
http_response_code(503);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Setup needed · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="center-page">
  <main class="glass center-card">
    <div class="big-emoji">🧭</div>
    <p class="eyebrow center">One more step</p>
    <h1>Let's set up Island Loop</h1>
    <p class="muted">The database <b><?= e(DB_NAME) ?></b> is not installed yet (or MySQL is not reachable at <b><?= e(DB_HOST . ':' . DB_PORT) ?></b>).</p>
    <ol class="setup-steps">
      <li>Start <b>MySQL / MariaDB</b> in WAMP or XAMPP.</li>
      <li>Check the credentials in <code>includes/config.php</code> if needed.</li>
      <li>Open the installer — it creates all tables and demo data in one click.</li>
    </ol>
    <div class="row gap center wrap">
      <a class="btn" href="<?= e(base_url('installer.php')) ?>">Run the installer</a>
      <a class="btn ghost" href="<?= e(base_url('installer.php?force=1')) ?>">Reinstall (reset demo data)</a>
    </div>
  </main>
</body>
</html>
