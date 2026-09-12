<?php
declare(strict_types=1);

require_once __DIR__ . '/totp.php';

function render_totp_enroll_panel(string $username, string $secret, string $heading = 'Set up authenticator app'): void
{
    $uri = totp_provisioning_uri($username, $secret);
    $displaySecret = chunk_split(strtoupper($secret), 4, ' ');
    ?>
    <h2><?= e($heading) ?></h2>
    <div class="alert alert-warning">
        Install any authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password, etc.).
        If you lose access to this app, <strong>your account cannot be recovered</strong>.
    </div>
    <p class="muted">Scan the QR code or enter this secret manually:</p>
    <div class="totp-qr-wrap">
        <div class="totp-qr" data-totp-qr="<?= e($uri) ?>" aria-label="Authenticator QR code"></div>
    </div>
    <p class="totp-secret-manual"><code><?= e(trim($displaySecret)) ?></code></p>
    <?php
}

function render_totp_code_field(string $label = 'Authenticator code'): void
{
    ?>
    <div class="form-group">
        <label for="totp_code"><?= e($label) ?></label>
        <input type="text" id="totp_code" name="totp_code" required
               inputmode="numeric" pattern="[0-9]{6}" maxlength="6" minlength="6"
               autocomplete="one-time-code" class="totp-code-input">
    </div>
    <?php
}
