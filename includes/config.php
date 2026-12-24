<?php
/**
 * Island Loop — core configuration
 * PHP 8.0+ · MySQL / MariaDB (PDO)
 */
declare(strict_types=1);

define('APP_NAME', 'Island Loop');
define('APP_TAGLINE', 'Sri Lanka, in full 3D');
define('APP_EMAIL', 'hello@islandloop.lk');

/* ---------- Database (override with ISLANDLOOP_DB_* env variables) ---------- */
define('DB_HOST', getenv('ISLANDLOOP_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', (int) (getenv('ISLANDLOOP_DB_PORT') ?: 3306));
define('DB_NAME', getenv('ISLANDLOOP_DB_NAME') ?: 'islandloop_db');
define('DB_USER', getenv('ISLANDLOOP_DB_USER') ?: 'root');
define('DB_PASS', getenv('ISLANDLOOP_DB_PASS') === false ? '' : (string) getenv('ISLANDLOOP_DB_PASS'));

date_default_timezone_set('Asia/Colombo');

/* ---------- Pricing engine (mirrored in assets/js/app.js via window.__IL__.config) ---------- */
const STAY_STYLES = [
    'guesthouse' => ['label' => 'Guesthouse',   'rate' => 7000,  'blurb' => 'Family-run stays with a local breakfast'],
    'comfort'    => ['label' => 'Comfort hotel', 'rate' => 16000, 'blurb' => 'Boutique 3–4★ hotels in central locations'],
    'resort'     => ['label' => 'Resort',        'rate' => 38000, 'blurb' => 'Luxury resorts and plantation bungalows'],
];

const ADDONS = [
    'pickup'    => ['label' => 'Airport pickup & drop',  'price' => 6500,  'per' => 'booking',   'blurb' => 'Private air-conditioned car, both ways'],
    'insurance' => ['label' => 'Travel insurance',       'price' => 2500,  'per' => 'traveller', 'blurb' => 'Medical and trip cover, per traveller'],
    'guide'     => ['label' => 'Private chauffeur guide', 'price' => 12000, 'per' => 'day',       'blurb' => 'English-speaking driver-guide, per day'],
];

const TRANSPORT_RATE  = 110;    // Rs per km, per vehicle
const SERVICE_FEE_RATE = 0.03;  // 3% booking service fee
const MAX_TRAVELLERS  = 12;
const MAX_STOPS       = 12;
const MAX_TRIPS_PER_USER = 20;

/* ---------- URL helper (works from any sub-folder, alias or junction, e.g. /islandloop) ---------- */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $b = '';
        $root       = realpath(dirname(__DIR__));               // real path of the app folder
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');  // e.g. /islandloop/api/trips.php
        $scriptFile = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
        if ($root !== false && $scriptName !== '' && $scriptFile !== '') {
            $dirUrl = str_replace('\\', '/', dirname($scriptName));   // /islandloop/api  or  /islandloop  or  /
            $dirFs  = realpath(dirname($scriptFile));                 // resolves junctions / symlinks
            $sub    = '';                                             // '/api', '/admin' or ''
            if ($dirFs !== false) {
                $rootN = rtrim(str_replace('\\', '/', $root), '/');
                $dirN  = rtrim(str_replace('\\', '/', $dirFs), '/');
                if (strcasecmp($dirN, $rootN) !== 0 && stripos($dirN, $rootN . '/') === 0) {
                    $sub = substr($dirN, strlen($rootN));
                }
            }
            if ($sub !== '' && strlen($dirUrl) >= strlen($sub) && strcasecmp(substr($dirUrl, -strlen($sub)), $sub) === 0) {
                $dirUrl = substr($dirUrl, 0, -strlen($sub));
            }
            $b = rtrim($dirUrl, '/');
        }
        $base = $b;
    }
    return $base . '/' . ltrim($path, '/');
}

/* ---------- Session & security headers (web requests only) ---------- */
if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    }
    if (session_status() === PHP_SESSION_NONE) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => base_url('') ?: '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $https,
        ]);
        session_name('ISLANDLOOPSESS');
        session_start();
    }
}
