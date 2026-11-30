<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
$modernAuth = identity_table_ready();

ob_start();
?>
<div class="card legal-page">
    <h1>Privacy Policy</h1>
    <p class="muted">This service is operated in accordance with the Australian Privacy Act 1988 (Cth). See also our <a href="<?= e(APP_PATH) ?>/terms.php">Terms</a>.</p>

    <h2>What we collect</h2>
    <ul>
        <li><strong>Display name</strong> — your public profile name (not your real name). It is visible to other members and must be unique among active accounts.</li>
        <?php if ($modernAuth): ?>
        <li><strong>Sign-in identifiers</strong> — anonymous Google subject ID, Facebook user ID, and/or passkey public key material. We do <em>not</em> store Google/Facebook email, name, or profile photo.</li>
        <?php else: ?>
        <li>Password (stored as a secure hash only)</li>
        <li>Authenticator secret (stored encrypted — never plaintext)</li>
        <?php endif; ?>
        <li><strong>Profile information</strong> — age, suburb (WA), profile tags, gender, match preferences, optional extended traits</li>
        <li><strong>Match activity</strong> — requests, blocks, reports, username sharing status</li>
        <li><strong>Optional messenger usernames</strong> on your profile (WhatsApp / Signal — encrypted at rest if you save them)</li>
        <li><strong>Messenger usernames while shared with a match</strong> (encrypted, deleted when either of you unmatches)</li>
        <li><strong>Optional dating-site profile links</strong> (encrypted at rest; shown as buttons on your profile; not verified by us)</li>
        <li><strong>Technical data</strong> — session cookies, approximate last-active time, and security logs (e.g. rate-limit counters) needed to run the service</li>
    </ul>

    <h2>What we do not collect</h2>
    <ul>
        <li>Email addresses (including from Google or Facebook sign-in)</li>
        <li>Phone numbers</li>
        <li>Real names or government ID from sign-in providers</li>
        <li>In-app chat messages (there is no chat on this site)</li>
        <li>Continuous GPS tracking — only a WA town/suburb you select (optional one-time location to suggest a town)</li>
    </ul>

    <h2>How we use your data</h2>
    <p>Your information is used solely to operate matching, directory listings, username sharing, moderation, and security. We do not sell your personal information. We do not use your data for advertising profiles based on Google/Facebook identity.</p>

    <?php if ($modernAuth): ?>
    <h2>Third-party sign-in</h2>
    <p>Google and Facebook process sign-in on their own platforms under their privacy policies. We receive only the minimum needed to recognise your account on return visits. You can link or unlink providers under <strong>Profile → Login methods</strong> (keep at least one method). The site may stop accepting Google or Facebook for sign-up or sign-in; passkeys remain available.</p>
    <?php endif; ?>

    <h2>Display names</h2>
    <p>Other members see your display name on profile cards. Display names must be unique and cannot be changed once set. If you delete your account, your name may become available to a new member.</p>

    <h2>Messenger usernames</h2>
    <p>You may optionally save WhatsApp or Signal usernames on your profile for convenience when sharing with a match. While shared, usernames are encrypted at rest. A match can reveal your username as soon as you share it — you do not need to wait for them to share theirs. Shared usernames remain available until either of you unmatches the other, then they stop being shared straight away and are not kept after the match ends.<?php if ($modernAuth): ?> Revealing a match&apos;s username requires a recent identity confirmation (passkey or linked sign-in).<?php else: ?> Revealing a match&apos;s username requires your authenticator code.<?php endif; ?> Phone numbers are never collected or accepted.</p>

    <h2>Invitation codes</h2>
    <p>If invite-only sign-up is on, a new account records which member's invitation code was used. Admins can see the pairing (the inviting member and the new member) so they can manage sign-ups. Other members cannot see who invited whom. Your unused code is stored so you can read it and share it from <strong>Profile → Invite friends</strong>. Sharing uses your device's share sheet or clipboard; we do not send the code ourselves. Your unused code is removed if you delete your account. A code that has already been used stays on record as part of the sign-up history.</p>
    <h2>Dating-site profile links</h2>
    <p>You may optionally add a profile link for dating sites approved by the administrator. Links are encrypted at rest and shown on your profile as a button for each site, so other members who can view your profile can open it and look at your photos there. A link may let people connect your Sandgroper Date profile with your identity on that site. We do not fetch, copy, or store photos from other sites, and we do not verify that a profile belongs to you. Buttons open the other site in a new window, and that site has its own privacy policy. Some sites only show profiles to people who have an account there and are logged in, so viewers may be asked to sign in or join. You can remove a link at any time on <strong>Profile → Dating profiles</strong>, and links are deleted with your account. Only add profiles you are happy for other members to see.</p>

    <h2>Retention and deletion</h2>
    <p>You may delete your account at any time from <strong>Profile<?php if ($modernAuth): ?> → Delete account<?php endif; ?></strong><?php if ($modernAuth): ?> after confirming your identity under Login methods<?php endif; ?>. Deletion removes your profile, linked sign-in methods, matches, messenger handles, dating-site profile links, unused invitation codes, and associated data where applicable. A code someone already used to join stays in the sign-up history. Some anonymised audit or security records may be retained.</p>
    <p>If you connected with Facebook and want data removed from our app, delete your Sandgroper Date account as above or contact the site administrator. We remove linked Facebook identifiers when your account is deleted.</p>

    <h2>Your rights</h2>
    <p>Under the Privacy Act you may request access to or correction of personal information we hold about you. Contact the site administrator. If you are not satisfied with our response, you may contact the Office of the Australian Information Commissioner (OAIC).</p>

    <h2>Security</h2>
    <p>We use industry-standard measures including HTTPS, encrypted sessions, CSRF protection, prepared database statements, and rate limiting. No system is perfectly secure;<?php if ($modernAuth): ?> keep your device and linked sign-in accounts safe, and add a backup passkey or second provider under Login methods.<?php else: ?> use a strong unique password and keep your authenticator app safe.<?php endif; ?></p>

    <h2>Contact</h2>
    <p>For privacy enquiries, contact the site administrator via the Sandgroper website.</p>

    <p class="legal-crosslink"><a href="<?= e(APP_PATH) ?>/terms.php">Terms</a> · <a href="<?= e(APP_PATH) ?>/faq.php">FAQ</a></p>
</div>
<?php
render_layout('Privacy', ob_get_clean(), $user);
