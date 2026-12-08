# API Contract: Authentication (Increment 2)

**Base URL (local)**: `http://localhost:8000`. **Version prefix**: `/api/v1`. **Format**: JSON (UTF-8).

**Decisions**: D-AUTH.1, D-AUTH.5, D-AUTH.7. **Spec**: FR-062 to FR-069. **Data shapes**:
[data-model.md](../data-model.md) (`RegisterInput`, `LoginInput`, `AccountRepresentation`).

These are the only authentication endpoints. No placeholder endpoints exist for deferred features (password
reset, email verification, Google, or token issuance), and none may be added without a spec change.

## Client requirements (all requests)

| Requirement | Value |
|---|---|
| Origin | An allowlisted frontend origin (local: `http://localhost:3000`). It must be a Sanctum stateful domain. |
| Credentials | Cookies are included (`credentials: 'include'`). |
| Headers | `Accept: application/json`, `X-Requested-With: XMLHttpRequest`. Add `Content-Type: application/json` on POST. |
| CSRF | Every POST carries `X-XSRF-TOKEN` = the URL-decoded value of the `XSRF-TOKEN` cookie |
| Bearer tokens | Never sent or received by the web client |
| Caching | The client uses `cache: 'no-store'`. Every `/api/v1/auth/*` response carries `Cache-Control: no-store, private`. |

## Status precedence

When several conditions apply, the first matching row wins.

1. 419: CSRF token missing or mismatched (POST only)
2. 429: rate limit exceeded
3. 401: not authenticated (protected endpoints)
4. 409: already authenticated with an **active** account (guest-only endpoints). A non-active account's session or
   remembered sign-in is ended here instead, and the request continues as a guest.
5. 403: registration unavailable, or account restricted
6. 422: validation failed
7. 401: credentials incorrect (login)
8. Success

Unexpected server failure → 500 at any point.

**Per-endpoint evaluation order** (where it refines the generic list):

| Endpoint | Order |
|---|---|
| register | 419 → 429 (per IP) → 409 → 403 (availability) → 422 → 201 |
| login | 419 → 429 (attempts per IP) → 409 → 422 → 429 (failure limit per email and IP; needs the validated, normalized email) → 401 (credentials) → 403 (restricted, only after a correct password) → 200 |
| me | (an expired remembered-session marker ends the session first) → 401 → 403 (restricted) → 429 (per user) → 200 |
| logout | (an expired remembered-session marker ends the session first) → 401 → 429 (per user) → 200, for active and restricted accounts alike |

An expired or missing-expiry remember cookie never restores authentication on any endpoint, including the
guest-only ones (research R19 revision). So it can never cause a 409. A still-valid remember cookie (or session) of
a non-active account never causes a 409 either: on a guest-only endpoint it is revoked and the request continues as
a guest (FR-060, final review 2026-12-08).

## Error body shapes

These follow the framework conventions; there is no custom envelope.

```json
// 422
{ "message": "The email field must be a valid email address.", "errors": { "email": ["Enter an email address like name@example.com."] } }
// 401 / 403 / 409 / 419 / 429 / 500
{ "message": "<safe human-readable message>" }
```

- 429 responses include the `Retry-After` header (seconds). Framework throttles also include `X-RateLimit-Limit`
  and `X-RateLimit-Remaining`.
- No error body ever contains SQL, exception class names, stack traces, file paths, passwords, hashes, or tokens,
  regardless of `APP_DEBUG`.

---

## 1. `GET /sanctum/csrf-cookie`: initialize CSRF

| | |
|---|---|
| Access | Public |
| Rate limit | 60 per minute per IP (`throttle:csrf`) |
| Success | **204 No Content**. Sets the `XSRF-TOKEN` cookie (script-readable by design) and the session cookie (HTTP-only). |
| Errors | 429 |

## 2. `POST /api/v1/auth/register`: create account (local development only)

| | |
|---|---|
| Access | Guest only. Requires `APP_ENV=local` **and** `BRIGHTPATH_DEV_REGISTRATION=true`. |
| Rate limit | 5 per minute per IP (`throttle:register`) |
| Body | `RegisterInput`: `first_name`, `last_name`, `email`, `password`, `password_confirmation` |

**201 Created**: the user is signed in, the session ID is regenerated, and no Remember Me is set.

```json
{
  "message": "Your account has been created.",
  "data": {
    "id": 1,
    "email": "maria.santos+demo@example.com",
    "email_verified_at": null,
    "status": "active",
    "profile": { "first_name": "María José", "last_name": "Dela Cruz" }
  }
}
```

| Status | When | Body `message` (example) |
|---|---|---|
| 409 | Already signed in with an active account | "You're already signed in." |
| 403 | Registration not available in this environment | "Registration is not available." |
| 422 | Validation failed (see the field error copy below) | Framework summary |
| 419 / 429 / 500 | As above | — |

Field error copy for 422 (the frontend shows these verbatim next to the field):

