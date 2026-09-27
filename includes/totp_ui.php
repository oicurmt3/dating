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
        <p>Use any authenticator app (Google, Microsoft, Apple, Authy, 1Password, etc.).</p>
        <?php render_totp_store_links(); ?>
    </div>
    <p class="muted">Scan this QR code or enter the secret key using your authenticator app:</p>
    <div class="totp-qr-wrap">
        <div class="totp-qr" data-totp-qr="<?= e($uri) ?>" aria-label="Authenticator QR code"></div>
    </div>
    <p class="totp-secret-manual">Secret key: <code><?= e(trim($displaySecret)) ?></code></p>
    <?php
}

function render_totp_store_icon_play(): void
{
    ?>
    <svg class="store-badge-icon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">
        <path fill="#34A853" d="M3.6 2.3 13.8 12 3.6 21.7c-.4-.3-.6-.8-.6-1.3V3.6c0-.5.2-1 .6-1.3z"/>
        <path fill="#FBBC04" d="M16.7 9.1 13.8 12l2.9 2.9 4.1-2.4c.8-.5.8-1.6 0-2.1L16.7 9.1z"/>
        <path fill="#4285F4" d="M3.6 21.7 13.8 12l2.9 2.9-11.4 6.5c-.6.4-1.4.2-1.7-.3z"/>
        <path fill="#EA4335" d="M16.7 14.9 13.8 12 3.6 2.3c.3-.5 1.1-.7 1.7-.3l11.4 6.5z"/>
    </svg>
    <?php
}

function render_totp_store_icon_apple(): void
{
    ?>
    <svg class="store-badge-icon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">
        <path fill="currentColor" d="M16.7 12.6c0-2.3 1.9-3.4 2-3.5-1.1-1.6-2.8-1.8-3.4-1.8-1.4-.1-2.8.9-3.5.9s-1.8-.8-3-.8c-1.5 0-3 .9-3.8 2.3-1.6 2.8-.4 7 1.2 9.3.8 1.1 1.7 2.3 2.9 2.3 1.2 0 1.6-.7 3-.7s1.8.7 3 .7 2.1-1.2 2.8-2.3c.9-1.3 1.2-2.5 1.2-2.6-.1 0-2.4-.9-2.4-3.8zM14.5 6.2c.6-.8 1.1-1.8 1-2.9-1 .1-2.1.6-2.8 1.4-.6.7-1.1 1.8-1 2.8 1.1.1 2.1-.5 2.8-1.3z"/>
    </svg>
    <?php
}

/** @param list<array{name:string,play:?string,ios:?string}> $apps */
function render_totp_store_links(): void
{
    $apps = [
        [
            'name' => 'Google',
            'play' => 'https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2',
            'ios' => 'https://apps.apple.com/app/google-authenticator/id388497605',
        ],
        [
            'name' => 'Microsoft',
            'play' => 'https://play.google.com/store/apps/details?id=com.azure.authenticator',
            'ios' => 'https://apps.apple.com/app/microsoft-authenticator/id983156458',
        ],
        [
            'name' => 'Authy',
            'play' => 'https://play.google.com/store/apps/details?id=com.authy.authy',
            'ios' => 'https://apps.apple.com/app/twilio-authy/id494168017',
        ],
        [
            'name' => 'Apple Passwords',
            'play' => null,
            'ios' => 'https://apps.apple.com/us/app/passwords/id6473799789',
        ],
    ];
    ?>
    <ul class="totp-store-list">
        <?php foreach ($apps as $app): ?>
        <li class="totp-store-app">
            <?= e($app['name']) ?>
            <?php if (!empty($app['play'])): ?>
            <a class="store-badge store-badge--play" href="<?= e((string) $app['play']) ?>" target="_blank" rel="noopener noreferrer" title="Google Play" aria-label="<?= e($app['name']) ?> on Google Play">
                <?php render_totp_store_icon_play(); ?>
            </a>
            <?php endif; ?>
            <?php if (!empty($app['ios'])): ?>
            <a class="store-badge store-badge--apple" href="<?= e((string) $app['ios']) ?>" target="_blank" rel="noopener noreferrer" title="App Store" aria-label="<?= e($app['name']) ?> on the App Store">
                <?php render_totp_store_icon_apple(); ?>
            </a>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function render_totp_code_field(string $label = 'Authenticator code', string $inputId = 'totp_code'): void
{
    ?>
    <div class="form-group">
        <label for="<?= e($inputId) ?>"><?= e($label) ?></label>
        <input type="text" id="<?= e($inputId) ?>" name="totp_code" required
               inputmode="numeric" pattern="[0-9]{6}" maxlength="6" minlength="6"
               autocomplete="one-time-code" class="totp-code-input">
    </div>
    <?php
}
