<?php
declare(strict_types=1);

require_once __DIR__ . '/directory_prefs.php';

function matching_distance_km(array $viewer, array $candidate): ?float
{
    return directory_distance_km($viewer, $candidate);
}

function matching_prepare_candidate(array $row): array
{
    return directory_prepare_candidate($row);
}

function matching_passes_hard_filters(array $viewer, array $candidate, array $matchPrefs): bool
{
    return directory_passes_hard_rules($viewer, $candidate, $matchPrefs);
}
