# Feature: Authentication (API)

Token-based authentication for the Android client. **This backend is API-only** — it
returns JSON and has no Blade views or session login.

Two sign-in paths:

1. **Email + password** — register and log in.
2. **Google Sign-In** — the Android app sends a Google **ID token**, the API verifies it.

All authenticated endpoints use **Laravel Sanctum** personal access tokens sent as
`Authorization: Bearer <token>`.

## Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| POST | `/api/auth/register` | — | Create an account and send a verification email |
| POST | `/api/auth/login` | — | Log in with email + password and return a token |
| POST | `/api/auth/google` | — | Exchange a Google ID token for an API token |
| GET | `/api/auth/user` | Bearer | Return the authenticated user |
| POST | `/api/auth/logout` | Bearer | Revoke the current token |

Email verification has its own endpoints and rules — see
[`email-verification.md`](email-verification.md).

### POST `/api/auth/register`

```json
{
  "name": "Test User",
  "email": "test@example.com",
  "password": "Password123",
  "password_confirmation": "Password123"
}
```

`201 Created`:

```json
{
  "message": "Account created. Check your email to verify your address.",
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": false, "profile": null }
}
```

No API token is issued at registration. The account must be verified first (the API
emails a one-time link). Validation: unique email, password min 8 with mixed case +
numbers, confirmed.

### POST `/api/auth/login`

```json
{ "email": "test@example.com", "password": "Password123" }
```

`200 OK`: `{ user, token }`. Invalid credentials → `422` with `errors.email`.
Unverified account → `403` with `code: "email_not_verified"`.
Rate limited: 5 attempts per email + IP, plus `throttle:10,1` on the route.

### POST `/api/auth/google`

The Android app obtains an ID token from Google Sign-In and sends it:

```json
{ "id_token": "<google-id-token>" }
```

`200 OK`: `{ user, token }`. The user is created on first sign-in or linked by
`google_id` / verified email. Google has already verified the address, so these accounts
are created with `email_verified_at` set and skip email verification.

### GET `/api/auth/user`

`Authorization: Bearer <token>` → `200 OK`:

```json
{ "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true, "profile": null } }
```

Missing/invalid token → `401 Unauthorized`.

### POST `/api/auth/logout`

`Authorization: Bearer <token>` → deletes the current token and returns
`{ "message": "Logged out." }`. The token cannot be used again.

## Google ID token verification

`App\Services\GoogleTokenVerifier` calls Google's tokeninfo endpoint, which validates the
token signature and expiry, then enforces:

- `aud` equals `services.google.client_id` (prevents tokens minted for other apps)
- `iss` is `accounts.google.com`
- `email_verified` is true
- `sub` and `email` are present

Only `GOOGLE_CLIENT_ID` is required for this flow. `GOOGLE_CLIENT_SECRET` and
`GOOGLE_REDIRECT_URI` are not used by native ID-token sign-in.

The client ID must be the **server/web client ID** the Android app passes to
`GoogleSignInOptions.requestIdToken(...)`.

The server must be able to make outbound HTTPS requests to Google. If PHP has no CA
bundle configured, the call fails and the endpoint returns `503`. Set `curl.cainfo` and
`openssl.cafile` in `php.ini` to a `cacert.pem` file (see the Postman section below).

## Testing with Postman

The endpoint needs a **real Google ID token** — you cannot type a fake one. Tokens expire
after about an hour, so mint a fresh one each time.

### 1. Get an ID token (OAuth 2.0 Playground)

1. Google Cloud Console → **APIs & Services → Credentials** → open the OAuth 2.0 client
   whose ID is `GOOGLE_CLIENT_ID` (type *Web application*).
2. Under **Authorized redirect URIs** add `https://developers.google.com/oauthplayground`.
3. Open <https://developers.google.com/oauthplayground> → gear icon →
   tick **Use your own OAuth credentials** → paste the client ID and secret.
4. In **Input your own scopes** enter `openid email profile` → **Authorize APIs** →
   sign in with the Google account you want to test.
5. Click **Exchange authorization code for tokens**. The JSON response contains
   `id_token` — copy that value (not `access_token`).

Alternative: run the Android app, log the ID token it receives, and paste that in.

### 2. Send the request

| Field | Value |
|-------|-------|
| Method | `POST` |
| URL | `http://localhost:8000/api/auth/google` |
| Auth | **No Auth** |
| Header | `Content-Type: application/json` |
| Header | `Accept: application/json` |
| Body | raw → JSON |

```json
{ "id_token": "eyJhbGciOiJSUzI1NiIs..." }
```

A `200 OK` returns `{ "user": {...}, "token": "1|..." }`. Use that token on
`GET /api/auth/user` with header `Authorization: Bearer 1|...`.

### Common responses

| Status | Message | Cause |
|--------|---------|-------|
| 422 | The id token field is required. | Body is not raw JSON, or the key is misspelled |
| 422 | The Google token is invalid or has expired. | Stale token, truncated paste, or an access token instead of an ID token |
| 422 | The Google token was issued for a different application. | `aud` ≠ `GOOGLE_CLIENT_ID` (often the Android client ID instead of the web client ID) |
| 422 | Google has not verified this email address. | Account email is not verified |
| 422 | This email is already linked to another Google account. | Conflicting `google_id` |
| 429 | Too Many Attempts. | Route throttle (`10` requests per minute) |
| 503 | Unable to verify the Google token right now. | Server could not reach Google (network, proxy, or missing CA bundle) |

If you changed `.env`, run `php artisan config:clear` (or `config:cache`) before retrying.
Each successful call creates a new `personal_access_tokens` row.

## Data model

`users` (base migration + `2026_12_02_000001_add_google_id_to_users_table`):

| Column | Notes |
|--------|-------|
| `google_id` | Google `sub`; nullable, unique |
| `avatar` | Google picture URL; nullable |
| `password` | Hashed; random for Google-only accounts |
| `email_verified_at` | Set for Google users |

`personal_access_tokens` — Sanctum tokens (`user_id`, `name`, `token`, `abilities`, …).

`user_profiles` — optional date of birth, height, and weight, one row per user. See
[`profile.md`](profile.md).

`email_verification_tokens` — one-time email verification tokens
(`user_id`, `token_hash`, `expires_at`). See
[`email-verification.md`](email-verification.md).

## Security notes

- Passwords hashed with the `hashed` cast; never stored in plain text.
- API is stateless: no session cookie or CSRF token is required for `/api/*`.
- Login attempts are rate limited.
- Email/password accounts must verify their email before logging in.
- Google tokens are audience- and issuer-checked and must have a verified email.
- `google_id` is unique; a conflicting link is rejected.
- Logout deletes the current access token.
- `password` and `remember_token` are hidden from serialization.

## Tests

`tests/Feature/Api/Auth/`:

- `RegistrationTest` — register sends a verification email, password rules, unique
  email, only the token hash is stored.
- `AuthenticationTest` — login, invalid password, auth guard, logout revocation.
- `EmailVerificationTest` — verify, expiry, single use, login gating, resend.
- `GoogleAuthTest` — ID token sign-in, account linking, audience mismatch, unverified
  email, invalid token, and Google outage → `503` (HTTP faked).

Run: `php artisan test`.

## Follow-ups

- Password reset and email verification endpoints.
- Token expiry/refresh policy if needed.
- Account settings (set a password for Google-only accounts).
