# Data Model: Email Verification (Feature 003)

**Date**: 2026-12-22 | **Spec**: [spec.md](spec.md) | **Research**: [research.md](research.md)

One new table, one new enum value, no change to existing columns. The schema (a deferred decision under the
constitution) was approved by the owner on 2026-12-22 (PD-B), with the ordering and finalization refinements of
TC-2 and TC-5 included below.

## 1. Existing entities used

| Entity | Use in Feature 003 | Change |
|---|---|---|
| `users` | `email_verified_at` is the authoritative status, set only by confirmation (FR-020); `status` gates every action; `email` (stored trimmed and lowercase) is hashed for address binding | None |
| `user_profiles` | `first_name` for the email greeting | None |
| `coach_profiles.activation_basis` | Gains the value `local_standard` | None to the column (`string(16)`, not null) |
| `coach_status_events.activation_basis` | Records `local_standard` on the `activated` event | None to the column (`string(16)`, nullable) |

## 2. New table `email_verifications`

One row per counted verification-email request. A `sent` row is also a verification link.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint unsigned, PK, auto-increment | no | — | Internal only, never exposed. **Reservation order**: the current link is the `sent` row with the highest `id` |
| `user_id` | bigint unsigned, FK → `users.id`, `ON DELETE CASCADE` | no | — | Owning account |
| `email_hash` | char(64) | no | — | `sha256(users.email)` at issue time (lowercase hex). Binds the link to the address (FR-002) without copying the address |
| `token_hash` | char(64) | yes | null | `sha256(token)`. **Unique** (multiple nulls allowed). Null once `failed` or consumed |
| `status` | varchar(16) | no | `'pending'` | `pending`, `sent`, `failed` (model enum, unknown values fail closed) |
| `requested_at` | timestamp | no | — | The counted moment for cooldown and hourly limit |
| `expires_at` | timestamp | no | — | `requested_at + 60 minutes` (FR-003) |
| `sent_at` | timestamp | yes | null | Set when SMTP accepted the message |
| `consumed_at` | timestamp | yes | null | Set when this link verified the account |

**Indexes**: unique(`token_hash`); index(`user_id`, `requested_at`) for limits; index(`user_id`, `status`, `id`) for
"current link" (highest `id` with status `sent`); index(`consumed_at`, `requested_at`) for pruning.

**Constraints**: `user_id` NOT NULL with FK cascade; unique `token_hash` (MySQL and SQLite both allow many NULLs);
status values enforced by the model's enum cast (no CHECK constraints, consistent with the existing schema).

**Mass assignment**: none (`#[Fillable([])]`); written only by the two actions with explicit attribute assignment.

### State machine

```text
  T1 reserve (users row locked; limits pass) ──► pending
                                                    │
     T2 finalize (users row, then this row locked; only if status = pending):
       accepted AND within 120 s of requested_at AND no higher-id row is sent
         AND account active AND email_hash = current email AND email_verified_at null ──► sent
       anything else (unconfirmed, late, newer link sent, deactivated, email changed,
         already verified)                                                            ──► failed (token_hash := null)
                                                    │
  sent ── T3 confirm (valid) ──► sent + consumed_at (token_hash := null); users.email_verified_at := now
  sent ── a higher-id row becomes sent ──► superseded (derived; no write)

  A pending row whose process died stays pending: never valid, counted only inside its windows, pruned after 7 days.
  T2 never writes users. T2 on a non-pending or missing row is a no-op.
```

Transaction boundaries and lock order (research R5, R6): T1, T2 and T3 each lock the account's `users` row first
(`FOR UPDATE`), then the `email_verifications` rows they read or write. No transaction spans the SMTP hand-off.

### Invariants

