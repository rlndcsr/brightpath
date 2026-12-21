# Implementation Plan: Email Verification

**Branch**: `003-email-verification` | **Date**: 2026-12-22 | **Spec**: [spec.md](spec.md) (accepted 2026-12-22,
commit `af5d817`; amended by SC-1 Option A, 2026-12-22)

**Input**: Feature specification from `specs/003-email-verification/spec.md`

**Status**: **Accepted by the project owner (2026-12-22).** Owner decisions PD-A to PD-G approved with refinements;
technical refinements TC-1 to TC-6 approved and incorporated; specification amendment SC-1 Option A approved and
applied to spec.md. No open decision remains. Next: `/speckit-tasks`.

## Summary

Feature 003 adds secure, link-based email verification and standard Coach activation for locally verified accounts.
The backend gets one new table (`email_verifications`), two authenticated endpoints (send, confirm), a branded
Mailable sent synchronously over SMTP, database-backed per-account delivery limits, and an extension of the existing
`CoachEligibility` with a `local_standard` activation basis. The frontend gets a `/verify-email` confirmation page
(token in the URL fragment, explicit button) with inline sign-in on the same page, a shared resend prompt on the
dashboard, `/home` and the Coach Review step, and a post-registration notice. Mailpit captures mail locally. Research decisions:
[research.md](research.md).

## Technical Context

**Language/Version**: PHP 8.3 (Laravel ^13.17, Sanctum ^4.0); TypeScript with Next.js 16 (App Router), React, Tailwind
CSS

**Primary Dependencies**: existing only. Laravel Mail (Symfony Mailer SMTP transport), Blade, Eloquent, `RateLimiter`.
No new Composer or npm packages. Mailpit is a standalone local tool outside the application (approved, D-EMAIL.15)

**Storage**: MySQL (`brightpath_dev` owner-only; `brightpath_test`; `brightpath_browser_test`); SQLite in memory for
the default suite. One additive migration

**Testing**: PHPUnit 12 (default suite, MySQL suite), Laravel Pint, ESLint, `tsc --noEmit`, `next build`,
dependency-free Edge/CDP harnesses (`frontend/scripts/verify-*.mjs`). No frontend test framework (deferred)

**Target Platform**: Windows development workstation (PowerShell, Git Bash); modern browsers; HTML/plain-text email
clients

**Project Type**: Web application (Next.js frontend + Laravel REST API)

**Performance Goals**: verification and send endpoints respond within the SMTP timeout (10 s worst case, milliseconds
with local Mailpit); confirmation is a single short transaction

**Constraints**: no lock held across SMTP; no raw secret stored; no verification material in logs, URLs sent to
servers, storage or referrers; per-account limits under concurrency; production activation impossible

**Scale/Scope**: 2 endpoints, 1 table, 1 enum value, 1 config key, 1 Mailable with 2 views, 1 new page, 1 shared
component, 4 changed frontend surfaces, 1 new harness, about 40 to 60 new backend tests

## Constitution Check

*Gate before Phase 0 and re-checked after Phase 1: **pass**, with owner approvals listed under "Owner decisions".*

| Principle | Check | Result |
|---|---|---|
| I. SDD | Accepted spec; plan → tasks → mandatory `/speckit-analyze` → implement | Pass |
| II. Architecture | Approved stack only; backend owns verification, limits, eligibility; frontend holds no authority; REST contracts documented | Pass |
| III. Simplicity | Two actions, one table, one Mailable; reuses eligibility, activation, workspace; no queue, repository layer, package or service; Mailpit is a dev tool, not an app dependency | Pass |
| IV. Security and privacy | Hashed secrets, fragment links, explicit authenticated POST, CSRF, row locks, per-account limits, transport allowlist (log mailer refused), redacted logging, no enumeration, RA 10173 minimisation (email hash, no copies); no production data in tests | Pass |
| V. Testing | Test-first for link validation, confirmation, limits, eligibility; MySQL for concurrency; browser harness end to end; testing requirements TR-001 to TR-017 mapped below | Pass |
| VI. UI/UX | Existing tokens and patterns; loading, empty, error, success states; WCAG 2.2 AA target; honest copy | Pass |
| VII. Git | No git writes by agents; owner commits | Pass |
| Deferred decisions | Database schema (new table) and API response conventions approved by the owner (PD-B); no authentication package, test framework, hosting or CI selected | Pass |

