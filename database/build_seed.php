<?php
/**
 * Seed generator — builds database/islandloop.sql
 *
 * Run:  php database/build_seed.php
 *
 * Booking totals are computed with the real pricing engine (includes/pricing.php)
 * so the SQL dump and the application always agree to the rupee.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Run this script from the command line.\n");
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/pricing.php';

$HASH_ADMIN = '$2y$10$LM6TWJMspLCFBOfVzzfpX.dftz8SI8ZmixWyFid8a1cjlcE3We.96'; // Admin@123
$HASH_DEMO  = '$2y$10$LlyMHkNovEbFb/TKOloE8.0g9JxbgPv.OtDDHxZJumhYuLJawBjzO'; // Demo@1234
$HASH_TRAV  = '$2y$10$SJXBNHirjDrBFNz8u/FrC.0WxMaK.6wK/N65Z5Vn99oJcXl1p9ZF.'; // Traveller@123

function q(?string $s): string
{
    return "'" . str_replace(['\\', "'"], ['\\\\', "''"], (string) $s) . "'";
}
function dtExpr(int $daysAgo, string $time = '10:30:00'): string
{
    if ($daysAgo <= 0) {
        return "NOW()";
    }
    return "DATE_SUB(NOW(), INTERVAL $daysAgo DAY)";
}
function dateExpr(int $offsetDays): string
{
    if ($offsetDays === 0) {
        return 'CURDATE()';
    }
    return $offsetDays > 0
        ? "DATE_ADD(CURDATE(), INTERVAL $offsetDays DAY)"
        : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($offsetDays) . ' DAY)';
}
function j($v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* =========================================================================
   Reference data
   ========================================================================= */
$users = [
    // name, email, hash, role, status, createdDaysAgo
    ['Ishara Perera',  'admin@islandloop.lk', $HASH_ADMIN, 'admin', 'active', 120],
    ['Nimal Raj',      'demo@islandloop.lk',  $HASH_DEMO,  'user',  'active', 90],
    ['Kasun Silva',    'kasun@example.com',   $HASH_TRAV,  'user',  'active', 102],
    ['Tharushi Fernando', 'tharushi@example.com', $HASH_TRAV, 'user', 'active', 74],
    ['Ahamed Rizwan',  'ahamed@example.com',  $HASH_TRAV,  'user',  'active', 66],
    ['Emily Carter',   'emily@example.com',   $HASH_TRAV,  'user',  'active', 58],
    ['Liam Bennett',   'liam@example.com',    $HASH_TRAV,  'user',  'active', 47],
    ['Sofia Moreno',   'sofia@example.com',   $HASH_TRAV,  'user',  'active', 39],
];

