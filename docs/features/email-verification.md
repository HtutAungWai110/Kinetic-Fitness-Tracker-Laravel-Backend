# Feature: Email Verification

Email/password accounts must confirm their address before they can log in. On
registration the API creates a one-time token, stores only its SHA-256 hash, and emails a
verification link. Clicking the link (or calling the same URL from the Android app) marks
the account verified.

Google sign-in accounts skip this: Google has already verified the address, so
`email_verified_at` is set when the account is created.

## Flow

```
POST /api/auth/register
  → user row created (email_verified_at = null)
  → 64-char random token generated
  → only sha256(token) stored in email_verification_tokens
  → email sent with GET http(s)://<host>/api/email/verify/{token}
  → 201 { message, user }        (no API token)

GET /api/email/verify/{token}
  → token found, not expired
  → email_verified_at = now()
  → all tokens for the user deleted
  → 200 { message, user }

POST /api/auth/login
  → verified   → 200 { user, token }
  → unverified → 403 { message, code: "email_not_verified" }
```

## Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| GET | `/api/email/verify/{token}` | — | Consume the emailed token and verify the account |
| POST | `/api/email/resend` | — | Send a new verification link |

Both are rate limited: verify `10` requests/minute, resend `3` requests/minute.

### GET `/api/email/verify/{token}`

This is the URL in the email. The Android app may also call it directly with the token
parsed from the link.

`200 OK`:

```json
{
  "message": "Email verified. You can now log in.",
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true }
}
```

`422 Unprocessable Entity` (`errors.token`):

| Message | Cause |
|---------|-------|
| This verification link is invalid or has already been used. | Unknown token, or the token was already consumed |
| This verification link has expired. Request a new one. | Older than `EMAIL_VERIFICATION_EXPIRE` minutes |

### POST `/api/email/resend`

```json
{ "email": "test@example.com" }
```

Always returns `200` with the same body, whether or not the address exists (no account
enumeration):

```json
{ "message": "If that email address is registered, a new verification link has been sent." }
```

Sending a new link revokes the previous one — only the newest token works. Already
verified accounts are ignored.

### POST `/api/auth/login` (unverified)

`403 Forbidden`:

```json
{
  "message": "Your email address is not verified. Check your inbox or request a new verification link.",
  "code": "email_not_verified"
}
```

The Android app can use `code` to show a "Resend verification email" action.

## Data model

Migration: `2026_12_02_000002_create_email_verification_tokens_table`.
Model: `App\Models\EmailVerificationToken`.

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `user_id` | bigint FK → `users.id` | `cascadeOnDelete` |
| `token_hash` | char(64) | SHA-256 of the emailed token; unique |
| `expires_at` | timestamp | `now() + EMAIL_VERIFICATION_EXPIRE` minutes |
| `created_at` / `updated_at` | timestamps | |

`App\Models\User` implements `MustVerifyEmail` and exposes
`verificationTokens(): HasMany`. Its `sendEmailVerificationNotification()` is overridden to
use `App\Services\EmailVerificationService`.

## Configuration

`config/mail.php` uses Gmail SMTP. Required `.env` variables (names only — never commit
real values):

| Variable | Purpose |
|----------|---------|
| `MAIL_MAILER` | `smtp` |
| `MAIL_SCHEME` | `null` (port 587 negotiates STARTTLS) |
| `MAIL_HOST` | `smtp.gmail.com` |
| `MAIL_PORT` | `587` |
| `MAIL_USERNAME` | Optional; falls back to `ADMIN_EMAIL` |
| `MAIL_PASSWORD` | Optional; falls back to `GOOGLE_APP_PASSWORD` |
| `MAIL_FROM_ADDRESS` | Optional; falls back to `ADMIN_EMAIL` |
| `MAIL_FROM_NAME` | Sender display name |
| `ADMIN_EMAIL` | Gmail address used to send |
| `GOOGLE_APP_PASSWORD` | 16-character Google App Password |
| `EMAIL_VERIFICATION_EXPIRE` | Link lifetime in minutes (default `60`) |
| `APP_URL` | Base URL used when a link is generated outside a request (e.g. CLI) |

The fallbacks live in `config/mail.php` (`env('MAIL_USERNAME') ?: env('ADMIN_EMAIL')`, …)
so the credentials only need to be defined once. Gmail requires the `From` address to be
the authenticated account, which is why both resolve to `ADMIN_EMAIL`.

### Gmail setup

1. Enable 2-Step Verification on the Google account.
2. Create an App Password at <https://myaccount.google.com/apppasswords>.
3. Put the Gmail address in `ADMIN_EMAIL` and the 16-character password in
   `GOOGLE_APP_PASSWORD`.
4. Run `php artisan config:clear` after changing `.env`.

PHP must be able to verify TLS certificates (`curl.cainfo` / `openssl.cafile`), otherwise
SMTP and Google token verification fail.

## Security notes

- Only the SHA-256 hash of the token is stored; the plain token exists only in the email.
- Tokens are single use and are deleted on verification or when a new one is issued.
- Links expire after `EMAIL_VERIFICATION_EXPIRE` minutes.
- Verification and resend are rate limited.
- Resend never reveals whether an address is registered.
- Unverified accounts cannot obtain a Sanctum token.
- Verification tokens are not written to logs.

## Tests

`tests/Feature/Api/Auth/EmailVerificationTest.php` and `RegistrationTest.php`:

- Registration sends the notification and stores exactly one hashed token.
- A valid token verifies the account and clears the tokens.
- Expired, unknown, and reused tokens are rejected.
- Unverified login → `403`; login succeeds after verification.
- Resend revokes the old token and issues a new one.
- Resend for an unknown address returns the generic message and sends nothing.
- Resend for an already verified account sends nothing.

Run: `php artisan test`.

## Known considerations

- Email security scanners (for example Microsoft Safe Links) sometimes prefetch links,
  which would consume a single-use token before the user clicks. If that becomes a
  problem, point the email at an interstitial page that requires a button press.
- The link uses the host of the request that created it (falling back to `APP_URL`
  outside a request). Register from an address the phone can reach — your LAN IP, not
  `localhost`, when testing on a physical device.

## Follow-ups

- Password reset (the `password_reset_tokens` table already exists via Laravel).
- Optional "verification reminder" after N days.