No violations; Complexity Tracking is empty.

## Architecture

### Backend (Laravel, `backend/`)

```text
app/
├── EmailVerification/
│   ├── IssueEmailVerification.php      # T1 reserve (lock + limits) → SMTP hand-off → T2 conditional finalize
│   ├── ConfirmEmailVerification.php    # T3: lock user → ordered checks → set email_verified_at + consumed_at
│   ├── EmailVerificationEvidence.php   # holds(user): the single verified-with-evidence check (PD-D)
│   ├── VerificationLimits.php          # cooldown / hourly computation from rows (inside the lock)
│   ├── VerificationOutcome.php         # small result values (sent, unconfirmed, rate_limited, unavailable…)
│   ├── VerificationTransport.php       # allowlist: smtp; array only in testing (TC-3, R10)
│   └── VerificationToken.php           # generate (random_bytes → base64url), hash (sha256), format check
├── Models/EmailVerification.php        # no fillable; status enum cast; MassPrunable (7 days, unconsumed)
├── Enums/EmailVerificationStatus.php   # pending, sent, failed
├── Enums/ActivationBasis.php           # + LocalStandard = 'local_standard'
├── Mail/VerifyEmailAddress.php         # envelope (BrightPath, subject), html + text views
├── Coach/CoachEligibility.php          # + meetsStandardRules (uses EmailVerificationEvidence), localStandardPathSatisfied
├── Http/Controllers/Api/V1/Auth/
│   ├── SendEmailVerificationController.php
│   ├── ConfirmEmailVerificationController.php
│   └── RegisterController.php          # + issue after commit and login, isolated (TC-4); meta.verification_email
├── Http/Requests/Auth/ConfirmEmailVerificationRequest.php   # token format; no echo on failure
└── Providers/AppServiceProvider.php    # + email-verification-send / -confirm limiters
bootstrap/app.php                       # + dontFlash('token') (TC-3)
config/brightpath.php                   # + local_standard_coach_activation, frontend_url
config/mail.php                         # smtp timeout from MAIL_TIMEOUT (10)
database/migrations/2026_12_22_100000_create_email_verifications_table.php
resources/views/mail/verify-email.blade.php, verify-email-text.blade.php
routes/api.php                          # + v1/auth/email-verification (send, confirm)
.env.example                            # local mail defaults → SMTP loopback; new keys documented, secrets empty
phpunit.xml, phpunit.mysql.xml          # force MAIL_MAILER=array and BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION=false
scripts/browser-test-backend.ps1        # + -MailpitPath (managed test Mailpit, PID-verified), MAIL_* for it,
                                        #   -StandardActivation switch, AG-4 guards (R16)
tests/Feature/EmailVerification/*, tests/Unit/EmailVerification/*, tests/Feature/Coach/LocalStandardActivationTest.php,
tests/MySql/EmailVerificationConcurrencyTest.php, tests/MySql/LocalStandardActivationConcurrencyTest.php
```

Directory `app/EmailVerification/` mirrors the existing domain folder `app/Coach/` (modular monolith by domain).

### Frontend (Next.js, `frontend/src/`)

```text
app/(site)/verify-email/page.tsx               # new; metadata noindex + no-referrer
components/verification/VerifyEmailView.tsx    # new; fragment handling, states, confirm, inline sign-in (TC-1)
components/verification/EmailVerificationPrompt.tsx  # new; send + cooldown states
lib/api.ts                                     # + verificationApi.send / confirm; register meta typing
components/auth/SignInForm.tsx                 # + optional onSignedIn prop (default behaviour unchanged)
components/auth/SignUpForm.tsx                 # one-time notice from meta.verification_email
components/notices/RegistrationNoticeProvider.tsx  # new; root-level in-memory, account-bound, taken once
app/layout.tsx                                 # mounts RegistrationNoticeProvider inside AuthProvider
components/dashboard/DashboardView.tsx, HomeView.tsx
components/coach/CoachOnboarding.tsx           # Review step email line + prompt
scripts/verify-email.mjs                       # new harness (CDP + Mailpit loopback API)
```

