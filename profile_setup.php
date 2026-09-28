<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if (user_profile_is_complete($user)) {
    redirect('directory.php');
}

if (isset($_GET['step'])) {
    redirect('profile_setup.php');
}

$error = '';

function profile_setup_merge_post(array $setup, array $post): array
{
    $self = profile_parse_post_self_values($post);
    foreach ($self as $field => $values) {
        $setup['self'][$field] = $values;
    }
    $matchFromPost = profile_parse_post_match_options_if_present($post);
    if ($matchFromPost !== null) {
        $setup['match_mode'] = $matchFromPost;
    }
    $setup['messenger'] = user_messenger_from_post($post, user_messenger_empty_profile());
    return $setup;
}

function profile_setup_build_from_post(array $post, array $user): array
{
    $setup = profile_setup_merge_post([], $post);
    $setup['username'] = trim((string) ($post['username'] ?? ''));
    $setup['suburb'] = trim((string) ($post['suburb'] ?? ''));
    $setup['gender'] = $post['gender'] ?? $user['gender'];
    $setup['looking_for'] = $post['looking_for'] ?? $user['looking_for'];
    $setup['pref_age_min'] = (int) ($post['pref_age_min'] ?? $user['pref_age_min'] ?? 18);
    $setup['pref_age_max'] = (int) ($post['pref_age_max'] ?? $user['pref_age_max'] ?? 99);
    $setup['pref_distance_km'] = distance_clamp_km((int) ($post['pref_distance_km'] ?? $user['pref_distance_km'] ?? 50));
    return $setup;
}

function profile_setup_persist(array $setup): void
{
    $_SESSION['setup_data'] = $setup;
}

function profile_setup_append_messenger_post(array $post, array $setup): array
{
    $messengers = $setup['messenger'] ?? user_messenger_empty_profile();
    foreach (['whatsapp', 'signal'] as $platform) {
        $post['messenger_' . $platform . '_username'] = $messengers[$platform]['username'] ?? '';
        $post['messenger_' . $platform . '_link'] = $messengers[$platform]['link'] ?? '';
    }
    return $post;
}

function profile_setup_merged_user(array $user, array $setup): array
{
    $merged = $user;
    foreach ($setup['self'] ?? [] as $field => $values) {
        $merged[$field] = $values;
    }
    if (isset($setup['suburb'])) {
        $merged['suburb'] = $setup['suburb'];
    }
    if (isset($setup['gender'])) {
        $merged['gender'] = $setup['gender'];
    }
    if (isset($setup['looking_for'])) {
        $merged['looking_for'] = $setup['looking_for'];
    }
    if (isset($setup['pref_age_min'])) {
        $merged['pref_age_min'] = $setup['pref_age_min'];
    }
    if (isset($setup['pref_age_max'])) {
        $merged['pref_age_max'] = $setup['pref_age_max'];
    }
    if (isset($setup['pref_distance_km'])) {
        $merged['pref_distance_km'] = $setup['pref_distance_km'];
    }
    $matchPrefs = profile_load_match_option_prefs((int) $user['id']);
    if (isset($setup['match_mode']) && is_array($setup['match_mode'])) {
        foreach ($setup['match_mode'] as $field => $slugs) {
            if (!is_array($slugs)) {
                continue;
            }
            foreach ($slugs as $slug => $mode) {
                if (isset($matchPrefs[$field][$slug])) {
                    $matchPrefs[$field][$slug] = profile_sanitize_match_mode((string) $mode);
                }
            }
        }
    }
    $merged['match_options'] = $matchPrefs;
    return $merged;
}

