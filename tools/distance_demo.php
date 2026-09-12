<?php
declare(strict_types=1);

/**
 * Dev-only WA suburb distance demo (OSRM with straight-line fallback).
 * Not used by the app; tools/ is blocked from web access via .htaccess.
 */

require_once __DIR__ . '/../includes/distance.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['suburb1'], $_POST['suburb2'])) {
    header('Content-Type: application/json');
    $suburb1 = trim((string) $_POST['suburb1']);
    $suburb2 = trim((string) $_POST['suburb2']);
    if ($suburb1 === '' || $suburb2 === '') {
        echo json_encode(['error' => 'Please enter both suburbs.']);
        exit;
    }
    echo json_encode(distance_between_suburbs($suburb1, $suburb2));
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WA Suburb Distance</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 500px; margin: 3rem auto; padding: 0 1rem; background: #f0f2f5; }
        input, button { padding: 0.7rem; margin: 0.3rem 0; width: 100%; box-sizing: border-box; font-size: 1rem; }
        button { background: #4a6fa5; color: white; border: none; border-radius: 8px; cursor: pointer; }
        button:hover { background: #3d5d8a; }
        #result { margin-top: 1.5rem; padding: 1rem; border-radius: 8px; background: #fff; }
        .badge { font-size: 0.8rem; color: #6b7c93; }
    </style>
</head>
<body>
    <h1>WA Suburb Distance</h1>
    <p>Estimate driving distance between two suburbs (OSRM with straight-line fallback).</p>

    <input type="text" id="sub1" placeholder="e.g. Subiaco" value="Subiaco">
    <input type="text" id="sub2" placeholder="e.g. Fremantle" value="Fremantle">
    <button type="button" onclick="getDistance()">Calculate distance</button>

    <div id="result">Ready to calculate.</div>

    <script>
        async function getDistance() {
            var s1 = document.getElementById('sub1').value.trim();
            var s2 = document.getElementById('sub2').value.trim();
            var resultDiv = document.getElementById('result');
            if (!s1 || !s2) {
                resultDiv.textContent = 'Please enter both suburbs.';
                return;
            }
            resultDiv.textContent = 'Searching…';
            var formData = new FormData();
            formData.append('suburb1', s1);
            formData.append('suburb2', s2);
            try {
                var response = await fetch(window.location.href, { method: 'POST', body: formData });
                var data = await response.json();
                if (data.error) {
                    resultDiv.textContent = data.error;
                } else {
                    var note = data.type === 'driving' ? '' : ' (straight-line estimate)';
                    resultDiv.innerHTML = '<strong>' + data.suburb1 + '</strong> &rarr; <strong>' + data.suburb2 + '</strong><br>'
                        + 'Distance: <strong>' + data.distance_km + ' km</strong>'
                        + '<span class="badge">' + note + '</span>';
                }
            } catch (e) {
                resultDiv.textContent = 'Network error. Please try again.';
            }
        }
    </script>
</body>
</html>
