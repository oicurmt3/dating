<?php
declare(strict_types=1);

/** @var int $matchId @var int $userId @var string $partnerName @var array|null $swap */
/** @var array $profileMessengers */

$swap = $swap ?? null;
$swapId = $swap ? (int) $swap['id'] : 0;
$userSubmitted = $swapId > 0 && messenger_swap_user_has_submitted($swapId, $userId);
$partnerSubmitted = $swapId > 0 && messenger_swap_partner_has_submitted($swapId, $userId);
$visible = $swap && messenger_swap_is_visible($swap);
$revealGranted = $swapId > 0 && totp_swap_reveal_granted($swapId);
$partnerHandles = [];
if ($revealGranted && $partnerSubmitted) {
    $partnerHandles = messenger_swap_handles_from_entries(messenger_swap_partner_entries($swapId, $userId));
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
        <p class="muted">Exchange WhatsApp and/or Signal usernames. Both of you must agree and submit. Usernames are stored encrypted for <?= (int) messenger_swap_visible_hours() ?> hours, then deleted.</p>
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
    <?php if (!$userSubmitted): ?>
    <?php require __DIR__ . '/swap_submit_form.php'; ?>
    <?php else: ?>
    <div class="alert alert-info">Your username(s) submitted. Waiting for <?= e($partnerName) ?>…</div>
    <?php endif; ?>

    <?php elseif ($swap['status'] === 'active' && $visible): ?>
    <p class="muted">Both sides submitted. Visible until <?= e(format_datetime((string) $swap['visible_until'])) ?>.</p>
    <?php if (!$userSubmitted): ?>
    <?php require __DIR__ . '/swap_submit_form.php'; ?>
    <?php elseif (!$partnerSubmitted): ?>
    <div class="alert alert-info">Your username(s) submitted. Waiting for <?= e($partnerName) ?>…</div>
    <?php elseif ($revealGranted && $partnerHandles !== []): ?>
    <?php render_swap_reveal_handles($partnerHandles, $partnerName . '\'s username(s)'); ?>
    <?php else: ?>
    <?php if (function_exists('identity_table_ready') && identity_table_ready()): ?>
    <?php if (!step_up_recent()): ?>
    <?php
    $stepUpHasGoogle = false;
    $stepUpHasFacebook = false;
    if (identity_table_ready()) {
        foreach (identity_list_for_user($userId) as $idRow) {
            if ($idRow['provider'] === 'google') {
                $stepUpHasGoogle = true;
            }
            if ($idRow['provider'] === 'facebook') {
                $stepUpHasFacebook = true;
            }
        }
    }
    $stepUpReturn = 'matches.php?tab=matches#match-' . $matchId;
    ?>
    <div class="alert alert-info">Confirm it&apos;s you to reveal <?= e($partnerName) ?>&apos;s username(s).</div>
    <div class="step-up-actions stack-tight">
        <?php render_step_up_confirm_actions(
            $stepUpReturn,
            auth_oauth_configured('google') && $stepUpHasGoogle,
            auth_oauth_configured('facebook') && $stepUpHasFacebook,
            true
        ); ?>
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
    <div class="reveal-result reveal-box reveal-box--multi" data-reveal-result hidden>
        <h3 data-reveal-result-title>Partner username(s) revealed</h3>
        <div data-reveal-handles-mount></div>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <p class="muted">This swap is no longer available.</p>
    <?php endif; ?>
</div>
