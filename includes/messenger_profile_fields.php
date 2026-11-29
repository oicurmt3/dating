<?php
declare(strict_types=1);

function render_messenger_profile_fields(array $messengers): void
{
    $messengers += user_messenger_empty_profile();
    ?>
    <?php profile_collapsible_section_begin('Messenger usernames', 'messengers', false, 'messenger-profile-section'); ?>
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
        <p class="muted">Optional. Storing your usernames on our servers is optional (for your convenience), or you can add them only when you share with a match, where they stay shared until either of you unmatches.</p>

        <?php
        $platformDocs = [
            'whatsapp' => [
                'url' => 'https://faq.whatsapp.com/658755553162769/?cms_platform=web',
                'link_text' => 'Read more about WhatsApp usernames',
            ],
            'signal' => [
                'url' => 'https://support.signal.org/hc/en-us/articles/6829998083994-Phone-Number-Privacy-and-Usernames-Deeper-Dive',
                'link_text' => 'Read more about Signal usernames',
            ],
        ];
        ?>
        <?php foreach (['whatsapp' => 'WhatsApp', 'signal' => 'Signal'] as $platform => $label): ?>
        <?php
        $username = (string) ($messengers[$platform]['username'] ?? '');
        $link = (string) ($messengers[$platform]['link'] ?? '');
        $hintWhatsapp = 'Lowercase username only (e.g. myname.smith). Find it in WhatsApp → Settings → profile. Optional: paste a WhatsApp share link e.g. wa.me/yourusername';
        $hintSignal = 'Username like nickname.01 (set in Signal → Settings → Username). Optional: paste a Signal Messenger share link e.g. https://signal.me/#eu/…';
        $hint = $platform === 'whatsapp' ? $hintWhatsapp : $hintSignal;
        $doc = $platformDocs[$platform];
        ?>
        <div class="messenger-platform-block" data-platform="<?= e($platform) ?>">
            <h3 class="messenger-platform-title"><?= e($label) ?></h3>
            <p class="messenger-platform-doc-link">
                <a href="<?= e($doc['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($doc['link_text']) ?></a>
            </p>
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
    <?php profile_collapsible_section_end(); ?>
    <?php
}
