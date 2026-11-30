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
    <div class="field-group option-field-group field-group--collapsible" id="<?= e($groupId) ?>"
        data-field="<?= e($field) ?>"<?= $limit > 0 ? ' data-max="' . $limit . '"' : '' ?>>
        <button type="button" class="field-label-row field-label-toggle"
            aria-expanded="false"
            aria-controls="<?= e($groupId) ?>-body">
            <span class="field-label">
                <?= e(profile_field_label($field)) ?>
                <?php if ($limit > 0): ?>
                <span class="chip-limit-hint muted">(max <?= $limit ?>)</span>
                <span class="chip-counter muted" data-self-counter="<?= e($field) ?>">
                    <?= count($selfValues) ?>/<?= $limit ?>
                </span>
                <?php endif; ?>
            </span>
            <span class="material-symbols-outlined field-label-toggle-icon" aria-hidden="true">expand_more</span>
            <span class="sr-only">Open</span>
        </button>
        <div class="field-group-body" id="<?= e($groupId) ?>-body">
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
    <details class="advanced-section">
        <summary class="advanced-toggle">
            <span class="field-label">Add more detail</span>
            <span class="material-symbols-outlined advanced-toggle-icon" aria-hidden="true">expand_more</span>
        </summary>
        <div class="advanced-fields">
            <?php foreach ($fields as $field):
                render_profile_field_group($field, $user, $matchPrefs, $showMatch);
            endforeach; ?>
        </div>
    </details>
    <?php
}

function render_profile_match_legend(): void
{
    ?>
    <p class="match-legend profile-pref-divider-note">
        <strong>Me</strong> = describes you.<br>
        <strong>Match</strong> = what you prefer in your match.
        Button cycles:
        <span class="match-legend-ignore">No preference</span> →
        <span class="match-legend-prefer">Prefer</span> →
        <span class="match-legend-hard">Essential</span> →
        <span class="match-legend-prefer-not">Prefer not</span> →
        <span class="match-legend-never">Deal breaker</span>.
    </p>
    <div class="match-cycle-demo" data-match-cycle-demo>
        <span class="match-cycle-demo-label">My match example</span>
        <span class="match-cycle-demo-stage">
            <button type="button"
                class="match-cycle-btn match-ignore match-cycle-demo-btn"
                data-mode="ignore"
                tabindex="-1"
                aria-hidden="true">No preference</button>
            <span class="match-cycle-demo-finger material-symbols-outlined" aria-hidden="true">touch_app</span>
        </span>
    </div>
    <p class="profile-fields-hint">Choose all the options that apply to you and your match preferences below.</p>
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
        <hr class="profile-pref-divider">
        <?php render_profile_match_legend(); ?>
    </div>
    <?php
}

function render_pref_tally_chips(array $tally): void
{
    $items = [
        'hard' => ['class' => 'pref-tally-hard', 'label' => 'Essential matches'],
        'prefer' => ['class' => 'pref-tally-prefer', 'label' => 'Prefer matches'],
        'prefer_not' => ['class' => 'pref-tally-prefer-not', 'label' => 'Prefer not matches'],
    ];
    foreach ($items as $key => $meta) {
        $count = (int) ($tally[$key] ?? 0);
        if ($count <= 0) {
            continue;
        }
        echo '<span class="pref-tally-chip ' . e($meta['class']) . '" title="' . e($meta['label']) . '" aria-label="' . e($count . ' ' . $meta['label']) . '">' . $count . '</span>';
    }
}

function directory_pref_tally_has_any(array $tally): bool
{
    return ($tally['hard'] ?? 0) > 0
        || ($tally['prefer'] ?? 0) > 0
        || ($tally['prefer_not'] ?? 0) > 0;
}

