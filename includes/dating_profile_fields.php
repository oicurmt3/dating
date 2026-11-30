<?php
declare(strict_types=1);

/**
 * Profile form section and profile pills for dating-site links.
 */

/** @param array<string, string> $saved site slug => profile URL */
function render_dating_profile_fields(array $saved): void
{
    $sites = dating_sites_all(true);
    profile_collapsible_section_begin('Dating profiles', 'dating-profiles', false, 'dating-profile-section');
    ?>
        <?php if (!dating_sites_table_ready()): ?>
        <div class="alert alert-error">
            Dating profile storage is not set up yet. Run <code>migration_dating_sites.sql</code> on the database.
        </div>
        <?php elseif ($sites === []): ?>
        <p class="muted">No dating sites are available yet.</p>
        <?php else: ?>
        <input type="hidden" name="dating_form" value="1">
        <p class="muted">
            Tick each dating site you use and add your profile link. It appears on your profile as a button other
            members can tap to see your photos on that site. Links are stored encrypted. Only add profiles you
            are happy for other members to see.
        </p>
        <?php foreach ($sites as $site):
            $slug = (string) $site['slug'];
            $label = (string) $site['label'];
            $on = isset($saved[$slug]);
            $url = (string) ($saved[$slug] ?? '');
            $hosts = dating_site_host_list((string) $site['hosts']);
            $placeholder = $hosts !== [] ? 'https://' . $hosts[0] . '/…' : 'https://…';
        ?>
        <div class="dating-site-block" data-dating-site="<?= e($slug) ?>">
            <label class="messenger-platform-option">
                <input type="checkbox" name="dating[<?= e($slug) ?>][on]" value="1" data-dating-toggle<?= $on ? ' checked' : '' ?>>
                <span><?= e($label) ?></span>
            </label>
            <div class="dating-site-fields"<?= $on ? '' : ' hidden' ?>>
                <div class="form-group">
                    <label for="dating-<?= e($slug) ?>-url"><?= e($label) ?> profile link</label>
                    <input type="text"
                           id="dating-<?= e($slug) ?>-url"
                           name="dating[<?= e($slug) ?>][url]"
                           value="<?= e($url) ?>"
                           maxlength="<?= (int) DATING_URL_MAX_LEN ?>"
                           autocomplete="off"
                           spellcheck="false"
                           inputmode="url"
                           placeholder="<?= e($placeholder) ?>">
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php
    profile_collapsible_section_end();
}

/**
 * Site-name pills on a member's profile. Each pill opens that member's profile on the other
 * site in a new window and goes nowhere else. Links are self-declared and not verified.
 */
function render_dating_profile_pills(int $userId): int
{
    $links = dating_sites_links_for_user($userId);
    if ($links === []) {
        return 0;
    }
    ?>
    <div class="dating-pills" role="group" aria-label="Also on other dating sites">
        <span class="dating-pills__label muted">Also on</span>
        <?php foreach ($links as $link): ?>
        <a class="dating-pill" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer"
           title="Open on <?= e($link['label']) ?> (new window, not verified by Sandgroper Date)"><?= e($link['label']) ?></a>
        <?php endforeach; ?>
    </div>
    <?php
    return count($links);
}
