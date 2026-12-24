<?php
/**
 * Island Loop admin — booking requests: filter, inspect, update status + note.
 */
declare(strict_types=1);
$page = 'bookings';
$pageTitle = 'Bookings';
$pageSub = 'Review trip requests, confirm availability and leave notes for travellers.';
require __DIR__ . '/_bootstrap.php';

$pdo = db();
$today = date('Y-m-d');
$statuses = ['pending', 'confirmed', 'completed', 'cancelled'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    if (($_POST['action'] ?? '') === 'update') {
        $id  = (int) ($_POST['id'] ?? 0);
        $new = (string) ($_POST['status'] ?? '');
        $note = trim((string) ($_POST['admin_note'] ?? ''));
        $st = $pdo->prepare('SELECT id, ref FROM bookings WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            flash_set('err', 'Booking not found.');
            redirect(base_url('admin/bookings.php'));
        }
        if (!in_array($new, $statuses, true)) {
            flash_set('err', 'Choose a valid booking status.');
        } elseif (mb_strlen($note) > 255) {
            flash_set('err', 'Keep the admin note under 255 characters.');
        } else {
            $pdo->prepare('UPDATE bookings SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ?')->execute([$new, $note, $id]);
            flash_set('ok', 'Booking ' . $row['ref'] . ' updated — status is now ' . booking_status_meta($new)[0] . '.');
        }
        redirect(base_url('admin/bookings.php?view=' . $id));
    }
    redirect(base_url('admin/bookings.php'));
}

$viewId = (int) ($_GET['view'] ?? 0);
$viewBooking = null;
if ($viewId > 0) {
    $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
    $st->execute([$viewId]);
    $row = $st->fetch();
    if ($row) {
        $viewBooking = booking_cast($row);
        $pageTitle = 'Booking ' . $viewBooking['ref'];
        $pageSub = 'Requested ' . nice_date($viewBooking['created_at'] ?? null, '—') . ' · ' . count($viewBooking['route']) . ' stops · starts ' . nice_date($viewBooking['start_date']);
    } else {
        flash_set('err', 'That booking no longer exists.');
        redirect(base_url('admin/bookings.php'));
    }
}

