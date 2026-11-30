<?php
declare(strict_types=1);

/**
 * Dating-site profile links.
 *
 * Admins manage the allowed sites (table dating_sites). Members tick a site and add their
 * profile link (https on an allowed host). Links are encrypted per member and site
 * (handoff_aad_dating) and shown as site-name pills on the member's profile.
 */

const DATING_SITE_SLUG_PATTERN = '/^[a-z0-9_]{2,32}$/';
const DATING_SITE_MAX_HOSTS = 8;
const DATING_URL_MAX_LEN = 300;
const DATING_URL_MAX_PATH_LEN = 200;
const DATING_URL_MAX_QUERY_LEN = 200;

function dating_sites_table_ready(): bool
{
    return db_table_columns('dating_sites') !== [] && db_table_columns('user_dating_profiles') !== [];
}

/**
 * @return list<array<string, mixed>>
 */
function dating_sites_all(bool $enabledOnly = false): array
{
    if (!dating_sites_table_ready()) {
        return [];
    }
    $sql = 'SELECT slug, label, hosts, enabled, sort_order FROM dating_sites';
    if ($enabledOnly) {
        $sql .= ' WHERE enabled = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, label ASC';
    return db()->query($sql)->fetchAll() ?: [];
}

/** @return array<string, mixed>|null */
function dating_site_find(string $slug): ?array
{
    if (!dating_sites_table_ready() || !preg_match(DATING_SITE_SLUG_PATTERN, $slug)) {
        return null;
    }
    $stmt = db()->prepare('SELECT slug, label, hosts, enabled, sort_order FROM dating_sites WHERE slug = ? LIMIT 1');
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * @return list<string> lowercase hostnames, one per line in storage
 */
function dating_site_host_list(string $hostsText): array
{
    $out = [];
    foreach (preg_split('/\R/', strtolower($hostsText)) ?: [] as $line) {
        $host = trim($line);
        if ($host !== '') {
            $out[] = $host;
        }
    }
    return array_values(array_unique($out));
}

/** Plain ASCII hostname with at least one dot and a letter TLD. No IPs, ports or punycode. */
function dating_site_host_valid(string $host): bool
{
    if (strlen($host) > 253) {
        return false;
    }
    return (bool) preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host);
}

/**
 * Returns a rebuilt https URL (scheme, host, path and query) or null if it is not on an allowed host.
 * Fragments are dropped. The query is kept because many profile URLs need it (e.g. profile_id=...).
 *
 * @param list<string> $allowedHosts
 */
function dating_site_normalise_url(string $raw, array $allowedHosts): ?string
{
    $raw = trim($raw);
    if ($raw === '' || strlen($raw) > DATING_URL_MAX_LEN) {
        return null;
    }
    if (preg_match('/[\x00-\x20\x7F]/', $raw)) {
        return null;
    }
    if (!preg_match('#^https://#i', $raw)) {
        return null;
    }
    $parts = parse_url($raw);
    if ($parts === false || !isset($parts['host'])) {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
        return null;
    }
    $host = strtolower((string) $parts['host']);
    if (!in_array($host, $allowedHosts, true)) {
        return null;
    }
    $path = (string) ($parts['path'] ?? '');
    if (strlen($path) > DATING_URL_MAX_PATH_LEN || preg_match('/[<>"\'`\\\\]/', $path)) {
        return null;
    }
    $query = (string) ($parts['query'] ?? '');
    if ($query !== '' && (strlen($query) > DATING_URL_MAX_QUERY_LEN || preg_match('/[<>"\'`\\\\]/', $query))) {
        return null;
    }
    return 'https://' . $host . $path . ($query !== '' ? '?' . $query : '');
}

/**
 * Validates the Profile form. Only sites that are currently enabled are read or changed;
 * stored entries for disabled sites are left alone.
 *
 * @return array{ok: bool, errors: list<string>, rows: array<string, string>, remove: list<string>, submitted: bool}
 */
function dating_sites_validate_from_post(array $post): array
{
    $result = ['ok' => true, 'errors' => [], 'rows' => [], 'remove' => [], 'submitted' => false];
    if (!isset($post['dating_form'])) {
        return $result;
    }
    $result['submitted'] = true;

    $input = is_array($post['dating'] ?? null) ? $post['dating'] : [];
    foreach (dating_sites_all(true) as $site) {
        $slug = (string) $site['slug'];
        $label = (string) $site['label'];
        $entry = is_array($input[$slug] ?? null) ? $input[$slug] : [];
        if (empty($entry['on'])) {
            $result['remove'][] = $slug;
            continue;
        }

        $allowedHosts = dating_site_host_list((string) $site['hosts']);
        $rawUrl = trim((string) ($entry['url'] ?? ''));
        if ($rawUrl === '') {
            $result['errors'][] = $label . ': add your profile link, or untick ' . $label . '.';
            continue;
        }
        $url = dating_site_normalise_url($rawUrl, $allowedHosts);
        if ($url === null) {
            $result['errors'][] = $label . ': paste the full https:// profile link. It must be on ' . implode(' or ', $allowedHosts) . '.';
            continue;
        }
        $result['rows'][$slug] = $url;
    }

    $result['ok'] = $result['errors'] === [];
    return $result;
}

/**
 * @return array{ok: bool, errors: list<string>, saved: bool}
 */
function dating_sites_save_from_post(int $userId, array $post): array
{
    if ($userId < 1 || !isset($post['dating_form'])) {
        return ['ok' => true, 'errors' => [], 'saved' => false];
    }
    if (!dating_sites_table_ready()) {
        return ['ok' => false, 'errors' => ['Dating profiles could not be saved. Run migration_dating_sites.sql first.'], 'saved' => false];
    }

    $validation = dating_sites_validate_from_post($post);
    if (!$validation['ok']) {
        return ['ok' => false, 'errors' => $validation['errors'], 'saved' => false];
    }

    $pdo = db();
    foreach ($validation['remove'] as $slug) {
        $pdo->prepare('DELETE FROM user_dating_profiles WHERE user_id = ? AND site_slug = ?')
            ->execute([$userId, $slug]);
    }
    foreach ($validation['rows'] as $slug => $url) {
        $payload = handoff_payload_encode('', $url);
        $enc = encrypt_handoff($payload, handoff_aad_dating($userId, $slug));
        $pdo->prepare(
            'INSERT INTO user_dating_profiles (user_id, site_slug, value_encrypted, value_iv, value_tag)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE value_encrypted = VALUES(value_encrypted),
             value_iv = VALUES(value_iv), value_tag = VALUES(value_tag), updated_at = NOW()'
        )->execute([$userId, $slug, $enc['encrypted'], $enc['iv'], $enc['tag']]);
    }

    return ['ok' => true, 'errors' => [], 'saved' => true];
}

/**
 * Decrypts every stored profile link for a member, including sites that are now disabled.
 * Entries without a link (e.g. old username-only rows) are skipped.
 *
 * @return array<string, string> site slug => stored URL
 */
function dating_sites_load_for_user(int $userId): array
{
    if ($userId < 1 || !dating_sites_table_ready()) {
        return [];
    }
    $stmt = db()->prepare('SELECT site_slug, value_encrypted, value_iv, value_tag FROM user_dating_profiles WHERE user_id = ?');
    $stmt->execute([$userId]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $slug = (string) $row['site_slug'];
        $plain = decrypt_handoff($row['value_encrypted'], $row['value_iv'], $row['value_tag'], handoff_aad_dating($userId, $slug));
        if ($plain === null) {
            continue;
        }
        $decoded = handoff_payload_decode($plain);
        $url = (string) ($decoded['link'] ?? '');
        if ($url !== '') {
            $out[$slug] = $url;
        }
    }
    return $out;
}

/**
 * Pills to show on a member's profile: enabled sites only, with each URL re-checked against the
 * current allowlist (so a host removed by an admin is hidden).
 *
 * @return list<array{label: string, url: string}>
 */
function dating_sites_links_for_user(int $userId): array
{
    if ($userId < 1 || !dating_sites_table_ready()) {
        return [];
    }
    $stored = dating_sites_load_for_user($userId);
    if ($stored === []) {
        return [];
    }
    $out = [];
    foreach (dating_sites_all(true) as $site) {
        $slug = (string) $site['slug'];
        if (!isset($stored[$slug])) {
            continue;
        }
        $url = dating_site_normalise_url($stored[$slug], dating_site_host_list((string) $site['hosts']));
        if ($url === null) {
            continue;
        }
        $out[] = ['label' => (string) $site['label'], 'url' => $url];
    }
    return $out;
}

function dating_sites_delete_for_user(int $userId): void
{
    if ($userId < 1 || !dating_sites_table_ready()) {
        return;
    }
    db()->prepare('DELETE FROM user_dating_profiles WHERE user_id = ?')->execute([$userId]);
}

/**
 * Admin create/update. Returns errors instead of throwing so the page can show them.
 *
 * @return array{ok: bool, errors: list<string>}
 */
function dating_site_admin_save(string $mode, array $post): array
{
    $errors = [];
    $slug = strtolower(trim((string) ($post['slug'] ?? '')));
    $label = trim((string) ($post['label'] ?? ''));
    $enabled = !empty($post['enabled']) ? 1 : 0;
    $sortOrder = max(0, min(9999, (int) ($post['sort_order'] ?? 0)));

    if ($mode === 'create') {
        if (!preg_match(DATING_SITE_SLUG_PATTERN, $slug)) {
            $errors[] = 'Key must be 2–32 lowercase letters, numbers or underscores.';
        } elseif (dating_site_find($slug) !== null) {
            $errors[] = 'That key is already used.';
        }
    } elseif (dating_site_find($slug) === null) {
        $errors[] = 'Unknown dating site.';
    }

    if ($label === '' || mb_strlen($label) > 80) {
        $errors[] = 'Name is required (max 80 characters).';
    }

    $hosts = [];
    $tokens = preg_split('/[\s,]+/', strtolower((string) ($post['hosts'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach ($tokens as $token) {
        if (str_contains($token, '/') || str_contains($token, ':') || str_contains($token, '@')) {
            $errors[] = '"' . $token . '": enter bare hostnames only, e.g. bumble.com (no https:// or paths).';
            continue;
        }
        if (!dating_site_host_valid($token)) {
            $errors[] = '"' . $token . '" is not a valid hostname.';
            continue;
        }
        if ($token === 'sandgroper.net' || str_ends_with($token, '.sandgroper.net')) {
            $errors[] = 'Sandgroper Date cannot be listed as a dating site.';
            continue;
        }
        $hosts[] = $token;
    }
    $hosts = array_values(array_unique($hosts));
    if ($hosts === []) {
        $errors[] = 'Add at least one hostname.';
    } elseif (count($hosts) > DATING_SITE_MAX_HOSTS) {
        $errors[] = 'Use at most ' . DATING_SITE_MAX_HOSTS . ' hostnames.';
    }

    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors];
    }

    $hostsText = implode("\n", $hosts);
    $pdo = db();
    if ($mode === 'create') {
        $pdo->prepare(
            'INSERT INTO dating_sites (slug, label, hosts, enabled, sort_order) VALUES (?, ?, ?, ?, ?)'
        )->execute([$slug, $label, $hostsText, $enabled, $sortOrder]);
    } else {
        $pdo->prepare(
            'UPDATE dating_sites SET label = ?, hosts = ?, enabled = ?, sort_order = ? WHERE slug = ?'
        )->execute([$label, $hostsText, $enabled, $sortOrder, $slug]);
    }
    return ['ok' => true, 'errors' => []];
}

/**
 * @return array{ok: bool, errors: list<string>}
 */
function dating_site_admin_delete(string $slug): array
{
    if (dating_site_find($slug) === null) {
        return ['ok' => false, 'errors' => ['Unknown dating site.']];
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM user_dating_profiles WHERE site_slug = ?');
    $stmt->execute([$slug]);
    if ((int) $stmt->fetchColumn() > 0) {
        return ['ok' => false, 'errors' => ['Members have profiles on this site. Disable it instead of deleting.']];
    }
    db()->prepare('DELETE FROM dating_sites WHERE slug = ?')->execute([$slug]);
    return ['ok' => true, 'errors' => []];
}
