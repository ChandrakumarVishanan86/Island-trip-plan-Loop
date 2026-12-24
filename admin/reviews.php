<?php
/**
 * Island Loop admin — reviews moderation: filter, approve, hide, delete.
 * Ratings shown across the site are recalculated automatically from approved reviews.
 */
declare(strict_types=1);
$page = 'reviews';
$pageTitle = 'Reviews';
$pageSub = 'Moderate traveller stories. Hidden reviews stay visible to their author but not on the site.';
require __DIR__ . '/_bootstrap.php';

$pdo = db();

/* ------------------------------------------------------------------ POST */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $back = (string) ($_POST['back'] ?? '');
    $back = ($back !== '' && str_starts_with($back, 'admin/reviews.php')) ? base_url($back) : base_url('admin/reviews.php');

    $st = $pdo->prepare('SELECT r.id, r.status, r.title, u.name AS author, d.name AS destination
                         FROM reviews r JOIN users u ON u.id = r.user_id JOIN destinations d ON d.id = r.destination_id
                         WHERE r.id = ?');
    $st->execute([$id]);
    $rev = $st->fetch();
    if (!$rev) {
        flash_set('err', 'That review no longer exists.');
        redirect($back);
    }

    if ($action === 'status') {
        $new = (string) ($_POST['status'] ?? '');
        if (!in_array($new, ['approved', 'hidden'], true)) {
            flash_set('err', 'Choose a valid review status.');
        } else {
            $pdo->prepare('UPDATE reviews SET status = ? WHERE id = ?')->execute([$new, $id]);
            flash_set('ok', $new === 'approved'
                ? 'Review by ' . $rev['author'] . ' on ' . $rev['destination'] . ' is published again.'
                : 'Review by ' . $rev['author'] . ' on ' . $rev['destination'] . ' is now hidden from the site.');
        }
        redirect($back);
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
        flash_set('ok', 'Review by ' . $rev['author'] . ' on ' . $rev['destination'] . ' was deleted.');
        redirect($back);
    }

    redirect($back);
}

/* ---------------------------------------------------------------- filters */
$statuses = ['approved', 'hidden'];
$fStatus = (string) ($_GET['status'] ?? '');
if (!in_array($fStatus, $statuses, true)) {
    $fStatus = '';
}
$fDest = (int) ($_GET['dest'] ?? 0);
$fRating = (int) ($_GET['rating'] ?? 0);
$q = trim((string) ($_GET['q'] ?? ''));
$pageNo = max(1, (int) ($_GET['p'] ?? 1));
$per = 10;

