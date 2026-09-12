<?php
declare(strict_types=1);

require_once __DIR__ . '/seed_profile_helpers.php';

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

/** @return array{inserted:int,refreshed:int,total:int} */
function run_test_user_seed(PDO $pdo): array
{
    require_once __DIR__ . '/profile_schema.php';
    require_once __DIR__ . '/perth_suburbs.php';

    if (db_table_columns('user_profile_values') === []) {
        throw new RuntimeException('user_profile_values table is missing. Run profile migrations first.');
    }

    $passwordHash = hash_password(TEST_USER_PASSWORD);

    $insertUser = $pdo->prepare(
        'INSERT INTO users (
            username, password_hash, age, suburb, lat, lng, interests, gender, looking_for,
            relationship_intent, profile_tier, pref_age_min, pref_age_max, pref_distance_km, last_active
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW())'
    );
    $updateUser = $pdo->prepare(
        'UPDATE users SET age = ?, suburb = ?, lat = ?, lng = ?, gender = ?, looking_for = ?,
            relationship_intent = ?, pref_age_min = ?, pref_age_max = ?, pref_distance_km = ?, last_active = NOW()
         WHERE id = ? AND is_admin = 0'
    );
    $findUser = $pdo->prepare(
        'SELECT id FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1'
    );

    $inserted = 0;
    $refreshed = 0;

    $pdo->beginTransaction();
    try {
        foreach (test_user_profiles() as $profile) {
            $username = $profile['username'];
            $gender = $profile['gender'];
            $i = $profile['index'];
            $suburb = $profile['suburb'];

            if (strtolower($username) === 'admin') {
                continue;
            }

            $includeAdvanced = $i % 4 !== 0;
            $profileValues = seed_build_profile_values($i, $gender, $includeAdvanced);
            $age = test_user_age_for_index($i);
            [$prefMin, $prefMax] = test_user_pref_age_range($age);
            $distance = 25 + (($i * 3) % 200);
            $tier = seed_determine_tier($profileValues);
            $matchPrefs = seed_build_match_prefs($i, $profileValues);
            $relationshipIntent = seed_relationship_intent_for_index($i);

            $findUser->execute([$username]);
            $userId = (int) $findUser->fetchColumn();

            if ($userId > 0) {
                $updateUser->execute([
                    $age,
                    $suburb['name'],
                    $suburb['lat'],
                    $suburb['lng'],
                    $gender,
                    test_user_looking_for($gender, $i),
                    $relationshipIntent,
                    $prefMin,
                    $prefMax,
                    $distance,
                    $userId,
                ]);
                seed_clear_user_profile($pdo, $userId);
                $refreshed++;
            } else {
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
                    $relationshipIntent,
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
                $inserted++;
            }

            seed_apply_user_profile($pdo, $userId, $profileValues, $matchPrefs, $tier);
            seed_store_totp_if_available($userId);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw new RuntimeException('Test user seed error: ' . $e->getMessage(), 0, $e);
    }

    return [
        'inserted' => $inserted,
        'refreshed' => $refreshed,
        'total' => test_user_count($pdo),
    ];
}
