<?php
declare(strict_types=1);

function match_swap_redirect(int $matchId): never
{
    redirect('matches.php?tab=matches#match-' . $matchId);
}

function match_swap_auto_request(int $userId, int $matchId): void
{
    if ($matchId < 1 || !user_in_match($userId, $matchId) || !messenger_swap_table_exists()) {
        return;
    }

    $swap = messenger_swap_for_match($matchId);
    if ($swap && in_array($swap['status'], ['declined', 'cancelled', 'expired'], true)) {
        db()->prepare('DELETE FROM messenger_swaps WHERE id = ?')->execute([(int) $swap['id']]);
        $swap = null;
    }
    if (!$swap) {
        db()->prepare(
            'INSERT INTO messenger_swaps (match_id, requested_by, status) VALUES (?, ?, ?)'
        )->execute([$matchId, $userId, 'pending']);
        flash_set('success', 'Swap request sent.');
    }
}

function match_swap_handle_post(int $userId, int $matchId, string $action): never
{
    if ($matchId < 1 || !user_in_match($userId, $matchId)) {
        flash_set('error', 'Match not found.');
        redirect('matches.php?tab=matches');
    }

    if (!messenger_swap_table_exists()) {
        flash_set('error', 'Username swap is not available yet. Run migration_messenger_swap.sql.');
        match_swap_redirect($matchId);
    }

    $swap = messenger_swap_for_match($matchId);

    if ($action === 'request') {
        if ($swap && in_array($swap['status'], ['declined', 'cancelled', 'expired'], true)) {
            db()->prepare('DELETE FROM messenger_swaps WHERE id = ?')->execute([(int) $swap['id']]);
            $swap = null;
        }
        if ($swap) {
            flash_set('error', 'A swap request already exists for this match.');
        } else {
            db()->prepare(
                'INSERT INTO messenger_swaps (match_id, requested_by, status) VALUES (?, ?, ?)'
            )->execute([$matchId, $userId, 'pending']);
            flash_set('success', 'Swap request sent.');
        }
        match_swap_redirect($matchId);
    }

    if ($action === 'accept' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] !== $userId && $swap['accepted_at'] === null) {
        db()->prepare(
            'UPDATE messenger_swaps SET accepted_at = NOW() WHERE id = ? AND status = ?'
        )->execute([(int) $swap['id'], 'pending']);
        flash_set('success', 'Swap accepted. Submit your messenger username when ready.');
        match_swap_redirect($matchId);
    }

    if ($action === 'decline' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] !== $userId) {
        db()->prepare(
            "UPDATE messenger_swaps SET status = 'declined' WHERE id = ?"
        )->execute([(int) $swap['id']]);
        flash_set('success', 'Swap request declined.');
        match_swap_redirect($matchId);
    }

    if ($action === 'cancel' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] === $userId) {
        db()->prepare(
            "UPDATE messenger_swaps SET status = 'cancelled' WHERE id = ?"
        )->execute([(int) $swap['id']]);
        flash_set('success', 'Swap request cancelled.');
        match_swap_redirect($matchId);
    }

    if ($action === 'submit' && $swap && in_array($swap['status'], ['pending', 'active'], true) && $swap['accepted_at'] !== null) {
        $platform = (string) ($_POST['platform'] ?? '');
        $messengerUsername = trim((string) ($_POST['messenger_username'] ?? ''));
        $shareLink = trim((string) ($_POST['share_link'] ?? ''));

        $swapId = (int) $swap['id'];
        if (!in_array($platform, ['whatsapp', 'signal'], true)) {
            flash_set('error', 'Please choose WhatsApp or Signal.');
        } elseif ($messengerUsername === '') {
            flash_set('error', 'Please enter your messenger username.');
        } elseif (($validationError = user_messenger_validate_platform($platform, $messengerUsername, $shareLink)) !== null) {
            flash_set('error', $validationError);
        } elseif (!rate_limit_check('swap_submit', 'swap_' . $swapId . '_user_' . $userId, SWAP_SUBMIT_LIMIT, SWAP_SUBMIT_WINDOW)) {
            flash_set('error', 'Too many submission attempts.');
        } else {
            try {
                messenger_swap_store_entry($swapId, $userId, $platform, $messengerUsername, $shareLink !== '' ? $shareLink : null);
                rate_limit_hit('swap_submit', 'swap_' . $swapId . '_user_' . $userId, SWAP_SUBMIT_WINDOW);
                flash_set('success', 'Username submitted.');
            } catch (Exception $e) {
                flash_set('error', 'Submission failed. Please try again.');
            }
        }
        match_swap_redirect($matchId);
    }

    flash_set('error', 'That swap action is not available right now.');
    match_swap_redirect($matchId);
}
