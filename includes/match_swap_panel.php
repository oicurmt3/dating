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
</div>
