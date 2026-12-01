# Handover — Sandgroper Date

## GitHub

- Repo: [https://github.com/oicurmt3/dating](https://github.com/oicurmt3/dating)
- **`main`** — current Sandgroper Date codebase (deploy this)

## Auth (Google / Facebook / passkeys)

- **Migration**: `migration_user_identities.sql` (nullable `users.username` / `password_hash`, table `user_identities`). Configure `GOOGLE_*`, `FACEBOOK_*`, and `SITE_BASE_URL` in `config.local.php` (see example).
- **Display names**: 3–16 characters (`DISPLAY_NAME_*` in `includes/config.php`). Live DBs on `VARCHAR(50)`: run `migration_display_name_length.sql` (renames any name over 16 chars to `user{id}`, then alters the column).
- **Google OAuth how-to (step-by-step)**: `MDfiles/google-oauth-setup.md`
- **Facebook Login how-to (step-by-step)**: `MDfiles/facebook-oauth-setup.md`
- **Login / join**: `index.php` has two sections: **Sign in** (`render_auth_signin_section()`: Google/Facebook login, passkey sign-in, and the "Existing users" link when a switch is off) and **Create account** (`render_auth_signup_section()`: invitation code box when invite-only is on, then Google/Facebook sign-up and passkey create account; Google/Facebook auto-register on first use). `register.php` redirects to `index.php`. WebAuthn via `api.php`, `assets/webauthn.js`, `assets/auth.js`. OAuth callbacks under `auth/`.
- **Profile → Login methods**: link/unlink providers, add/remove passkeys, step-up confirmation (`includes/step_up.php`).
- **`LEGACY_PASSWORD_LOGIN`** is `false` in `includes/config.php` — no password login. Old installs without `user_identities` still fall back to TOTP in code paths that remain for unmigrated DBs only.
- **First admin**: `setup.php?token=…` — username + age, then Google/Facebook/passkey (`includes/setup_admin.php`).
- **Admin locked out (password-only admin, identities never linked)**: `admin_link_recovery.php?token=…` (web) or `tools/transfer_login_to_admin.php` (CLI). Logic in `includes/admin_link_recovery.php`. Remove the web file after recovery.
- **Promote member to admin and retire old admin**: `promote_admin.php?token=…` or `tools/promote_admin_and_retire.php`. Logic in `includes/promote_admin.php`. Remove the web file after use.
- **Admin "Act as"**: `admin/user.php` → `impersonate.php` (`impersonation_start()` / `impersonation_stop()` in `includes/auth.php`); non-admin members only; banner in `includes/layout.php` switches back. Session keys `impersonator_id`, `impersonator_session_version`.
- **Admin users table**: `admin/users.php` — sortable columns (`sort`, `dir`), Gender column, admin rows always first (`u.is_admin DESC`).
- **Member fresh start**: `php tools/wipe_non_admin_users.php` or `migration_wipe_non_admin_users.sql` (keeps `is_admin = 1`).
- **Sensitive actions** (with identities table): username reveal and account delete require recent step-up (passkey or linked OAuth), not TOTP. `recover.php` redirects when identities are enabled.

## Invitation codes

- **Off by default.** `app_settings.invite_only` (0/1). Missing table or missing row means off, so sign-up stays open until an admin switches it on. Run `migration_invitations.sql` (also in `schema.sql`), then `migration_invitation_expiry.sql` (adds `expires_at`; the expiry code needs it).
- **Table** `invitation_codes`: `code` (unique, plain text — members must be able to read it), `owner_user_id`, `used_by_user_id` (unique), `used_at` (NULL = unused), `expires_at` (unused codes stop working after this). FKs are `ON DELETE SET NULL`.
- **Up to 10 live codes per member.** A live code is unused and not expired (14 days, `INVITE_CODE_TTL_DAYS`). `invite_create_code()` adds one, capped at `INVITE_MAX_LIVE_CODES` (10). Used or expired codes free a slot. Profile POST `invite_create` is rate-limited to 20 an hour. `invite_ensure_code()` makes sure a member has at least one live code. `invite_purge_expired()` deletes unused expired codes; used codes are kept. Using a code issues the inviter a new one if they have none live, and the new member gets one, in the same transaction as the account (`invite_register_new_member()`, row locked with `FOR UPDATE`). A failed sign-up does not use the code up. Entering a code only stores it in the session for 30 minutes.
- **Gate**: `identity_login_or_register_oauth()` (Google/Facebook) and `webauthn_signup_register_options()` / `webauthn_signup_register_finish()` (passkey). Returning members sign in with no code. `setup.php` is not gated.
- **Welcome page**: `index.php` code form (CSRF, 10 attempts/minute/IP). `index.php?invite=CODE` prefills. Same error for unknown and already-used codes.
- **Profile → Invite friends** (`render_invite_panel()`, only while invite-only is on): each live code with its expiry date, **New invitation code** (disabled at 10), **Share invite** (Web Share API: title, text with the code, and the invite URL; hidden when the browser has no share sheet; a failed share copies the text and link), plus Copy code and Copy invite link.
- **Admin → Invitations** (`admin/invitations.php`): on/off toggle (audited), "Give codes to members with no live code", counts, latest 200 sign-ups (new member, invited by, code), unused codes.
- **Admin → Sign-in** (`admin/signin_methods.php`, `includes/signin_methods.php`): two switches stored in `app_settings` (`federated_signup`, `federated_signin`), both default **on** when missing. Off = Google/Facebook cannot create accounts / existing members cannot sign in with them (also blocks linking a new one). **Admins are always exempt.** Enforced server-side in `identity_login_or_register_oauth()` and the link branch of the OAuth callbacks; welcome-page buttons are shown inline only when both are on. When either is off, the page shows a hint ("Existing users with Google or Facebook sign in", or sign-in-off text) and a dialog (`auth-existing-dialog` / `auth-admin-dialog` in `includes/auth_entry.php`, opened by `assets/auth.js`). The dialog lists the buttons only when existing-member sign-in is on; otherwise it shows admin-only buttons. ASSET_VERSION 195. The "Existing users" text is a link that opens the dialog (no separate button). Step-up with an already-linked Google/Facebook and `setup.php` are unaffected. Page shows members with no passkey so you know when it is safe to switch sign-in off. Passkey sign-up/sign-in is never affected. No migration needed (uses `app_settings`).
- **Deletion**: `delete_user_data()` removes that member's unused codes. Used codes stay as the sign-up record.

## Messenger usernames

- **Profile storage** (optional): `profile.php` / `profile_setup.php` — WhatsApp + Signal fields via `includes/messenger_profile_fields.php`, saved by `user_messenger_save_from_post()` into encrypted `user_messenger_handles`. **Table required** — run `migration_user_messenger_handles.sql` or `php tools/run_messenger_migration.php`.
- **Validation**: no phones/emails; WhatsApp lowercase `name.smith`; Signal `nickname.01`; Signal share links `https://signal.me/#eu/…` (regex must not use `#` as delimiter — see `messenger_share_link_valid()` in `includes/functions.php`).
- **Share flow** (user-facing wording is "share" / "reveal"; code, tables and config keep the legacy `swap` name): `matches.php` (Matches tab) — inline panel per match: either member shares a username → swap becomes `active` with `visible_until = NULL` (no expiry) → the other reveals it without sharing back; pre-fills from profile if stored. Legacy timed rows still expire via `messenger_swap_clear_if_closed()`; run `migration_swap_persist_until_unmatch.sql` once to clear their expiry. Unmatch (either side) deletes the swap and its entries immediately via `match_unmatch_execute()`; nothing is retained after unmatch. The Matches tab and Sent tab each use one profile picker (`includes/match_swap_panel.php`); the share form sits inside the selected match card (`includes/match_swap_exchange.php`). Sent tab "Clear list" (`match_request_clear_finished()`) deletes only accepted/declined requests. `swap.php` redirects here for old links.
- **Reveal**: `reveal_username.php` — POST JSON; step-up or legacy TOTP via `includes/messenger_swap.php`.
- Tables: `messenger_swaps`, `messenger_swap_entries`, `user_messenger_handles`. Dual-app swap per user: run `migration_messenger_swap_dual_platform.sql` (PK includes `platform`).
- Removed: preset messages, meetups, handoffs, `messages.php`, `meetup.php`.

## Dating-site profiles

- **Purpose**: members add a profile link for other dating sites. Each linked site shows as a pill labelled **See my photos on** on the member's profile (under Show details, below More detail), on match cards, and in their own preview. Viewers open the other site in a new window to see photos, then return here to share messenger usernames. The app never fetches or stores photos.
- **Tables** (`migration_dating_sites.sql`, also in `schema.sql`): `dating_sites` (slug, label, `hosts` newline-separated, `enabled`, `sort_order`) and `user_dating_profiles` (encrypted payload per user + `site_slug`; FK to `dating_sites` is `ON DELETE RESTRICT`). Older live DBs may still have unused `supports_url` / `supports_username` columns; the app ignores them.
- **Code**: `includes/dating_sites.php` (allowlist, validation, save/load, admin save/delete), `includes/dating_profile_fields.php` (Profile section `render_dating_profile_fields()` and pills `render_dating_profile_pills()`), pills also rendered from `includes/profile_fields.php` (`render_public_profile_expand_body()`) and `matches.php`, `admin/dating_sites.php`. Saved through `profile_save_full()`; the Profile form posts `dating_form=1`, and saves are skipped when it is absent (e.g. setup wizard).
- **Validation**: https only; exact host match against that site's hostnames; no user/pass, port or IP; URL rebuilt from scheme + host + path + query (fragment dropped; path max 200; query max 200; `<>"'` and backslashes rejected). Query is kept because profile URLs need it (e.g. POF `viewprofile?profile_id=…`). Links are re-checked on display, so removing a host hides existing links. Usernames were removed.
- **Visibility**: anyone who can view the member's profile (Directory Show details, match card, own preview), not only accepted matches. No step-up. Labelled as not verified. Some sites only show profiles to their own logged-in members, so viewers may need an account there.
- **Admin**: Admin → Dating sites. Disabling hides a site everywhere but keeps member data. A site can only be deleted when no member has data for it. Seed hostnames (bare + `www.`) were not verified; check them.
- **Encryption**: `handoff_aad_dating($userId, $slug)`. Do not change the AAD string.
- **Not built**: ownership verification (bio code), admin export/import of the site list, rate limit on Profile saves.

## Directory profiles

- Cards show **Show details** / **Hide details** (not auto trait teaser). Expand loads traits via `member_profile_expand.php` — plain list, **no signal dots**.
- **Admin → Dashboard → AI features** toggles DeepSeek for Profile fields suggestions (`app_settings` table, `migration_ai_settings.sql`). Off = heuristic fallback.

## Performance (admin)

- **Admin → Performance** (`admin/performance.php`) — directory-eligible counts, lightweight DB probes, and scale warnings. Admin login required.

## Hard rules (admin)

- Page: **Admin → Hard rules** (`admin/profile_matching.php`). Help text lives in `includes/profile_catalog_admin_help.php`.
- Runtime filter uses **`profile_hard_rules`** only (`includes/directory_prefs.php` + `includes/profile_hard_rules.php`). Always on — no match %, no ranking sort.
- Seeded types: gender/looking-for, age range, distance, Essential, Deal breaker, plus default children clash. Add **field clash** rules for option pairs.
- After adding or renaming options on **Profile fields**, update clash-pair slugs on Hard rules if needed.
- Saving a field or option runs AI suggestions (`includes/profile_field_ai.php`, DeepSeek + heuristic fallback). The field/option edit grid lists hard rules that reference that field.
- Legacy tables (`profile_matching_rules`, `profile_compat_rules`, `profile_matching_settings`) may remain in DB but are not used for the member Directory.
- Full reference: **[MATCHING.md](MATCHING.md)**.
- **Import / export** — matching section exports/imports `hard_rules` only (version 2). Users files omit passwords, TOTP, and messenger handles.

## Distance preference

- Stored as `pref_distance_km` (5–5000). UI slider is **exponential** — fine control nearby, coarse at long range (`includes/distance.php` + `assets/script.js`). Enforced by the `distance` hard rule (can be deactivated in admin).

## Deploy (live upgrade)

1. Backup
2. `tools/wipe_non_admin_users.php` (optional fresh start)
3. Migrations (skip applied): `migration_user_totp.sql`, `migration_login_totp_optional.sql`, `migration_profile_score_age_component.sql`, `migration_profile_hard_rules_defaults.sql`, `migration_hard_rules_age_range.sql` (existing installs), `migration_profile_matching_enabled.sql`, `migration_profile_matching_rules.sql`, `migration_messenger_swap.sql`, `migration_user_messenger_handles.sql`, `migration_match_request_swap.sql`, `migration_match_unmatch_retention.sql`, `migration_swap_history_and_reports.sql`, `migration_swap_viewer_reveals.sql`, `migration_profile_match_prefer_not.sql`, `migration_ai_settings.sql`, `migration_swap_persist_until_unmatch.sql`, `migration_dating_sites.sql`, `migration_invitations.sql`, `migration_invitation_expiry.sql`, plus any older profile migrations
4. Upload code; bump `ASSET_VERSION` when CSS/JS change
5. Admin TOTP enroll if needed
6. `migration_drop_recovery_words.sql`
7. Optional test seed (TOTP secret `TEST_TOTP_SECRET` in config)

## Key files

| Area | Files |
|------|--------|
| TOTP | `includes/totp.php`, `includes/totp_ui.php`, `totp_enroll.php` |
| Messenger profile | `includes/user_messenger.php`, `includes/messenger_profile_fields.php` |
| Swap | `includes/messenger_swap.php`, `includes/messenger_swap_history.php`, `includes/match_swap.php`, … — swap **updates** with partner **past usernames** (only if viewer revealed before that batch was superseded); display name **locked** after set; **dishonest_swap** via Safety → Report a user (optional `reports.match_id` column for future use) |
| Dating sites | `includes/dating_sites.php`, `includes/dating_profile_fields.php`, `admin/dating_sites.php`, `migration_dating_sites.sql` |
| Invitations | `includes/invitations.php`, `admin/invitations.php`, `migration_invitations.sql`, `migration_invitation_expiry.sql`, welcome form in `index.php` |
| Sign-in methods | `includes/signin_methods.php`, `admin/signin_methods.php`, `includes/auth_entry.php` |
| Profile expand | `includes/profile_fields.php`, `member_profile_expand.php` |
| My match example | `render_profile_match_legend()` in `includes/profile_fields.php` (demo button markup); `startMatchCycleDemos()` in `assets/script.js` (1-second loop, skipped when reduced motion is on); `.match-cycle-demo*` in `assets/style.css`. Not a form control, so nothing it shows is saved. |
| Hard rules / Directory | `admin/profile_matching.php`, `includes/directory_prefs.php`, `includes/profile_hard_rules.php`, `directory.php` |
| Public pages / footer | `includes/layout.php` — **Why us** (`articles.php`), **FAQ** (`faq.php`), **Terms** (`terms.php`), **Privacy** (`privacy.php`); SEO titles in `includes/seo.php` |
| Promo articles | `articles.php`, `includes/promo_articles.php` — series kicker **Why us**; Why us Sandgroper vs other apps pros/cons block from `promo_compare_html()` (`promo_pros()`, `promo_other_apps_cons()`) |
| Safety (block/report) | `matches.php?tab=safety` (`tab=blocks` redirects), `user_block()` / `user_unblock()` / `user_blocked_list()` in `includes/functions.php` |
| Admin Safety | `admin/safety.php` — blocks + reports (dismiss/suspend). `admin/reports.php` and `admin/audit.php` redirect here. |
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

- `SWAP_STALE_HOURS` (48) — pending swaps only. `SWAP_VISIBLE_HOURS` (24) is legacy and no longer applied to new shares
- `TOTP_WINDOW_STEPS`, `TOTP_RATE_LIMIT`, `TOTP_REVEAL_SESSION_SEC`
- `PREF_DISTANCE_MIN_KM` (5), `PREF_DISTANCE_MAX_KM` (5000)
- `ADMIN_IMPORT_RATE_LIMIT` (10/hour), `ADMIN_IMPORT_MAX_BYTES` (8 MB)
- `ADMIN_FIELD_AI_RATE_LIMIT` (20/hour) for field matching suggestions
- `HANDOFF_KEY_FILE` in config.local — path to the AES-256-GCM key file outside the web root (live: `/home/perthrel/private/handoff.key`). Fallbacks: env `SANDGROPER_HANDOFF_KEY`, inline `HANDOFF_ENCRYPTION_KEY`. Rotation: `HANDOFF_KEY_PREVIOUS_FILE` / `HANDOFF_ENCRYPTION_KEY_PREVIOUS`

## Data security model

- **Hashed (irreversible):** passwords (`password_hash`), rate-limit keys/IPs (SHA-256).
- **AES-256-GCM encrypted** (key from `HANDOFF_KEY_FILE`, outside the web root): TOTP secrets (`user_totp`), messenger usernames (`user_messenger_handles`, `messenger_swap_entries`, `match_request_swap_entries`), and dating-site profile links (`user_dating_profiles`). Each value is bound via AAD to its row (`handoff_aad_swap/request/profile/totp/dating` in `includes/functions.php`); decrypt tries every ring key, then empty AAD for legacy rows. Do not change the AAD strings or existing rows become unreadable.
- **Intentionally plain:** profile catalog slugs (`user_profile_values`), match prefs, suburb/lat-lng (public suburb centroids, not GPS), display names (shown publicly; not the encrypted messenger usernames or dating-site links), and invitation codes (`invitation_codes`, because the member has to read and share them). Catalog slugs and prefs must stay plain — Directory SQL filters and PHP matching compare them directly, and the slugs come from a public catalog so encrypting them adds no real secrecy. There are no real names, emails, or phone numbers anywhere in the DB.
- **File-level protection:** `.htaccess` denies `backups/`, `logs/`, `data/`, `includes/`, `tools/`, all `.sql`/`.log`/`.bak`/`.md` files, and dotfiles; HSTS is set. `db_write_backup_file()` / `db_try_mysqldump()` and the error logger drop a `Require all denied` `.htaccess` into their folders. Never leave real DB dumps in the webroot — keep them in `backups/` locally and off the live server.

## Legacy / unused DB columns

- `users.profile_summary*`, `profile_card_mode`, `user_card_profile_fields`, `profile_match_summaries` — leftover from removed Directory Summary feature.
