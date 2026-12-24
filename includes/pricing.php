<?php
/**
 * Island Loop — pricing & itinerary engine.
 * The same formulas are implemented in JS (assets/js/app.js → computeEstimate)
 * so the browser preview matches the server-side booking total to the rupee.
 */
declare(strict_types=1);

/** Rough road distance between two destinations (km). */
function road_km(array $a, array $b): float
{
    return hypot(($a['lon'] - $b['lon']) * 110, ($a['lat'] - $b['lat']) * 111) * 1.35;
}

/**
 * Full estimate for an ordered list of destinations.
 *
 * @param array<int,array> $destinations destinations in travel order (needs cost, nights, lon, lat)
 */
function compute_estimate(array $destinations, int $travellers, string $style, array $addons, ?string $startDate = null): array
{
    $travellers = max(1, min(MAX_TRAVELLERS, $travellers));
    if (!isset(STAY_STYLES[$style])) {
        $style = 'comfort';
    }
    $addons = array_values(array_intersect(array_keys(ADDONS), array_map('strval', $addons)));

    $nights = 0;
    $activities = 0;
    $distance = 0.0;
    $prev = null;
    foreach ($destinations as $d) {
        $nights     += (int) $d['nights'];
        $activities += (int) $d['cost'] * $travellers;
        if ($prev !== null) {
            $distance += road_km($prev, $d);
        }
        $prev = $d;
    }

    $rooms    = (int) ceil($travellers / 2);
    $vehicles = (int) ceil($travellers / 4);
    $stay      = $nights * (int) STAY_STYLES[$style]['rate'] * $rooms;
    $transport = (int) round($distance * TRANSPORT_RATE * $vehicles);
    $days      = $nights > 0 ? $nights + 1 : 0;

    $addonLines  = [];
    $addonsTotal = 0;
    foreach ($addons as $key) {
        $a   = ADDONS[$key];
        $qty = $a['per'] === 'booking' ? 1 : ($a['per'] === 'traveller' ? $travellers : $days);
        $amount = $a['price'] * $qty;
        $addonLines[] = [
            'key'    => $key,
            'label'  => $a['label'],
            'qty'    => $qty,
            'unit'   => $a['price'],
            'amount' => $amount,
        ];
        $addonsTotal += $amount;
    }

    $subtotal   = $stay + $activities + $transport + $addonsTotal;
    $serviceFee = (int) (round($subtotal * SERVICE_FEE_RATE / 10) * 10);
    $total      = $subtotal + $serviceFee;

    return [
        'stops'           => count($destinations),
        'travellers'      => $travellers,
        'style'           => $style,
        'style_label'     => STAY_STYLES[$style]['label'],
        'nights'          => $nights,
        'days'            => $days,
        'distance_km'     => (int) round($distance),
        'rooms'           => $rooms,
        'vehicles'        => $vehicles,
        'stay_cost'       => $stay,
        'activities_cost' => $activities,
        'transport_cost'  => $transport,
        'addons_cost'     => $addonsTotal,
        'addon_lines'     => $addonLines,
        'subtotal'        => $subtotal,
        'service_fee'     => $serviceFee,
        'total'           => $total,
        'per_person'      => $travellers > 0 ? (int) round($total / $travellers) : 0,
    ];
}

/**
 * Build a day-by-day itinerary from an ordered route.
 * Each destination contributes `nights` days; a final departure day is appended.
 *
 * @param array<int,array> $route destinations in order (id, name, icon, type, nights, cost, short_desc, highlights[])
 * @return array<int,array{day:int,date:?string,stop:string,icon:string,title:string,note:string,highlights:array<int,string>}>
 */
function build_itinerary(array $route, ?string $startDate): array
{
    $days = [];
    $dayNo = 1;
    $ts = null;
    if ($startDate) {
        $d = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        if ($d) {
            $ts = $d->getTimestamp();
        }
    }
    $dateFor = static function (int $offset) use ($ts): ?string {
        return $ts !== null ? date('D, j M Y', $ts + $offset * 86400) : null;
    };

    foreach ($route as $stop) {
        $n = max(1, (int) $stop['nights']);
        $hl = $stop['highlights'] ?? [];
        if (is_string($hl)) {
            $hl = array_values(array_filter(array_map('trim', explode(',', $hl))));
        }
        for ($i = 0; $i < $n; $i++) {
            $title = $i === 0 ? 'Arrive in ' . $stop['name'] : 'Explore ' . $stop['name'];
            $note  = $i === 0 ? $stop['short_desc'] : 'Slow day around ' . $stop['name'] . ' — pick two or three things you love.';
            $picks = [];
            $count = count($hl);
            for ($k = 0; $k < min(3, $count); $k++) {
                $picks[] = $hl[($i * 2 + $k) % $count];
            }
            $days[] = [
                'day'        => $dayNo,
                'date'       => $dateFor($dayNo - 1),
                'stop'       => $stop['name'],
                'icon'       => $stop['icon'] ?? '📍',
                'title'      => $title,
                'note'       => $note,
                'highlights' => $picks,
                'night'      => true,
            ];
            $dayNo++;
        }
    }
    if ($route) {
        $last = $route[count($route) - 1];
        $days[] = [
            'day'        => $dayNo,
            'date'       => $dateFor($dayNo - 1),
            'stop'       => 'Departure',
            'icon'       => '✈️',
            'title'      => 'Depart from ' . $last['name'],
            'note'       => 'Check out after breakfast and head to the airport or your next stop.',
            'highlights' => [],
            'night'      => false,
        ];
    }
    return $days;
}