function render_directory_card_meta(array $u, bool $preview = false): void
{
    $ageGender = (int) ($u['age'] ?? 0) . (($u['gender'] ?? '') === 'female' ? 'F' : 'M');
    $suburb = (string) ($u['suburb'] ?? '');
    $location = e($suburb);
    if (!$preview) {
        $km = $u['distance_km'] ?? null;
        if ($km !== null) {
            $location .= ' (' . e(format_distance_km($km)) . ')';
        }
    }
    $tally = $u['pref_tally'] ?? ['hard' => 0, 'prefer' => 0, 'prefer_not' => 0];
    ?>
    <div class="meta user-card-meta">
        <?= e($ageGender) ?> · <?= $location ?><?php if (directory_pref_tally_has_any($tally)): ?> · <span class="user-card-tally"><?php
            render_pref_tally_chips($tally);
        ?></span><?php endif; ?>
    </div>
    <?php
}

/**
 * @param array<string, array<string, string>>|null $viewerMatchPrefs
 */
function directory_user_card_prepare(array $u, ?array $viewerMatchPrefs): array
{
    if (!is_array($viewerMatchPrefs)) {
        return $u;
    }
    if (!isset($u['pref_tally'])) {
        $u['pref_tally'] = directory_pref_tally($u, $viewerMatchPrefs);
    }
    return $u;
}

function render_public_profile_field_value_html(array $candidate, array $viewer, string $field): string
{
    $matchPrefs = $viewer['match_options'] ?? [];
    if ($matchPrefs === [] && (int) ($viewer['id'] ?? 0) > 0) {
        $matchPrefs = profile_load_match_option_prefs((int) $viewer['id']);
    }
    $parts = [];
    foreach (profile_public_self_slugs($candidate, $field) as $slug) {
        $chipClass = directory_option_chip_class($matchPrefs, $field, $slug);
        $class = 'profile-public-option' . ($chipClass !== null ? ' ' . $chipClass : '');
        $parts[] = '<span class="' . e($class) . '">' . e(profile_option_label($field, $slug)) . '</span>';
    }
    return implode(', ', $parts);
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
        <summary class="advanced-toggle profile-public-advanced-summary">
            <span class="profile-expand-row">
                <span class="profile-expand-text muted">More detail</span>
                <span class="profile-expand-icon-btn" aria-hidden="true">
                    <span class="profile-expand-icon profile-expand-icon--open material-symbols-outlined">expand_more</span>
                    <span class="profile-expand-icon profile-expand-icon--close material-symbols-outlined">expand_less</span>
                </span>
            </span>
        </summary>
        <dl class="detail-list profile-public-fields">
            <?php render_public_profile_field_rows($advanced, $candidate, $viewer); ?>
        </dl>
    </details>
    <?php endif;

    $datingPillCount = render_dating_profile_pills((int) ($candidate['id'] ?? 0));

    if (!$hasCore && !$hasAdvanced && $datingPillCount === 0): ?>
    <p class="muted profile-public-empty">No profile details to show yet.</p>
    <?php endif;
}

