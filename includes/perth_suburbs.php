<?php
declare(strict_types=1);

/**
 * Perth metro suburbs (curated title case) plus all WA gazetted localities from SLIP LGATE-234.
 */

function perth_suburbs(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $list = require __DIR__ . '/data/perth_suburb_names.php';
    sort($list, SORT_STRING | SORT_FLAG_CASE);
    return $list;
}

function wa_localities_from_slip(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $file = __DIR__ . '/data/wa_locality_names.php';
    if (!file_exists($file)) {
        return [];
    }
    $list = require $file;
    return is_array($list) ? $list : [];
}

function wa_suburb_title_case(string $name): string
{
    return ucwords(strtolower(trim($name)));
}

function wa_suburbs(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }

    $seen = [];
    $merged = [];

    foreach (perth_suburbs() as $suburb) {
        $key = strtolower($suburb);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $merged[] = $suburb;
        }
    }

    foreach (wa_localities_from_slip() as $name) {
        $title = wa_suburb_title_case($name);
        $key = strtolower($title);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $merged[] = $title;
        }
    }

    sort($merged, SORT_STRING | SORT_FLAG_CASE);
    $list = $merged;
    return $list;
}

function wa_suburb_valid(string $name): bool
{
    $needle = strtolower(trim($name));
    if ($needle === '') {
        return false;
    }
    foreach (wa_suburbs() as $suburb) {
        if (strtolower($suburb) === $needle) {
            return true;
        }
    }
    return false;
}

function wa_suburb_normalize(string $name): ?string
{
    $needle = strtolower(trim($name));
    if ($needle === '') {
        return null;
    }
    foreach (wa_suburbs() as $suburb) {
        if (strtolower($suburb) === $needle) {
            return $suburb;
        }
    }
    $needleSpaced = preg_replace('/\s+/', ' ', $needle) ?? $needle;
    foreach (wa_suburbs() as $suburb) {
        if (strtolower($suburb) === $needleSpaced) {
            return $suburb;
        }
    }
    return null;
}

function wa_suburb_in_state(float $lat, float $lng): bool
{
    return $lat >= -35.5 && $lat <= -10.0 && $lng >= 96.5 && $lng <= 129.5;
}

function perth_suburb_valid(string $name): bool
{
    return wa_suburb_valid($name);
}

function perth_suburb_normalize(string $name): ?string
{
    return wa_suburb_normalize($name);
}

function perth_suburb_in_metro(float $lat, float $lng): bool
{
    return $lat >= -32.75 && $lat <= -31.25 && $lng >= 115.45 && $lng <= 116.35;
}

function wa_locality_centroids(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $perth = require __DIR__ . '/data/perth_suburb_centroids.php';
    $extraFile = __DIR__ . '/data/wa_locality_centroids.php';
    $extra = file_exists($extraFile) ? require $extraFile : [];
    $map = array_merge($extra, $perth);
    return $map;
}

function wa_suburb_coords(string $suburb): ?array
{
    $needle = strtolower(trim($suburb));
    if ($needle === '') {
        return null;
    }
    foreach (wa_locality_centroids() as $name => $coords) {
        if (strtolower($name) === $needle) {
            return $coords;
        }
    }
    foreach (wa_suburbs() as $name) {
        if (strtolower($name) === $needle) {
            foreach (wa_locality_centroids() as $cName => $coords) {
                if (strtolower($cName) === $needle) {
                    return $coords;
                }
            }
        }
    }
    return null;
}
