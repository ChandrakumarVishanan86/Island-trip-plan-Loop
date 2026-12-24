<?php
/**
 * GET api/weather.php?lat=..&lon=.. — live weather for a destination.
 * Proxies Open-Meteo (no API key required) with a 15-minute file cache.
 */
declare(strict_types=1);
require __DIR__ . '/_init.php';

require_method('GET');

$lat = filter_var($_GET['lat'] ?? null, FILTER_VALIDATE_FLOAT);
$lon = filter_var($_GET['lon'] ?? null, FILTER_VALIDATE_FLOAT);
if ($lat === false || $lon === false || $lat < 5.5 || $lat > 10.2 || $lon < 79.3 || $lon > 82.3) {
    json_fail('Invalid location.', 422);
}

function weather_label(int $code): array
{
    if ($code === 0) return ['Clear sky', '☀️'];
    if ($code === 1) return ['Mainly clear', '🌤️'];
    if ($code === 2) return ['Partly cloudy', '⛅'];
    if ($code === 3) return ['Overcast', '☁️'];
    if (in_array($code, [45, 48], true)) return ['Misty', '🌫️'];
    if (in_array($code, [51, 53, 55, 56, 57], true)) return ['Drizzle', '🌦️'];
    if (in_array($code, [61, 63, 65, 66, 67], true)) return ['Rain', '🌧️'];
    if (in_array($code, [71, 73, 75, 77, 85, 86], true)) return ['Snow', '🌨️'];
    if (in_array($code, [80, 81, 82], true)) return ['Showers', '🌦️'];
    if (in_array($code, [95, 96, 99], true)) return ['Thunderstorm', '⛈️'];
    return ['Fair', '🌤️'];
}

$cacheDir = dirname(__DIR__) . '/cache';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0775, true);
}
$cacheFile = $cacheDir . '/weather_' . number_format((float) $lat, 2, '.', '') . '_' . number_format((float) $lon, 2, '.', '') . '.json';

if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 900) {
    $cached = json_decode((string) file_get_contents($cacheFile), true);
    if (is_array($cached)) {
        $cached['ok'] = true;
        $cached['cached'] = true;
        json_out($cached);
    }
}

$url = 'https://api.open-meteo.com/v1/forecast?latitude=' . rawurlencode((string) $lat)
     . '&longitude=' . rawurlencode((string) $lon)
     . '&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m&timezone=auto';

$raw = http_get($url, 6);
$data = $raw !== null ? json_decode($raw, true) : null;
if (!is_array($data) || !isset($data['current']['weather_code'])) {
    json_fail('Live weather is unavailable right now.', 503);
}

$cur = $data['current'];
$code = (int) $cur['weather_code'];
[$label, $icon] = weather_label($code);

$payload = [
    'weather' => [
        'temp'       => round((float) $cur['temperature_2m'], 1),
        'feels'      => isset($cur['apparent_temperature']) ? round((float) $cur['apparent_temperature'], 1) : null,
        'humidity'   => isset($cur['relative_humidity_2m']) ? (int) $cur['relative_humidity_2m'] : null,
        'wind'       => isset($cur['wind_speed_10m']) ? round((float) $cur['wind_speed_10m'], 1) : null,
        'code'       => $code,
        'label'      => $label,
        'icon'       => $icon,
        'observed_at' => $cur['time'] ?? null,
    ],
    'source' => 'Open-Meteo',
];

@file_put_contents($cacheFile, json_encode($payload));

$payload['ok'] = true;
$payload['cached'] = false;
json_out($payload);
