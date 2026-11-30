<?php
declare(strict_types=1);

$profileMessengers = $profileMessengers ?? user_messenger_empty_profile();
$matchId = (int) ($matchId ?? 0);
$swapSubmitRequestId = (int) ($swapSubmitRequestId ?? 0);
$swapSubmitFormAction = (string) ($swapSubmitFormAction ?? 'submit');
$fieldPrefix = $swapSubmitRequestId > 0
    ? 'req-swap-' . $swapSubmitRequestId . '-'
    : ($matchId > 0 ? 'swap-m' . $matchId . '-' : '');
$waUser = trim((string) ($profileMessengers['whatsapp']['username'] ?? ''));
$waLink = trim((string) ($profileMessengers['whatsapp']['link'] ?? ''));
$sigUser = trim((string) ($profileMessengers['signal']['username'] ?? ''));
$sigLink = trim((string) ($profileMessengers['signal']['link'] ?? ''));
$checkWhatsapp = $waUser !== '';
$checkSignal = $sigUser !== '';
if (!$checkWhatsapp && !$checkSignal) {
    $checkWhatsapp = true;
}
?>
<?php if ($swapSubmitShowTitle ?? true): ?>
<h2 class="match-swap-panel__subtitle">Share your messenger username(s)</h2>
<?php endif; ?>
<div class="alert alert-info messenger-safety-note">
    <strong>Privacy:</strong> Usernames are stored encrypted and removed when you unmatch that person. Never enter a phone number or email —
    use your WhatsApp or Signal <em>username</em> only.
</div>
<form method="post" class="messenger-submit-form"
      data-profile-whatsapp-username="<?= e($waUser) ?>"
      data-profile-whatsapp-link="<?= e($waLink) ?>"
      data-profile-signal-username="<?= e($sigUser) ?>"
      data-profile-signal-link="<?= e($sigLink) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= e($swapSubmitFormAction) ?>">
    <?php if ($swapSubmitRequestId > 0): ?>
    <input type="hidden" name="request_id" value="<?= (int) $swapSubmitRequestId ?>">
    <?php else: ?>
    <input type="hidden" name="match_id" value="<?= (int) $matchId ?>">
    <?php endif; ?>

    <fieldset class="messenger-platform-pick">
        <legend>Usernames you are sharing</legend>
        <div class="messenger-platform-options messenger-platform-options--checkboxes">
            <label class="messenger-platform-option">
                <input type="checkbox" id="<?= e($fieldPrefix) ?>share-whatsapp" name="share_whatsapp" value="1"
                    <?= $checkWhatsapp ? 'checked' : '' ?>>
                <span>WhatsApp</span>
            </label>
            <label class="messenger-platform-option">
                <input type="checkbox" id="<?= e($fieldPrefix) ?>share-signal" name="share_signal" value="1"
                    <?= $checkSignal ? 'checked' : '' ?>>
                <span>Signal Messenger</span>
            </label>
        </div>
        <p class="muted messenger-platform-pick-hint"><?= $swapSubmitRequestId > 0
            ? 'These usernames are shared when you request a match or approve a match request'
            : 'Select one or both. Your match can see each username as soon as you share it.' ?></p>
    </fieldset>

    <div class="messenger-swap-platform-fields" data-platform-fields="whatsapp" <?= $checkWhatsapp ? '' : 'hidden' ?>>
        <h3 class="messenger-swap-platform-heading">WhatsApp</h3>
        <div class="form-group">
            <label for="<?= e($fieldPrefix) ?>messenger_whatsapp_username">WhatsApp username</label>
            <input type="text" id="<?= e($fieldPrefix) ?>messenger_whatsapp_username" name="messenger_whatsapp_username"
                   maxlength="100" autocomplete="off" spellcheck="false" value="<?= e($waUser) ?>"
                   placeholder="myname.smith">
        </div>
        <div class="form-group">
            <label for="<?= e($fieldPrefix) ?>messenger_whatsapp_link">Share link <span class="muted">(optional)</span></label>
            <input type="url" id="<?= e($fieldPrefix) ?>messenger_whatsapp_link" name="messenger_whatsapp_link"
                   maxlength="500" autocomplete="off" placeholder="https://…" value="<?= e($waLink) ?>">
        </div>
        <p class="muted messenger-platform-hint messenger-platform-hint--inline"
           data-hint-whatsapp="Lowercase username only (e.g. myname.smith). Optional WhatsApp share link e.g. wa.me/yourusername">Lowercase username only (e.g. myname.smith). Optional WhatsApp share link e.g. wa.me/yourusername</p>
    </div>

    <div class="messenger-swap-platform-fields" data-platform-fields="signal" <?= $checkSignal ? '' : 'hidden' ?>>
        <h3 class="messenger-swap-platform-heading">Signal Messenger</h3>
        <div class="form-group">
            <label for="<?= e($fieldPrefix) ?>messenger_signal_username">Signal username</label>
            <input type="text" id="<?= e($fieldPrefix) ?>messenger_signal_username" name="messenger_signal_username"
                   maxlength="100" autocomplete="off" spellcheck="false" value="<?= e($sigUser) ?>"
                   placeholder="nickname.01">
        </div>
        <div class="form-group">
            <label for="<?= e($fieldPrefix) ?>messenger_signal_link">Share link <span class="muted">(optional)</span></label>
            <input type="url" id="<?= e($fieldPrefix) ?>messenger_signal_link" name="messenger_signal_link"
                   maxlength="500" autocomplete="off" placeholder="https://…" value="<?= e($sigLink) ?>">
        </div>
        <p class="muted messenger-platform-hint messenger-platform-hint--inline"
           data-hint-signal="Username like nickname.01. Optional https://signal.me/#eu/… link for one-tap open.">Username like nickname.01. Optional https://signal.me/#eu/… link for one-tap open.</p>
    </div>

    <button type="submit" class="btn btn-primary"><?= $swapSubmitRequestId > 0 ? 'Save for when they accept' : 'Share my username(s)' ?></button>
</form>
