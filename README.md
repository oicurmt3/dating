# Sandgroper Date

A private, no-email dating web app for Western Australia. Members browse a hard-rule-filtered Directory with preference tally chips, send match requests, and — when ready — mutually swap WhatsApp or Signal usernames (encrypted, 24-hour visibility, TOTP-gated reveal).

Production URL: `https://sandgroper.net/date/`

Source: [github.com/oicurmt3/dating](https://github.com/oicurmt3/dating) — deploy from **`main`**.

---

## Features

- **No email or phone numbers** — registration uses username + password + authenticator app (TOTP); login is password-only with optional TOTP in Profile settings
- **Structured profiles** — Me toggles and match preferences (No preference → Prefer → Essential → Prefer not → Deal breaker) across a configurable field catalog
- **Hard rules** — always filter the Directory (gender, distance, Essential, Deal breaker, field clashes)
- **Preference highlights** — green / blue / amber tally chips on cards; coloured Me-value chips when expanded
- **Directory** — sort by Active (default), New, or Nearest; max distance 5–5000 km
- **Expandable profile cards** — tap **Show details** / **Hide details** for traits
- **Messenger usernames** — optional encrypted storage on Profile; mutual swap with 24h window; TOTP required to reveal partner username
- **Admin panel** — users, reports, profile catalog, **Hard rules**, JSON import/export per section or all admin data, SQL backups, demo/test seed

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
├── index.php                  # Login (username + password; optional TOTP step)
├── register.php               # Sign-up + TOTP enroll
├── totp_enroll.php            # One-time admin TOTP after deploy
├── swap.php                   # Redirect to matches (legacy URL)
├── reveal_username.php        # TOTP-gated reveal API
├── member_profile_expand.php  # Profile trait HTML fragment
├── directory.php              # Browse matches
├── profile.php                # Edit profile + messenger usernames + authenticator
├── profile_setup.php          # Profile setup (Me + Match)
├── matches.php                # Accepted matches
├── faq.php                    # User help
├── admin/                     # Admin UI (Matching, import_export.php)
├── assets/                    # style.css, script.js, qrcode.min.js
├── includes/                  # App logic (not web-accessible)
│   ├── bootstrap.php
│   ├── directory_prefs.php    # Hard-rule filter, tally, sort
│   ├── matching.php           # Thin wrappers for legacy callers
│   ├── admin_import_export.php
│   ├── totp.php
│   ├── user_messenger.php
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
- `HANDOFF_ENCRYPTION_KEY` — encrypts TOTP secrets, swap payloads, and profile messenger handles
- `RECOVERY_HMAC_SECRET` — activity banner cookie signing
- `SETUP_TOKEN` — for one-time first admin at `setup.php?token=...`
- `DEEPSEEK_API_KEY` (optional) — AI text for Profile fields suggestions; toggle on Admin dashboard
- `LOG_DIR` (optional) — path **outside** `public_html` for `app.log`

### 3. First admin

Open `/date/setup.php?token=YOUR_SETUP_TOKEN`, create the admin account with TOTP, then remove `SETUP_TOKEN` from config.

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
| **[faq.php](faq.php)** | End-user guide |
| **[articles.php](articles.php)** | Public “Why us” promo series (6 short articles) |
| **[privacy.php](privacy.php)** | Privacy policy |
| **[handover.md](handover.md)** | Developer handover notes |

---

## Operations

### Scheduled maintenance (cPanel cron)

```bash
*/10 * * * * php /home/USER/public_html/date/tools/maintenance.php
```

Purges expired swaps and old rate-limit rows.

### Test users

Seeded test accounts use password `TestProfile2026!` and shared TOTP secret `JBSWY3DPEHPK3PXP` (see `TEST_TOTP_SECRET` in config).

---

## Security notes

**Data at rest**

- Passwords: bcrypt/Argon2 hashes (`password_hash`), never reversible
- TOTP secrets + WhatsApp/Signal usernames: AES-256-GCM (`HANDOFF_ENCRYPTION_KEY`)
- Rate-limit keys (IPs): SHA-256 hashed
- Profile traits and match prefs are catalog slugs stored plain — required for matching/scoring; no real names, emails, or phone numbers exist anywhere
- Suburb-level location only (public suburb centroids, not GPS)

**Access controls**

- CSRF on all POST forms; session idle/max 30 minutes
- Rate limits on login, TOTP, register, swap submit, and match requests
- `.htaccess` blocks `includes/`, `tools/`, `backups/`, `logs/`, `data/`, all `.sql`/`.log`/`.md`/`.bak` files, and dotfiles; HSTS enabled
- Seed backups and error logs also self-protect with a `Require all denied` `.htaccess` in their folder
- `config.local.php` must never be committed; never upload real DB dumps to the webroot

---

## License

Private project for Sandgroper Date. All rights reserved unless otherwise stated by the site owner.

