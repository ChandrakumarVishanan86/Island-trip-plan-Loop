<?php
/**
 * Island Loop — end-to-end flow tests (CLI only).
 *
 *   php tests/flows.php
 *
 * Needs the app reachable at http://localhost/islandloop (override with ISLANDLOOP_URL).
 * Creates and cleans up its own QA users, trips, bookings, reviews and destinations.
 */
declare(strict_types=1);
error_reporting(E_ALL & ~E_DEPRECATED);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }

$BASE = rtrim(getenv('ISLANDLOOP_URL') ?: 'http://localhost/islandloop', '/');
$APP  = dirname(__DIR__);
require $APP . '/includes/config.php';
require $APP . '/includes/db.php';
require $APP . '/includes/helpers.php';
$pdo = db();

$pass = 0; $fail = 0;
function t(string $label, bool $cond, string $extra = ''): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $label\n"; }
    else { $fail++; echo "FAIL  $label" . ($extra !== '' ? "  << $extra" : '') . "\n"; }
}
function section(string $s): void { echo "\n== $s ==\n"; }
function dbval(string $sql, array $p = []) { global $pdo; $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function dbrow(string $sql, array $p = []) { global $pdo; $st = $pdo->prepare($sql); $st->execute($p); return $st->fetch(PDO::FETCH_ASSOC) ?: null; }

class S {
    public string $jar;
    public string $csrf = '';
    public ?string $body_last = null;
    public function __construct() { $this->jar = sys_get_temp_dir() . '/il_flow_' . bin2hex(random_bytes(4)) . '.txt'; }
    public function __destruct() { @unlink($this->jar); }
    public function req(string $method, string $url, $data = null, bool $follow = true, bool $json = false): array {
        $ch = curl_init($url);
        $headers = ['User-Agent: IslandLoopFlow/1.0'];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 30, CURLOPT_HEADER => true,
        ]);
        if ($method !== 'GET') {
            if ($json) {
                // API calls: PATCH/DELETE need CUSTOMREQUEST; POST is a normal POST.
                if ($method !== 'POST') { curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method); }
                curl_setopt($ch, CURLOPT_POST, true);
                $headers[] = 'Content-Type: application/json';
                $headers[] = 'X-CSRF-Token: ' . $this->csrf;
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data ?? []));
            } else {
                // HTML forms: only plain POST + follow (curl switches to GET on 302).
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data ?? []));
            }
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $eff = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        $head = substr($raw, 0, $hs);
        $body = substr($raw, $hs);
        if (!$follow && preg_match('/^Location:\s*(.+)$/mi', $head, $m)) { $loc = trim($m[1]); }
        if (preg_match('/name="csrf"\s+value="([a-f0-9]+)"/', $body, $m)) { $this->csrf = $m[1]; }
        return ['code' => $code, 'body' => $body, 'loc' => $loc, 'url' => $eff];
    }
    public function api(string $method, string $path, array $payload = []): array {
        $r = $this->req($method, rtrim($GLOBALS['BASE'], '/') . '/' . ltrim($path, '/'), $payload, true, true);
        $r['json'] = json_decode($r['body'], true) ?: [];
        return $r;
    }
}

/* ---- pre-clean old QA artefacts from interrupted runs ---- */
foreach ($pdo->query("SELECT id FROM users WHERE email LIKE 'qa\\_%@example.com'")->fetchAll(PDO::FETCH_COLUMN) as $oldUid) {
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([(int) $oldUid]);
}
$pdo->exec("DELETE FROM bookings WHERE email LIKE 'qa\\_%@example.com'");
$pdo->exec("DELETE FROM newsletter WHERE email LIKE 'qa\\_%@example.com'");
$pdo->exec("DELETE FROM destinations WHERE name LIKE 'QA Cove %'");

$suffix = substr(uniqid(), -6);
$email  = "qa_$suffix@example.com";
$future = date('Y-m-d', strtotime('+21 days'));
$past   = date('Y-m-d', strtotime('-3 days'));
$U = new S(); $G = new S(); $A = new S(); $L = new S(); $D = new S(); $T = new S();
$B = $BASE;

