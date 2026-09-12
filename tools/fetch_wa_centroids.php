<?php
declare(strict_types=1);

/**
 * Fetch WA locality centroids from SLIP LGATE-234 envelope centers.
 * Run: php tools/fetch_wa_centroids.php
 */

const SLIP_LAYER = 'https://public-services.slip.wa.gov.au/public/rest/services/SLIP_Public_Services/Boundaries/MapServer/16/query';
const PAGE_SIZE = 500;
const OUT_FILE = __DIR__ . '/../includes/data/wa_locality_centroids.php';

function slip_fetch(string $url): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_USERAGENT => 'SandgroperDate/1.0',
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return $body === false ? null : $body;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 120, 'header' => "User-Agent: SandgroperDate/1.0\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    return $body === false ? null : $body;
}

function centroid_from_geometry(array $geom): ?array
{
    if (($geom['x'] ?? null) !== null && ($geom['y'] ?? null) !== null) {
        return [(float) $geom['y'], (float) $geom['x']];
    }
    $rings = $geom['rings'][0] ?? null;
    if (!$rings) {
        return null;
    }
    $sumX = 0.0;
    $sumY = 0.0;
    $n = count($rings);
    foreach ($rings as $pt) {
        $sumX += (float) $pt[0];
        $sumY += (float) $pt[1];
    }
    if ($n === 0) {
        return null;
    }
    return [round($sumY / $n, 6), round($sumX / $n, 6)];
}

$centroids = [];
$offset = 0;
do {
    $url = SLIP_LAYER . '?' . http_build_query([
        'where' => '1=1',
        'outFields' => 'name',
        'returnGeometry' => 'true',
        'outSR' => 4326,
        'f' => 'json',
        'resultOffset' => $offset,
        'resultRecordCount' => PAGE_SIZE,
    ]);
    $body = slip_fetch($url);
    if ($body === null) {
        fwrite(STDERR, "Fetch failed at offset $offset\n");
        exit(1);
    }
    $data = json_decode($body, true);
    $features = $data['features'] ?? [];
    $got = count($features);
    foreach ($features as $f) {
        $name = trim((string) ($f['attributes']['name'] ?? ''));
        $coords = centroid_from_geometry($f['geometry'] ?? []);
        if ($name !== '' && $coords !== null) {
            $title = ucwords(strtolower($name));
            $centroids[$title] = $coords;
        }
    }
    $offset += $got;
    fwrite(STDERR, "Fetched $got (total " . count($centroids) . ")\n");
} while ($got === PAGE_SIZE);

ksort($centroids, SORT_STRING | SORT_FLAG_CASE);
$php = "<?php\n";
$php .= "declare(strict_types=1);\n\n";
$php .= "// WA locality centroids from SLIP LGATE-234. Regenerate via tools/fetch_wa_centroids.php\n";
$php .= "return [\n";
foreach ($centroids as $name => $coords) {
    $php .= "    '" . str_replace("'", "\\'", $name) . "' => [{$coords[0]}, {$coords[1]}],\n";
}
$php .= "];\n";
file_put_contents(OUT_FILE, $php);
fwrite(STDERR, "Wrote " . count($centroids) . " centroids\n");
