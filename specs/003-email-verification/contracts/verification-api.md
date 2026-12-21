# API Contract: Email Verification (Feature 003)

Extends Feature 001 `contracts/auth-api.md` and Feature 002 `contracts/coach-api.md`. Client requirements, cookies,
CORS, the error body shapes and the `no-store` headers are unchanged. All bodies are JSON. Requirement ids refer to
[spec.md](../spec.md); design references to [research.md](../research.md). Approved by the owner (PD-B, 2026-12-22)
with refinements, TC-2/TC-5 finalization rules and the SC-1 Option A amendment (generic invalid response).

## 0. Common rules

- Both new endpoints are `POST`, need the Sanctum session (cookie) and `X-XSRF-TOKEN` (419 on CSRF failure, one client
  retry as today), an **active** account, and never redirect.
- Middleware chain (route group `v1/auth/email-verification`): `auth.no-store`, `remember.current`, `auth:sanctum`,
  `account.active`, then the named throttle below. Unauthenticated: 401; non-active account: the existing 403.
- No response contains a token, a link, another account's data, or an email address other than the caller's own.
- 429 responses carry `Retry-After` (seconds); application limits also put `retry_after` and `reason` in the body.
- "Sent" always means **accepted by the mail server for delivery**, never "delivered" or "received" (FR-026).

### Status precedence

`send`: 419 → 401 → 403 (account not active) → 429 (route throttle) → 409 (already verified) → 429 (cooldown, then
hourly) → 200 (`sent`) or 503 (`unconfirmed`).

`confirm`: 419 → 401 → 403 (account not active) → 429 (route throttle) → 429 (failed-attempt limit) → 200
`already_verified` (token not inspected) → 422 `invalid` (malformed, unknown, another account's, pending, failed,
superseded, consumed, address mismatch; one identical response) → 422 `expired` (own current link only) → 200
`verified`.

## 1. `POST /api/v1/auth/email-verification` — send a verification email

Request body: none (any body is ignored; no field can name an account or address, FR-013).

| Status | When | Body |
|---|---|---|
| 200 | The mail server accepted the message | `{"message":"We've sent a verification link to your email address. It expires in 60 minutes.","data":{"delivery":"sent","expires_in_minutes":60,"retry_after":60}}` |
| 409 | Caller already verified (no email, FR-014), including verification completed while this request was in delivery (TC-5) | `{"message":"Your email address is already verified.","code":"already_verified"}` |
| 429 | Cooldown (FR-015) | `{"message":"You can request another email in {n} seconds.","reason":"cooldown","retry_after":n}` |
| 429 | Hourly limit (FR-016) | `{"message":"You've requested several emails. You can request another in {m} minutes.","reason":"hourly_limit","retry_after":n}` |
| 429 | Route throttle (10/min per user) | Framework 429 message, `Retry-After` |
| 503 | Hand-off not confirmed: transport error, timeout (possibly accepted), unsafe transport refused, or finalization failure or refusal (finalize deadline passed, newer link sent, email changed during delivery; PD-A, TC-5, research R5, R10). If the account was verified during delivery the answer is the 409 above; if it was deactivated, the existing 403 | `{"message":"We couldn't confirm that your verification email was sent. If it doesn't arrive, you can request another in {n} seconds.","data":{"delivery":"unconfirmed","retry_after":n}}` with `Retry-After` |
| 401 / 403 / 419 / 500 | As Feature 001 | `{message}` |

`retry_after` after 200 or 503 is the number of seconds until the next request is allowed (normally 60; more when the
hourly limit is reached). Failed and unconfirmed attempts count toward both limits. The client never retries
automatically.

## 2. `POST /api/v1/auth/email-verification/confirm` — confirm with the link token

Request body: `{"token":"<43-character base64url string>"}`. Format check: string, exactly 43 characters of
`[A-Za-z0-9_-]`. A malformed token is answered like an unknown one (422 `invalid`) without an `errors` object, so the
value is never echoed.