/* ====================================================== 1. Register */
section('Register');
$r = $U->req('GET', "$B/register.php");
$csrf = $U->csrf;
t('register page + csrf', $r['code'] === 200 && $csrf !== '');
$r = $U->req('POST', "$B/register.php", ['csrf' => $csrf, 'name' => 'A', 'email' => 'not-an-email', 'password' => 'short', 'confirm' => 'x']);
t('register invalid rejected (200 + field errors)', $r['code'] === 200 && stripos($r['body'], 'Tell us your name') !== false && stripos($r['body'], 'Enter a valid email address') !== false && stripos($r['body'], 'at least 8 characters') !== false, 'code ' . $r['code']);
$r = $U->req('POST', "$B/register.php", ['csrf' => $csrf, 'name' => 'Test Traveller', 'email' => $email, 'password' => 'Test@1234', 'confirm' => 'Test@1234', 'next' => '']);
$welcomeOk = $r['code'] === 200 && strpos($r['url'], 'dashboard.php') !== false && stripos($r['body'], 'Traveller dashboard') !== false && stripos($r['body'], 'Welcome to Island Loop, Test!') !== false;
t('register valid -> dashboard with welcome flash', $welcomeOk, 'code ' . $r['code'] . ' url ' . $r['url'] . ' body: ' . ($r['code'] >= 500 ? substr(strip_tags($r['body']), 0, 400) : ''));
$uid = (int) dbval('SELECT id FROM users WHERE email = ?', [$email]);
t('user row created', $uid > 0);
$D->req('GET', "$B/register.php");
$r = $D->req('POST', "$B/register.php", ['csrf' => $D->csrf, 'name' => 'Dup User', 'email' => $email, 'password' => 'Test@1234', 'confirm' => 'Test@1234']);
t('duplicate email rejected', $r['code'] === 200 && stripos($r['body'], 'already') !== false);

/* ====================================================== 2. User APIs */
section('Traveller APIs');
$U->req('GET', "$B/dashboard.php");
$api = fn(string $m, string $p, array $d = []) => $U->api($m, $p, $d);

$r = $api('POST', 'api/favorites.php', ['destination_id' => 11]);
t('favorite add', ($r['json']['ok'] ?? false) === true && ($r['json']['favorited'] ?? null) === true);
$r = $api('POST', 'api/favorites.php', ['destination_id' => 11]);
t('favorite toggle off', ($r['json']['favorited'] ?? null) === false);
$api('POST', 'api/favorites.php', ['destination_id' => 11]);

$r = $api('POST', 'api/trips.php', ['title' => 'QA Loop', 'stops' => [2, 4, 6], 'start_date' => $future, 'travellers' => 4, 'style' => 'comfort', 'addons' => ['pickup', 'guide']]);
$trip = $r['json']['trip'] ?? [];
$tid  = (int) ($trip['id'] ?? 0);
t('trip create 201', $r['code'] === 201 && $tid > 0 && $trip['stops'] === [2, 4, 6] && $trip['start_date'] === $future, 'code ' . $r['code'] . ' ' . substr($r['body'], 0, 200));
$r = $api('PATCH', 'api/trips.php', ['id' => $tid, 'title' => 'QA Loop Updated', 'stops' => [2, 4, 6, 8]]);
t('trip patch title+stops', ($r['json']['ok'] ?? false) && $r['json']['trip']['stops'] === [2, 4, 6, 8] && $r['json']['trip']['title'] === 'QA Loop Updated');
$r = $api('PATCH', 'api/trips.php', ['id' => $tid, 'start_date' => $past]);
t('trip patch rejects past date (422)', $r['code'] === 422 && isset($r['json']['fields']['start_date']));
$r = $api('GET', 'api/trips.php');
t('trip list contains new trip', count(array_filter($r['json']['trips'] ?? [], fn($x) => $x['id'] === $tid)) === 1);

