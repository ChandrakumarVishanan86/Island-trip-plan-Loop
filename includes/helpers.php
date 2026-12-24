<?php
/**
 * Island Loop — shared helpers, auth utilities and data-access functions.
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/pricing.php';

/* =========================================================================
   Output / request helpers
   ========================================================================= */

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_fail(string $error, int $code = 400, array $fields = []): void
{
    json_out(['ok' => false, 'error' => $error, 'fields' => $fields], $code);
}

function json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
    return is_array($data) ? $data : [];
}

function require_method(string ...$allowed): string
{
    $m = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($m, $allowed, true)) {
        json_fail('Method not allowed.', 405);
    }
    return $m;
}

/* =========================================================================
   CSRF
   ========================================================================= */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid($token): bool
{
    return is_string($token) && $token !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/** Verify the X-CSRF-Token header on state-changing API calls. */
function csrf_guard_api(): void
{
    if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        json_fail('Your session expired. Refresh the page and try again.', 403);
    }
}

/** Verify the `csrf` form field. */
function csrf_guard_form(): void
{
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

/* =========================================================================
   Session, redirects, flash messages
   ========================================================================= */

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

function current_user(): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    if (empty($_SESSION['uid'])) {
        return null;
    }
    try {
        $st = db()->prepare('SELECT id, name, email, role, status, created_at FROM users WHERE id = ?');
        $st->execute([(int) $_SESSION['uid']]);
        $u = $st->fetch();
    } catch (Throwable $e) {
        return null;
    }
    if (!$u || $u['status'] !== 'active') {
        unset($_SESSION['uid']);
        return null;
    }
    $u['id'] = (int) $u['id'];
    return $user = $u;
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

/** Page-level login guard. */
function require_login(?string $next = null): array
{
    $u = current_user();
    if ($u) {
        return $u;
    }
    $target = 'login.php';
    if ($next !== null && $next !== '') {
        $target .= '?next=' . rawurlencode($next);
    }
    redirect(base_url($target));
}

function require_admin(): array
{
    $u = require_login('admin/index.php');
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        require __DIR__ . '/forbidden.php';
        exit;
    }
    return $u;
}

/** API-level guards (JSON responses). */
function api_user(): ?array
{
    return current_user();
}

function api_require_login(): array
{
    $u = current_user();
    if (!$u) {
        json_fail('Please sign in to continue.', 401);
    }
    return $u;
}

/* =========================================================================
   Formatting / validation helpers
   ========================================================================= */

function valid_email(string $email): bool
{
    return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $email);
}

function format_rs($n): string
{
    return 'Rs. ' . number_format((float) round((float) $n));
}

/** Five star icons filled up to the rounded rating. */
function stars_html(float $rating): string
{
    $full = (int) round(max(0.0, min(5.0, $rating)));
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $html .= '<svg class="star' . ($i <= $full ? ' on' : '') . '" aria-hidden="true"><use href="#i-star"/></svg>';
    }
    return $html;
}

/** Pretty date like "24 Dec 2026". */
function nice_date(?string $date, string $fallback = 'Flexible'): string
{
    if (!$date) {
        return $fallback;
    }
    $ts = strtotime($date);
    return $ts ? date('j M Y', $ts) : $fallback;
}

