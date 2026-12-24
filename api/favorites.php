<?php
/** POST api/favorites.php — toggle a destination in the signed-in user's wishlist. */
declare(strict_types=1);
require __DIR__ . '/_init.php';

require_method('POST');
csrf_guard_api();
$user = api_require_login();
$body = json_body();

$destId = (int) ($body['destination_id'] ?? 0);
if ($destId <= 0 || !destination_find($destId, false)) {
    json_fail('That destination could not be found.', 404);
}

$pdo = db();
$st = $pdo->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND destination_id = ?');
$st->execute([$user['id'], $destId]);
$exists = (bool) $st->fetchColumn();

if ($exists) {
    $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND destination_id = ?')->execute([$user['id'], $destId]);
} else {
    $pdo->prepare('INSERT INTO favorites (user_id, destination_id) VALUES (?, ?)')->execute([$user['id'], $destId]);
}

json_out(['ok' => true, 'favorited' => !$exists, 'destination_id' => $destId]);
