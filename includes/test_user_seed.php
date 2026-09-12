<?php
declare(strict_types=1);

const TEST_USER_PASSWORD = 'TestProfile2026!';
const TEST_USER_COUNT_PER_GENDER = 100;

function test_user_handle_lists(): array
{
    static $lists = null;
    if ($lists !== null) {
        return $lists;
    }

    $file = __DIR__ . '/data/test_user_handles.php';
    if (!is_file($file)) {
        throw new RuntimeException('test_user_handles.php not found.');
    }

    $lists = require $file;
    if (!is_array($lists['male'] ?? null) || !is_array($lists['female'] ?? null)) {
        throw new RuntimeException('test_user_handles.php must return male and female handle arrays.');
    }

    return $lists;
}

/**
 * @return list<array{username: string, gender: string, index: int, suburb: array{name: string, lat: float, lng: float}}>
 */
function test_user_profiles(): array
{
    static $profiles = null;
    if ($profiles !== null) {
        return $profiles;
    }

    $handles = test_user_handle_lists();
    $suburbs = test_user_seed_suburbs();
    $profiles = [];
    $used = [];

    foreach (['male' => 0, 'female' => 37] as $gender => $suburbOffset) {
        $handleList = $handles[$gender];
        if (count($handleList) !== TEST_USER_COUNT_PER_GENDER) {
            throw new RuntimeException("Expected " . TEST_USER_COUNT_PER_GENDER . " {$gender} handles, found " . count($handleList) . '.');
        }

        for ($i = 0; $i < TEST_USER_COUNT_PER_GENDER; $i++) {
            $username = strtolower((string) $handleList[$i]);
            $suburb = $suburbs[($i + $suburbOffset) % count($suburbs)];

            if (isset($used[$username])) {
                throw new RuntimeException("Duplicate test handle in catalog: {$username}");
            }
            if (!username_valid($username)) {
                throw new RuntimeException("Invalid test handle: {$username}");
            }
            if (strtolower($username) === 'admin') {
                throw new RuntimeException('Test handle list must not include admin.');
            }

            $used[$username] = true;
            $profiles[] = [
                'username' => $username,
                'gender' => $gender,
                'index' => $i + 1,
                'suburb' => $suburb,
            ];
        }
    }

    return $profiles;
}

function test_user_usernames(): array
{
    return array_column(test_user_profiles(), 'username');
}

function test_user_count(PDO $pdo): int
{
    $names = test_user_usernames();
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND username IN ({$placeholders})"
    );
    $stmt->execute($names);
    return (int) $stmt->fetchColumn();
}

function test_user_seed_suburbs(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }

    require_once __DIR__ . '/perth_suburbs.php';

    $withCoords = [];
    foreach (perth_suburbs() as $suburb) {
        $coords = wa_suburb_coords($suburb);
        if ($coords !== null) {
            $withCoords[] = [
                'name' => $suburb,
                'lat' => $coords[0],
                'lng' => $coords[1],
            ];
        }
    }

    if ($withCoords === []) {
        throw new RuntimeException('No Perth suburbs with coordinates found for test user seeding.');
    }

    $list = $withCoords;
    return $list;
}

function test_user_catalog_option_slugs(string $fieldKey, bool $includeSentinel = true): array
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

function test_user_pick_slug(array $slugs, int $seed): string
{
    return $slugs[$seed % count($slugs)];
}

function test_user_pick_many_slugs(array $slugs, int $seed, int $count): array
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

function test_user_build_profile_values(int $index, string $gender, bool $includeAdvanced): array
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
        $slugs = test_user_catalog_option_slugs($fieldKey, $useSentinel);

        if ($fieldType === 'chip') {
            if ($fieldKey === 'interests') {
                $count = ($seed % 5) + 1;
            } elseif ($fieldKey === 'body') {
                $count = ($seed % 3) + 1;
            } else {
                $count = $maxSelections > 0 ? min($maxSelections, ($seed % $maxSelections) + 1) : 1;
            }
            $values[$fieldKey] = test_user_pick_many_slugs($slugs, $seed + crc32($fieldKey), $count);
            continue;
        }

        $values[$fieldKey] = [test_user_pick_slug($slugs, $seed + crc32($fieldKey))];
    }

    if (($values['interests'] ?? []) === []) {
        $interestSlugs = test_user_catalog_option_slugs('interests', false);
        $values['interests'] = [test_user_pick_slug($interestSlugs, $seed)];
    }

    return $values;
}

