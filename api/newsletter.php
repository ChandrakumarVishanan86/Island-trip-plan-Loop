<?php
/** POST api/newsletter.php — subscribe an email address to the (demo) travel dispatch. */
declare(strict_types=1);
require __DIR__ . '/_init.php';

require_method('POST');
csrf_guard_api();
$body = json_body();

$email = strtolower(trim((string) ($body['email'] ?? '')));
if (!valid_email($email) || strlen($email) > 160) {
    json_fail('Enter a valid email address.', 422, ['email' => 'Enter a valid email address.']);
}

$st = db()->prepare('SELECT 1 FROM newsletter WHERE email = ?');
$st->execute([$email]);
if ($st->fetchColumn()) {
    json_out(['ok' => true, 'message' => 'You are already on the list — see you in your inbox.']);
}

db()->prepare('INSERT INTO newsletter (email, created_at) VALUES (?, NOW())')->execute([$email]);
json_out(['ok' => true, 'message' => 'Subscribed! Island tips are on their way.']);
