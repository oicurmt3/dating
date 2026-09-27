# Facebook Login setup (Meta for Developers)

Step-by-step checklist for **Sandgroper Date** (or a similar PHP app) using Facebook’s **authorization code** flow. The app requests scope **`public_profile`** only and stores the anonymous Facebook user **`id`** — not name, email, or friends.

Official references:

- [Facebook Login for the web](https://developers.facebook.com/docs/facebook-login/web)
- [Manually Build a Login Flow](https://developers.facebook.com/docs/facebook-login/guides/advanced/manual-flow)
- [App Review](https://developers.facebook.com/docs/app-review)

Google sign-in for the same app: **`MDfiles/google-oauth-setup.md`**.

---

## 1. Decide your public base URL

Use the same **`SITE_BASE_URL`** as Google OAuth — **HTTPS**, **no trailing slash**:

| Install location | Example `SITE_BASE_URL` |
|------------------|-------------------------|
| Subfolder on domain | `https://sandgroper.net/date` |
| Domain root | `https://example.com` |

Sandgroper Date sends this **exact** redirect URI to Meta:

```text
{SITE_BASE_URL}/auth/facebook_callback.php
```

Example production:

```text
https://sandgroper.net/date/auth/facebook_callback.php
```

**Do not** register `index.php` as the redirect URI. This codebase always uses `auth/facebook_callback.php` (see `includes/facebook_oauth.php` and `DEPLOY.md`).

---

## 2. Create a Meta app

1. Open [Meta for Developers](https://developers.facebook.com/).
2. **My Apps → Create App**.
3. Choose a use case that includes **Facebook Login** (e.g. “Authenticate and request data from users” / consumer login — labels change over time; you need **Facebook Login** product on the app).
4. Name the app (member-facing name can match your site branding later under **App settings → Basic**).

Use **separate apps** for production vs staging when URLs differ.

---

## 3. Add Facebook Login product

1. In the app dashboard, add product **Facebook Login** (if not already added).
2. Open **Facebook Login → Settings** (or **Use cases → Customize → Facebook Login → Settings**).

### Valid OAuth Redirect URIs (required)

Add the full callback URL (subfolder included):

```text
https://sandgroper.net/date/auth/facebook_callback.php
```

Must match **character-for-character** what PHP sends (`facebook_redirect_uri()` = `SITE_BASE_URL` + `/auth/facebook_callback.php`).

### Client OAuth login

Enable **Client OAuth login** / web OAuth as required by the current Meta UI so browser redirects work.

---

## 4. App settings (Basic)

**Settings → Basic**

| Field | Guidance |
|-------|----------|
| **App ID** | → `FACEBOOK_APP_ID` in `config.local.php` |
| **App secret** | → `FACEBOOK_APP_SECRET` (show secret once; store only on server) |
| **App domains** | Your site host, e.g. `sandgroper.net` (no `https://`, no path) |
| **Privacy policy URL** | `{SITE_BASE_URL}/privacy.php` (footer link: **Privacy**) |
| **Terms of Service URL** | `{SITE_BASE_URL}/terms.php` (footer link: **Terms**) |
| **User data deletion** | URL or instructions for account deletion (see **privacy.php** / admin contact) |

Add **Website** platform if prompted: site URL `https://sandgroper.net/date/` (trailing slash on site URL is fine here; **redirect URI** still has no trailing slash before `auth/`).

### Domain verification (optional but useful)

Meta may ask you to verify the domain:

1. **Business settings** or app **Settings** → domain verification.
2. Copy the meta tag **content** value into `config.local.php`:

```php
define('FACEBOOK_DOMAIN_VERIFICATION', 'paste_meta_tag_content_here');
```

The site outputs `<meta name="facebook-domain-verification" …>` from `includes/layout.php`.

---

## 5. Permissions / scopes

Sandgroper Date requests only:

```text
public_profile
```

The server then calls Graph API `GET /me?fields=id` and stores **only** the numeric **`id`** in `user_identities` — no email, name, or picture.

Do **not** add `email` or extended permissions unless you change the code and privacy policy.

For **development**, default permissions are usually enough for testers listed on the app.

For **live** public login, Meta may require **App Review** for certain permissions; `public_profile` is typically available for login, but follow the dashboard prompts for your app mode (**Development** vs **Live**).

---

## 6. Server / app configuration (Sandgroper Date)

1. Run **`migration_user_identities.sql`** on the database (once).
2. In **`includes/config.local.php`** (gitignored):

```php
define('SITE_BASE_URL', 'https://sandgroper.net/date');

define('FACEBOOK_APP_ID', 'YOUR_NUMERIC_APP_ID');
define('FACEBOOK_APP_SECRET', 'YOUR_APP_SECRET');
```

3. Upload:

   - `auth/facebook.php` (starts login / link / step-up / setup)
   - `auth/facebook_callback.php` (OAuth callback)
   - `includes/facebook_oauth.php`, `includes/oauth_state.php`, `includes/identity.php`

4. **HTTPS** must be active (cookies and OAuth).

The **Continue with Facebook** button on the welcome page appears when both `FACEBOOK_APP_ID` and `FACEBOOK_APP_SECRET` are set (`auth_oauth_configured('facebook')`).

Graph API version in code: **v21.0** (see `includes/facebook_oauth.php`).

---

## 7. Verify login

1. Add your Facebook account as a **Tester** (or **Admin/Developer**) on the app while in **Development** mode.
2. Open `{SITE_BASE_URL}/index.php` → **Continue with Facebook**.
3. After consent, the browser should hit:

   `…/auth/facebook_callback.php?code=…&state=…`

   then redirect into the app (profile setup for new users, Directory if profile complete).

| Symptom | Likely fix |
|---------|------------|
| Redirect URI mismatch | Meta **Valid OAuth Redirect URIs** = `{SITE_BASE_URL}/auth/facebook_callback.php` exactly |
| Stuck on Welcome with `#_=_` only | Callback never received `?code=` — wrong redirect URI in Meta, or OAuth landed on `index.php` instead of callback |
| “Facebook sign-in is not configured” | Missing/empty `FACEBOOK_*` in `config.local.php` on server |
| “Sign-in expired” / state errors | Retry; complete flow within OAuth state TTL; check session cookies (HTTPS, `SameSite=Lax`) |
| “That Facebook account is not linked” (step-up) | Step-up must use the **same** Facebook account already linked under **Profile → Login methods** |

### Temporary debug (production only briefly)

In `config.local.php`:

```php
define('OAUTH_CALLBACK_DEBUG', true);
```

Deploy callback files and `includes/oauth_callback_debug.php`. A successful hit to the callback returns JSON like `"message": "Hit facebook callback!"` with `"has_code": true`. **Turn debug off** when finished.

If JSON appears on **Welcome** (`index.php`) instead, Meta is not redirecting to the callback URL — fix **Valid OAuth Redirect URIs**, not Welcome.

Optional: `{SITE_BASE_URL}/health.php` — DB/bootstrap only; does not validate Facebook keys.

---

## 8. Modes (same Facebook app, different `mode=`)

| `auth/facebook.php?mode=` | Who | Purpose |
|---------------------------|-----|---------|
| `login` (default) | Guest | Sign in or auto-register |
| `link` | Logged-in member | **Profile → Login methods** — link Facebook |
| `step_up` | Logged-in member | Confirm identity (reveal username, delete account); `return=` app-relative path |
| `setup` | First admin flow | `setup.php?token=…` |

Step-up return URLs must be app-relative (e.g. `profile.php#login-methods`, `matches.php?tab=matches#match-5`).

---

## 9. Go live (all Facebook users)

1. Complete **App Review** and switch app to **Live** when Meta requires it for your configuration.
2. Fill **Data use** / privacy questionnaire honestly (anonymous ID only, no email storage).
3. Ensure **Privacy** and **Terms** URLs on the live site match what you entered in Meta.

While the app is in **Development**, only roles/testers you add in the Meta dashboard can log in.

---

## 10. Sandgroper Date–specific paths

| Purpose | URL |
|---------|-----|
| Welcome / login | `{SITE_BASE_URL}/index.php` |
| Link Facebook | `{SITE_BASE_URL}/auth/facebook.php?mode=link` |
| Step-up confirm | `{SITE_BASE_URL}/auth/facebook.php?mode=step_up&return=…` |
| OAuth callback | `{SITE_BASE_URL}/auth/facebook_callback.php` |
| Login methods UI | `{SITE_BASE_URL}/profile.php#login-methods` |
| First admin | `{SITE_BASE_URL}/setup.php?token=…` (then Facebook with `mode=setup`) |

Deploy checklist: **`DEPLOY.md`**. Developer overview: **`handover.md`**.

**Button art:** Facebook pill + logo under **`assets/signin/facebook/`** (source bundles in `signin-assets/`).

---

## 11. Security habits

- Never commit `config.local.php`, App Secret, or access tokens to git.
- Reset **App secret** in Meta if leaked; update server config.
- Remove **`SETUP_TOKEN`** after first admin setup.
- Keep **`LEGACY_PASSWORD_LOGIN`** off in production.
- Disable **`OAUTH_CALLBACK_DEBUG`** after troubleshooting.

---

## 12. Reuse on another website

Use a **new Meta app** (or clearly separate environment) per domain/install.

| Item | Site A | Site B |
|------|--------|--------|
| `SITE_BASE_URL` | `https://a.com/date` | `https://b.com` |
| Redirect URI | `https://a.com/date/auth/facebook_callback.php` | `https://b.com/auth/facebook_callback.php` |
| `FACEBOOK_APP_ID` / secret | App A | App B |
