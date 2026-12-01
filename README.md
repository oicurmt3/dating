# Sandgroper Date

A private, no-email dating web app for Western Australia. Members sign in with Google, Facebook, or a passkey (no password login). They browse a hard-rule-filtered Directory with preference tally chips, send match requests, and — when ready — share WhatsApp or Signal usernames one way (encrypted, kept until unmatch, step-up–gated reveal) without needing the other person to share first.

Production URL: `https://sandgroper.net/date/`

Source: [github.com/oicurmt3/dating](https://github.com/oicurmt3/dating) — deploy from **`main`**.

---

## Features

- **No email or phone numbers** — federated sign-in (Google/Facebook `openid` only) and passkeys; mandatory **display name** on profile; optional legacy TOTP paths only on unmigrated installs
- **Structured profiles** — Me toggles and match preferences (No preference → Prefer → Essential → Prefer not → Deal breaker) across a configurable field catalog
- **Hard rules** — always filter the Directory (gender, distance, Essential, Deal breaker, field clashes)
- **Preference highlights** — green / blue / amber tally chips on cards; coloured Me-value chips when expanded
- **Directory** — sort by Active (default), New, or Nearest; max distance 5–5000 km
- **Expandable profile cards** — tap **Show details** / **Hide details** for traits
- **Messenger usernames** — optional encrypted storage on Profile; one-way sharing, kept until unmatch; recent step-up (passkey or linked OAuth) required to reveal partner username
- **Dating-site profiles** — members tick sites (Plenty of Fish, Match, Zoosk, Tinder, Bumble, OkCupid, RedHotPie by default) and add a profile link; each linked site shows as a **See my photos on** pill on the member's profile and match card, opening that profile in a new window. Sites and allowed hostnames are admin-managed (**Admin → Dating sites**); links are encrypted, not verified, and never fetched
- **Invitation codes** — optional, off until an admin turns it on (**Admin → Invitations**). New accounts then need a single-use code from a member. Each member can hold up to 10 live codes under **Profile → Invite friends**. Each code expires after 14 days, and a used or expired code frees its slot. Each has a **Share invite** button (device share sheet) plus copy. Admins see who joined with which code
- **Sign-in switches** — **Admin → Sign-in** turns Google/Facebook sign-up and sign-in on or off separately. Passkeys always work and admins can always use Google/Facebook. Shows how many members have no passkey
- **Admin panel** — sortable users table (admin pinned first), "Act as" any non-admin member with one-click switch back, reports, profile catalog, **Hard rules**, invitations, JSON import/export per section or all admin data, SQL backups, demo/test seed

---

## Tech stack

| Layer | Choice |
|-------|------|
| Runtime | PHP 8+ (strict types) |
| Database | MySQL / MariaDB |
| Frontend | Vanilla HTML, CSS, JavaScript |
| Hosting | cPanel + HTTPS (`.htaccess` forces SSL) |
| Maps / locality | WA SLIP Localities API + bundled centroid data |
| Optional AI | DeepSeek API for admin field suggestions; toggle on Admin dashboard |

No framework, no npm build step. Upload PHP/CSS/JS directly to the server.

---

## Project structure

```
date/
├── index.php                  # Welcome — Sign in section, then Create account (invitation code when invite-only is on)
├── register.php               # Redirects to index.php (join)
├── auth/                      # OAuth start + callbacks (google, facebook)
├── totp_enroll.php            # Legacy one-time admin TOTP (pre–federated cutover)
├── swap.php                   # Redirect to matches (legacy URL)
├── reveal_username.php        # Step-up–gated reveal API
├── member_profile_expand.php  # Profile trait HTML fragment
├── directory.php              # Browse matches
├── profile.php                # Edit profile + messenger usernames + dating profiles + invite code + authenticator
├── profile_setup.php          # Profile setup (Me + Match)
├── matches.php                # Accepted matches
├── faq.php                    # FAQ (help)
├── articles.php               # Why us — promo articles
├── privacy.php                # Privacy
├── terms.php                  # Terms of Service
├── admin/                     # Admin UI (Matching, import_export.php)
├── assets/                    # style.css, script.js, qrcode.min.js
├── includes/                  # App logic (not web-accessible)
│   ├── bootstrap.php
│   ├── directory_prefs.php    # Hard-rule filter, tally, sort
│   ├── matching.php           # Thin wrappers for legacy callers
│   ├── admin_import_export.php
│   ├── totp.php
│   ├── user_messenger.php
│   ├── dating_sites.php       # Dating-site allowlist, validation, encrypted storage
│   ├── dating_profile_fields.php  # Profile form section + "See my photos on" pills
│   ├── invitations.php        # Single-use, expiring invitation codes, share panel, sign-up gate
│   ├── signin_methods.php     # Google/Facebook sign-up and sign-in switches (app_settings)
│   ├── deepseek.php
│   ├── distance.php
│   └── config.local.php       # Secrets (not in git)
├── migration_*.sql            # Incremental DB upgrades
├── schema.sql                 # Fresh install only (DROP TABLE)
├── tools/                     # CLI utilities (backup, maintenance, wipe, seed)
├── DEPLOY.md                  # Deployment guide
└── MATCHING.md                # Full matching algorithm reference
```

---

## Quick start (local / fresh install)

### 1. Database

```bash
mysql -u user -p database_name < schema.sql
```

**Never run `schema.sql` on a live database** — it drops all tables.

### 2. Configuration

```bash
cp includes/config.local.php.example includes/config.local.php
```

Edit `includes/config.local.php`:

- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
- `HANDOFF_KEY_FILE` — path to a file **outside the web root** (e.g. `/home/USER/private/handoff.key`, folder 0700, file 0600) holding the base64 32-byte key that encrypts TOTP secrets, swap payloads, and profile messenger handles. `HANDOFF_ENCRYPTION_KEY` (inline) still works as a fallback; `SANDGROPER_HANDOFF_KEY` env var takes priority. For rotation, keep old keys in `HANDOFF_KEY_PREVIOUS_FILE` (one per line)
- `RECOVERY_HMAC_SECRET` — activity banner cookie signing
- `SETUP_TOKEN` — for one-time first admin at `setup.php?token=...`
- `DEEPSEEK_API_KEY` (optional) — AI text for Profile fields suggestions; toggle on Admin dashboard
- `LOG_DIR` (optional) — path **outside** `public_html` for `app.log`

### 3. First admin

Open `/date/setup.php?token=YOUR_SETUP_TOKEN`, create the admin account (display name + age, then Google/Facebook/passkey), then remove `SETUP_TOKEN` from config. Configure OAuth keys and `SITE_BASE_URL` in `config.local.php` (see `MDfiles/google-oauth-setup.md` and `MDfiles/facebook-oauth-setup.md`).

### 4. Web server

Point the site at the `date/` folder. Ensure `includes/` is blocked (`.htaccess` returns 403). HTTPS required for secure cookies.

---

## Upgrading an existing database

See **[DEPLOY.md](DEPLOY.md)** for migration order (including `profile_matching_rules`, `user_messenger_handles`), smoke tests, and cron setup.

---

## Documentation

| Document | Contents |
|----------|----------|
| **[DEPLOY.md](DEPLOY.md)** | cPanel deployment, migrations, backups, smoke tests |
| **[MATCHING.md](MATCHING.md)** | Matching algorithm + admin how-to (includes JSON import/export) |
| **[handover.md](handover.md)** | Developer handover notes |
| **[MDfiles/google-oauth-setup.md](MDfiles/google-oauth-setup.md)** | Google OAuth console + `config.local.php` |
| **[MDfiles/facebook-oauth-setup.md](MDfiles/facebook-oauth-setup.md)** | Facebook Login (Meta) + `config.local.php` |
| **[faq.php](faq.php)** | **FAQ** — end-user help |
| **[articles.php](articles.php)** | **Why us** — public promo series (6 short articles) plus a pros/cons comparison with other dating apps |
| **[privacy.php](privacy.php)** | **Privacy** — privacy policy (page title: Privacy Policy) |
| **[terms.php](terms.php)** | **Terms** (page title: Terms of Service) |

Guest footer links (`includes/layout.php`): **Why us** · **FAQ** · **Terms** · **Privacy**.

---

## Operations

### Scheduled maintenance (cPanel cron)

```bash
*/10 * * * * php /home/USER/public_html/date/tools/maintenance.php
```

Purges stale pending swaps and old rate-limit rows. Active shares do not expire; they are deleted on unmatch.

### Test users

Seeded test accounts use password `TestProfile2026!` and shared TOTP secret `JBSWY3DPEHPK3PXP` (see `TEST_TOTP_SECRET` in config).

---

## Security notes

**Data at rest**

- Passwords: bcrypt/Argon2 hashes (`password_hash`), never reversible
- TOTP secrets + WhatsApp/Signal usernames: AES-256-GCM, each value bound to its row (swap + user, request, profile, or TOTP user) so ciphertext cannot be moved between rows; key loaded from `HANDOFF_KEY_FILE` outside the web root. Older unbound rows still decrypt and become bound when re-saved
- Dating-site profile links: same AES-256-GCM key, bound to member and site (`handoff_aad_dating`). Links must be `https` on an admin-listed hostname for that site (exact match, no credentials, port or IP); the stored URL is rebuilt from scheme, host, path and query (fragment dropped) and re-checked on display
- Rate-limit keys (IPs): SHA-256 hashed
- Profile traits and match prefs are catalog slugs stored plain — required for matching/scoring; no real names, emails, or phone numbers exist anywhere
- Suburb-level location only (public suburb centroids, not GPS)

**Access controls**

- CSRF on all POST forms; session idle/max 30 minutes
- Rate limits on login, TOTP, register, username sharing, and match requests
- `.htaccess` blocks `includes/`, `tools/`, `backups/`, `logs/`, `data/`, all `.sql`/`.log`/`.md`/`.bak` files, and dotfiles; HSTS enabled
- Seed backups and error logs also self-protect with a `Require all denied` `.htaccess` in their folder
- `config.local.php` must never be committed; never upload real DB dumps to the webroot

---

## License

Private project for Sandgroper Date. All rights reserved unless otherwise stated by the site owner.

