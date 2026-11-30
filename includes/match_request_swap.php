<?php
declare(strict_types=1);

function match_request_swap_table_exists(): bool
{
    return db_table_columns('match_request_swap_entries') !== [];
}

function match_request_swap_request_owned(int $requestId, int $requesterId): ?array
{
    if ($requestId < 1) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT id, requester_id, target_id, status FROM match_requests WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$requestId]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['requester_id'] !== $requesterId) {
        return null;
    }
    return $row;
}

/** @return list<array> */
function match_request_swap_entries(int $requestId): array
{
    if (!match_request_swap_table_exists() || $requestId < 1) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT * FROM match_request_swap_entries WHERE match_request_id = ? ORDER BY platform ASC'
    );
    $stmt->execute([$requestId]);
    return $stmt->fetchAll();
}

function match_request_swap_has_entries(int $requestId): bool
{
    return match_request_swap_entries($requestId) !== [];
}

/** @return array{whatsapp:array{username:string,link:string},signal:array{username:string,link:string}} */
function match_request_swap_form_values(int $requestId, int $requesterId): array
{
    $empty = user_messenger_empty_profile();
    if (!match_request_swap_has_entries($requestId)) {
        return user_messenger_load($requesterId);
    }
    $out = $empty;
    foreach (match_request_swap_entries($requestId) as $entry) {
        $platform = (string) $entry['platform'];
        if (!isset($out[$platform])) {
            continue;
        }
        $decoded = messenger_swap_decode_entry($entry);
        $out[$platform]['username'] = (string) ($decoded['username'] ?? '');
        $out[$platform]['link'] = (string) ($decoded['link'] ?? '');
    }
    return $out;
}

/**
 * @param list<array{platform:string,username:string,link:?string}> $platformRows
 */
