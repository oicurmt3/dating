# Deployment Guide — Sandgroper Date

Deploy to `https://sandgroper.net/date/` on cPanel.

## TOTP + messenger swap upgrade (fresh start)

**Order matters.** Back up first.

1. **Backup** — Admin → Download backup, or phpMyAdmin Export.
2. **Wipe non-admin users** (optional fresh start):
   - SSH: `php tools/wipe_non_admin_users.php`
   - Or phpMyAdmin: `migration_wipe_non_admin_users.sql`
3. **Schema migrations** (once each, in order — skip any already applied):
   - `migration_user_totp.sql`
   - `migration_messenger_swap.sql` (drops preset/meetup/handoff tables)
   - `migration_user_messenger_handles.sql` — **required** for Profile messenger username storage
   - `migration_profile_match_prefer_not.sql` — restores `prefer_not` on match option ENUM (if missing)
   - `migration_profile_match_summaries.sql` — lazy AI Summary cache (Directory expand)
   - Older profile migrations as needed (`migration_profile_v2.sql`, `migration_profile_v3.sql`, `migration_profile_catalog.sql`, `migration_profile_matching_enabled.sql`, `migration_profile_matching_rules.sql`, etc.)
     - `migration_profile_matching_rules.sql` is **three statements**. Run each separately in phpMyAdmin if a multi-statement import fails (`CREATE TABLE`, then two `INSERT … ON DUPLICATE KEY UPDATE`).
4. **Upload** all changed PHP/CSS/JS files. Hard-refresh after deploy (`ASSET_VERSION` in `includes/config.php`).
5. **Admin login** — if admin has no TOTP row yet, complete `totp_enroll.php`.
6. **Drop recovery words** (after admin enrolled): `migration_drop_recovery_words.sql`
7. **Optional** — re-seed test users: Admin → Test users (200). Password `TestProfile2026!`, TOTP secret `JBSWY3DPEHPK3PXP`.

### Quick migration helpers (CLI on server)

```bash
php tools/run_messenger_migration.php   # creates user_messenger_handles if missing
php tools/maintenance.php               # purge expired swaps / rate limits
```

## 1. Database

### Fresh install (empty database only)

1. Create a MySQL database and user in cPanel.
2. Import `schema.sql` via phpMyAdmin or CLI.
3. Complete [First admin](#5-first-admin) via `setup.php`.

### Upgrade existing database (keeps admin)

1. **Download a backup first.**
2. Import only `migration_*.sql` files you have not run yet (see list above).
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

4. Set `SETUP_TOKEN` in `config.local.php` (see example file).
5. Never commit `config.local.php`.
6. Optional — `LOG_DIR` in `config.local.php`: absolute path **outside** `public_html` for error logs.
7. Optional — `DEEPSEEK_API_KEY` for Directory **Summary** button AI text (PHP fallback works without it). Run `migration_ai_settings.sql` to enable per-feature AI toggles on **Admin → Dashboard**.

## 2a. Scheduled maintenance (cron)

Add a cPanel cron job (recommended every 10 minutes):

```bash
php /home/USER/public_html/date/tools/maintenance.php
```

Purges expired messenger swaps and expired rate-limit rows.

## 3. Upload

Upload all files to `public_html/date/` maintaining the folder structure.

**Removed pages** (do not upload): `messages.php`, `meetup.php`, `check_reveal.php`, `admin/presets.php`

**Key public endpoints**: `swap.php`, `reveal_username.php`, `totp_enroll.php`, `member_profile_expand.php`, `profile_match_summary.php`

## 4. HTTPS

`.htaccess` forces HTTPS. Ensure SSL is active for sandgroper.net in cPanel.

## 5. First admin

1. Open `https://sandgroper.net/date/setup.php?token=YOUR_SETUP_TOKEN`.
2. Create the admin account and enroll TOTP (scan QR, verify code).
3. Remove `SETUP_TOKEN` from `config.local.php`.
4. Public registration opens automatically once an admin exists.

For an **existing admin after TOTP deploy**: log in (password only if no TOTP yet) → forced to `totp_enroll.php` → then run `migration_drop_recovery_words.sql`.

## 6. Backups

- Admin → **Download backup**
- SSH: `php tools/backup_db.php`
- Wipe script backs up automatically before deleting non-admin users

## 7. Smoke test checklist

- [ ] Register → TOTP enroll → profile setup → directory
- [ ] Login with username + password (no TOTP by default)
- [ ] Profile → enable login TOTP → log out → login asks for authenticator code
- [ ] Reset password with username + TOTP + new password
- [ ] Profile: save optional WhatsApp / Signal usernames (requires `user_messenger_handles` table)
- [ ] Distance slider: fine steps nearby, up to 5000 km at far end
- [ ] Directory: **View profile** expand → traits only (no coloured dots)
- [ ] Directory: **Summary** button generates text on click only (not on expand)
- [ ] Admin → Matching: site toggle saves; scoring weights show a live 1.000 total; hide-only rules are not counted
- [ ] Admin → Profile fields: new field note points to Matching; tick the field on a scoring rule before expecting it in match %
- [ ] Directory shows match % and hides gender / distance / Essential / Never when matching is on; lists without % when matching is off
- [ ] Send / accept match request
- [ ] Swap request → accept → both submit usernames (Signal `signal.me/#eu/…` link accepted)
- [ ] Reveal partner username with TOTP code
- [ ] Verify swap data purged after 24h (or run maintenance)
- [ ] Change authenticator on Profile
- [ ] Admin panel, backup, test user seed
- [ ] Admin → Dashboard: Export JSON (all) downloads; Import JSON with confirm updates live data
- [ ] Admin section export/import: Profile fields, Matching, Users (no secrets), Reports, Audit
- [ ] Block / report / unmatch / delete account
- [ ] `php tools/maintenance.php` runs without error

## 8. Security verification

- `includes/` returns 403 (blocked by `.htaccess`)
- `backups/`, `logs/`, and any `.sql` / `.log` file return 403 (upload the current `.htaccess`)
- **Delete any stray DB dump files from the live webroot** (e.g. `perthrel_sandgroper_date.sql`, old `seed_profiles.sql` copies) — dumps belong off-server
- No email fields anywhere in DB or forms
- TOTP required on register, password reset, username reveal, and optional login (Profile setting)
- CSRF on all POST forms including `profile_match_summary.php`
