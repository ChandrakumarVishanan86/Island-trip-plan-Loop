<?php
/**
 * Island Loop — home page: 3D island, highlights wheel, places, planner, stories, FAQ.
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

$user   = current_user();
$dests  = destinations_all(true);
$favIds = $user ? user_favorite_ids($user['id']) : [];
foreach ($dests as &$d) {
    $d['fav'] = in_array($d['id'], $favIds, true);
}
unset($d);

$trips    = $user ? trips_for_user($user['id']) : [];
$stats    = landing_stats();
$stories  = latest_reviews(6);
$featured = array_values(array_filter($dests, static fn($d) => $d['featured']));
if (count($featured) < 3) {
    $featured = array_slice($dests, 0, 6);
}
if (count($featured) > 6) {
    $featured = array_slice($featured, 0, 6);
}
$types = array_values(array_unique(array_column($dests, 'type')));

$config = [
    'stayStyles'     => STAY_STYLES,
    'addons'         => ADDONS,
    'transportRate'  => TRANSPORT_RATE,
    'serviceFeeRate' => SERVICE_FEE_RATE,
    'maxTravellers'  => MAX_TRAVELLERS,
    'maxStops'       => MAX_STOPS,
    'maxTrips'       => MAX_TRIPS_PER_USER,
];
$boot = [
    'user'         => $user ? [
        'id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'],
        'role' => $user['role'], 'initials' => user_initials($user['name']),
    ] : null,
    'destinations' => $dests,
    'trips'        => $trips,
    'config'       => $config,
    'csrf'         => csrf_token(),
    'base'         => base_url(''),
    'api'          => base_url('api'),
    'today'        => date('Y-m-d'),
];
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$first = $user ? preg_split('/\s+/', trim($user['name']))[0] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Island Loop · Plan your Sri Lanka trip in 3D</title>
<meta name="description" content="Spin a 3D map of Sri Lanka, pick destinations, get an instant rupee estimate and request your trip — with day-by-day itineraries and traveller reviews.">
<meta name="theme-color" content="#04141f">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='30' fill='%2304141f'/%3E%3Cpath d='M32 10c8 6 12 14 10 24-2 11-8 18-14 20-6-8-10-17-8-27 1-8 5-14 12-17z' fill='%232ee6c0'/%3E%3Ccircle cx='35' cy='30' r='4' fill='%23ffc857'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
<script>window.__IL__ = <?= json_encode($boot, $jsonFlags) ?>;</script>
</head>
<body class="home">

<?php require __DIR__ . '/includes/icons.php'; ?>

<div id="preloader" aria-hidden="true">
  <div class="pre-globe"><span></span></div>
  <div class="pre-logo">Island<span>Loop</span></div>
  <p>Warming up the island…</p>
</div>

<div class="scroll-progress" id="scrollProgress" aria-hidden="true"></div>

<header class="nav" id="nav">
  <a class="logo" href="#hero" aria-label="Island Loop home"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
  <nav class="nav-links" id="navLinks" aria-label="Primary">
    <a href="#explore">Explore 3D</a>
    <a href="#places">Places</a>
    <a href="#plan">Planner</a>
    <a href="#stories">Stories</a>
    <a href="#faq">FAQ</a>
    <div class="nav-mobile-only">
      <button class="btn ghost sm" type="button" data-open-trips>My trips</button>
      <?php if ($user): ?>
        <a class="btn ghost sm" href="<?= e(base_url('dashboard.php')) ?>">Dashboard</a>
        <?php if ($user['role'] === 'admin'): ?><a class="btn ghost sm" href="<?= e(base_url('admin/index.php')) ?>">Admin</a><?php endif; ?>
        <form method="post" action="<?= e(base_url('logout.php')) ?>"><?= csrf_field() ?><button class="btn sm" type="submit">Sign out</button></form>
      <?php else: ?>
        <a class="btn ghost sm" href="<?= e(base_url('login.php')) ?>">Sign in</a>
        <a class="btn sm" href="<?= e(base_url('register.php')) ?>">Join free</a>
      <?php endif; ?>
    </div>
  </nav>
  <div class="nav-actions">
    <button class="btn ghost sm trips-btn" id="tripsBtn" type="button" data-open-trips>
      <svg class="ic" aria-hidden="true"><use href="#i-pin"/></svg><span>My trips</span><span class="pill" id="tripCount">0</span>
    </button>
    <?php if ($user): ?>
      <div class="user-chip" id="userChip">
        <button class="user-btn" type="button" aria-haspopup="true" aria-expanded="false">
          <span class="avatar"><?= e(user_initials($user['name'])) ?></span><span class="uname"><?= e($first) ?></span><span class="caret">▾</span>
        </button>
        <div class="user-menu" role="menu">
          <div class="um-head"><b><?= e($user['name']) ?></b><small><?= e($user['email']) ?></small></div>
          <a role="menuitem" href="<?= e(base_url('dashboard.php')) ?>">My dashboard</a>
          <?php if ($user['role'] === 'admin'): ?><a role="menuitem" href="<?= e(base_url('admin/index.php')) ?>">Admin panel</a><?php endif; ?>
          <form method="post" action="<?= e(base_url('logout.php')) ?>"><?= csrf_field() ?><button role="menuitem" type="submit">Sign out</button></form>
        </div>
      </div>
    <?php else: ?>
      <a class="btn ghost sm hide-sm" href="<?= e(base_url('login.php')) ?>">Sign in</a>
      <a class="btn sm hide-sm" href="<?= e(base_url('register.php')) ?>">Join free</a>
    <?php endif; ?>
    <button class="menu-btn" id="menuBtn" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="navLinks"><span></span><span></span><span></span></button>
  </div>
</header>

<main>
  <!-- ============================== HERO ============================== -->
  <section id="hero">
    <div class="hero-bg" aria-hidden="true"><span class="orb o1"></span><span class="orb o2"></span><span class="orb o3"></span></div>
    <div class="hero-copy">
      <p class="eyebrow"><span class="dot"></span> Sri Lanka · trip planner · live 3D</p>
      <h1>Sri Lanka,<br><em>in full 3D</em></h1>
      <p class="lead">Spin the island, tap a glowing pin and build a route that fits your dates and budget. Live estimates, saved trips, real booking requests and day-by-day itineraries — all in one place.</p>
      <div class="hero-cta">
        <a class="btn lg" href="#plan">Plan my trip <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg></a>
        <a class="btn ghost lg" href="#places">Explore places</a>
      </div>
      <ul class="hero-points">
        <li><b><?= (int) $stats['destinations'] ?></b> handpicked destinations</li>
        <li><b>Instant</b> rupee estimate</li>
        <li><b>Shareable</b> day-by-day itinerary</li>
      </ul>
    </div>

    <div class="globe" id="globeWrap" data-theme="dusk">
      <canvas id="isle" aria-label="Interactive 3D map of Sri Lanka with destination pins"></canvas>
      <div class="pin-labels" id="pinLabels" aria-hidden="true"></div>
      <div class="globe-hud">
        <span class="glass-chip" id="globeChip"><svg class="ic" aria-hidden="true"><use href="#i-pin"/></svg> <?= count($dests) ?> places · 3D terrain</span>
        <div class="globe-btns">
          <button class="glass-btn" id="btnRotate" type="button" aria-pressed="true" title="Toggle auto-rotate">⟳ <span>Auto-rotate</span></button>
          <button class="glass-btn" id="btnTheme" type="button" title="Switch dusk / daylight lighting">☾ <span>Dusk</span></button>
          <button class="glass-btn" id="btnReset" type="button" title="Reset camera">⌖ <span>Reset</span></button>
        </div>
      </div>
      <div class="globe-fallback" id="globeFallback" hidden></div>
      <div class="globe-mini" id="heroMini">
        <div class="gm-left">
          <small>Your route</small>
          <strong id="heroRoute">Tap a pin to start your loop</strong>
        </div>
        <div class="gm-right">
          <small id="heroMeta">0 stops · 0 nights</small>
          <b id="heroTotal">Rs. 0</b>
        </div>
      </div>
      <p class="hint">Drag to orbit · scroll or pinch to zoom · tap a pin</p>
    </div>
  </section>

  <!-- ============================== TICKER ============================== -->
  <div class="ticker" aria-hidden="true"><div class="ticker-track" id="tickerTrack"></div></div>

  <!-- ============================== STATS ============================== -->
  <section class="stats" aria-label="Island Loop in numbers">
    <div class="stat rv"><b data-count="<?= (int) $stats['destinations'] ?>">0</b><span>Destinations on the map</span></div>
    <div class="stat rv"><b data-count="<?= e((string) $stats['rating']) ?>" data-decimals="1">0</b><span>Average traveller rating</span></div>
    <div class="stat rv"><b data-count="<?= (int) $stats['travellers'] ?>">0</b><span>Travellers on board</span></div>
    <div class="stat rv"><b data-count="<?= (int) $stats['bookings'] ?>">0</b><span>Trips requested</span></div>
  </section>

  <!-- ============================== HIGHLIGHTS WHEEL ============================== -->
  <section id="explore">
    <div class="sec-head rv">
      <p class="eyebrow center">Highlights</p>
      <h2>Six favourites on a <em>3D wheel</em></h2>
      <p class="sub">Drag, swipe or use the arrows — tap the front card to open the place.</p>
    </div>
    <div class="ring-stage rv">
      <div class="ring-glow" aria-hidden="true"></div>
      <div class="ring-wrap" id="ringWrap">
        <div class="ring" id="ring">
          <?php foreach ($featured as $i => $d): ?>
          <button class="slide" type="button" data-view="<?= (int) $d['id'] ?>" style="background:linear-gradient(165deg, <?= e($d['color']) ?> 0%, #072230 84%)">
            <span class="s-icon" aria-hidden="true"><?= $d['icon'] ?></span>
            <span class="badge light"><?= e($d['type']) ?></span>
            <h3><?= e($d['name']) ?></h3>
            <p><?= e($d['short_desc']) ?></p>
            <span class="s-more">Tap to explore →</span>
          </button>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="ring-floor" aria-hidden="true"></div>
    </div>
    <div class="ring-nav">
      <button class="round" id="prev" type="button" aria-label="Previous highlight">←</button>
      <div class="dots" id="ringDots" role="tablist" aria-label="Highlights"></div>
      <button class="round" id="next" type="button" aria-label="Next highlight">→</button>
    </div>
  </section>

  <!-- ============================== PLACES ============================== -->
  <section id="places">
    <div class="sec-head rv">
      <p class="eyebrow center">Destinations</p>
      <h2>Places to go</h2>
      <p class="sub">Search, filter and add stops to your trip. Ratings are calculated live from traveller reviews.</p>
    </div>
    <div class="toolbar rv">
      <label class="search">
        <svg class="ic" aria-hidden="true"><use href="#i-search"/></svg>
        <input id="q" type="search" placeholder="Search places — try “Ella”, “whale” or “fort”" aria-label="Search places" autocomplete="off">
      </label>
      <div class="select-wrap">
        <select id="sort" aria-label="Sort places">
          <option value="recommended">Sort: Recommended</option>
          <option value="rating">Top rated first</option>
          <option value="cost-asc">Activities: low to high</option>
          <option value="nights-desc">Longest suggested stay</option>
          <option value="name">Name A–Z</option>
        </select>
      </div>
    </div>
    <div class="filters rv">
      <div class="chips" id="chips" role="group" aria-label="Filter by type"></div>
      <label class="fav-toggle" id="favToggleWrap" hidden>
        <input type="checkbox" id="favOnly"><span>♥ Favourites only</span>
      </label>
    </div>
    <div class="grid" id="grid"></div>
    <p class="empty" id="gridEmpty" hidden>No places match your search. Try another keyword or clear the filters.</p>
    <noscript><p class="empty">Enable JavaScript to browse, plan and book trips.</p></noscript>
  </section>

  <!-- ============================== PLANNER ============================== -->
  <section id="plan">
    <div class="sec-head rv">
      <p class="eyebrow center">Trip planner</p>
      <h2>Build your route, <em>see the price</em></h2>
      <p class="sub">Add stops, reorder them, and watch the 3D map, estimate and day-by-day plan update live.</p>
    </div>
    <div class="planner">
      <!-- Route -->
      <div class="box route-box rv">
        <div class="box-head">
          <div><p class="mini-label">Step 1</p><h3>Your route</h3></div>
          <div class="box-tools">
            <button class="chip-btn" id="newTripBtn" type="button" title="Start a new trip">+ New trip</button>
            <button class="chip-btn" id="shareTripBtn" type="button" title="Copy a link to this route">⇗ Share</button>
          </div>
        </div>
        <div class="trip-title-row">
          <input id="tripTitle" class="trip-title-input" maxlength="80" placeholder="Name this trip" aria-label="Trip name">
          <select id="tripSelect" class="trip-select" aria-label="Switch saved trip" hidden></select>
        </div>
        <div id="stops" class="stops"></div>
        <div class="route-foot">
          <span id="routeFacts" class="route-facts">No stops yet</span>
          <button class="btn ghost sm" id="browseBtn" type="button">+ Add places</button>
        </div>
        <div class="itin-preview" id="itinPreview" hidden>
          <h4>Day-by-day preview</h4>
          <div id="itinList" class="itin-list"></div>
        </div>
      </div>

      <!-- Estimate + booking -->
      <div class="box book-box rv">
        <div class="box-head">
          <div><p class="mini-label">Step 2</p><h3>Estimate &amp; request</h3></div>
          <span class="badge soft" id="saveState">Saved</span>
        </div>

        <div class="flip" id="flipCard" tabindex="0" role="button" aria-label="Flip to see the cost breakdown">
          <div class="flip-inner">
            <div class="flip-face flip-front">
              <small>Estimated total</small>
              <b class="flip-total" id="estTotal">Rs. 0</b>
              <span class="flip-sub" id="estPer">Add stops to see your estimate</span>
              <div class="flip-facts">
                <span><b id="estStops">0</b>stops</span>
                <span><b id="estNights">0</b>nights</span>
                <span><b id="estKm">0</b>km</span>
                <span><b id="estDays">0</b>days</span>
              </div>
              <em class="flip-hint">Tap to see the cost breakdown ↻</em>
            </div>
            <div class="flip-face flip-back">
              <div class="break-row"><span>Stay <small id="brkStayMeta"></small></span><b id="brkStay">Rs. 0</b></div>
              <div class="break-row"><span>Activities</span><b id="brkAct">Rs. 0</b></div>
              <div class="break-row"><span>Transport <small id="brkKmMeta"></small></span><b id="brkTrans">Rs. 0</b></div>
              <div class="break-row"><span>Add-ons</span><b id="brkAddons">Rs. 0</b></div>
              <div class="break-row"><span>Service fee (3%)</span><b id="brkFee">Rs. 0</b></div>
              <div class="break-row total"><span>Total</span><b id="brkTotal">Rs. 0</b></div>
              <em class="flip-hint">Tap to flip back ↻</em>
            </div>
          </div>
        </div>

        <form id="bookForm" novalidate>
          <div class="form-grid">
            <div class="field">
              <label for="travellers">Travellers</label>
              <input id="travellers" type="number" min="1" max="<?= (int) MAX_TRAVELLERS ?>" value="2" inputmode="numeric">
              <small class="err" id="e-travellers"></small>
            </div>
            <div class="field">
              <label for="style">Stay style</label>
              <select id="style">
                <?php foreach (STAY_STYLES as $key => $s): ?>
                <option value="<?= e($key) ?>" <?= $key === 'comfort' ? 'selected' : '' ?>><?= e($s['label']) ?> · <?= e(format_rs($s['rate'])) ?>/night</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field span2">
              <label for="date">Start date</label>
              <input id="date" type="date" min="<?= e(date('Y-m-d')) ?>">
              <small class="err" id="e-date"></small>
            </div>
          </div>

          <fieldset class="addons">
            <legend>Extras</legend>
            <div id="addonList" class="addon-list"></div>
          </fieldset>

          <div class="guest-note" id="guestNote" <?= $user ? 'hidden' : '' ?>>
            You are planning as a guest — your draft is saved in this browser. <a href="<?= e(base_url('login.php?next=' . rawurlencode('index.php?book=1#plan'))) ?>">Sign in</a> or <a href="<?= e(base_url('register.php?next=' . rawurlencode('index.php?book=1#plan'))) ?>">create a free account</a> when you are ready to save and request the trip.
          </div>

          <div class="form-grid">
            <div class="field">
              <label for="bname">Full name</label>
              <input id="bname" autocomplete="name" value="<?= e($user['name'] ?? '') ?>" placeholder="Your name">
              <small class="err" id="e-name"></small>
            </div>
            <div class="field">
              <label for="bemail">Email</label>
              <input id="bemail" type="email" autocomplete="email" value="<?= e($user['email'] ?? '') ?>" placeholder="you@example.com">
              <small class="err" id="e-email"></small>
            </div>
            <div class="field">
              <label for="bphone">Phone <span class="opt">(optional)</span></label>
              <input id="bphone" autocomplete="tel" placeholder="+94 77 123 4567">
              <small class="err" id="e-phone"></small>
            </div>
            <div class="field">
              <label for="bnotes">Notes <span class="opt">(optional)</span></label>
              <input id="bnotes" maxlength="500" placeholder="Diet, accessibility, celebrations…">
              <small class="err" id="e-notes"></small>
            </div>
          </div>
          <p class="fine">No payment is taken online. We check availability and confirm by email within 24 hours.</p>
          <button class="btn lg full" type="submit" id="bookSubmit"><span id="bookSubmitLabel">Save &amp; request trip</span> <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg></button>
        </form>
      </div>
    </div>
  </section>

  <!-- ============================== STORIES ============================== -->
  <section id="stories">
    <div class="sec-head rv">
      <p class="eyebrow center">Traveller stories</p>
      <h2>Real notes from the road</h2>
      <p class="sub" id="storiesSub">Fresh reviews from travellers who just got back.</p>
    </div>
    <div class="stories" id="storiesGrid">
      <?php foreach ($stories as $r): ?>
      <article class="story rv in">
        <div class="stars" aria-label="<?= (int) $r['rating'] ?> out of 5 stars"><?= stars_html((float) $r['rating']) ?></div>
        <h3>“<?= e($r['title'] !== '' ? $r['title'] : 'Traveller note') ?>”</h3>
        <p><?= e($r['body']) ?></p>
        <footer>
          <span class="avatar sm" aria-hidden="true"><?= e($r['initials']) ?></span>
          <span><b><?= e($r['name']) ?></b><small><?= $r['destination_icon'] ?> <?= e($r['destination_name']) ?> · <?= e(date('M Y', strtotime($r['created_at']))) ?></small></span>
        </footer>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ============================== FAQ ============================== -->
  <section id="faq">
    <div class="sec-head rv">
      <p class="eyebrow center">Good to know</p>
      <h2>Questions, answered</h2>
      <p class="sub">Everything to check before you loop the island.</p>
    </div>
    <div class="faq rv">
      <details open>
        <summary>When is a good time to visit?</summary>
        <p>The west and south coasts (Colombo, Galle, Mirissa) are usually best from December to April, while the east coast (Trincomalee) shines from May to September. The central hills around Ella and Nuwara Eliya are lovely year-round — just pack a light jacket.</p>
      </details>
      <details>
        <summary>Do I need a visa?</summary>
        <p>Most visitors need an ETA or tourist visa. Rules change from time to time, so always check the official Sri Lanka immigration website before booking flights.</p>
      </details>
      <details>
        <summary>How are the estimates calculated?</summary>
        <p>Stay cost = nights × nightly rate for your chosen style × rooms (two travellers per room). Activities are per person, transport is about Rs. 110 per km per vehicle for up to four travellers, add-ons are itemised, and a 3% service fee is added on top. Flip the estimate card to see every line.</p>
      </details>
      <details>
        <summary>How do bookings work?</summary>
        <p>Create a free account, build a route, pick a start date and send the request. It arrives as “Pending”, our team confirms availability (usually within 24 hours) and you pay the operator directly — no card details are taken on this site.</p>
      </details>
      <details>
        <summary>Can I change or cancel a trip later?</summary>
        <p>Yes. Saved trips can be edited any time from the planner, and pending or confirmed bookings can be cancelled from your dashboard before the start date. Your day-by-day itinerary updates with the route.</p>
      </details>
      <details>
        <summary>Are the prices final?</summary>
        <p>No. They are realistic sample estimates in Sri Lankan rupees (LKR) for planning. Final quotes depend on season, availability and the exact hotels chosen.</p>
      </details>
    </div>
  </section>

  <!-- ============================== CTA ============================== -->
  <section class="cta-band-wrap">
    <div class="cta-band rv">
      <div>
        <p class="eyebrow"><span class="dot"></span> Ready when you are</p>
        <h2>Your Sri Lanka loop is <em>three clicks away</em></h2>
        <p class="sub">Pick your pins, save the trip and send the request — we will take it from there.</p>
      </div>
      <div class="cta-actions">
        <a class="btn lg" href="#plan">Start planning <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg></a>
        <button class="btn ghost lg" type="button" data-open-trips>View my trips</button>
      </div>
    </div>
  </section>
</main>

<!-- ============================== FOOTER ============================== -->
<footer class="site-footer">
  <div class="foot-grid">
    <div class="foot-brand">
      <a class="logo" href="#hero"><i class="logo-mark">◈</i>Island<span>Loop</span></a>
      <p>Plan, price and request a Sri Lankan loop in one place — with a 3D island that makes route-building fun.</p>
      <p class="foot-small">Made for travellers who like maps, mountains and mangosteens.</p>
    </div>
    <div>
      <h4>Explore</h4>
      <a href="#explore">Highlights wheel</a>
      <a href="#places">All destinations</a>
      <a href="#plan">Trip planner</a>
      <a href="#stories">Traveller stories</a>
      <a href="#faq">FAQ</a>
    </div>
    <div>
      <h4>Account</h4>
      <?php if ($user): ?>
        <a href="<?= e(base_url('dashboard.php')) ?>">My dashboard</a>
        <a href="<?= e(base_url('index.php#plan')) ?>">Open planner</a>
        <?php if ($user['role'] === 'admin'): ?><a href="<?= e(base_url('admin/index.php')) ?>">Admin panel</a><?php endif; ?>
      <?php else: ?>
        <a href="<?= e(base_url('login.php')) ?>">Sign in</a>
        <a href="<?= e(base_url('register.php')) ?>">Create account</a>
        <a href="<?= e(base_url('login.php')) ?>">Demo traveller login</a>
      <?php endif; ?>
      <button class="link-btn" type="button" data-open-trips>My trips</button>
    </div>
    <div class="foot-news">
      <h4>Island dispatch</h4>
      <p>One email a month: new routes, festivals and monsoon tips.</p>
      <form id="newsForm" class="news-form" novalidate>
        <input id="newsEmail" type="email" placeholder="you@example.com" aria-label="Email address" autocomplete="email">
        <button class="btn sm" type="submit">Subscribe</button>
      </form>
      <small id="newsMsg" class="news-msg" role="status"></small>
    </div>
  </div>
  <div class="foot-bottom">
    <span>© <?= date('Y') ?> Island Loop · Built by chandrakumarvishanan</span>
    <span>Demo system · Estimates in LKR · Live weather by Open-Meteo</span>
  </div>
</footer>

<!-- ============================== DIALOG + TOAST ============================== -->
<dialog class="dlg" id="dlg" aria-labelledby="dlgTitle">
  <div class="dlg-scroll">
    <button class="x" id="dlgClose" type="button" aria-label="Close dialog"><svg class="ic" aria-hidden="true"><use href="#i-x"/></svg></button>
    <div id="dbody"></div>
  </div>
</dialog>
<div id="toast" role="status" aria-live="polite"></div>

<script src="<?= e(base_url('assets/js/app.js')) ?>" defer></script>
<script type="module" src="<?= e(base_url('assets/js/island3d.js')) ?>"></script>
</body>
</html>
