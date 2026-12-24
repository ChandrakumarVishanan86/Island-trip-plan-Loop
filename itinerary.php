<?php
/**
 * Island Loop — day-by-day itinerary.
 *   itinerary.php?token=<32 hex>  → public share link for a booking request
 *   itinerary.php?trip=<id>       → owner view of a saved trip (booking snapshot if one exists)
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

$viewer = current_user();
$navUser = $viewer;
$today  = date('Y-m-d');

$token     = trim((string) ($_GET['token'] ?? ''));
$tripParam = (int) ($_GET['trip'] ?? 0);

$notFound = '';
$booking  = null;   // booking row (cast) when we render a requested trip
$trip     = null;   // owned trip row (cast) for ?trip=
$isOwner  = false;
$mode     = '';

if ($token !== '') {
    $mode    = 'token';
    $booking = booking_by_token($token);
    if (!$booking) {
        $notFound = 'That itinerary link is not valid any more. Double-check the link, or open the trip from your dashboard.';
    } else {
        $isOwner = $viewer && $booking['user_id'] !== null && (int) $booking['user_id'] === (int) $viewer['id'];
    }
} elseif ($tripParam > 0) {
    $mode = 'trip';
    if (!$viewer) {
        redirect(base_url('login.php?next=' . rawurlencode('itinerary.php?trip=' . $tripParam)));
    }
    $trip = trip_owned($tripParam, (int) $viewer['id']);
    if (!$trip) {
        $notFound = 'We could not find that trip in your account. It may have been deleted.';
    } else {
        $isOwner = true;
        $st = db()->prepare('SELECT * FROM bookings WHERE trip_id = ? AND user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
        $st->execute([$tripParam, (int) $viewer['id']]);
        $row = $st->fetch();
        if ($row) {
            $booking = booking_cast($row);
        }
    }
} else {
    $notFound = 'Choose a booking request or trip to view its itinerary.';
}

/* ------------------------------------------------------------- build view */
$sheet = null;
if ($notFound === '' && $booking) {
    $route       = $booking['route'];
    $startDate   = $booking['start_date'];
    $travellers  = (int) $booking['travellers'];
    $styleLabel  = $booking['style_label'];
    $addons      = $booking['addons'];
    $nights      = (int) $booking['nights'];
    $daysCount   = $nights > 0 ? $nights + 1 : 0;
    $rooms       = (int) ceil($travellers / 2);
    $vehicles    = (int) ceil($travellers / 4);
    $costs = [
        'stay'       => (int) $booking['stay_cost'],
        'activities' => (int) $booking['activities_cost'],
        'transport'  => (int) $booking['transport_cost'],
        'addons'     => (int) $booking['addons_cost'],
        'fee'        => (int) $booking['service_fee'],
        'total'      => (int) $booking['total'],
        'distance'   => (int) $booking['distance_km'],
    ];
    $title = 'Trip to ' . ($route[0]['name'] ?? 'Sri Lanka');
    $customer = [
        'name'  => $booking['name'],
        'email' => $booking['email'],
        'phone' => $booking['phone'],
        'notes' => $booking['notes'],
    ];
    $isDraft = false;
    $sheet = [
        'ref'        => $booking['ref'],
        'status'     => $booking['status'],
        'admin_note' => $booking['admin_note'] ?? '',
        'share'      => base_url('itinerary.php?token=' . $booking['share_token']),
        'requested'  => $booking['created_at'] ?? null,
    ];
} elseif ($notFound === '' && $trip) {
    $route      = destinations_in_order($trip['stops'], true);
    $startDate  = $trip['start_date'];
    $travellers = (int) $trip['travellers'];
    $addons     = $trip['addons'];
    $est        = compute_estimate($route, $travellers, $trip['style'], $addons, $startDate);
    $styleLabel = $est['style_label'];
    $nights     = (int) $est['nights'];
    $daysCount  = (int) $est['days'];
    $rooms      = (int) $est['rooms'];
    $vehicles   = (int) $est['vehicles'];
    $costs = [
        'stay'       => (int) $est['stay_cost'],
        'activities' => (int) $est['activities_cost'],
        'transport'  => (int) $est['transport_cost'],
        'addons'     => (int) $est['addons_cost'],
        'fee'        => (int) $est['service_fee'],
        'total'      => (int) $est['total'],
        'distance'   => (int) $est['distance_km'],
    ];
    $title    = $trip['title'];
    $customer = [
        'name'  => (string) $viewer['name'],
        'email' => (string) $viewer['email'],
        'phone' => '',
        'notes' => '',
    ];
    $isDraft = $route && !$booking;
    $sheet = [
        'ref'        => '',
        'status'     => 'draft',
        'admin_note' => '',
        'share'      => '',
        'requested'  => null,
    ];
}

