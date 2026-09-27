<?php
declare(strict_types=1);

/** @var int $matchId @var int $userId @var string $partnerName @var array|null $swap */
/** @var array $profileMessengers @var array $swapDefaults */

$swap = $swap ?? null;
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
$fieldPrefix = 'swap-m' . $matchId . '-';
?>
<div class="match-swap-panel">
    <h4 class="match-swap-panel__title">Messenger username swap</h4>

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
        <input type="hidden" name="match_id" value="<?= (int) $matchId ?>">
        <p class="muted">Exchange WhatsApp or Signal usernames. Both of you must agree and submit. Usernames are stored encrypted for <?= (int) messenger_swap_visible_hours() ?> hours, then deleted.</p>
        <button type="submit" class="btn btn-primary btn-sm">Request username swap</button>
    </form>

    <?php elseif ($swap['status'] === 'pending' && $swap['accepted_at'] === null): ?>
    <?php if ((int) $swap['requested_by'] === $userId): ?>
    <p class="muted">Waiting for <?= e($partnerName) ?> to accept your swap request.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="match_id" value="<?= (int) $matchId ?>">
        <button type="submit" class="btn btn-secondary btn-sm">Cancel request</button>
    </form>
    <?php else: ?>
    <p><?= e($partnerName) ?> wants to swap messenger usernames.</p>
    <div class="btn-row">
        <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="accept">
            <input type="hidden" name="match_id" value="<?= (int) $matchId ?>">
            <button type="submit" class="btn btn-primary btn-sm">Accept</button>
        </form>
        <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="decline">
            <input type="hidden" name="match_id" value="<?= (int) $matchId ?>">
            <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Decline this swap request?">Decline</button>
        </form>
    </div>
    <?php endif; ?>

    <?php elseif ($swap['status'] === 'pending' && $swap['accepted_at'] !== null): ?>
    <p class="muted">Swap accepted. Submit your username below. When both of you have submitted, usernames stay visible for <?= (int) messenger_swap_visible_hours() ?> hours.</p>
    <?php if (!$userEntry): ?>
    <?php require __DIR__ . '/swap_submit_form.php'; ?>
    <?php else: ?>
    <div class="alert alert-info">Your username is submitted. Waiting for <?= e($partnerName) ?>…</div>
    <?php endif; ?>

    <?php elseif ($swap['status'] === 'active' && $visible): ?>
    <p class="muted">Both usernames submitted. Visible until <?= e(format_datetime((string) $swap['visible_until'])) ?>.</p>
    <?php if (!$userEntry): ?>
    <?php require __DIR__ . '/swap_submit_form.php'; ?>
    <?php elseif (!$partnerEntry): ?>
    <div class="alert alert-info">Your username is submitted. Waiting for <?= e($partnerName) ?>…</div>
    <?php elseif ($revealGranted && $partnerRevealed): ?>
    <div class="reveal-box">
        <h3><?= e($partnerName) ?>'s username</h3>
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
    <?php if (function_exists('identity_table_ready') && identity_table_ready()): ?>
    <?php if (!step_up_recent()): ?>
    <div class="alert alert-info">Confirm it&apos;s you to reveal <?= e($partnerName) ?>&apos;s username.</div>
    <div class="step-up-actions btn-row">
        <button type="button" class="btn btn-primary btn-sm" data-step-up-passkey>Confirm with passkey</button>
        <?php if (auth_oauth_configured('google')): ?>
        <a class="btn btn-secondary btn-sm" href="<?= e(APP_PATH) ?>/auth/google.php?mode=step_up&amp;return=<?= e(urlencode(APP_PATH . '/matches.php')) ?>">Google</a>
        <?php endif; ?>
        <?php if (auth_oauth_configured('facebook')): ?>
        <a class="btn btn-secondary btn-sm" href="<?= e(APP_PATH) ?>/auth/facebook.php?mode=step_up&amp;return=<?= e(urlencode(APP_PATH . '/matches.php')) ?>">Facebook</a>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <form method="post" class="swap-reveal-form swap-reveal-form--step-up"
          data-reveal-url="<?= e(APP_PATH) ?>/reveal_username.php"
          data-match-id="<?= (int) $matchId ?>"
          data-swap-id="<?= (int) $swapId ?>"
          data-reveal-step-up="1">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-primary btn-sm">Reveal username</button>
    </form>
    <?php endif; ?>
    <?php else: ?>
    <div class="alert alert-info">Enter your authenticator code to reveal <?= e($partnerName) ?>'s username.</div>
    <form method="post" class="swap-reveal-form"
          data-reveal-url="<?= e(APP_PATH) ?>/reveal_username.php"
          data-match-id="<?= (int) $matchId ?>"
          data-swap-id="<?= (int) $swapId ?>">
        <?= csrf_field() ?>
        <?php render_totp_code_field('Authenticator code', $fieldPrefix . 'totp_code'); ?>
        <button type="submit" class="btn btn-primary btn-sm">Reveal username</button>
    </form>
    <?php endif; ?>
    <div class="reveal-result reveal-box" data-reveal-result hidden>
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
