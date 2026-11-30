<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
$modernAuth = identity_table_ready();

ob_start();
?>
<div class="card legal-page">
    <h1>Terms of Service</h1>
    <p class="muted">Last updated: <?= e(date('j F Y')) ?>. By using Sandgroper Date you agree to these terms and our <a href="<?= e(APP_PATH) ?>/privacy.php">Privacy Policy</a>.</p>

    <h2>Who may use this service</h2>
    <ul>
        <li>You must be <strong>18 years or older</strong>.</li>
        <li>You must provide accurate profile information and keep it reasonably up to date.</li>
        <li>The service is intended for people connecting in <strong>Western Australia</strong>. You choose a WA town or suburb on your profile.</li>
        <li>One person, one account. Do not create accounts to harass others, evade blocks, or mislead members.</li>
        <li>When invite-only sign-up is on, an invitation code admits one new member. Share it with one person. Whoever uses it first gets the account, so do not post it publicly.</li>
    </ul>

    <h2>Sign-in</h2>
    <?php if ($modernAuth): ?>
    <p>You sign in with <strong>Google</strong>, <strong>Facebook</strong>, and/or a <strong>passkey</strong>. We do not offer password reset or email recovery. You are responsible for keeping access to your linked sign-in methods. Google and Facebook have their own terms and privacy policies. We may switch off Google or Facebook sign-up or sign-in at any time, so keep a passkey on your account.</p>
    <?php else: ?>
    <p>You are responsible for keeping your login credentials and authenticator app secure.</p>
    <?php endif; ?>

    <h2>Display names and conduct</h2>
    <ul>
        <li>Your <strong>display name</strong> is shown to other members. It must not be your legal name unless you choose that freely; do not impersonate another person or brand.</li>
        <li>Display names are unique among active accounts and cannot be changed once set. If you delete your account, your name may become available to someone else.</li>
        <li>Be respectful. No harassment, threats, hate speech, scams, or illegal activity.</li>
        <li>Do not post or share phone numbers, email addresses, or other contact details in profile fields meant for traits or preferences.</li>
        <li>Messenger usernames (WhatsApp / Signal) are shared only through the username sharing described in the <a href="<?= e(APP_PATH) ?>/faq.php">FAQ</a>.</li>
        <li>Dating-site profile links must be to your own profile. Do not link to another person&apos;s profile, photos, or details, and follow the rules of the other site. We do not verify these profiles and are not responsible for other sites or their content.</li>
    </ul>

    <h2>Matching and username sharing</h2>
    <p>Sandgroper Date helps you discover members and request matches. We do not guarantee any number of matches, responses, or outcomes. You decide whether to accept requests and whether to share messenger usernames. Chat happens on third-party apps (WhatsApp, Signal), not on this site.</p>

    <h2>Blocking, reports, and enforcement</h2>
    <p>Members can block and report others. Administrators may suspend or delete accounts that breach these terms or harm the community, with or without notice where urgent. Decisions are at the administrator&apos;s reasonable discretion.</p>

    <h2>Your account</h2>
    <p>You may delete your account from <strong>Profile</strong><?php if ($modernAuth): ?> after confirming your identity under <strong>Login methods</strong><?php endif; ?>. Deletion is permanent for profile and match data as described in the Privacy Policy.</p>

    <h2>Disclaimer</h2>
    <p>The service is provided &quot;as is&quot; to the extent permitted by law. We are not responsible for the conduct of members on or off the site, or for third-party messaging apps. You use Sandgroper Date at your own risk. Take sensible precautions when meeting people.</p>

    <h2>Changes</h2>
    <p>We may update these terms. Continued use after changes are posted means you accept the updated terms. Material changes may be noted on this page.</p>

    <h2>Law</h2>
    <p>These terms are governed by the laws of Western Australia and the Commonwealth of Australia. If a provision is invalid, the rest remains in effect.</p>

    <h2>Contact</h2>
    <p>For questions about these terms, contact the site administrator via the Sandgroper website.</p>

    <p class="legal-crosslink"><a href="<?= e(APP_PATH) ?>/privacy.php">Privacy</a> · <a href="<?= e(APP_PATH) ?>/faq.php">FAQ</a></p>
</div>
<?php
render_layout('Terms of Service', ob_get_clean(), $user);