function test_user_build_match_prefs(int $index, array $profileValues): array
{
    if ($index % 5 !== 0) {
        return [];
    }

    $modes = ['prefer', 'hard', 'prefer_not', 'never'];
    $prefs = [];
    $targets = [
        ['children_future', 0],
        ['smoking', 0],
        ['interests', 0],
        ['alcohol', 0],
    ];

    foreach ($targets as $pos => [$fieldKey, $optionIndex]) {
        $options = $profileValues[$fieldKey] ?? [];
        if ($options === []) {
            continue;
        }
        $valueSlug = $options[min($optionIndex, count($options) - 1)];
        $prefs[] = [
            'field_key' => $fieldKey,
            'value_slug' => $valueSlug,
            'mode' => $modes[($index + $pos) % count($modes)],
        ];
    }

    return $prefs;
}

function test_user_determine_tier(array $profileValues): int
{
    foreach (profile_advanced_fields() as $fieldKey) {
        if (($profileValues[$fieldKey] ?? []) !== []) {
            return 2;
        }
    }
    return 1;
}

function test_user_age_for_index(int $index): int
{
    return 18 + (($index * 7 + 3) % 53);
}

function test_user_looking_for(string $gender, int $index): string
{
    if ($index % 10 === 0) {
        return 'any';
    }
    return $gender === 'male' ? 'female' : 'male';
}

function test_user_pref_age_range(int $age): array
{
    $min = max(18, $age - 8 - ($age % 3));
    $max = min(99, $age + 10 + ($age % 5));
    if ($min > $max) {
        $max = $min;
    }
    return [$min, $max];
}

function run_test_user_seed(PDO $pdo): array
{
    require_once __DIR__ . '/profile_schema.php';
    require_once __DIR__ . '/perth_suburbs.php';
    require_once __DIR__ . '/totp.php';

    if (db_table_columns('user_profile_values') === []) {
        throw new RuntimeException('user_profile_values table is missing. Run profile migrations first.');
    }

    $passwordHash = hash_password(TEST_USER_PASSWORD);
    $hasMatchPrefs = db_table_columns('user_match_option_prefs') !== [];

    $insertUser = $pdo->prepare(
        'INSERT INTO users (
            username, password_hash, age, suburb, lat, lng, interests, gender, looking_for,
            profile_tier, pref_age_min, pref_age_max, pref_distance_km, last_active
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $existsStmt = $pdo->prepare(
        'SELECT id FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1'
    );
    $insertValue = $pdo->prepare(
        'INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug) VALUES (?, ?, ?)'
    );
    $insertPref = $hasMatchPrefs
        ? $pdo->prepare(
            'INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode) VALUES (?, ?, ?, ?)'
        )
        : null;

    $inserted = 0;
    $skipped = 0;

    $pdo->beginTransaction();
    try {
        foreach (test_user_profiles() as $profile) {
            $username = $profile['username'];
            $gender = $profile['gender'];
            $i = $profile['index'];
            $suburb = $profile['suburb'];

            if (strtolower($username) === 'admin') {
                $skipped++;
                continue;
            }

            $existsStmt->execute([$username]);
            if ($existsStmt->fetchColumn()) {
                $skipped++;
                continue;
            }

            $includeAdvanced = $i % 4 !== 0;
            $profileValues = test_user_build_profile_values($i, $gender, $includeAdvanced);
            $age = test_user_age_for_index($i);
            [$prefMin, $prefMax] = test_user_pref_age_range($age);
            $distance = 25 + (($i * 3) % 56);
            $tier = test_user_determine_tier($profileValues);

            $insertUser->execute([
                $username,
                $passwordHash,
                $age,
                $suburb['name'],
                $suburb['lat'],
                $suburb['lng'],
                '',
                $gender,
                test_user_looking_for($gender, $i),
                $tier,
                $prefMin,
                $prefMax,
                $distance,
            ]);
            $userId = (int) $pdo->lastInsertId();
            if ($userId <= 0) {
                throw new RuntimeException("Failed to insert test user {$username}.");
            }
            if ($userId === 1) {
                throw new RuntimeException('Test user seed attempted to use admin id 1. Aborting.');
            }

            foreach ($profileValues as $fieldKey => $slugs) {
                foreach ($slugs as $valueSlug) {
                    $insertValue->execute([$userId, $fieldKey, $valueSlug]);
                }
            }

            if ($insertPref !== null) {
                foreach (test_user_build_match_prefs($i, $profileValues) as $pref) {
                    $insertPref->execute([
                        $userId,
                        $pref['field_key'],
                        $pref['value_slug'],
                        $pref['mode'],
                    ]);
                }
            }

            if (totp_table_exists()) {
                totp_store($userId, TEST_TOTP_SECRET);
            }

            $inserted++;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw new RuntimeException('Test user seed error: ' . $e->getMessage(), 0, $e);
    }

    return [
        'inserted' => $inserted,
        'skipped' => $skipped,
        'total' => test_user_count($pdo),
    ];
}
