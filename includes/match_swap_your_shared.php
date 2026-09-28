<?php
declare(strict_types=1);

/** @var list<array> $userHandles @var bool $canUpdateSwap @var int $matchId @var array $profileMessengers */

if ($userHandles === []) {
    return;
}
?>
<div class="match-your-shared">
    <p class="match-your-shared__label muted">You are sharing</p>
    <ul class="match-your-shared__list">
        <?php foreach ($userHandles as $handle):
            $platform = (string) ($handle['platform'] ?? '');
            $username = (string) ($handle['username'] ?? '');
            if ($username === '') {
                continue;
            }
            ?>
        <li>
            <span class="match-your-shared__platform"><?= e(messenger_platform_label($platform)) ?>:</span>
            <span class="match-your-shared__username"><?= e($username) ?></span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($canUpdateSwap): ?>
    <details class="match-your-update">
        <summary class="match-your-update__summary">Update your username(s)</summary>
        <div class="match-your-update__body">
            <p class="muted">Your match will see any previous username(s) at the bottom of their reveal.</p>
            <?php
            $profileMessengers = user_messenger_empty_profile();
            foreach ($userHandles as $handle) {
                $platform = (string) ($handle['platform'] ?? '');
                if ($platform === '' || !isset($profileMessengers[$platform])) {
                    continue;
                }
                $profileMessengers[$platform]['username'] = (string) ($handle['username'] ?? '');
                $profileMessengers[$platform]['link'] = (string) ($handle['link'] ?? '');
            }
            $swapSubmitShowTitle = false;
            require __DIR__ . '/swap_submit_form.php';
            ?>
        </div>
    </details>
    <?php endif; ?>
</div>
