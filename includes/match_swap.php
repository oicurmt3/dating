<?php
declare(strict_types=1);

function match_swap_redirect(int $matchId): never
{
    redirect('matches.php?tab=matches&match_id=' . $matchId . '#match-' . $matchId);
}

function match_swap_clear_stale(?array $swap): ?array
{
    if ($swap && in_array($swap['status'], ['declined', 'cancelled', 'expired'], true)) {
        db()->prepare('DELETE FROM messenger_swaps WHERE id = ?')->execute([(int) $swap['id']]);
        return null;
    }
    return $swap;
}

/** Match = agreed share: create or upgrade the row so either member can share immediately. */
function match_swap_ensure_ready(int $userId, int $matchId): void
{
    if ($matchId < 1 || !user_in_match($userId, $matchId) || !messenger_swap_table_exists()) {
        return;
    }

    $swap = match_swap_clear_stale(messenger_swap_for_match($matchId));
    if (!$swap) {
        db()->prepare(
            'INSERT INTO messenger_swaps (match_id, requested_by, status, accepted_at) VALUES (?, ?, ?, NOW())'
        )->execute([$matchId, $userId, 'pending']);
        return;
    }
    if ($swap['status'] === 'pending' && $swap['accepted_at'] === null) {
        db()->prepare(
            'UPDATE messenger_swaps SET accepted_at = NOW() WHERE id = ? AND status = ? AND accepted_at IS NULL'
        )->execute([(int) $swap['id'], 'pending']);
    }
}

/** @deprecated Use match_swap_ensure_ready */
function match_swap_auto_request(int $userId, int $matchId): void
{
    match_swap_ensure_ready($userId, $matchId);
}

/** Lower = sort earlier (needs your action). */
function match_swap_action_priority(int $userId, ?array $swap): int
{
    if (!$swap || !messenger_swap_table_exists()) {
        return 40;
    }
    $swapId = (int) $swap['id'];
    if ($swap['accepted_at'] === null && $swap['status'] === 'pending') {
        return 5;
    }
    $userSubmitted = messenger_swap_user_has_submitted($swapId, $userId);
    $partnerSubmitted = messenger_swap_partner_has_submitted($swapId, $userId);
    $visible = messenger_swap_is_visible($swap);

    // A username waiting to be revealed is the most useful next step for this member.
    if ($partnerSubmitted && $visible && !totp_swap_reveal_granted($swapId)) {
        return 0;
    }
    // Once their username is available, sharing yours back is optional — not an action to chase.
    if ($partnerSubmitted && $visible) {
        return 30;
    }
    if ($swap['accepted_at'] !== null && !$userSubmitted) {
        return 1;
    }
    if ($userSubmitted && !$partnerSubmitted) {
        return 2;
    }
    return 30;
}

function match_swap_handle_post(int $userId, int $matchId, string $action): never
{
    if ($matchId < 1 || !user_in_match($userId, $matchId)) {
        flash_set('error', 'Match not found.');
        redirect('matches.php?tab=matches');
    }

    if (!messenger_swap_table_exists()) {
        flash_set('error', 'Username sharing is not available yet. Run migration_messenger_swap.sql.');
        match_swap_redirect($matchId);
    }

    $swap = messenger_swap_for_match($matchId);

    if ($action === 'request') {
        match_swap_ensure_ready($userId, $matchId);
        flash_set('success', 'Share your messenger username when ready.');
        match_swap_redirect($matchId);
    }

    if ($action === 'accept' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] !== $userId && $swap['accepted_at'] === null) {
        db()->prepare(
            'UPDATE messenger_swaps SET accepted_at = NOW() WHERE id = ? AND status = ?'
        )->execute([(int) $swap['id'], 'pending']);
        flash_set('success', 'Accepted. Share your messenger username when ready.');
        match_swap_redirect($matchId);
    }

    if ($action === 'decline' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] !== $userId) {
        db()->prepare(
            "UPDATE messenger_swaps SET status = 'declined' WHERE id = ?"
        )->execute([(int) $swap['id']]);
        flash_set('success', 'Request declined.');
        match_swap_redirect($matchId);
    }

    if ($action === 'cancel' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] === $userId) {
        db()->prepare(
            "UPDATE messenger_swaps SET status = 'cancelled' WHERE id = ?"
        )->execute([(int) $swap['id']]);
        flash_set('success', 'Request cancelled.');
        match_swap_redirect($matchId);
    }

    if ($action === 'submit' && $swap && in_array($swap['status'], ['pending', 'active'], true) && $swap['accepted_at'] !== null) {
        $swapId = (int) $swap['id'];
        $error = null;
        $rows = messenger_swap_rows_from_post($error);
        if ($error !== null) {
            flash_set('error', $error);
            match_swap_redirect($matchId);
        }
        if (!rate_limit_check('swap_submit', 'swap_' . $swapId . '_user_' . $userId, SWAP_SUBMIT_LIMIT, SWAP_SUBMIT_WINDOW)) {
            flash_set('error', 'Too many submission attempts.');
        } else {
            try {
                messenger_swap_clear_if_closed($swapId);
                $wasUpdate = messenger_swap_user_has_submitted($swapId, $userId);
                messenger_swap_replace_user_entries($swapId, $userId, $rows);
                rate_limit_hit('swap_submit', 'swap_' . $swapId . '_user_' . $userId, SWAP_SUBMIT_WINDOW);
                if ($wasUpdate) {
                    flash_set('success', 'Username(s) updated. Previous value(s) remain visible to your match in their history log.');
                } else {
                    flash_set('success', count($rows) > 1 ? 'Usernames shared with your match.' : 'Username shared with your match.');
                }
            } catch (Throwable $e) {
                flash_set('error', 'Submission failed. Please try again.');
            }
        }
        match_swap_redirect($matchId);
    }

    flash_set('error', 'That action is not available right now.');
    match_swap_redirect($matchId);
}
