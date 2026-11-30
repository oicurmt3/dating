<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/promo_articles.php';

$user = current_user();
$slug = trim((string) ($_GET['slug'] ?? ''));
$article = $slug !== '' ? promo_article($slug) : null;

if ($slug !== '' && $article === null) {
    flash_set('error', 'That article was not found.');
    redirect('articles.php');
}

$articles = promo_articles();
$next = $article !== null ? promo_article_next($article['slug']) : null;

$seoOverrides = [
    'robots' => 'index,follow',
    'canonical' => promo_article_canonical($article['slug'] ?? null),
    'og_type' => $article !== null ? 'article' : 'website',
];
if ($article !== null) {
    $seoOverrides['title'] = $article['title'] . ' — ' . seo_site_name();
    $seoOverrides['description'] = $article['description'];
}

ob_start();
?>
<?php if ($article === null): ?>
<div class="card article-index">
    <p class="article-kicker">Why us</p>
    <h1>A dating site that stays out of your way</h1>
    <p class="lead">Private. Free. Western Australia only. We cut to the chase: say what you are looking for and what you are not, and get a directory of matching profiles, with no weeks of small talk. No email, no phone number, no swipe deck, no in-app chat. You send a request, and if you both agree, you share WhatsApp or Signal usernames.</p>
    <div class="btn-row article-hero-actions">
        <a class="btn btn-primary" href="<?= e(APP_PATH) ?>/index.php">Create a free account</a>
        <a class="btn btn-secondary" href="<?= e(APP_PATH) ?>/faq.php">How it works</a>
    </div>

    <?= promo_compare_html() ?>

    <ol class="article-series">
        <?php foreach ($articles as $i => $item): ?>
        <li class="article-series-card">
            <span class="article-series-num" aria-hidden="true"><?= $i + 1 ?></span>
            <div>
                <h2><a href="<?= e(promo_article_url($item['slug'])) ?>"><?= e($item['title']) ?></a></h2>
                <p><?= e($item['teaser']) ?></p>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
</div>
<?php else: ?>
<article class="card article-page">
    <p class="article-kicker"><a href="<?= e(promo_article_url()) ?>">Why us</a></p>
    <h1><?= e($article['title']) ?></h1>
    <p class="lead"><?= e($article['teaser']) ?></p>
    <div class="article-body">
        <?= promo_article_body_html($article) ?>
    </div>
    <?= promo_article_cta_html() ?>
    <nav class="article-pager" aria-label="Article series">
        <a href="<?= e(promo_article_url()) ?>">All articles</a>
        <?php if ($next !== null): ?>
        <a href="<?= e(promo_article_url($next['slug'])) ?>">Next: <?= e($next['title']) ?></a>
        <?php endif; ?>
    </nav>
</article>
<?php endif; ?>
<?php
render_layout(
    $article['title'] ?? 'Why Sandgroper Date',
    ob_get_clean(),
    $user,
    $seoOverrides
);