function profile_setup_post_from_session(array $setup, array $user): array
{
    return [
        'age' => $user['age'],
        'suburb' => $setup['suburb'] ?? $user['suburb'],
        'gender' => $setup['gender'] ?? $user['gender'],
        'looking_for' => $setup['looking_for'] ?? $user['looking_for'],
        'pref_age_min' => $setup['pref_age_min'] ?? $user['pref_age_min'] ?? max(18, (int) $user['age'] - 10),
        'pref_age_max' => $setup['pref_age_max'] ?? $user['pref_age_max'] ?? min(99, (int) $user['age'] + 10),
        'pref_distance_km' => $setup['pref_distance_km'] ?? $user['pref_distance_km'] ?? 50,
        'self' => $setup['self'] ?? [],
        'match_mode' => $setup['match_mode'] ?? [],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'finish') {
        $setup = profile_setup_build_from_post($_POST, $user);

        if ($error === '' && ($setup['suburb'] === '' || !wa_suburb_valid($setup['suburb']))) {
            $error = 'Please select a valid WA town or suburb.';
            profile_setup_persist($setup);
        } elseif ($error === '' && count($setup['self']['interests'] ?? []) < 1) {
            $error = 'Pick at least 1 interest.';
            profile_setup_persist($setup);
        } elseif ($error === '') {
            $user = current_user() ?? $user;
            $post = profile_setup_append_messenger_post(profile_setup_post_from_session($setup, $user), $setup);
            $post['username'] = (string) ($setup['username'] ?? $user['username'] ?? '');
            $result = profile_save_full((int) $user['id'], $user, $post, true);
            if (!$result['ok']) {
                $error = implode(' ', $result['errors']);
                profile_setup_persist($setup);
            } elseif (($result['match_prefs_saved'] ?? true) === false) {
                $error = 'Profile saved but match preferences could not be stored. Ask the admin to run migration_profile_v3.sql, then try again.';
                profile_setup_persist($setup);
            } else {
                unset($_SESSION['setup_data'], $_SESSION['setup_step']);
                flash_set('success', 'Profile ready — here are your best matches.');
                redirect('directory.php');
            }
        }
    }
}

$setup = $_SESSION['setup_data'] ?? [];
$user = profile_attach_extras($user);
$merged = profile_setup_merged_user($user, $setup);
$matchPrefs = $merged['match_options'];

ob_start();
?>
<div class="card profile-wizard profile-wizard--single">
    <h1>Set up your profile</h1>
    <p class="muted">Tell us about yourself and what you prefer in a match. You can change everything later on Profile.</p>

    <?php if ($error): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="wizard-form profile-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="finish">
        <input type="hidden" name="match_options_json" value="">

        <section class="profile-section">
            <h2 class="section-title">Basics</h2>
            <div class="form-group">
                <label for="username">Display name</label>
                <input type="text" id="username" name="username" required
                    minlength="<?= (int) DISPLAY_NAME_MIN_LEN ?>" maxlength="<?= (int) DISPLAY_NAME_MAX_LEN ?>"
                    pattern="<?= e(display_name_html_pattern()) ?>" autocomplete="nickname" spellcheck="false"
                    title="<?= e(display_name_validation_message()) ?>"
                    value="<?= e($setup['username'] ?? (string) ($user['username'] ?? '')) ?>"
                    placeholder="e.g. SunnyPerth_42">
                <div class="display-name-hints">
                    <p>Your public profile name — not your real name. No spaces or hyphens; letters, numbers, and underscores only (<?= (int) DISPLAY_NAME_MIN_LEN ?>–<?= (int) DISPLAY_NAME_MAX_LEN ?> characters).</p>
                </div>
            </div>
            <div class="form-group suburb-field">
                <label for="suburb">Town / suburb (WA)</label>
                <div class="suburb-row">
                    <input type="search" id="suburb" name="suburb" list="wa-suburbs-list"
                        value="<?= e($merged['suburb'] ?? '') ?>" required autocomplete="off">
                    <button type="button" class="btn btn-secondary btn-sm" id="detect-suburb-btn"
                        data-api-url="<?= e(APP_PATH) ?>/nearest_suburb.php">Use my location</button>
                </div>
                <datalist id="wa-suburbs-list">
                    <?php foreach (wa_suburbs() as $sub): ?>
                    <option value="<?= e($sub) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <p class="muted suburb-gps-hint" id="suburb-gps-status"></p>
            </div>
            <div class="form-group">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                    <option value="male" <?= ($merged['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                    <option value="female" <?= ($merged['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                </select>
            </div>
            <div class="form-group">
                <label for="looking_for">Looking for</label>
                <select id="looking_for" name="looking_for">
                    <option value="male" <?= ($merged['looking_for'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                    <option value="female" <?= ($merged['looking_for'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                    <option value="any" <?= ($merged['looking_for'] ?? 'any') === 'any' ? 'selected' : '' ?>>Any</option>
                </select>
            </div>
        </section>

        <section class="profile-section">
            <h2 class="section-title">About me &amp; match preferences</h2>
            <?php render_match_sliders_section($merged); ?>
            <?php render_core_profile_fields($merged, $matchPrefs, true); ?>
        </section>

        <?php
        $setupMessengers = $setup['messenger'] ?? ($user['messenger'] ?? user_messenger_empty_profile());
        render_messenger_profile_fields($setupMessengers);
        ?>

        <div class="form-actions-sticky">
            <button type="submit" class="btn btn-primary btn-block-mobile">Save &amp; see matches</button>
        </div>
    </form>
</div>
<?php
render_layout('Profile setup', ob_get_clean(), $user);
