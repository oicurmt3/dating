<?php
declare(strict_types=1);

/** @var int $matchId @var int $userId @var string $partnerName @var array|null $swap */
/** @var array $profileMessengers — vars from match_swap_vars.php */
/** @var bool $partnerShared @var bool $userSubmitted @var bool $visible */

$canUpdateSwap = $canUpdateSwap ?? false;
?>
<div class="match-swap-panel">
    <?php if (!messenger_swap_table_exists()): ?>
    <p class="muted">Username sharing is not available yet. Run migration_messenger_swap.sql.</p>

    <?php elseif (!$swapReady): ?>
    <p class="muted">Refresh this page to start the username exchange.</p>

    <?php else: ?>
    <?php if ($visible && $swap): ?>
    <p class="muted match-swap-panel__intro">Shared usernames stay visible until either of you unmatches.</p>
    <?php endif; ?>

    <?php if (!$userSubmitted): ?>
    <p class="muted match-swap-panel__intro"><?php
        if ($partnerShared && $revealGranted) {
            echo 'Their username is showing above. Sharing yours is optional — it is only needed if you want them to have yours too.';
        } elseif ($partnerShared) {
            echo 'You can reveal their username above without sharing yours — sharing is optional and only needed if you want them to have yours too.';
        } else {
            echo 'Share your WhatsApp and/or Signal username. ' . e($partnerName) . ' can see it as soon as you share it — you do not need to wait for them. Stored encrypted until either of you unmatches.';
        }
    ?></p>
    <?php $swapSubmitShowTitle = false;
    require __DIR__ . '/swap_submit_form.php'; ?>

    <?php else: ?>
    <?php require __DIR__ . '/match_swap_your_shared.php'; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>