/** Status badge metadata for bookings. */
function booking_status_meta(string $status): array
{
    switch ($status) {
        case 'confirmed': return ['Confirmed', 'ok'];
        case 'completed': return ['Completed', 'info'];
        case 'cancelled': return ['Cancelled', 'bad'];
        default:          return ['Pending', 'warn'];
    }
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

/** Only allow local relative redirects such as "index.php?book=1#plan". */
function safe_next(?string $next): string
{
    $next = trim((string) $next);
    if ($next === '' || strlen($next) > 200) {
        return '';
    }
    if (preg_match('#^[a-z0-9_\-./]+(\?[^\s\#]*)?(\#[^\s]*)?$#i', $next) !== 1) {
        return '';
    }
    if (str_starts_with($next, '//') || str_contains($next, '..') || str_contains($next, ':')) {
        return '';
    }
    return $next;
}

function valid_date_str(string $s): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

/* =========================================================================
   Destinations
   ========================================================================= */

function destination_cast(array $d): array
{
    $d['id']           = (int) $d['id'];
    $d['lon']          = (float) $d['lon'];
    $d['lat']          = (float) $d['lat'];
    $d['cost']         = (int) $d['cost'];
    $d['nights']       = (int) $d['nights'];
    $d['rating']       = $d['rating'] !== null ? round((float) $d['rating'], 1) : 0.0;
    $d['review_count'] = (int) ($d['review_count'] ?? 0);
    $d['featured']     = (bool) $d['featured'];
    $d['active']       = isset($d['active']) ? (bool) $d['active'] : true;
    $d['sort_order']   = (int) ($d['sort_order'] ?? 0);
    $hl = $d['highlights'] ?? [];
    $d['highlights'] = is_array($hl) ? array_values($hl) : array_values(array_filter(array_map('trim', explode(',', (string) $hl))));
    return $d;
}

function destinations_all(bool $activeOnly = true): array
{
    $sql = "SELECT d.*,
                   ROUND(AVG(CASE WHEN r.status = 'approved' THEN r.rating END), 1) AS rating,
                   COUNT(CASE WHEN r.status = 'approved' THEN 1 END) AS review_count
            FROM destinations d
            LEFT JOIN reviews r ON r.destination_id = d.id
            " . ($activeOnly ? 'WHERE d.active = 1' : '') . "
            GROUP BY d.id
            ORDER BY d.sort_order ASC, d.id ASC";
    return array_map('destination_cast', db()->query($sql)->fetchAll());
}

function destination_find(int $id, bool $activeOnly = true): ?array
{
    $sql = "SELECT d.*,
                   ROUND(AVG(CASE WHEN r.status = 'approved' THEN r.rating END), 1) AS rating,
                   COUNT(CASE WHEN r.status = 'approved' THEN 1 END) AS review_count
            FROM destinations d
            LEFT JOIN reviews r ON r.destination_id = d.id
            WHERE d.id = ? " . ($activeOnly ? 'AND d.active = 1' : '') . "
            GROUP BY d.id";
    $st = db()->prepare($sql);
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ? destination_cast($row) : null;
}

/** Ordered destination rows for a list of ids. Unknown ids are skipped. */
function destinations_in_order(array $ids, bool $activeOnly = true): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT d.*,
                                ROUND(AVG(CASE WHEN r.status = 'approved' THEN r.rating END), 1) AS rating,
                                COUNT(CASE WHEN r.status = 'approved' THEN 1 END) AS review_count
                         FROM destinations d
                         LEFT JOIN reviews r ON r.destination_id = d.id
                         WHERE d.id IN ($in) " . ($activeOnly ? 'AND d.active = 1' : '') . "
                         GROUP BY d.id");
    $st->execute($ids);
    $byId = [];
    foreach ($st->fetchAll() as $row) {
        $d = destination_cast($row);
        $byId[$d['id']] = $d;
    }
    $out = [];
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

function user_favorite_ids(int $userId): array
{
    $st = db()->prepare('SELECT destination_id FROM favorites WHERE user_id = ?');
    $st->execute([$userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/* =========================================================================
   Reviews
   ========================================================================= */

function review_cast(array $r): array
{
    $r['id']             = (int) $r['id'];
    $r['destination_id'] = (int) $r['destination_id'];
    $r['user_id']        = (int) $r['user_id'];
    $r['rating']         = (int) $r['rating'];
    if (isset($r['name'])) {
        $r['initials'] = user_initials($r['name']);
    }
    return $r;
}

function reviews_for_destination(int $destId, int $limit = 50): array
{
    $st = db()->prepare("SELECT r.id, r.destination_id, r.user_id, r.rating, r.title, r.body, r.status, r.created_at, r.updated_at, u.name
                         FROM reviews r JOIN users u ON u.id = r.user_id
                         WHERE r.destination_id = ? AND r.status = 'approved'
                         ORDER BY r.created_at DESC, r.id DESC LIMIT " . max(1, min(100, $limit)));
    $st->execute([$destId]);
    return array_map('review_cast', $st->fetchAll());
}

function latest_reviews(int $limit = 6, bool $approvedOnly = true): array
{
    $sql = "SELECT r.id, r.destination_id, r.user_id, r.rating, r.title, r.body, r.status, r.created_at, r.updated_at,
                   u.name, d.name AS destination_name, d.icon AS destination_icon
            FROM reviews r
            JOIN users u ON u.id = r.user_id
            JOIN destinations d ON d.id = r.destination_id
            " . ($approvedOnly ? "WHERE r.status = 'approved'" : '') . "
            ORDER BY r.created_at DESC, r.id DESC LIMIT " . max(1, min(50, $limit));
    return array_map(static function (array $r): array {
        $r = review_cast($r);
        $r['destination_name'] = $r['destination_name'] ?? '';
        return $r;
    }, db()->query($sql)->fetchAll());
}

function reviews_summary(int $destId): array
{
    $st = db()->prepare("SELECT COUNT(*) AS c, AVG(rating) AS a FROM reviews WHERE destination_id = ? AND status = 'approved'");
    $st->execute([$destId]);
    $row = $st->fetch();
    return [
        'count' => (int) ($row['c'] ?? 0),
        'avg'   => $row && $row['a'] !== null ? round((float) $row['a'], 1) : 0.0,
    ];
}

/* =========================================================================
   Trips
   ========================================================================= */

function trip_cast(array $t, array $stops = []): array
{
    $addons = json_decode((string) ($t['addons'] ?? '[]'), true);
    return [
        'id'         => (int) $t['id'],
        'title'      => (string) $t['title'],
        'stops'      => array_map('intval', $stops),
        'start_date' => $t['start_date'] ?: null,
        'travellers' => (int) $t['travellers'],
        'style'      => (string) $t['stay_style'],
        'addons'     => is_array($addons) ? array_values(array_intersect(array_keys(ADDONS), $addons)) : [],
        'created_at' => $t['created_at'] ?? null,
        'updated_at' => $t['updated_at'] ?? null,
    ];
}

function trips_for_user(int $userId): array
{
    $st = db()->prepare('SELECT * FROM trips WHERE user_id = ? ORDER BY updated_at DESC, id DESC');
    $st->execute([$userId]);
    $rows = $st->fetchAll();
    if (!$rows) {
        return [];
    }
    $ids = array_map(static fn($r) => (int) $r['id'], $rows);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $s   = db()->prepare("SELECT trip_id, destination_id FROM trip_stops WHERE trip_id IN ($in) ORDER BY trip_id, position ASC");
    $s->execute($ids);
    $map = [];
    foreach ($s->fetchAll() as $r) {
        $map[(int) $r['trip_id']][] = (int) $r['destination_id'];
    }
    $out = [];
    foreach ($rows as $r) {
        $out[] = trip_cast($r, $map[(int) $r['id']] ?? []);
    }
    return $out;
}

function trip_owned(int $tripId, int $userId): ?array
{
    $st = db()->prepare('SELECT * FROM trips WHERE id = ? AND user_id = ?');
    $st->execute([$tripId, $userId]);
    $t = $st->fetch();
    if (!$t) {
        return null;
    }
    $s = db()->prepare('SELECT destination_id FROM trip_stops WHERE trip_id = ? ORDER BY position ASC');
    $s->execute([$tripId]);
    return trip_cast($t, array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)));
}

function replace_trip_stops(int $tripId, array $stops): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM trip_stops WHERE trip_id = ?');
    $del->execute([$tripId]);
    $ins = $pdo->prepare('INSERT INTO trip_stops (trip_id, destination_id, position) VALUES (?, ?, ?)');
    foreach (array_values($stops) as $i => $destId) {
        $ins->execute([$tripId, (int) $destId, $i]);
    }
}

/**
 * Validate + normalise trip fields from a JSON body.
 * Only keys present in $body are returned, so it works for POST and PATCH.
 *
 * @return array{fields:array,errors:array<string,string>}
 */
function validate_trip_body(array $body, bool $creating): array
{
    $f = [];
    $err = [];

    if (array_key_exists('title', $body)) {
        $title = trim((string) $body['title']);
        if (mb_strlen($title) > 80) {
            $err['title'] = 'Keep the trip name under 80 characters.';
        } else {
            $f['title'] = $title !== '' ? $title : 'My Sri Lanka trip';
        }
    } elseif ($creating) {
        $f['title'] = 'My Sri Lanka trip';
    }

    if (array_key_exists('stops', $body)) {
        if (!is_array($body['stops'])) {
            $err['stops'] = 'Stops must be a list of places.';
        } else {
            $ids = [];
            foreach ($body['stops'] as $s) {
                if (is_int($s) || (is_string($s) && ctype_digit($s))) {
                    $ids[] = (int) $s;
                } else {
                    $err['stops'] = 'Stops must be a list of places.';
                    break;
                }
            }
            $ids = array_values(array_unique($ids));
            if (!isset($err['stops'])) {
                if ($creating && count($ids) === 0) {
                    $err['stops'] = 'Add at least one place to your trip.';
                } elseif (count($ids) > MAX_STOPS) {
                    $err['stops'] = 'A trip can have at most ' . MAX_STOPS . ' stops.';
                } else {
                    $found = destinations_in_order($ids, false);
                    if (count($found) !== count($ids)) {
                        $err['stops'] = 'One of the selected places no longer exists.';
                    } else {
                        $f['stops'] = $ids;
                    }
                }
            }
        }
    } elseif ($creating) {
        $err['stops'] = 'Add at least one place to your trip.';
    }

    if (array_key_exists('start_date', $body)) {
        $d = trim((string) ($body['start_date'] ?? ''));
        if ($d === '') {
            $f['start_date'] = null;
        } elseif (!valid_date_str($d)) {
            $err['start_date'] = 'Choose a valid start date.';
        } elseif ($d < date('Y-m-d')) {
            $err['start_date'] = 'Start date cannot be in the past.';
        } elseif ($d > date('Y-m-d', strtotime('+2 years'))) {
            $err['start_date'] = 'Start date is too far in the future.';
        } else {
            $f['start_date'] = $d;
        }
    } elseif ($creating) {
        $f['start_date'] = null;
    }

    if (array_key_exists('travellers', $body)) {
        $n = filter_var($body['travellers'], FILTER_VALIDATE_INT);
        if ($n === false || $n < 1 || $n > MAX_TRAVELLERS) {
            $err['travellers'] = 'Travellers must be between 1 and ' . MAX_TRAVELLERS . '.';
        } else {
            $f['travellers'] = $n;
        }
    } elseif ($creating) {
        $f['travellers'] = 2;
    }

    if (array_key_exists('style', $body)) {
        $s = (string) $body['style'];
        if (!isset(STAY_STYLES[$s])) {
            $err['style'] = 'Choose a valid stay style.';
        } else {
            $f['style'] = $s;
        }
    } elseif ($creating) {
        $f['style'] = 'comfort';
    }

    if (array_key_exists('addons', $body)) {
        if (!is_array($body['addons'])) {
            $err['addons'] = 'Add-ons must be a list.';
        } else {
            $clean = [];
            foreach ($body['addons'] as $a) {
                $a = (string) $a;
                if (isset(ADDONS[$a])) {
                    $clean[] = $a;
                }
            }
            $f['addons'] = array_values(array_unique($clean));
        }
    } elseif ($creating) {
        $f['addons'] = [];
    }

    return ['fields' => $f, 'errors' => $err];
}

/* =========================================================================
   Bookings
   ========================================================================= */

function booking_cast(array $b): array
{
    $route  = json_decode((string) ($b['route_json'] ?? '[]'), true);
    $addons = json_decode((string) ($b['addons_json'] ?? '[]'), true);
    $b['id']              = (int) $b['id'];
    $b['user_id']         = $b['user_id'] !== null ? (int) $b['user_id'] : null;
    $b['trip_id']         = $b['trip_id'] !== null ? (int) $b['trip_id'] : null;
    $b['travellers']      = (int) $b['travellers'];
    $b['nights']          = (int) $b['nights'];
    $b['distance_km']     = (int) $b['distance_km'];
    $b['stay_cost']       = (int) $b['stay_cost'];
    $b['activities_cost'] = (int) $b['activities_cost'];
    $b['transport_cost']  = (int) $b['transport_cost'];
    $b['addons_cost']     = (int) $b['addons_cost'];
    $b['service_fee']     = (int) $b['service_fee'];
    $b['total']           = (int) $b['total'];
    $b['route']           = is_array($route) ? $route : [];
    $b['addons']          = is_array($addons) ? $addons : [];
    $b['style_label']     = STAY_STYLES[$b['stay_style']]['label'] ?? ucfirst((string) $b['stay_style']);
    return $b;
}

function bookings_for_user(int $userId): array
{
    $st = db()->prepare('SELECT * FROM bookings WHERE user_id = ? ORDER BY created_at DESC, id DESC');
    $st->execute([$userId]);
    return array_map('booking_cast', $st->fetchAll());
}

function booking_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM bookings WHERE share_token = ?');
    $st->execute([$token]);
    $b = $st->fetch();
    return $b ? booking_cast($b) : null;
}

function booking_by_ref(string $ref): ?array
{
    $st = db()->prepare('SELECT * FROM bookings WHERE ref = ?');
    $st->execute([$ref]);
    $b = $st->fetch();
    return $b ? booking_cast($b) : null;
}

function generate_booking_ref(): string
{
    $st = db()->prepare('SELECT 1 FROM bookings WHERE ref = ?');
    for ($i = 0; $i < 10; $i++) {
        $ref = 'IL-' . date('y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $st->execute([$ref]);
        if (!$st->fetchColumn()) {
            return $ref;
        }
    }
    return 'IL-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/* =========================================================================
   Site-wide stats
   ========================================================================= */

function landing_stats(): array
{
    $pdo = db();
    $avg = $pdo->query("SELECT AVG(rating) FROM reviews WHERE status = 'approved'")->fetchColumn();
    return [
        'destinations' => (int) $pdo->query('SELECT COUNT(*) FROM destinations WHERE active = 1')->fetchColumn(),
        'rating'       => $avg !== null && $avg !== false ? round((float) $avg, 1) : 0.0,
        'travellers'   => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'bookings'     => (int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn(),
    ];
}

/** Best-effort HTTP GET used for the weather proxy. */
function http_get(string $url, int $timeout = 6): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'IslandLoop/1.0',
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($res !== false && $code >= 200 && $code < 300) ? (string) $res : null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => false]]);
    $res = @file_get_contents($url, false, $ctx);
    return $res !== false ? $res : null;
}
