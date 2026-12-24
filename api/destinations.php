<?php
/** GET api/destinations.php — all active destinations with ratings and the user's favourite flags. */
declare(strict_types=1);
require __DIR__ . '/_init.php';

require_method('GET');

$user = api_user();
$favs = $user ? user_favorite_ids($user['id']) : [];
$dests = destinations_all(true);
foreach ($dests as &$d) {
    $d['fav'] = in_array($d['id'], $favs, true);
}
unset($d);

json_out(['ok' => true, 'destinations' => $dests]);