if ($viewBooking) {
    $b = $viewBooking;
    $meta = booking_status_meta($b['status']);
    $daysCount = $b['nights'] > 0 ? $b['nights'] + 1 : 0;
    $rooms = (int) ceil($b['travellers'] / 2);
    $vehicles = (int) ceil($b['travellers'] / 4);
    $subtotal = $b['total'] - $b['service_fee'];
    $perPerson = $b['travellers'] > 0 ? (int) round($b['total'] / $b['travellers']) : 0;
    $addonLines = [];
    foreach ($b['addons'] as $key) {
        if (!isset(ADDONS[$key])) { continue; }
        $a = ADDONS[$key];
        $qty = $a['per'] === 'booking' ? 1 : ($a['per'] === 'traveller' ? (int) $b['travellers'] : $daysCount);
        $addonLines[] = ['label' => $a['label'], 'blurb' => $a['blurb'], 'qty' => $qty, 'amount' => $a['price'] * $qty];
    }
    $customerUser = null;
    if ($b['user_id'] !== null) {
        $st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM users WHERE id = ?');
        $st->execute([$b['user_id']]);
        $customerUser = $st->fetch() ?: null;
    }
    require __DIR__ . '/_header.php';
?>
      <div class="row-between">
        <a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php')) ?>">← All bookings</a>
        <a class="btn ghost sm" href="<?= e(base_url('itinerary.php?token=' . $b['share_token'])) ?>" target="_blank" rel="noopener">Open traveller itinerary ↗</a>
      </div>

      <div class="detail-grid">
        <div class="astack">
          <section class="apanel">
            <div class="apanel-head">
              <div>
                <h2><?= e($b['ref']) ?> <span class="badge <?= e($meta[1]) ?>"><?= e($meta[0]) ?></span></h2>
                <p>Requested <?= e(nice_date($b['created_at'] ?? null, '—')) ?> · last updated <?= e(nice_date($b['updated_at'] ?? null, '—')) ?></p>
              </div>
              <div class="row gap wrap">
                <span class="badge soft">Starts <?= e(nice_date($b['start_date'])) ?></span>
                <span class="badge soft"><?= (int) $b['travellers'] ?> traveller<?= $b['travellers'] === 1 ? '' : 's' ?></span>
                <span class="badge soft"><?= e($b['style_label']) ?></span>
              </div>
            </div>
            <div class="route-list">
              <?php foreach ($b['route'] as $i => $r): ?>
                <div class="route-line">
                  <span class="rn"><?= $i + 1 ?></span>
                  <div><b><?= $r['icon'] ?? '📍' ?> <?= e($r['name']) ?></b><small><?= e($r['type'] ?? '') ?> · <?= e(format_rs($r['cost'] ?? 0)) ?> activities per person</small></div>
                  <small><?= (int) ($r['nights'] ?? 1) ?> night<?= (int) ($r['nights'] ?? 1) === 1 ? '' : 's' ?></small>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="trip-facts" style="margin-top:.9rem">
              <span><small>Nights / days</small><b><?= (int) $b['nights'] ?> / <?= $daysCount ?></b></span>
              <span><small>Distance</small><b><?= (int) $b['distance_km'] ?> km</b></span>
              <span><small>Rooms</small><b><?= $rooms ?></b></span>
              <span><small>Vehicles</small><b><?= $vehicles ?></b></span>
              <span><small>Per person</small><b><?= e(format_rs($perPerson)) ?></b></span>
            </div>
          </section>

          <section class="apanel">
            <div class="apanel-head"><div><h2>Price breakdown</h2><p>Calculated server-side when the request was created.</p></div></div>
            <div class="break-table">
              <div class="break-row"><span>Stay <small><?= (int) $b['nights'] ?> night<?= $b['nights'] === 1 ? '' : 's' ?> × <?= $rooms ?> room<?= $rooms === 1 ? '' : 's' ?> · <?= e($b['style_label']) ?></small></span><b><?= e(format_rs($b['stay_cost'])) ?></b></div>
              <div class="break-row"><span>Activities <small><?= (int) $b['travellers'] ?> traveller<?= $b['travellers'] === 1 ? '' : 's' ?></small></span><b><?= e(format_rs($b['activities_cost'])) ?></b></div>
              <div class="break-row"><span>Transport <small><?= (int) $b['distance_km'] ?> km · <?= $vehicles ?> vehicle<?= $vehicles === 1 ? '' : 's' ?></small></span><b><?= e(format_rs($b['transport_cost'])) ?></b></div>
              <div class="break-row"><span>Add-ons <small><?= count($addonLines) ?> selected</small></span><b><?= e(format_rs($b['addons_cost'])) ?></b></div>
              <div class="break-row"><span>Subtotal</span><b><?= e(format_rs($subtotal)) ?></b></div>
              <div class="break-row"><span>Service fee <small>3%</small></span><b><?= e(format_rs($b['service_fee'])) ?></b></div>
              <div class="break-row total"><span>Total estimate</span><b><?= e(format_rs($b['total'])) ?></b></div>
            </div>
            <?php if ($addonLines): ?>
              <div class="itin-addons" style="margin-top:1rem">
                <h4>Add-ons</h4>
                <?php foreach ($addonLines as $a): ?>
                  <div class="itin-addon">
                    <span><b><?= e($a['label']) ?></b><small><?= e($a['blurb']) ?> · qty <?= (int) $a['qty'] ?></small></span>
                    <b><?= e(format_rs($a['amount'])) ?></b>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        </div>

        <div class="astack">
          <section class="apanel">
            <div class="apanel-head"><div><h2>Manage request</h2><p>Changing the status updates the traveller’s dashboard right away.</p></div></div>
            <form method="post" action="<?= e(base_url('admin/bookings.php?view=' . (int) $b['id'])) ?>" class="aform one">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <div class="field span3">
                <label for="bkStatus">Booking status</label>
                <select id="bkStatus" name="status">
                  <?php foreach ($statuses as $s): $m = booking_status_meta($s); ?>
                    <option value="<?= e($s) ?>"<?= $b['status'] === $s ? ' selected' : '' ?>><?= e($m[0]) ?><?= $s === 'pending' ? ' — waiting for review' : ($s === 'confirmed' ? ' — availability confirmed' : ($s === 'completed' ? ' — trip finished' : ' — cancelled')) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field span3">
                <label for="bkNote">Note for the traveller <span class="opt">(shown on their dashboard · optional)</span></label>
                <textarea id="bkNote" name="admin_note" maxlength="255" rows="4" placeholder="e.g. Sigiriya sunrise slot confirmed for 3 travellers. Pickup at 7:10 am from Kandy."><?= e($b['admin_note']) ?></textarea>
              </div>
              <div class="aform-actions">
                <button class="btn teal" type="submit">Save changes</button>
                <a class="btn ghost" href="<?= e(base_url('admin/bookings.php')) ?>">Cancel</a>
              </div>
            </form>
          </section>

          <section class="apanel">
            <div class="apanel-head"><div><h2>Customer</h2></div></div>
            <div class="kv"><small>Lead traveller</small><b><?= e($b['name']) ?></b></div>
            <div class="kv"><small>Email</small><b><a class="gold" href="mailto:<?= e($b['email']) ?>"><?= e($b['email']) ?></a></b></div>
            <div class="kv"><small>Phone</small><b><?= $b['phone'] !== '' ? e($b['phone']) : '—' ?></b></div>
            <div class="kv"><small>Trip notes</small><b><?= $b['notes'] !== '' ? nl2br(e($b['notes'])) : '—' ?></b></div>
            <div class="kv"><small>Account</small><b>
              <?php if ($customerUser): ?>
                <a class="gold" href="<?= e(base_url('admin/users.php?q=' . rawurlencode($customerUser['email']))) ?>"><?= e($customerUser['name']) ?> (#<?= (int) $customerUser['id'] ?>)</a>
                <?php if ($customerUser['status'] === 'blocked'): ?><span class="badge bad">Blocked</span><?php endif; ?>
              <?php else: ?>
                Guest request (account deleted)
              <?php endif; ?>
            </b></div>
            <div class="kv"><small>Linked trip</small><b><?= $b['trip_id'] !== null ? '#' . (int) $b['trip_id'] . ' — ' . ($customerUser ? 'open their dashboard planner' : 'trip removed') : '—' ?></b></div>
          </section>
        </div>
      </div>
<?php
    require __DIR__ . '/_footer.php';
    exit;
}

/* ------------------------------------------------------------ list view */
$statusCounts = ['all' => 0, 'pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) c FROM bookings GROUP BY status')->fetchAll() as $r) {
    $statusCounts[$r['status']] = (int) $r['c'];
    $statusCounts['all'] += (int) $r['c'];
}
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, $statuses, true)) { $statusFilter = 'all'; }
$q = trim((string) ($_GET['q'] ?? ''));
$pageNo = max(1, (int) ($_GET['p'] ?? 1));
$per = 10;