**Structure decision**: the existing two-application layout (`backend/`, `frontend/`); no new projects. `/login` is
not changed.

### Flows (details in research R5, R6, R13, R19)

1. **Send** (registration or button): T1 lock user → limits → insert `pending` → commit → SMTP (10 s timeout, no lock)
   → T2 lock user, then row → `sent` only if still pending, within 120 s, no higher-id `sent` row, account active,
   email identity unchanged and account still unverified (TC-5); otherwise `failed` → 200 / 503 `unconfirmed` (409 if
   verified meanwhile; 403 if deactivated) or registration `meta`. T2 never writes `users`.
2. **Open link**: static page; token read from the fragment and stripped; kept only in page state; nothing sent.
3. **Confirm** (button; inline sign-in first if needed): T3 lock user → already verified? → token checks in the R6
   order → set `email_verified_at`, consume → 200 → frontend refreshes auth; Coach status refreshes in the dashboard.
4. **Activate** (existing button and endpoint): `CoachEligibility::activationBasisFor` now also admits the local
   standard path → `local_standard` basis on profile and event.

### Concurrency and failure handling

Covered in research R5 (failure-window table) and data-model invariants. Summary: per-account `users` row lock for
every write path; fixed lock order; no lock across SMTP; only `sent` rows are links; the current link is the highest
reservation `id` among `sent` rows (TC-2), so late or out-of-order finalization never supersedes a newer link;
superseding is derived; every attempt counts; ambiguous outcomes are reported as **unconfirmed** and their link is
never valid (PD-A); stuck `pending` rows are harmless and pruned; SMTP and database cannot be atomic, so a delivered
message may in rare cases carry a dead link, recoverable by resend. Registration delivery is isolated from the
committed account and session (TC-4, R19).

### Technical corrections incorporated

| ID | Correction | Where |
|---|---|---|
| TC-1 | Authentication continuity without `/login` changes: inline `SignInForm` on `/verify-email`, token in page state only, "Switch account" via `auth.logout()` on the page, 401 re-sign-in keeps the token, reload loses it by design | R13, ui-routes §1-2 |
| TC-2 | Reservation-id ordering, 120 s finalize deadline, conditional finalize (pending only, no newer `sent`), finalize never writes `users`, fixed lock order | R5, data-model |
| TC-3 | Transport allowlist (`smtp`; `array` in testing); `dontFlash('token')`; no token or link in logs, exceptions, reports or screenshots; Mailpit evidence handled as sensitive | R10, R18, email contract |
| TC-4 | Registration issuance after commit and login, exceptions caught, outcomes `sent`/`unconfirmed`/`rate_limited`/`unavailable` | R19, API contract §3 |
| TC-5 | Finalize additionally requires, under the users-row-first locks, an active account, a matching current email identity and an unverified account; otherwise `failed`. Covers verify-with-A-while-B-pending, deactivation, email change, duplicate and out-of-order finalize, deadline expiry, ambiguous outcomes. Clarifies TC-2; no new architecture | R5, data-model invariant 3, contracts §1, quickstart V19 to V22 |
| TC-6 | Increment-level verification gates (below); focused checks at each boundary, complete regression once at Increment 4 | Implementation increments, R16, quickstart C |

### Confirmation response (SC-1 Option A)

Approved specification amendment (2026-12-22): every invalid token, including one issued for another account,
returns one identical 422 `invalid` response. The token lookup is scoped to the session user, so another account's
row is never read; the page shows "Unable to verify your email" with "Switch account" and "Request a new verification
email" (R6, R13, contracts §2, ui-routes §1). `expired` stays distinct for the caller's own current link.

