<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_profile_complete();
$userId = (int) $user['id'];
$matchId = (int) ($_GET['match_id'] ?? 0);

if ($matchId < 1 || !user_in_match($userId, $matchId)) {
    flash_set('error', 'Match not found.');
    redirect('matches.php');
}

if (!messenger_swap_table_exists()) {
    flash_set('error', 'Username swap is not available yet. Run migration_messenger_swap.sql.');
    redirect('matches.php');
}

$partner = get_match_partner($matchId, $userId);
if (!$partner) {
    redirect('matches.php');
}

$swap = messenger_swap_for_match($matchId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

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
        redirect('swap.php?match_id=' . $matchId);
    } elseif ($action === 'accept' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] !== $userId && $swap['accepted_at'] === null) {
        db()->prepare(
            'UPDATE messenger_swaps SET accepted_at = NOW() WHERE id = ? AND status = ?'
        )->execute([(int) $swap['id'], 'pending']);
        flash_set('success', 'Swap accepted. Submit your messenger username when ready.');
        redirect('swap.php?match_id=' . $matchId);
    } elseif ($action === 'decline' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] !== $userId) {
        db()->prepare(
            "UPDATE messenger_swaps SET status = 'declined' WHERE id = ?"
        )->execute([(int) $swap['id']]);
        flash_set('success', 'Swap request declined.');
        redirect('swap.php?match_id=' . $matchId);
    } elseif ($action === 'cancel' && $swap && $swap['status'] === 'pending' && (int) $swap['requested_by'] === $userId) {
        db()->prepare(
            "UPDATE messenger_swaps SET status = 'cancelled' WHERE id = ?"
        )->execute([(int) $swap['id']]);
        flash_set('success', 'Swap request cancelled.');
        redirect('swap.php?match_id=' . $matchId);
    } elseif ($action === 'submit' && $swap && in_array($swap['status'], ['pending', 'active'], true) && $swap['accepted_at'] !== null) {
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
        redirect('swap.php?match_id=' . $matchId);
    }
}

$swap = messenger_swap_for_match($matchId);
$profileMessengers = user_messenger_load($userId);
$swapDefaults = user_messenger_swap_defaults($profileMessengers);
$swapId = $swap ? (int) $swap['id'] : 0;
$userEntry = $swapId > 0 ? messenger_swap_entry_for_user($swapId, $userId) : null;
$partnerEntry = $swapId > 0 ? messenger_swap_partner_entry($swapId, $userId) : null;
$visible = $swap && messenger_swap_is_visible($swap);
$revealGranted = $swapId > 0 && totp_swap_reveal_granted($swapId);
$partnerRevealed = null;
if ($revealGranted && $partnerEntry) {
    $partnerRevealed = messenger_swap_decode_entry($partnerEntry);
    $partnerRevealed['platform'] = (string) $partnerEntry['platform'];
}