$r = $api('POST', 'api/bookings.php', ['trip_id' => $tid, 'start_date' => $past, 'name' => 'Test Traveller', 'email' => $email]);
t('booking past date rejected (422)', $r['code'] === 422 && isset($r['json']['fields']['start_date']));
$r = $api('POST', 'api/bookings.php', ['trip_id' => $tid, 'start_date' => $future, 'name' => 'Test Traveller', 'email' => $email, 'phone' => '+94 77 123 4567', 'notes' => 'QA booking', 'travellers' => 4, 'style' => 'comfort', 'addons' => ['pickup', 'guide']]);
$bk = $r['json']['booking'] ?? [];
$bid = (int) ($bk['id'] ?? 0);
$bRef = (string) ($bk['ref'] ?? '');
$bToken = (string) ($bk['share_token'] ?? '');
t('booking create 201', $r['code'] === 201 && $bid > 0 && $bk['status'] === 'pending' && $bk['total'] > 0, 'code ' . $r['code'] . ' ' . substr($r['body'], 0, 240));
$expect = compute_estimate(destinations_in_order([2, 4, 6, 8]), 4, 'comfort', ['pickup', 'guide'], $future);
t('booking server total matches compute_estimate', $bid > 0 && (int) $bk['total'] === (int) $expect['total'] && (int) $bk['nights'] === (int) $expect['nights'], 'got ' . ($bk['total'] ?? '?') . ' expect ' . $expect['total']);
$st = $pdo->prepare('SELECT * FROM trips WHERE id = ?'); $st->execute([$tid]); $tr = $st->fetch();
t('trip synced from booking', $tr && $tr['travellers'] == 4 && $tr['start_date'] === $future && $tr['stay_style'] === 'comfort');

$r = $api('PATCH', 'api/bookings.php', ['id' => $bid, 'action' => 'cancel']);
t('booking cancel via API', ($r['json']['ok'] ?? false) && $r['json']['booking']['status'] === 'cancelled');
$r = $api('PATCH', 'api/bookings.php', ['id' => $bid, 'action' => 'cancel']);
t('booking cancel again rejected (422)', $r['code'] === 422);

$r = $api('POST', 'api/reviews.php', ['destination_id' => 13, 'rating' => 5, 'title' => 'QA review to delete', 'body' => 'This QA review body is long enough to pass validation rules.']);
t('review create (dest 13)', ($r['json']['ok'] ?? false) && ($r['json']['summary']['count'] ?? 0) >= 1);
$r = $api('POST', 'api/reviews.php', ['destination_id' => 12, 'rating' => 4, 'title' => 'QA review to moderate', 'body' => 'Second QA review body used for admin moderation checks.']);
t('review create (dest 12)', ($r['json']['ok'] ?? false));
$r = $api('POST', 'api/reviews.php', ['destination_id' => 12, 'rating' => 4, 'title' => 'QA edited', 'body' => 'short']);
t('review validation error (422)', $r['code'] === 422 && isset($r['json']['fields']['body']));
$r = $api('POST', 'api/newsletter.php', ['email' => $email]);
t('newsletter subscribe', ($r['json']['ok'] ?? false) && stripos($r['json']['message'] ?? '', 'Subscribed') !== false);
$r = $api('POST', 'api/newsletter.php', ['email' => $email]);
t('newsletter duplicate friendly', ($r['json']['ok'] ?? false) && stripos($r['json']['message'] ?? '', 'already') !== false);

/* ====================================================== 3. Itinerary public */
section('Itinerary (public share link)');
$r = $G->req('GET', "$B/itinerary.php?token=$bToken");
t('public itinerary 200', $r['code'] === 200 && strpos($r['body'], $bRef) !== false && stripos($r['body'], 'Day by day') !== false);
t('itinerary days count = nights + 1', substr_count($r['body'], 'class="day-card') === (int) $expect['nights'] + 1, 'cards ' . substr_count($r['body'], 'class="day-card') . ' nights ' . $expect['nights']);
t('public itinerary masks email', strpos($r['body'], $email) === false && stripos($r['body'], 'Hidden on shared links') !== false);
t('public itinerary shows no admin note yet', strpos($r['body'], 'A note from our team') === false);