$destinations = [
    // name, type, icon, lon, lat, cost, nights, short, description, highlights, best_months, color, featured
    ['Colombo', 'City', '🏙️', 79.860, 6.930, 3000, 1,
        'The lively capital: markets, seafront walks and great food.',
        "Sri Lanka's commercial capital blends colonial landmarks, buzzing markets and a growing rooftop café scene. Ease into island time with a Galle Face sunset stroll and a plate of street-food kottu.",
        'Galle Face Green, Pettah Market, Gangaramaya Temple, Rooftop dining', 'Jan–Mar', '#31507e', 0],
    ['Sigiriya', 'Heritage', '🪨', 80.760, 7.960, 11000, 1,
        'Climb the ancient rock fortress above the cloud forest.',
        'A 5th-century royal citadel perched on a 200-metre rock, famous for its frescoes, landscaped water gardens and views that stretch to the central highlands. Go at sunrise to beat the heat and the crowds.',
        'Lion Rock climb, Ancient frescoes, Water gardens, Pidurangala sunrise', 'Dec–Apr', '#8a4b2a', 1],
    ['Anuradhapura', 'Heritage', '🛕', 80.400, 8.310, 9000, 1,
        'Sacred city of great stupas, bodhi trees and old reservoirs.',
        "One of Asia's oldest continuously inhabited cities, with sprawling monasteries, colossal dagobas and the sacred Sri Maha Bodhi. Cycle between the ruins as the late-afternoon light turns golden.",
        'Ruwanwelisaya, Sri Maha Bodhi, Jetavanaramaya, Cycling tour', 'May–Sep', '#7a5a12', 0],
    ['Kandy', 'Heritage', '🐘', 80.640, 7.290, 5000, 2,
        'Hill city home to the Temple of the Sacred Tooth Relic.',
        "Nestled among misty hills around a serene lake, Kandy is the island's cultural heartbeat. Visit the Temple of the Sacred Tooth Relic, wander the Royal Botanic Gardens and catch an evening drumming ceremony.",
        'Temple of the Tooth, Kandy Lake, Peradeniya Gardens, Cultural dance show', 'Jan–Apr', '#5a3575', 1],
    ['Nuwara Eliya', 'Hills', '🍃', 80.770, 6.950, 4000, 1,
        'Cool weather, colonial charm and rolling tea country.',
        "Little England in the clouds: crisp air, half-timbered bungalows and endless emerald tea estates. Tour a working factory, sip single-origin Ceylon tea and hike to Lover's Leap.",
        'Tea factory tour, Gregory Lake, Pedro Tea Estate, Lovers Leap trail', 'Jan–Apr', '#1f6b4a', 0],
    ['Ella', 'Hills', '🚂', 81.050, 6.870, 3500, 2,
        'Mountain views, jungle hikes and the famous Nine Arch Bridge.',
        "A laid-back mountain village wrapped in waterfalls and tea slopes. Ride the iconic blue train, walk the rails to Nine Arch Bridge and climb Little Adam's Peak for sunrise over the Ella Gap.",
        "Nine Arch Bridge, Little Adam's Peak, Ella Rock, Ravana Falls", 'Dec–Mar', '#1f6b4a', 1],
    ['Yala', 'Wildlife', '🐆', 81.520, 6.370, 18000, 1,
        "Safari park with the world's densest leopard population.",
        'Dusty tracks, lagoons and scrub jungle teeming with elephants, sloth bears and leopards. A dawn jeep safari with a licensed tracker is the classic Yala experience.',
        'Leopard safari, Block 1 game drive, Situlpawwa, Lagoon picnic', 'Feb–Jun', '#7a5a12', 1],
    ['Mirissa', 'Beach', '🐋', 80.450, 5.960, 9000, 2,
        'Palm-fringed bay with seasonal blue-whale watching.',
        'A crescent of golden sand backed by coconut palms, with a headland that turns molten at sunset. Take a dawn whale-watching boat from November to April, then surf, snorkel or simply do nothing at all.',
        'Whale watching, Coconut Tree Hill, Secret Beach, Surf lessons', 'Nov–Apr', '#0d6a80', 1],
    ['Galle', 'Beach', '🏰', 80.210, 6.050, 2500, 1,
        'A walled seaside fort packed with cafés and boutiques.',
        'Dutch-colonial ramparts, boutique shops and lighthouse views over the Indian Ocean. Walk the fort walls in the evening, then find a rooftop for sundowners and fresh seafood.',
        'Galle Fort walls, Lighthouse, Dutch Reformed Church, Boutique shopping', 'Dec–Apr', '#0d6a80', 1],
    ['Trincomalee', 'Beach', '🐬', 81.230, 8.590, 5000, 2,
        'Calm bays, clear water and dolphin-watching on the east coast.',
        'One of the finest natural harbours in the world, with wide sandy beaches, a clifftop temple and hot springs nearby. Snorkel at Pigeon Island and take an early boat to spot dolphins and blue whales.',
        'Pigeon Island snorkelling, Koneswaram Temple, Fort Frederick, Dolphin cruise', 'May–Sep', '#0d6a80', 0],
    ['Jaffna', 'City', '🌴', 80.020, 9.660, 3500, 2,
        'Northern culture, palmyra plains and distinctive cooking.',
        'A world away from the south: a lagoon fort, colourful kovils, island temples connected by causeway and some of the most flavourful food on the island. Explore by tuk-tuk and slow down.',
        'Jaffna Fort, Nallur Kandaswamy Kovil, Delft Island, Jaffna crab curry', 'Feb–Sep', '#31507e', 0],
    ['Dambulla', 'Heritage', '🕍', 80.650, 7.860, 6000, 1,
        'Five cave temples painted floor to ceiling with ancient murals.',
        'A vast rock outcrop housing five cave temples filled with centuries-old Buddhist murals and more than 150 Buddha statues. Pair it with the golden temple and a visit to a nearby spice garden.',
        'Cave temples, Golden Temple, Spice garden, Rangiri boat ride', 'Jan–Apr', '#7a5a12', 0],
    ['Hiriketiya', 'Beach', '🏄', 80.620, 6.020, 7000, 2,
        'A horseshoe bay of turquoise water loved by surfers.',
        'A sheltered cove where the jungle meets the sea, with gentle waves for beginner surfers and beach cafés hidden in the trees. It is the perfect slow-travel stop between Mirissa and Yala.',
        'Surf school, Beach cafés, Dickwella market, Sunset yoga', 'Dec–Mar', '#0d6a80', 0],
];