| Field | Condition | Message |
|---|---|---|
| `first_name` / `last_name` | missing, or blank after trimming | "Enter your first name." / "Enter your last name." |
| | more than 100 characters | "Keep your first name to 100 characters or fewer." (last name likewise) |
| | control or override characters | "Remove unsupported characters from your first name." (last name likewise) |
| `email` | missing | "Enter your email address." |
| | invalid format, or more than 255 characters | "Enter an email address like name@example.com." |
| | already registered, including a concurrent duplicate (OD-3) | "This email address cannot be used to create an account. If you already have an account, please sign in." |
| `password` | missing | "Create a password." |
| | fewer than 12 characters | "Use at least 12 characters." |
| | more than 128 characters | "Use 128 characters or fewer." |
| | on the blocklist | "This password is too common. Choose a less common password." |
| `password_confirmation` | mismatch (rule `confirmed` on `password`; mapped to the confirmation field by the client) | "Passwords don't match. Enter the same password in both fields." |

## 3. `POST /api/v1/auth/login`: sign in

| | |
|---|---|
| Access | Guest only |
| Rate limits | 30 per minute per IP (`throttle:login`, all attempts). 5 failures per minute per (normalized email, IP), counted only on incorrect credentials. |
| Body | `LoginInput`: `email`, `password`, `remember` (optional boolean) |

**200 OK**: the session ID is regenerated. If `remember=true`, a `remember_web_*` cookie (HTTP-only, at most 30
days) is set, and the server-side expiry applies (OD-1).

```json
{ "message": "You're signed in.", "data": { "id": 1, "email": "…", "email_verified_at": null, "status": "active", "profile": { "first_name": "…", "last_name": "…" } } }
```

| Status | When | Body `message` |
|---|---|---|
| 401 | Wrong password **or** unknown email (identical) | "The email or password is incorrect." |
| 403 | Correct credentials, but the account is not active. No session is created. | "This account can't be used to sign in right now." |
| 409 | Already signed in with an active account | "You're already signed in." |
| 422 | Missing or invalid email, missing password, password over 1,024 characters, or `remember` not boolean | Framework summary and field errors |
| 429 | Either limit exceeded. Includes `Retry-After`. | "Too many sign-in attempts. Try again in {n} seconds." |
| 419 / 500 | As above | — |

## 4. `GET /api/v1/auth/me`: current account

| | |
|---|---|
| Access | Remembered-login expiry check (group-first, `remember.current`), then authenticated (`auth:sanctum`, session), then `account.active` |
| Rate limit | 120 per minute per user (`throttle:auth-me`) |

**200 OK**: `{ "data": AccountRepresentation }`. It always describes the session's own account; no ID parameter
exists.

| Status | When | Body `message` |
|---|---|---|
| 401 | No valid session, an invalidated session, or an expired remembered sign-in | "Unauthenticated." |
| 403 | The account is no longer active. The session is ended and the remember token is cycled. | "This account can't be used right now." |
| 429 / 500 | As above | — |

## 5. `POST /api/v1/auth/logout`: sign out

| | |
|---|---|
| Access | Authenticated session (`auth:sanctum`). An active account is **not** required: a restricted account can always sign itself out (FR-061). |
| Rate limit | 10 per minute per user (`throttle:logout`) |
| Body | none |

**200 OK**: `{ "message": "You've been signed out." }`. On the server, it:

- logs out the `web` guard, which cycles `remember_token`
- clears `remember_expires_at`
- invalidates the session
- regenerates the CSRF token (a new `XSRF-TOKEN` cookie is issued)
- expires the `remember_web_*` cookie

| Status | When |
|---|---|
| 401 | Not signed in: the request's cookies authenticate nothing (no session and no valid remember cookie). The client treats this as already signed out. |
| 419 / 429 / 500 | As above. On these (419 after one automatic retry), on any other status, or on a network error, the outcome is unknown: the client does **not** clear its state and says Sign Out didn't complete. |

A restricted account receives **200** like any other: the session and remembered sign-in are revoked. (Before the
final review of 2026-12-08 it received 403 after the same revocation.)

---

## CORS (local)

| Setting | Value |
|---|---|
| Paths | `api/*`, `sanctum/csrf-cookie` |
| Allowed origins | `FRONTEND_URL` (local `http://localhost:3000`). Never `*`. |
| Methods | `GET`, `POST` |
| Allowed headers | `Accept`, `Content-Type`, `X-Requested-With`, `X-XSRF-TOKEN` |
| Credentials | `Access-Control-Allow-Credentials: true` |
| Other origins | Never granted: the response never names the requesting origin or `*`, so the browser blocks the request. (With exactly one allowed origin, Laravel's CORS handler always returns that configured origin; with several, it returns none for an unlisted origin.) |

## Cookies

| Cookie | Set by | HttpOnly | SameSite | Secure | Lifetime |
|---|---|---|---|---|---|
| `brightpath-session` | session | yes | Lax | HTTPS only (`SESSION_SECURE_COOKIE=true` in production) | 120 min idle |
| `remember_web_<hash>` | login with `remember=true` | yes | Lax | as above | up to 30 days (cookie), server-enforced (OD-1) |
| `XSRF-TOKEN` | every web-stateful response | **no** (by design: read by the SPA) | Lax | as above | session-bound |

## Future clients

Mobile clients will authenticate with Sanctum personal access tokens through endpoints to be specified in a later
feature. The `personal_access_tokens` table exists now, but no route issues tokens, and the `User` model does not
use `HasApiTokens`, so bearer tokens cannot authenticate in this increment.
