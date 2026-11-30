<?php
declare(strict_types=1);

/** @return list<string> */
function promo_pros(): array
{
    return [
        'Free. No subscription and no paid upgrades.',
        'Direct and to the point: you say what you are looking for and what you are not, and get a directory of matching profiles.',
        'No weeks of "what are you looking for?" chatting. Your rules are on your profile from the start.',
        'Your rules work: Essential and Deal breaker choices, age range and distance hide people who do not fit.',
        'No swipe deck and no hidden match score. You browse, choose and send a request.',
        'No email address and no phone number. Your display name is not your real name.',
        'No in-app chat. You talk on WhatsApp or Signal, with end-to-end encryption, disappearing messages, blocking and deleting messages.',
        'Shared usernames are encrypted and deleted when you unmatch.',
        'Made for Western Australia: real WA towns and real distances.',
        'Quick to join with a passkey, and sessions time out after 30 minutes idle.',
    ];
}

/** @return list<string> */
function promo_other_apps_cons(): array
{
    return [
        'Keep you swiping for hours while an algorithm decides who you see.',
        'Hide behind match scores and rankings, so your preferences are only hints.',
        'Ask for your email address or phone number, which can be used for marketing and can leak in a data breach.',
        'Leave you in weeks of small talk before you find out you are looking for different things.',
        'Run chat inside the app, where messages are usually not end-to-end encrypted, so the company can read them and a breach can expose them.',
        'Put basic features behind a subscription.',
        'Are built for everywhere, so a small community like Western Australia is an afterthought.',
    ];
}