if ($notFound === '') {
    $addonLines = [];
    $addonSum = 0;
    foreach ($addons as $key) {
        if (!isset(ADDONS[$key])) {
            continue;
        }
        $a   = ADDONS[$key];
        $qty = $a['per'] === 'booking' ? 1 : ($a['per'] === 'traveller' ? $travellers : $daysCount);
        $amt = $a['price'] * $qty;
        $addonSum += $amt;
        $addonLines[] = ['label' => $a['label'], 'blurb' => $a['blurb'], 'qty' => $qty, 'per' => $a['per'], 'unit' => $a['price'], 'amount' => $amt];
    }
    $subtotal  = $costs['total'] - $costs['fee'];
    $perPerson = $travellers > 0 ? (int) round($costs['total'] / $travellers) : 0;
    $days      = build_itinerary($route, $startDate);
    $routeIcons = array_map(static fn($r) => ($r['icon'] ?? '📍') . ' ' . $r['name'], $route);
    $isPublic  = !$isOwner && ($viewer === null || $viewer['role'] !== 'admin');
}

if ($notFound === '') {
    $statusMeta = $sheet['status'] === 'draft' ? ['Draft', 'soft'] : booking_status_meta($sheet['status']);
    $pageTitle  = $title . ' · Itinerary · Island Loop';
} else {
    http_response_code(404);
    $pageTitle = 'Itinerary not found · Island Loop';
}
$subnavActive = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="theme-color" content="#04141f">
<meta name="robots" content="noindex">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='30' fill='%2304141f'/%3E%3Cpath d='M32 10c8 6 12 14 10 24-2 11-8 18-14 20-6-8-10-17-8-27 1-8 5-14 12-17z' fill='%232ee6c0'/%3E%3Ccircle cx='35' cy='30' r='4' fill='%23ffc857'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="inner-page itin-body">
<?php require __DIR__ . '/includes/icons.php'; ?>
<div class="no-print"><?php require __DIR__ . '/includes/site-nav.php'; ?></div>

<?php if ($notFound !== '') : ?>
  <main class="itin-missing">
    <div class="glass center-card">
      <div class="big-emoji">🗺️</div>
      <p class="eyebrow center">Itinerary unavailable</p>
      <h1>We couldn't open that itinerary</h1>
      <p><?= e($notFound) ?></p>
      <div class="row gap center wrap">
        <a class="btn" href="<?= e(base_url($viewer ? 'dashboard.php' : 'index.php')) ?>"><?= $viewer ? 'Go to dashboard' : 'Back to the island' ?></a>
        <a class="btn ghost" href="<?= e(base_url('index.php#plan')) ?>">Open the planner</a>
      </div>
    </div>
  </main>
<?php else : ?>

