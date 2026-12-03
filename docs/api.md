# API Reference

JSON API for the Android fitness-tracking client. This backend serves **no HTML** and
uses **no sessions**; authenticated requests send a Sanctum bearer token.

## Conventions

- Base path: `/api`
- Format: JSON
- Auth: `Authorization: Bearer <token>` (Laravel Sanctum)
- Validation errors: `422` with `{ "message": "...", "errors": { "field": ["..."] } }`
- Unauthenticated: `401`
- Unverified email: `403` with `code: "email_not_verified"`

## Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| POST | `/api/auth/register` | — | Register with email + password (sends a verification email) |
| POST | `/api/auth/login` | — | Log in with email + password |
| POST | `/api/auth/google` | — | Exchange a Google ID token for an API token |
| GET | `/api/auth/user` | Bearer | Current user (includes `profile`) |
| POST | `/api/auth/logout` | Bearer | Revoke the current token |
| GET | `/api/profile` | Bearer | Date of birth, height, and weight |
| PUT/PATCH | `/api/profile` | Bearer | Create or update the profile |
| GET | `/api/email/verify/{token}` | — | Verify an email address |
| POST | `/api/email/resend` | — | Resend the verification link |

### Auth payloads

**Register**

```json
{ "name": "Test User", "email": "test@example.com", "password": "Password123", "password_confirmation": "Password123" }
```

`201 Created` — no API token until the email is verified:

```json
{
  "message": "Account created. Check your email to verify your address.",
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": false, "profile": null }
}
```

**Login**

```json
{ "email": "test@example.com", "password": "Password123" }
```

Unverified account:

```json
{
  "message": "Your email address is not verified. Check your inbox or request a new verification link.",
  "code": "email_not_verified"
}
```

**Google**

```json
{ "id_token": "<google-id-token>" }
```

**Token response** (login/google)

```json
{
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true, "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } },
  "token": "1|plain-text-sanctum-token"
}
```

**Current user**

```json
{ "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true, "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } } }
```

`profile` is `null` until the user records their details.

**Logout**

```json
{ "message": "Logged out." }
```

### Profile payloads

**Get** — `GET /api/profile`:

```json
{ "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } }
```

No profile yet:

```json
{ "profile": null }
```

**Create / update** — `PUT` or `PATCH /api/profile`. All fields are optional on update;
`height` and `height_unit` must be sent together.

```json
{ "date_of_birth": "1995-06-15", "height": 175.5, "height_unit": "cm", "weight": 72.4 }
```

```json
{ "date_of_birth": "1995-06-15", "height": 69.1, "height_unit": "in", "weight": 72.4 }
```

`201 Created` when the profile is first created, `200 OK` when it is updated. The response
is the same `{ "profile": { ... } }` shape. `age` is returned read-only and is calculated
from `date_of_birth`.

| Field | Rules |
|-------|-------|
| `date_of_birth` | `YYYY-MM-DD`; not in the future; within the last 120 years |
| `height` | number; 30–300 when `height_unit` is `cm`, 12–120 when `in` |
| `height_unit` | `cm` or `in` |
| `weight` | number, 1–500 (kilograms) |
| `age` | read-only, derived from `date_of_birth` |

Detailed behaviour: [`features/profile.md`](features/profile.md).

### Email verification payloads

**Verify** — `GET /api/email/verify/{token}` (the URL in the email):

```json
{
  "message": "Email verified. You can now log in.",
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true }
}
```

Invalid, expired, or already-used token → `422` with `errors.token`.

**Resend**

```json
{ "email": "test@example.com" }
```

```json
{ "message": "If that email address is registered, a new verification link has been sent." }
```

Detailed behaviour and security notes: [`features/auth.md`](features/auth.md),
[`features/profile.md`](features/profile.md), and
[`features/email-verification.md`](features/email-verification.md).
