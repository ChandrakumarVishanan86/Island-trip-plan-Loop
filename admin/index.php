<?php
/**
 * Island Loop admin — overview dashboard.
 */
declare(strict_types=1);
$page = 'index';
$pageTitle = 'Dashboard';
$pageSub = 'A live snapshot of the whole Island Loop system.';
require __DIR__ . '/_bootstrap.php';

$pdo = db();

$count = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();

$totalUsers   = $count('SELECT COUNT(*) FROM users');
$blockedUsers = $count("SELECT COUNT(*) FROM users WHERE status = 'blocked'");
$totalDests   = $count('SELECT COUNT(*) FROM destinations');
$activeDests  = $count('SELECT COUNT(*) FROM destinations WHERE active = 1');
$totalTrips   = $count('SELECT COUNT(*) FROM trips');
$totalBk      = $count('SELECT COUNT(*) FROM bookings');
$pendingBk    = $count("SELECT COUNT(*) FROM bookings WHERE status = 'pending'");
$totalRev     = $count('SELECT COUNT(*) FROM reviews');
$hiddenRev    = $count("SELECT COUNT(*) FROM reviews WHERE status = 'hidden'");
$newsSubs     = $count('SELECT COUNT(*) FROM newsletter');

$avgRating = $pdo->query("SELECT AVG(rating) FROM reviews WHERE status = 'approved'")->fetchColumn();
$avgRating = $avgRating !== null && $avgRating !== false ? round((float) $avgRating, 1) : 0.0;

$pipeline  = (int) $pdo->query("SELECT COALESCE(SUM(total), 0) FROM bookings WHERE status <> 'cancelled'")->fetchColumn();
$confirmed = (int) $pdo->query("SELECT COALESCE(SUM(total), 0) FROM bookings WHERE status IN ('confirmed','completed')")->fetchColumn();

/* Bookings per month — last 6 months */
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -$i months");
    $months[date('Y-m', $ts)] = ['label' => date('M', $ts), 'count' => 0, 'value' => 0];
}
$st = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c,
                            COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total ELSE 0 END), 0) AS v
                     FROM bookings WHERE created_at >= ? GROUP BY DATE_FORMAT(created_at, '%Y-%m')");
$st->execute([date('Y-m-01', strtotime('-5 months'))]);
foreach ($st->fetchAll() as $r) {
    if (isset($months[$r['ym']])) {
        $months[$r['ym']]['count'] = (int) $r['c'];
        $months[$r['ym']]['value'] = (int) $r['v'];
    }
}
$maxCount = max(1, max(array_column($months, 'count')));

/* Status mix */
$statusCounts = ['pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) c FROM bookings GROUP BY status')->fetchAll() as $r) {
    if (isset($statusCounts[$r['status']])) {
        $statusCounts[$r['status']] = (int) $r['c'];
    }
}
$statusColors = ['pending' => '#ffc857', 'confirmed' => '#2ee6c0', 'completed' => '#7cc7ff', 'cancelled' => '#ff7a68'];

