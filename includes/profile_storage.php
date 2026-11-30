<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/distance.php';

function profile_table_exists(string $table): bool
{
    return db_table_columns($table) !== [];
}

/**
 * Me toggles for public cards — user_profile_values only (never legacy users.* enum columns).
 *
 * @return array<string, list<string>>
 */
function profile_public_self_map(array $user): array
{
    static $cache = [];
    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0) {
        return array_fill_keys(profile_self_fields(), []);
    }
    if (!isset($cache[$userId])) {
        $cache[$userId] = profile_load_self_values($userId);
    }
    return $cache[$userId];
}

/**
 * @return list<string>
 */
function profile_public_self_slugs(array $user, string $field): array
{
    $values = profile_public_self_map($user)[$field] ?? [];
    return array_values(array_filter(
        $values,
        static fn(string $slug): bool => $slug !== profile_prefer_not_say()
    ));
}

/**
 * @return list<string>
 */
function profile_public_display_labels(array $user, string $field): array
{
    $labels = [];
    foreach (profile_public_self_slugs($user, $field) as $slug) {
        $labels[] = profile_option_label($field, $slug);
    }
    return $labels;
}

function profile_public_display_has_any(array $user): bool
{
    foreach (profile_self_fields() as $field) {
        if (profile_public_display_labels($user, $field) !== []) {
            return true;
        }
    }
    return false;
}

/** @return array<int, array<string, list<string>>> */
function &profile_self_values_request_cache(): array
{
    static $cache = [];
    return $cache;
}

/** @return array<string, list<string>> */
function profile_empty_self_values(): array
{
    return array_fill_keys(profile_self_fields(), []);
}

/**
 * @param int[] $userIds
 * @return array<int, array<string, list<string>>>
 */
function profile_load_self_values_bulk(array $userIds): array
{
    $userIds = array_values(array_unique(array_filter(
        array_map('intval', $userIds),
        static fn (int $id): bool => $id > 0
    )));
    $cache = &profile_self_values_request_cache();
    $missing = [];
    foreach ($userIds as $uid) {
        if (!array_key_exists($uid, $cache)) {
            $missing[] = $uid;
        }
    }
    if ($missing !== [] && profile_table_exists('user_profile_values')) {
        foreach ($missing as $uid) {
            $cache[$uid] = profile_empty_self_values();
        }
        $placeholders = implode(',', array_fill(0, count($missing), '?'));
        $stmt = db()->prepare(
            "SELECT user_id, field_key, value_slug
             FROM user_profile_values
             WHERE user_id IN ($placeholders)
             ORDER BY user_id, field_key, value_slug"
        );
        $stmt->execute($missing);
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int) $row['user_id'];
            $key = $row['field_key'];
            if (isset($cache[$uid][$key])) {
                $cache[$uid][$key][] = $row['value_slug'];
            }
        }
    } elseif ($missing !== []) {
        foreach ($missing as $uid) {
            $cache[$uid] = profile_empty_self_values();
        }
    }

    $out = [];
    foreach ($userIds as $uid) {
        $out[$uid] = $cache[$uid] ?? profile_empty_self_values();
    }
    return $out;
}

function profile_load_self_values(int $userId): array
{
    if ($userId <= 0) {
        return profile_empty_self_values();
    }
    $cache = &profile_self_values_request_cache();
    if (array_key_exists($userId, $cache)) {
        return $cache[$userId];
    }
    profile_load_self_values_bulk([$userId]);
    return $cache[$userId] ?? profile_empty_self_values();
}

/**
 * @param array<string, list<string>> $self
 * @return array<string, list<string>>
 */
function profile_apply_enum_fallback_to_self(array $self, array $userRow): array
{
    foreach (profile_all_enum_fields() as $field) {
        if (($self[$field] ?? []) !== []) {
            continue;
        }
        $legacy = $userRow[$field] ?? null;
        if (is_string($legacy) && $legacy !== '' && $legacy !== profile_prefer_not_say()) {
            $self[$field] = [$legacy];
        }
    }
    return $self;
}

function profile_load_self_values_with_enum_fallback(int $userId, array $userRow = []): array
{
    $self = profile_load_self_values($userId);
    return profile_apply_enum_fallback_to_self($self, $userRow);
}

function profile_default_match_prefs(): array
{
    $prefs = [];
    foreach (profile_self_fields() as $field) {
        foreach (profile_field_options($field) as $slug => $_label) {
            $prefs[$field][$slug] = 'ignore';
        }
    }
    return $prefs;
}

function profile_normalize_match_prefs(array $raw): array
{
    $out = profile_default_match_prefs();
    foreach ($raw as $field => $slugs) {
        if (!is_array($slugs) || !isset($out[$field])) {
            continue;
        }
        foreach ($slugs as $slug => $mode) {
            if (isset($out[$field][$slug])) {
                $out[$field][$slug] = profile_sanitize_match_mode((string) $mode);
            }
        }
    }
    return $out;
}

