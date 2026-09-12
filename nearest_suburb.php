<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_api.php';
require_once __DIR__ . '/includes/slip.php';

$user = current_user();
if (!$user) {
    json_response(['error' => 'unauthorized', 'message' => 'Please log in again.'], 401);
}

$lat = filter_input(INPUT_GET, 'lat', FILTER_VALIDATE_FLOAT);
$lng = filter_input(INPUT_GET, 'lng', FILTER_VALIDATE_FLOAT);

if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    json_response(['error' => 'invalid_coordinates', 'message' => 'Invalid GPS coordinates.'], 400);
}

$result = slip_nearest_wa_suburb((float) $lat, (float) $lng);
if ($result === null) {
    json_response([
        'error' => 'outside_wa',
        'message' => 'Could not match your location to a WA town. Pick one from the list.',
    ], 404);
}

json_response([
    'suburb' => $result['suburb'],
    'source' => $result['source'],
    'distance_km' => $result['distance_km'] ?? null,
]);
