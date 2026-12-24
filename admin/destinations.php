<?php
/**
 * Island Loop admin — destinations: list, create, edit, activate/feature, delete.
 * Changes go live immediately on the home page 3D map, planner and explorer.
 */
declare(strict_types=1);
$page = 'destinations';
$pageTitle = 'Destinations';
$pageSub = 'Add or edit the places shown on the 3D map, explorer and trip planner.';
require __DIR__ . '/_bootstrap.php';

$pdo = db();
$types = ['City', 'Heritage', 'Hills', 'Wildlife', 'Beach', 'Culture', 'Adventure'];
$errors = [];
$editing = null;

/* ------------------------------------------------------------------ POST */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_guard_form();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'toggle_active') {
        $id = (int) ($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT id, name, active FROM destinations WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            flash_set('err', 'Destination not found.');
        } elseif ((int) $row['active'] === 1) {
            $activeCount = (int) $pdo->query('SELECT COUNT(*) FROM destinations WHERE active = 1')->fetchColumn();
            if ($activeCount <= 1) {
                flash_set('err', 'At least one destination must stay live.');
            } else {
                $pdo->prepare('UPDATE destinations SET active = 0 WHERE id = ?')->execute([$id]);
                flash_set('ok', $row['name'] . ' hidden from the site. Existing bookings keep their snapshot.');
            }
        } else {
            $pdo->prepare('UPDATE destinations SET active = 1 WHERE id = ?')->execute([$id]);
            flash_set('ok', $row['name'] . ' is live again.');
        }
        redirect(base_url('admin/destinations.php'));
    }

    if ($action === 'toggle_featured') {
        $id = (int) ($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT id, name, featured, active FROM destinations WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            flash_set('err', 'Destination not found.');
        } elseif ((int) $row['active'] !== 1) {
            flash_set('err', 'Activate ' . $row['name'] . ' before featuring it on the home page.');
        } else {
            $new = (int) $row['featured'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE destinations SET featured = ? WHERE id = ?')->execute([$new, $id]);
            flash_set('ok', $row['name'] . ($new ? ' featured on the home page.' : ' removed from the home page favourites.'));
        }
        redirect(base_url('admin/destinations.php'));
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT id, name FROM destinations WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            flash_set('err', 'Destination not found.');
        } else {
            $pdo->prepare('DELETE FROM destinations WHERE id = ?')->execute([$id]);
            flash_set('ok', $row['name'] . ' deleted. Its trips, favourites and reviews were removed; booking snapshots are untouched.');
        }
        redirect(base_url('admin/destinations.php'));
    }

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = $pdo->prepare('SELECT * FROM destinations WHERE id = ?');
            $st->execute([$id]);
            $editing = $st->fetch() ?: null;
            if (!$editing) {
                flash_set('err', 'That destination no longer exists.');
                redirect(base_url('admin/destinations.php'));
            }
        }

        $in = static fn(string $k, string $d = ''): string => trim((string) ($_POST[$k] ?? $d));

        $name        = $in('name');
        $type        = $in('type', 'City');
        $icon        = $in('icon');
        $lonRaw      = $in('lon');
        $latRaw      = $in('lat');
        $costRaw     = $in('cost', '0');
        $nightsRaw   = $in('nights', '1');
        $shortDesc   = $in('short_desc');
        $description = $in('description');
        $highlights  = $in('highlights');
        $bestMonths  = $in('best_months');
        $color       = strtolower($in('color', '#2ee6c0'));
        $sortRaw     = $in('sort_order', '0');
        $featured    = isset($_POST['featured']) ? 1 : 0;
        $active      = isset($_POST['active']) ? 1 : 0;

        $err = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $err['name'] = 'Name must be 2–80 characters.';
        }
        if (!in_array($type, $types, true)) {
            $err['type'] = 'Choose a category from the list.';
        }
        if ($icon === '' || mb_strlen($icon) > 8) {
            $err['icon'] = 'Add a single emoji (max 8 characters).';
        }
        if (!is_numeric($lonRaw) || (float) $lonRaw < 79.0 || (float) $lonRaw > 82.6) {
            $err['lon'] = 'Longitude must be between 79.0 and 82.6 (Sri Lanka).';
        }
        if (!is_numeric($latRaw) || (float) $latRaw < 5.5 || (float) $latRaw > 10.2) {
            $err['lat'] = 'Latitude must be between 5.5 and 10.2 (Sri Lanka).';
        }
        if (filter_var($costRaw, FILTER_VALIDATE_INT) === false || (int) $costRaw < 0 || (int) $costRaw > 500000) {
            $err['cost'] = 'Activity cost must be between 0 and 500,000 LKR per person.';
        }
        if (filter_var($nightsRaw, FILTER_VALIDATE_INT) === false || (int) $nightsRaw < 0 || (int) $nightsRaw > 14) {
            $err['nights'] = 'Nights must be 0–14.';
        }
        if (mb_strlen($shortDesc) < 10 || mb_strlen($shortDesc) > 200) {
            $err['short_desc'] = 'Short description must be 10–200 characters.';
        }
        if (mb_strlen($description) < 20 || mb_strlen($description) > 1500) {
            $err['description'] = 'Full description must be 20–1500 characters.';
        }
        // normalise highlights: comma separated, trimmed, max 6 items, 255 chars total
        $hlItems = array_values(array_filter(array_map('trim', explode(',', $highlights)), static fn($s) => $s !== ''));
        $hlItems = array_slice($hlItems, 0, 8);
        $highlights = implode(', ', $hlItems);
        if (mb_strlen($highlights) > 255) {
            $err['highlights'] = 'Highlights are too long — keep them under 255 characters in total.';
        }
        if (mb_strlen($bestMonths) > 80) {
            $err['best_months'] = 'Best months must be under 80 characters.';
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $err['color'] = 'Colour must be a 6-digit hex value like #2ee6c0.';
        }
        if (filter_var($sortRaw, FILTER_VALIDATE_INT) === false || (int) $sortRaw < 0 || (int) $sortRaw > 999) {
            $err['sort_order'] = 'Sort order must be 0–999.';
        }
        // unique name check
        if (!isset($err['name'])) {
            $st = $pdo->prepare('SELECT id FROM destinations WHERE name = ? AND id <> ?');
            $st->execute([$name, $id]);
            if ($st->fetchColumn()) {
                $err['name'] = 'Another destination already uses that name.';
            }
        }
        if (!$id) {
            $activeCount = (int) $pdo->query('SELECT COUNT(*) FROM destinations WHERE active = 1')->fetchColumn();
            if (!$active && $activeCount === 0) {
                $active = 1;
            }
        } elseif (!$active) {
            $activeCount = (int) $pdo->query('SELECT COUNT(*) FROM destinations WHERE active = 1 AND id <> ' . $id)->fetchColumn();
            if ($activeCount === 0) {
                $err['active'] = 'At least one destination must stay live.';
            }
        }

        if ($err) {
            $errors = $err;
            $editing = array_merge($editing ?: [], [
                'id' => $id, 'name' => $name, 'type' => $type, 'icon' => $icon, 'lon' => $lonRaw, 'lat' => $latRaw,
                'cost' => $costRaw, 'nights' => $nightsRaw, 'short_desc' => $shortDesc, 'description' => $description,
                'highlights' => $highlights, 'best_months' => $bestMonths, 'color' => $color, 'sort_order' => $sortRaw,
                'featured' => $featured, 'active' => $active,
            ]);
            $pageTitle = $id ? 'Edit destination' : 'Add destination';
            $pageSub = 'Fix the highlighted fields and save again.';
        } else {
            $params = [
                $name, $type, $icon, round((float) $lonRaw, 3), round((float) $latRaw, 3), (int) $costRaw, (int) $nightsRaw,
                $shortDesc, $description, $highlights, $bestMonths, $color, $featured, $active, (int) $sortRaw,
            ];
            if ($id > 0) {
                $params[] = $id;
                $pdo->prepare('UPDATE destinations SET name = ?, type = ?, icon = ?, lon = ?, lat = ?, cost = ?, nights = ?,
                               short_desc = ?, description = ?, highlights = ?, best_months = ?, color = ?, featured = ?, active = ?, sort_order = ?
                               WHERE id = ?')->execute($params);
                flash_set('ok', $name . ' saved. The 3D map and planner now use the new details.');
                redirect(base_url('admin/destinations.php?edit=' . $id));
            } else {
                $pdo->prepare('INSERT INTO destinations (name, type, icon, lon, lat, cost, nights, short_desc, description, highlights, best_months, color, featured, active, sort_order)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute($params);
                $newId = (int) $pdo->lastInsertId();
                flash_set('ok', $name . ' added to the island. It is live on the site now.');
                redirect(base_url('admin/destinations.php?edit=' . $newId));
            }
        }
    }
}