/* ====================================================== 4. Dashboard */
section('Dashboard (traveller)');
$r = $U->req('GET', "$B/dashboard.php");
t('dashboard shows trip, booking, wishlist, reviews', strpos($r['body'], 'QA Loop Updated') !== false && strpos($r['body'], $bRef) !== false && strpos($r['body'], 'Jaffna') !== false && strpos($r['body'], 'QA review to delete') !== false && strpos($r['body'], 'QA review to moderate') !== false);
$csrf = $U->csrf;

$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'remove_favorite', 'destination_id' => 11]);
t('dashboard remove favorite', $r['code'] === 200 && stripos($r['body'], 'Removed from your wishlist') !== false && (int) dbval('SELECT COUNT(*) FROM favorites WHERE user_id = ?', [$uid]) === 0);

$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'cancel_booking', 'id' => $bid]);
t('dashboard cancel already-cancelled booking -> error', stripos($r['body'], 'can no longer be cancelled') !== false);

$rev13 = (int) dbval('SELECT id FROM reviews WHERE user_id = ? AND destination_id = 13', [$uid]);
$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'delete_review', 'id' => $rev13]);
t('dashboard delete review', $r['code'] === 200 && (int) dbval('SELECT COUNT(*) FROM reviews WHERE id = ?', [$rev13]) === 0);

$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'profile', 'name' => 'Test Traveller QA', 'email' => $email]);
t('dashboard profile update', $r['code'] === 200 && stripos($r['body'], 'Profile updated') !== false && dbval('SELECT name FROM users WHERE id = ?', [$uid]) === 'Test Traveller QA');
$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'profile', 'name' => 'Test Traveller QA', 'email' => 'bad-email']);
t('dashboard profile invalid email rejected', stripos($r['body'], 'valid email') !== false && (int) dbval('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) === 1);

$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'password', 'current_password' => 'Wrong@123', 'new_password' => 'NewPass@123', 'confirm_password' => 'NewPass@123']);
t('dashboard password wrong current rejected', stripos($r['body'], 'current password is incorrect') !== false);
$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'password', 'current_password' => 'Test@1234', 'new_password' => 'NewPass@123', 'confirm_password' => 'NewPass@123']);
t('dashboard password changed', $r['code'] === 200 && stripos($r['body'], 'Password changed') !== false, 'code ' . $r['code']);
$csrf = $U->csrf;
$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'password', 'current_password' => 'NewPass@123', 'new_password' => 'Test@1234', 'confirm_password' => 'Test@1234']);
t('dashboard password changed back', $r['code'] === 200 && stripos($r['body'], 'Password changed') !== false, 'code ' . $r['code']);
$csrf = $U->csrf;

$r = $U->req('POST', "$B/dashboard.php", ['csrf' => $csrf, 'action' => 'delete_trip', 'id' => $tid]);
t('dashboard delete trip; booking kept with trip_id NULL', $r['code'] === 200 && (int) dbval('SELECT COUNT(*) FROM trips WHERE id = ?', [$tid]) === 0 && dbval('SELECT trip_id FROM bookings WHERE id = ?', [$bid]) === null);

$r = $U->req('POST', "$B/logout.php", ['csrf' => $csrf]);
t('logout', $r['code'] === 200 && strpos($r['url'], 'index.php') !== false);

/* ====================================================== 5. Login + lockout */
section('Login & lockout');
$U->req('GET', "$B/login.php");
$r = $U->req('POST', "$B/login.php", ['csrf' => $U->csrf, 'email' => $email, 'password' => 'Test@1234', 'next' => '']);
t('login with changed-back password works', $r['code'] === 200 && strpos($r['url'], 'dashboard.php') !== false, 'code ' . $r['code'] . ' url ' . $r['url']);
$U->req('POST', "$B/logout.php", ['csrf' => $U->csrf]);

