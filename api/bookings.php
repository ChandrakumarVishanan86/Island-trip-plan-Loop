<?php
/**
 * api/bookings.php — trip requests (bookings) for the signed-in user.
 *  GET                  → my bookings
 *  POST   {trip_id, start_date, name, email, phone, notes, travellers, style, addons}
 *                       → create a booking from one of my trips (server recalculates every rupee)
 *  PATCH  {id, action:"cancel"} → cancel my pending / confirmed booking
 */
declare(strict_types=1);
require __DIR__ . '/_init.php';

$method = require_method('GET', 'POST', 'PATCH');
$user = api_require_login();
$pdo = db();

if ($method === 'GET') {
    json_out(['ok' => true, 'bookings' => bookings_for_user($user['id'])]);
}

csrf_guard_api();
$body = json_body();

if ($method === 'POST') {
    $tripId = (int) ($body['trip_id'] ?? 0);
    $trip = $tripId > 0 ? trip_owned($tripId, $user['id']) : null;
    if (!$trip) {
        json_fail('Save your trip first, then send the request.', 422, ['trip' => 'We could not find that trip.']);
    }

    $err = [];
    $date = trim((string) ($body['start_date'] ?? ''));
    if ($date === '') {
        $err['start_date'] = 'Pick a start date.';
    } elseif (!valid_date_str($date)) {
        $err['start_date'] = 'Choose a valid start date.';
    } elseif ($date < date('Y-m-d')) {
        $err['start_date'] = 'Start date cannot be in the past.';
    } elseif ($date > date('Y-m-d', strtotime('+1 year'))) {
        $err['start_date'] = 'Bookings open up to 12 months ahead.';
    }

    $name = trim((string) ($body['name'] ?? ''));
    if (mb_strlen($name) < 2) {
        $err['name'] = 'Enter your full name.';
    } elseif (mb_strlen($name) > 80) {
        $err['name'] = 'Name is too long.';
    }

    $email = strtolower(trim((string) ($body['email'] ?? '')));
    if (!valid_email($email) || strlen($email) > 160) {
        $err['email'] = 'Enter a valid email address.';
    }

    $phone = trim((string) ($body['phone'] ?? ''));
    if ($phone !== '' && preg_match('/^[0-9+\-\s()]{7,20}$/', $phone) !== 1) {
        $err['phone'] = 'Enter a valid phone number (digits, spaces, + and - only).';
    }

    $notes = trim((string) ($body['notes'] ?? ''));
    if (mb_strlen($notes) > 500) {
        $err['notes'] = 'Keep notes under 500 characters.';
    }

    /* Travellers / style / add-ons — fall back to the trip's saved values. */
    $payload = [
        'start_date' => $date,
        'travellers' => array_key_exists('travellers', $body) ? $body['travellers'] : $trip['travellers'],
        'style'      => array_key_exists('style', $body) ? $body['style'] : $trip['style'],
        'addons'     => array_key_exists('addons', $body) ? $body['addons'] : $trip['addons'],
    ];
    $v = validate_trip_body($payload, false);
    foreach ($v['errors'] as $k => $msg) {
        $err[$k] = $msg;
    }

    $dests = [];
    if (!$trip['stops']) {
        $err['stops'] = 'Add at least one place to your trip.';
    } else {
        $dests = destinations_in_order($trip['stops'], true);
        if (count($dests) !== count($trip['stops'])) {
            $err['stops'] = 'One of the places in this trip is no longer available. Remove it and try again.';
        }
    }

    if ($err) {
        json_fail('Please fix the highlighted fields.', 422, $err);
    }

    $f = $v['fields'];
    $travellers = (int) $f['travellers'];
    $style = (string) $f['style'];
    $addons = (array) $f['addons'];

    $est = compute_estimate($dests, $travellers, $style, $addons, $date);

    $route = [];
    foreach ($dests as $d) {
        $route[] = [
            'id'         => $d['id'],
            'name'       => $d['name'],
            'type'       => $d['type'],
            'icon'       => $d['icon'],
            'nights'     => $d['nights'],
            'cost'       => $d['cost'],
            'short_desc' => $d['short_desc'],
            'highlights' => $d['highlights'],
        ];
    }

    $ref = generate_booking_ref();
    $token = random_token(16);

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO bookings
            (ref, share_token, user_id, trip_id, name, email, phone, notes, start_date, travellers, stay_style,
             nights, distance_km, stay_cost, activities_cost, transport_cost, addons_cost, service_fee, total,
             route_json, addons_json, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', NOW(), NOW())')
            ->execute([
                $ref, $token, $user['id'], $trip['id'], $name, $email, $phone, $notes, $date, $travellers, $style,
                $est['nights'], $est['distance_km'], $est['stay_cost'], $est['activities_cost'], $est['transport_cost'],
                $est['addons_cost'], $est['service_fee'], $est['total'],
                json_encode($route, JSON_UNESCAPED_UNICODE), json_encode(array_values($addons)),
            ]);
        $bookingId = (int) $pdo->lastInsertId();

        /* Keep the trip in sync with the booking details. */
        $pdo->prepare('UPDATE trips SET start_date = ?, travellers = ?, stay_style = ?, addons = ?, updated_at = NOW() WHERE id = ? AND user_id = ?')
            ->execute([$date, $travellers, $style, json_encode($addons), $trip['id'], $user['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
    $st->execute([$bookingId]);
    $booking = booking_cast($st->fetch());

    json_out(['ok' => true, 'booking' => $booking, 'trip' => trip_owned($trip['id'], $user['id']), 'message' => 'Trip request saved.'], 201);
}

/* PATCH → cancel own booking */
$id = (int) ($body['id'] ?? 0);
$action = (string) ($body['action'] ?? '');
$st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ?');
$st->execute([$id, $user['id']]);
$row = $st->fetch();
if (!$row) {
    json_fail('Booking not found.', 404);
}
$booking = booking_cast($row);

if ($action !== 'cancel') {
    json_fail('Unsupported action.', 422);
}
if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
    json_fail('This booking can no longer be cancelled (' . $booking['status'] . ').', 422);
}
if ($booking['start_date'] < date('Y-m-d')) {
    json_fail('This trip has already started, so it cannot be cancelled online. Contact us instead.', 422);
}

$pdo->prepare("UPDATE bookings SET status = 'cancelled', updated_at = NOW() WHERE id = ?")->execute([$id]);
$st->execute([$id, $user['id']]);
json_out(['ok' => true, 'booking' => booking_cast($st->fetch()), 'message' => 'Booking cancelled.']);
