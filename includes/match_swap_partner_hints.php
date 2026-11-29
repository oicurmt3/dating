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

if ($partnerSubmitted && !$visible) {
    echo '<p class="muted match-partner-handles__hint">Their shared username is no longer available.</p>';
    return;
}

if ($userSubmitted) {
    echo '<p class="muted match-partner-handles__hint">Your username is shared. Theirs appears here as soon as they share it.</p>';
    return;
}

if ($swapReady) {
    echo '<p class="muted match-partner-handles__hint">Either of you can share a WhatsApp or Signal username first — you do not have to wait for them.</p>';
}