$D->req('GET', "$B/login.php");
$lockMsg = '';
for ($i = 1; $i <= 5; $i++) {
    $r = $D->req('POST', "$B/login.php", ['csrf' => $D->csrf, 'email' => 'demo@islandloop.lk', 'password' => 'Wrong@' . $i]);
    if ($i === 1) { t('wrong password shows error', stripos($r['body'], 'incorrect') !== false || stripos($r['body'], 'Invalid') !== false); }
    if ($i === 5) { $lockMsg = stripos($r['body'], 'Too many attempts') !== false ? 'locked' : 'no-lock'; }
}
t('5th failed attempt locks for 60s', $lockMsg === 'locked');
$r = $D->req('POST', "$B/login.php", ['csrf' => $D->csrf, 'email' => 'demo@islandloop.lk', 'password' => 'Demo@1234']);
t('correct password blocked while locked', stripos($r['body'], 'Too many attempts') !== false && strpos($r['url'], 'dashboard.php') === false);

/* ====================================================== 6. Admin */
section('Admin (destinations)');
$r = $A->req('GET', "$B/login.php");
$r = $A->req('POST', "$B/login.php", ['csrf' => $A->csrf, 'email' => 'admin@islandloop.lk', 'password' => 'Admin@123', 'next' => '']);
t('admin login lands on admin panel', $r['code'] === 200 && strpos($r['url'], 'admin/index.php') !== false, $r['url']);
$A->req('GET', "$B/admin/destinations.php?new=1");
$csrfA = $A->csrf;
$destFields = ['csrf' => $csrfA, 'action' => 'save', 'id' => '0', 'name' => "QA Cove $suffix", 'type' => 'Beach', 'icon' => '🏖️', 'lon' => '80.123', 'lat' => '6.456', 'cost' => '4000', 'nights' => '1', 'short_desc' => 'A quiet QA beach used for automated checks.', 'description' => 'Longer QA description that easily passes the twenty character minimum for destinations.', 'highlights' => 'Sand, Surf, Sunsets', 'best_months' => 'Jan–Mar', 'color' => '#2ee6c0', 'sort_order' => '50', 'active' => '1'];
$r = $A->req('POST', "$B/admin/destinations.php", $destFields);
$newId = (int) dbval('SELECT id FROM destinations WHERE name = ?', ["QA Cove $suffix"]);
t('destination create', $newId > 0 && strpos($r['url'], 'edit=' . $newId) !== false && stripos($r['body'], 'added to the island') !== false, 'url ' . $r['url'] . ' code ' . $r['code']);
$r = $A->req('POST', "$B/admin/destinations.php", array_merge($destFields, ['id' => (string) $newId, 'name' => 'X', 'lon' => '99', 'icon' => '']));
t('destination invalid edit rejected with field errors', $r['code'] === 200 && stripos($r['body'], 'Name must be 2') !== false && stripos($r['body'], 'Longitude must be') !== false && dbval('SELECT name FROM destinations WHERE id = ?', [$newId]) === "QA Cove $suffix");
$r = $A->req('POST', "$B/admin/destinations.php", ['csrf' => $A->csrf, 'action' => 'toggle_featured', 'id' => $newId]);
t('destination toggle featured', (int) dbval('SELECT featured FROM destinations WHERE id = ?', [$newId]) === 1 && stripos($r['body'], 'featured on the home page') !== false);
$r = $A->req('POST', "$B/admin/destinations.php", ['csrf' => $A->csrf, 'action' => 'toggle_active', 'id' => $newId]);
t('destination hide (active=0)', (int) dbval('SELECT active FROM destinations WHERE id = ?', [$newId]) === 0 && stripos($r['body'], 'hidden from the site') !== false);
$home = $G->req('GET', "$B/index.php");
t('hidden destination not on home boot', strpos($home['body'], "QA Cove $suffix") === false);
$r = $A->req('POST', "$B/admin/destinations.php", ['csrf' => $A->csrf, 'action' => 'toggle_active', 'id' => $newId]);
$home = $G->req('GET', "$B/index.php");
t('destination live again & on home', (int) dbval('SELECT active FROM destinations WHERE id = ?', [$newId]) === 1 && strpos($home['body'], "QA Cove $suffix") !== false);

