<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';

/** @return list<string> */
function seed_catalog_option_slugs(string $fieldKey, bool $includeSentinel = true): array
{
    $options = profile_catalog_options_for_field($fieldKey, true);
    $slugs = array_keys($options);
    if (!$includeSentinel) {
        $slugs = array_values(array_filter(
            $slugs,
            static fn(string $slug): bool => !str_contains($slug, 'prefer_not')
        ));
    }
    return $slugs !== [] ? $slugs : array_keys($options);
}

function seed_pick_slug(array $slugs, int $seed): string
{
    return $slugs[$seed % count($slugs)];
}

/** @return list<string> */
function seed_pick_many_slugs(array $slugs, int $seed, int $count): array
{
    if ($count < 1 || $slugs === []) {
        return [];
    }
    $picked = [];
    $offset = $seed % count($slugs);
    for ($i = 0; $i < min($count, count($slugs)); $i++) {
        $picked[] = $slugs[($offset + $i) % count($slugs)];
    }
    return array_values(array_unique($picked));
}

/**
 * @return array<string, list<string>>
 */
function seed_build_profile_values(int $index, string $gender, bool $includeAdvanced): array
{
    $values = [];
    $seed = $index + ($gender === 'female' ? 1000 : 0);

    foreach (profile_catalog_fields(true) as $field) {
        $fieldKey = (string) $field['field_key'];
        $tier = (string) ($field['tier'] ?? 'core');
        if ($tier === 'advanced' && !$includeAdvanced) {
            continue;
        }

        $fieldType = (string) ($field['field_type'] ?? 'enum');
        $maxSelections = (int) ($field['max_selections'] ?? 0);
        $useSentinel = ($seed + crc32($fieldKey)) % 11 === 0;
        $slugs = seed_catalog_option_slugs($fieldKey, $useSentinel);

        if ($fieldType === 'chip') {
            if ($fieldKey === 'interests') {
                $count = ($seed % 5) + 1;
            } elseif ($fieldKey === 'body') {
                $count = $maxSelections > 0 ? min($maxSelections, ($seed % 3) + 1) : 1;
            } else {
                $count = $maxSelections > 0 ? min($maxSelections, ($seed % $maxSelections) + 1) : 1;
            }
            $values[$fieldKey] = seed_pick_many_slugs($slugs, $seed + crc32($fieldKey), $count);
            continue;
        }

        $values[$fieldKey] = [seed_pick_slug($slugs, $seed + crc32($fieldKey))];
    }

    if (($values['interests'] ?? []) === []) {
        $interestSlugs = seed_catalog_option_slugs('interests', false);
        $values['interests'] = [seed_pick_slug($interestSlugs, $seed)];
    }

    return $values;
}

/**
 * @param array<string, list<string>> $profileValues
 * @return list<array{field_key:string,value_slug:string,mode:string}>
 */
function seed_build_match_prefs(int $index, array $profileValues): array
{
    $prefs = [];
    $modes = ['prefer', 'hard', 'prefer_not', 'never'];

    $candidates = [
        ['children_future', 0, $index % 4 === 0 ? 'prefer' : 'prefer_not'],
        ['smoking', 0, $modes[($index + 1) % 4]],
        ['alcohol', 0, $modes[($index + 2) % 4]],
        ['personality', 0, $index % 3 === 0 ? 'prefer' : 'ignore'],
    ];

    if ($index % 5 === 0) {
        $interestSlugs = $profileValues['interests'] ?? [];
        if ($interestSlugs !== []) {
            $prefs[] = [
                'field_key' => 'interests',
                'value_slug' => $interestSlugs[0],
                'mode' => $index % 10 === 0 ? 'prefer_not' : 'prefer',
            ];
        }
    }

    foreach ($candidates as $pos => [$fieldKey, $optionIndex, $mode]) {
        if ($mode === 'ignore') {
            continue;
        }
        $options = $profileValues[$fieldKey] ?? [];
        if ($options === []) {
            continue;
        }
        $valueSlug = $options[min($optionIndex, count($options) - 1)];
        if ($index % 7 !== 0 && $mode === 'never' && $pos > 1) {
            continue;
        }
        $prefs[] = [
            'field_key' => $fieldKey,
            'value_slug' => $valueSlug,
            'mode' => $mode,
        ];
    }

    return $prefs;
}

/** @param array<string, list<string>> $profileValues */
function seed_determine_tier(array $profileValues): int
{
    foreach (profile_advanced_fields() as $fieldKey) {
        if (($profileValues[$fieldKey] ?? []) !== []) {
            return 2;
        }
    }
    return 1;
}

function seed_relationship_intent_for_index(int $index): string
{
    $options = ['dating', 'serious', 'casual', 'unsure'];
    return $options[$index % count($options)];
}

function seed_clear_user_profile(PDO $pdo, int $userId): void
{
    if ($userId <= 0) {
        return;
    }
    $pdo->prepare('DELETE FROM user_profile_values WHERE user_id = ?')->execute([$userId]);
    if (db_table_columns('user_match_option_prefs') !== []) {
        $pdo->prepare('DELETE FROM user_match_option_prefs WHERE user_id = ?')->execute([$userId]);
    }
}

/**
 * @param array<string, list<string>> $values
 * @param list<array{field_key:string,value_slug:string,mode:string}> $matchPrefs
 */
function seed_apply_user_profile(PDO $pdo, int $userId, array $values, array $matchPrefs, int $tier): void
{
    if ($userId <= 0) {
        return;
    }

    $insertValue = $pdo->prepare(
        'INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug) VALUES (?, ?, ?)'
    );
    foreach ($values as $fieldKey => $slugs) {
        foreach ($slugs as $valueSlug) {
            if (!profile_self_option_valid($fieldKey, $valueSlug)) {
                continue;
            }
            $insertValue->execute([$userId, $fieldKey, $valueSlug]);
        }
    }

    if (db_table_columns('user_match_option_prefs') !== []) {
        $insertPref = $pdo->prepare(
            'INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode) VALUES (?, ?, ?, ?)'
        );
        foreach ($matchPrefs as $pref) {
            $mode = profile_sanitize_match_mode($pref['mode'] ?? 'ignore');
            if ($mode === 'ignore') {
                continue;
            }
            $fieldKey = (string) ($pref['field_key'] ?? '');
            $valueSlug = (string) ($pref['value_slug'] ?? '');
            if ($fieldKey === '' || $valueSlug === '') {
                continue;
            }
            $insertPref->execute([$userId, $fieldKey, $valueSlug, $mode]);
        }
    }

    $pdo->prepare('UPDATE users SET profile_tier = ? WHERE id = ?')->execute([max(1, $tier), $userId]);
}

function seed_store_totp_if_available(int $userId): void
{
    if ($userId <= 0 || !function_exists('totp_table_exists') || !totp_table_exists()) {
        return;
    }
    if (!function_exists('totp_store')) {
        require_once __DIR__ . '/totp.php';
    }
    if (function_exists('totp_store') && defined('TEST_TOTP_SECRET')) {
        totp_store($userId, TEST_TOTP_SECRET);
    }
}
