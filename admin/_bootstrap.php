<?php
/**
 * Island Loop admin — bootstrap (config, DB, helpers, admin guard).
 * Every admin page starts with:  require __DIR__ . '/_bootstrap.php';
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/pricing.php';

if (!db_ready()) {
    require __DIR__ . '/../includes/setup-notice.php';
    exit;
}

$admin   = require_admin();
$adminId = (int) $admin['id'];
