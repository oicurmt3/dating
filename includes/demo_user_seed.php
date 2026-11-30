<?php
declare(strict_types=1);

require_once __DIR__ . '/seed_profile_helpers.php';
require_once __DIR__ . '/demo_user_profiles.php';

function demo_user_usernames(): array
{
    return array_column(demo_user_personas(), 'username');
}

/** @return array<string,string> suburb-style legacy username => current username */
function demo_user_legacy_username_map(): array
{
    return [
        'liam_perth' => 'trail_runner_29',
        'noah_scarborough' => 'surf_sunrise31',
        'jack_cottesloe' => 'coffee_first_27',
        'ethan_joondalup' => 'game_night_34',
        'boardgame_night34' => 'game_night_34',
        'lucas_fremantle' => 'live_gig_lucas',
        'ben_mandurah' => 'family_ready32',
        'ready_for_family32' => 'family_ready32',
        'will_subiaco' => 'gym_and_trails28',
        'alex_midland' => 'single_dad_alex',
        'ryan_leederville' => 'cinema_guy_33',
        'cooper_claremont' => 'active_cooper25',
        'olivia_perth' => 'brunch_and_gym28',
        'emma_fremantle' => 'travel_stamps30',
        'passport_stamps30' => 'travel_stamps30',
        'sophie_cottesloe' => 'beach_walks_soph',
        'chloe_rockingham' => 'mum_of_two_29',
        'mia_nedlands' => 'indie_bookgirl25',
        'isla_mandurah' => 'coastal_runs_31',
        'grace_subiaco' => 'quiet_nights_26',
        'lily_midland' => 'gym_tunes_lily29',
        'zoe_leederville' => 'netflix_fine32',
        'netflix_is_fine32' => 'netflix_fine32',
        'ava_claremont' => 'sports_mad_ava24',
    ];
}

function demo_user_resolve_user_id(PDO $pdo, string $username): int
{
    $username = strtolower(trim($username));
    if ($username === '' || !username_valid($username)) {
        return 0;
    }

    $findUser = $pdo->prepare(
        'SELECT id FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1'
    );
    $findUser->execute([$username]);
    $userId = (int) $findUser->fetchColumn();
    if ($userId > 0) {
        return $userId;
    }

    $legacyMap = demo_user_legacy_username_map();
    foreach ($legacyMap as $oldUsername => $newUsername) {
        if (strtolower($newUsername) !== $username) {
            continue;
        }
        $findUser->execute([strtolower($oldUsername)]);
        $userId = (int) $findUser->fetchColumn();
        if ($userId <= 0) {
            continue;
        }

        $findUser->execute([$username]);
        if ((int) $findUser->fetchColumn() > 0) {
            throw new RuntimeException("Cannot rename demo user {$oldUsername}: {$username} is already taken.");
        }

        $pdo->prepare('UPDATE users SET username = ? WHERE id = ? AND is_admin = 0')
            ->execute([$username, $userId]);
        return $userId;
    }

    return 0;
}

function demo_user_count(PDO $pdo): int
{
    $names = demo_user_usernames();
    if ($names === []) {
        return 0;
    }
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND username IN ({$placeholders})"
    );
    $stmt->execute($names);
    return (int) $stmt->fetchColumn();
}

/** @return array{inserted:int,refreshed:int,total:int} */
function run_demo_user_seed(PDO $pdo): array
{
    require_once __DIR__ . '/totp.php';

    if (db_table_columns('user_profile_values') === []) {
        throw new RuntimeException('user_profile_values table is missing. Run profile migrations first.');
    }

    $passwordHash = hash_password('DemoProfile2026!');
    $inserted = 0;
    $refreshed = 0;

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
    $pdo->beginTransaction();
    try {
        foreach (demo_user_personas() as $i => $persona) {
            $username = strtolower((string) $persona['username']);
            if ($username === 'admin' || !username_valid($username)) {
                throw new RuntimeException("Invalid demo username: {$username}");
            }

            $values = $persona['values'];
            $generated = seed_build_profile_values(
                $i + 1,
                (string) $persona['gender'],
                true
            );
            foreach ($generated as $fieldKey => $slugs) {
                if (!isset($values[$fieldKey])) {
                    $values[$fieldKey] = $slugs;
                }
            }

            $tier = seed_determine_tier($values);
            $matchPrefs = $persona['match_prefs'];

            $userId = demo_user_resolve_user_id($pdo, $username);

            if ($userId > 0) {
                $updateUser->execute([
                    $persona['age'],
                    $persona['suburb'],
                    $persona['lat'],
                    $persona['lng'],
                    $persona['gender'],
                    $persona['looking_for'],
                    $persona['relationship_intent'],
                    $persona['pref_age_min'],
                    $persona['pref_age_max'],
                    $persona['pref_distance_km'],
                    $userId,
                ]);
                seed_clear_user_profile($pdo, $userId);
                $refreshed++;
            } else {
                $insertUser->execute([
                    $username,
                    $passwordHash,
                    $persona['age'],
                    $persona['suburb'],
                    $persona['lat'],
                    $persona['lng'],
                    '',
                    $persona['gender'],
                    $persona['looking_for'],
                    $persona['relationship_intent'],
                    $persona['pref_age_min'],
                    $persona['pref_age_max'],
                    $persona['pref_distance_km'],
                ]);
                $userId = (int) $pdo->lastInsertId();
                if ($userId <= 0) {
                    throw new RuntimeException("Failed to insert demo user {$username}.");
                }
                if ($userId === 1) {
                    throw new RuntimeException('Demo user seed attempted to use admin id 1. Aborting.');
                }
                $inserted++;
            }

            seed_apply_user_profile($pdo, $userId, $values, $matchPrefs, $tier);
            seed_store_totp_if_available($userId);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw new RuntimeException('Database seed error: ' . $e->getMessage(), 0, $e);
    }

    return [
        'inserted' => $inserted,
        'refreshed' => $refreshed,
        'total' => demo_user_count($pdo),
    ];
}