| Status | `code` / `data.status` | When | Message |
|---|---|---|---|
| 200 | `verified` | FR-020: valid, current, unexpired link of the caller | "Your email address is verified." `data.user` is the `UserResource` |
| 200 | `already_verified` | Caller already verified (FR-022, US1-6) | "Your email address is already verified." `data.user` included |
| 422 | `expired` | The caller's own current link, at or after `expires_at` | "This verification link has expired. Request a new email to continue." |
| 422 | `invalid` | Malformed, unknown, issued for another account, pending, failed, superseded, consumed or address mismatch | "This verification link may be invalid, expired, or associated with a different account. Make sure you're signed in to the account that requested the verification email, or request a new link." |
| 429 | `too_many_attempts` | 10 failed outcomes per 15 minutes per user, or the route throttle (30/min per user) | "Too many verification attempts. Try again in {n} seconds." |
| 401 / 403 (account) / 419 / 500 | — | As Feature 001 | `{message}` |

**Generic invalid response (SC-1 Option A, approved amendment of 2026-12-22)**: every `invalid` case returns the same
status, body structure, `code` and message, byte for byte, with no extra fields. The token lookup is scoped to the
session user, so another account's link is processed exactly like an unknown token: no other account's row is read,
locked or compared, and nothing about it (identity, email, status, expiry) is revealed. Every `invalid` counts once
toward the failed-attempt limiter. There is no `wrong_account` code.

Shapes: 200 `{"message":…,"data":{"status":"verified"|"already_verified","user":{…}}}`; errors `{"message":…,"code":…}`
(plus `retry_after` on 429). The 403 for a non-active account keeps the existing `account.active` body (no `code`).
A confirmation never changes anything when it fails, and a 401 leaves the token usable for a retry after sign-in.

## 3. `POST /api/v1/auth/register` — additive change (Feature 001 §2; TC-4)

Unchanged: precedence, validation, throttling, duplicate-email disclosure, `message` and `data`. The 201 body gains
`meta.verification_email`, produced only **after** the account transaction committed and the session was established:

| `delivery` | Extra fields | Meaning |
|---|---|---|
| `sent` | `expires_in_minutes: 60`, `retry_after` | Mail server accepted the message |
| `unconfirmed` | `retry_after` | Hand-off not confirmed (PD-A); counted |
| `rate_limited` | `retry_after` | A limit refused the request (defensive; not expected for a new account) |
| `unavailable` | — | The request could not be recorded (for example a database error); nothing counted; request again from the dashboard |

```json
{ "message": "Your account has been created.", "data": { "…UserResource…" },
  "meta": { "verification_email": { "delivery": "sent", "expires_in_minutes": 60, "retry_after": 60 } } }
```

Registration succeeds and the session is established in every case (FR-010). Registration remains available only in
the local environment with `BRIGHTPATH_DEV_REGISTRATION=true`.

## 4. Unchanged endpoints relied on

- `GET /api/v1/auth/me` and `GET /api/v1/profile`: already return `email_verified_at` (ISO 8601 or null).
- `GET /api/v1/coach`: `activation.available` now also reflects the local standard path (research R14). No new
  fields; the basis and eligibility reasons stay private.
- `POST /api/v1/coach/onboarding-draft/activate`, resume and reactivate: unchanged contracts; eligibility now includes
  the local standard path. A denial keeps the existing Feature 002 activation-unavailable 403 response unchanged.

## 5. Rate limiter names

| Name | Limit | Key |
|---|---|---|
| `email-verification-send` | 10 per minute | user id |
| `email-verification-confirm` | 30 per minute | user id |
| application: delivery cooldown | 1 per 60 s (database, under the account lock) | user id |
| application: delivery hourly | 5 per rolling 3600 s (database, under the account lock) | user id |
| application: failed confirmations | 10 per 15 minutes (cache limiter) | user id |
