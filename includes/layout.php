<?php
declare(strict_types=1);

require_once __DIR__ . '/seo.php';

function layout_nav_active(string $href, string $currentScript): bool
{
    $base = basename($href);
    if ($base === 'matches.php') {
        return $currentScript === 'matches.php';
    }
    return $base === $currentScript;
}

function nav_activity_badge_count(int $userId): int
{
    if (!function_exists('user_activity_counts')) {
        return 0;
    }
    $counts = user_activity_counts($userId);
    return $counts['incoming_requests']
        + ($counts['swap_pending'] ?? 0)
        + ($counts['swap_action'] ?? 0)
        + $counts['swap_open'];
}

function render_header(string $title, ?array $user = null, ?array $seoOverrides = null): void
{
    $flash = flash_get();
    $currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $isAdminArea = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/');
    $navBadge = $user ? nav_activity_badge_count((int) $user['id']) : 0;
    $seoMeta = seo_resolve($title, $seoOverrides);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-path" content="<?= e(APP_PATH) ?>">
    <meta name="display-name-min" content="<?= (int) DISPLAY_NAME_MIN_LEN ?>">
    <meta name="display-name-max" content="<?= (int) DISPLAY_NAME_MAX_LEN ?>">
    <?php if (defined('FACEBOOK_DOMAIN_VERIFICATION') && FACEBOOK_DOMAIN_VERIFICATION !== ''): ?>
    <meta name="facebook-domain-verification" content="<?= e(FACEBOOK_DOMAIN_VERIFICATION) ?>">
    <?php endif; ?>
    <?php seo_render_head($seoMeta); ?>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap">
    <link rel="stylesheet" href="<?= e(APP_PATH) ?>/assets/style.css?v=<?= e(ASSET_VERSION) ?>">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <div class="header-brand">
                <a class="logo" href="<?= e(APP_PATH) ?>/<?= $user ? 'directory.php' : 'index.php' ?>">
                    Sandgroper <span class="logo-accent">Date</span>
                </a>
                <?php if ($user): ?>
                <span class="header-page-title"><?= e($title) ?></span>
                <?php endif; ?>
            </div>
            <?php if ($user): ?>
            <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="main-nav" aria-label="Open menu">
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
            </button>
            <nav class="main-nav" id="main-nav" aria-label="Main">
                <a href="<?= e(APP_PATH) ?>/directory.php"<?= layout_nav_active(APP_PATH . '/directory.php', $currentScript) ? ' class="active" aria-current="page"' : '' ?>>Directory</a>
                <a href="<?= e(APP_PATH) ?>/matches.php"<?= layout_nav_active(APP_PATH . '/matches.php', $currentScript) ? ' class="active" aria-current="page"' : '' ?>>Dashboard<?php if ($navBadge > 0): ?> <span class="nav-badge"><?= $navBadge ?></span><?php endif; ?></a>
                <a href="<?= e(APP_PATH) ?>/profile.php"<?= layout_nav_active(APP_PATH . '/profile.php', $currentScript) ? ' class="active" aria-current="page"' : '' ?>>Profile</a>
                <a href="<?= e(APP_PATH) ?>/faq.php"<?= layout_nav_active(APP_PATH . '/faq.php', $currentScript) ? ' class="active" aria-current="page"' : '' ?>>Help</a>
                <?php if ((int) $user['is_admin']): ?>
                <a href="<?= e(APP_PATH) ?>/admin/index.php"<?= $isAdminArea ? ' class="active" aria-current="page"' : '' ?>>Admin</a>
                <?php endif; ?>
                <a href="<?= e(APP_PATH) ?>/logout.php" class="nav-logout">Logout</a>
            </nav>
            <?php else: ?>
            <nav class="main-nav main-nav--guest" aria-label="Main">
                <?php $joinActive = in_array($currentScript, ['index.php', 'register.php'], true); ?>
                <a href="<?= e(APP_PATH) ?>/index.php"<?= $joinActive ? ' class="active" aria-current="page"' : '' ?>>Join</a>
            </nav>
            <?php endif; ?>
        </div>
    </header>
    <?php if ($user && function_exists('impersonation_active') && impersonation_active()): ?>
    <div class="impersonation-bar" role="status">
        <div class="container impersonation-bar__inner">
            <span>Admin view: acting as <strong><?= e((string) ($user['username'] ?? '')) ?></strong></span>
            <form method="post" action="<?= e(APP_PATH) ?>/impersonate.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="stop">
                <button type="submit" class="btn btn-secondary btn-sm">Switch back to admin</button>
            </form>
        </div>
    </div>
    <?php endif; ?>
    <main class="container main-content">
        <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
    <?php
}

function render_footer(?array $extraScripts = null): void
{
    if ($extraScripts === null && isset($GLOBALS['layout_extra_scripts']) && is_array($GLOBALS['layout_extra_scripts'])) {
        $extraScripts = $GLOBALS['layout_extra_scripts'];
    }
    ?>
    </main>
    <footer class="site-footer">
        <div class="container footer-links">
            <a href="<?= e(APP_PATH) ?>/articles.php">Why us</a>
            <a href="<?= e(APP_PATH) ?>/faq.php">FAQ</a>
            <a href="<?= e(APP_PATH) ?>/terms.php">Terms</a>
            <a href="<?= e(APP_PATH) ?>/privacy.php">Privacy</a>
        </div>
    </footer>
    <?php
    if (is_array($extraScripts)) {
        foreach ($extraScripts as $script) {
            $script = ltrim((string) $script, '/');
            ?>
    <script src="<?= e(APP_PATH) ?>/<?= e($script) ?>?v=<?= e(ASSET_VERSION) ?>"></script>
            <?php
        }
    }
    ?>
    <script src="<?= e(APP_PATH) ?>/assets/script.js?v=<?= e(ASSET_VERSION) ?>"></script>
</body>
</html>
    <?php
}

function render_layout(
    string $title,
    string $content,
    ?array $user = null,
    ?array $seoOverrides = null,
    ?array $extraScripts = null
): void {
    render_header($title, $user, $seoOverrides);
    echo $content;
    render_footer($extraScripts);
}