/* reviews: destIndex, userIndex, rating, title, body, daysAgo */
$reviews = [
    [2, 6, 5, 'Sunrise well spent', 'We started climbing at 5am and had the frescoes almost to ourselves. The view from the top is unreal — take water and wear proper shoes.', 9],
    [2, 3, 5, 'Worth every step', 'The gardens at the base are beautiful too. Go early, seriously — by 9am it gets hot and busy.', 21],
    [2, 5, 4, 'Iconic, but crowded', 'Absolutely stunning history, just plan for crowds at the lion paws. Pidurangala at sunrise is a great alternative view.', 38],
    [6, 7, 5, 'Best three days of our trip', "Nine Arch Bridge at 6:45am, Little Adam's Peak for sunset and a lazy afternoon in the cafés. We never wanted to leave.", 5],
    [6, 4, 4, 'Lovely, bring a jacket', 'Cool evenings and misty mornings. The train ride from Kandy was the highlight — book reserved seats early.', 17],
    [6, 8, 5, "Hiker's paradise", 'Ella Rock is a proper half-day walk but the views over the gap are worth the effort. Ask a local guide if the path is muddy.', 44],
    [7, 5, 5, 'Leopard on day one', 'Our tracker found a female leopard near the lagoon within the first hour. Book a dawn jeep through a licensed operator.', 12],
    [7, 6, 4, 'Dusty and magical', 'Take a buff for the dust and binoculars. We saw elephants, crocodiles and so many birds.', 27],
    [8, 8, 5, 'Whales at dawn', 'The 6am boat trip was calm and we saw two blue whales and a pod of dolphins. Sit at the back if you get seasick.', 7],
    [8, 3, 5, 'Golden sunsets', 'Coconut Tree Hill is busy at sunset but for good reason. Secret Beach is a lovely quiet swim.', 30],
    [9, 4, 4, 'Beautiful fort, go early', 'The ramparts are gorgeous in the evening light. Lots of cute cafés and shops inside — perfect for a slow day.', 15],
    [9, 7, 5, 'History by the sea', 'We walked the walls every evening. Try the seafood at a rooftop restaurant and watch the lighthouse light up.', 36],
    [4, 2, 5, 'Culture and calm', 'The Temple of the Tooth evening ceremony gave me goosebumps. The lake walk at sunrise is a must.', 11],
    [4, 8, 5, 'Loved Kandy', 'Peradeniya Gardens are enormous and beautiful. We paired it with a spice garden stop on the way to Nuwara Eliya.', 25],
    [5, 6, 4, 'Like a piece of England', 'Crisp air, tea estates and strawberry farms. The factory tour was fascinating and the tea tasting was generous.', 19],
    [5, 3, 5, 'Emerald hills', 'Hire a tuk-tuk for the day and stop wherever the views are good. It gets cold at night so pack a jumper.', 41],
    [1, 7, 4, 'Great first stop', 'Pettah Market is chaotic in the best way and Galle Face Green is perfect for sunset street food.', 23],
    [1, 4, 4, 'Good food city', 'We only stayed one night but managed a food tour, the Gangaramaya Temple and sunset by the ocean.', 52],
    [3, 5, 5, 'History that humbles you', 'Cycling between the stupas at golden hour was unforgettable. It is a big site — plan at least half a day.', 33],
    [3, 2, 4, 'Sacred and peaceful', 'Ruwanwelisaya at dusk is magical. Remember to cover shoulders and knees.', 48],
    [10, 4, 5, 'Clear water, empty beaches', 'Pigeon Island snorkelling was the best we did in Sri Lanka. We saw reef sharks and hundreds of fish.', 14],
    [10, 2, 4, 'East coast gem', 'Koneswaram Temple views are spectacular. Fort Frederick is full of deer and quiet lanes.', 29],
    [11, 5, 5, 'A different side of Sri Lanka', 'The food alone is worth the journey — crab curry and Jaffna dosa. Delft Island is a beautiful day trip.', 18],
    [11, 3, 5, 'Warm people, rich culture', 'Nallur Kovil is breathtaking. Go in the evening when the lights come on.', 55],
    [12, 8, 4, 'Amazing cave temples', 'The murals go back centuries and are incredibly well preserved. Combine with Sigiriya for a full day.', 16],
    [13, 7, 5, 'Surf and chill', 'Perfect little horseshoe bay for beginner surfers and lazy beach days. The cafés hidden in the trees are lovely.', 8],
    [13, 6, 4, 'Sweet little cove', 'Gets busy mid-morning but early mornings are magic. Great base to explore the south coast.', 22],
];