### Coach integration (AC-1)

Research R14. Standard rules (`meetsStandardRules`: active + verified with evidence) are defined once and are the base
of the future production path; the temporary safeguard is `local` + `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION`;
the fictional exception is unchanged. Precedence: production (never) → fictional `development` → `local_standard`.
Per-profile evaluation by basis covers resume, reactivation and dynamic capability loss with no new code path.

## Security and privacy controls

| Risk | Control | Requirement |
|---|---|---|
| Link verifies on open / scanners | Fragment token; static page; POST on click only | FR-006, SPR-008 |
| Wrong account verified or signed in | Token bound to `user_id`; lookup scoped to the session user; link never authenticates | FR-002, FR-007 |
| Token-validity oracle | One identical `invalid` response for unknown and other-account tokens; no other account's row read; uniform failed-attempt counting | FR-021, SPR-003 |
| Token theft from storage or logs | Only SHA-256 stored; fragment never sent to servers; stripped from URL; page state only; transport allowlist; `dontFlash`; redacted error logging | FR-004, SPR-004 |
| Enumeration | Both endpoints authenticated; generic `invalid`; already-verified short-circuit (token not inspected); no other account's data | SPR-003 |
| Abuse and cross-account DoS | Per-account database limits under lock; per-user throttles; failed-confirm limiter | FR-015 to FR-017, FR-044 |
| CSRF / session | Existing Sanctum CSRF, `account.active`, `remember.current`, `no-store` | SPR-002 |
| Open redirect / token leakage on sign-in | No redirect parameter at all: sign-in happens inline on `/verify-email` | FR-041 |
| Verification bypass | No flag or command sets `email_verified_at`; standard eligibility requires a consumed record | SPR-006, SPR-011 |
| Production activation | Production path still `false`; both local paths require `APP_ENV=local` | FR-032, FR-051 |
| Local mail exposure | Mailpit bound to 127.0.0.1; separate instances; inbox treated as sensitive | FR-047 |
| Personal data | Email stored only as a hash in the new table; no names or addresses logged; fictional data in tests | SPR-005, SPR-012 |

## Testing strategy and acceptance gates

| Layer | What | Where |
|---|---|---|
| Unit (test-first) | Token generation/format/hash; limit arithmetic (59 s/60 s, sixth in hour, retry_after); eligibility matrix incl. per-basis and precedence; email rendering (envelope, exact copy, fallback greeting, both parts, no `<img>`) | Default suite |
| Feature (test-first) | Send: 200/409/429/503 `unconfirmed`, transport allowlist (log and non-smtp refused), throwing and timing-out transport, failed attempts counted, earlier link kept on failure, finalize deadline, finalize refused when a newer row is `sent`, the account is deactivated, its email identity changed or it is already verified (TC-5); Registration (TC-4): every `delivery` value, account and session kept on transport or reservation failure; Confirm: every outcome in the R6 order, expiry boundary, superseded, consumed, address mismatch, another account's token (response identical to an unknown token), non-active, CSRF, scanner GET does nothing, malformed token not echoed; logs, flashed input and exception context contain no token, link or email (capturing channel); local standard activation positive/negative, audit basis, lifecycle and capability behaviour, setting off, non-local; F001/F002 regression | Default suite |
| MySQL | Increment 1: concurrent reservations (one accepted), out-of-order and duplicate finalize, concurrent and duplicate confirm (one timestamp), confirm vs pending resend, pending request finalizing after verification with another link (TC-5), finalize after deactivation, unique `token_hash`. Increment 3: concurrent `local_standard` activations | `brightpath_test` (AG-3, owner executes) |
| Browser | `verify-email.mjs` journeys V1 to V6, V8, V11, V13, V16 to V18 at 320/768/1280 px and 200% zoom with keyboard and status-announcement checks (focused subset at Increment 2); `verify-auth`, `verify-profile`, `verify-coach` regression on the isolated instance | `brightpath_browser_test` + test Mailpit (AG-4) |
| Static | Pint, ESLint, `tsc --noEmit`, `next build` | — |
| Manual | Owner journey (quickstart E); PR3-5 screen reader and forced colours; PR3-9 email clients | Owner |