ob_start();
?>
<div class="card">
    <h1>Swap usernames with <?= e($partner['username']) ?></h1>
    <p><a href="<?= e(APP_PATH) ?>/matches.php?tab=matches">← Back to matches</a></p>

    <?php if (!$swap || in_array($swap['status'], ['declined', 'cancelled', 'expired'], true)): ?>
    <?php if ($swap && $swap['status'] === 'declined'): ?>
    <p class="muted">Your match declined the swap request.</p>
    <?php elseif ($swap && $swap['status'] === 'cancelled'): ?>
    <p class="muted">The swap request was cancelled.</p>
    <?php elseif ($swap && $swap['status'] === 'expired'): ?>
    <p class="muted">This swap has expired. Data was deleted after the visibility window.</p>
    <?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="request">
        <p class="muted">Request to exchange WhatsApp or Signal usernames. Both of you must agree and submit. Usernames are stored encrypted for <?= (int) messenger_swap_visible_hours() ?> hours, then deleted.</p>
        <button type="submit" class="btn btn-primary">Request username swap</button>
    </form>

    <?php elseif ($swap['status'] === 'pending' && $swap['accepted_at'] === null): ?>
    <?php if ((int) $swap['requested_by'] === $userId): ?>
    <p class="muted">Waiting for <?= e($partner['username']) ?> to accept your swap request.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel">
        <button type="submit" class="btn btn-secondary btn-sm">Cancel request</button>
    </form>
    <?php else: ?>
    <p><?= e($partner['username']) ?> wants to swap messenger usernames.</p>
    <div class="btn-row">
        <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="accept">
            <button type="submit" class="btn btn-primary">Accept</button>
        </form>
        <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="decline">
            <button type="submit" class="btn btn-secondary" data-confirm="Decline this swap request?">Decline</button>
        </form>
    </div>
    <?php endif; ?>

    <?php elseif ($swap['status'] === 'pending' && $swap['accepted_at'] !== null): ?>
    <p class="muted">Swap accepted. Submit your username below. When both of you have submitted, usernames stay visible for <?= (int) messenger_swap_visible_hours() ?> hours.</p>
    <?php if (!$userEntry): ?>
    <?php require __DIR__ . '/includes/swap_submit_form.php'; ?>
    <?php else: ?>
    <div class="alert alert-info">Your username is submitted. Waiting for <?= e($partner['username']) ?>…</div>
    <?php endif; ?>

    <?php elseif ($swap['status'] === 'active' && $visible): ?>
    <p class="muted">Both usernames submitted. Visible until <?= e(format_datetime((string) $swap['visible_until'])) ?>.</p>
    <?php if (!$userEntry): ?>
    <?php require __DIR__ . '/includes/swap_submit_form.php'; ?>
    <?php elseif (!$partnerEntry): ?>
    <div class="alert alert-info">Your username is submitted. Waiting for <?= e($partner['username']) ?>…</div>
    <?php elseif ($revealGranted && $partnerRevealed): ?>
    <div class="reveal-box">
        <h3><?= e($partner['username']) ?>'s username</h3>
        <span class="badge reveal-platform"><?= e(ucfirst($partnerRevealed['platform'])) ?></span>
        <div class="reveal-username-row">
            <div class="reveal-handle"><?= e($partnerRevealed['username']) ?></div>
            <button type="button" class="copy-pill" data-copy-text="<?= e($partnerRevealed['username']) ?>" aria-label="Copy username" title="Copy username">
                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>
            </button>
        </div>
        <?php
        $qrTarget = messenger_qr_target($partnerRevealed['platform'], $partnerRevealed['username'], $partnerRevealed['link'] ?? null);
        $openLink = $partnerRevealed['link'] ?? null;
        ?>
        <?php if ($openLink): ?>
        <div class="reveal-actions">
            <a href="<?= e($openLink) ?>" class="btn btn-primary btn-sm" target="_blank" rel="noopener">Open in app</a>
        </div>
        <?php endif; ?>
        <?php if ($qrTarget !== ''): ?>
        <div class="reveal-qr-wrap">
            <div class="reveal-qr" data-reveal-qr="<?= e($qrTarget) ?>" aria-label="QR code"></div>
        </div>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="alert alert-info">Enter your authenticator code to reveal <?= e($partner['username']) ?>'s username.</div>
    <form method="post" id="swap-reveal-form" class="swap-reveal-form"
          data-reveal-url="<?= e(APP_PATH) ?>/reveal_username.php"
          data-match-id="<?= (int) $matchId ?>"
          data-swap-id="<?= (int) $swapId ?>">
        <?= csrf_field() ?>
        <?php render_totp_code_field(); ?>
        <button type="submit" class="btn btn-primary">Reveal username</button>
    </form>
    <div id="reveal-result" class="reveal-box" style="display:none">
        <h3>Partner username revealed</h3>
        <span class="badge reveal-platform" data-reveal-platform></span>
        <div class="reveal-username-row">
            <div class="reveal-handle" data-reveal-username></div>
            <button type="button" class="copy-pill" data-copy-username aria-label="Copy username" title="Copy username">
                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>
            </button>
        </div>
        <div class="reveal-actions">
            <a href="#" class="btn btn-primary btn-sm" data-open-link style="display:none" target="_blank" rel="noopener"></a>
        </div>
        <div class="reveal-qr-wrap" data-reveal-qr-wrap style="display:none">
            <div class="reveal-qr" data-reveal-qr aria-label="QR code"></div>
        </div>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <p class="muted">This swap is no longer available.</p>
    <?php endif; ?>
</div>
<script src="<?= e(APP_PATH) ?>/assets/qrcode.min.js?v=<?= e(ASSET_VERSION) ?>"></script>
<?php
render_layout('Swap usernames', ob_get_clean(), $user);
