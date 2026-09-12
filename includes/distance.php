<?php
declare(strict_types=1);

/** Straight-line and driving distance helpers (haversine from distance.php). */

function distance_slider_steps(): int
{
    return defined('DISTANCE_SLIDER_STEPS') ? max(100, (int) DISTANCE_SLIDER_STEPS) : 1000;
}

function distance_clamp_km(int $km): int
{
    return max(PREF_DISTANCE_MIN_KM, min(PREF_DISTANCE_MAX_KM, $km));
}

function distance_km_to_slider(int $km): int
{
    $km = distance_clamp_km($km);
    $min = (float) PREF_DISTANCE_MIN_KM;
    $max = (float) PREF_DISTANCE_MAX_KM;
    $steps = distance_slider_steps();
    if ($km <= (int) $min) {
        return 0;
    }
    if ($km >= (int) $max) {
        return $steps;
    }
    $t = log($km / $min) / log($max / $min);
    return (int) round($t * $steps);
}

function distance_slider_to_km(int $slider): int
{
    $steps = distance_slider_steps();
    $slider = max(0, min($steps, $slider));
    if ($slider <= 0) {
        return PREF_DISTANCE_MIN_KM;
    }
    if ($slider >= $steps) {
        return PREF_DISTANCE_MAX_KM;
    }
    $min = (float) PREF_DISTANCE_MIN_KM;
    $max = (float) PREF_DISTANCE_MAX_KM;
    $t = $slider / $steps;
    return distance_clamp_km((int) round($min * (($max / $min) ** $t)));
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function distance_between_users(array $viewer, array $candidate): ?float
{
    if (($viewer['lat'] ?? null) === null || ($viewer['lng'] ?? null) === null
        || ($candidate['lat'] ?? null) === null || ($candidate['lng'] ?? null) === null) {
        return null;
    }
    $km = haversine_km(
        (float) $viewer['lat'],
        (float) $viewer['lng'],
        (float) $candidate['lat'],
        (float) $candidate['lng']
    );
    return round($km, 1);
}

function format_distance_km(?float $km): string
{
    if ($km === null) {
        return '—';
    }
    return rtrim(rtrim(number_format($km, 1, '.', ''), '0'), '.') . ' km';
}

function geocode_suburb(string $suburb): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $url = 'https://nominatim.openstreetmap.org/search?q='
        . urlencode($suburb . ', Western Australia, Australia')
        . '&format=json&limit=1';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT => 'SandgroperDate/1.0',
        CURLOPT_TIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === false || $httpCode !== 200) {
        return null;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data[0]['lat']) || empty($data[0]['lon'])) {
        return null;
    }
    return ['lat' => (float) $data[0]['lat'], 'lng' => (float) $data[0]['lon']];
}

function driving_distance_km(float $lat1, float $lng1, float $lat2, float $lng2): ?float
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $url = "http://router.project-osrm.org/route/v1/driving/{$lng1},{$lat1};{$lng2},{$lat2}?overview=false";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === false || $httpCode !== 200) {
        return null;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || ($data['code'] ?? '') !== 'Ok' || empty($data['routes'][0]['distance'])) {
        return null;
    }
    return (float) $data['routes'][0]['distance'] / 1000;
}

function distance_between_suburbs(string $suburb1, string $suburb2): array
{
    $coords1 = geocode_suburb($suburb1);
    $coords2 = geocode_suburb($suburb2);
    if ($coords1 === null || $coords2 === null) {
        return ['error' => 'One or both suburbs not found.'];
    }
    $drivingKm = driving_distance_km(
        $coords1['lat'],
        $coords1['lng'],
        $coords2['lat'],
        $coords2['lng']
    );
    if ($drivingKm !== null) {
        return [
            'suburb1' => $suburb1,
            'suburb2' => $suburb2,
            'distance_km' => round($drivingKm, 2),
            'type' => 'driving',
        ];
    }
    return [
        'suburb1' => $suburb1,
        'suburb2' => $suburb2,
        'distance_km' => round(haversine_km(
            $coords1['lat'],
            $coords1['lng'],
            $coords2['lat'],
            $coords2['lng']
        ), 2),
        'type' => 'straight-line',
    ];
}