function match_request_swap_replace_entries(int $requestId, int $requesterId, array $platformRows): void
{
    if ($platformRows === []) {
        throw new InvalidArgumentException('No messenger usernames to store.');
    }
    $req = match_request_swap_request_owned($requestId, $requesterId);
    if (!$req || ($req['status'] ?? '') !== 'pending') {
        throw new InvalidArgumentException('Request not found or not pending.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM match_request_swap_entries WHERE match_request_id = ?')
            ->execute([$requestId]);
        foreach ($platformRows as $row) {
            $platform = (string) $row['platform'];
            $payload = handoff_payload_encode(
                (string) $row['username'],
                isset($row['link']) && is_string($row['link']) && $row['link'] !== '' ? $row['link'] : null
            );
            $enc = encrypt_handoff($payload, handoff_aad_request($requestId));
            $pdo->prepare(
                'INSERT INTO match_request_swap_entries (match_request_id, platform, value_encrypted, value_iv, value_tag)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$requestId, $platform, $enc['encrypted'], $enc['iv'], $enc['tag']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** @return list<array{platform:string,username:string,link:?string}> */
function match_request_swap_rows_from_profile(int $userId): array
{
    $profile = user_messenger_load($userId);
    $rows = [];
    $waUser = trim((string) ($profile['whatsapp']['username'] ?? ''));
    if ($waUser !== '') {
        $waLink = trim((string) ($profile['whatsapp']['link'] ?? ''));
        $rows[] = [
            'platform' => 'whatsapp',
            'username' => strtolower($waUser),
            'link' => $waLink !== '' ? $waLink : null,
        ];
    }
    $sigUser = trim((string) ($profile['signal']['username'] ?? ''));
    if ($sigUser !== '') {
        $sigLink = trim((string) ($profile['signal']['link'] ?? ''));
        $rows[] = [
            'platform' => 'signal',
            'username' => $sigUser,
            'link' => $sigLink !== '' ? $sigLink : null,
        ];
    }
    return $rows;
}

function match_request_swap_autostage_from_profile(int $requestId, int $requesterId): bool
{
    if (!match_request_swap_table_exists()) {
        return false;
    }
    $rows = match_request_swap_rows_from_profile($requesterId);
    if ($rows === []) {
        return false;
    }
    try {
        match_request_swap_replace_entries($requestId, $requesterId, $rows);
    } catch (Throwable $e) {
        return false;
    }
    return true;
}

function match_request_swap_apply_to_swap(int $requestId, int $requesterId, int $swapId): bool
{
    if (!match_request_swap_has_entries($requestId)) {
        return false;
    }
    $rows = [];
    foreach (match_request_swap_entries($requestId) as $entry) {
        $decoded = messenger_swap_decode_entry($entry);
        $username = trim((string) ($decoded['username'] ?? ''));
        if ($username === '') {
            continue;
        }
        $link = $decoded['link'] ?? null;
        $rows[] = [
            'platform' => (string) $entry['platform'],
            'username' => (string) $entry['platform'] === 'whatsapp' ? strtolower($username) : $username,
            'link' => is_string($link) && $link !== '' ? $link : null,
        ];
    }
    if ($rows === []) {
        return false;
    }
    messenger_swap_replace_user_entries($swapId, $requesterId, $rows);
    db()->prepare('DELETE FROM match_request_swap_entries WHERE match_request_id = ?')->execute([$requestId]);
    return true;
}

function match_request_swap_delete(int $requestId): void
{
    if (!match_request_swap_table_exists() || $requestId < 1) {
        return;
    }
    db()->prepare('DELETE FROM match_request_swap_entries WHERE match_request_id = ?')->execute([$requestId]);
}

/** Removes this user's declined and accepted sent rows. Pending requests and matches stay. */
function match_request_clear_finished(int $requesterId): int
{
    if ($requesterId < 1) {
        return 0;
    }
    $stmt = db()->prepare(
        "DELETE FROM match_requests WHERE requester_id = ? AND status IN ('accepted', 'declined')"
    );
    $stmt->execute([$requesterId]);

    return $stmt->rowCount();
}

function match_request_remove_pending(int $requesterId, int $targetId): bool
{
    if ($requesterId < 1 || $targetId < 1) {
        return false;
    }
    $stmt = db()->prepare(
        'SELECT id FROM match_requests WHERE requester_id = ? AND target_id = ? AND status = ? LIMIT 1'
    );
    $stmt->execute([$requesterId, $targetId, 'pending']);
    $requestId = (int) ($stmt->fetchColumn() ?: 0);
    if ($requestId < 1) {
        return false;
    }
    match_request_swap_delete($requestId);
    $del = db()->prepare('DELETE FROM match_requests WHERE id = ? AND requester_id = ? AND status = ?');
    $del->execute([$requestId, $requesterId, 'pending']);
    return $del->rowCount() > 0;
}

function match_request_swap_handle_save(int $userId): never
{
    $requestId = (int) ($_POST['request_id'] ?? 0);
    if ($requestId < 1 || !match_request_swap_table_exists()) {
        flash_set('error', 'Request not found.');
        redirect('matches.php?tab=sent');
    }
    $error = null;
    $rows = messenger_swap_rows_from_post($error);
    $returnUrl = 'matches.php?tab=sent&request=' . $requestId . '#sent-swap-panel';
    if ($error !== null) {
        flash_set('error', $error);
        redirect($returnUrl);
    }
    if (!rate_limit_check('swap_submit', 'req_swap_' . $requestId . '_user_' . $userId, SWAP_SUBMIT_LIMIT, SWAP_SUBMIT_WINDOW)) {
        flash_set('error', 'Too many submission attempts.');
        redirect($returnUrl);
    }
    try {
        match_request_swap_replace_entries($requestId, $userId, $rows);
        rate_limit_hit('swap_submit', 'req_swap_' . $requestId . '_user_' . $userId, SWAP_SUBMIT_WINDOW);
        flash_set('success', 'Saved. Your username(s) will be shared when they accept.');
    } catch (Throwable $e) {
        flash_set('error', 'Could not save. Check the request is still pending.');
    }
    redirect($returnUrl);
}