/* ------------------------------------------------------------------ views */
$editId = (int) ($_GET['edit'] ?? 0);
$isNew  = isset($_GET['new']);
if ($editId > 0 && !$editing && !$errors) {
    $st = $pdo->prepare('SELECT * FROM destinations WHERE id = ?');
    $st->execute([$editId]);
    $editing = $st->fetch() ?: null;
    if (!$editing) {
        flash_set('err', 'That destination no longer exists.');
        redirect(base_url('admin/destinations.php'));
    }
}

$showForm = $isNew || $editing !== null;

if ($showForm) {
    if (!$editing) {
        $editing = [
            'id' => 0, 'name' => '', 'type' => 'Beach', 'icon' => '🏝️', 'lon' => '80.700', 'lat' => '7.500',
            'cost' => '5000', 'nights' => '1', 'short_desc' => '', 'description' => '', 'highlights' => '',
            'best_months' => '', 'color' => '#2ee6c0', 'sort_order' => (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM destinations')->fetchColumn(),
            'featured' => 0, 'active' => 1,
        ];
        if (!$errors) {
            $pageTitle = 'Add destination';
            $pageSub = 'Create a new place for the 3D map — it goes live the moment you save.';
        }
    } else {
        if (!$errors) {
            $pageTitle = 'Edit ' . $editing['name'];
            $pageSub = 'Changes appear on the 3D map, explorer, planner and destination stories right away.';
        }
    }
    $val = static function (string $k) use ($editing): string {
        return (string) ($editing[$k] ?? '');
    };
    $errHtml = static function (string $k) use ($errors): string {
        return isset($errors[$k]) ? '<small class="err">' . e($errors[$k]) . '</small>' : '';
    };
    $reviewCount = 0;
    $favCount = 0;
    $tripCount = 0;
    if ((int) $editing['id'] > 0) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE destination_id = ? AND status = 'approved'");
        $st->execute([(int) $editing['id']]);
        $reviewCount = (int) $st->fetchColumn();
        $st = $pdo->prepare('SELECT COUNT(*) FROM favorites WHERE destination_id = ?');
        $st->execute([(int) $editing['id']]);
        $favCount = (int) $st->fetchColumn();
        $st = $pdo->prepare('SELECT COUNT(*) FROM trip_stops WHERE destination_id = ?');
        $st->execute([(int) $editing['id']]);
        $tripCount = (int) $st->fetchColumn();
    }

    require __DIR__ . '/_header.php';
?>
      <div class="row-between">
        <a class="btn ghost sm" href="<?= e(base_url('admin/destinations.php')) ?>">← All destinations</a>
        <?php if ((int) $editing['id'] > 0 && (int) $editing['active'] === 1): ?>
          <a class="btn ghost sm" href="<?= e(base_url('index.php#places')) ?>" target="_blank" rel="noopener">See it on the site ↗</a>
        <?php endif; ?>
      </div>

      <form class="apanel aform" method="post" action="<?= e(base_url('admin/destinations.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">

        <div class="apanel-head span3">
          <div>
            <h2>Basic details</h2>
            <p>Shown on the 3D map, the place cards and the booking itinerary.</p>
          </div>
          <div class="dest-preview" aria-hidden="true">
            <span class="ico-chip lg" style="--tone:<?= e($val('color')) ?>" data-preview-icon><?= e($val('icon')) ?></span>
            <div><b data-preview-name><?= e($val('name') !== '' ? $val('name') : 'New place') ?></b><small data-preview-type><?= e($val('type')) ?> · <?= e($val('best_months')) ?></small></div>
          </div>
        </div>

        <div class="field span2">
          <label for="dName">Name</label>
          <input type="text" id="dName" name="name" value="<?= e($val('name')) ?>" maxlength="80" required placeholder="e.g. Kalkudah">
          <?= $errHtml('name') ?>
        </div>
        <div class="field">
          <label for="dType">Category</label>
          <select id="dType" name="type">
            <?php foreach ($types as $t): ?>
              <option value="<?= e($t) ?>"<?= $val('type') === $t ? ' selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
          <?= $errHtml('type') ?>
        </div>

        <div class="field">
          <label for="dIcon">Emoji icon</label>
          <input type="text" id="dIcon" name="icon" value="<?= e($val('icon')) ?>" maxlength="8" required placeholder="🏝️">
          <?= $errHtml('icon') ?>
        </div>
        <div class="field">
          <label for="dColor">Pin colour</label>
          <div class="color-field">
            <input type="color" id="dColorPicker" value="<?= e(preg_match('/^#[0-9a-f]{6}$/', $val('color')) ? $val('color') : '#2ee6c0') ?>" aria-label="Pick pin colour" data-color-pick>
            <input type="text" id="dColor" name="color" value="<?= e($val('color')) ?>" maxlength="7" pattern="#[0-9a-fA-F]{6}" required data-color-text>
          </div>
          <?= $errHtml('color') ?>
        </div>
        <div class="field">
          <label for="dSort">Sort order <span class="opt">(lower shows first)</span></label>
          <input type="number" id="dSort" name="sort_order" value="<?= e($val('sort_order')) ?>" min="0" max="999" step="1" required>
          <?= $errHtml('sort_order') ?>
        </div>

        <div class="field">
          <label for="dLon">Longitude</label>
          <input type="number" id="dLon" name="lon" value="<?= e($val('lon')) ?>" min="79" max="82.6" step="0.001" required>
          <?= $errHtml('lon') ?>
        </div>
        <div class="field">
          <label for="dLat">Latitude</label>
          <input type="number" id="dLat" name="lat" value="<?= e($val('lat')) ?>" min="5.5" max="10.2" step="0.001" required>
          <?= $errHtml('lat') ?>
        </div>
        <div class="field">
          <label for="dMonths">Best months</label>
          <input type="text" id="dMonths" name="best_months" value="<?= e($val('best_months')) ?>" maxlength="80" placeholder="e.g. Dec–Apr">
          <?= $errHtml('best_months') ?>
        </div>

        <div class="field span3">
          <label for="dShort">Short description <span class="opt">(one line · 10–200 characters)</span></label>
          <input type="text" id="dShort" name="short_desc" value="<?= e($val('short_desc')) ?>" maxlength="200" required>
          <?= $errHtml('short_desc') ?>
        </div>
        <div class="field span3">
          <label for="dDesc">Full description <span class="opt">(shown in the place details modal)</span></label>
          <textarea id="dDesc" name="description" rows="5" maxlength="1500" required><?= e($val('description')) ?></textarea>
          <?= $errHtml('description') ?>
        </div>
        <div class="field span2">
          <label for="dHl">Highlights <span class="opt">(comma separated · up to 8)</span></label>
          <input type="text" id="dHl" name="highlights" value="<?= e($val('highlights')) ?>" maxlength="255" placeholder="Beach walks, Snorkelling, Sunset point">
          <?= $errHtml('highlights') ?>
        </div>
        <div class="field">
          <label for="dCost">Activity cost per person (LKR)</label>
          <input type="number" id="dCost" name="cost" value="<?= e($val('cost')) ?>" min="0" max="500000" step="100" required>
          <?= $errHtml('cost') ?>
        </div>
        <div class="field">
          <label for="dNights">Default nights</label>
          <input type="number" id="dNights" name="nights" value="<?= e($val('nights')) ?>" min="0" max="14" step="1" required>
          <?= $errHtml('nights') ?>
        </div>
        <div class="field span2">
          <label>Visibility</label>
          <div class="check-row">
            <label class="check"><input type="checkbox" name="active" value="1"<?= (int) $val('active') === 1 ? ' checked' : '' ?>><span><b>Live</b><small>Visible on the site &amp; planner</small></span></label>
            <label class="check"><input type="checkbox" name="featured" value="1"<?= (int) $val('featured') === 1 ? ' checked' : '' ?>><span><b>Featured</b><small>Shown in home favourites</small></span></label>
          </div>
          <?= $errHtml('active') ?>
        </div>

        <div class="aform-actions span3">
          <button class="btn teal" type="submit"><?= (int) $editing['id'] > 0 ? 'Save changes' : 'Add destination' ?></button>
          <a class="btn ghost" href="<?= e(base_url('admin/destinations.php')) ?>">Cancel</a>
          <?php if ((int) $editing['id'] > 0): ?>
            <span class="muted small" style="margin-left:auto"><?= $reviewCount ?> review<?= $reviewCount === 1 ? '' : 's' ?> · <?= $favCount ?> wishlist save<?= $favCount === 1 ? '' : 's' ?> · in <?= $tripCount ?> saved trip<?= $tripCount === 1 ? '' : 's' ?></span>
          <?php endif; ?>
        </div>
      </form>

      <?php if ((int) $editing['id'] > 0): ?>
        <section class="apanel danger-zone">
          <div class="apanel-head">
            <div><h2>Danger zone</h2><p>Deleting a place removes its reviews, wishlist saves and stops from saved trips. Existing bookings keep their saved snapshot.</p></div>
            <form method="post" action="<?= e(base_url('admin/destinations.php')) ?>" data-confirm="Delete “<?= e($val('name')) ?>” permanently? Its reviews, wishlist saves and planner stops will be removed. Booking requests already made keep their snapshot." data-confirm-ok="Delete destination" data-danger="1">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
              <button class="btn ghost sm danger-text" type="submit">Delete destination</button>
            </form>
          </div>
        </section>
      <?php endif; ?>
<?php
    require __DIR__ . '/_footer.php';
    exit;
}

