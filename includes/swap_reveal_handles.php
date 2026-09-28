<?php
declare(strict_types=1);

/** @param list<array{platform:string,username:string,link:?string,qr_target?:string}> $handles @param list<string> $pastUsernames */
function render_swap_reveal_handles(array $handles, string $heading, array $pastUsernames = []): void
{
    if ($handles === []) {
        return;
    }
    ?>
    <div class="reveal-box reveal-box--multi<?= ($revealBoxModifier ?? '') !== '' ? ' ' . e((string) $revealBoxModifier) : '' ?>">
        <?php if ($heading !== ''): ?>
        <h3><?= e($heading) ?></h3>
        <?php endif; ?>
        <?php foreach ($handles as $handle): ?>
        <?php
        $platform = (string) ($handle['platform'] ?? '');
        $username = (string) ($handle['username'] ?? '');
        $link = isset($handle['link']) && is_string($handle['link']) && $handle['link'] !== '' ? $handle['link'] : null;
        $qrTarget = (string) ($handle['qr_target'] ?? messenger_qr_target($platform, $username, $link));
        if ($username === '') {
            continue;
        }
        ?>
        <div class="reveal-handle-block" data-reveal-handle-block>
            <span class="badge reveal-platform"><?= e(messenger_platform_label($platform)) ?></span>
            <div class="reveal-username-row">
                <div class="reveal-handle"><?= e($username) ?></div>
                <button type="button" class="copy-pill" data-copy-text="<?= e($username) ?>" aria-label="Copy username" title="Copy username">
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>
                </button>
            </div>
            <?php if ($link): ?>
            <div class="reveal-actions">
                <a href="<?= e($link) ?>" class="btn btn-primary btn-sm" target="_blank" rel="noopener">
                    Open <?= e(messenger_platform_label($platform)) ?>
                </a>
            </div>
            <?php endif; ?>
            <?php if ($qrTarget !== ''): ?>
            <div class="reveal-qr-wrap">
                <div class="reveal-qr" data-reveal-qr="<?= e($qrTarget) ?>" aria-label="QR code"></div>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if ($pastUsernames !== []): ?>
        <p class="reveal-past-usernames">Past usernames: <?= implode(', ', array_map(static fn (string $u): string => e($u), $pastUsernames)) ?></p>
        <?php endif; ?>
    </div>
    <?php
}

/** @param list<array{platform:string,username:string,link:?string,qr_target?:string}> $handles */
function render_swap_handles_compact(array $handles): void
{
    if ($handles === []) {
        return;
    }
    ?>
    <ul class="swap-handles-compact">
        <?php foreach ($handles as $handle):
            $platform = (string) ($handle['platform'] ?? '');
            $username = trim((string) ($handle['username'] ?? ''));
            if ($username === '') {
                continue;
            }
            ?>
        <li>
            <span class="swap-handles-compact__label"><?= e(messenger_platform_label($platform)) ?>:</span>
            <span class="swap-handles-compact__value"><?= e($username) ?></span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php
}
