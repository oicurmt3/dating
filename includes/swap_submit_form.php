<?php
declare(strict_types=1);

$profileMessengers = $profileMessengers ?? user_messenger_empty_profile();
$swapDefaults = $swapDefaults ?? user_messenger_swap_defaults($profileMessengers);
$platform = (string) ($swapDefaults['platform'] ?? 'whatsapp');
$username = (string) ($swapDefaults['username'] ?? '');
$link = (string) ($swapDefaults['link'] ?? '');
$matchId = (int) ($matchId ?? 0);
$fieldPrefix = $matchId > 0 ? 'swap-m' . $matchId . '-' : '';
?>
<h2 class="match-swap-panel__subtitle">Submit your messenger username</h2>
<div class="alert alert-info messenger-safety-note">
    <strong>Privacy:</strong> Stored encrypted for this swap only. Never enter a phone number or email —
    use your WhatsApp or Signal <em>username</em> only.
</div>
<form method="post" class="messenger-submit-form"
      data-profile-whatsapp-username="<?= e($profileMessengers['whatsapp']['username'] ?? '') ?>"
      data-profile-whatsapp-link="<?= e($profileMessengers['whatsapp']['link'] ?? '') ?>"
      data-profile-signal-username="<?= e($profileMessengers['signal']['username'] ?? '') ?>"
      data-profile-signal-link="<?= e($profileMessengers['signal']['link'] ?? '') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="submit">
    <input type="hidden" name="match_id" value="<?= (int) $matchId ?>">
    <div class="form-group">
        <label for="<?= e($fieldPrefix) ?>platform">Platform</label>
        <select id="<?= e($fieldPrefix) ?>platform" name="platform" required>
            <option value="whatsapp" <?= $platform === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
            <option value="signal" <?= $platform === 'signal' ? 'selected' : '' ?>>Signal</option>
        </select>
    </div>
    <div class="form-group">
        <label for="<?= e($fieldPrefix) ?>messenger_username">Messenger username</label>
        <input type="text" id="<?= e($fieldPrefix) ?>messenger_username" name="messenger_username" required maxlength="100"
               autocomplete="off" spellcheck="false" value="<?= e($username) ?>"
               placeholder="<?= $platform === 'whatsapp' ? 'myname.smith' : 'nickname.01' ?>">
    </div>
    <div class="form-group">
        <label for="<?= e($fieldPrefix) ?>share_link">Share link <span class="muted">(optional)</span></label>
        <input type="url" id="<?= e($fieldPrefix) ?>share_link" name="share_link" maxlength="500" autocomplete="off"
               placeholder="https://…" value="<?= e($link) ?>">
    </div>
    <p class="muted messenger-platform-hint" id="<?= e($fieldPrefix) ?>messenger-platform-hint"
       data-hint-whatsapp="Lowercase username only (e.g. myname.smith). Optional WhatsApp share link e.g. wa.me/yourusername"
       data-hint-signal="Username like nickname.01. Optional https://signal.me/#eu/… link for one-tap open."></p>
    <button type="submit" class="btn btn-primary">Submit username</button>
</form>