$newsletter = ['nuwan@example.com', 'emily@example.com', 'liam@example.com', 'sofia@example.com', 'tharushi@example.com', 'dilani@example.com'];

/* trips: userIdx, title, startOffset|null, travellers, style, addons, stops[], createdDaysAgo, updatedDaysAgo */
$trips = [
    [2, 'Hill country & wildlife loop', 14, 2, 'comfort', ['pickup', 'insurance'], [2, 4, 6, 7, 8], 3, 2],
    [2, 'South coast slow escape', null, 2, 'guesthouse', [], [9, 8, 13], 6, 5],
    [3, 'Cultural triangle', null, 4, 'guesthouse', ['guide'], [3, 2, 12, 4], 9, 8],
    [6, 'East coast & hills', 30, 2, 'resort', ['insurance'], [10, 4, 5, 6], 1, 1],
    [7, 'Northern trail', 24, 3, 'comfort', ['pickup', 'guide'], [1, 3, 11, 10], 4, 4],
    [8, 'Tea hills & surf', 9, 2, 'guesthouse', [], [4, 5, 6, 13], 2, 2],
];

/* bookings: userIdx, tripIdx|null, name, email, phone, notes, startOffset, createdDaysAgo, travellers, style, addons, dests[], status, admin_note, ref */
$bookings = [
    [2, 1, 'Nimal Raj', 'demo@islandloop.lk', '+94 77 123 4567', 'Honeymoon trip — a room with a view would be lovely.', 14, 2, 2, 'comfort', ['pickup', 'insurance'], [2, 4, 6, 7, 8], 'confirmed', 'Confirmed. Driver-guide will meet you at the airport at 09:30.', 'IL-26-K7M2Q'],
    [3, null, 'Kasun Silva', 'kasun@example.com', '+94 71 555 0192', 'Family of four, two rooms please.', -40, 46, 4, 'guesthouse', ['guide'], [3, 2, 12, 4], 'completed', 'Trip completed — thanks for travelling with Island Loop!', 'IL-26-C3T9A'],
    [6, 4, 'Emily Carter', 'emily@example.com', '+44 7700 900312', 'Vegetarian meals for two, please.', 30, 1, 2, 'resort', ['insurance'], [10, 4, 5, 6], 'pending', '', 'IL-26-E8H4L'],
    [7, 5, 'Liam Bennett', 'liam@example.com', '+61 412 345 678', 'Interested in a cookery class in Jaffna if possible.', 24, 3, 3, 'comfort', ['pickup', 'guide'], [1, 3, 11, 10], 'pending', '', 'IL-26-L5N2R'],
    [8, null, 'Sofia Moreno', 'sofia@example.com', '+34 612 345 678', '', -95, 110, 2, 'comfort', ['pickup'], [9, 8, 7], 'completed', 'Thank you for the lovely feedback!', 'IL-26-S2W6D'],
    [2, null, 'Nimal Raj', 'demo@islandloop.lk', '+94 77 123 4567', 'Might rebook for the off-season.', -70, 80, 2, 'guesthouse', [], [1, 4], 'cancelled', 'Cancelled by traveller.', 'IL-26-N9P3X'],
    [4, null, 'Tharushi Fernando', 'tharushi@example.com', '+94 76 222 8811', 'Travelling with my parents — easy pace preferred.', -25, 60, 4, 'comfort', ['guide', 'insurance'], [2, 4, 6, 5], 'completed', '', 'IL-26-T6B8F'],
];