function profile_parse_post_match_options_if_present(array $post): ?array
{
    if (!empty($post['match_options_json']) && is_string($post['match_options_json'])) {
        $decoded = json_decode($post['match_options_json'], true);
        if (is_array($decoded)) {
            return profile_normalize_match_prefs($decoded);
        }
    }
    if (isset($post['match_mode']) && is_array($post['match_mode'])) {
        return profile_normalize_match_prefs($post['match_mode']);
    }
    return null;
}

function profile_load_match_option_prefs(int $userId): array
{
    $prefs = profile_default_match_prefs();
    if (!profile_table_exists('user_match_option_prefs')) {
        return $prefs;
    }
    $stmt = db()->prepare(
        'SELECT field_key, value_slug, mode FROM user_match_option_prefs WHERE user_id = ?'
    );
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $row) {
        $field = $row['field_key'];
        $slug = $row['value_slug'];
        if (isset($prefs[$field][$slug])) {
            $prefs[$field][$slug] = profile_sanitize_match_mode($row['mode']);
        }
    }
    return $prefs;
}

/**
 * @param int[] $userIds
 * @return array<int, array<string, array<string, string>>>
 */
function profile_load_match_option_prefs_bulk(array $userIds): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
    $out = [];
    foreach ($userIds as $userId) {
        $out[$userId] = profile_default_match_prefs();
    }
    if ($userIds === [] || !profile_table_exists('user_match_option_prefs')) {
        return $out;
    }
    $placeholders = implode(',', array_fill(0, count($userIds), '?'));
    $stmt = db()->prepare(
        "SELECT user_id, field_key, value_slug, mode
         FROM user_match_option_prefs WHERE user_id IN ($placeholders)"
    );
    $stmt->execute($userIds);
    foreach ($stmt->fetchAll() as $row) {
        $userId = (int) $row['user_id'];
        $field = $row['field_key'];
        $slug = $row['value_slug'];
        if (!isset($out[$userId][$field][$slug])) {
            continue;
        }
        $out[$userId][$field][$slug] = profile_sanitize_match_mode($row['mode']);
    }
    return $out;
}

function profile_save_self_values(int $userId, array $self): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM user_profile_values WHERE user_id = ?')->execute([$userId]);
    $ins = $pdo->prepare(
        'INSERT INTO user_profile_values (user_id, field_key, value_slug) VALUES (?, ?, ?)'
    );
    foreach (profile_self_fields() as $field) {
        foreach ($self[$field] ?? [] as $slug) {
            $ins->execute([$userId, $field, $slug]);
        }
    }
}

function profile_save_match_option_prefs(int $userId, array $prefs): bool
{
    if (!profile_table_exists('user_match_option_prefs')) {
        return false;
    }
    $pdo = db();
    $pdo->prepare('DELETE FROM user_match_option_prefs WHERE user_id = ?')->execute([$userId]);
    $ins = $pdo->prepare(
        'INSERT INTO user_match_option_prefs (user_id, field_key, value_slug, mode) VALUES (?, ?, ?, ?)'
    );
    foreach ($prefs as $field => $slugs) {
        if (!is_array($slugs)) {
            continue;
        }
        foreach ($slugs as $slug => $mode) {
            $mode = profile_sanitize_match_mode((string) $mode);
            if ($mode === 'ignore') {
                continue;
            }
            if (!profile_self_option_valid($field, (string) $slug)) {
                continue;
            }
            $ins->execute([$userId, $field, $slug, $mode]);
        }
    }
    return true;
}

function profile_parse_post_self_values(array $post): array
{
    $rawSelf = $post['self'] ?? [];
    $out = [];
    foreach (profile_self_fields() as $field) {
        $raw = $rawSelf[$field] ?? [];
        if (!is_array($raw)) {
            $raw = [];
        }
        $out[$field] = profile_sanitize_self_values($field, $raw);
    }
    return $out;
}

function profile_parse_post_match_options(array $post): array
{
    return profile_parse_post_match_options_if_present($post) ?? profile_default_match_prefs();
}

function profile_parse_post_age_distance(array $post, array $user): array
{
    $ageMin = max(18, (int) ($post['pref_age_min'] ?? $user['pref_age_min'] ?? 18));
    $ageMax = min(99, (int) ($post['pref_age_max'] ?? $user['pref_age_max'] ?? 99));
    if ($ageMin > $ageMax) {
        [$ageMin, $ageMax] = [$ageMax, $ageMin];
    }
    $distKm = distance_clamp_km((int) ($post['pref_distance_km'] ?? $user['pref_distance_km'] ?? 50));
    return [
        'pref_age_min' => $ageMin,
        'pref_age_max' => $ageMax,
        'pref_distance_km' => $distKm,
    ];
}