/* ------------------------------------------------------------ list view */
$q = trim((string) ($_GET['q'] ?? ''));
$fType = (string) ($_GET['type'] ?? '');
$fState = (string) ($_GET['state'] ?? '');
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE ? OR short_desc LIKE ? OR highlights LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    array_push($params, $like, $like, $like);
}
if (in_array($fType, $types, true)) {
    $where[] = 'type = ?';
    $params[] = $fType;
}
if ($fState === 'live') {
    $where[] = 'active = 1';
} elseif ($fState === 'hidden') {
    $where[] = 'active = 0';
} elseif ($fState === 'featured') {
    $where[] = 'featured = 1';
}
$sql = 'SELECT d.*,
               ROUND(AVG(CASE WHEN r.status = \'approved\' THEN r.rating END), 1) AS rating,
               COUNT(CASE WHEN r.status = \'approved\' THEN 1 END) AS review_count,
               (SELECT COUNT(*) FROM trip_stops ts WHERE ts.destination_id = d.id) AS trip_count,
               (SELECT COUNT(*) FROM favorites f WHERE f.destination_id = d.id) AS fav_count
        FROM destinations d LEFT JOIN reviews r ON r.destination_id = d.id'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' GROUP BY d.id ORDER BY d.sort_order ASC, d.id ASC';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = array_map('destination_cast', $st->fetchAll());

$totalAll = (int) $pdo->query('SELECT COUNT(*) FROM destinations')->fetchColumn();
$listUrl = static function (array $overrides = []) use ($q, $fType, $fState): string {
    $qs = array_filter(array_merge(['q' => $q ?: null, 'type' => $fType ?: null, 'state' => $fState ?: null], $overrides), static fn($v) => $v !== null && $v !== '');
    return base_url('admin/destinations.php' . ($qs ? '?' . http_build_query($qs) : ''));
};

require __DIR__ . '/_header.php';
?>
      <div class="admin-quick">
        <a class="btn sm" href="<?= e(base_url('admin/destinations.php?new=1')) ?>">+ Add destination</a>
        <a class="btn ghost sm" href="<?= e(base_url('index.php#places')) ?>" target="_blank" rel="noopener">View on site ↗</a>
      </div>

      <section class="apanel">
        <div class="chip-row" role="tablist" aria-label="Filter destinations">
          <a class="chip<?= $fState === '' ? ' on' : '' ?>" href="<?= e($listUrl(['state' => null])) ?>">All <span class="chip-count"><?= $totalAll ?></span></a>
          <a class="chip<?= $fState === 'live' ? ' on' : '' ?>" href="<?= e($listUrl(['state' => 'live'])) ?>">Live</a>
          <a class="chip<?= $fState === 'featured' ? ' on' : '' ?>" href="<?= e($listUrl(['state' => 'featured'])) ?>">Featured</a>
          <a class="chip<?= $fState === 'hidden' ? ' on' : '' ?>" href="<?= e($listUrl(['state' => 'hidden'])) ?>">Hidden</a>
          <span class="chip-sep" aria-hidden="true"></span>
          <a class="chip<?= $fType === '' ? ' on' : '' ?>" href="<?= e($listUrl(['type' => null])) ?>">Any type</a>
          <?php foreach ($types as $t): if ($t === 'Culture' || $t === 'Adventure') { continue; } ?>
            <a class="chip<?= $fType === $t ? ' on' : '' ?>" href="<?= e($listUrl(['type' => $t])) ?>"><?= e($t) ?></a>
          <?php endforeach; ?>
        </div>
        <form class="afilters" method="get" action="<?= e(base_url('admin/destinations.php')) ?>">
          <?php if ($fType !== ''): ?><input type="hidden" name="type" value="<?= e($fType) ?>"><?php endif; ?>
          <?php if ($fState !== ''): ?><input type="hidden" name="state" value="<?= e($fState) ?>"><?php endif; ?>
          <div class="field asearch">
            <label for="dQ">Search destinations</label>
            <input type="search" id="dQ" name="q" value="<?= e($q) ?>" placeholder="Name, description or highlight…">
          </div>
          <button class="btn sm" type="submit">Search</button>
          <?php if ($q !== '' || $fType !== '' || $fState !== ''): ?><a class="btn ghost sm" href="<?= e(base_url('admin/destinations.php')) ?>">Reset</a><?php endif; ?>
        </form>
      </section>

      <section class="apanel">
        <div class="apanel-head">
          <div><h2><?= count($rows) ?> destination<?= count($rows) === 1 ? '' : 's' ?></h2><p>Ordered as they appear on the site. Toggle live/featured with one click.</p></div>
        </div>
        <?php if (!$rows): ?>
          <p class="empty">No destinations match these filters.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tbl dest-tbl">
              <thead>
                <tr><th>#</th><th>Destination</th><th>Type</th><th class="num">Cost / night</th><th class="num">Rating</th><th class="num">Used in</th><th>Visible</th><th>Featured</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $d): ?>
                  <tr<?= $d['active'] ? '' : ' class="row-hidden"' ?>>
                    <td><span class="sort-pill"><?= (int) $d['sort_order'] ?></span></td>
                    <td>
                      <div class="dest-cell">
                        <span class="ico-chip" style="--tone:<?= e($d['color']) ?>" aria-hidden="true"><?= $d['icon'] ?></span>
                        <div><b><?= e($d['name']) ?></b><small><?= e(mb_strimwidth($d['short_desc'], 0, 68, '…')) ?></small></div>
                      </div>
                    </td>
                    <td><span class="badge soft"><?= e($d['type']) ?></span></td>
                    <td class="num"><b><?= e(format_rs($d['cost'])) ?></b><small><?= (int) $d['nights'] ?> night<?= (int) $d['nights'] === 1 ? '' : 's' ?> default</small></td>
                    <td class="num"><?php if ($d['review_count'] > 0): ?><b class="gold">★ <?= e(number_format((float) $d['rating'], 1)) ?></b><small><?= (int) $d['review_count'] ?> review<?= (int) $d['review_count'] === 1 ? '' : 's' ?></small><?php else: ?><small>No reviews</small><?php endif; ?></td>
                    <td class="num"><b><?= (int) $d['trip_count'] ?></b> trip<?= (int) $d['trip_count'] === 1 ? '' : 's' ?><small><?= (int) $d['fav_count'] ?> wishlist</small></td>
                    <td>
                      <form method="post" action="<?= e(base_url('admin/destinations.php')) ?>" data-confirm="<?= $d['active'] ? 'Hide “' . e($d['name']) . '” from the site? It disappears from the 3D map, explorer and planner. Existing bookings keep their snapshot.' : 'Make “' . e($d['name']) . '” live again?' ?>" data-confirm-ok="<?= $d['active'] ? 'Hide destination' : 'Make live' ?>"<?= $d['active'] ? ' data-danger="1"' : '' ?>>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_active">
                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                        <button class="switch<?= $d['active'] ? ' on' : '' ?>" type="submit" role="switch" aria-checked="<?= $d['active'] ? 'true' : 'false' ?>" title="<?= $d['active'] ? 'Live — click to hide' : 'Hidden — click to make live' ?>"><span></span><em><?= $d['active'] ? 'Live' : 'Hidden' ?></em></button>
                      </form>
                    </td>
                    <td>
                      <form method="post" action="<?= e(base_url('admin/destinations.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_featured">
                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                        <button class="switch gold<?= $d['featured'] ? ' on' : '' ?>" type="submit" role="switch" aria-checked="<?= $d['featured'] ? 'true' : 'false' ?>" title="<?= $d['featured'] ? 'Featured on home page' : 'Not featured' ?>"<?= $d['active'] ? '' : ' disabled' ?>><span></span><em><?= $d['featured'] ? 'Yes' : 'No' ?></em></button>
                      </form>
                    </td>
                    <td class="tbl-actions">
                      <a class="btn ghost sm" href="<?= e(base_url('admin/destinations.php?edit=' . (int) $d['id'])) ?>">Edit</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
<?php require __DIR__ . '/_footer.php'; ?>