Gates (TC-6): focused verification at each increment boundary, as listed in the increments table; the complete backend
and frontend regression runs once, at Increment 4. Earlier focused checks are not repeated as full suites unless later
changes touch the same code. One consolidated verification coordinator (`qa-engineer` or the lead).

## Implementation increments

| # | Scope | Depends on | Required verification (exit gate, TC-6) |
|---|---|---|---|
| 1 | **Backend verification and branded email**: migration, model, token, limits, evidence, issue (T1/T2 with TC-5 conditions) and confirm (T3, generic `invalid`) actions, endpoints, isolated registration integration, Mailable and views, transport allowlist, `dontFlash`, mail timeout, `.env.example`, limiter names, MySQL race tests; owner installs Mailpit and smoke-tests one send locally | — | Relevant PHPUnit tests and Pint; owner-executed MySQL concurrency verification (AG-3) of the delivery, finalization, confirmation and rate-limit races (quickstart V7, V10, V19, V21, V22); focused independent security review (`security-reviewer`); contracts match; owner sees one branded email in the development Mailpit. Not accepted with any unresolved critical security or data-integrity defect |
| 2 | **Frontend verification experience**: `/verify-email` with inline sign-in and the generic "Unable to verify" state, `SignInForm` `onSignedIn` prop, prompt, dashboard, `/home`, registration notice, Review step email line, AG-4 guards and the test Mailpit in `browser-test-backend.ps1`, first `verify-email.mjs` journeys | 1 | ESLint, `tsc --noEmit`, production build; focused browser verification on the isolated environment (AG-4, only after its guards pass) of: signed-out continuation, in-page sign-in, "Switch account" recovery, session expiry and re-sign-in, explicit confirmation, no mutation on open, resend and delivery feedback, reload and navigation limits, authoritative status refresh, token absent from URL, history and storage, responsive and accessible states (V3 to V5, V11, V13, V16 to V18) |
| 3 | **Standard Coach activation integration**: `ActivationBasis::LocalStandard`, config key, eligibility methods using `EmailVerificationEvidence`, PHPUnit config forcing, browser-test script switch, F002 regression tests | 2 | Targeted Coach eligibility and activation tests, positive and negative standard activation, fictional-account activation regression, default-off and non-local refusal; owner-executed MySQL activation concurrency verification (AG-3); focused Coach onboarding, workspace and lifecycle regression |
| 4 | **End-to-end verification and closure**: complete harness set, responsive and accessibility pass, owner manual acceptance, `verification.md`, `closure.md` | 3; AG-4 | Complete backend regression (default suite once; MySQL results reused unless affected code changed); complete frontend checks (lint, types, build); final browser verification across authentication, personal profile, email verification and Coach (`verify-auth`, `verify-profile`, `verify-email`, `verify-coach` on the isolated instance); final security reconciliation of the Increment 1 review, with targeted re-review where code changed; owner personal-account acceptance journey (quickstart E); release prerequisite reconciliation; closure and acceptance documentation |

Increments run **sequentially**, 1 → 2 → 3 → 4; each starts after the previous one's gate passes. Suggested lanes:
the lead or `backend-developer` (1, 3), `frontend-developer` (2), `qa-engineer` coordinating 4; `security-reviewer`
after Increment 1 and, only where changes warrant it, a targeted re-review at Increment 4.

## Approved owner decisions (2026-12-22)