function render_profile_expand_trigger(array $user, bool $preview = false): void
{
    $userId = (int) ($user['id'] ?? 0);
    $teaser = 'Show details';
    if ($preview && !profile_public_display_has_any($user)) {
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
            <span class="profile-expand-icon-btn" aria-hidden="true">
                <span class="profile-expand-icon profile-expand-icon--open material-symbols-outlined">expand_more</span>
                <span class="profile-expand-icon profile-expand-icon--close material-symbols-outlined">expand_less</span>
            </span>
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
 * @param array{preview?: bool, sort?: string, filter?: string} $options
 */
function render_directory_user_card(array $u, array $options = []): void
{
    $preview = (bool) ($options['preview'] ?? false);
    $sort = (string) ($options['sort'] ?? 'active');
    $filter = directory_normalize_filter((string) ($options['filter'] ?? 'none'));
    $dealBreakerView = $filter === 'deal_breaker';
    $viewerMatchPrefs = $options['viewer_match_prefs'] ?? null;
    if (is_array($viewerMatchPrefs)) {
        $u = directory_user_card_prepare($u, $viewerMatchPrefs);
    }
    $cardClass = 'card user-card' . ($preview ? ' user-card-preview' : '');
    $userId = (int) ($u['id'] ?? 0);
    ?>
    <div class="<?= e($cardClass) ?>" data-user-id="<?= $userId ?>">
        <div class="user-card-header">
            <h3><?= e($u['username']) ?></h3>
        </div>
        <?php render_directory_card_meta($u, $preview); ?>
        <?php render_profile_expand_trigger($u, $preview); ?>
        <?php if (!$preview): ?>
        <?php
        $outgoingStatus = $u['outgoing_request_status'] ?? null;
        $requestPending = $outgoingStatus === 'pending';
        $requestAccepted = $outgoingStatus === 'accepted';
        $blockedByViewer = !empty($u['blocked_by_viewer']);
        ?>
        <div class="actions">
            <?php if ($blockedByViewer): ?>
            <?php elseif ($dealBreakerView): ?>
            <span class="btn btn-secondary btn-sm btn-state btn-state--disabled" aria-disabled="true" title="Hidden by your Deal breaker rules">Not available</span>
            <?php elseif ($requestPending): ?>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                <input type="hidden" name="action" value="remove_request">
                <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Remove your match with <?= e($u['username']) ?>? Usernames will no longer be shared.">Unmatch</button>
            </form>
            <?php elseif ($requestAccepted): ?>
            <span class="btn btn-success btn-sm btn-state btn-state--disabled" aria-disabled="true">Matched</span>
            <?php else: ?>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                <input type="hidden" name="action" value="request">
                <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="btn btn-primary btn-sm" data-confirm="Send a Match request to <?= e($u['username']) ?>? If you have WhatsApp or Signal on your profile, your usernames will be shared with <?= e($u['username']) ?> if they accept your match request.">Match</button>
            </form>
            <?php endif; ?>
            <?php if ($blockedByViewer): ?>
            <span class="btn btn-danger btn-sm btn-state btn-state--disabled" aria-disabled="true">Blocked</span>
            <?php else: ?>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input type="hidden" name="filter" value="<?= e($filter) ?>">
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

function profile_collapsible_section_begin(string $title, string $sectionKey, bool $open = false, string $extraSectionClass = ''): void
{
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($sectionKey));
    $slug = trim((string) $slug, '-') ?: 'section';
    $id = 'profile-section-' . $slug;
    $sectionClasses = 'profile-section profile-section--collapsible' . ($open ? ' is-open' : '');
    if ($extraSectionClass !== '') {
        $sectionClasses .= ' ' . $extraSectionClass;
    }
    ?>
    <section class="<?= e($sectionClasses) ?>" data-profile-section="<?= e($sectionKey) ?>">
        <div class="profile-section-head">
            <h2 class="section-title" id="<?= e($id) ?>-heading"><?= e($title) ?></h2>
            <button type="button" class="profile-section-toggle"
                aria-expanded="<?= $open ? 'true' : 'false' ?>"
                aria-controls="<?= e($id) ?>-body">
                <span class="material-symbols-outlined profile-section-toggle-icon" aria-hidden="true"><?= $open ? 'expand_less' : 'expand_more' ?></span>
                <span class="profile-section-toggle-label"><?= $open ? 'Close' : 'Open' ?></span>
            </button>
        </div>
        <div class="profile-section-body" id="<?= e($id) ?>-body">
    <?php
}

function profile_collapsible_section_end(): void
{
    ?>
        </div>
    </section>
    <?php
}

function render_public_profile_preview(array $user): void
{
    $matchPrefs = $user['match_options'] ?? [];
    if ($matchPrefs === [] && (int) ($user['id'] ?? 0) > 0) {
        $matchPrefs = profile_load_match_option_prefs((int) $user['id']);
    }
    profile_collapsible_section_begin('Public preview', 'public-preview', false, 'public-preview-section');
    ?>
        <p class="muted">How your profile looks to others. Tap <strong>Show details</strong> to expand.</p>
        <div class="public-preview-frame">
            <?php render_directory_user_card($user, [
                'preview' => true,
                'viewer_match_prefs' => $matchPrefs,
            ]); ?>
        </div>
    <?php
    profile_collapsible_section_end();
}
