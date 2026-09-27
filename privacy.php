<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
$modernAuth = identity_table_ready();

ob_start();
?>
<div class="card">
    <h1>Privacy Policy</h1>
    <p>This service is operated in accordance with the Australian Privacy Act 1988 (Cth).</p>

    <h2>What we collect</h2>
    <ul>
        <li>Display name (public profile name — not your real name)</li>
        <?php if ($modernAuth): ?>
        <li>Sign-in identifiers: anonymous Google subject ID, Facebook user ID, and/or passkey public key material (we do not store Google/Facebook email, name, or profile photo)</li>
        <?php else: ?>
        <li>Password (stored as a secure hash only)</li>
        <li>Authenticator secret (stored encrypted — never plaintext)</li>
        <?php endif; ?>
        <li>Profile information: age, suburb (WA), profile tags, gender, preferences</li>
        <li>Match activity: requests, username swap status</li>
        <li>Optional messenger usernames on your profile (WhatsApp / Signal — encrypted at rest if you choose to save them)</li>
        <li>Messenger usernames during an active swap (encrypted, deleted after the visibility window)</li>
    </ul>

    <h2>What we do not collect</h2>
    <ul>
        <li>Email addresses (including from Google or Facebook sign-in)</li>
        <li>Phone numbers</li>
        <li>Real names or government ID from sign-in providers</li>
        <li>Free-text chat messages</li>
        <li>Continuous GPS tracking — only a WA town/suburb you select</li>
    </ul>

    <h2>How we use your data</h2>
    <p>Your information is used solely to operate the matching and username-swap features of this service. We do not sell or share your data with third parties.</p>

    <h2>Messenger usernames</h2>
    <p>You may optionally save WhatsApp or Signal usernames on your profile for convenience when starting a swap. During a swap, when you and a match both submit, usernames are encrypted at rest. After both submit, they remain available for up to 24 hours, then are deleted automatically from the swap record.<?php if ($modernAuth): ?> Revealing a match&apos;s username requires a recent identity confirmation (passkey or linked sign-in).<?php else: ?> Revealing a match&apos;s username requires your authenticator code.<?php endif; ?> Phone numbers are never collected or accepted.</p>

    <h2>Retention and deletion</h2>
    <p>You may delete your account at any time from your profile page.<?php if ($modernAuth): ?> Deletion removes your profile, linked sign-in methods, matches, messenger handles, and associated data.<?php else: ?> Deletion removes your profile, authenticator data, matches, messenger handles, and associated data.<?php endif; ?> Some anonymised audit records may be retained for security purposes.</p>

    <h2>Security</h2>
    <p>We use industry-standard measures including encrypted sessions, CSRF protection, prepared database statements, and rate limiting. No system is perfectly secure;<?php if ($modernAuth): ?> keep your device and linked sign-in accounts safe, and add a backup passkey or second provider under Login methods.<?php else: ?> use a strong unique password and keep your authenticator app safe.<?php endif; ?></p>

    <h2>Contact</h2>
    <p>For privacy enquiries, contact the site administrator via the Sandgroper website.</p>
</div>
<?php
render_layout('Privacy', ob_get_clean(), $user);
