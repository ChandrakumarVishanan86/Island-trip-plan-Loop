<?php
/**
 * api/trips.php — saved trips for the signed-in user.
 *  GET                  → list trips (with stops, latest booking status)
 *  POST   {stops, ...}  → create a trip
 *  PATCH  {id, ...}     → update title / stops / start_date / travellers / style / addons
 *  DELETE {id}          → delete a trip
 */
declare(strict_types=1);
require __DIR__ . '/_init.php';

$method = require_method('GET', 'POST', 'PATCH', 'DELETE');
$user = api_require_login();
$pdo = db();

/** Attach latest booking (ref + status) to each trip. */
function trips_with_booking(int $userId): array
{
    $trips = trips_for_user($userId);
    if (!$trips) {
        return [];
    }
    $st = db()->prepare('SELECT trip_id, ref, status FROM bookings WHERE user_id = ? AND trip_id IS NOT NULL ORDER BY id DESC');
    $st->execute([$userId]);
    $map = [];
    foreach ($st->fetchAll() as $b) {
        $tid = (int) $b['trip_id'];
        if (!isset($map[$tid])) {
            $map[$tid] = ['ref' => $b['ref'], 'status' => $b['status']];
        }
    }
    foreach ($trips as &$t) {
        $t['booking'] = $map[$t['id']] ?? null;
    }
    unset($t);
    return $trips;
}

if ($method === 'GET') {
    json_out(['ok' => true, 'trips' => trips_with_booking($user['id'])]);
}

csrf_guard_api();
$body = json_body();

if ($method === 'POST') {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM trips WHERE user_id = ' . (int) $user['id'])->fetchColumn();
    if ($count >= MAX_TRIPS_PER_USER) {
        json_fail('You have reached the limit of ' . MAX_TRIPS_PER_USER . ' saved trips. Delete one to make room.', 422);
    }

    $v = validate_trip_body($body, true);
    if ($v['errors']) {
        json_fail('Please fix the highlighted fields.', 422, $v['errors']);
    }
    $f = $v['fields'];

    $stops = $f['stops'];
    $first = destinations_in_order($stops, false)[0] ?? null;
    $title = trim((string) ($body['title'] ?? ''));
    if ($title === '') {
        $title = 'Trip to ' . ($first['name'] ?? 'Sri Lanka');
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO trips (user_id, title, start_date, travellers, stay_style, addons, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())')
            ->execute([$user['id'], mb_substr($title, 0, 80), $f['start_date'], $f['travellers'], $f['style'], json_encode($f['addons'])]);
        $id = (int) $pdo->lastInsertId();
        replace_trip_stops($id, $stops);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $trip = trip_owned($id, $user['id']);
    $trip['booking'] = null;
    json_out(['ok' => true, 'trip' => $trip, 'trips' => trips_with_booking($user['id'])], 201);
}

if ($method === 'PATCH') {
    $id = (int) ($body['id'] ?? 0);
    $trip = $id > 0 ? trip_owned($id, $user['id']) : null;
    if (!$trip) {
        json_fail('Trip not found.', 404);
    }

    $v = validate_trip_body($body, false);
    if ($v['errors']) {
        json_fail('Please fix the highlighted fields.', 422, $v['errors']);
    }
    $f = $v['fields'];

    $sets = [];
    $params = [];
    if (array_key_exists('title', $f)) {
        $sets[] = 'title = ?';
        $params[] = mb_substr($f['title'], 0, 80);
    }
    if (array_key_exists('start_date', $f)) {
        $sets[] = 'start_date = ?';
        $params[] = $f['start_date'];
    }
    if (array_key_exists('travellers', $f)) {
        $sets[] = 'travellers = ?';
        $params[] = $f['travellers'];
    }
    if (array_key_exists('style', $f)) {
        $sets[] = 'stay_style = ?';
        $params[] = $f['style'];
    }
    if (array_key_exists('addons', $f)) {
        $sets[] = 'addons = ?';
        $params[] = json_encode($f['addons']);
    }
    $hasStops = array_key_exists('stops', $f);
    if (!$sets && !$hasStops) {
        json_out(['ok' => true, 'trip' => $trip]);
    }

    $pdo->beginTransaction();
    try {
        $sets[] = 'updated_at = NOW()';
        $sql = 'UPDATE trips SET ' . implode(', ', $sets) . ' WHERE id = ? AND user_id = ?';
        $params[] = $id;
        $params[] = $user['id'];
        $pdo->prepare($sql)->execute($params);
        if ($hasStops) {
            replace_trip_stops($id, $f['stops']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $fresh = trip_owned($id, $user['id']);
    $fresh['booking'] = null;
    json_out(['ok' => true, 'trip' => $fresh, 'trips' => trips_with_booking($user['id'])]);
}

/* DELETE */
$id = (int) ($body['id'] ?? $_GET['id'] ?? 0);
$trip = $id > 0 ? trip_owned($id, $user['id']) : null;
if (!$trip) {
    json_fail('Trip not found.', 404);
}
$pdo->prepare('DELETE FROM trips WHERE id = ? AND user_id = ?')->execute([$id, $user['id']]);
json_out(['ok' => true, 'deleted' => $id, 'trips' => trips_with_booking($user['id'])]);