$where = [];
$params = [];
if ($statusFilter !== 'all') {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(ref LIKE ? OR name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$st = $pdo->prepare("SELECT COUNT(*) FROM bookings$whereSql");
$st->execute($params);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$pageNo = min($pageNo, $pages);
$offset = ($pageNo - 1) * $per;
$st = $pdo->prepare("SELECT * FROM bookings$whereSql ORDER BY created_at DESC, id DESC LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = array_map('booking_cast', $st->fetchAll());

$filterUrl = static function (array $overrides = []) use ($statusFilter, $q): string {
    $qs = array_merge(['status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $q !== '' ? $q : null, 'p' => null], $overrides);
    $qs = array_filter($qs, static fn($v) => $v !== null && $v !== '' && $v !== 'all');
    return base_url('admin/bookings.php' . ($qs ? '?' . http_build_query($qs) : ''));
};

require __DIR__ . '/_header.php';
?>
      <section class="apanel">
        <div class="chip-row" role="tablist" aria-label="Filter by status">
          <?php foreach ($statusCounts as $key => $c): $isOn = $statusFilter === $key; ?>
            <a class="chip<?= $isOn ? ' on' : '' ?>" href="<?= e($filterUrl(['status' => $key === 'all' ? null : $key, 'p' => null])) ?>"<?= $isOn ? ' aria-current="true"' : '' ?>>
              <?= e($key === 'all' ? 'All' : booking_status_meta($key)[0]) ?> <span class="chip-count"><?= $c ?></span>
            </a>
          <?php endforeach; ?>
        </div>
        <form class="afilters" method="get" action="<?= e(base_url('admin/bookings.php')) ?>">
          <?php if ($statusFilter !== 'all'): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
          <div class="field asearch">
            <label for="bkQ">Search</label>
            <input type="search" id="bkQ" name="q" value="<?= e($q) ?>" placeholder="Ref, name, email or phone…">
          </div>
          <button class="btn sm" type="submit">Search</button>
          <?php if ($q !== '' || $statusFilter !== 'all'): ?><a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php')) ?>">Reset</a><?php endif; ?>
        </form>
      </section>

      <section class="apanel">
        <div class="apanel-head">
          <div><h2><?= $total ?> request<?= $total === 1 ? '' : 's' ?> found</h2><p>Page <?= $pageNo ?> of <?= $pages ?><?= $q !== '' ? ' · matching “' . e($q) . '”' : '' ?></p></div>
        </div>
        <?php if (!$rows): ?>
          <p class="empty">No bookings match these filters.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tbl">
              <thead>
                <tr><th>Ref</th><th>Customer</th><th>Route</th><th>Start</th><th class="num">Travellers</th><th class="num">Total</th><th>Status</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $b): $m = booking_status_meta($b['status']);
                  $names = array_map(static fn($r) => ($r['icon'] ?? '📍') . ' ' . $r['name'], $b['route']);
                  $short = array_slice($names, 0, 3);
                ?>
                  <tr>
                    <td><b class="mono"><?= e($b['ref']) ?></b><small><?= e(nice_date($b['created_at'] ?? null, '—')) ?></small></td>
                    <td><b><?= e($b['name']) ?></b><small><?= e($b['email']) ?></small></td>
                    <td><b><?= e(implode(' → ', $short)) ?></b><small><?= count($names) > 3 ? '+' . (count($names) - 3) . ' more stop' . (count($names) - 3 === 1 ? '' : 's') . ' · ' : '' ?><?= (int) $b['nights'] ?> night<?= $b['nights'] === 1 ? '' : 's' ?> · <?= e($b['style_label']) ?></small></td>
                    <td><?= e(nice_date($b['start_date'])) ?></td>
                    <td class="num"><?= (int) $b['travellers'] ?></td>
                    <td class="num"><b class="gold"><?= e(format_rs($b['total'])) ?></b></td>
                    <td><span class="badge <?= e($m[1]) ?>"><?= e($m[0]) ?></span><?php if ($b['admin_note'] !== ''): ?><small class="bk-note">💬 note added</small><?php endif; ?></td>
                    <td class="tbl-actions"><a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php?view=' . (int) $b['id'])) ?>">Manage</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($pages > 1): ?>
            <nav class="pager" aria-label="Pagination">
              <?php if ($pageNo > 1): ?><a class="btn ghost sm" href="<?= e($filterUrl(['p' => $pageNo - 1])) ?>">← Prev</a><?php else: ?><span class="btn ghost sm is-off">← Prev</span><?php endif; ?>
              <span class="pager-info">Page <?= $pageNo ?> / <?= $pages ?></span>
              <?php if ($pageNo < $pages): ?><a class="btn ghost sm" href="<?= e($filterUrl(['p' => $pageNo + 1])) ?>">Next →</a><?php else: ?><span class="btn ghost sm is-off">Next →</span><?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </section>
<?php require __DIR__ . '/_footer.php'; ?>
