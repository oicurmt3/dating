<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
$modernAuth = identity_table_ready();

ob_start();
?>
<div class="card">
    <h1>FAQ &amp; How to Use</h1>
    <p class="muted">A quick guide to Sandgroper Date — a private, no-email way to meet people. New here? Read <a href="<?= e(APP_PATH) ?>/articles.php">why this site is different</a>.</p>

    <div class="faq-section">
        <h2>What is this site?</h2>
        <p>Sandgroper Date is a free, secure and simple matching service. It cuts to the chase: you tell us what you are looking for and what you are <em>not</em> looking for, and we build a directory of profiles that match. No weeks of &quot;what are you looking for?&quot; chatting. You browse profiles and send requests, and when you are both ready, you share <strong>WhatsApp</strong> or <strong>Signal Messenger</strong> usernames so you can chat in apps built for private messaging.</p>
        <p>We do not offer in-app chat on purpose. <strong>WhatsApp</strong> and <strong>Signal</strong> are much more secure than messaging inside a small dating website. Messages sent inside a dating app are usually not end-to-end encrypted, so the company can read them, and a hacker who breaks into the site can get at them too. They use strong encryption, are used by billions of users, and offer disappearing messages, blocking and deleting messages. Signal also lets you use an anonymous username instead of a phone number. This site only helps you find a match and exchange usernames briefly; your conversation happens privately in the messenger app you choose, and you&apos;re in control of your messages.</p>
        <p>We never ask for your email or mobile (most dating apps use/sell your email address to marketing companies to flood you with spam emails). Your <strong>display name</strong> is not your real name. Messenger usernames are encrypted and deleted when you unmatch.</p>
    </div>

    <div class="faq-section">
        <h2>Getting started</h2>
        <ol>
            <li><strong>Join</strong> — sign in with <strong>Google</strong>, <strong>Facebook</strong>, or a <strong>passkey</strong> (Face ID, fingerprint, or your phone&apos;s screen lock). We do not store your real name or email from those providers — only an anonymous provider ID.</li>
            <li><strong>Pick a display name</strong> — choose a public profile name during setup (not your real name).</li>
            <li><strong>Complete your profile</strong> — one setup page: basics, <strong>Me</strong> traits, and <strong>Match</strong> preferences (age, distance, and optional filters).</li>
            <li><strong>Browse the Directory</strong> — profiles sorted by recent activity; switch to New or Nearest when you want.</li>
        </ol>
    </div>

    <div class="faq-section">
        <h2>How sign-in works</h2>
        <p>Day-to-day login is <strong>Google</strong>, <strong>Facebook</strong>, or your <strong>passkey</strong>. You can link more than one method under <strong>Profile → Login methods</strong> (keep at least one).</p>
        <p>The site may switch off <strong>Google and Facebook</strong> sign-up or sign-in at any time. <strong>Passkeys always work</strong>. When Google or Facebook sign-in is switched off, the welcome page shows a passkey option and hides their buttons behind a short link. We recommend adding a passkey under <strong>Profile → Login methods</strong>, especially if you only use Google or Facebook.</p>
        <p>There is <strong>no password reset</strong> and no email recovery. If you lose every linked sign-in method, <strong>your account cannot be recovered</strong> — add a spare passkey or a second provider while you still can.</p>
        <p>For sensitive actions (revealing a match&apos;s messenger username or deleting your account), you briefly <strong>confirm it&apos;s you</strong> with the same passkey or linked Google/Facebook account. That confirmation lasts about 15 minutes.</p>
    </div>

    <div class="faq-section">
        <h2>Your profile</h2>
        <p>Each profile option (e.g. Non-smoker, Fitness, Want children) has two controls on one row:</p>
        <ul>
            <li><strong>Me</strong> — tap to mark that option as describing you. You can turn on more than one option in the same group (e.g. several interests).</li>
            <li><strong>My match</strong> — a coloured button that cycles when tapped:
                <span class="match-legend-ignore">No preference</span> (grey) →
                <span class="match-legend-prefer">Prefer</span> (blue) →
                <span class="match-legend-hard">Essential</span> (green) →
                <span class="match-legend-prefer-not">Prefer not</span> (amber) →
                <span class="match-legend-never">Deal breaker</span> (red). Under the Match legend on your profile, a demo button cycles through these colours by itself once a second so you can see how it works.</li>
        </ul>
        <p><strong>What the match colours mean</strong></p>
        <ul>
            <li><strong>No preference</strong> — not used when finding or scoring matches (default).</li>
            <li><strong>Prefer</strong> — counts toward the blue tally chip when they have that trait (they still appear in your Directory).</li>
            <li><strong>Essential</strong> — they must have that trait or they won&apos;t appear in your Directory.</li>
            <li><strong>Prefer not</strong> — counts toward the amber tally chip when they have that trait (they still appear in your Directory).</li>
            <li><strong>Deal breaker</strong> — hide anyone who has that trait. On the same field you can combine <strong>Essential</strong> on one option and <strong>Deal breaker</strong> on another (e.g. must be non-smoker, never a regular smoker).</li>
        </ul>
        <p><strong>Profile setup (one page)</strong></p>
        <ul>
            <li><strong>Basics</strong> — display name, WA town, gender, and looking for.</li>
            <li><strong>About me &amp; match</strong> — each row has <strong>Me</strong> (describes you) and <strong>Match</strong> (what you want). Pick at least one <strong>interest</strong> (max 5).</li>
            <li><strong>Age &amp; distance</strong> — sliders at the top of the traits section; set match colours only where it matters (grey <strong>No preference</strong> is fine for the rest).</li>
        </ul>
        <p>After setup, edit everything anytime on <strong>Profile</strong>, including your display name (each name is unique among active members — if you change yours, someone else may take the old one). Optional fields (education, religion, pets, etc.) are under <strong>Add more detail</strong>. Manage sign-in under <strong>Profile → Login methods</strong>.</p>
        <p><strong>Age &amp; distance</strong> — the dual-thumb age slider hides people outside your min–max range. Distance hides people farther away than your max-distance slider. The distance slider uses an exponential scale (fine control from 5 km upward; up to 5000 km at the far end).</p>
        <p>Your town must be a <strong>WA locality</strong>. Search the list or tap <strong>Use my location</strong> — we use <a href="https://public-services.slip.wa.gov.au/public/rest/services/SLIP_Public_Services/Boundaries/MapServer/16" target="_blank" rel="noopener">WA SLIP Localities</a> to match GPS to the nearest gazetted town.</p>
    </div>

    <div class="faq-section">
        <h2>Directory &amp; matching</h2>
        <p>The Directory lists active members sorted by <strong>Active</strong> (recently online) by default. Use <strong>New</strong> for recently joined profiles or <strong>Nearest</strong> for distance.</p>
        <p>Who you see is filtered by <strong>hard rules</strong> (gender, age range, distance, your Essential and Deal breaker choices, and any site-defined field clashes). Each card shows small coloured <strong>number chips</strong>: green = Essential matches, blue = Prefer matches, amber = Prefer not matches (hidden when zero). Straight-line distance in km appears beside them.</p>
        <p>Tap <strong>Show details</strong> to expand their traits. Matching options you set are highlighted on their values: green Essential, blue Prefer, amber Prefer not. Tap <strong>Hide details</strong> to collapse.</p>
        <p>Tip: grey <strong>No preference</strong> on most rows is fine — only set <strong>Essential</strong>, <strong>Deal breaker</strong>, <strong>Prefer</strong>, or <strong>Prefer not</strong> where it matters.</p>
    </div>

    <div class="faq-section">
        <h2>How matching works</h2>
        <ol>
            <li>Find someone in the <strong>Directory</strong> and click <strong>Match</strong>.</li>
            <li>They see it under <strong>Matches → Requests</strong> and can Accept or Decline.</li>
            <li>When accepted, you both appear under <strong>Matches</strong>.</li>
            <li>Declined requests cannot be re-sent for 7 days.</li>
        </ol>
    </div>

    <div class="faq-section">
        <h2>Messenger usernames on your profile</h2>
        <p>We use <strong>WhatsApp</strong> or <strong>Signal Messenger</strong> for chatting because those apps are much more secure than this webapp — we never try to replace them with built-in messaging here.</p>
        <p>On <strong>Profile</strong> (and during setup) you can optionally save WhatsApp and/or Signal usernames encrypted on our server. This is for your convenience — they pre-fill when you share a username. You can leave them blank and only enter a username when you share instead.</p>
        <ul>
            <li><strong>WhatsApp</strong> — lowercase username only (e.g. <code>myname.smith</code>), 3–35 characters. Optional share link.</li>
            <li><strong>Signal</strong> — username like <code>nickname.01</code> (dot + two digits). Optional link from Signal → Settings → Username, e.g. <code>https://signal.me/#eu/…</code>.</li>
        </ul>
        <p><strong>Phone numbers and email addresses are never accepted.</strong> If save fails, check the error message and username format.</p>
    </div>

    <div class="faq-section">
        <h2>Sharing your messenger username</h2>
        <ol>
            <li>On the <strong>Matches</strong> tab, open a match card — the username panel is ready as soon as you are matched.</li>
            <li>Either of you can share a messenger username first — check <strong>WhatsApp</strong>, <strong>Signal</strong>, or <strong>both</strong>, enter each username, and optionally paste share links. Profile-saved usernames pre-fill when you tick an app.</li>
            <li>Their username is ready to reveal as soon as they share it. You do not have to share yours first, and they do not have to share theirs.</li>
            <li>Shared usernames stay available until you <strong>unmatch</strong>, then are deleted.</li>
            <?php if ($modernAuth): ?>
            <li>To see your match&apos;s username(s), <strong>confirm it&apos;s you</strong> with your passkey or linked Google/Facebook, then tap <strong>Reveal username</strong>. You see every app they shared (WhatsApp, Signal, or both).</li>
            <?php else: ?>
            <li>To see your match&apos;s username, enter your authenticator code — this confirms it is really you.</li>
            <?php endif; ?>
        </ol>
        <p>Share your username whenever you are ready — their username is readable as soon as they share it, without needing you to share first.</p>
    </div>

    <div class="faq-section">
        <h2>Invitation codes</h2>
        <p>When the administrator turns on invite-only sign-up, you need an invitation code from a member to create an account. Enter it on the welcome page, or open the link they send you and the code is filled in. Each code works once. Members who already have an account just sign in.</p>
        <p>After you join, you get your own code under <strong>Profile → Invite friends</strong>. <strong>Share invite</strong> opens your phone or browser share sheet with the code and the link. You can also copy the code or the link. After someone joins with it, you get a new code. Admins can see which member's code was used for each new account. Other members cannot.</p>
    </div>
    <div class="faq-section">
        <h2>Dating-site profile links</h2>
        <p>If you also use other dating sites, you can add your profile link for each one under <strong>Profile → Dating profiles</strong>. Tick a site and paste your profile link. The site list is managed by the administrator, and a link must be an <code>https://</code> address on that site.</p>
        <ul>
            <li><strong>How it looks</strong> — each site appears as a button labelled <strong>See my photos on</strong> under <strong>Show details</strong> (below <strong>More detail</strong>), on your match card, and in your own preview. Tapping a button opens your profile on that site in a new window so people can see your photos, then they can come back here to share messenger usernames.</li>
            <li><strong>Who sees them</strong> — other members who can view your profile. Only add profiles you are happy for them to see.</li>
            <li><strong>Viewers may need an account</strong> — the button opens the other site, not ours. Most sites only show profiles to people who have an account there and are logged in, so the page may ask them to sign in or join first.</li>
            <li><strong>Not verified</strong> — we do not check that a profile belongs to the person who added it. Treat it as a hint, not proof.</li>
            <li><strong>Private storage</strong> — links are stored encrypted and deleted if you delete your account. You can remove a link any time by unticking the site and saving. Photos stay on the other site; we never store or copy them.</li>
        </ul>
    </div>

    <div class="faq-section">
        <h2>Sessions</h2>
        <p>For security, you are logged out automatically after <strong>30 minutes</strong> of inactivity or 30 minutes from login, whichever comes first. Save your work on Profile before stepping away.</p>
    </div>

    <div class="faq-section">
        <h2>Blocking and reporting</h2>
        <p>From the Directory you can <strong>block</strong> someone (they disappear from your view). On <strong>Dashboard → Safety</strong> you can block or <strong>report</strong> by display name, see who you blocked, and <strong>unblock</strong> them.</p>
    </div>

    <div class="faq-section">
        <h2>Deleting your account</h2>
        <p>Go to <strong>Profile → Delete account</strong>.<?php if ($modernAuth): ?> You must confirm your identity under <strong>Login methods</strong> first.<?php endif; ?> This permanently removes your profile and matches.</p>
    </div>

    <div class="faq-section">
        <h2>Common questions</h2>
        <p><strong>Why is the Directory empty?</strong><br>
        No one is within your distance limit, someone fails an <strong>Essential</strong> or <strong>Deal breaker</strong> filter, profiles are incomplete, or you are the only user so far. Try widening age/distance or relaxing <strong>Essential</strong> / <strong>Deal breaker</strong> options on your profile.</p>
        <p><strong>Why can&apos;t I send a request?</strong><br>
        You may have hit the daily limit (10), been blocked, or the person declined you recently.</p>
        <p><strong>Why can&apos;t I see my match&apos;s username?</strong><br>
        They have not shared a username yet. Either of you can share first — you do not need to share yours.<?php if ($modernAuth): ?> Once they share, confirm your identity to reveal.<?php else: ?> Once they share, enter your authenticator code to reveal.<?php endif; ?> Shares stay available until either of you unmatches.</p>
        <p><strong>Why didn&apos;t my messenger usernames save on Profile?</strong><br>
        The server may need a database upgrade (<code>user_messenger_handles</code> table). You will see an error or red notice on Profile if storage is not set up. Also check username format (WhatsApp lowercase; Signal must end with <code>.01</code> style digits) and that optional share links are valid.</p>
        <p><strong>Is my data private?</strong><br>
        See our <a href="<?= e(APP_PATH) ?>/privacy.php">Privacy</a> and <a href="<?= e(APP_PATH) ?>/terms.php">Terms</a>. We collect minimal information and never store email from sign-in providers.</p>
    </div>

    <?php if (!$user): ?>
    <p style="margin-top:1.5rem">
        <a href="<?= e(APP_PATH) ?>/index.php" class="btn btn-primary">Create account</a>
        <a href="<?= e(APP_PATH) ?>/articles.php" class="btn btn-secondary">Why us</a>
        <a href="<?= e(APP_PATH) ?>/index.php" class="btn btn-secondary">Log in</a>
    </p>
    <?php endif; ?>
</div>
<?php
render_layout('FAQ', ob_get_clean(), $user);
