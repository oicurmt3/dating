# Sandgroper Date

A private, no-email dating web app for Western Australia. Members browse a compatibility-ranked Directory, send match requests, and — when ready — mutually swap WhatsApp or Signal usernames (encrypted, 24-hour visibility, TOTP-gated reveal).

Production URL: `https://sandgroper.net/date/`

Source: [github.com/oicurmt3/dating](https://github.com/oicurmt3/dating) — **`main`** is current code; **`archive/legacy-upload`** keeps the earlier cPanel upload history.

---

## Features

- **No email or phone numbers** — registration uses username + password + authenticator app (TOTP)
- **Structured profiles** — Me toggles and match preferences (No preference → Prefer → Essential → Prefer not → Deal breaker) across a configurable field catalog
- **Compatibility scoring** — weighted match % from age, Prefer overlap, lifestyle, interests, personality, behavioural, and advanced traits
- **Directory** — filter by hard rules, sort by best match or nearest distance; max distance 5–5000 km (exponential slider on Profile)
- **Expandable profile cards** — tap **View profile** for traits; optional lazy **Summary** on Directory expand (AI with PHP fallback, click-only)
- **Messenger usernames** — optional encrypted storage on Profile; mutual swap with 24h window; TOTP required to reveal partner username
- **Admin panel** — users, reports, profile catalog, matching weights/rules, backups, demo/test seed

---

## Tech stack

| Layer | Choice |
|-------|------|
| Runtime | PHP 8+ (strict types) |
| Database | MySQL / MariaDB |
| Frontend | Vanilla HTML, CSS, JavaScript |
| Hosting | cPanel + HTTPS (`.htaccess` forces SSL) |
| Maps / locality | WA SLIP Localities API + bundled centroid data |
| Optional AI | DeepSeek API for Directory Summary button |

No framework, no npm build step. Upload PHP/CSS/JS directly to the server.

---

## Project structure

```
date/
├── index.php                  # Login (username + password + TOTP)
├── register.php               # Sign-up + TOTP enroll
├── totp_enroll.php            # One-time admin TOTP after deploy
├── swap.php                   # Messenger username swap
├── reveal_username.php        # TOTP-gated reveal API
├── profile_match_summary.php  # Lazy Summary API (Directory expand)
├── member_profile_expand.php  # Profile trait HTML fragment
├── directory.php              # Browse matches
├── profile.php                # Edit profile + messenger usernames + authenticator
├── profile_setup.php          # Profile setup (Me + Match)
├── matches.php                # Accepted matches
├── faq.php                    # User help
├── admin/                     # Admin UI
├── assets/                    # style.css, script.js, qrcode.min.js
├── includes/                  # App logic (not web-accessible)
│   ├── bootstrap.php
│   ├── totp.php
│   ├── user_messenger.php
│   ├── profile_summary_ai.php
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
- `DEEPSEEK_API_KEY` (optional) — AI text for Directory Summary button
- `LOG_DIR` (optional) — path **outside** `public_html` for `app.log`

### 3. First admin

Open `/date/setup.php?token=YOUR_SETUP_TOKEN`, create the admin account with TOTP, then remove `SETUP_TOKEN` from config.

### 4. Web server

Point the site at the `date/` folder. Ensure `includes/` is blocked (`.htaccess` returns 403). HTTPS required for secure cookies.

---

## Upgrading an existing database

See **[DEPLOY.md](DEPLOY.md)** for migration order (including `user_messenger_handles`, `profile_match_summaries`), smoke tests, and cron setup.

---

## Documentation

| Document | Contents |
|----------|----------|
| **[DEPLOY.md](DEPLOY.md)** | cPanel deployment, migrations, backups, smoke tests |
| **[MATCHING.md](MATCHING.md)** | Complete matching logic |
| **[faq.php](faq.php)** | End-user guide |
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

- TOTP secrets and messenger usernames encrypted at rest (`HANDOFF_ENCRYPTION_KEY`)
- CSRF on all POST forms (including Summary API); session idle/max 30 minutes
- Rate limits on login, TOTP, register, swap submit, match requests, and profile Summary (5/hour)
- `includes/` and `tools/` not served publicly
- `config.local.php` must never be committed

---

## License

Private project for Sandgroper Date. All rights reserved unless otherwise stated by the site owner.
