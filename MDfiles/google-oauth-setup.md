# Google OAuth setup (Sign in with Google)

Reusable checklist for **Sandgroper Date** or any similar PHP site using the authorization-code flow with scope **`openid`** only (anonymous `sub` — no email/name stored).

Facebook Login for the same app: **`MDfiles/facebook-oauth-setup.md`**.

Official references:

- [OAuth 2.0](https://developers.google.com/identity/protocols/oauth2)
- [Sign in with Google branding](https://developers.google.com/identity/branding-guidelines)
- [User type (Internal vs External)](https://support.google.com/cloud/answer/15549257)

---

## 1. Decide your public base URL

Pick the **HTTPS** URL where the app lives, **no trailing slash**:

| Install location | Example `SITE_BASE_URL` |
|------------------|-------------------------|
| Subfolder on domain | `https://sandgroper.net/date` |
| Domain root | `https://example.com` |
| Staging | `https://staging.example.com/app` |

Everything below uses:

```text
{SITE_BASE_URL}/auth/google_callback.php
```

For Sandgroper Date, callback file is `auth/google_callback.php` under the webroot. Another project may use a different path — register **that exact URL** in Google.

---

## 2. Google Cloud project

1. Open [Google Cloud Console](https://console.cloud.google.com/).
2. Create or select a project (one project per product/environment is fine; you can also use separate projects for staging vs production).

---

## 3. Google Auth Platform (OAuth consent)

In the console, open **Google Auth Platform** (under **Management**; older UI: **APIs & Services → OAuth consent screen**).

### Audience (user type)

| Type | Use when |
|------|----------|
| **External** | Public website — anyone with a Google account (after testing/publish). **Use this for dating sites and most web apps.** |
| **Internal** | Only users in *your* Google Workspace organisation. Not for public members. |

Choose **External**.

### Branding

- App name, support email, developer contact.
- **Privacy policy URL** (required for production): e.g. `https://sandgroper.net/date/privacy.php` (site footer link text: **Privacy**; page H1: Privacy Policy). Terms: `{SITE_BASE_URL}/terms.php` (**Terms**).
- App domain: your site host (e.g. `sandgroper.net`).

### Test users (while app is in **Testing**)

Add every Google account you will use to sign in during testing. Others see “access blocked” until you publish or add them as test users.

### Scopes

This app only needs **OpenID** (`openid`). Do **not** add Gmail, email, profile, or People API scopes unless you change the code.

---

## 4. Create OAuth client ID

**Google Auth Platform → Clients → Create client**

| Field | Value |
|-------|--------|
| Application type | **Web application** |
| Name | Any label for the console (e.g. `My Site – production web`) |

### Authorised JavaScript origins

Optional for server-side redirect login (link to `auth/google.php`). If you add one, use **origin only — no path, no trailing slash**:

```text
https://sandgroper.net
```

**Invalid:** `https://sandgroper.net/date` or `https://sandgroper.net/`

### Authorised redirect URIs (required)

Full URL to your callback script — **include subfolder if the app is not at domain root**:

```text
https://sandgroper.net/date/auth/google_callback.php
```

Must match **character-for-character** what the server sends (scheme, host, path). This is the #1 cause of `redirect_uri_mismatch`.

Create the client. Copy:

- **Client ID** → ends with `.apps.googleusercontent.com`
- **Client secret** → starts with `GOCSPX-`

Store them in server config only (see §6). You can download a JSON backup; do **not** put that file in the public webroot or git.

---

## 5. Server / app configuration (Sandgroper Date)

1. Run **`migration_user_identities.sql`** on the database (once).
2. In **`includes/config.local.php`** (gitignored, on cPanel):

```php
define('SITE_BASE_URL', 'https://sandgroper.net/date');

define('GOOGLE_CLIENT_ID', 'YOUR_CLIENT_ID.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'GOCSPX-....');
```

3. Upload code including `auth/google.php` and `auth/google_callback.php`.
4. Ensure **HTTPS** is active.

Buttons appear on login/join when both ID and secret are set.

---

## 6. Verify

1. Add your Gmail as a **test user** (if still in Testing).
2. Open `{SITE_BASE_URL}/index.php` → **Sign in with Google**.
3. After consent, you should land logged in (or profile setup for new users).

| Symptom | Fix |
|---------|-----|
| `redirect_uri_mismatch` | Redirect URI in Google = `SITE_BASE_URL` + `/auth/google_callback.php` |
| Access blocked / app not verified | Add test user or publish app |
| No Google button | Empty/missing `GOOGLE_*` in `config.local.php` or file not on server |
| Sign-in expired | Retry; OAuth state TTL is short |

Optional: `{SITE_BASE_URL}/health.php` — confirms DB/bootstrap; does not validate OAuth keys.

---

## 7. Go live (all users)

While **Testing**, only listed test users can sign in.

When ready for everyone:

1. Complete any **OAuth consent** / verification steps Google requests (minimal `openid`-only apps are often simpler than apps requesting sensitive scopes).
2. Move app to **Production** / **Publish** in Google Auth Platform.

---

## 8. Reuse on another website

Use a **new OAuth client** (or new project) per site/environment. Do not reuse redirect URIs across unrelated domains.

| Item | Site A | Site B |
|------|--------|--------|
| `SITE_BASE_URL` | `https://a.com/date` | `https://b.com` |
| Redirect URI | `https://a.com/date/auth/google_callback.php` | `https://b.com/auth/google_callback.php` |
| `GOOGLE_CLIENT_ID` / secret | Client A | Client B |

Update your app’s callback path in Google if the new site uses a different file layout.

---

## 9. Security habits

- Never commit `config.local.php`, client secret JSON, or secrets in git.
- Rotate client secret in **Clients → your client → Reset secret** if leaked.
- Remove **`SETUP_TOKEN`** from config after first admin setup.
- After cutover, admin should sign in via Google/passkey; keep `LEGACY_PASSWORD_LOGIN` off in production.

---

## 10. Sandgroper Date–specific paths

| Purpose | URL |
|---------|-----|
| Login | `{SITE_BASE_URL}/index.php` |
| Register | `{SITE_BASE_URL}/register.php` |
| Link Google (logged in) | `{SITE_BASE_URL}/auth/google.php?mode=link` |
| First admin (no admin yet) | `{SITE_BASE_URL}/setup.php?token=…` then Google with `mode=setup` |
| Profile login methods | `{SITE_BASE_URL}/profile.php#login-methods` |

Deploy checklist: **`DEPLOY.md`**. Code overview: **`handover.md`**.

**Sign-in button art:** Official Google PNG/SVG bundles live in `signin-assets/` (source). Deployed copies used by the site are under **`assets/signin/google/`** (Neutral, pill, “Sign in with Google”).