<main class="itin-page">
  <div class="itin-toolbar no-print">
    <a class="btn ghost sm" href="<?= e(base_url($viewer ? 'dashboard.php' : 'index.php')) ?>">← <?= $viewer ? 'Dashboard' : 'Back to the island' ?></a>
    <div class="row gap wrap">
      <?php if ($mode === 'trip' && !$isDraft): ?>
        <a class="btn sm" href="<?= e(base_url('index.php?trip=' . (int) $trip['id'] . '#plan')) ?>">Edit in planner</a>
      <?php elseif ($isDraft): ?>
        <a class="btn sm" href="<?= e(base_url('index.php?trip=' . (int) $trip['id'] . '#plan')) ?>">Continue planning</a>
      <?php endif; ?>
      <?php if ($sheet['share'] !== ''): ?>
        <button class="btn ghost sm" type="button" id="copyShare" data-url="<?= e((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $sheet['share']) ?>">Copy share link</button>
      <?php endif; ?>
      <button class="btn sm teal" type="button" id="printBtn"><svg class="ic" aria-hidden="true"><use href="#i-print"/></svg> Print / Save PDF</button>
    </div>
  </div>

  <article class="itin-sheet" id="sheet">
    <header class="itin-hero">
      <span class="itin-stamp" aria-hidden="true">
        <span class="stamp-ring"></span>
        <span class="stamp-isle"></span>
        <span class="stamp-dot"></span>
      </span>
      <div class="itin-hero-top">
        <span class="badge">Day-by-day itinerary</span>
        <span class="badge <?= e($statusMeta[1]) ?>"><?= e($statusMeta[0]) ?><?= $sheet['ref'] ? ' · ' . e($sheet['ref']) : '' ?></span>
        <?php if ($sheet['requested']): ?><span class="badge soft">Requested <?= e(nice_date($sheet['requested'], '—')) ?></span><?php endif; ?>
      </div>
      <h1><?= e($title) ?></h1>
      <p class="itin-lead">
        <?= count($route) ?> stop<?= count($route) === 1 ? '' : 's' ?> ·
        <?= $nights ?> night<?= $nights === 1 ? '' : 's' ?> ·
        <?= $daysCount ?> day<?= $daysCount === 1 ? '' : 's' ?> ·
        <?= e($styleLabel) ?> ·
        prepared for <?= e($customer['name']) ?>
      </p>
      <div class="itin-route-strip">
        <?php foreach ($routeIcons as $i => $label): ?>
          <?php if ($i > 0): ?><span class="sep" aria-hidden="true">→</span><?php endif; ?>
          <span class="stop-pill"><?= e($label) ?></span>
        <?php endforeach; ?>
      </div>
      <div class="itin-meta">
        <div><small>Start date</small><b><?= e(nice_date($startDate, 'Flexible')) ?></b></div>
        <div><small>Days / nights</small><b><?= $daysCount ?> / <?= $nights ?></b></div>
        <div><small>Travellers</small><b><?= $travellers ?></b></div>
        <div><small>Total estimate</small><b class="gold"><?= e(format_rs($costs['total'])) ?></b></div>
        <div><small>Per person</small><b><?= e(format_rs($perPerson)) ?></b></div>
      </div>
    </header>

    <?php if ($isDraft): ?>
      <div class="itin-note no-print">
        <b>This is still a draft.</b> Send a booking request from the planner and we’ll confirm availability by email within 24 hours. Prices below are live estimates.
      </div>
    <?php elseif ($sheet['admin_note'] !== ''): ?>
      <div class="itin-note">
        <b>A note from our team:</b> <?= e($sheet['admin_note']) ?>
      </div>
    <?php endif; ?>

    <section class="itin-days">
      <div class="itin-sec-head">
        <h2>Day by day</h2>
        <span class="muted small"><?= count($days) ?> day<?= count($days) === 1 ? '' : 's' ?> planned</span>
      </div>
      <ol class="day-list">
        <?php foreach ($days as $i => $d): ?>
          <li class="day-card<?= $d['night'] ? '' : ' departure' ?>" style="--i:<?= (int) $i ?>">
            <span class="day-num"><small>Day</small><?= (int) $d['day'] ?></span>
            <div class="day-body">
              <div class="day-head">
                <h3><em aria-hidden="true"><?= $d['icon'] ?></em> <?= e($d['title']) ?></h3>
                <?php if ($d['date']): ?><span class="day-date"><?= e($d['date']) ?></span><?php endif; ?>
              </div>
              <p><?= e($d['note']) ?></p>
              <?php if (!empty($d['highlights'])): ?>
                <div class="hl-chips">
                  <?php foreach ($d['highlights'] as $h): ?><span>✦ <?= e($h) ?></span><?php endforeach; ?>
                </div>
              <?php endif; ?>
              <span class="day-stay"><?= $d['night'] ? '🛏️ Overnight in ' . e($d['stop']) : '🧳 Check-out & departure' ?></span>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section class="itin-grid">
      <div class="itin-break">
        <div class="itin-sec-head"><h2>Price breakdown</h2><span class="muted small">All amounts in LKR</span></div>
        <div class="break-table">
          <div class="break-row"><span>Stay <small><?= $nights ?> night<?= $nights === 1 ? '' : 's' ?> × <?= $rooms ?> room<?= $rooms === 1 ? '' : 's' ?> · <?= e($styleLabel) ?></small></span><b><?= e(format_rs($costs['stay'])) ?></b></div>
          <div class="break-row"><span>Activities <small><?= $travellers ?> traveller<?= $travellers === 1 ? '' : 's' ?></small></span><b><?= e(format_rs($costs['activities'])) ?></b></div>
          <div class="break-row"><span>Transport <small><?= (int) $costs['distance'] ?> km · <?= $vehicles ?> vehicle<?= $vehicles === 1 ? '' : 's' ?></small></span><b><?= e(format_rs($costs['transport'])) ?></b></div>
          <div class="break-row"><span>Add-ons <small><?= count($addonLines) ?> selected</small></span><b><?= e(format_rs($costs['addons'])) ?></b></div>
          <div class="break-row"><span>Subtotal</span><b><?= e(format_rs($subtotal)) ?></b></div>
          <div class="break-row"><span>Service fee <small>3% of subtotal</small></span><b><?= e(format_rs($costs['fee'])) ?></b></div>
          <div class="break-row total"><span>Total estimate</span><b><?= e(format_rs($costs['total'])) ?></b></div>
        </div>
        <?php if ($addonLines): ?>
          <div class="itin-addons">
            <h4>Included add-ons</h4>
            <?php foreach ($addonLines as $a): ?>
              <div class="itin-addon">
                <span><b><?= e($a['label']) ?></b><small><?= e($a['blurb']) ?> · <?= e(format_rs($a['unit'])) ?> × <?= (int) $a['qty'] ?></small></span>
                <b><?= e(format_rs($a['amount'])) ?></b>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <p class="itin-disclaimer">Estimates include stays, activities, private transport, chosen add-ons and our 3% service fee. No payment is taken online — we confirm the final quote by email before anything is charged.</p>
      </div>

      <aside class="itin-side">
        <div class="side-card">
          <h2>Traveller details</h2>
          <dl class="itin-dl">
            <div><dt>Lead traveller</dt><dd><?= e($customer['name']) ?></dd></div>
            <?php if (!$isPublic): ?>
              <div><dt>Email</dt><dd><?= e($customer['email']) ?></dd></div>
              <?php if ($customer['phone'] !== ''): ?><div><dt>Phone</dt><dd><?= e($customer['phone']) ?></dd></div><?php endif; ?>
              <?php if ($customer['notes'] !== ''): ?><div><dt>Notes</dt><dd><?= e($customer['notes']) ?></dd></div><?php endif; ?>
            <?php else: ?>
              <div><dt>Contact</dt><dd>Hidden on shared links — <a href="<?= e(base_url('login.php?next=' . rawurlencode('itinerary.php?token=' . $token))) ?>">sign in</a> as the trip owner to see full details.</dd></div>
            <?php endif; ?>
          </dl>
        </div>
        <div class="side-card">
          <h2>Good to know</h2>
          <ul class="itin-tips">
            <li>📩 We reply to every request within 24 hours.</li>
            <li>🗓️ Pending and confirmed bookings can be cancelled free of charge before the start date from your dashboard.</li>
            <li>🚗 Transport covers a private air-conditioned vehicle with fuel and driver.</li>
            <li>🌦️ Monsoon season varies by coast — your final plan is adjusted to the dates.</li>
          </ul>
        </div>
        <div class="side-card side-help">
          <h2>Questions?</h2>
          <p class="muted small">Reply to your confirmation email or write to <a href="mailto:<?= e(APP_EMAIL) ?>"><?= e(APP_EMAIL) ?></a> and mention <?= $sheet['ref'] ? 'booking <b>' . e($sheet['ref']) . '</b>' : 'your trip name' ?>.</p>
        </div>
      </aside>
    </section>

    <footer class="itin-foot">
      <span class="logo"><i class="logo-mark">◈</i>Island<span>Loop</span></span>
      <span>Made with 🌴 in Sri Lanka · Built by chandrakumarvishanan</span>
    </footer>
  </article>
