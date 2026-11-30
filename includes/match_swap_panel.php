<?php
declare(strict_types=1);

/** @var int $matchId @var int $userId @var string $partnerName @var array|null $swap */
/** @var array $profileMessengers — vars from match_swap_vars.php */
/** @var bool $partnerShared @var bool $userSubmitted @var bool $swapClosed @var bool $visible */

$canUpdateSwap = $canUpdateSwap ?? false;
$matchSwapPickerRows = $matchSwapPickerRows ?? [];
?>
<div class="match-swap-panel match-swap-panel--standalone" id="match-swap-panel">
    <?php if ($matchSwapPickerRows !== []): ?>
    <form method="get" action="<?= e(APP_PATH) ?>/matches.php" class="match-swap-picker">
        <input type="hidden" name="tab" value="matches">
        <label for="match-swap-panel-match">Usernames for</label>
        <select id="match-swap-panel-match" name="match_id" data-auto-submit>
            <?php foreach ($matchSwapPickerRows as $pickerRow): ?>
            <option value="<?= (int) $pickerRow['id'] ?>"<?= (int) $pickerRow['id'] === (int) $matchId ? ' selected' : '' ?>><?= e((string) $pickerRow['partner_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
    <?php if (!messenger_swap_table_exists()): ?>
    <p class="muted">Username sharing is not available yet. Run migration_messenger_swap.sql.</p>

    <?php elseif (!$swapReady): ?>
    <p class="muted">Refresh this page to start the username exchange.</p>

    <?php elseif ($swapClosed): ?>
    <p class="muted match-swap-panel__intro">The 24-hour username window has closed. Anything shared has been removed — share a username again to start a new window.</p>
    <?php $swapSubmitShowTitle = false;
    require __DIR__ . '/swap_submit_form.php'; ?>

    <?php else: ?>
    <?php if ($visible && $swap): ?>
    <p class="muted match-swap-panel__intro">Shared usernames are available until <?= e(format_datetime((string) ($swap['visible_until'] ?? ''))) ?>.</p>
    <?php endif; ?>

    <?php if (!$userSubmitted): ?>
    <p class="muted match-swap-panel__intro"><?php
        if ($partnerShared && $revealGranted) {
            echo 'Their username is showing above. Sharing yours is optional — it is only needed if you want them to have yours too.';
        } elseif ($partnerShared) {
            echo 'You can reveal their username above without sharing yours — sharing is optional and only needed if you want them to have yours too.';
        } else {
            echo 'Share your WhatsApp and/or Signal username. ' . e($partnerName) . ' can see it as soon as you share it — you do not need to wait for them. Stored encrypted for ' . (int) messenger_swap_visible_hours() . ' hours, then deleted.';
        }
    ?></p>
    <?php $swapSubmitShowTitle = false;
    require __DIR__ . '/swap_submit_form.php'; ?>

    <?php else: ?>
    <?php require __DIR__ . '/match_swap_your_shared.php'; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>
