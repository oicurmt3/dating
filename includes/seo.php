<?php
declare(strict_types=1);

function seo_site_name(): string
{
    return 'Sandgroper Date';
}

function site_base_url(): string
{
    if (!defined('SITE_BASE_URL') || SITE_BASE_URL === '') {
        return '';
    }

    return rtrim((string) SITE_BASE_URL, '/');
}

function seo_current_script(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
}

function seo_is_admin_area(): bool
{
    return str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/');
}

function seo_is_public_page(string $script): bool
{
    return in_array($script, ['index.php', 'register.php', 'faq.php', 'privacy.php', 'articles.php'], true);
}

/**
 * @return array<string, array{title: string, description: string, robots: string, canonical: bool}>
 */
function seo_page_registry(): array
{
    $site = seo_site_name();

    return [
        'index.php' => [
            'title' => $site . ' — Private WA Dating (No Email)',
            'description' => 'Log in to Sandgroper Date — a free, private Western Australian dating site with no email. Match by profile, connect via WhatsApp or Signal.',
            'robots' => 'index,follow',
            'canonical' => true,
        ],
        'register.php' => [
            'title' => 'Create Account — ' . $site,
            'description' => 'Register for Sandgroper Date without email. Set up an authenticator app, complete your profile, and browse matches in Western Australia.',
            'robots' => 'index,follow',
            'canonical' => true,
        ],
        'faq.php' => [
            'title' => 'FAQ & Help — ' . $site,
            'description' => 'How Sandgroper Date works: profiles, match preferences, Directory, username swap, authenticator app, and privacy — a guide for new members.',
            'robots' => 'index,follow',
            'canonical' => true,
        ],
        'privacy.php' => [
            'title' => 'Privacy Policy — ' . $site,
            'description' => 'Sandgroper Date privacy policy. Minimal data collection, no email, encrypted messenger swaps, and compliance with the Australian Privacy Act.',
            'robots' => 'index,follow',
            'canonical' => true,
        ],
        'articles.php' => [
            'title' => 'Why Sandgroper Date — ' . $site,
            'description' => 'A private Western Australian dating site: no email, no swiping, no in-app chat. You set must-haves, browse people who fit, then swap WhatsApp or Signal.',
            'robots' => 'index,follow',
            'canonical' => true,
        ],
    ];
}

function seo_canonical_url(): string
{
    $base = site_base_url();
    if ($base === '') {
        return '';
    }

    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $appPath = defined('APP_PATH') ? (string) APP_PATH : '';
    $relative = $script;

    if ($appPath !== '' && str_starts_with($script, $appPath)) {
        $relative = substr($script, strlen($appPath));
    }

    if ($relative === '' || $relative === '/') {
        return $base . '/';
    }

    if ($relative[0] !== '/') {
        $relative = '/' . $relative;
    }

    if ($relative === '/index.php') {
        return $base . '/';
    }

    return $base . $relative;
}

/**
 * @param array<string, mixed>|null $overrides
 * @return array{title: string, description: string, robots: string, canonical: string, og_type: string}
 */
function seo_resolve(string $pageTitle, ?array $overrides = null): array
{
    $script = seo_current_script();
    $registry = seo_page_registry();
    $site = seo_site_name();

    if (isset($registry[$script]) && !seo_is_admin_area()) {
        $meta = $registry[$script];
    } else {
        $meta = [
            'title' => trim($pageTitle) !== '' ? trim($pageTitle) . ' — ' . $site : $site,
            'description' => '',
            'robots' => 'noindex,nofollow',
            'canonical' => false,
        ];
    }

    if (seo_is_admin_area()) {
        $meta['robots'] = 'noindex,nofollow';
        $meta['canonical'] = false;
    }

    if ($overrides !== null) {
        foreach (['title', 'description', 'robots', 'canonical', 'og_type'] as $key) {
            if (array_key_exists($key, $overrides)) {
                $meta[$key] = $overrides[$key];
            }
        }
    }

    $canonical = '';
    if (is_string($meta['canonical'] ?? null) && $meta['canonical'] !== '') {
        $canonical = (string) $meta['canonical'];
    } elseif (!empty($meta['canonical'])) {
        $canonical = seo_canonical_url();
    }

    return [
        'title' => (string) ($meta['title'] ?? $site),
        'description' => (string) ($meta['description'] ?? ''),
        'robots' => (string) ($meta['robots'] ?? 'noindex,nofollow'),
        'canonical' => $canonical,
        'og_type' => (string) ($meta['og_type'] ?? 'website'),
    ];
}

/**
 * @param array{title: string, description: string, robots: string, canonical: string, og_type: string} $meta
 */
function seo_render_head(array $meta): void
{
    $title = $meta['title'];
    $description = $meta['description'];
    $robots = $meta['robots'];
    $canonical = $meta['canonical'];
    $ogType = $meta['og_type'];
    $siteName = seo_site_name();
    $ogUrl = $canonical !== '' ? $canonical : seo_canonical_url();

    ?>
    <title><?= e($title) ?></title>
    <meta name="robots" content="<?= e($robots) ?>">
    <?php if ($description !== ''): ?>
    <meta name="description" content="<?= e($description) ?>">
    <?php endif; ?>
    <?php if ($canonical !== ''): ?>
    <link rel="canonical" href="<?= e($canonical) ?>">
    <?php endif; ?>
    <meta property="og:title" content="<?= e($title) ?>">
    <?php if ($description !== ''): ?>
    <meta property="og:description" content="<?= e($description) ?>">
    <?php endif; ?>
    <meta property="og:type" content="<?= e($ogType) ?>">
    <?php if ($ogUrl !== ''): ?>
    <meta property="og:url" content="<?= e($ogUrl) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:locale" content="en_AU">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= e($title) ?>">
    <?php if ($description !== ''): ?>
    <meta name="twitter:description" content="<?= e($description) ?>">
    <?php endif; ?>
    <?php
    // Optional future share image: og:image pointing to APP_PATH/assets/og.png
}
