<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/distance.php';

function render_option_row(string $field, string $slug, string $label, bool $selfOn, string $matchMode, bool $showMatch = true): void
{
    $matchMode = profile_sanitize_match_mode($matchMode);
    $matchLabel = profile_match_mode_label($matchMode);
    ?>
    <div class="option-row" data-field="<?= e($field) ?>" data-slug="<?= e($slug) ?>">
        <span class="option-label"><?= e($label) ?></span>
        <div class="option-self">
            <button type="button"
                class="pill pill-toggle self-toggle<?= $selfOn ? ' pill-active' : '' ?>"
                data-field="<?= e($field) ?>"
                data-slug="<?= e($slug) ?>"
                aria-pressed="<?= $selfOn ? 'true' : 'false' ?>">
                Me
            </button>
        </div>
        <?php if ($showMatch): ?>
        <div class="match-cycle-wrap">
            <input type="hidden"
                name="match_mode[<?= e($field) ?>][<?= e($slug) ?>]"
                value="<?= e($matchMode) ?>"
                class="match-mode-input">
            <button type="button"
                class="match-cycle-btn match-<?= e($matchMode) ?>"
                data-mode="<?= e($matchMode) ?>"
                aria-label="Match preference: <?= e($matchLabel) ?> — click to change">
                <?= e($matchLabel) ?>
            </button>
        </div>
        <?php endif; ?>
    </div>
    <?php
}

function profile_field_allows_match_modes(string $field): bool
{
    $meta = profile_catalog_field($field);
    if ($meta === null) {
        return true;
    }
    return (int) ($meta['allow_match_modes'] ?? 1) === 1;
}

function render_profile_field_group(string $field, array $user, array $matchPrefs, bool $showMatch = true): void
{
    $options = profile_field_options($field);
    if ($options === []) {
        return;
    }
    $showMatch = $showMatch && profile_field_allows_match_modes($field);
    $selfValues = profile_self_values($user, $field);
    $selfFlip = array_flip($selfValues);
    $limit = profile_self_limits()[$field] ?? 0;
    $groupId = 'field-' . substr(md5($field), 0, 8);
    ?>
    <div class="field-group option-field-group" id="<?= e($groupId) ?>"
        data-field="<?= e($field) ?>"<?= $limit > 0 ? ' data-max="' . $limit . '"' : '' ?>>
        <div class="field-label-row">
            <span class="field-label">
                <?= e(profile_field_label($field)) ?>
                <?php if ($limit > 0): ?>
                <span class="chip-limit-hint muted">(max <?= $limit ?>)</span>
                <span class="chip-counter muted" data-self-counter="<?= e($field) ?>">
                    <?= count($selfValues) ?>/<?= $limit ?>
                </span>
                <?php endif; ?>
            </span>
        </div>
        <div class="tag-pills-hidden-inputs self-hidden-inputs" aria-hidden="true">
            <?php foreach ($selfValues as $slug): ?>
            <input type="hidden" name="self[<?= e($field) ?>][]" value="<?= e($slug) ?>">
            <?php endforeach; ?>
        </div>
        <?php if ($showMatch): ?>
        <div class="field-column-headers" aria-hidden="false">
            <span class="option-self-header muted">About me</span>
            <span class="match-cycle-header muted">My match</span>
        </div>
        <div class="option-row option-row-header">
            <span class="option-label muted">Option</span>
            <span class="option-self-header muted">About me</span>
            <span class="match-cycle-header muted">My match</span>
        </div>
        <?php endif; ?>
        <div class="option-rows">
            <?php foreach ($options as $slug => $label):
                render_option_row(
                    $field,
                    $slug,
                    $label,
                    isset($selfFlip[$slug]),
                    $matchPrefs[$field][$slug] ?? 'ignore',
                    $showMatch
                );
            endforeach; ?>
        </div>
    </div>
    <?php
}

function render_range_slider(string $field, int $minVal, int $maxVal, int $absMin = 18, int $absMax = 99): void
{
    if ($field === 'distance') {
        render_distance_slider($maxVal);
        return;
    }
    ?>
    <div class="field-group range-group" data-field="<?= e($field) ?>">
        <span class="field-label"><?= e(profile_field_label($field)) ?></span>
        <div class="dual-range" data-abs-min="<?= $absMin ?>" data-abs-max="<?= $absMax ?>">
            <div class="dual-range-track" aria-hidden="true">
                <div class="dual-range-fill"></div>
            </div>
            <input type="range" class="range-input dual-range-min" name="pref_age_min" id="pref_age_min"
                min="<?= $absMin ?>" max="<?= $absMax ?>" value="<?= $minVal ?>"
                aria-label="Minimum age">
            <input type="range" class="range-input dual-range-max" name="pref_age_max" id="pref_age_max"
                min="<?= $absMin ?>" max="<?= $absMax ?>" value="<?= $maxVal ?>"
                aria-label="Maximum age">
        </div>
        <p class="range-display muted">
            Min <span class="age-range-min-display"><?= $minVal ?></span>
            — Max <span class="age-range-max-display"><?= $maxVal ?></span> years
        </p>
    </div>
    <?php
}