/* =========================================================================
   Build SQL
   ========================================================================= */
$sql = [];
$sql[] = "-- =====================================================================";
$sql[] = "--  Island Loop — Sri Lanka trip planner · database schema + demo data";
$sql[] = "--  Generated by database/build_seed.php on " . date('Y-m-d H:i') . " (Asia/Colombo)";
$sql[] = "--  Demo logins:  admin@islandloop.lk / Admin@123";
$sql[] = "--                 demo@islandloop.lk  / Demo@1234";
$sql[] = "--  Import via phpMyAdmin, or open installer.php in the browser.";
$sql[] = "-- =====================================================================";
$sql[] = "SET NAMES utf8mb4;";
$sql[] = "SET time_zone = '+00:00';";
$sql[] = "";
$sql[] = "CREATE DATABASE IF NOT EXISTS `islandloop_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
$sql[] = "USE `islandloop_db`;";
$sql[] = "";
$sql[] = "SET FOREIGN_KEY_CHECKS = 0;";
$sql[] = "DROP TABLE IF EXISTS `newsletter`, `reviews`, `favorites`, `trip_stops`, `bookings`, `trips`, `destinations`, `users`;";
$sql[] = "SET FOREIGN_KEY_CHECKS = 1;";
$sql[] = "";
$sql[] = <<<DDL
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('user','admin') NOT NULL DEFAULT 'user',
  `status` ENUM('active','blocked') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `destinations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `type` VARCHAR(30) NOT NULL,
  `icon` VARCHAR(16) NOT NULL,
  `lon` DECIMAL(6,3) NOT NULL,
  `lat` DECIMAL(6,3) NOT NULL,
  `cost` INT UNSIGNED NOT NULL DEFAULT 0,
  `nights` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `short_desc` VARCHAR(200) NOT NULL,
  `description` TEXT NOT NULL,
  `highlights` VARCHAR(255) NOT NULL DEFAULT '',
  `best_months` VARCHAR(80) NOT NULL DEFAULT '',
  `color` VARCHAR(9) NOT NULL DEFAULT '#2ee6c0',
  `featured` TINYINT(1) NOT NULL DEFAULT 0,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dest_active` (`active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trips` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(80) NOT NULL,
  `start_date` DATE NULL DEFAULT NULL,
  `travellers` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `stay_style` VARCHAR(20) NOT NULL DEFAULT 'comfort',
  `addons` VARCHAR(255) NOT NULL DEFAULT '[]',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_trips_user` (`user_id`, `updated_at`),
  CONSTRAINT `fk_trips_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trip_stops` (
  `trip_id` INT UNSIGNED NOT NULL,
  `destination_id` INT UNSIGNED NOT NULL,
  `position` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`trip_id`, `destination_id`),
  KEY `idx_stops_dest` (`destination_id`),
  CONSTRAINT `fk_stops_trip` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stops_dest` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ref` VARCHAR(20) NOT NULL,
  `share_token` CHAR(32) NOT NULL,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `trip_id` INT UNSIGNED NULL DEFAULT NULL,
  `name` VARCHAR(80) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `phone` VARCHAR(30) NOT NULL DEFAULT '',
  `notes` VARCHAR(500) NOT NULL DEFAULT '',
  `start_date` DATE NOT NULL,
  `travellers` TINYINT UNSIGNED NOT NULL,
  `stay_style` VARCHAR(20) NOT NULL,
  `nights` SMALLINT UNSIGNED NOT NULL,
  `distance_km` SMALLINT UNSIGNED NOT NULL,
  `stay_cost` INT UNSIGNED NOT NULL,
  `activities_cost` INT UNSIGNED NOT NULL,
  `transport_cost` INT UNSIGNED NOT NULL,
  `addons_cost` INT UNSIGNED NOT NULL,
  `service_fee` INT UNSIGNED NOT NULL,
  `total` INT UNSIGNED NOT NULL,
  `route_json` TEXT NOT NULL,
  `addons_json` TEXT NOT NULL,
  `status` ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
  `admin_note` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bookings_ref` (`ref`),
  UNIQUE KEY `uq_bookings_token` (`share_token`),
  KEY `idx_bookings_user` (`user_id`),
  KEY `idx_bookings_trip` (`trip_id`),
  KEY `idx_bookings_status` (`status`, `created_at`),
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bookings_trip` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `favorites` (
  `user_id` INT UNSIGNED NOT NULL,
  `destination_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `destination_id`),
  KEY `idx_fav_dest` (`destination_id`),
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_dest` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `destination_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `title` VARCHAR(100) NOT NULL DEFAULT '',
  `body` TEXT NOT NULL,
  `status` ENUM('approved','hidden') NOT NULL DEFAULT 'approved',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_review_user_dest` (`destination_id`, `user_id`),
  KEY `idx_review_user` (`user_id`),
  KEY `idx_review_status` (`status`, `created_at`),
  CONSTRAINT `chk_review_rating` CHECK (`rating` BETWEEN 1 AND 5),
  CONSTRAINT `fk_review_dest` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_review_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `newsletter` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(160) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_news_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DDL;
$sql[] = "";

/* users */
$rows = [];
foreach ($users as $i => $u) {
    [$name, $email, $hash, $role, $status, $days] = $u;
    $rows[] = '(' . ($i + 1) . ', ' . q($name) . ', ' . q($email) . ', ' . q($hash) . ', ' . q($role) . ', ' . q($status) . ', ' . dtExpr($days) . ')';
}
$sql[] = "INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`, `status`, `created_at`) VALUES\n" . implode(",\n", $rows) . ";";
$sql[] = "";

