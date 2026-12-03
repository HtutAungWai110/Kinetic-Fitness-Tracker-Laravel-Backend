# Architecture

> Status: TBD — fill in as the backend is built.

## Overview

Laravel 13 + MySQL backend exposing a JSON API consumed by the Android fitness app.

## Components

| Layer | Responsibility |
|-------|----------------|
| Routes (`routes/`) | HTTP entry points |
| Controllers / Form Requests | Request validation and orchestration |
| Services / Actions | Business logic |
| Models (`app/Models`) | Eloquent persistence |
| MySQL (`laravel_fitness_db`) | Data store |

## Authentication

API-only, stateless token auth (Laravel Sanctum). The Android client authenticates with
email/password or a Google ID token, then sends `Authorization: Bearer <token>`.
No Blade views or session login. See [`features/auth.md`](features/auth.md).

## Email

Transactional email goes through Gmail SMTP (`smtp.gmail.com:587`, STARTTLS) using
`ADMIN_EMAIL` / `GOOGLE_APP_PASSWORD`. Email/password accounts must verify their address
before logging in; verification links are one-time, hashed at rest, and expire after
`EMAIL_VERIFICATION_EXPIRE` minutes. See
[`features/email-verification.md`](features/email-verification.md).

## Decisions

Record architectural decisions as ADRs in [`decisions/`](decisions/).
