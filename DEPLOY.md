# Deployment Guide — Sandgroper Date

Deploy to `https://sandgroper.net/date/` on cPanel.

## OAuth + passkeys cutover (member fresh start)

**Order matters.** Back up first.

1. **Backup** — Admin → Download backup, or phpMyAdmin Export.
2. **Ensure admin can sign in after cutover** — On the live site (while still reachable), open **Profile → Login methods** and link **Google**, **Facebook**, and/or a **passkey** for the admin account. Password login is disabled (`LEGACY_PASSWORD_LOGIN = false` in `includes/config.php`).
   - **Old admin, no linked login yet?** After deploy, sign in once with Google/Facebook on the home page, then open `admin_link_recovery.php?token=YOUR_SETUP_TOKEN`, transfer login to the admin username, sign in again. Or SSH: `php tools/transfer_login_to_admin.php --list` then transfer. **Delete `admin_link_recovery.php` from the server after use.**
   - **Replace admin with a member (e.g. admin2)?** Web: `promote_admin.php?token=YOUR_SETUP_TOKEN` or CLI: `php tools/promote_admin_and_retire.php --new-admin-username=admin2 --retire-admin-id=1 --move-identities-from=250 --cleanup-user-id=250`. **Delete `promote_admin.php` after use.**
3. **Wipe non-admin users** (fresh member database):
   - SSH: `php tools/wipe_non_admin_users.php` (backs up first; CASCADE removes matches, `user_identities`, etc. for deleted users)
   - Or phpMyAdmin: `migration_wipe_non_admin_users.sql`