section('Admin (bookings)');
$bk3 = dbrow('SELECT * FROM bookings WHERE id = 3');
$r = $A->req('GET', "$B/admin/bookings.php?view=3");
t('booking 3 view', $r['code'] === 200 && strpos($r['body'], $bk3['ref']) !== false);
$r = $A->req('POST', "$B/admin/bookings.php?view=3", ['csrf' => $A->csrf, 'action' => 'update', 'id' => '3', 'status' => 'confirmed', 'admin_note' => 'QA note — driver confirmed.']);
$row3 = dbrow('SELECT status, admin_note FROM bookings WHERE id = 3');
t('booking 3 status/note updated', $r['code'] === 200 && $row3['status'] === 'confirmed' && $row3['admin_note'] === 'QA note — driver confirmed.', 'code ' . $r['code']);
$it = $G->req('GET', "$B/itinerary.php?token=" . $bk3['share_token']);
t('admin note appears on traveller itinerary', strpos($it['body'], 'QA note — driver confirmed.') !== false);
$r = $A->req('POST', "$B/admin/bookings.php?view=3", ['csrf' => $A->csrf, 'action' => 'update', 'id' => '3', 'status' => 'bogus', 'admin_note' => 'x']);
t('invalid booking status rejected', dbval('SELECT status FROM bookings WHERE id = 3') === 'confirmed' && stripos($r['body'], 'valid booking status') !== false);
$r = $A->req('POST', "$B/admin/bookings.php?view=3", ['csrf' => $A->csrf, 'action' => 'update', 'id' => '3', 'status' => $bk3['status'], 'admin_note' => $bk3['admin_note']]);
t('booking 3 restored', dbval('SELECT status FROM bookings WHERE id = 3') === $bk3['status'] && dbval('SELECT admin_note FROM bookings WHERE id = 3') === $bk3['admin_note']);

section('Admin (reviews)');
$rev12 = dbrow('SELECT r.*, u.email FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.user_id = ? AND r.destination_id = 12', [$uid]);
$r = $A->req('GET', "$B/admin/reviews.php?q=" . rawurlencode($email));
t('admin reviews search finds QA review', $rev12 && strpos($r['body'], 'QA review to moderate') !== false);
$r = $A->req('POST', "$B/admin/reviews.php", ['csrf' => $A->csrf, 'action' => 'status', 'id' => $rev12['id'], 'status' => 'hidden', 'back' => 'admin/reviews.php?status=hidden']);
t('admin hides review', dbval('SELECT status FROM reviews WHERE id = ?', [$rev12['id']]) === 'hidden' && stripos($r['body'], 'now hidden') !== false, 'code ' . $r['code']);
$pub = $G->req('GET', "$B/api/reviews.php?destination_id=12");
t('hidden review not in public API', strpos($pub['body'], 'QA review to moderate') === false);
$r = $A->req('POST', "$B/admin/reviews.php", ['csrf' => $A->csrf, 'action' => 'status', 'id' => $rev12['id'], 'status' => 'approved', 'back' => 'admin/reviews.php']);
t('admin publishes review again', dbval('SELECT status FROM reviews WHERE id = ?', [$rev12['id']]) === 'approved');
$r = $A->req('POST', "$B/admin/reviews.php", ['csrf' => $A->csrf, 'action' => 'delete', 'id' => $rev12['id'], 'back' => 'admin/reviews.php']);
t('admin deletes review', (int) dbval('SELECT COUNT(*) FROM reviews WHERE id = ?', [$rev12['id']]) === 0 && stripos($r['body'], 'was deleted') !== false);

