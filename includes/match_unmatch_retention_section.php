<?php
declare(strict_types=1);

/** @var list<array> $unmatchRetentionRows Each: retention row + handles list. */

if ($unmatchRetentionRows === []) {
    return;
}
?>
<section class="match-ended-contacts" id="ended-contacts" aria-label="Contact details after unmatch">
    <details class="match-ended-contacts__details">
        <summary class="match-ended-contacts__summary">Saved contact details after unmatch (24 hours)</summary>
        <ul class="match-ended-contacts__list">
            <?php foreach ($unmatchRetentionRows as $row):
                $ret = $row['retention'];
                $handles = $row['handles'];
                ?>
            <li class="match-ended-contacts__item">
                <p class="match-ended-contacts__meta muted">
                    <?= e((string) $ret['unmatcher_username']) ?> · unmatched you · until <?= e(format_datetime((string) $ret['visible_until'])) ?>
                </p>
                <?php render_swap_handles_compact($handles); ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </details>
</section>