/* destinations */
$rows = [];
foreach ($destinations as $i => $d) {
    [$name, $type, $icon, $lon, $lat, $cost, $nights, $short, $desc, $hl, $best, $color, $feat] = $d;
    $rows[] = '(' . ($i + 1) . ', ' . q($name) . ', ' . q($type) . ', ' . q($icon) . ', ' . sprintf('%.3F', $lon) . ', ' . sprintf('%.3F', $lat) . ', ' . $cost . ', ' . $nights . ', '
        . q($short) . ', ' . q($desc) . ', ' . q($hl) . ', ' . q($best) . ', ' . q($color) . ', ' . $feat . ', 1, ' . ($i + 1) . ')';
}
$sql[] = "INSERT INTO `destinations` (`id`, `name`, `type`, `icon`, `lon`, `lat`, `cost`, `nights`, `short_desc`, `description`, `highlights`, `best_months`, `color`, `featured`, `active`, `sort_order`) VALUES\n" . implode(",\n", $rows) . ";";
$sql[] = "";

/* reviews */
$rows = [];
$rid = 0;
foreach ($reviews as $r) {
    [$destIdx, $userIdx, $rating, $title, $body, $days] = $r;
    $rid++;
    $ts = dtExpr($days);
    $rows[] = '(' . $rid . ', ' . $destIdx . ', ' . $userIdx . ', ' . $rating . ', ' . q($title) . ', ' . q($body) . ", 'approved', $ts, $ts)";
}
$sql[] = "INSERT INTO `reviews` (`id`, `destination_id`, `user_id`, `rating`, `title`, `body`, `status`, `created_at`, `updated_at`) VALUES\n" . implode(",\n", $rows) . ";";
$sql[] = "";

/* newsletter */
$rows = [];
foreach ($newsletter as $i => $mail) {
    $rows[] = '(' . ($i + 1) . ', ' . q($mail) . ', ' . dtExpr(($i + 1) * 9) . ')';
}
$sql[] = "INSERT INTO `newsletter` (`id`, `email`, `created_at`) VALUES\n" . implode(",\n", $rows) . ";";
$sql[] = "";

