<?php
declare(strict_types=1);

/**
 * Profile form section and match-card display for dating-site links and usernames.
 */

/** @param array<string, array{url: string, username: string}> $saved */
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
            Tick each dating site you use and add your profile link and/or username. Accepted matches can open
            these to check your photos before you share usernames. Links and usernames are stored encrypted and
            are only shown to accepted matches. Only add profiles you are happy for matches to see.
        </p>
        <?php foreach ($sites as $site):
            $slug = (string) $site['slug'];
            $label = (string) $site['label'];
            $on = isset($saved[$slug]);
            $url = (string) ($saved[$slug]['url'] ?? '');
            $username = (string) ($saved[$slug]['username'] ?? '');
            $hosts = dating_site_host_list((string) $site['hosts']);
            $placeholder = $hosts !== [] ? 'https://' . $hosts[0] . '/…' : 'https://…';
        ?>
        <div class="dating-site-block" data-dating-site="<?= e($slug) ?>">
            <label class="messenger-platform-option">
                <input type="checkbox" name="dating[<?= e($slug) ?>][on]" value="1" data-dating-toggle<?= $on ? ' checked' : '' ?>>
                <span><?= e($label) ?></span>
            </label>
            <div class="dating-site-fields"<?= $on ? '' : ' hidden' ?>>
                <?php if ((int) $site['supports_url'] === 1): ?>
                <div class="form-group">
                    <label for="dating-<?= e($slug) ?>-url">Profile link <span class="muted">(optional if you add a username)</span></label>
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
                <?php endif; ?>
                <?php if ((int) $site['supports_username'] === 1): ?>
                <div class="form-group">
                    <label for="dating-<?= e($slug) ?>-username">Username <span class="muted">(optional if you add a link)</span></label>
                    <input type="text"
                           id="dating-<?= e($slug) ?>-username"
                           name="dating[<?= e($slug) ?>][username]"
                           value="<?= e($username) ?>"
                           maxlength="<?= (int) DATING_USERNAME_MAX_LEN ?>"
                           autocomplete="off"
                           spellcheck="false">
                </div>
                <?php endif; ?>
                <p class="muted messenger-platform-hint">
                    Links must be https and on <?= e(implode(', ', $hosts)) ?>.
                </p>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php
    profile_collapsible_section_end();
}

/**
 * Shown on a matched card for accepted matches only. Values are self-declared by the partner
 * and are not verified by Sandgroper Date.
 */
function render_match_partner_dating_links(int $partnerId): void
{
    $rows = dating_sites_visible_for_partner($partnerId);
    if ($rows === []) {
        return;
    }
    ?>
    <div class="dating-partner-links">
        <h4 class="dating-partner-links__title">Their dating profiles</h4>
        <p class="muted dating-partner-links__hint">
            Added by this member. Sandgroper Date has not verified these profiles. Open a profile to check
            photos, then come back here to share usernames.
        </p>
        <ul class="dating-partner-links__list">
            <?php foreach ($rows as $row): ?>
            <li>
                <span class="badge"><?= e($row['label']) ?></span>
                <?php if ($row['url'] !== null): ?>
                <a class="btn btn-secondary btn-sm" href="<?= e($row['url']) ?>" target="_blank" rel="noopener noreferrer">Open profile</a>
                <?php endif; ?>
                <?php if ($row['username'] !== null): ?>
                <span class="dating-partner-links__user"><?= e($row['username']) ?></span>
                <button type="button" class="copy-pill" data-copy-text="<?= e($row['username']) ?>"
                    aria-label="Copy <?= e($row['label']) ?> username" title="Copy username">
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>
                </button>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}
