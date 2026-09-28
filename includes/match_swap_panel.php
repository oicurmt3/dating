<?php
declare(strict_types=1);

/** @var int $matchId @var int $userId @var string $partnerName @var array|null $swap */
/** @var array $profileMessengers — vars from match_swap_vars.php */

$canUpdateSwap = $canUpdateSwap ?? false;
?>
<div class="match-swap-panel">
    <?php if (!messenger_swap_table_exists()): ?>
    <p class="muted">Username swap is not available yet. Run migration_messenger_swap.sql.</p>

    <?php elseif (!$swapReady): ?>
    <p class="muted">Refresh this page to start the username exchange.</p>

    <?php elseif (!$userSubmitted): ?>
    <p class="muted match-swap-panel__intro">Submit your WhatsApp and/or Signal username. Both must submit before either can see the other&apos;s. Stored encrypted for <?= (int) messenger_swap_visible_hours() ?> hours, then deleted.</p>
    <?php $swapSubmitShowTitle = false;
    require __DIR__ . '/swap_submit_form.php'; ?>

    <?php else: ?>
    <?php require __DIR__ . '/match_swap_your_shared.php'; ?>
    <?php if ($bothSubmitted && $revealGranted && $swap): ?>
    <p class="muted match-swap-panel__intro">Visible until <?= e(format_datetime((string) ($swap['visible_until'] ?? ''))) ?>.</p>
    <?php endif; ?>
    <?php endif; ?>
</div>