/** Two-column pros / cons block for the Why us page. */
function promo_compare_html(): string
{
    $html = '<div class="article-compare">';
    $html .= '<section class="article-compare-col article-compare-pros"><h2>Sandgroper Date</h2><ul>';
    foreach (promo_pros() as $line) {
        $html .= '<li>' . e($line) . '</li>';
    }
    $html .= '</ul></section>';
    $html .= '<section class="article-compare-col article-compare-cons"><h2>Many other dating apps</h2><ul>';
    foreach (promo_other_apps_cons() as $line) {
        $html .= '<li>' . e($line) . '</li>';
    }
    $html .= '</ul></section></div>';
    return $html;
}
/** @return list<array{slug:string,title:string,teaser:string,description:string,body:string}> */
function promo_articles(): array
{
    return [
        [
            'slug' => 'not-a-swipe-app',
            'title' => 'Not another swipe app',
            'teaser' => 'Browse real people in WA. No endless swiping. No mystery “match score”.',
            'description' => 'Sandgroper Date is a private WA dating list — not a swipe game. You browse, you choose, you send a request.',
            'body' => <<<'HTML'
<p>Most dating apps want you to swipe for hours. A photo flashes past. You tap. Then another. Then another. You never really know why someone appeared — or why they vanished.</p>
<p>Sandgroper Date works the other way around. You open a <strong>Directory</strong> of people who already fit your basics. You read their traits. You send a request if you are interested. They accept or decline. That is it.</p>
<p>There is <strong>no match percentage</strong> and no “best match” ranking. The list is sorted by who has been on recently, who just joined, or who lives nearest. You stay in charge.</p>
<p>Many apps are built to keep you swiping, with an algorithm deciding who you see next. Here there is no deck and no hidden ranking. You also skip the weeks of &quot;what are you looking for?&quot; chat: your rules are on your profile from the start, so the Directory only shows people who fit.</p>
<p>If you are tired of the game, this is a quieter way to meet someone in Western Australia.</p>
HTML,
        ],
        [
            'slug' => 'no-email-no-phone',
            'title' => 'No email. No phone number. On purpose.',
            'teaser' => 'We never ask for your email or mobile (most dating apps use/sell your email address to marketing companies to flood you with spam emails). Your display name is not your real name.',
            'description' => 'Sandgroper Date never collects email or phone numbers. Sign in with Google, Facebook, or a passkey — we only store anonymous provider IDs.',
            'body' => <<<'HTML'
<p>We do not want your email. We do not want your mobile number. Those are the two easiest ways to track someone — so we left them out.</p>
<p>Many dating apps ask for your email address or phone number at sign-up. That gives them a way to market to you, and a data breach can leak it. We never collect either, so there is nothing to sell, spam or leak.</p>
<p>You sign in with <strong>Google</strong>, <strong>Facebook</strong>, or a <strong>passkey</strong> (Face ID, fingerprint, or your device screen lock). We do not store your real name or email from those providers — only an anonymous sign-in ID.</p>
<p>You choose a unique <strong>display name</strong> for your public profile (not your real name). That is what other members see on cards in the Directory.</p>
<p><strong>Fair warning:</strong> there is no password reset and no email recovery. If you lose every linked sign-in method, your account cannot be recovered — link a spare passkey or a second provider while you still can.</p>
HTML,
        ],
        [
            'slug' => 'you-set-the-rules',
            'title' => 'You set the rules. We hide the rest.',
            'teaser' => 'Must-haves and deal breakers actually work. Prefer something? We highlight it — we do not hide people for it.',
            'description' => 'On Sandgroper Date, Essential and Deal breaker choices hide people from your Directory. Prefer and Prefer not only colour the highlights.',
            'body' => <<<'HTML'
<p>On most apps, your “preferences” are a hint. The algorithm still shows whoever it wants.</p>
<p>Here, each trait has two sides on one row:</p>
<ul>
<li><strong>Me</strong> — tap what describes you (non-smoker, wants kids, loves hiking…).</li>
<li><strong>My match</strong> — tap through colours:
    <strong>No preference</strong> (grey) →
    <strong>Prefer</strong> (blue) →
    <strong>Essential</strong> (green) →
    <strong>Prefer not</strong> (amber) →
    <strong>Deal breaker</strong> (red).</li>
</ul>
<p>Green and red <strong>change who you see</strong>. If you mark Essential “Non-smoker”, smokers do not appear. If you mark Deal breaker on “Regular smoker”, those profiles stay out of your list.</p>
<p>Blue and amber are gentler. They add little number chips on cards and colour their traits when you tap <strong>Show details</strong>. They do not hide anyone. Grey means “I don’t mind.”</p>
<p>You also set an <strong>age range</strong> and a <strong>maximum distance</strong>. People outside those stay hidden. No surprises. No “the app thought you’d like this.”</p>
HTML,
        ],
        [
            'slug' => 'chat-on-your-terms',
            'title' => 'Chat on WhatsApp or Signal — not here',
            'teaser' => 'No inbox to babysit. When you both agree, you share usernames until you unmatch, then we delete them.',
            'description' => 'Sandgroper Date has no in-app chat. Matched members share encrypted WhatsApp or Signal usernames, then talk on apps they already use.',
            'body' => <<<'HTML'
<p>We are not trying to keep you scrolling in a chat box. When two people match and both feel ready, they <strong>share WhatsApp or Signal usernames</strong>.</p>
<p>Messages inside a dating app are usually not end-to-end encrypted, so the company can read them, and a hacker who breaks into the site can get at them too. WhatsApp and Signal are used by billions of people and offer end-to-end encryption, disappearing messages, blocking and deleting messages. Signal also lets you use an anonymous username instead of a phone number.</p>
<p>How it works:</p>
<ol>
<li>You match with someone.</li>
<li>Either of you shares a WhatsApp or Signal username (phone numbers and emails are rejected). You can read theirs without sharing your own.</li>
<li>Shared usernames stay visible until you <strong>unmatch</strong>, then they are deleted.</li>
<li>To see theirs, you <strong>confirm it is you</strong> with your passkey or linked Google/Facebook account, then tap <strong>Reveal username</strong>.</li>
</ol>
<p>You can save those usernames on your Profile (encrypted) so they pre-fill when you share. Or leave them blank and type them only when you are ready.</p>
<p>Talk where you already feel comfortable. We just help you get there.</p>
HTML,
        ],
        [
            'slug' => 'made-for-wa',
            'title' => 'Made for Western Australia',
            'teaser' => 'Real WA towns. Real distances. Not “someone 800 km away who looks nearby.”',
            'description' => 'Sandgroper Date is built for Western Australia. Towns come from official WA locality lists, and distance is based on those places.',
            'body' => <<<'HTML'
<p>This is not a global app with a Perth sticker on it. Towns must be a <strong>real WA locality</strong> — the official gazetted list, not a free-typed suburb that might not exist.</p>
<p>Search the list, or tap <strong>Use my location</strong> and we match you to the nearest town. Distance on cards is a straight-line kilometre figure from those towns. Your slider can stay tight around home, or stretch a long way if you are open to it.</p>
<p>The Directory default is people who have been <strong>active recently</strong> — useful in a smaller community. Switch to <strong>New</strong> or <strong>Nearest</strong> whenever you like.</p>
<p>Global dating apps are built for everywhere, so a small place like WA is an afterthought. Here every profile is local.</p>
<p>If you live in WA and want to meet someone who actually lives here too, you are in the right place.</p>
HTML,
        ],
        [
            'slug' => 'ready-to-join',
            'title' => 'Ready in a few minutes',
            'teaser' => 'Sign in, pick a display name, complete your profile. Then open the Directory.',
            'description' => 'Join Sandgroper Date: sign in with Google, Facebook, or a passkey, choose a display name, fill Me and Match, then browse the Directory.',
            'body' => <<<'HTML'
<p>You do not need a photo marathon or a week of setup. A first pass looks like this:</p>
<ol>
<li><strong>Join</strong> — sign in with Google, Facebook, or create an account with a passkey on the welcome page.</li>
<li><strong>Pick a display name</strong> — a unique public profile name (not your real name).</li>
<li><strong>Complete your profile</strong> — your WA town, gender, who you are looking for, then Me / Match traits. Pick at least one interest. Set age and distance.</li>
<li><strong>Browse the Directory</strong> — send a request when someone looks right.</li>
</ol>
<p>Many apps put basic features behind a subscription. Sandgroper Date is free, with no paid upgrades.</p>
<p>Leave most match buttons on grey. Only turn green, red, blue, or amber where it truly matters. You can edit everything later on Profile.</p>
<p>Sessions time out after <strong>30 minutes</strong> of sitting idle — another privacy habit, not a punishment. Save before you walk away from Profile.</p>
<p>Questions? The <a href="FAQ_HREF">FAQ</a> has the nuts and bolts. If you are ready, create an account and see who is already here.</p>
HTML,
        ],
    ];
}