/* trips + stops */
$rows = [];
$stopRows = [];
foreach ($trips as $i => $t) {
    [$userIdx, $title, $startOffset, $trav, $style, $addons, $stops, $createdDays, $updatedDays] = $t;
    $start = $startOffset === null ? 'NULL' : dateExpr($startOffset);
    $rows[] = '(' . ($i + 1) . ', ' . $userIdx . ', ' . q($title) . ", $start, $trav, " . q($style) . ', ' . q(j($addons)) . ', ' . dtExpr($createdDays) . ', ' . dtExpr($updatedDays) . ')';
    foreach ($stops as $pos => $destIdx) {
        $stopRows[] = '(' . ($i + 1) . ', ' . $destIdx . ', ' . $pos . ')';
    }
}
$sql[] = "INSERT INTO `trips` (`id`, `user_id`, `title`, `start_date`, `travellers`, `stay_style`, `addons`, `created_at`, `updated_at`) VALUES\n" . implode(",\n", $rows) . ";";
$sql[] = "INSERT INTO `trip_stops` (`trip_id`, `destination_id`, `position`) VALUES\n" . implode(",\n", $stopRows) . ";";
$sql[] = "";

/* bookings — totals from the real pricing engine */
$rows = [];
foreach ($bookings as $i => $b) {
    [$userIdx, $tripIdx, $name, $email, $phone, $notes, $startOffset, $createdDays, $trav, $style, $addons, $destIdxs, $status, $adminNote, $ref] = $b;

    $route = [];
    $pricingRows = [];
    foreach ($destIdxs as $destIdx) {
        $d = $destinations[$destIdx - 1];
        $pricingRows[] = ['lon' => $d[3], 'lat' => $d[4], 'cost' => $d[5], 'nights' => $d[6]];
        $route[] = [
            'id' => $destIdx, 'name' => $d[0], 'type' => $d[1], 'icon' => $d[2], 'nights' => $d[6],
            'cost' => $d[5], 'short_desc' => $d[7],
            'highlights' => array_map('trim', explode(',', $d[9])),
        ];
    }
    $est = compute_estimate($pricingRows, $trav, $style, $addons);
    $token = md5('islandloop-seed-booking-' . ($i + 1));
    $created = dtExpr($createdDays);
    $rows[] = '(' . ($i + 1) . ', ' . q($ref) . ', ' . q($token) . ', ' . $userIdx . ', ' . ($tripIdx === null ? 'NULL' : $tripIdx) . ', '
        . q($name) . ', ' . q($email) . ', ' . q($phone) . ', ' . q($notes) . ', ' . dateExpr($startOffset) . ', '
        . $trav . ', ' . q($style) . ', ' . $est['nights'] . ', ' . $est['distance_km'] . ', '
        . $est['stay_cost'] . ', ' . $est['activities_cost'] . ', ' . $est['transport_cost'] . ', ' . $est['addons_cost'] . ', ' . $est['service_fee'] . ', ' . $est['total'] . ', '
        . q(j($route)) . ', ' . q(j($addons)) . ', ' . q($status) . ', ' . q($adminNote) . ', ' . $created . ', ' . $created . ')';
}
$sql[] = "INSERT INTO `bookings` (`id`, `ref`, `share_token`, `user_id`, `trip_id`, `name`, `email`, `phone`, `notes`, `start_date`, `travellers`, `stay_style`, `nights`, `distance_km`, `stay_cost`, `activities_cost`, `transport_cost`, `addons_cost`, `service_fee`, `total`, `route_json`, `addons_json`, `status`, `admin_note`, `created_at`, `updated_at`) VALUES\n" . implode(",\n", $rows) . ";";
$sql[] = "";
$sql[] = "SET FOREIGN_KEY_CHECKS = 1;";
$sql[] = "";

$outFile = __DIR__ . '/islandloop.sql';
file_put_contents($outFile, implode("\n", $sql));
echo "Wrote $outFile (" . number_format(strlen(implode("\n", $sql))) . " bytes)\n";
