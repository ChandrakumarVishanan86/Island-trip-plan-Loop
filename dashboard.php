<?php
/**
 * Island Loop — traveller dashboard: overview, trips, bookings, wishlist,
 * my reviews and account settings. All mutations are POST + CSRF (PRG).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/pricing.php';

if (!db_ready()) {
    require __DIR__ . '/includes/setup-notice.php';
    exit;
}

$user = require_login('dashboard.php');
$pdo  = db();
$uid  = (int) $user['id'];
$today = date('Y-m-d');

/* ------------------------------------------------------------------ actions */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'profile') {
        $name  = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $errs  = [];
        if (mb_strlen($name) < 2) {
            $errs[] = 'Name needs at least 2 characters.';
        } elseif (mb_strlen($name) > 80) {
            $errs[] = 'Keep your name under 80 characters.';
        }
        if (!valid_email($email) || strlen($email) > 160) {
            $errs[] = 'Enter a valid email address.';
        }
        if (!$errs) {
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $st->execute([$email, $uid]);
            if ($st->fetchColumn()) {
                $errs[] = 'That email is already used by another account.';
            }
        }
        if ($errs) {
            flash_set('err', implode(' ', $errs));
        } else {
            $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email, $uid]);
            flash_set('ok', 'Profile updated.');
        }
        redirect(base_url('dashboard.php#settings'));
    }

    if ($action === 'password') {
        $cur  = (string) ($_POST['current_password'] ?? '');
        $new  = (string) ($_POST['new_password'] ?? '');
        $conf = (string) ($_POST['confirm_password'] ?? '');
        $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$uid]);
        $hash = (string) $st->fetchColumn();
        $err = '';
        if (!password_verify($cur, $hash)) {
            $err = 'Your current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $err = 'New password needs at least 8 characters.';
        } elseif (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $err = 'New password needs at least one letter and one number.';
        } elseif ($new !== $conf) {
            $err = 'The new passwords do not match.';
        }
        if ($err !== '') {
            flash_set('err', $err);
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash_set('ok', 'Password changed. Use it next time you sign in.');
        }
        redirect(base_url('dashboard.php#settings'));
    }

    if ($action === 'delete_trip') {
        $id = (int) ($_POST['id'] ?? 0);
        if (trip_owned($id, $uid)) {
            $pdo->prepare('DELETE FROM trips WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            flash_set('ok', 'Trip deleted.');
        }
        redirect(base_url('dashboard.php#trips'));
    }

    if ($action === 'cancel_booking') {
        $id = (int) ($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        $row = $st->fetch();
        $msg = 'Booking not found.';
        if ($row) {
            $b = booking_cast($row);
            if (!in_array($b['status'], ['pending', 'confirmed'], true)) {
                $msg = 'This booking can no longer be cancelled (' . $b['status'] . ').';
            } elseif ($b['start_date'] < $today) {
                $msg = 'This trip has already started, so it cannot be cancelled online. Contact us instead.';
                flash_set('err', $msg);
                redirect(base_url('dashboard.php#bookings'));
            } else {
                $pdo->prepare("UPDATE bookings SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
                flash_set('ok', 'Booking ' . $b['ref'] . ' cancelled.');
                redirect(base_url('dashboard.php#bookings'));
            }
        }
        flash_set('err', $msg);
        redirect(base_url('dashboard.php#bookings'));
    }

    if ($action === 'remove_favorite') {
        $destId = (int) ($_POST['destination_id'] ?? 0);
        $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND destination_id = ?')->execute([$uid, $destId]);
        flash_set('ok', 'Removed from your wishlist.');
        redirect(base_url('dashboard.php#wishlist'));
    }

    if ($action === 'delete_review') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM reviews WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        flash_set('ok', 'Review deleted.');
        redirect(base_url('dashboard.php#reviews'));
    }

    redirect(base_url('dashboard.php'));
}

/* ------------------------------------------------------------------- data */
$flash    = flash_get();
$trips    = trips_for_user($uid);
$bookings = bookings_for_user($uid);
$favIds   = user_favorite_ids($uid);
$favs     = $favIds ? destinations_in_order($favIds) : [];

$tripBooking = [];
foreach ($bookings as $b) {
    if ($b['trip_id'] !== null && !isset($tripBooking[$b['trip_id']])) {
        $tripBooking[$b['trip_id']] = $b;
    }
}

$st = $pdo->prepare("SELECT r.*, d.name AS destination_name, d.icon AS destination_icon
                     FROM reviews r JOIN destinations d ON d.id = r.destination_id
                     WHERE r.user_id = ? ORDER BY r.created_at DESC, r.id DESC");
$st->execute([$uid]);
$myReviews = $st->fetchAll();

$upcoming = null;
$totalValue = 0;
foreach ($bookings as $b) {
    if ($b['status'] !== 'cancelled') {
        $totalValue += $b['total'];
    }
    if (in_array($b['status'], ['pending', 'confirmed'], true) && $b['start_date'] >= $today) {
        if ($upcoming === null || $b['start_date'] < $upcoming['start_date']) {
            $upcoming = $b;
        }
    }
}
$daysTo = $upcoming ? (int) floor((strtotime($upcoming['start_date']) - strtotime($today)) / 86400) : null;
$first  = preg_split('/\s+/', trim((string) $user['name']))[0] ?? '';
$flashOk = $flash && $flash['type'] !== 'err';

$subnavActive = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>My dashboard · Island Loop</title>
<meta name="theme-color" content="#04141f">
<meta name="robots" content="noindex">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='30' fill='%2304141f'/%3E%3Cpath d='M32 10c8 6 12 14 10 24-2 11-8 18-14 20-6-8-10-17-8-27 1-8 5-14 12-17z' fill='%232ee6c0'/%3E%3Ccircle cx='35' cy='30' r='4' fill='%23ffc857'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="inner-page">
<?php require __DIR__ . '/includes/icons.php'; ?>
<?php require __DIR__ . '/includes/site-nav.php'; ?>

<main class="dash">
  <section class="dash-hero">
    <div class="dash-hero-copy">
      <p class="eyebrow"><span class="dot"></span> Traveller dashboard</p>
      <h1>Ayubowan, <?= e($first) ?> <span class="wave" aria-hidden="true">👋</span></h1>
      <p class="sub" style="text-align:left;margin:0">Your trips, booking requests, wishlist and reviews — all in one place.</p>
    </div>
    <div class="dash-hero-actions">
      <a class="btn" href="<?= e(base_url('index.php#plan')) ?>">Plan a new trip <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg></a>
      <a class="btn ghost" href="<?= e(base_url('index.php#places')) ?>">Browse places</a>
    </div>
    <span class="dash-hero-ring r1" aria-hidden="true"></span>
    <span class="dash-hero-ring r2" aria-hidden="true"></span>
  </section>

  <nav class="dash-tabs" id="dashTabs" aria-label="Dashboard sections">
    <a href="#overview" class="on">Overview</a>
    <a href="#trips">Trips <span class="pill"><?= count($trips) ?></span></a>
    <a href="#bookings">Bookings <span class="pill"><?= count($bookings) ?></span></a>
    <a href="#wishlist">Wishlist <span class="pill"><?= count($favs) ?></span></a>
    <a href="#reviews">Reviews <span class="pill"><?= count($myReviews) ?></span></a>
    <a href="#settings">Settings</a>
  </nav>

  <!-- ============================== OVERVIEW ============================== -->
  <section id="overview" class="dash-sec">
    <div class="dash-stats">
      <div class="dstat"><small>Saved trips</small><b><?= count($trips) ?></b><span><?= $trips ? 'Latest: ' . e($trips[0]['title']) : 'Start your first loop' ?></span></div>
      <div class="dstat"><small>Booking requests</small><b><?= count($bookings) ?></b><span><?= e(format_rs($totalValue)) ?> active value</span></div>
      <div class="dstat"><small>Wishlist</small><b><?= count($favs) ?></b><span>Places you love</span></div>
      <div class="dstat"><small>Your reviews</small><b><?= count($myReviews) ?></b><span>Thanks for sharing!</span></div>
    </div>

    <div class="dash-next">
      <?php if ($upcoming):
        $m = booking_status_meta($upcoming['status']);
        $routeNames = array_map(static fn($r) => ($r['icon'] ?? '📍') . ' ' . $r['name'], $upcoming['route']);
      ?>
        <div class="dn-copy">
          <p class="mini-label">Your next adventure</p>
          <h3><?= e(implode(' → ', $routeNames)) ?></h3>
          <p class="muted">Starts <?= e(nice_date($upcoming['start_date'])) ?> · <?= (int) $upcoming['travellers'] ?> traveller<?= $upcoming['travellers'] === 1 ? '' : 's' ?> · <?= (int) $upcoming['nights'] ?> night<?= $upcoming['nights'] === 1 ? '' : 's' ?> · <?= e($upcoming['style_label']) ?></p>
          <div class="row gap wrap" style="margin-top:.7rem">
            <span class="badge <?= e($m[1]) ?>"><?= e($m[0]) ?> · <?= e($upcoming['ref']) ?></span>
            <span class="badge soft"><?= e(format_rs($upcoming['total'])) ?> estimate</span>
          </div>
        </div>
        <div class="dn-count">
          <b><?= $daysTo === 0 ? 'Today!' : $daysTo ?></b>
          <span><?= $daysTo === 0 ? 'Enjoy the island' : ($daysTo === 1 ? 'day to go' : 'days to go') ?></span>
          <a class="btn sm" href="<?= e(base_url('itinerary.php?token=' . $upcoming['share_token'])) ?>">View itinerary</a>
        </div>
      <?php else: ?>
        <div class="dn-copy">
          <p class="mini-label">Your next adventure</p>
          <h3>No upcoming trip yet</h3>
          <p class="muted">Spin the 3D island, pick four or five places and send a booking request — it only takes a couple of minutes.</p>
        </div>
        <div class="dn-count">
          <b>🧭</b>
          <a class="btn sm" href="<?= e(base_url('index.php#plan')) ?>">Start planning</a>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- ============================== TRIPS ============================== -->
  <section id="trips" class="dash-sec">
    <div class="dash-sec-head">
      <div>
        <h2>Saved trips</h2>
        <p class="muted">Built in the planner and synced to your account. Open one to keep editing.</p>
      </div>
      <a class="btn sm teal" href="<?= e(base_url('index.php#plan')) ?>">+ New trip</a>
    </div>
    <?php if (!$trips): ?>
      <div class="empty">No saved trips yet. Head to the planner, add a few places and it will save automatically.</div>
    <?php else: ?>
      <div class="trip-cards">
        <?php foreach ($trips as $t):
          $dests = destinations_in_order($t['stops']);
          $est   = compute_estimate($dests, $t['travellers'], $t['style'], $t['addons'], $t['start_date'] ?: null);
          $bk    = $tripBooking[$t['id']] ?? null;
          $names = array_map(static fn($d) => $d['icon'] . ' ' . $d['name'], $dests);
        ?>
          <article class="trip-card">
            <div class="trip-card-head">
              <div>
                <h3><?= e($t['title']) ?></h3>
                <p class="trip-route"><?= $names ? e(implode(' → ', $names)) : 'No stops yet' ?></p>
              </div>
              <?php if ($bk): $m = booking_status_meta($bk['status']); ?>
                <span class="badge <?= e($m[1]) ?>"><?= e($m[0]) ?> · <?= e($bk['ref']) ?></span>
              <?php else: ?>
                <span class="badge soft">Draft</span>
              <?php endif; ?>
            </div>
            <div class="trip-facts">
              <span><small>Start</small><b><?= e(nice_date($t['start_date'], 'Flexible')) ?></b></span>
              <span><small>Stops</small><b><?= count($dests) ?></b></span>
              <span><small>Nights</small><b><?= $est['nights'] ?></b></span>
              <span><small>Style</small><b><?= e($est['style_label']) ?></b></span>
              <span><small>Estimate</small><b class="gold"><?= e(format_rs($est['total'])) ?></b></span>
            </div>
            <div class="trip-card-actions">
              <a class="btn sm" href="<?= e(base_url('index.php?trip=' . (int) $t['id'] . '#plan')) ?>">Open in planner</a>
              <?php if ($bk): ?><a class="btn ghost sm" href="<?= e(base_url('itinerary.php?trip=' . (int) $t['id'])) ?>">Itinerary</a><?php endif; ?>
              <form method="post" action="<?= e(base_url('dashboard.php')) ?>#trips" data-confirm="Delete “<?= e($t['title']) ?>”? Booking requests already sent stay on your dashboard." data-confirm-ok="Delete trip" data-danger="1">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_trip">
                <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                <button class="btn ghost sm" type="submit">Delete</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- ============================== BOOKINGS ============================== -->
  <section id="bookings" class="dash-sec">
    <div class="dash-sec-head">
      <div>
        <h2>Booking requests</h2>
        <p class="muted">We confirm availability by email within 24 hours. Pending and confirmed trips can be cancelled before the start date.</p>
      </div>
    </div>
    <?php if (!$bookings): ?>
      <div class="empty">No booking requests yet. Save a trip in the planner and hit “Save &amp; request trip”.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tbl">
          <thead>
            <tr><th>Ref</th><th>Route</th><th>Start</th><th class="num">Travellers</th><th class="num">Estimate</th><th>Status</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $b):
              $m = booking_status_meta($b['status']);
              $rNames = array_map(static fn($r) => ($r['icon'] ?? '📍') . ' ' . $r['name'], $b['route']);
              $canCancel = in_array($b['status'], ['pending', 'confirmed'], true) && $b['start_date'] >= $today;
            ?>
              <tr>
                <td data-label="Ref"><b class="mono"><?= e($b['ref']) ?></b><small>Requested <?= e(nice_date($b['created_at'] ?? null, '—')) ?></small></td>
                <td data-label="Route">
                  <b><?= e(implode(' → ', $rNames)) ?></b>
                  <small><?= (int) $b['nights'] ?> night<?= $b['nights'] === 1 ? '' : 's' ?> · <?= e($b['style_label']) ?> · <?= (int) $b['distance_km'] ?> km</small>
                  <?php if ($b['admin_note'] !== ''): ?><small class="bk-note">💬 <?= e($b['admin_note']) ?></small><?php endif; ?>
                </td>
                <td data-label="Start"><?= e(nice_date($b['start_date'])) ?></td>
                <td data-label="Travellers" class="num"><?= (int) $b['travellers'] ?></td>
                <td data-label="Estimate" class="num"><b class="gold"><?= e(format_rs($b['total'])) ?></b></td>
                <td data-label="Status"><span class="badge <?= e($m[1]) ?>"><?= e($m[0]) ?></span></td>
                <td data-label="" class="tbl-actions">
                  <a class="btn ghost sm" href="<?= e(base_url('itinerary.php?token=' . $b['share_token'])) ?>">Itinerary</a>
                  <?php if ($canCancel): ?>
                    <form method="post" action="<?= e(base_url('dashboard.php')) ?>#bookings" data-confirm="Cancel booking <?= e($b['ref']) ?>? Your trip draft stays saved so you can rebook new dates." data-confirm-ok="Cancel booking" data-danger="1">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel_booking">
                      <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                      <button class="btn ghost sm danger-text" type="submit">Cancel</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <!-- ============================== WISHLIST ============================== -->
  <section id="wishlist" class="dash-sec">
    <div class="dash-sec-head">
      <div>
        <h2>Wishlist</h2>
        <p class="muted">Places you tapped the heart on. Turn any of them into a fresh trip in one click.</p>
      </div>
      <a class="btn ghost sm" href="<?= e(base_url('index.php#places')) ?>">Find more places</a>
    </div>
    <?php if (!$favs): ?>
      <div class="empty">Your wishlist is empty. Tap the ♥ on any place card to keep it here.</div>
    <?php else: ?>
      <div class="wish-grid">
        <?php foreach ($favs as $d): ?>
          <article class="wish-card">
            <span class="wish-icon" style="--tone:<?= e($d['color']) ?>" aria-hidden="true"><?= $d['icon'] ?></span>
            <div class="wish-main">
              <span class="badge"><?= e($d['type']) ?></span>
              <h3><?= e($d['name']) ?></h3>
              <p><?= e($d['short_desc']) ?></p>
              <div class="rating"><?= stars_html((float) $d['rating']) ?><b><?= $d['rating'] > 0 ? e(number_format((float) $d['rating'], 1)) : 'New' ?></b><small>(<?= (int) $d['review_count'] ?>)</small></div>
            </div>
            <div class="wish-actions">
              <a class="btn sm" href="<?= e(base_url('index.php?stops=' . (int) $d['id'] . '#plan')) ?>">Plan a trip here</a>
              <form method="post" action="<?= e(base_url('dashboard.php')) ?>#wishlist">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_favorite">
                <input type="hidden" name="destination_id" value="<?= (int) $d['id'] ?>">
                <button class="btn ghost sm" type="submit">Remove</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- ============================== REVIEWS ============================== -->
  <section id="reviews" class="dash-sec">
    <div class="dash-sec-head">
      <div>
        <h2>My reviews</h2>
        <p class="muted">You can edit a review any time from the place card in Explore — or delete it here.</p>
      </div>
    </div>
    <?php if (!$myReviews): ?>
      <div class="empty">You have not written a review yet. Open any place and share what you loved.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Place</th><th>Rating</th><th>Review</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($myReviews as $r):
              $status = $r['status'] === 'approved' ? ['Published', 'ok'] : ['Hidden by moderator', 'bad'];
            ?>
              <tr>
                <td data-label="Place"><b><?= $r['destination_icon'] ?> <?= e($r['destination_name']) ?></b><small><?= e(date('j M Y', strtotime((string) $r['created_at']))) ?></small></td>
                <td data-label="Rating"><span class="rating"><?= stars_html((float) $r['rating']) ?><b><?= (int) $r['rating'] ?></b></span></td>
                <td data-label="Review" class="review-cell"><?php if ($r['title'] !== ''): ?><b><?= e($r['title']) ?></b><?php endif; ?><span><?= e($r['body']) ?></span></td>
                <td data-label="Status"><span class="badge <?= e($status[1]) ?>"><?= e($status[0]) ?></span></td>
                <td data-label="" class="tbl-actions">
                  <form method="post" action="<?= e(base_url('dashboard.php')) ?>#reviews" data-confirm="Delete your review of <?= e($r['destination_name']) ?>?" data-confirm-ok="Delete review" data-danger="1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_review">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button class="btn ghost sm danger-text" type="submit">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <!-- ============================== SETTINGS ============================== -->
  <section id="settings" class="dash-sec">
    <div class="dash-sec-head">
      <div>
        <h2>Account settings</h2>
        <p class="muted">Member since <?= e(nice_date($user['created_at'] ?? null, '—')) ?> · <?= e($user['role'] === 'admin' ? 'Administrator' : 'Traveller') ?></p>
      </div>
    </div>
    <div class="dash-forms">
      <form class="box" method="post" action="<?= e(base_url('dashboard.php')) ?>#settings" novalidate>
        <h3>Profile</h3>
        <p class="muted small" style="margin-bottom:1rem">Your name is shown next to reviews you post.</p>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="profile">
        <div class="field" style="margin-bottom:.8rem">
          <label for="setName">Full name</label>
          <input type="text" id="setName" name="name" value="<?= e($user['name']) ?>" maxlength="80" autocomplete="name" required>
        </div>
        <div class="field" style="margin-bottom:1rem">
          <label for="setEmail">Email address</label>
          <input type="email" id="setEmail" name="email" value="<?= e($user['email']) ?>" maxlength="160" autocomplete="email" required>
        </div>
        <button class="btn" type="submit">Save profile</button>
      </form>

      <form class="box" method="post" action="<?= e(base_url('dashboard.php')) ?>#settings" novalidate>
        <h3>Change password</h3>
        <p class="muted small" style="margin-bottom:1rem">Use at least 8 characters with a letter and a number.</p>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="field" style="margin-bottom:.8rem">
          <label for="curPw">Current password</label>
          <div class="pw-wrap">
            <input type="password" id="curPw" name="current_password" autocomplete="current-password" required>
            <button class="pw-toggle" type="button" data-toggle-pw="curPw" aria-label="Show password">Show</button>
          </div>
        </div>
        <div class="field" style="margin-bottom:.8rem">
          <label for="newPw">New password</label>
          <div class="pw-wrap">
            <input type="password" id="newPw" name="new_password" autocomplete="new-password" minlength="8" required>
            <button class="pw-toggle" type="button" data-toggle-pw="newPw" aria-label="Show password">Show</button>
          </div>
        </div>
        <div class="field" style="margin-bottom:1rem">
          <label for="confPw">Confirm new password</label>
          <div class="pw-wrap">
            <input type="password" id="confPw" name="confirm_password" autocomplete="new-password" minlength="8" required>
            <button class="pw-toggle" type="button" data-toggle-pw="confPw" aria-label="Show password">Show</button>
          </div>
        </div>
        <button class="btn teal" type="submit">Update password</button>
      </form>
    </div>
  </section>
</main>

<?php require __DIR__ . '/includes/site-footer.php'; ?>

<div class="flash-toast<?= $flash ? ' on ' . ($flashOk ? 'ok' : 'bad') : '' ?>" id="flashToast" role="status">
  <?= $flash ? e($flash['message']) : '' ?>
</div>

<script src="<?= e(base_url('assets/js/dash.js')) ?>" defer></script>
</body>
</html>
