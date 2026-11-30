<?php
declare(strict_types=1);

function identity_table_ready(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    try {
        db()->query('SELECT 1 FROM user_identities LIMIT 1');
        $ok = true;
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

function identity_uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function identity_count_for_user(int $userId): int
{
    if (!identity_table_ready()) {
        return 0;
    }
    $st = db()->prepare('SELECT COUNT(*) FROM user_identities WHERE user_id = ?');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

function user_has_login_identity(int $userId): bool
{
    return identity_count_for_user($userId) > 0;
}

/** @return array<string, mixed>|null */
function identity_find_oauth(string $provider, string $providerUserId): ?array
{
    if (!identity_table_ready()) {
        return null;
    }
    $st = db()->prepare(
        'SELECT * FROM user_identities WHERE provider = ? AND provider_user_id = ? LIMIT 1'
    );
    $st->execute([$provider, $providerUserId]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return array<string, mixed>|null */
function identity_find_passkey_by_credential(string $credentialIdBin): ?array
{
    if (!identity_table_ready()) {
        return null;
    }
    $st = db()->prepare(
        'SELECT * FROM user_identities WHERE provider = \'passkey\' AND credential_id = ? LIMIT 1'
    );
    $st->execute([$credentialIdBin]);
    $row = $st->fetch();
    return $row ?: null;
}

function identity_create_admin_user(string $username, int $age): int
{
    $username = trim($username);
    if (!username_valid($username) || $age < 18) {
        throw new RuntimeException('Invalid admin profile details.');
    }
    $st = db()->prepare('SELECT 1 FROM users WHERE username = ? AND deleted_at IS NULL');
    $st->execute([$username]);
    if ($st->fetch()) {
        throw new RuntimeException('That username is already taken.');
    }
    $fields = ['username', 'age', 'suburb', 'interests', 'gender', 'looking_for', 'is_admin'];
    $values = [$username, $age, '', '', 'male', 'any', 1];
    if (db_column_exists('users', 'password_hash')) {
        array_splice($fields, 1, 0, ['password_hash']);
        array_splice($values, 1, 0, [null]);
    }
    $placeholders = implode(', ', array_fill(0, count($fields), '?'));
    db()->prepare('INSERT INTO users (' . implode(', ', $fields) . ') VALUES (' . $placeholders . ')')
        ->execute($values);
    return (int) db()->lastInsertId();
}

function identity_create_minimal_user(): int
{
    $cols = ['age', 'suburb', 'interests', 'gender', 'looking_for'];
    $fields = [];
    $placeholders = [];
    $values = [];
    if (db_column_exists('users', 'username')) {
        $fields[] = 'username';
        $placeholders[] = '?';
        $values[] = null;
    }
    if (db_column_exists('users', 'password_hash')) {
        $fields[] = 'password_hash';
        $placeholders[] = '?';
        $values[] = null;
    }
    $fields[] = 'age';
    $placeholders[] = '?';
    $values[] = 18;
    $fields[] = 'suburb';
    $placeholders[] = '?';
    $values[] = '';
    $fields[] = 'interests';
    $placeholders[] = '?';
    $values[] = '';
    $fields[] = 'gender';
    $placeholders[] = '?';
    $values[] = 'male';
    $fields[] = 'looking_for';
    $placeholders[] = '?';
    $values[] = 'any';
    $sql = 'INSERT INTO users (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $placeholders) . ')';
    db()->prepare($sql)->execute($values);
    return (int) db()->lastInsertId();
}

function identity_link_oauth(int $userId, string $provider, string $providerUserId): void
{
    if (!identity_table_ready()) {
        throw new RuntimeException('Login methods are not available yet. Run migration_user_identities.sql.');
    }
    $existing = identity_find_oauth($provider, $providerUserId);
    if ($existing !== null && (int) $existing['user_id'] !== $userId) {
        throw new RuntimeException('This account is already linked to another user.');
    }
    if ($existing !== null) {
        return;
    }
    db()->prepare(
        'INSERT INTO user_identities (id, user_id, provider, provider_user_id, created_at)
         VALUES (?, ?, ?, ?, NOW())'
    )->execute([identity_uuid(), $userId, $provider, $providerUserId]);
}

function identity_insert_passkey(
    int $userId,
    string $credentialId,
    string $publicKeyPem,
    int $signCount,
    ?string $transportsJson,
    ?string $metadataJson
): void {
    if (!identity_table_ready()) {
        api_json_error('Passkeys are not set up on this server yet.', 503, 'unavailable');
    }
    if (identity_find_passkey_by_credential($credentialId) !== null) {
        api_json_error('This passkey is already registered.', 409, 'conflict');
    }
    db()->prepare(
        'INSERT INTO user_identities (id, user_id, provider, credential_id, public_key_pem, sign_count, transports_json, metadata_json, created_at)
         VALUES (?, ?, \'passkey\', ?, ?, ?, ?, ?, NOW())'
    )->execute([
        identity_uuid(),
        $userId,
        $credentialId,
        $publicKeyPem,
        $signCount,
        $transportsJson,
        $metadataJson,
    ]);
}

/** Login or signup via OAuth subject id. */
function identity_login_or_register_oauth(string $provider, string $providerUserId): array
{
    $row = identity_find_oauth($provider, $providerUserId);
    if ($row !== null) {
        $loginRow = identity_load_user_for_login((int) $row['user_id']);
        if ($loginRow['is_admin'] !== 1 && !federated_signin_enabled()) {
            throw new RuntimeException(FEDERATED_SIGNIN_OFF_MESSAGE);
        }
        return $loginRow;
    }
    if (!federated_signup_enabled()) {
        throw new RuntimeException(FEDERATED_SIGNUP_OFF_MESSAGE);
    }
    $userId = invite_register_new_member(function () use ($provider, $providerUserId): int {
        $id = identity_create_minimal_user();
        identity_link_oauth($id, $provider, $providerUserId);
        return $id;
    });
    return identity_load_user_for_login($userId);
}

/** @return array{id:int,session_version:int,profile_tier:int,is_admin:int} */
function identity_load_user_for_login(int $userId): array
{
    $st = db()->prepare(
        'SELECT id, session_version, profile_tier, is_admin FROM users WHERE id = ? AND deleted_at IS NULL'
    );
    $st->execute([$userId]);
    $u = $st->fetch();
    if (!$u) {
        throw new RuntimeException('Account not found.');
    }
    return [
        'id' => (int) $u['id'],
        'session_version' => (int) $u['session_version'],
        'profile_tier' => (int) ($u['profile_tier'] ?? 0),
        'is_admin' => (int) ($u['is_admin'] ?? 0),
    ];
}

function identity_complete_session_login(array $loginRow, ?string $loginProvider = null): void
{
    login_user($loginRow['id'], $loginRow['session_version'], $loginProvider);
}

function identity_redirect_after_login(array $loginRow, ?string $loginProvider = null): never
{
    identity_complete_session_login($loginRow, $loginProvider);
    auth_finish_login_redirect($loginRow['id'], $loginRow['profile_tier'], $loginRow['is_admin']);
}

function auth_finish_login_redirect(int $userId, int $profileTier, int $isAdmin): never
{
    if (identity_user_needs_link($userId)) {
        flash_set(
            'info',
            'Add Google, Facebook, or a passkey under Login methods to keep using Sandgroper Date.'
        );
        redirect('profile.php#login-methods');
    }
    $user = current_user();
    login_redirect_for_user($profileTier, $isAdmin, $user);
}

function identity_unlink(string $identityId, int $userId): void
{
    if (identity_count_for_user($userId) < 2) {
        throw new RuntimeException('Keep at least one login method on your account.');
    }
    $st = db()->prepare('DELETE FROM user_identities WHERE id = ? AND user_id = ?');
    $st->execute([$identityId, $userId]);
    if ($st->rowCount() !== 1) {
        throw new RuntimeException('Login method not found.');
    }
}

/** @return list<array<string, mixed>> */
function identity_list_for_user(int $userId): array
{
    if (!identity_table_ready()) {
        return [];
    }
    $st = db()->prepare(
        'SELECT id, provider, provider_user_id, created_at, last_used_at
         FROM user_identities WHERE user_id = ? ORDER BY created_at'
    );
    $st->execute([$userId]);
    return $st->fetchAll() ?: [];
}

function identity_passkey_list(int $userId): array
{
    if (!identity_table_ready()) {
        return [];
    }
    $st = db()->prepare(
        'SELECT id, created_at, last_used_at FROM user_identities
         WHERE user_id = ? AND provider = \'passkey\' ORDER BY created_at'
    );
    $st->execute([$userId]);
    $out = [];
    while ($row = $st->fetch()) {
        $out[] = [
            'id' => (string) $row['id'],
            'created_at' => (string) $row['created_at'],
            'last_used_at' => $row['last_used_at'] !== null ? (string) $row['last_used_at'] : null,
        ];
    }
    return $out;
}

function identity_delete_passkey(int $userId, string $identityRowId): void
{
    if (identity_count_for_user($userId) < 2) {
        api_json_error('Add Google, Facebook, or another passkey before removing this one.', 400);
    }
    $st = db()->prepare(
        'DELETE FROM user_identities WHERE id = ? AND user_id = ? AND provider = \'passkey\''
    );
    $st->execute([$identityRowId, $userId]);
    if ($st->rowCount() !== 1) {
        api_json_error('Passkey not found.', 404);
    }
}

function identity_user_needs_link(int $userId): bool
{
    if (!identity_table_ready()) {
        return false;
    }
    if (user_has_login_identity($userId)) {
        return false;
    }
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$userId]);
    $hash = $st->fetchColumn();
    return is_string($hash) && $hash !== '';
}