/** @return array{slug:string,title:string,teaser:string,description:string,body:string}|null */
function promo_article(string $slug): ?array
{
    foreach (promo_articles() as $article) {
        if ($article['slug'] === $slug) {
            return $article;
        }
    }
    return null;
}

function promo_article_url(?string $slug = null): string
{
    $path = APP_PATH . '/articles.php';
    if ($slug !== null && $slug !== '') {
        $path .= '?slug=' . rawurlencode($slug);
    }
    return $path;
}

function promo_article_canonical(?string $slug = null): string
{
    $base = site_base_url();
    if ($base === '') {
        return '';
    }
    $url = $base . '/articles.php';
    if ($slug !== null && $slug !== '') {
        $url .= '?slug=' . rawurlencode($slug);
    }
    return $url;
}

/** @return array{slug:string,title:string}|null */
function promo_article_next(string $slug): ?array
{
    $list = promo_articles();
    foreach ($list as $i => $article) {
        if ($article['slug'] === $slug && isset($list[$i + 1])) {
            return ['slug' => $list[$i + 1]['slug'], 'title' => $list[$i + 1]['title']];
        }
    }
    return null;
}

function promo_article_cta_html(): string
{
    return '<div class="article-cta">'
        . '<p><strong>Ready to try a quieter way to meet someone in WA?</strong></p>'
        . '<div class="btn-row">'
        . '<a class="btn btn-primary" href="' . e(APP_PATH) . '/index.php">Create a free account</a>'
        . '<a class="btn btn-secondary" href="' . e(APP_PATH) . '/faq.php">Read the FAQ</a>'
        . '</div>'
        . '</div>';
}

function promo_article_body_html(array $article): string
{
    $body = (string) ($article['body'] ?? '');
    $body = str_replace('FAQ_HREF', e(APP_PATH) . '/faq.php', $body);
    return $body;
}
