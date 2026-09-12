# Handover — Sandgroper Date

## GitHub

- Repo: [https://github.com/oicurmt3/dating](https://github.com/oicurmt3/dating)
- **`main`** — current Sandgroper Date codebase (deploy this)
- **`archive/legacy-upload`** — preserved pre-Sept 2026 upload snapshots (read-only reference)

## Auth (TOTP-only)

- Login: `index.php` — username, password, 6-digit TOTP.
- Register / setup: QR enroll via `includes/totp.php` + `includes/totp_ui.php`.
- Password reset: `recover.php` — username + TOTP + new password (no backup codes).
- Legacy admin after deploy: `totp_enroll.php` until `user_totp` row exists; then `migration_drop_recovery_words.sql`.
- Profile → change authenticator: verify current TOTP, scan new QR, re-login.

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

## Distance preference

- Stored as `pref_distance_km` (5–5000). UI slider is **exponential** — fine control nearby, coarse at long range (`includes/distance.php` + `assets/script.js`).

## Deploy (live upgrade)

1. Backup
2. `tools/wipe_non_admin_users.php` (optional fresh start)
3. Migrations (skip applied): `migration_user_totp.sql`, `migration_messenger_swap.sql`, `migration_user_messenger_handles.sql`, `migration_profile_match_prefer_not.sql`, `migration_profile_match_summaries.sql`, plus any older profile migrations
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
| Distance slider | `includes/distance.php`, `assets/script.js` |
| Auth gate | `includes/auth.php` → `require_totp_enrolled()` |
| Maintenance | `tools/maintenance.php`, `purge_expired_swaps()` in auth |
| Wipe | `tools/wipe_non_admin_users.php` |

## Test users

- Password: `TestProfile2026!`
- TOTP: shared secret `JBSWY3DPEHPK3PXP` (RFC 6238 test secret in config)
- Seeder: `includes/test_user_seed.php`, Admin → Test users (200)

## Constants (`includes/config.php`)

- `SWAP_VISIBLE_HOURS` (24), `SWAP_STALE_HOURS` (48)
- `TOTP_WINDOW_STEPS`, `TOTP_RATE_LIMIT`, `TOTP_REVEAL_SESSION_SEC`
- `PREF_DISTANCE_MIN_KM` (5), `PREF_DISTANCE_MAX_KM` (5000)
- `PROFILE_SUMMARY_RATE_LIMIT`, `PROFILE_SUMMARY_RATE_WINDOW`, `PROFILE_SUMMARY_MAX_WORDS`
- `HANDOFF_ENCRYPTION_KEY` in config.local — AES-256-GCM for TOTP secrets, swap payloads, and profile messenger handles

## Legacy / unused DB columns

- `users.profile_summary*`, `profile_card_mode`, `user_card_profile_fields` — not used by current Summary feature (uses `profile_match_summaries` instead).