section('Admin (users)');
$r = $A->req('GET', "$B/admin/users.php?view=$uid");
t('admin user view', $r['code'] === 200 && strpos($r['body'], $email) !== false && stripos($r['body'], 'Account details') !== false);
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'save', 'id' => $uid, 'name' => 'Test Traveller Renamed', 'email' => $email, 'role' => 'user', 'back_view' => $uid]);
t('admin saves user details', $r['code'] === 200 && dbval('SELECT name FROM users WHERE id = ?', [$uid]) === 'Test Traveller Renamed');
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'toggle_role', 'id' => $uid, 'back_view' => $uid]);
t('admin promotes user', dbval('SELECT role FROM users WHERE id = ?', [$uid]) === 'admin');
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'toggle_role', 'id' => $uid, 'back_view' => $uid]);
t('admin demotes user', dbval('SELECT role FROM users WHERE id = ?', [$uid]) === 'user');
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'toggle_status', 'id' => $uid, 'back_view' => $uid]);
t('admin blocks user', dbval('SELECT status FROM users WHERE id = ?', [$uid]) === 'blocked');
$T->req('GET', "$B/login.php");
$r = $T->req('POST', "$B/login.php", ['csrf' => $T->csrf, 'email' => $email, 'password' => 'Test@1234']);
t('blocked user cannot sign in', stripos($r['body'], 'blocked') !== false && strpos($r['url'], 'dashboard.php') === false);
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'toggle_status', 'id' => $uid, 'back_view' => $uid]);
t('admin unblocks user', dbval('SELECT status FROM users WHERE id = ?', [$uid]) === 'active');

$A->req('GET', "$B/admin/users.php?view=1");
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'toggle_status', 'id' => 1, 'back_view' => 1]);
t('admin cannot block self', dbval('SELECT status FROM users WHERE id = 1') === 'active' && stripos($r['body'], 'cannot block your own') !== false);
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'toggle_role', 'id' => 1, 'back_view' => 1]);
t('admin cannot demote self', dbval('SELECT role FROM users WHERE id = 1') === 'admin' && stripos($r['body'], 'cannot change your own role') !== false);
$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'delete', 'id' => 1, 'back_view' => 1]);
t('admin cannot delete self', (int) dbval('SELECT COUNT(*) FROM users WHERE id = 1') === 1 && stripos($r['body'], 'cannot delete your own account') !== false);

$r = $A->req('POST', "$B/admin/users.php", ['csrf' => $A->csrf, 'action' => 'delete', 'id' => $uid]);
t('admin deletes test user', (int) dbval('SELECT COUNT(*) FROM users WHERE id = ?', [$uid]) === 0, 'code ' . $r['code']);
t('deleted user bookings kept as guest (user_id NULL)', dbval('SELECT user_id FROM bookings WHERE id = ?', [$bid]) === null && dbval('SELECT ref FROM bookings WHERE id = ?', [$bid]) === $bRef);
t('deleted user reviews cascaded', (int) dbval('SELECT COUNT(*) FROM reviews WHERE user_id = ?', [$uid]) === 0);

$A->req('GET', "$B/admin/destinations.php?edit=$newId");
$r = $A->req('POST', "$B/admin/destinations.php", ['csrf' => $A->csrf, 'action' => 'delete', 'id' => $newId]);
t('destination delete', (int) dbval('SELECT COUNT(*) FROM destinations WHERE id = ?', [$newId]) === 0 && stripos($r['body'], 'deleted') !== false);

/* ====================================================== cleanup */
$pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$bid]);
$pdo->prepare('DELETE FROM newsletter WHERE email = ?')->execute([$email]);
$pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
$pdo->prepare('DELETE FROM destinations WHERE name = ?')->execute(["QA Cove $suffix"]);
$pdo->prepare('DELETE FROM reviews WHERE user_id = ?')->execute([$uid]);
$pdo->prepare('DELETE FROM trips WHERE user_id = ?')->execute([$uid]);

echo "\n==============================\nPASS: $pass   FAIL: $fail\n";
exit($fail > 0 ? 1 : 0);
