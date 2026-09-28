<?php
declare(strict_types=1);

/** Uses vars from match_swap_vars.php — muted lines only under partner name. */

if (!$swap || !messenger_swap_table_exists()) {
    return;
}

if ($revealGranted && $partnerHandles !== []) {
    return;
}

if ($showRevealUi) {
    return;
}

if ($partnerSubmitted && !$userSubmitted) {
    echo '<p class="muted match-partner-handles__hint">They submitted — add yours below to unlock theirs.</p>';
    return;
}

if ($userSubmitted && !$partnerSubmitted) {
    echo '<p class="muted match-partner-handles__hint">Waiting for ' . e($partnerName) . ' to submit…</p>';
    return;
}

if ($swapReady) {
    echo '<p class="muted match-partner-handles__hint">Their WhatsApp or Signal username appears here after you both submit.</p>';
}