function profile_validate_core(array $user, array $self, string $suburb): array
{
    $errors = [];
    if ((int) $user['age'] < 18) {
        $errors[] = 'Age must be 18 or older.';
    }
    if ($suburb === '' || !wa_suburb_valid($suburb)) {
        $errors[] = 'Please select a valid WA town or suburb.';
    }
    if (count($self['interests'] ?? []) < 1) {
        $errors[] = 'Pick at least 1 interest.';
    }
    return $errors;
}

function profile_determine_tier(array $self): int
{
    foreach (profile_advanced_fields() as $field) {
        if (($self[$field] ?? []) !== []) {
            return 2;
        }
    }
    return 1;
}

function profile_save_full(int $userId, array $user, array $post, bool $coreOnly = false): array
{
    if (array_key_exists('username', $post)) {
        $displaySave = user_save_display_name($userId, (string) $post['username']);
        if (!$displaySave['ok']) {
            return ['ok' => false, 'errors' => $displaySave['errors'] ?? ['Invalid display name.']];
        }
        $user['username'] = trim((string) $post['username']);
    }

    $age = max(18, min(120, (int) ($post['age'] ?? $user['age'])));
    $suburb = trim((string) ($post['suburb'] ?? $user['suburb']));
    $gender = $post['gender'] ?? $user['gender'];
    $lookingFor = $post['looking_for'] ?? $user['looking_for'];
    if (!in_array($gender, ['male', 'female'], true)) {
        $gender = $user['gender'];
    }
    if (!in_array($lookingFor, ['male', 'female', 'any'], true)) {
        $lookingFor = $user['looking_for'];
    }

    $self = profile_parse_post_self_values($post);
    if ($coreOnly) {
        foreach (profile_advanced_fields() as $field) {
            $self[$field] = [];
        }
    }
    $matchPrefs = profile_parse_post_match_options($post);
    $ageDist = profile_parse_post_age_distance($post, $user);

    $errors = profile_validate_core(array_merge($user, ['age' => $age]), $self, $suburb);
    if (!user_display_name_is_set($user)) {
        $errors[] = 'Display name is required.';
    }
    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors];
    }

    $messengerValidation = user_messenger_validate_from_post($post);
    if (!$messengerValidation['ok']) {
        return ['ok' => false, 'errors' => $messengerValidation['errors']];
    }

    $datingValidation = dating_sites_validate_from_post($post);
    if (!$datingValidation['ok']) {
        return ['ok' => false, 'errors' => $datingValidation['errors']];
    }

    $coords = wa_suburb_coords($suburb);
    $lat = $coords[0] ?? null;
    $lng = $coords[1] ?? null;
    $tier = profile_determine_tier($self);

    db()->prepare(
        'UPDATE users SET age=?, suburb=?, lat=?, lng=?, gender=?, looking_for=?,
         profile_tier=?, pref_age_min=?, pref_age_max=?, pref_distance_km=?
         WHERE id=?'
    )->execute([
        $age, $suburb, $lat, $lng, $gender, $lookingFor,
        $tier, $ageDist['pref_age_min'], $ageDist['pref_age_max'], $ageDist['pref_distance_km'],
        $userId,
    ]);

    profile_save_self_values($userId, $self);
    $matchPrefsSaved = profile_save_match_option_prefs($userId, $matchPrefs);

    $messengerResult = user_messenger_save_from_post($userId, $post);
    if (!$messengerResult['ok']) {
        return ['ok' => false, 'errors' => $messengerResult['errors']];
    }

    $datingResult = dating_sites_save_from_post($userId, $post);
    if (!$datingResult['ok']) {
        return ['ok' => false, 'errors' => $datingResult['errors']];
    }

    return [
        'ok' => true,
        'tier' => $tier,
        'match_prefs_saved' => $matchPrefsSaved,
        'messenger_saved' => (bool) ($messengerResult['saved'] ?? false),
        'messenger_skipped' => (bool) ($messengerResult['skipped'] ?? false),
    ];
}

function profile_attach_extras(array $user): array
{
    $userId = (int) $user['id'];
    $self = profile_load_self_values_with_enum_fallback($userId, $user);
    foreach ($self as $field => $values) {
        $user[$field] = $values;
    }
    $user['match_options'] = profile_load_match_option_prefs($userId);
    $user['messenger'] = user_messenger_load($userId);
    return $user;
}

function profile_summary_line(array $user): string
{
    $parts = [];
    if (profile_user_has_self_slug($user, 'smoking', 'none')) {
        $parts[] = 'Non-smoker';
    }
    foreach (profile_self_values($user, 'activity_level') as $slug) {
        if ($slug !== profile_prefer_not_say()) {
            $parts[] = profile_option_label('activity_level', $slug);
            break;
        }
    }
    foreach (array_slice(profile_self_values($user, 'interests'), 0, 2) as $slug) {
        $parts[] = profile_option_label('interests', $slug);
    }
    return implode(' · ', $parts);
}

/** @deprecated Use profile_load_self_values */
function profile_load_chip_values(int $userId): array
{
    return profile_load_self_values($userId);
}
