<?php
declare(strict_types=1);

function render_messenger_profile_fields(array $messengers): void
{
    $messengers += user_messenger_empty_profile();
    ?>
    <section class="profile-section messenger-profile-section">
        <h2 class="section-title">Messenger usernames</h2>
        <?php if (!user_messenger_table_exists()): ?>
        <div class="alert alert-error">
            Messenger storage is not set up on this server yet. Usernames you enter here will not be saved until
            <code>migration_user_messenger_handles.sql</code> is run on the database.
        </div>
        <?php endif; ?>
        <div class="alert alert-info messenger-safety-note">
            <strong>Privacy:</strong> Usernames are stored encrypted. Never enter a phone number or email —
            only your WhatsApp or Signal <em>username</em> (and optional app share link).
        </div>
        <p class="muted">Optional. Storing your usernames on our servers is optional (for your convenience), or you can only add them during a swap where they are only stored for 24 hours then deleted.</p>

        <?php foreach (['whatsapp' => 'WhatsApp', 'signal' => 'Signal'] as $platform => $label): ?>
        <?php
        $username = (string) ($messengers[$platform]['username'] ?? '');
        $link = (string) ($messengers[$platform]['link'] ?? '');
        $hintWhatsapp = 'Lowercase username only (e.g. myname.smith). Find it in WhatsApp → Settings → profile. Optional: paste a WhatsApp share link e.g. wa.me/yourusername';
        $hintSignal = 'Username like nickname.01 (set in Signal → Settings → Username). Optional: paste your https://signal.me/#eu/… link.';
        $hint = $platform === 'whatsapp' ? $hintWhatsapp : $hintSignal;
        ?>
        <div class="messenger-platform-block" data-platform="<?= e($platform) ?>">
            <h3 class="messenger-platform-title"><?= e($label) ?></h3>
            <div class="form-group">
                <label for="messenger_<?= e($platform) ?>_username"><?= e($label) ?> username</label>
                <input type="text"
                       id="messenger_<?= e($platform) ?>_username"
                       name="messenger_<?= e($platform) ?>_username"
                       value="<?= e($username) ?>"
                       maxlength="100"
                       autocomplete="off"
                       spellcheck="false"
                       inputmode="<?= $platform === 'whatsapp' ? 'text' : 'text' ?>"
                       placeholder="<?= $platform === 'whatsapp' ? 'myname.smith' : 'nickname.01' ?>">
            </div>
            <div class="form-group">
                <label for="messenger_<?= e($platform) ?>_link">Share link <span class="muted">(optional)</span></label>
                <input type="url"
                       id="messenger_<?= e($platform) ?>_link"
                       name="messenger_<?= e($platform) ?>_link"
                       value="<?= e($link) ?>"
                       maxlength="500"
                       autocomplete="off"
                       placeholder="https://…">
            </div>
            <p class="muted messenger-platform-hint"><?= e($hint) ?></p>
        </div>
        <?php endforeach; ?>
    </section>
    <?php
}