4. **Schema** — Run once if not already applied:
   - `migration_user_identities.sql` (required for Google/Facebook/passkeys)
   - Other migrations as needed (messenger, profile catalog, etc. — see [Upgrade](#upgrade-existing-database-keeps-admin))
5. **Configuration** — In `config.local.php` set:
   - `SITE_BASE_URL` (no trailing slash, must match live HTTPS URL)
   - `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`
   - `FACEBOOK_APP_ID`, `FACEBOOK_APP_SECRET`
   - OAuth redirect URIs in provider consoles:
     - `{SITE_BASE_URL}/auth/google_callback.php`
     - `{SITE_BASE_URL}/auth/facebook_callback.php`
6. **Upload** all PHP/CSS/JS. Hard-refresh after deploy (`ASSET_VERSION` in `includes/config.php`).
7. **Verify** — `health.php` should report OK for `user_identities`.

**Public URLs for OAuth / app review consoles** (paths fixed; footer nav labels in parentheses):

| Page | URL |
|------|-----|
| Privacy | `{SITE_BASE_URL}/privacy.php` (**Privacy**) |
| Terms | `{SITE_BASE_URL}/terms.php` (**Terms**) |
| FAQ | `{SITE_BASE_URL}/faq.php` (**FAQ**) |
| Why us | `{SITE_BASE_URL}/articles.php` (**Why us**) |

**OAuth login stuck?** In server `config.local.php` temporarily add `define('OAUTH_CALLBACK_DEBUG', true);`, deploy `auth/*_callback.php`, `index.php`, and `includes/oauth_callback_debug.php`, try Facebook/Google once. If the browser shows JSON with `"message": "Hit facebook callback!"`, Meta is reaching your server; if JSON appears on Welcome instead, read the hint (do **not** set Meta redirect URI to `index.php`). Turn debug off when done.

**Do not** set Meta **Valid OAuth Redirect URIs** to `index.php`. This app uses server-side OAuth with redirect URI `{SITE_BASE_URL}/auth/facebook_callback.php` (see `includes/facebook_oauth.php`). The `#_=_` hash is browser-only noise; if there is no `?code=` on the **callback** URL, login cannot complete. Optional `index.php?code=...#_=_` patterns apply only when `redirect_uri` is `index.php`, which this codebase does not use.
8. **Smoke test** — [Checklist §7](#7-smoke-test-checklist).

### Quick migration helpers (CLI on server)

```bash
php tools/run_messenger_migration.php   # creates user_messenger_handles if missing
php tools/maintenance.php               # purge expired swaps / rate limits
php tools/wipe_non_admin_users.php      # delete all non-admin users (backup first)
php tools/transfer_login_to_admin.php --list
php tools/transfer_login_to_admin.php --admin-username=ADMIN --donor-user-id=ID [--delete-donor]
```

## 1. Database

### Fresh install (empty database only)

1. Create a MySQL database and user in cPanel.
2. Import `schema.sql` via phpMyAdmin or CLI (includes `user_identities`).
3. Complete [First admin](#5-first-admin) via `setup.php` (Google, Facebook, or passkey — no password).

### Upgrade existing database (keeps admin)

1. **Download a backup first.**
2. Import only `migration_*.sql` files you have not run yet, including **`migration_user_identities.sql`**.
3. Upload changed PHP/CSS/JS files.

**Never import `schema.sql` on a live database** — it runs `DROP TABLE` and deletes every user.

## 2. Configuration

1. Copy `includes/config.local.php.example` to `includes/config.local.php`.
2. Set database credentials.
3. Generate secrets:

```bash
php -r "echo 'HANDOFF_KEY=' . base64_encode(random_bytes(32)) . PHP_EOL;"
php -r "echo 'HMAC_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL;"
php -r "echo 'SETUP_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL;"
```

3a. Preferred: save the `HANDOFF_KEY` value (without the `HANDOFF_KEY=` prefix) in a file **outside the web root**, e.g. `/home/USER/private/handoff.key` (folder 0700, file 0600), and set `define('HANDOFF_KEY_FILE', '/home/USER/private/handoff.key');` in `config.local.php`. An inline `HANDOFF_ENCRYPTION_KEY` still works but keeps the key inside the site folder. Never change the key without keeping the old one in `HANDOFF_KEY_PREVIOUS_FILE`, or stored usernames become unreadable.
4. Set `SETUP_TOKEN` in `config.local.php` (see example file).
5. Set **`SITE_BASE_URL`** and OAuth keys (required for login).
6. Never commit `config.local.php`.
7. Optional — `LOG_DIR` in `config.local.php`: absolute path **outside** `public_html` for error logs.
8. Optional — `DEEPSEEK_API_KEY` for admin Profile fields suggestions. Run `migration_ai_settings.sql` for the AI toggle.

## 2a. Scheduled maintenance (cron)

Add a cPanel cron job (recommended every 10 minutes):

```bash
php /home/USER/public_html/date/tools/maintenance.php
```

Purges stale pending messenger swaps and expired rate-limit rows. Active shares do not expire.

## 3. Upload

Upload all files to `public_html/date/` maintaining the folder structure.

**Key public endpoints**: `index.php`, `register.php`, `auth/google.php`, `auth/facebook.php`, `api.php`, `matches.php`, `reveal_username.php`, `member_profile_expand.php`

## 4. HTTPS

`.htaccess` forces HTTPS. Ensure SSL is active for sandgroper.net in cPanel.

## 5. First admin

1. Run `migration_user_identities.sql` and configure OAuth in `config.local.php`.
2. Open `https://sandgroper.net/date/setup.php?token=YOUR_SETUP_TOKEN`.
3. Enter admin **username** and **age**, then finish with **Google**, **Facebook**, or **passkey**.
4. Remove `SETUP_TOKEN` from `config.local.php`.
5. Public registration opens automatically once an admin exists.

There is no password or authenticator-app step for new installs.

## 6. Backups

- Admin → **Download backup**
- SSH: `php tools/backup_db.php`
- Wipe script backs up automatically before deleting non-admin users

## 7. Smoke test checklist

- [ ] `health.php` — OK bootstrap, OK `user_identities`
- [ ] `setup.php?token=…` — federated admin create (fresh DB only)
- [ ] Register / join — Google, Facebook, or passkey → profile setup → directory
- [ ] Login — passkey or linked provider
- [ ] Profile → Login methods — link second provider or passkey; step-up confirmation
- [ ] Profile: save optional WhatsApp / Signal usernames
- [ ] Directory: **Show details**, sort Active · New · Nearest, hard rules
- [ ] Send / accept match request
- [ ] Share: either member shares a username → other member reveals it without sharing back
- [ ] Step-up → reveal partner username
- [ ] Run `migration_dating_sites.sql` once; `health.php` reports OK for `dating_sites` and `user_dating_profiles`
- [ ] Admin → Dating sites: check each hostname, edit or disable as needed
- [ ] Profile → Dating profiles: tick a site, save a profile link on an allowed host (query string kept, e.g. `?profile_id=…`); a link on another host is rejected
- [ ] Pills **See my photos on** show under Show details (below More detail), on match cards, and in your own preview; each opens only that link in a new window
- [ ] Run `migration_invitations.sql` once; `health.php` reports OK for `invitation_codes`
- [ ] Run `migration_invitation_expiry.sql` once (after `migration_invitations.sql`, before using the expiry code)
- [ ] Admin → Invitations: give codes to members with no live code, then turn invite-only on
- [ ] With invite-only on, a new Google / Facebook / passkey account is refused without a code; an accepted code creates the account and is then used up
- [ ] Admin → Sign-in: check "Members with no passkey" before switching off Google/Facebook sign-in; with sign-up off, a new Google/Facebook account is refused and a non-admin existing member is sent to use a passkey; an admin can still use Google/Facebook. Logged out, check the welcome page: with either switch off, the Google/Facebook buttons are replaced by the hint and dialog, and the dialog shows buttons only when existing-member sign-in is on
- [ ] Profile → Invite friends shows the code, **Share invite** (share sheet on phones), Copy code, and Copy invite link
- [ ] Shared usernames stay visible until unmatch; unmatch removes them
- [ ] Existing installs: run `migration_swap_persist_until_unmatch.sql` once
- [ ] Delete account (requires step-up)
- [ ] Admin panel, backup
- [ ] `php tools/wipe_non_admin_users.php` on staging only (optional)
- [ ] `php tools/maintenance.php` runs without error

## 8. Security verification

- `includes/` returns 403 (blocked by `.htaccess`)
- `backups/`, `logs/`, and any `.sql` / `.log` file return 403
- **Delete stray DB dumps from the webroot**
- No email fields in forms; OAuth scopes limited to anonymous IDs
- CSRF on all POST forms and JSON API (`X-CSRF-Token`)
- `LEGACY_PASSWORD_LOGIN` is **false** — no public password login