</main>

<div class="flash-toast" id="flashToast" role="status"></div>

<script>
(function () {
  var printBtn = document.getElementById('printBtn');
  if (printBtn) printBtn.addEventListener('click', function () { window.print(); });
  var copyBtn = document.getElementById('copyShare');
  var toast = document.getElementById('flashToast');
  function say(msg, bad) {
    if (!toast) return;
    toast.textContent = msg;
    toast.className = 'flash-toast on ' + (bad ? 'bad' : 'ok');
    clearTimeout(say.t);
    say.t = setTimeout(function () { toast.classList.remove('on'); }, 3200);
  }
  if (copyBtn) copyBtn.addEventListener('click', function () {
    var url = copyBtn.dataset.url;
    var done = function (ok) { say(ok ? 'Itinerary link copied — share it with your travel crew!' : url, !ok); };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(url).then(function () { done(true); }, function () {
        try { var ta = document.createElement('textarea'); ta.value = url; document.body.appendChild(ta); ta.select(); var ok = document.execCommand('copy'); ta.remove(); done(ok); } catch (e) { done(false); }
      });
    } else {
      try { var ta = document.createElement('textarea'); ta.value = url; document.body.appendChild(ta); ta.select(); var ok = document.execCommand('copy'); ta.remove(); done(ok); } catch (e) { done(false); }
    }
  });
  // staggered day-card entrance
  var cards = document.querySelectorAll('.day-card');
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if ('IntersectionObserver' in window && !reduced) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
    }, { threshold: .12 });
    cards.forEach(function (c, i) { c.classList.add('anim'); io.observe(c); });
  }
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/site-footer.php'; ?>
</body>
</html>
