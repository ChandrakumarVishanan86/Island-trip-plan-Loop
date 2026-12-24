<?php
/**
 * api/reviews.php
 *  GET  ?destination_id=..   → approved reviews + summary for one destination (adds ?mine=1 data via my_review)
 *  GET  ?latest=1&limit=6    → latest approved reviews across the island (for the home page stories)
 *  POST {destination_id, rating, title, body} → create or update the signed-in user's review
 */
declare(strict_types=1);
require __DIR__ . '/_init.php';

$method = require_method('GET', 'POST');
$pdo = db();

if ($method === 'GET') {
    if (!empty($_GET['latest'])) {
        $limit = max(1, min(12, (int) ($_GET['limit'] ?? 6)));
        json_out(['ok' => true, 'reviews' => latest_reviews($limit)]);
    }

    $destId = (int) ($_GET['destination_id'] ?? 0);
    $dest = $destId > 0 ? destination_find($destId, false) : null;
    if (!$dest) {
        json_fail('That destination could not be found.', 404);
    }

    $user = api_user();
    $mine = null;
    if ($user) {
        $st = $pdo->prepare("SELECT id, rating, title, body, status, created_at, updated_at FROM reviews WHERE destination_id = ? AND user_id = ?");
        $st->execute([$destId, $user['id']]);
        $mine = $st->fetch() ?: null;
        if ($mine) {
            $mine['id'] = (int) $mine['id'];
            $mine['rating'] = (int) $mine['rating'];
        }
    }

    json_out([
        'ok'       => true,
        'summary'  => reviews_summary($destId),
        'reviews'  => reviews_for_destination($destId),
        'my_review' => $mine,
    ]);
}

/* ---------- POST: add / update a review ---------- */
csrf_guard_api();
$user = api_require_login();
$body = json_body();

$destId = (int) ($body['destination_id'] ?? 0);
$dest = $destId > 0 ? destination_find($destId, true) : null;
if (!$dest) {
    json_fail('That destination could not be found.', 404);
}

$rating = filter_var($body['rating'] ?? null, FILTER_VALIDATE_INT);
$title  = trim((string) ($body['title'] ?? ''));
$text   = trim((string) ($body['body'] ?? ''));
$err = [];

if ($rating === false || $rating < 1 || $rating > 5) {
    $err['rating'] = 'Pick a rating from 1 to 5 stars.';
}
if (mb_strlen($title) > 90) {
    $err['title'] = 'Keep the headline under 90 characters.';
}
if (mb_strlen($text) < 10) {
    $err['body'] = 'Tell fellow travellers a little more (at least 10 characters).';
} elseif (mb_strlen($text) > 700) {
    $err['body'] = 'Keep your review under 700 characters.';
}
if ($err) {
    json_fail('Please fix the highlighted fields.', 422, $err);
}

$st = $pdo->prepare('SELECT id FROM reviews WHERE destination_id = ? AND user_id = ?');
$st->execute([$destId, $user['id']]);
$existingId = $st->fetchColumn();

if ($existingId) {
    $pdo->prepare("UPDATE reviews SET rating = ?, title = ?, body = ?, status = 'approved', updated_at = NOW() WHERE id = ?")
        ->execute([$rating, $title, $text, (int) $existingId]);
    $message = 'Your review was updated.';
} else {
    $pdo->prepare("INSERT INTO reviews (destination_id, user_id, rating, title, body, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'approved', NOW(), NOW())")
        ->execute([$destId, $user['id'], $rating, $title, $text]);
    $message = 'Thanks for sharing your review!';
}

$summary = reviews_summary($destId);
$mineSt = $pdo->prepare('SELECT rating, title, body FROM reviews WHERE destination_id = ? AND user_id = ?');
$mineSt->execute([$destId, $user['id']]);
$mine = $mineSt->fetch();

json_out([
    'ok'        => true,
    'message'   => $message,
    'summary'   => $summary,
    'reviews'   => reviews_for_destination($destId),
    'my_review' => $mine ?: null,
]);