$where = [];
$params = [];
if ($fStatus !== '') {
    $where[] = 'r.status = ?';
    $params[] = $fStatus;
}
if ($fDest > 0) {
    $where[] = 'r.destination_id = ?';
    $params[] = $fDest;
}
if ($fRating >= 1 && $fRating <= 5) {
    $where[] = 'r.rating = ?';
    $params[] = $fRating;
}
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(r.title LIKE ? OR r.body LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR d.name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
} else {
    $fRating = 0;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$baseFrom = ' FROM reviews r JOIN users u ON u.id = r.user_id JOIN destinations d ON d.id = r.destination_id';
$st = $pdo->prepare("SELECT COUNT(*)$baseFrom$whereSql");
$st->execute($params);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$pageNo = min($pageNo, $pages);
$offset = ($pageNo - 1) * $per;

$st = $pdo->prepare("SELECT r.*, u.name AS author, u.email AS author_email, u.status AS author_status, d.name AS destination, d.icon AS destination_icon, d.color AS destination_color
                     $baseFrom$whereSql
                     ORDER BY CASE r.status WHEN 'hidden' THEN 0 ELSE 1 END, r.created_at DESC, r.id DESC
                     LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

/* ------------------------------------------------------------------ stats */
$sum = $pdo->query("SELECT COUNT(*) AS c, AVG(rating) AS a, SUM(status = 'hidden') AS h, SUM(rating = 5) AS five, SUM(rating <= 2) AS low FROM reviews")->fetch();
$revTotal = (int) ($sum['c'] ?? 0);
$revHidden = (int) ($sum['h'] ?? 0);
$revAvg = ($sum['a'] !== null) ? round((float) $sum['a'], 1) : 0.0;
$revFive = (int) ($sum['five'] ?? 0);
$revLow = (int) ($sum['low'] ?? 0);

$destOptions = $pdo->query("SELECT d.id, d.name, d.icon, COUNT(r.id) AS c
                            FROM destinations d LEFT JOIN reviews r ON r.destination_id = d.id
                            GROUP BY d.id ORDER BY d.sort_order ASC")->fetchAll();

$dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($pdo->query("SELECT rating, COUNT(*) c FROM reviews WHERE status = 'approved' GROUP BY rating")->fetchAll() as $r) {
    $dist[(int) $r['rating']] = (int) $r['c'];
}
$approvedTotal = max(1, array_sum($dist));

$listUrl = static function (array $overrides = []) use ($fStatus, $fDest, $fRating, $q): string {
    $qs = array_filter(array_merge([
        'status' => $fStatus ?: null, 'dest' => $fDest > 0 ? $fDest : null,
        'rating' => $fRating > 0 ? $fRating : null, 'q' => $q !== '' ? $q : null, 'p' => null,
    ], $overrides), static fn($v) => $v !== null && $v !== '' && $v !== 0);
    return base_url('admin/reviews.php' . ($qs ? '?' . http_build_query($qs) : ''));
};
$currentQuery = (string) ($_SERVER['QUERY_STRING'] ?? '');
$backPath = 'admin/reviews.php' . ($currentQuery !== '' ? '?' . preg_replace('/&?p=\d+/', '', $currentQuery) : '');
$backPath = rtrim(str_replace('?&', '?', $backPath), '?&');

require __DIR__ . '/_header.php';
?>
      <div class="acharts rev-top">
        <div class="acards four">
          <div class="acard"><small>Total reviews</small><b><?= $revTotal ?></b><span><?= $revHidden ?> hidden by moderators</span></div>
          <div class="acard gold"><small>Average rating</small><b>★ <?= e(number_format($revAvg, 1)) ?></b><span>across all reviews</span></div>
          <div class="acard teal"><small>5-star reviews</small><b><?= $revFive ?></b><span><?= $revTotal ? (int) round($revFive / $revTotal * 100) : 0 ?>% of all reviews</span></div>
          <div class="acard"><small>Needs a look</small><b><?= $revLow ?></b><span>1–2 star reviews</span></div>
        </div>
        <section class="apanel">
          <div class="apanel-head"><div><h2>Rating spread</h2><p>Approved reviews only.</p></div></div>
          <div class="rating-bars">
            <?php foreach ([5, 4, 3, 2, 1] as $star): $c = $dist[$star]; $pct = (int) round($c / $approvedTotal * 100); ?>
              <a class="rb-row" href="<?= e($listUrl(['rating' => $star, 'p' => null])) ?>" title="Show <?= $star ?>-star reviews">
                <span><?= $star ?> ★</span>
                <i><b style="width:<?= max(2, $pct) ?>%"></b></i>
                <em><?= $c ?></em>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      </div>

      <section class="apanel">
        <div class="chip-row" role="tablist" aria-label="Filter reviews">
          <a class="chip<?= $fStatus === '' ? ' on' : '' ?>" href="<?= e($listUrl(['status' => null, 'p' => null])) ?>">All</a>
          <a class="chip<?= $fStatus === 'approved' ? ' on' : '' ?>" href="<?= e($listUrl(['status' => 'approved', 'p' => null])) ?>">Published</a>
          <a class="chip<?= $fStatus === 'hidden' ? ' on' : '' ?>" href="<?= e($listUrl(['status' => 'hidden', 'p' => null])) ?>">Hidden</a>
          <?php if ($fRating > 0): ?><a class="chip on" href="<?= e($listUrl(['rating' => null, 'p' => null])) ?>"><?= $fRating ?>-star ✕</a><?php endif; ?>
          <?php if ($fDest > 0): $dn = ''; foreach ($destOptions as $o) { if ((int) $o['id'] === $fDest) { $dn = $o['icon'] . ' ' . $o['name']; } } ?>
            <a class="chip on" href="<?= e($listUrl(['dest' => null, 'p' => null])) ?>"><?= e($dn) ?> ✕</a>
          <?php endif; ?>
        </div>
        <form class="afilters" method="get" action="<?= e(base_url('admin/reviews.php')) ?>">
          <?php if ($fStatus !== ''): ?><input type="hidden" name="status" value="<?= e($fStatus) ?>"><?php endif; ?>
          <?php if ($fRating > 0): ?><input type="hidden" name="rating" value="<?= $fRating ?>"><?php endif; ?>
          <div class="field">
            <label for="rDest">Destination</label>
            <select id="rDest" name="dest">
              <option value="0">All destinations</option>
              <?php foreach ($destOptions as $o): ?>
                <option value="<?= (int) $o['id'] ?>"<?= $fDest === (int) $o['id'] ? ' selected' : '' ?>><?= $o['icon'] ?> <?= e($o['name']) ?> (<?= (int) $o['c'] ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field asearch">
            <label for="rQ">Search</label>
            <input type="search" id="rQ" name="q" value="<?= e($q) ?>" placeholder="Title, text, author or place…">
          </div>
          <button class="btn sm" type="submit">Apply</button>
          <?php if ($q !== '' || $fStatus !== '' || $fDest > 0 || (int) ($_GET['rating'] ?? 0) > 0): ?><a class="btn ghost sm" href="<?= e(base_url('admin/reviews.php')) ?>">Reset</a><?php endif; ?>
        </form>
      </section>

      <section class="apanel">
        <div class="apanel-head">
          <div><h2><?= $total ?> review<?= $total === 1 ? '' : 's' ?></h2><p>Page <?= $pageNo ?> of <?= $pages ?> · hidden reviews are listed first.</p></div>
        </div>
        <?php if (!$rows): ?>
          <p class="empty">No reviews match these filters.</p>
        <?php else: ?>
          <div class="rev-admin-list">
            <?php foreach ($rows as $r):
              $approved = $r['status'] === 'approved';
            ?>
              <article class="rev-admin<?= $approved ? '' : ' is-hidden' ?>">
                <div class="rev-admin-top">
                  <div class="dest-cell">
                    <span class="avatar" aria-hidden="true"><?= e(user_initials((string) $r['author'])) ?></span>
                    <div>
                      <b><?= e($r['author']) ?><?php if ($r['author_status'] === 'blocked'): ?> <span class="badge bad">Blocked</span><?php endif; ?></b>
                      <small><?= e($r['author_email']) ?> · <?= e(nice_date($r['created_at'], '—')) ?><?= $r['updated_at'] !== $r['created_at'] ? ' · edited ' . e(nice_date($r['updated_at'], '')) : '' ?></small>
                    </div>
                  </div>
                  <div class="row gap wrap">
                    <span class="badge soft"><span aria-hidden="true"><?= $r['destination_icon'] ?></span> <?= e($r['destination']) ?></span>
                    <span class="rating"><?= stars_html((float) $r['rating']) ?><b><?= (int) $r['rating'] ?>/5</b></span>
                    <span class="badge <?= $approved ? 'ok' : 'bad' ?>"><?= $approved ? 'Published' : 'Hidden' ?></span>
                  </div>
                </div>
                <?php if ($r['title'] !== ''): ?><h3 class="rev-admin-title"><?= e($r['title']) ?></h3><?php endif; ?>
                <p class="rev-admin-body"><?= nl2br(e($r['body'])) ?></p>
                <div class="rev-admin-actions">
                  <form method="post" action="<?= e(base_url('admin/reviews.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input type="hidden" name="status" value="<?= $approved ? 'hidden' : 'approved' ?>">
                    <input type="hidden" name="back" value="<?= e($backPath) ?>">
                    <?php if ($approved): ?>
                      <button class="btn ghost sm" type="submit">Hide from site</button>
                    <?php else: ?>
                      <button class="btn teal sm" type="submit">Publish review</button>
                    <?php endif; ?>
                  </form>
                  <form method="post" action="<?= e(base_url('admin/reviews.php')) ?>" data-confirm="Delete the review by <?= e($r['author']) ?> on <?= e($r['destination']) ?> permanently?" data-confirm-ok="Delete review" data-danger="1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input type="hidden" name="back" value="<?= e($backPath) ?>">
                    <button class="btn ghost sm danger-text" type="submit">Delete</button>
                  </form>
                  <a class="btn ghost sm" href="<?= e(base_url('admin/reviews.php?q=' . rawurlencode((string) $r['author_email']))) ?>">More by author</a>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
          <?php if ($pages > 1): ?>
            <nav class="pager" aria-label="Pagination">
              <?php if ($pageNo > 1): ?><a class="btn ghost sm" href="<?= e($listUrl(['p' => $pageNo - 1])) ?>">← Prev</a><?php else: ?><span class="btn ghost sm is-off">← Prev</span><?php endif; ?>
              <span class="pager-info">Page <?= $pageNo ?> / <?= $pages ?></span>
              <?php if ($pageNo < $pages): ?><a class="btn ghost sm" href="<?= e($listUrl(['p' => $pageNo + 1])) ?>">Next →</a><?php else: ?><span class="btn ghost sm is-off">Next →</span><?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </section>
<?php require __DIR__ . '/_footer.php'; ?>