function render_distance_slider(int $km): void
{
    $km = distance_clamp_km($km);
    $sliderPos = distance_km_to_slider($km);
    $steps = distance_slider_steps();
    ?>
    <div class="field-group range-group distance-exp-range" data-field="distance"
        data-distance-min="<?= (int) PREF_DISTANCE_MIN_KM ?>"
        data-distance-max="<?= (int) PREF_DISTANCE_MAX_KM ?>"
        data-distance-steps="<?= $steps ?>">
        <span class="field-label">Maximum distance</span>
        <input type="range" class="range-input distance-exp-slider" id="pref_distance_slider"
            min="0" max="<?= $steps ?>" step="1" value="<?= $sliderPos ?>"
            aria-label="Maximum distance"
            aria-valuemin="<?= (int) PREF_DISTANCE_MIN_KM ?>"
            aria-valuemax="<?= (int) PREF_DISTANCE_MAX_KM ?>"
            aria-valuenow="<?= $km ?>">
        <input type="hidden" name="pref_distance_km" id="pref_distance_km" value="<?= $km ?>">
        <p class="range-display muted"><span class="distance-range-display"><?= $km ?></span> km</p>
        <p class="muted distance-slider-hint">Fine control nearby; larger steps at long range (5–<?= (int) PREF_DISTANCE_MAX_KM ?> km).</p>
    </div>
    <?php
}

function render_core_profile_fields(array $user, array $matchPrefs, bool $showMatch = true): void
{
    foreach (profile_core_fields() as $field) {
        render_profile_field_group($field, $user, $matchPrefs, $showMatch);
    }
}

function render_advanced_profile_fields(array $user, array $matchPrefs, bool $collapsed = true, bool $showMatch = true): void
{
    $fields = profile_advanced_fields();
    if ($fields === []) {
        return;
    }
    ?>
    <details class="advanced-section"<?= $collapsed ? '' : ' open' ?>>
        <summary class="advanced-toggle">Add more detail</summary>
        <div class="advanced-fields">
            <?php foreach ($fields as $field):
                render_profile_field_group($field, $user, $matchPrefs, $showMatch);
            endforeach; ?>
        </div>
    </details>
    <?php
}

function render_match_sliders_section(array $user): void
{
    ?>
    <div class="pref-section match-sliders-section">
        <h3 class="section-title">Age &amp; distance</h3>
        <p class="muted">These always apply when finding matches.</p>
        <?php
        render_range_slider('age_range', (int) ($user['pref_age_min'] ?? 18), (int) ($user['pref_age_max'] ?? 99));
        render_distance_slider((int) ($user['pref_distance_km'] ?? 50));
        ?>
    </div>
    <?php
}

function render_match_badge(int $score): void
{
    $class = 'match-badge';
    if ($score >= 80) {
        $class .= ' match-high';
    } elseif ($score >= 60) {
        $class .= ' match-mid';
    } else {
        $class .= ' match-low';
    }
    echo '<span class="' . e($class) . '">' . $score . '% match</span>';
}

function render_distance_badge(?float $km): void
{
    echo '<span class="distance-badge">' . e(format_distance_km($km)) . '</span>';
}

function render_public_profile_field_value_html(array $candidate, array $viewer, string $field): string
{
    $parts = [];
    foreach (profile_public_self_slugs($candidate, $field) as $slug) {
        $parts[] = '<span class="profile-public-option">' . e(profile_option_label($field, $slug)) . '</span>';
    }
    return implode(', ', $parts);
}

function render_profile_match_summary_block(array $candidate, array $viewer): void
{
    if ((int) ($viewer['id'] ?? 0) === (int) ($candidate['id'] ?? 0)) {
        return;
    }
    $targetId = (int) ($candidate['id'] ?? 0);
    if ($targetId <= 0) {
        return;
    }
    ?>
    <div class="profile-summary-block">
        <button type="button"
            class="btn btn-secondary btn-sm profile-summary-btn"
            data-target-id="<?= $targetId ?>">
            Summary
        </button>
        <div class="profile-summary-result muted" aria-live="polite" hidden></div>
    </div>
    <?php
}

function render_public_profile_field_rows(array $fields, array $candidate, array $viewer): void
{
    foreach ($fields as $field) {
        if (profile_public_display_labels($candidate, $field) === []) {
            continue;
        }
        ?>
        <dt><?= e(profile_field_label($field)) ?></dt>
        <dd><?= render_public_profile_field_value_html($candidate, $viewer, $field) ?></dd>
        <?php
    }
}

