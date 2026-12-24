<?php
/**
 * Island Loop admin — users: search, inspect, edit, block/unblock, promote/demote, delete.
 * Guard rails: you cannot block, demote or delete your own account, and the last
 * active administrator can never be blocked, demoted or deleted.
 */
declare(strict_types=1);
$page = 'users';
$pageTitle = 'Users';
$pageSub = 'Travellers and administrators — inspect accounts, adjust roles and status.';
require __DIR__ . '/_bootstrap.php';

$pdo = db();

$activeAdminCount = static function () use ($pdo): int {
    return (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
};

/* ------------------------------------------------------------------ POST */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $back = base_url('admin/users.php' . (isset($_POST['back_view']) && (int) $_POST['back_view'] > 0 ? '?view=' . (int) $_POST['back_view'] : ''));

    $load = static function (int $id) use ($pdo): ?array {
        $st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM users WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    };
    $target = $load($id);
    if (!$target) {
        flash_set('err', 'That user no longer exists.');
        redirect($back);
    }
    $targetId = (int) $target['id'];

    if ($action === 'toggle_status') {
        $isSelf = $targetId === $adminId;
        if ($isSelf) {
            flash_set('err', 'You cannot block your own account.');
        } elseif ($target['status'] === 'active') {
            if ($target['role'] === 'admin' && $activeAdminCount() <= 1) {
                flash_set('err', 'The last active administrator cannot be blocked.');
            } else {
                $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id = ?")->execute([$targetId]);
                flash_set('ok', $target['name'] . ' is now blocked and signed out everywhere.');
            }
        } else {
            $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$targetId]);
            flash_set('ok', $target['name'] . ' can sign in again.');
        }
        redirect($back);
    }

    if ($action === 'toggle_role') {
        $isSelf = $targetId === $adminId;
        if ($isSelf) {
            flash_set('err', 'You cannot change your own role — ask another administrator.');
        } elseif ($target['role'] === 'user') {
            $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$targetId]);
            flash_set('ok', $target['name'] . ' is now an administrator.');
        } else {
            if ($activeAdminCount() <= 1) {
                flash_set('err', 'The last active administrator cannot be demoted.');
            } else {
                $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$targetId]);
                flash_set('ok', $target['name'] . ' is now a traveller.');
            }
        }
        redirect($back);
    }

    if ($action === 'save') {
        $name  = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $role  = (string) ($_POST['role'] ?? $target['role']);
        $err = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $err[] = 'Name must be 2–80 characters.';
        }
        if (!valid_email($email) || strlen($email) > 160) {
            $err[] = 'Enter a valid email address.';
        } else {
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $st->execute([$email, $targetId]);
            if ($st->fetchColumn()) {
                $err[] = 'Another account already uses that email.';
            }
        }
        if (!in_array($role, ['user', 'admin'], true)) {
            $err[] = 'Choose a valid role.';
        }
        if ($targetId === $adminId && $role !== 'admin') {
            $err[] = 'You cannot remove your own administrator role.';
        }
        if ($target['role'] === 'admin' && $role === 'user' && $activeAdminCount() <= 1) {
            $err[] = 'The last active administrator cannot be demoted.';
        }
        if ($err) {
            flash_set('err', implode(' ', $err));
        } else {
            $pdo->prepare('UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?')->execute([$name, $email, $role, $targetId]);
            flash_set('ok', 'Account details saved.');
        }
        redirect(base_url('admin/users.php?view=' . $targetId));
    }

    if ($action === 'delete') {
        if ($targetId === $adminId) {
            flash_set('err', 'You cannot delete your own account from the admin panel.');
        } elseif ($target['role'] === 'admin' && $activeAdminCount() <= 1) {
            flash_set('err', 'The last active administrator cannot be deleted.');
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
            flash_set('ok', $target['name'] . ' was deleted. Their booking requests are kept as guest requests.');
            redirect(base_url('admin/users.php'));
        }
        redirect($back);
    }

    redirect($back);
}

