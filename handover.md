# Handover — Sandgroper Date

## GitHub

- Repo: [https://github.com/oicurmt3/dating](https://github.com/oicurmt3/dating)
- **`main`** — current Sandgroper Date codebase (deploy this)
- **`archive/legacy-upload`** — preserved pre-Sept 2026 upload snapshots (read-only reference)

## Auth (TOTP)

- Login: `index.php` — username + password. Optional second step (6-digit TOTP) when user enables **Require authenticator code when logging in** on Profile (`users.login_totp_required`; migration `migration_login_totp_optional.sql`).
- Register / setup: QR enroll via `includes/totp.php` + `includes/totp_ui.php`.
- Password reset: `recover.php` — username + TOTP + new password (no backup codes).
- Username reveal: `reveal_username.php` — TOTP required.
- Profile → Authenticator: optional login TOTP toggle; change authenticator (verify current TOTP, scan new QR, re-login).

## Messenger usernames

- **Profile storage** (optional): `profile.php` / `profile_setup.php` — WhatsApp + Signal fields via `includes/messenger_profile_fields.php`, saved by `user_messenger_save_from_post()` into encrypted `user_messenger_handles`. **Table required** — run `migration_user_messenger_handles.sql` or `php tools/run_messenger_migration.php`.
- **Validation**: no phones/emails; WhatsApp lowercase `name.smith`; Signal `nickname.01`; Signal share links `https://signal.me/#eu/…` (regex must not use `#` as delimiter — see `messenger_share_link_valid()` in `includes/functions.php`).
- **Swap flow**: `swap.php` — request → accept → both submit → 24h `visible_until`; pre-fills from profile if stored.
- **Reveal**: `reveal_username.php` — POST JSON; TOTP gate via `includes/messenger_swap.php`.
- Tables: `messenger_swaps`, `messenger_swap_entries`, `user_messenger_handles`.
- Removed: preset messages, meetups, handoffs, `messages.php`, `meetup.php`.

## Directory profiles & Summary

- Cards show **View profile** (not auto trait teaser). Expand loads traits via `member_profile_expand.php` — plain list, **no signal dots**.
- **Summary** button (Directory only, someone else): lazy AI via `profile_match_summary.php` → `includes/profile_summary_ai.php`. Cache table `profile_match_summaries`. Rate limit 5/hour; cached repeats free.
- Optional `DEEPSEEK_API_KEY`; PHP fallback sentences if unset or API fails.
- **Admin → Dashboard → AI features** toggles DeepSeek per feature (`app_settings` table, `migration_ai_settings.sql`). Off = fallbacks only.

## Profile matching (admin)

- Page: **Admin → Matching** (`admin/profile_matching.php`). Help text lives in `includes/profile_catalog_admin_help.php`.
- One **Matching rules** list in `profile_matching_rules` — a rule can score (weight), hide, or both. Old `profile_score_components` / `profile_hard_rules` tables are still seeded for fallback; runtime prefers the unified table.
- **Compatibility rules** stay per-field (exact / matrix / ordinal) and change match % only.
- Site toggle: **Enable Match % and profile matching** (`profile_matching_settings`). Off = no %, no matching hide, no Best match sort.
- After adding or renaming fields/options on **Profile fields**, tick the field on a scoring rule and update clash-pair slugs if needed.
- Saving a field or option runs AI suggestions (`includes/profile_field_ai.php`, DeepSeek + heuristic fallback). The field/option edit grid lists matching and compatibility rules that use that field.
- Addable rule types: **Field score** and **Field clash**. Gender, distance, Essential, Never, age, and Prefer overlap are seeded singletons.
- Active scoring weights must sum to **1.000**. Hide-only rules (weight 0) are exempt.
- Full algorithm and admin steps: **[MATCHING.md](MATCHING.md)**.
- **Import / export** — each admin page plus Dashboard (**all admin data**) via `admin/import_export.php` + `includes/admin_import_export.php`. JSON format `sandgroper-admin` v1. Users files omit passwords, TOTP, and messenger handles. User import updates existing usernames only. SQL **Download backup** remains the full-database dump.

## Distance preference

- Stored as `pref_distance_km` (5–5000). UI slider is **exponential** — fine control nearby, coarse at long range (`includes/distance.php` + `assets/script.js`). Default hide is the `distance` matching rule (can be turned off).

## Deploy (live upgrade)

1. Backup
2. `tools/wipe_non_admin_users.php` (optional fresh start)
3. Migrations (skip applied): `migration_user_totp.sql`, `migration_login_totp_optional.sql`, `migration_profile_score_age_component.sql`, `migration_profile_hard_rules_defaults.sql`, `migration_profile_matching_enabled.sql`, `migration_profile_matching_rules.sql`, `migration_messenger_swap.sql`, `migration_user_messenger_handles.sql`, `migration_profile_match_prefer_not.sql`, `migration_profile_match_summaries.sql`, `migration_ai_settings.sql`, plus any older profile migrations
4. Upload code; bump `ASSET_VERSION` when CSS/JS change
5. Admin TOTP enroll if needed
6. `migration_drop_recovery_words.sql`
7. Optional test seed (TOTP secret `TEST_TOTP_SECRET` in config)

## Key files

| Area | Files |
|------|--------|
| TOTP | `includes/totp.php`, `includes/totp_ui.php`, `totp_enroll.php` |
| Messenger profile | `includes/user_messenger.php`, `includes/messenger_profile_fields.php` |
| Swap | `includes/messenger_swap.php`, `swap.php`, `reveal_username.php` |
| Profile expand / Summary | `includes/profile_fields.php`, `member_profile_expand.php`, `profile_match_summary.php`, `includes/profile_summary_ai.php` |
| Matching | `admin/profile_matching.php`, `includes/matching.php`, `includes/profile_matching_rules.php`, `includes/profile_catalog_admin_help.php` |
| Admin import / export | `admin/import_export.php`, `includes/admin_import_export.php`, `admin/_import_export_panel.php` |
| AI toggles | `includes/ai_settings.php`, `admin/index.php#ai-settings` |
| Distance slider | `includes/distance.php`, `assets/script.js` |
| Auth gate | `includes/auth.php` → `require_totp_enrolled()` |
| Maintenance | `tools/maintenance.php`, `purge_expired_swaps()` in auth |
| Wipe | `tools/wipe_non_admin_users.php` |

## Test users

- Password: `TestProfile2026!` (demo: `DemoProfile2026!`)
- TOTP: shared secret `JBSWY3DPEHPK3PXP` (RFC 6238 test secret in config) — both demo and test seeders
- Seeders: `includes/test_user_seed.php`, `includes/demo_user_seed.php` + `includes/demo_user_profiles.php` — catalog-aware, refresh existing accounts on re-run
- Admin → Demo users / Test users (200)

## Constants (`includes/config.php`)

- `SWAP_VISIBLE_HOURS` (24), `SWAP_STALE_HOURS` (48)
- `TOTP_WINDOW_STEPS`, `TOTP_RATE_LIMIT`, `TOTP_REVEAL_SESSION_SEC`
- `PREF_DISTANCE_MIN_KM` (5), `PREF_DISTANCE_MAX_KM` (5000)
- `ADMIN_IMPORT_RATE_LIMIT` (10/hour), `ADMIN_IMPORT_MAX_BYTES` (8 MB)
- `ADMIN_FIELD_AI_RATE_LIMIT` (20/hour) for field matching suggestions
- `PROFILE_SUMMARY_RATE_LIMIT`, `PROFILE_SUMMARY_RATE_WINDOW`, `PROFILE_SUMMARY_MAX_WORDS`
- `HANDOFF_ENCRYPTION_KEY` in config.local — AES-256-GCM for TOTP secrets, swap payloads, and profile messenger handles

## Data security model

- **Hashed (irreversible):** passwords (`password_hash`), rate-limit keys/IPs (SHA-256).
- **AES-256-GCM encrypted** (`HANDOFF_ENCRYPTION_KEY` in `config.local.php`): TOTP secrets (`user_totp`), messenger usernames (`user_messenger_handles`, `messenger_swap_entries`).
- **Intentionally plain:** profile catalog slugs (`user_profile_values`), match prefs, suburb/lat-lng (public suburb centroids, not GPS), usernames. These must stay plain — Directory SQL filters and PHP matching compare them directly, and the slugs come from a public catalog so encrypting them adds no real secrecy. There are no real names, emails, or phone numbers anywhere in the DB.
- **File-level protection:** `.htaccess` denies `backups/`, `logs/`, `data/`, `includes/`, `tools/`, all `.sql`/`.log`/`.bak`/`.md` files, and dotfiles; HSTS is set. `db_write_backup_file()` / `db_try_mysqldump()` and the error logger drop a `Require all denied` `.htaccess` into their folders. Never leave real DB dumps in the webroot — keep them in `backups/` locally and off the live server.

## Legacy / unused DB columns

- `users.profile_summary*`, `profile_card_mode`, `user_card_profile_fields` — not used by current Summary feature (uses `profile_match_summaries` instead).