1. A link is **valid** only if all hold: `status = sent`; `consumed_at` null; `token_hash` matches a row of the
   session user (the lookup is scoped to that user, so another account's row is never read; SC-1); it has the
   highest `id` among the account's `sent` rows; `email_hash = sha256(current users.email)`; `expires_at > now`;
   `users.email_verified_at` is null; the account is the session user and is active.
2. `pending` and `failed` rows are never valid (FR-025). Superseding is derived from (1) by reservation order, so a
   failed or still-pending newer attempt never invalidates an older valid link (FR-045), and a late-finalizing older
   reservation never supersedes a newer link (TC-2).
3. A row becomes `sent` only while, under the account lock, it is `pending`, within 120 s of `requested_at`, no
   higher-`id` row of the account is `sent`, the account is `active`, its `email_hash` matches the current email, and
   `email_verified_at` is null (TC-2, TC-5). A row finalized after the account verified therefore never becomes a link,
   and the consumed row and timestamp of the earlier verification are untouched.
4. All rows count toward the limits, whatever their status (FR-015, FR-016, FR-025).
5. Reservations, finalizations and confirmations for one account are serialized by `SELECT … FOR UPDATE` on its
   `users` row; the cooldown allows at most one reservation per 60 seconds per account (FR-044).
6. Only confirmation writes `users.email_verified_at`, and only from null. Feature 003 has no email change or unverify
   path, so at most one row per account is ever consumed.
7. Lock order everywhere: `users` row, then `email_verifications` rows.

## 3. Verification evidence (standard Coach eligibility)

`EmailVerificationEvidence::holds(user)` (PD-D, the single centralized check) = `users.email_verified_at` not null
**and** a row exists with this `user_id`, `consumed_at` not null and `email_hash = sha256(users.email)`. Used by
`CoachEligibility::meetsStandardRules` (research R14). Account screens keep showing `email_verified_at` directly.
Application-level integrity only: unrestricted database write access could forge both values.

## 4. Activation basis

| Value | Meaning | Written by | Eligible when (per profile) |
|---|---|---|---|
| `production` | Future production activation | Never in Feature 003 | Never (FR-032) |
| `development` | Fictional-account testing exception (unchanged name for compatibility) | `ActivateCoach` via the fictional path | F002 FR-009 (a) to (d) |
| `local_standard` | Standard activation of a locally verified account | `ActivateCoach` via the local standard path | FR-046 (a) to (d): local, setting on, active, verified with evidence |

Immutable after insert (existing `CoachProfile` updating hook). Never serialized to users. Unknown values fail closed.

## 5. Configuration

| Key | Env | Default | Notes |
|---|---|---|---|
| `brightpath.local_standard_coach_activation` | `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION` | `false` | Effective only when `APP_ENV=local`; forced `false` in both PHPUnit configurations |
| `brightpath.frontend_url` | first entry of `FRONTEND_URL` | `http://localhost:3000` | Base of the verification link |
| `mail.mailers.smtp.timeout` | `MAIL_TIMEOUT` | `10` | Bounded synchronous hand-off |
| `mail.from.address` | `MAIL_FROM_ADDRESS` | fictional local address | Sender display name is fixed to "BrightPath" in the Mailable |

## 6. Retention and cleanup

- Unconsumed rows (expired, superseded, failed, abandoned `pending`) with `requested_at` older than 7 days: pruned
  (`MassPrunable`, `php artisan model:prune`; manual in development, production scheduling is PR-P1). The limits read
  only the last hour, and links live 60 minutes, so pruning never removes a counted row or a usable link (PD-C).
- Consumed rows: kept while the account exists (current verification evidence); never matched by pruning; deleted
  with the account by cascade.
- Raw tokens: never stored. `token_hash`: cleared on consumption and failure.

## 7. Migration

- File: `backend/database/migrations/2026_12_22_100000_create_email_verifications_table.php` (additive).
- Compatible with existing data: no backfill. Existing accounts are unverified (`email_verified_at` null in every
  Feature 001 path) and simply have no rows. Existing Coach profiles keep `development`; no `local_standard` rows exist
  until activated.
- Rollback (`down`): drops the table. Data loss: pending/sent links stop working and the verification evidence is
  lost; `users.email_verified_at` values remain. Rolling back the code removes the `local_standard` enum case, so any
  `local_standard` profiles would fail closed (ineligible) by the existing `FailClosedEnum` cast. Rollback is not
  expected outside development and requires owner approval like any destructive command.
- Migrations run only with authorization: never by agents against `brightpath_dev`; the test databases are reset under
  AG-3/AG-4.
