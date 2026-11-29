<?php
declare(strict_types=1);

/** Uses vars from match_swap_vars.php — full-width partner handles / reveal UI. */

if (!$swap || !messenger_swap_table_exists()) {
    return;
}

if ($revealGranted && $partnerHandles !== []) {
    ?>
    <div class="match-partner-handles match-partner-handles--full">
        <?php
        $partnerPastUsernames = messenger_swap_partner_past_usernames_flat($swapId, $partnerId, $userId);
        $revealBoxModifier = 'reveal-box--partner';
        render_swap_reveal_handles($partnerHandles, '', $partnerPastUsernames);
        unset($revealBoxModifier, $partnerPastUsernames);
        ?>
    </div>
    <?php
    return;
}

if (!$showRevealUi) {
    return;
}
?>
<div class="match-partner-handles match-partner-handles--full match-partner-handles--action" data-match-id="<?= (int) $matchId ?>">
<?php
if (function_exists('identity_table_ready') && identity_table_ready()) {
    if (!step_up_recent()) {
        $stepUpHasGoogle = false;
        $stepUpHasFacebook = false;
        foreach (identity_list_for_user($userId) as $idRow) {
            if ($idRow['provider'] === 'google') {
                $stepUpHasGoogle = true;
            }
            if ($idRow['provider'] === 'facebook') {
                $stepUpHasFacebook = true;
            }
        }
        $stepUpReturn = 'matches.php?tab=matches#match-' . $matchId;
        ?>
        <p class="muted">Confirm it&apos;s you to reveal their username(s).</p>
        <div class="step-up-actions stack-tight">
            <?php render_step_up_confirm_actions(
                $stepUpReturn,
                auth_oauth_configured('google') && $stepUpHasGoogle,
                auth_oauth_configured('facebook') && $stepUpHasFacebook,
                true
            ); ?>
        </div>
        <?php
    } else {
        ?>
        <form method="post" class="swap-reveal-form swap-reveal-form--step-up"
              data-reveal-url="<?= e(APP_PATH) ?>/reveal_username.php"
              data-match-id="<?= (int) $matchId ?>"
              data-swap-id="<?= (int) $swapId ?>"
              data-reveal-step-up="1">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary btn-sm">Reveal username</button>
        </form>
        <?php
    }
} else {
    ?>
    <form method="post" class="swap-reveal-form"
          data-reveal-url="<?= e(APP_PATH) ?>/reveal_username.php"
          data-match-id="<?= (int) $matchId ?>"
          data-swap-id="<?= (int) $swapId ?>">
        <?= csrf_field() ?>
        <?php render_totp_code_field('Authenticator code', $fieldPrefix . 'totp_code'); ?>
        <button type="submit" class="btn btn-primary btn-sm">Reveal username</button>
    </form>
    <?php
}
?>
    <div class="reveal-result reveal-box reveal-box--multi reveal-box--partner" data-reveal-result hidden>
        <h3 data-reveal-result-title>Partner username(s) revealed</h3>
        <div data-reveal-handles-mount></div>
        <p class="reveal-past-usernames" data-reveal-past-usernames hidden></p>
    </div>
</div>