/* Top destinations by reviews */
$topDests = $pdo->query("SELECT d.name, d.icon, d.type, d.color, COUNT(r.id) AS c, ROUND(AVG(r.rating), 1) AS a
                         FROM destinations d
                         LEFT JOIN reviews r ON r.destination_id = d.id AND r.status = 'approved'
                         GROUP BY d.id ORDER BY c DESC, a DESC, d.sort_order ASC LIMIT 5")->fetchAll();

/* Recent activity */
$recentBookings = array_map('booking_cast', $pdo->query('SELECT * FROM bookings ORDER BY created_at DESC, id DESC LIMIT 6')->fetchAll());
$recentUsers = $pdo->query('SELECT id, name, email, role, status, created_at FROM users ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll();

require __DIR__ . '/_header.php';
?>
      <div class="admin-quick">
        <a class="btn sm" href="<?= e(base_url('admin/destinations.php?new=1')) ?>">+ Add destination</a>
        <a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php?status=pending')) ?>">Pending bookings <span class="pill"><?= $pendingBk ?></span></a>
        <?php if ($hiddenRev > 0): ?><a class="btn ghost sm" href="<?= e(base_url('admin/reviews.php?status=hidden')) ?>">Hidden reviews <span class="pill"><?= $hiddenRev ?></span></a><?php endif; ?>
      </div>

      <div class="acards">
        <div class="acard gold">
          <small>Pipeline value</small>
          <b><?= e(format_rs($pipeline)) ?></b>
          <span><?= e(format_rs($confirmed)) ?> confirmed / completed</span>
        </div>
        <div class="acard">
          <small>Booking requests</small>
          <b><?= $totalBk ?></b>
          <span><?= $pendingBk ?> waiting for confirmation</span>
        </div>
        <div class="acard">
          <small>Registered users</small>
          <b><?= $totalUsers ?></b>
          <span><?= $blockedUsers ?> blocked account<?= $blockedUsers === 1 ? '' : 's' ?></span>
        </div>
        <div class="acard">
          <small>Destinations</small>
          <b><?= $activeDests ?><span class="of">/<?= $totalDests ?></span></b>
          <span>live on the 3D map</span>
        </div>
        <div class="acard">
          <small>Saved trips</small>
          <b><?= $totalTrips ?></b>
          <span>across all traveller accounts</span>
        </div>
        <div class="acard teal">
          <small>Reviews</small>
          <b><?= $totalRev ?></b>
          <span>★ <?= e(number_format($avgRating, 1)) ?> average · <?= $hiddenRev ?> hidden</span>
        </div>
        <div class="acard">
          <small>Newsletter</small>
          <b><?= $newsSubs ?></b>
          <span>subscribed emails</span>
        </div>
      </div>

      <div class="acharts">
        <section class="apanel">
          <div class="apanel-head">
            <div>
              <h2>Booking requests — last 6 months</h2>
              <p>Bars show request count; gold labels show non-cancelled value.</p>
            </div>
          </div>
          <div class="bars" role="img" aria-label="Bar chart of booking requests per month for the last six months">
            <?php foreach ($months as $m): $h = (int) round($m['count'] / $maxCount * 100); ?>
              <div class="bar-col" title="<?= e($m['label']) ?>: <?= (int) $m['count'] ?> request(s) · <?= e(format_rs($m['value'])) ?>">
                <span class="bv"><?= e(format_rs($m['value'])) ?></span>
                <b><?= (int) $m['count'] ?></b>
                <span class="bar" style="--h:<?= max(4, $h) ?>%"></span>
                <small><?= e($m['label']) ?></small>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <section class="apanel">
          <div class="apanel-head">
            <div>
              <h2>Booking status mix</h2>
              <p>Where every request currently stands.</p>
            </div>
          </div>
          <?php if ($totalBk > 0): ?>
            <div class="seg" aria-hidden="true">
              <?php foreach ($statusCounts as $k => $c): if ($c <= 0) continue; ?>
                <span style="--c:<?= $statusColors[$k] ?>;flex:<?= $c ?>"></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <div class="legend">
            <?php foreach ($statusCounts as $k => $c):
              $meta = booking_status_meta($k); ?>
              <div><i style="--c:<?= $statusColors[$k] ?>"></i><?= e($meta[0]) ?><b><?= $c ?></b></div>
            <?php endforeach; ?>
          </div>
        </section>
      </div>

      <div class="acharts even">
        <section class="apanel">
          <div class="apanel-head">
            <div><h2>Latest booking requests</h2><p>Newest first.</p></div>
            <a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php')) ?>">All bookings</a>
          </div>
          <?php if (!$recentBookings): ?>
            <p class="empty">No booking requests yet.</p>
          <?php else: ?>
            <div class="table-wrap">
              <table class="tbl">
                <thead><tr><th>Ref</th><th>Customer</th><th>Start</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($recentBookings as $b): $m = booking_status_meta($b['status']); ?>
                    <tr>
                      <td><b class="mono"><?= e($b['ref']) ?></b></td>
                      <td><b><?= e($b['name']) ?></b><small><?= e($b['email']) ?></small></td>
                      <td><?= e(nice_date($b['start_date'])) ?></td>
                      <td class="num"><b class="gold"><?= e(format_rs($b['total'])) ?></b></td>
                      <td><span class="badge <?= e($m[1]) ?>"><?= e($m[0]) ?></span></td>
                      <td class="tbl-actions"><a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php?view=' . (int) $b['id'])) ?>">Manage</a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <div class="astack">
          <section class="apanel">
            <div class="apanel-head"><div><h2>Most reviewed places</h2></div></div>
            <div class="toplist">
              <?php foreach ($topDests as $i => $d): ?>
                <div class="top-row">
                  <span class="ico-chip" style="--tone:<?= e($d['color'] ?: '#2ee6c0') ?>" aria-hidden="true"><?= $d['icon'] ?></span>
                  <div><b><?= e($d['name']) ?></b><small><?= e($d['type']) ?> · <?= (int) $d['c'] ?> review<?= (int) $d['c'] === 1 ? '' : 's' ?></small></div>
                  <span class="top-score"><?= $d['a'] !== null ? '★ ' . e(number_format((float) $d['a'], 1)) : 'New' ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </section>

          <section class="apanel">
            <div class="apanel-head">
              <div><h2>Newest travellers</h2></div>
              <a class="btn ghost sm" href="<?= e(base_url('admin/users.php')) ?>">All users</a>
            </div>
            <div class="toplist">
              <?php foreach ($recentUsers as $u): ?>
                <div class="top-row">
                  <span class="avatar sm" aria-hidden="true"><?= e(user_initials((string) $u['name'])) ?></span>
                  <div><b><?= e($u['name']) ?><?php if ($u['role'] === 'admin'): ?> <span class="badge ok">Admin</span><?php endif; ?><?php if ($u['status'] === 'blocked'): ?> <span class="badge bad">Blocked</span><?php endif; ?></b><small><?= e($u['email']) ?> · joined <?= e(nice_date($u['created_at'], '—')) ?></small></div>
                </div>
              <?php endforeach; ?>
            </div>
          </section>
        </div>
      </div>
<?php require __DIR__ . '/_footer.php'; ?>