/* ------------------------------------------------------------- detail view */
$viewId = (int) ($_GET['view'] ?? 0);
if ($viewId > 0) {
    $st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM users WHERE id = ?');
    $st->execute([$viewId]);
    $u = $st->fetch();
    if (!$u) {
        flash_set('err', 'That user no longer exists.');
        redirect(base_url('admin/users.php'));
    }
    $u['id'] = (int) $u['id'];
    $pageTitle = $u['name'];
    $pageSub = 'Account #' . $u['id'] . ' · joined ' . nice_date($u['created_at'], '—');

    $st = $pdo->prepare('SELECT COUNT(*) FROM trips WHERE user_id = ?');
    $st->execute([$viewId]);
    $tripCount = (int) $st->fetchColumn();

    $st = $pdo->prepare('SELECT COUNT(*) FROM favorites WHERE user_id = ?');
    $st->execute([$viewId]);
    $favCount = (int) $st->fetchColumn();

    $st = $pdo->prepare('SELECT COUNT(*) FROM reviews WHERE user_id = ?');
    $st->execute([$viewId]);
    $reviewCount = (int) $st->fetchColumn();

    $userBookings = array_map('booking_cast', bookings_for_user($viewId));
    $bkValue = 0;
    foreach ($userBookings as $b) {
        if ($b['status'] !== 'cancelled') {
            $bkValue += $b['total'];
        }
    }

    $st = $pdo->prepare("SELECT r.*, d.name AS destination_name, d.icon AS destination_icon
                         FROM reviews r JOIN destinations d ON d.id = r.destination_id
                         WHERE r.user_id = ? ORDER BY r.created_at DESC, r.id DESC");
    $st->execute([$viewId]);
    $userReviews = $st->fetchAll();

    $isSelf = $u['id'] === $adminId;
    $isLastAdmin = $u['role'] === 'admin' && $u['status'] === 'active' && $activeAdminCount() <= 1;

    require __DIR__ . '/_header.php';
?>
      <div class="row-between">
        <a class="btn ghost sm" href="<?= e(base_url('admin/users.php')) ?>">← All users</a>
        <div class="row gap wrap">
          <form method="post" action="<?= e(base_url('admin/users.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_role">
            <input type="hidden" name="id" value="<?= $u['id'] ?>">
            <input type="hidden" name="back_view" value="<?= $u['id'] ?>">
            <button class="btn ghost sm" type="submit"<?= ($isSelf || $isLastAdmin) ? ' disabled title="' . ($isSelf ? 'You cannot change your own role' : 'Last active administrator') . '"' : '' ?>><?= $u['role'] === 'admin' ? 'Demote to traveller' : 'Promote to admin' ?></button>
          </form>
          <form method="post" action="<?= e(base_url('admin/users.php')) ?>"<?= $u['status'] === 'active' ? ' data-confirm="Block ' . e($u['name']) . '? They will be signed out and unable to sign in until unblocked." data-confirm-ok="Block user" data-danger="1"' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_status">
            <input type="hidden" name="id" value="<?= $u['id'] ?>">
            <input type="hidden" name="back_view" value="<?= $u['id'] ?>">
            <button class="btn sm <?= $u['status'] === 'active' ? 'ghost danger-text' : 'teal' ?>" type="submit"<?= ($isSelf || ($u['status'] === 'active' && $isLastAdmin)) ? ' disabled' : '' ?>><?= $u['status'] === 'active' ? 'Block account' : 'Unblock account' ?></button>
          </form>
        </div>
      </div>

      <div class="detail-grid">
        <div class="astack">
          <section class="apanel">
            <div class="apanel-head">
              <div class="dest-cell">
                <span class="avatar lg" aria-hidden="true"><?= e(user_initials((string) $u['name'])) ?></span>
                <div>
                  <h2 style="margin-bottom:3px"><?= e($u['name']) ?>
                    <?php if ($u['role'] === 'admin'): ?><span class="badge ok">Admin</span><?php endif; ?>
                    <?php if ($u['status'] === 'blocked'): ?><span class="badge bad">Blocked</span><?php endif; ?>
                    <?php if ($isSelf): ?><span class="badge soft">You</span><?php endif; ?>
                  </h2>
                  <p><?= e($u['email']) ?> · joined <?= e(nice_date($u['created_at'], '—')) ?></p>
                </div>
              </div>
            </div>
            <div class="acards compact">
              <div class="acard"><small>Saved trips</small><b><?= $tripCount ?></b><span>planner drafts</span></div>
              <div class="acard"><small>Booking requests</small><b><?= count($userBookings) ?></b><span><?= e(format_rs($bkValue)) ?> active value</span></div>
              <div class="acard"><small>Wishlist</small><b><?= $favCount ?></b><span>places saved</span></div>
              <div class="acard"><small>Reviews</small><b><?= $reviewCount ?></b><span>written</span></div>
            </div>
          </section>

          <section class="apanel">
            <div class="apanel-head"><div><h2>Booking requests</h2><p>Newest first.</p></div></div>
            <?php if (!$userBookings): ?>
              <p class="empty">This traveller has not sent a booking request yet.</p>
            <?php else: ?>
              <div class="table-wrap">
                <table class="tbl">
                  <thead><tr><th>Ref</th><th>Route</th><th>Start</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
                  <tbody>
                    <?php foreach ($userBookings as $b): $m = booking_status_meta($b['status']);
                      $names = array_map(static fn($r) => ($r['icon'] ?? '📍') . ' ' . $r['name'], $b['route']);
                    ?>
                      <tr>
                        <td><b class="mono"><?= e($b['ref']) ?></b></td>
                        <td><b><?= e(implode(' → ', array_slice($names, 0, 3))) ?></b><small><?= (int) $b['nights'] ?> night<?= $b['nights'] === 1 ? '' : 's' ?> · <?= e($b['style_label']) ?></small></td>
                        <td><?= e(nice_date($b['start_date'])) ?></td>
                        <td class="num"><b class="gold"><?= e(format_rs($b['total'])) ?></b></td>
                        <td><span class="badge <?= e($m[1]) ?>"><?= e($m[0]) ?></span></td>
                        <td class="tbl-actions"><a class="btn ghost sm" href="<?= e(base_url('admin/bookings.php?view=' . (int) $b['id'])) ?>">Open</a></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </section>

          <section class="apanel">
            <div class="apanel-head"><div><h2>Reviews</h2></div><?php if ($reviewCount): ?><a class="btn ghost sm" href="<?= e(base_url('admin/reviews.php?q=' . rawurlencode($u['email']))) ?>">Moderate in Reviews</a><?php endif; ?></div>
            <?php if (!$userReviews): ?>
              <p class="empty">No reviews written yet.</p>
            <?php else: ?>
              <div class="rev-list">
                <?php foreach ($userReviews as $r): ?>
                  <div class="rev-row">
                    <div class="rev-head">
                      <b><?= $r['destination_icon'] ?> <?= e($r['destination_name']) ?></b>
                      <span class="badge <?= $r['status'] === 'approved' ? 'ok' : 'bad' ?>"><?= $r['status'] === 'approved' ? 'Published' : 'Hidden' ?></span>
                      <span class="rating"><?= stars_html((float) $r['rating']) ?><b><?= (int) $r['rating'] ?></b></span>
                      <small><?= e(nice_date($r['created_at'], '—')) ?></small>
                    </div>
                    <?php if ($r['title'] !== ''): ?><b class="rev-title"><?= e($r['title']) ?></b><?php endif; ?>
                    <p><?= e($r['body']) ?></p>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        </div>

        <div class="astack">
          <section class="apanel">
            <div class="apanel-head"><div><h2>Account details</h2><p>Update the name, email or role.</p></div></div>
            <form class="aform one" method="post" action="<?= e(base_url('admin/users.php?view=' . $u['id'])) ?>" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="save">
              <input type="hidden" name="id" value="<?= $u['id'] ?>">
              <div class="field span3">
                <label for="uName">Full name</label>
                <input type="text" id="uName" name="name" value="<?= e($u['name']) ?>" maxlength="80" required>
              </div>
              <div class="field span3">
                <label for="uEmail">Email</label>
                <input type="email" id="uEmail" name="email" value="<?= e($u['email']) ?>" maxlength="160" required>
              </div>
              <div class="field span3">
                <label for="uRole">Role</label>
                <select id="uRole" name="role"<?= $isSelf ? ' disabled' : '' ?>>
                  <option value="user"<?= $u['role'] === 'user' ? ' selected' : '' ?>>Traveller</option>
                  <option value="admin"<?= $u['role'] === 'admin' ? ' selected' : '' ?>>Administrator</option>
                </select>
                <?php if ($isSelf): ?><input type="hidden" name="role" value="admin"><small class="hint">You cannot change your own role.</small><?php endif; ?>
              </div>
              <div class="aform-actions">
                <button class="btn teal" type="submit">Save details</button>
                <a class="btn ghost" href="<?= e(base_url('admin/users.php')) ?>">Back to list</a>
              </div>
            </form>
          </section>

          <section class="apanel danger-zone">
            <div class="apanel-head">
              <div><h2>Danger zone</h2><p>Deleting an account removes its saved trips, wishlist and reviews. Booking requests stay as guest requests.</p></div>
            </div>
            <form method="post" action="<?= e(base_url('admin/users.php')) ?>" data-confirm="Delete <?= e($u['name']) ?> (<?= e($u['email']) ?>) permanently? Their trips, wishlist and reviews are removed; booking requests remain as guest requests." data-confirm-ok="Delete user" data-danger="1">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $u['id'] ?>">
              <button class="btn ghost sm danger-text" type="submit"<?= ($isSelf || $isLastAdmin) ? ' disabled' : '' ?>><?= $isSelf ? 'You cannot delete yourself' : 'Delete user' ?></button>
            </form>
          </section>
        </div>
      </div>
<?php
    require __DIR__ . '/_footer.php';
    exit;
}

/* --------------------------------------------------------------- list view */
$roles = ['user', 'admin'];
$states = ['active', 'blocked'];
$fRole = (string) ($_GET['role'] ?? '');
$fState = (string) ($_GET['state'] ?? '');
$q = trim((string) ($_GET['q'] ?? ''));
$pageNo = max(1, (int) ($_GET['p'] ?? 1));
$per = 12;

$where = [];
$params = [];
if (in_array($fRole, $roles, true)) {
    $where[] = 'u.role = ?';
    $params[] = $fRole;
}
if (in_array($fState, $states, true)) {
    $where[] = 'u.status = ?';
    $params[] = $fState;
}
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$st = $pdo->prepare("SELECT COUNT(*) FROM users u$whereSql");
$st->execute($params);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$pageNo = min($pageNo, $pages);
$offset = ($pageNo - 1) * $per;

$st = $pdo->prepare("SELECT u.id, u.name, u.email, u.role, u.status, u.created_at,
                            (SELECT COUNT(*) FROM trips t WHERE t.user_id = u.id) AS trip_count,
                            (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS booking_count,
                            (SELECT COUNT(*) FROM reviews r WHERE r.user_id = u.id) AS review_count
                     FROM users u$whereSql
                     ORDER BY u.created_at DESC, u.id DESC LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

$counts = ['all' => 0, 'admin' => 0, 'user' => 0, 'active' => 0, 'blocked' => 0];
foreach ($pdo->query('SELECT role, status, COUNT(*) c FROM users GROUP BY role, status')->fetchAll() as $r) {
    $counts['all'] += (int) $r['c'];
    $counts[$r['role']] += (int) $r['c'];
    $counts[$r['status']] += (int) $r['c'];
}
$listUrl = static function (array $overrides = []) use ($fRole, $fState, $q): string {
    $qs = array_filter(array_merge(['role' => $fRole ?: null, 'state' => $fState ?: null, 'q' => $q !== '' ? $q : null, 'p' => null], $overrides), static fn($v) => $v !== null && $v !== '' && $v !== 'all');
    return base_url('admin/users.php' . ($qs ? '?' . http_build_query($qs) : ''));
};

require __DIR__ . '/_header.php';
?>
      <section class="apanel">
        <div class="chip-row" role="tablist" aria-label="Filter users">
          <a class="chip<?= $fRole === '' && $fState === '' ? ' on' : '' ?>" href="<?= e($listUrl(['role' => null, 'state' => null])) ?>">All <span class="chip-count"><?= $counts['all'] ?></span></a>
          <a class="chip<?= $fRole === 'user' ? ' on' : '' ?>" href="<?= e($listUrl(['role' => 'user', 'state' => null])) ?>">Travellers <span class="chip-count"><?= $counts['user'] ?></span></a>
          <a class="chip<?= $fRole === 'admin' ? ' on' : '' ?>" href="<?= e($listUrl(['role' => 'admin', 'state' => null])) ?>">Admins <span class="chip-count"><?= $counts['admin'] ?></span></a>
          <span class="chip-sep" aria-hidden="true"></span>
          <a class="chip<?= $fState === 'active' ? ' on' : '' ?>" href="<?= e($listUrl(['state' => 'active', 'role' => null])) ?>">Active</a>
          <a class="chip<?= $fState === 'blocked' ? ' on' : '' ?>" href="<?= e($listUrl(['state' => 'blocked', 'role' => null])) ?>">Blocked</a>
        </div>
        <form class="afilters" method="get" action="<?= e(base_url('admin/users.php')) ?>">
          <?php if ($fRole !== ''): ?><input type="hidden" name="role" value="<?= e($fRole) ?>"><?php endif; ?>
          <?php if ($fState !== ''): ?><input type="hidden" name="state" value="<?= e($fState) ?>"><?php endif; ?>
          <div class="field asearch">
            <label for="uQ">Search users</label>
            <input type="search" id="uQ" name="q" value="<?= e($q) ?>" placeholder="Name or email…">
          </div>
          <button class="btn sm" type="submit">Search</button>
          <?php if ($q !== '' || $fRole !== '' || $fState !== ''): ?><a class="btn ghost sm" href="<?= e(base_url('admin/users.php')) ?>">Reset</a><?php endif; ?>
        </form>
      </section>

      <section class="apanel">
        <div class="apanel-head">
          <div><h2><?= $total ?> user<?= $total === 1 ? '' : 's' ?></h2><p>Page <?= $pageNo ?> of <?= $pages ?><?= $q !== '' ? ' · matching “' . e($q) . '”' : '' ?></p></div>
        </div>
        <?php if (!$rows): ?>
          <p class="empty">No users match these filters.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tbl user-tbl">
              <thead>
                <tr><th>User</th><th>Role</th><th>Status</th><th class="num">Trips</th><th class="num">Bookings</th><th class="num">Reviews</th><th>Joined</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $u):
                  $uid = (int) $u['id'];
                  $isSelf = $uid === $adminId;
                  $isActive = $u['status'] === 'active';
                ?>
                  <tr<?= $isActive ? '' : ' class="row-hidden"' ?>>
                    <td>
                      <div class="dest-cell">
                        <span class="avatar" aria-hidden="true"><?= e(user_initials((string) $u['name'])) ?></span>
                        <div><b><?= e($u['name']) ?><?= $isSelf ? ' <span class="badge soft">You</span>' : '' ?></b><small><?= e($u['email']) ?></small></div>
                      </div>
                    </td>
                    <td><span class="badge <?= $u['role'] === 'admin' ? 'ok' : 'soft' ?>"><?= $u['role'] === 'admin' ? 'Admin' : 'Traveller' ?></span></td>
                    <td>
                      <form method="post" action="<?= e(base_url('admin/users.php')) ?>"<?= ($isActive && !$isSelf) ? ' data-confirm="Block ' . e($u['name']) . '? They will be signed out and unable to sign in until unblocked." data-confirm-ok="Block user" data-danger="1"' : '' ?>>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_status">
                        <input type="hidden" name="id" value="<?= $uid ?>">
                        <button class="switch<?= $isActive ? ' on' : '' ?>" type="submit" role="switch" aria-checked="<?= $isActive ? 'true' : 'false' ?>" title="<?= $isSelf ? 'You cannot block yourself' : ($isActive ? 'Active — click to block' : 'Blocked — click to unblock') ?>"<?= $isSelf ? ' disabled' : '' ?>><span></span><em><?= $isActive ? 'Active' : 'Blocked' ?></em></button>
                      </form>
                    </td>
                    <td class="num"><?= (int) $u['trip_count'] ?></td>
                    <td class="num"><?= (int) $u['booking_count'] ?></td>
                    <td class="num"><?= (int) $u['review_count'] ?></td>
                    <td><small style="margin-top:0"><?= e(nice_date($u['created_at'], '—')) ?></small></td>
                    <td class="tbl-actions">
                      <a class="btn ghost sm" href="<?= e(base_url('admin/users.php?view=' . $uid)) ?>">Manage</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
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