| ID | Decision as approved, with the owner's refinements |
|---|---|
| PD-A | Ambiguous SMTP outcomes and "accepted but not recorded" are reported as **unconfirmed**, never as "not sent"; the attempt counts and the link is never valid; wording in contracts §1 |
| PD-B | Table `email_verifications` and the API contracts, with reservation-id ordering and conditional finalization (TC-2, TC-5) and the generic `invalid` response (SC-1 Option A) |
| PD-C | Unconsumed rows pruned after 7 days; pruning never removes a counted row, a usable link or current evidence; production scheduling is release prerequisite PR-P1 |
| PD-D | Standard eligibility requires `email_verified_at` and a consumed record for the current address, centralized in `EmailVerificationEvidence`; application-level integrity only |
| PD-E | `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION` (default false, forced false in PHPUnit configs), basis `local_standard`, `development` kept for the fictional pathway |
| PD-F | Mailpit official Windows release with checksum, loopback only, two instances (1025/8025 owner, 1026/8026 browser test with a dedicated, guarded storage directory); automated tests never touch the owner's instance; a WDAC block is reported, never bypassed |
| PD-G | AG-3 (MySQL suite on `brightpath_test`, executed by the owner) and AG-4 (browser-test reset, test Mailpit, harness runs, behind guards, R16) for Feature 003 only; `verify-auth` and `verify-profile` run only against the isolated instance |

## Resolved: SC-1 (specification amendment)

Approved by the owner on 2026-12-22 as Option A and applied through `/speckit-clarify`: FR-021, FR-040, SPR-003,
US1-5, US4-3, US4-4, the related edge case, TR-001, TR-003 and the decision traceability now require one generic
"Unable to verify" outcome for invalid and other-account links. The contracts carry no alternative.

## Known limitations and release prerequisites

- SMTP acceptance is not mailbox delivery; bounces are invisible (FR-026).
- SMTP and the database cannot commit atomically; in the PD-A windows a delivered email can carry a dead link, and the
  user is told delivery is unconfirmed (recoverable by resend after the cooldown).
- Registration waits for the SMTP hand-off (bounded at 10 s).
- The token lives only in page state: a reload, navigation away or closing the tab loses it; the user reopens the email
  link (TC-1).
- Locally captured verification is never evidence of external mailbox ownership; `local_standard` profiles never
  become production-eligible.
- Verification evidence is application-level; unrestricted database write access could forge it (PD-D).
- New release prerequisite **PR-P1**: production scheduling and monitoring of `model:prune` for verification records
  (retention operations), before any production release.
- Release prerequisites unchanged and still open: PR3-1 to PR3-9 (spec), F002 PR2-2 to PR2-10, F001 closure items.

## Specification consistency

- All 61 FRs, 12 SPRs, 17 TRs and 15 SCs are addressed; traceability by area: FR-001 to FR-008 (R2, R3, R6);
  FR-009 to FR-011 (R7, R19, contracts §3); FR-012 to FR-019, FR-044 (R8); FR-020 to FR-023 (R6, R13); FR-024 to
  FR-029, FR-045, FR-047 (R5, R10, R12, R18); FR-030, FR-031 (no new middleware); FR-032 to FR-037, FR-046, FR-048 to
  FR-052, FR-061 (R14); FR-038 to FR-043 (R13, ui-routes); FR-053 to FR-058 (R9, email contract); FR-059, FR-060
  (R16, quickstart). TC-1 to TC-6 trace to FR-041 (TC-1), FR-025/FR-044/FR-045 (TC-2), FR-004/SPR-004 (TC-3),
  FR-009/FR-010/FR-024 (TC-4), FR-002/FR-022/FR-025/FR-045/SPR-002 (TC-5) and TR-001 to TR-017 with the constitution's
  Principle V (TC-6). SC-1 Option A traces to FR-021, FR-040, SPR-003 (R6, contracts §2, ui-routes §1).
- No specification conflict remains: SC-1 was resolved by the approved amendment.
- FR-024 says the user is told the email "could not be sent"; PD-A's "couldn't confirm that it was sent" wording is the
  accurate form of that message for ambiguous outcomes and is treated as consistent (no spec change).
- One practice change: Feature 001's `verify-auth`/`verify-profile` harnesses must target the isolated instance to
  satisfy FR-059 (PD-G).
- Feature 002 code changes are limited to `CoachEligibility`, `ActivationBasis`, configuration and tests, as recorded
  in the spec's supersession table; Feature 002 documents are not modified.

## Complexity Tracking

None.
