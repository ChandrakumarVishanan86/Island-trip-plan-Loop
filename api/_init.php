<?php
/**
 * Shared bootstrap for JSON API endpoints.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/pricing.php';

set_exception_handler(static function (Throwable $e): void {
    if ($e->getMessage() === 'DB_UNAVAILABLE') {
        json_out(['ok' => false, 'error' => 'The database is not set up yet. Open installer.php first.', 'fields' => []], 503);
    }
    error_log('[IslandLoop API] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_out(['ok' => false, 'error' => 'Something went wrong on our side. Please try again.', 'fields' => []], 500);
});