function render_public_profile_expand_body(array $candidate, array $viewer): void
{
    render_profile_match_summary_block($candidate, $viewer);

    $core = profile_core_fields();
    $advanced = profile_advanced_fields();
    $hasCore = false;
    foreach ($core as $field) {
        if (profile_public_display_labels($candidate, $field) !== []) {
            $hasCore = true;
            break;
        }
    }
    if ($hasCore): ?>
    <dl class="detail-list profile-public-fields">
        <?php render_public_profile_field_rows($core, $candidate, $viewer); ?>
    </dl>
    <?php endif;

    $hasAdvanced = false;
    foreach ($advanced as $field) {
        if (profile_public_display_labels($candidate, $field) !== []) {
            $hasAdvanced = true;
            break;
        }
    }
    if ($hasAdvanced): ?>
    <details class="advanced-section profile-public-advanced">
        <summary class="advanced-toggle">More detail</summary>
        <dl class="detail-list profile-public-fields">
            <?php render_public_profile_field_rows($advanced, $candidate, $viewer); ?>
        </dl>
    </details>
    <?php endif;

    if (!$hasCore && !$hasAdvanced): ?>
    <p class="muted profile-public-empty">No profile details to show yet.</p>
    <?php endif;
}

function render_profile_expand_trigger(array $user, bool $preview = false): void
{
    $userId = (int) ($user['id'] ?? 0);
    $teaser = $preview ? '' : 'View profile';
    if ($preview && profile_public_display_has_any($user)) {
        $teaser = 'View profile';
    } elseif ($preview) {
        $teaser = 'No highlights yet — turn on Me toggles below.';
    }
    ?>
    <button type="button"
        class="profile-expand-trigger"
        data-user-id="<?= $userId ?>"
        aria-expanded="false"
        <?= $userId <= 0 ? ' disabled' : '' ?>>
        <span class="profile-expand-row">
            <span class="profile-expand-text muted"><?= $teaser !== '' ? e($teaser) : '' ?></span>
            <span class="profile-expand-icon profile-expand-icon--open material-symbols-outlined" aria-hidden="true">expand_more</span>
            <span class="profile-expand-icon profile-expand-icon--close material-symbols-outlined" aria-hidden="true">expand_less</span>
        </span>
    </button>
    <div class="user-card-expanded" hidden>
        <div class="user-card-expanded-body"></div>
    </div>
    <?php
}

function render_profile_card_preview_footer(array $user): void
{
    // Preview card has no footer controls.
}

function render_profile_highlights(array $user, bool $showEmptyHint = false, bool $showRegenerate = false): void
{
    // Legacy wrapper — directory/preview cards use render_profile_expand_trigger instead.
    render_profile_expand_trigger($user, $showEmptyHint || $showRegenerate);
}

/**
 * Directory listing card (or read-only public preview on profile page).
 *
 * @param array{preview?: bool, sort?: string} $options
 */
function render_directory_user_card(array $u, array $options = []): void
{
    $preview = (bool) ($options['preview'] ?? false);
    $sort = (string) ($options['sort'] ?? 'match');
    $cardClass = 'card user-card' . ($preview ? ' user-card-preview' : '');
    $userId = (int) ($u['id'] ?? 0);
    ?>
    <div class="<?= e($cardClass) ?>" data-user-id="<?= $userId ?>">
        <div class="user-card-header">
            <h3><?= e($u['username']) ?></h3>
            <?php if (!$preview): ?>
            <div class="user-card-badges">
                <?php if (profile_matching_enabled() && isset($u['match_score'])): ?>
                <?php render_match_badge((int) $u['match_score']); ?>
                <?php endif; ?>
                <?php render_distance_badge($u['distance_km'] ?? null); ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="meta"><?= (int) $u['age'] ?><?= e(($u['gender'] ?? '') === 'female' ? 'F' : 'M') ?> · <?= e($u['suburb']) ?></div>
        <?php render_profile_expand_trigger($u, $preview); ?>
        <?php if (!$preview): ?>
        <?php
        $requestSent = in_array($u['outgoing_request_status'] ?? null, ['pending', 'accepted'], true);
        $blockedByViewer = !empty($u['blocked_by_viewer']);
        ?>
        <div class="actions">
            <?php if ($blockedByViewer): ?>
            <?php elseif ($requestSent): ?>
            <span class="btn btn-success btn-sm btn-state btn-state--disabled" aria-disabled="true">Request sent</span>
            <?php else: ?>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input type="hidden" name="action" value="request">
                <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="btn btn-primary btn-sm" data-confirm="Send a request to <?= e($u['username']) ?>?">Send request</button>
            </form>
            <?php endif; ?>
            <?php if ($blockedByViewer): ?>
            <span class="btn btn-danger btn-sm btn-state btn-state--disabled" aria-disabled="true">Blocked</span>
            <?php else: ?>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input type="hidden" name="action" value="block">
                <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Block this user?">Block</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php
}

function render_public_profile_preview(array $user): void
{
    ?>
    <section class="profile-section public-preview-section">
        <h2 class="section-title">Public preview</h2>
        <p class="muted">How your profile looks to others. Tap <strong>View profile</strong> to expand traits. Others see a <strong>Summary</strong> button (not shown here) when they expand your card in the Directory.</p>
        <div class="public-preview-frame">
            <?php render_directory_user_card($user, ['preview' => true]); ?>
        </div>
    </section>
    <?php
}
