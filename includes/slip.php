<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/perth_suburbs.php';

const SLIP_LOCALITIES_LAYER = 'https://public-services.slip.wa.gov.au/public/rest/services/SLIP_Public_Services/Boundaries/MapServer/16/query';

function slip_http_get(string $url): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'SandgroperDate/1.0',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            return null;
        }
        return $body;
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout' => 10,
            'header' => "User-Agent: SandgroperDate/1.0\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $body = @file_get_contents($url, false, $ctx);
    return $body === false ? null : $body;
}

function slip_query_locality_at_point(float $lat, float $lng): ?string
{
    $geometry = json_encode([
        'x' => $lng,
        'y' => $lat,
        'spatialReference' => ['wkid' => 4326],
    ]);

    $url = SLIP_LOCALITIES_LAYER . '?' . http_build_query([
        'geometry' => $geometry,
        'geometryType' => 'esriGeometryPoint',
        'spatialRel' => 'esriSpatialRelIntersects',
        'outFields' => 'name',
        'returnGeometry' => 'false',
        'f' => 'json',
    ]);

    $body = slip_http_get($url);
    if ($body === null) {
        return null;
    }

    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['features'][0]['attributes']['name'])) {
        return null;
    }

    return trim((string) $data['features'][0]['attributes']['name']);
}

function slip_nearest_wa_suburb(float $lat, float $lng): ?array
{
    if (!wa_suburb_in_state($lat, $lng)) {
        return null;
    }

    $slipName = slip_query_locality_at_point($lat, $lng);
    if ($slipName !== null) {
        $normalized = wa_suburb_normalize($slipName);
        if ($normalized !== null) {
            return ['suburb' => $normalized, 'source' => 'slip'];
        }
    }

    if (perth_suburb_in_metro($lat, $lng)) {
        return slip_nearest_suburb_by_centroid($lat, $lng);
    }

    return null;
}

function slip_nearest_perth_suburb(float $lat, float $lng): ?array
{
    return slip_nearest_wa_suburb($lat, $lng);
}

function slip_nearest_suburb_by_centroid(float $lat, float $lng): ?array
{
    $centroids = require __DIR__ . '/data/perth_suburb_centroids.php';
    $best = null;
    $bestDist = PHP_FLOAT_MAX;

    foreach ($centroids as $name => $coords) {
        $d = haversine_km($lat, $lng, $coords[0], $coords[1]);
        if ($d < $bestDist) {
            $bestDist = $d;
            $best = $name;
        }
    }

    if ($best === null) {
        return null;
    }

    return ['suburb' => $best, 'source' => 'centroid', 'distance_km' => round($bestDist, 2)];
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}
