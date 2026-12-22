---

description: "Implementation tasks for Feature 003 — Email Verification"
---

# Tasks: Email Verification (Feature 003)

**Input**: the accepted design documents in `specs/003-email-verification/`: [spec.md](spec.md) (accepted
2026-12-22, `af5d817`; SC-1 Option A amendment, `bd4498d`), [plan.md](plan.md) (accepted 2026-12-22, `bd4498d`),
[research.md](research.md), [data-model.md](data-model.md), [contracts/verification-api.md](contracts/verification-api.md),
[contracts/ui-routes.md](contracts/ui-routes.md), [contracts/verification-email.md](contracts/verification-email.md),
[quickstart.md](quickstart.md).

**Status**: generated 2026-12-22. **Nothing here is implemented, run or verified.** Every evidence item stays
**untested** until it is actually produced. The mandatory `/speckit-analyze` must run, and its critical findings must be
resolved, before T001 starts.

**Tests are mandatory.** The constitution (Principle V) and the spec's Testing Requirements (TR-001 to TR-017) override
the template's optional-test default. Test-first applies to every security-critical and data-integrity task: the token,
the transport allowlist, delivery limits, issuance and conditional finalization, confirmation and the generic invalid
response, registration isolation, verification evidence and Coach eligibility. Write those tests first and confirm they
fail for the expected reason before implementing. Existing tests are extended, never weakened, removed or bypassed
(TR-010); assertions tied to superseded Feature 001 and 002 entries change only as the spec's supersession table records.

**Organization**: the four accepted, **sequential** increments (plan, "Implementation increments", TC-6) are the
top-level structure. Inside each increment, tasks are grouped and labelled by user story; foundational, infrastructure
and gate tasks carry no story label. Each increment ends with its verification gate, an owner acceptance checkpoint and a
stop boundary: the next increment starts only after the owner accepts the previous one.

## Format: `[ID] [P?] [Story?] Description`

- **[P]**: can run in parallel with the other [P] tasks of the same group once its listed dependencies are done
  (different files, no shared file). Used only where file ownership is genuinely independent.
- **[USn]**: the user story the task serves (spec.md, User Stories 1 to 6).
- **[OWNER]**: performed by the project owner personally. Agents never perform, simulate or delegate these.
- **Lane**: the suggested executor (`lead`, `backend-developer`, `frontend-developer`, `qa-engineer`,
  `security-reviewer`, `specification-reviewer`; CLAUDE.md §10). The lead remains the single writer of `tasks.md`,
  `verification.md` and `closure.md`, and of the shared files `backend/routes/api.php`, `backend/bootstrap/app.php`,
  `backend/app/Providers/AppServiceProvider.php`, `backend/scripts/browser-test-backend.ps1`, `frontend/src/lib/api.ts`,
  `frontend/src/app/layout.tsx` and `frontend/src/components/notices/RegistrationNoticeProvider.tsx` unless it names
  another writer.
- **Deps**: tasks that must be complete first.
- Field constraints are cited from `data-model.md` as `table.column` (for example `email_verifications.token_hash`);
  the canonical definition is in data-model §2 and is not repeated here.

## Path conventions

- Backend: `backend/` (Laravel 13). Paths such as `app/…`, `tests/…`, `config/…` are relative to `backend/`.
- Frontend: `frontend/` (Next.js 16). Paths such as `src/…`, `scripts/…` are relative to `frontend/`.
- Evidence: `specs/003-email-verification/verification.md` (per-increment evidence log, created in T001) and
  `specs/003-email-verification/closure.md` (Increment 4).

---

## Authorizations and isolation (approved; none is widened by this file)

| Group | Scope | Who | Preconditions |
|---|---|---|---|
| **AG-3** — MySQL verification | The MySQL suite (`phpunit.mysql.xml`) on the existing isolated `brightpath_test`, for Feature 003 | **The owner executes** from a trusted terminal with the password only in the process environment; agents prepare the commands and record the sanitized summary (result line, counts, failing test names) | Existing `MySqlIsolationGuard` identity, credential and storage safeguards unchanged |
| **AG-4** — browser verification | Guarded resets and fictional seeding of `brightpath_browser_test`; the isolated backend (:8001) and frontend (:3001); the isolated test Mailpit (127.0.0.1:1026/8026, temporary storage) and its cleanup; the approved harnesses | Agents (lead, `qa-engineer`, `frontend-developer`; one at a time) | **Effective only after T040 passes** (re-checked before each later AG-4 run): database name, account, grants and uncached-config guards; storage paths; loopback-only Mailpit listeners; 1025/8025 never configured; PID ownership verified before any stop (research R16) |

Automated work, under any group, never accesses `brightpath_dev`, the owner's personal account, the owner's Mailpit
(1025/8025), `backend/.env`, unrelated databases, storage or processes (FR-059, SPR-012, SC-015). No task authorizes a
migration, reset or seed of `brightpath_dev`. Feature 002 authorizations (AG-1, AG-2) are not reused beyond their scope.
Playwright MCP is blocked by Windows Application Control on the owner's workstation; browser evidence comes from the
Edge-driven harnesses; checks that cannot run are reported as **not run** (TR-011). Git operations are never implied by
any task (CLAUDE.md §8): the owner stages, commits and pushes.

---

## Increment 1 — Backend verification and branded email

**Goal**: the `email_verifications` table, token, evidence, limits, transport allowlist, branded Mailable, three-phase
issuance with TC-2/TC-5 conditional finalization, atomic confirmation with the SC-1 generic response, the two endpoints,
isolated registration delivery, retention, and their test-first coverage including MySQL races.

**Independent test**: the default PHPUnit suite proves every API outcome in contracts/verification-api.md with fictional
accounts and the `array` mailer; the owner-run MySQL suite proves the races (quickstart V7, V10, V19, V21, V22).

### Phase 1: Setup

- [X] T001 Create `specs/003-email-verification/verification.md` (sections per increment and gate; every item **untested**; a "Tested code state" field per gate, see Notes) and record the preflight: branch `003-email-verification`, clean tree, `php artisan about` shows config NOT CACHED, no `DB_*` and no `MAIL_*` shell variables (names checked present or absent only, values never displayed; any present `MAIL_*` variable stops the run until the owner clears it), no `backend/.env.testing`; then run the default suite once as the baseline (`php artisan test`) and record the counts. Lane: lead. Deps: `/speckit-analyze` findings resolved

### Phase 2: Foundational (blocks every Increment 1 story task)

- [X] T002 [P] Write `backend/tests/Unit/EmailVerification/VerificationTokenTest.php` first (R2, FR-004, FR-008): 32 random bytes, base64url without padding, exactly 43 characters of `[A-Za-z0-9_-]`; format check rejects every other length and alphabet; SHA-256 hex hash of 64 characters; two generations differ; then implement `backend/app/EmailVerification/VerificationToken.php` until it passes. Lane: backend-developer. Deps: T001
- [X] T003 [P] Write `backend/tests/Feature/EmailVerification/EmailVerificationSchemaTest.php` first (data-model §2), then create `backend/database/migrations/2026_12_22_100000_create_email_verifications_table.php` with `email_verifications.id`, `email_verifications.user_id` (FK, cascade), `email_verifications.email_hash`, `email_verifications.token_hash` (unique, nullable), `email_verifications.status`, `email_verifications.requested_at`, `email_verifications.expires_at`, `email_verifications.sent_at`, `email_verifications.consumed_at` and the data-model indexes; no change to `users`. The test asserts columns, nullability, the unique index, the indexes and cascade delete on SQLite. Never run against `brightpath_dev`. Lane: backend-developer. Deps: T001
- [X] T004 Create `backend/app/Enums/EmailVerificationStatus.php` (`pending`, `sent`, `failed`; unknown values fail closed like `app/Coach/Support/FailClosedEnum.php`) and `backend/app/Models/EmailVerification.php` (all attributes guarded, `email_verifications.status` enum cast, datetime casts, `email_verifications.token_hash` hidden, `belongsTo(User)`; `User::emailVerifications()` relation in `backend/app/Models/User.php`), with `backend/tests/Unit/EmailVerification/EmailVerificationStatusTest.php` and model assertions written first. Lane: backend-developer. Deps: T003
- [X] T005 Write `backend/tests/Feature/EmailVerification/EmailVerificationPruningTest.php` first (PD-C, R17, data-model "Retention"): prunes only rows with `email_verifications.consumed_at` null and `email_verifications.requested_at` older than 7 days; never a consumed row, a row inside the 60 s or 3600 s windows, or an unexpired `sent` row; then add `MassPrunable::prunable()` to `backend/app/Models/EmailVerification.php`. Production scheduling stays release prerequisite PR-P1 (not implemented here). Lane: backend-developer. Deps: T004
- [X] T006 Write `backend/tests/Feature/EmailVerification/EmailVerificationEvidenceTest.php` first (PD-D, R14, SPR-011): `holds()` is true only when `users.email_verified_at` is set **and** a row exists with `email_verifications.consumed_at` set and `email_verifications.email_hash` equal to the hash of the current `users.email`; false for a manual `email_verified_at` without a consumed row, for a consumed row of a former address, and for another user's row; then implement `backend/app/EmailVerification/EmailVerificationEvidence.php` as the only evidence check. Lane: backend-developer. Deps: T004
- [X] T007 Write `backend/tests/Feature/EmailVerification/VerificationLimitsTest.php` first (R8, FR-015, FR-016, FR-018, FR-025, TR-005 non-concurrent part): cooldown refused at 59 s and accepted at 60 s; sixth counted request in a rolling 3600 s refused; every status counts (pending, sent, failed); cooldown checked before hourly; `retry_after` per research R8 (ceil, ≥ 1); then implement `backend/app/EmailVerification/VerificationLimits.php` (pure computation over the account's rows, called only inside the reservation lock). Lane: backend-developer. Deps: T004
- [X] T008 [P] Establish PHPUnit mail isolation first (H3, PD-F, FR-059), before any verification test runs: set `MAIL_MAILER=array` with `force="true"` in `backend/phpunit.xml` and `backend/phpunit.mysql.xml`; add `MAIL_MAILER=array` to the forced child environment in `backend/tests/MySql/Support/WorkerHarness.php` so MySQL workers inherit it; write `backend/tests/Feature/EmailVerification/TestMailIsolationTest.php` asserting that both XML files force the `array` mailer, that the effective runtime `config('mail.default')` is `array` and the resolved transport is the array transport, and that a mail sent during tests is captured in memory and opens no socket; add a fail-fast guard in `backend/tests/TestCase.php` that stops any test whose effective mailer is not `array` (a shell `MAIL_*` variable can no longer route test mail to 127.0.0.1:1025). The `array` exception stays limited to the testing environment (allowlist below); the browser-test SMTP settings (T036) and the owner's `backend/.env` are untouched. Then write `backend/tests/Feature/EmailVerification/TransportSafetyTest.php` first (TC-3, R10, FR-027, FR-047): `smtp` allowed; `array` allowed only when the environment is `testing`; `log`, `sendmail`, `failover`, `roundrobin`, `ses` and unknown mailers refused before any hand-off, logged only as `Verification email not sent: mailer not allowed` with no recipient, token or link; then implement `backend/app/EmailVerification/VerificationTransport.php`, set the SMTP timeout from `MAIL_TIMEOUT` (default 10) in `backend/config/mail.php`, add `brightpath.frontend_url` (from `FRONTEND_URL`) to `backend/config/brightpath.php`, and document `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, `MAIL_TIMEOUT=10`, `MAIL_FROM_ADDRESS` with no secrets in `backend/.env.example` (FR-058). `backend/.env` is not touched (owner, T029). Lane: backend-developer. Deps: T001
- [X] T009 [P] Write `backend/tests/Feature/EmailVerification/VerificationEmailContentTest.php` first (TR-017, SC-014, FR-053 to FR-057, contracts/verification-email.md): sender display name "BrightPath", subject "Verify your email address | BrightPath", the approved copy in order in both HTML and text parts, first-name greeting and the "Hi there," fallback, HTML-escaped first name, "Verify email address" button and fallback link with the same `{frontend_url}/verify-email#token=…` URL, 60-minute expiry and security message, no `<img>`, no tracking pixel or remote resource, no other personal data; every text and button colour pair declared in the HTML view uses the approved BrightPath tokens (navy `#1b2550`, ink `#44526e`, canvas `#f8f9fc`, white) and reaches a WCAG 2.2 contrast ratio of at least 4.5:1, computed in the test (L2; no claim of rendering in any particular email client, which stays PR3-9); assertions use booleans with custom messages so a failure never prints a link (TC-3); then implement `backend/app/Mail/VerifyEmailAddress.php`, `backend/resources/views/mail/verify-email.blade.php` and `backend/resources/views/mail/verify-email-text.blade.php` with the approved copy unchanged. Lane: backend-developer. Deps: T002, T008
- [X] T010 Register the limiters `email-verification-send` (10/min per user id) and `email-verification-confirm` (30/min per user id) and the failed-confirmation limiter key (10 per 15 minutes per user id) in `backend/app/Providers/AppServiceProvider.php` (contracts §5, FR-017); exercised by T014 and T020. Lane: lead (shared file). Deps: T001
- [X] T011 Write `backend/tests/Feature/EmailVerification/IssueEmailVerificationTest.php` first (R5, TC-2, TC-5, PD-A, FR-005, FR-024 to FR-026, FR-045, TR-013, SC-011): T1 locks the `users` row, re-checks `active` and `users.email_verified_at`, applies the limits and inserts a `pending` row with `email_verifications.email_hash`, `email_verifications.token_hash`, `email_verifications.requested_at` and `email_verifications.expires_at` (+60 min); the hand-off runs with `DB::transactionLevel() === 0` (asserted inside a fake transport) through `VerificationTransport`; T2 locks `users` then the row and sets `email_verifications.status` to `sent` and `email_verifications.sent_at` only when all six conditions hold (accepted, within 120 s, no higher-`id` `sent` row, account active, `email_hash` matches the current email, account unverified), one negative test per condition; otherwise `failed` with `email_verifications.token_hash` null; duplicate finalize and finalize of a missing row are no-ops; a lower-`id` finalize after a higher-`id` `sent` fails; an older row finalizes `sent` after a newer failure and stays current; a failed or pending newer attempt leaves the older link valid; finalize never writes `users` (verified timestamp, `updated_at` and the consumed evidence row unchanged); the email-identity case changes the stored fixture email in the test (no change path exists); outcome mapping `sent`, `unconfirmed`, `rate_limited`, `already_verified`, `inactive`. Lane: backend-developer. Deps: T005, T006, T007, T008, T009
- [X] T012 Implement `backend/app/EmailVerification/IssueEmailVerification.php` and `backend/app/EmailVerification/VerificationOutcome.php` until T011 passes: public reserve, hand-off and finalize steps (so MySQL workers can interleave them), lock order `users` then `email_verifications`, no lock across SMTP, logs without recipient, token or link. Lane: backend-developer. Deps: T011

**Checkpoint**: domain foundation complete; no endpoint exists yet.

### Phase 3: User Story 1 — Verify my email address from the link (P1) 🎯 MVP (backend)

**Independent test**: spec US1 (backend part): confirming a valid current link as its signed-in active owner records one
verification time; opening a link changes nothing; another account's link verifies nothing and answers the generic
`invalid`.

- [X] T013 [US1] Write `backend/tests/Feature/EmailVerification/ConfirmEmailVerificationTest.php` first (R6, SC-1 Option A, contracts §2; FR-002, FR-003, FR-006, FR-007, FR-017, FR-020 to FR-022, SPR-001 to SPR-003, SPR-008; TR-001 to TR-004; US1-1 to US1-7, US4-1 to US4-5; SC-001, SC-002): every outcome in the R6 order; `already_verified` answered without inspecting the token; the lookup is scoped to the session user (query log shows the `user_id` predicate; no other account's row is read or locked); unknown, malformed (no `errors` object, value never echoed), another account's (valid, expired, used), pending, failed, superseded, consumed and address-mismatched tokens return a byte-identical 422 `invalid` body; `expired` only for the caller's own current link, at 59:59 valid and at 60:00 expired; success sets `users.email_verified_at` once via `forceFill`, `email_verifications.consumed_at` and clears `email_verifications.token_hash`; idempotent repeat keeps the original time; neither account verified on mismatch; 401 unauthenticated (token reusable afterwards), existing 403 for a non-active account, 419 without CSRF, 405 on GET; failed-attempt limiter counts every `invalid` and `expired` once, 10 per 15 minutes then 429 `too_many_attempts` with `Retry-After`; `verified` and `already_verified` not counted; route throttle 30/min. Lane: backend-developer. Deps: T010, T012
- [X] T014 [US1] Implement `backend/app/EmailVerification/ConfirmEmailVerification.php`, `backend/app/Http/Requests/Auth/ConfirmEmailVerificationRequest.php` (format check, no echo) and `backend/app/Http/Controllers/Api/V1/Auth/ConfirmEmailVerificationController.php`; add `POST /api/v1/auth/email-verification/confirm` to `backend/routes/api.php` with `auth.no-store`, `remember.current`, `auth:sanctum`, `account.active` and `throttle:email-verification-confirm`; add `dontFlash('token')` in `backend/bootstrap/app.php`; until T013 passes. Lane: backend-developer for the action, request and controller; lead for `routes/api.php` and `bootstrap/app.php`. Deps: T013

### Phase 4: User Story 2 — Receive a verification email when I register (P1) 🎯 MVP (backend)

**Independent test**: spec US2 (backend part): registration returns 201 with `meta.verification_email`, one captured
email, and the account and session survive every delivery failure.

- [X] T015 [US2] Write `backend/tests/Feature/EmailVerification/RegistrationVerificationEmailTest.php` first and extend `backend/tests/Feature/Auth/RegistrationTest.php` without weakening it (R19, TC-4, contracts §3; FR-009 to FR-011, FR-053; TR-006; US2-1 to US2-6; SC-005): one email on success; none for every Feature 001 rejection (validation, duplicate address, rate limit, registration unavailable); issuance runs after the account transaction committed and after login (`DB::transactionLevel() === 0`); `meta.verification_email.delivery` is `sent`, `unconfirmed`, `rate_limited` or `unavailable` with the contract fields; a throwing transport and a throwing reservation each leave the account, profile and session intact with 201; the request counts toward the cooldown and hourly limit; the existing `message` and `data` are unchanged. Lane: backend-developer. Deps: T012
- [X] T016 [US2] Update `backend/app/Http/Controllers/Api/V1/Auth/RegisterController.php` to call `IssueEmailVerification` after commit and session regeneration, catch every exception from it and map the outcome to `meta.verification_email`, until T015 passes. Lane: backend-developer. Deps: T015

### Phase 5: User Story 3 — Request or resend a verification email (P2) (backend)

**Independent test**: spec US3 (backend part): the send endpoint enforces the cooldown, hourly limit and concurrency
rules, never names another account, and keeps an earlier usable link after a failed resend.

- [X] T017 [US3] Write `backend/tests/Feature/EmailVerification/SendEmailVerificationTest.php` first (contracts §1, §0 precedence; FR-012 to FR-016, FR-018, FR-024 to FR-026, FR-044 non-concurrent part, FR-045; TR-003, TR-005, TR-013; US3-1 to US3-8; SC-004, SC-011): 200 `sent` body with `retry_after`; 409 `already_verified` sends no email; 409 when the account verified during delivery; existing 403 when deactivated during delivery; 429 `cooldown` and `hourly_limit` with `Retry-After`, `reason` and `retry_after`, no email; route throttle 10/min; 503 `unconfirmed` with the PD-A message for throwing, timing-out and refused transports; any request body ignored (cannot name an account or address); 401, existing 403 for non-active accounts, 419 without CSRF; a successful resend supersedes the earlier link; a failed resend leaves it usable and leaves no usable unsent link. Lane: backend-developer. Deps: T010, T012
- [X] T018 [US3] Implement `backend/app/Http/Controllers/Api/V1/Auth/SendEmailVerificationController.php` and add `POST /api/v1/auth/email-verification` to `backend/routes/api.php` (same middleware chain, `throttle:email-verification-send`), until T017 passes; extend `backend/tests/Feature/Auth/RouteInventoryTest.php` with both new routes. Lane: backend-developer (controller), lead (`routes/api.php`, route inventory). Deps: T014, T017

### Phase 6: Cross-cutting privacy and concurrency (Increment 1)

- [X] T019 Write `backend/tests/Feature/EmailVerification/VerificationPrivacyTest.php` (TR-007, SC-006, SPR-004, SPR-005, SPR-006, TC-3): with a capturing log channel and exception reporter across registration, send (success, refusal, transport failure), confirm (every outcome) and validation failures, no raw token, link, token hash or recipient address appears in logs, reports, flashed input or any non-confirm response; the existing `QueryException` redaction still applies; no route, command or configuration sets `users.email_verified_at` outside `ConfirmEmailVerification` (inventory assertion over `routes/` and console commands); the middleware of every existing route is unchanged, so no verification restriction is added and unverified accounts keep every capability (FR-030, FR-031, TR-009). Fix any leak found. Lane: backend-developer. Deps: T016, T018
- [X] T020 Write `backend/tests/MySql/EmailVerificationConcurrencyTest.php` and the worker `backend/tests/MySql/Support/verification-worker.php` (reusing `WorkerHarness` and `ConcurrencyAssertions`; extend `WorkerHarness` only to select the worker script) for `brightpath_test` (AG-3; TR-002, TR-005, FR-022, FR-044, TC-2, TC-5; quickstart V7, V10, V19, V21, V22): simultaneous send requests (one accepted, one row, one email) and limits under concurrency; out-of-order successful finalization; duplicate finalization; failed and ambiguous outcomes leaving the earlier link usable; confirmation racing a pending resend; concurrent and duplicate confirmations (one `users.email_verified_at`); link A verified while request B is pending, then B finalizes `failed` with A's consumed row and timestamp unchanged; deactivation during delivery; finalize past the 120 s deadline; the unique `email_verifications.token_hash` constraint. The agent does not run it (T026). Lane: backend-developer. Deps: T014, T018

### Increment 1 verification gate (no story label)

- [X] T021 Run the targeted checks and record them in `verification.md`: `php artisan test --filter=EmailVerification`, `php artisan test tests/Feature/Auth`, `vendor/bin/pint --test`, `git diff --check` plus an untracked-file whitespace check; compare every response body with contracts/verification-api.md; confirm `phpunit.xml` still forces `MAIL_MAILER=array`. Lane: qa-engineer (verification coordinator). Deps: T019, T020
- [X] T022 Focused independent security review of Increment 1 (high risk; plan "Security and privacy controls"): token generation and hashing, scoped lookup and the byte-identical generic response, limiter keys, lock order and the T2 conditions, no lock across SMTP, finalize never writing `users`, transport allowlist, `dontFlash`, logs, registration isolation, evidence. Read-only; prioritized findings to the lead. Lane: security-reviewer. Deps: T021
- [X] T023 Fix every critical and high finding of T022 and every failure of T021, retest the affected tests only, and record the outcome and the new tested code state; apply the re-verification rule (Notes) to every fix; request a re-review only if a fix is material. Increment 1 is not accepted with any unresolved critical security or data-integrity defect. Lane: lead (delegating bounded fixes). Deps: T022
- [X] T024 [OWNER] Install Mailpit per quickstart A (official release, SHA-256 checksum verified, extracted outside the repository, version recorded); start the development instance on 127.0.0.1:1025/8025 and check the loopback-only bindings. If Windows Application Control blocks it, stop and report; nothing is bypassed (PD-F). Deps: T021
- [X] T025 [OWNER] Edit `backend/.env` per quickstart B (agents never read or edit it), run `php artisan config:clear`, and smoke-test one branded email into the development Mailpit by a method the owner chooses that changes no verification state (for example sending the Mailable with a dummy token to a fictional recipient); delete the captured message afterwards. Deps: T024
- [X] T026 [OWNER] Run the MySQL suite under AG-3 from a trusted terminal (`php vendor/bin/phpunit -c phpunit.mysql.xml`, password only in the process environment) and share the result line, counts and any failing test names; the lead records the sanitized summary in `verification.md` and fixes failures (re-run by the owner). Deps: T023
- [X] T027 Increment 1 report (CLAUDE.md §9) and **owner acceptance checkpoint**: completed tasks, check statuses, defects corrected, open items, recommended commit for the owner. **Stop**: Increment 2 starts only after the owner explicitly accepts Increment 1. Lane: lead. Deps: T023, T025, T026

---

## Increment 2 — Frontend verification experience and isolated browser verification

**Goal**: the `/verify-email` page with fragment-only token handling, inline sign-in, the SC-1 generic state and
recovery actions; the shared send prompt on the dashboard, `/home` and the Coach Review step; the registration notice;
the AG-4 isolation guards, the test Mailpit and the `verify-email.mjs` harness; focused browser verification.

**Independent test**: quickstart V1 to V6, V8, V11, V16 to V18 pass on the isolated environment at 320, 768 and 1280 px
and at 200% zoom, with keyboard operation, announced status changes and no token in the URL, history or storage.

Before writing frontend code, read the relevant guides in `frontend/node_modules/next/dist/docs/` (client components,
`metadata` including `robots` and `referrer`, navigation) per `frontend/AGENTS.md`, and heed deprecation notices.

### Phase 7: Shared frontend foundation

- [X] T028 Extend `frontend/src/lib/api.ts` with a typed `verificationApi` (`send()`, `confirm(token)`) and the `meta.verification_email` type on registration (contracts §1 to §3): typed outcomes for 200, 409, 422 `invalid`/`expired`, 429 (`reason`, `retry_after`), 503 `unconfirmed`; existing CSRF retry and credentials unchanged; the token is never logged, never put in a URL and never stored. Lane: lead (shared file). Deps: T027
- [X] T029 [P] [US3] Create `frontend/src/components/verification/EmailVerificationPrompt.tsx` (ui-routes §4; FR-019, FR-024, FR-026, FR-038, FR-042, FR-043): idle, sending (`aria-busy`), sent, cooldown with a countdown never shorter than the server `retry_after`, hourly limit, unconfirmed (PD-A wording) and already-verified states; `role="status"` announcements; no automatic retry; existing BrightPath tokens and patterns. Lane: frontend-developer. Deps: T028
- [X] T030 [P] [US1] Add the optional `onSignedIn?: () => void` prop to `frontend/src/components/auth/SignInForm.tsx` (ui-routes §2, TC-1, FR-041): when provided, a successful sign-in and the 409 already-signed-in path call it instead of `router.replace("/home")`; without it, behaviour is unchanged; `/login` is not changed. Lane: frontend-developer. Deps: T027

### Phase 8: User Story 1 — Verify my email address from the link (P1) 🎯 MVP (frontend)

- [X] T031 [US1] Create `frontend/src/app/(site)/verify-email/page.tsx` (metadata `robots` noindex, `referrer` `no-referrer`) and `frontend/src/components/verification/VerifyEmailView.tsx` (ui-routes §1, R13, TC-1; FR-006, FR-007, FR-020 to FR-023, FR-040 to FR-043; US1-1 to US1-7; SC-002, SC-003, SC-007): read `window.location.hash` once, accept only `#token=` plus 43 base64url characters, immediately `history.replaceState(null, '', '/verify-email')`; keep the token only in component state and clear it after `verified`, `already_verified`, a non-active account or Cancel; no request until "Verify my email" is pressed; inline `SignInForm` with `onSignedIn` when signed out and after a 401 (token kept); always offer "Switch account" (`auth.logout()`, no navigation) while a token is held; states Loading, Missing link, Sign-in required, Confirm (own email shown), Confirming, Verified, Already verified, Expired, Rate limited, Error (user-initiated retry), Account not active; after success call `auth.refresh()`; focus moves to the outcome heading; never localStorage, sessionStorage, IndexedDB, cookies, query strings or console output. Lane: frontend-developer. Deps: T028, T029, T030

### Phase 9: User Story 4 — Understand and recover from a link that does not work (P2) (frontend)

- [X] T032 [US4] Implement the generic "Unable to verify your email" state in `frontend/src/components/verification/VerifyEmailView.tsx` (SC-1 Option A, FR-021, FR-040, US4-1 to US4-5, ui-routes §1): the approved heading and message for every 422 `invalid`; actions "Switch account" (inline sign-in with the token kept) and "Request a new verification email" (the shared prompt for the signed-in account, hidden once verified, limits apply); the cause is never shown; `expired` keeps its own message and send action; 429 shows the wait. Lane: frontend-developer. Deps: T031

### Phase 10: User Story 2 — Receive a verification email when I register (P1) (frontend)

- [X] T033 [US2] Show the one-time registration notice (ui-routes §3, TC-4, R13; FR-011, FR-024, FR-026; US2-2, US2-3) through a root-level in-memory notice (H2): `CoachStatusProvider` is mounted only inside `DashboardShell`, so `SignUpForm` cannot reach it and Coach notices are not used or changed. (1) Create `frontend/src/components/notices/RegistrationNoticeProvider.tsx` and mount it inside `AuthProvider` in `frontend/src/app/layout.tsx` (lead: single writer of both files; `AuthProvider` itself unchanged). It holds at most one notice in React state, tagged with the new account's id from the registration response; `take()` returns it only when the authenticated user id matches, and clears it on that read; it is cleared when the authenticated user changes or signs out, when it is not taken within 60 seconds (abandonment), and on reload (memory only). No localStorage, sessionStorage, cookies or query parameters. (2) `frontend/src/components/auth/SignUpForm.tsx` stores `meta.verification_email` before the existing client-side `router.replace("/home")`. (3) `frontend/src/components/dashboard/HomeView.tsx` takes it once on mount and renders the `sent`, `unconfirmed`, `rate_limited` and `unavailable`/missing variants with the send prompt; never claims receipt; never suggests registration failed. Verified in the browser by T037 and T041 (shown once after registration; not after a reload; not shown after signing out and signing in as another account; Coach notices unaffected). Lane: lead (provider, layout), frontend-developer (SignUpForm, HomeView). Deps: T029

### Phase 11: User Story 5 — See accurate verification status (P2) (frontend)

- [X] T034 [US5] Replace the Feature 001 "isn't available yet" note in `frontend/src/components/dashboard/DashboardView.tsx` with the real status and `EmailVerificationPrompt` when unverified, and add the non-blocking unverified notice to `frontend/src/components/dashboard/HomeView.tsx` (hidden for verified users) (FR-038, FR-039, FR-030, FR-031; US5-1 to US5-3; supersession F001 FR-072). Lane: frontend-developer. Deps: T029, T033
- [X] T035 [US5] Add the "Email address: Verified / Not verified" line with the prompt to the Review step of `frontend/src/components/coach/CoachOnboarding.tsx` (FR-036, FR-037, US5-4, US5-5; supersession F002 FR-013): it never promises that verification makes activation available, never suggests production availability or identity verification; the Activate button still follows `coach.activation.available`. Lane: frontend-developer. Deps: T029

### Phase 12: Isolated browser-test infrastructure (AG-4; no story label)

- [X] T036 Extend `backend/scripts/browser-test-backend.ps1` (R16, PD-F, PD-G; M1, M2, M4): new `-MailpitPath` parameter; `-Start` launches the test Mailpit with `--smtp 127.0.0.1:1026 --listen 127.0.0.1:8026` and its message database in one dedicated directory, `storage/app/browser-test/mailpit/` (M4: Mailpit's default storage is a temporary file in the system temp folder, not memory, and a forced stop may leave it behind, so a known directory is used; confirm the flag against the installed version's `--help`); verifies both listeners are bound to `127.0.0.1` only (`Get-NetTCPConnection`); refuses if ports 1025 or 8025 appear in any effective mail setting; sets process-only `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1026`, `MAIL_TIMEOUT=10` and `LOG_CHANNEL=stderr` for the backend (M2: its log then goes only to the launcher-owned `storage/app/browser-test/backend.err.log`, never to the shared `storage/logs/laravel.log`); records the Mailpit PID, executable path and command line with the others. New guarded actions `-StopMailpit` and `-StartMailpit` (M1) stop and restart **only** the recorded test Mailpit after re-verifying its PID, executable path, command line and ports 1026/8026, confirm the port is closed after the stop and listening on loopback after the restart, and refuse anything else. `-Stop` re-verifies each PID before stopping it, then deletes the Mailpit directory only if its resolved full path equals `storage/app/browser-test/mailpit` exactly, it is not a symbolic link or junction (no `ReparsePoint` attribute), and it holds only Mailpit database files; otherwise it refuses and reports. The owner's Mailpit and its storage are never touched. The existing database, grant, storage and uncached-config guards stay unchanged. Lane: lead. Deps: T027
- [X] T037 [P] Create `frontend/scripts/verify-email.mjs` (dependency-free Edge/CDP like `verify-coach.mjs`; R16, R18, TC-3): positively requires exactly `--base http://127.0.0.1:3001`, `--api http://127.0.0.1:8001` and `--mailpit http://127.0.0.1:8026` (defaults are these values; any other value, environment override or fallback is refused); registers fictional accounts on the isolated instance; reads captured messages in memory through the Mailpit API, checks envelope, both parts and copy, prints `[link redacted]` instead of links, takes no screenshot of the inbox or of a URL carrying the fragment, and deletes only the messages it read. Journeys V1 to V6, V8, V11, V16 to V18 and the registration-notice checks of T033, at 320, 768 and 1280 px and at 200% zoom (H1): zoom is real page zoom, not a plain resize: the harness sets a device scale factor of 2 with the CSS viewport halved, as browser zoom does, confirms `window.devicePixelRatio === 2` and that body text renders at twice its 100% device-pixel size, and checks that the verification states reflow without horizontal scrolling or loss of content or function; keyboard operation, focus and announced-status checks; storage, history and address-bar token checks. Delivery failure (V2, V8; M1): the harness keeps link A in memory, calls the launcher's `-StopMailpit` as a child process, confirms the failure condition really occurred (port 1026 closed and the send answered 503 `unconfirmed`), checks the UI, calls `-StartMailpit`, confirms the listener is back, and then confirms that link A still verifies. Times the signed-out journey (L1, SC-003) from opening the link to the Verified state, covering inline sign-in and confirmation, and reports the measured seconds against the 2-minute target as a controlled automated timing, not as evidence of real-user usability. Lane: frontend-developer. Deps: T031, T032, T033, T034, T036
- [X] T038 [P] Make `frontend/scripts/verify-auth.mjs`, `frontend/scripts/verify-profile.mjs` and `frontend/scripts/verify-coach.mjs` positively require the isolated endpoints (L4): defaults `http://127.0.0.1:3001` and `http://127.0.0.1:8001`, and any other `--base`/`--api` value or `VERIFY_BASE_URL`/`VERIFY_API_URL` override is refused (not only ports 3000 and 8000), so no harness can fall back to `brightpath_dev` (FR-059, PD-G); journeys otherwise unchanged. Lane: frontend-developer. Deps: T027

### Increment 2 verification gate (no story label)

- [X] T039 Run `npm run lint`, `npx tsc --noEmit` and `npm run build` in `frontend/` and record the results (TR-012). Lane: qa-engineer. Deps: T035, T037, T038
- [X] T040 Run the AG-4 guard checks before any reset: `browser-test-backend.ps1 -Reset` preflight passes (database identity, grants, uncached config), `-Start -MailpitPath …` passes the loopback, port, log-channel and Mailpit-directory checks, and `-StopMailpit`/`-StartMailpit` refuse a PID or command line that is not the recorded test Mailpit; record them. **AG-4 operations start only after this task passes**; on any mismatch stop and report. Lane: qa-engineer. Deps: T036, T039
- [X] T041 Run `verify-email.mjs` on the isolated environment (quickstart V1 to V6, V8, V11, V16 to V18; TR-011, TR-014, SC-002, SC-003, SC-006, SC-010) at 320, 768 and 1280 px and at 200% zoom, covering signed-out continuation, in-page sign-in, Switch account recovery, session expiry and re-sign-in, explicit confirmation, no mutation on open, resend and delivery feedback (including the controlled Mailpit interruption and restoration of V2 and V8), the registration notice (once, account-bound, gone after reload), reload and navigation limits, authoritative status refresh, responsive, zoom and accessible states, and the token's absence from URL, history, storage, console and third-party requests; record the SC-003 timing. Then a count-only sensitive-data scan (M2) of the approved isolated files only (`storage/app/browser-test/*.log` and the sanitized evidence): counts of raw-token patterns (43 base64url characters after `token=`), complete verification links and recipient addresses of the run's fictional accounts, each required to be 0; matches are never printed. Then `-Stop` with PID verification. Record sanitized evidence and the tested code state only. Lane: qa-engineer. Deps: T040
- [X] T042 Fix the defects found by T039 to T041 within scope, retest only the affected journeys, apply the re-verification rule (Notes), and record the outcome and the new tested code state. Lane: lead (delegating bounded fixes to frontend-developer). Deps: T041
- [X] T043 Increment 2 report and **owner acceptance checkpoint**. **Stop**: Increment 3 starts only after the owner explicitly accepts Increment 2. Lane: lead. Deps: T042

---

## Increment 3 — Standard Coach activation integration

**Goal**: the local standard activation pathway inside the existing `CoachEligibility`, with the default-off setting,
the `local_standard` basis, per-basis continuing eligibility and no new activation journey (AC-1, FR-046 to FR-052,
FR-061).

**Independent test**: spec US6: with the setting on, a verified fictional non-designated account activates once with
basis `local_standard`; every denied condition of TR-015 leaves the draft unchanged; the fictional pathway is
unchanged.

### Phase 13: User Story 6 — Activate my Coach profile locally after verifying my email (P2)

- [X] T044 [US6] Write the eligibility tests first (R14, PD-E; FR-032 to FR-035, FR-046, FR-048 to FR-052, FR-061, SPR-010, SPR-011; TR-008, TR-015, TR-016; US6-1 to US6-13; SC-008, SC-012, SC-013): extend `backend/tests/Unit/Coach/CoachEligibilityTest.php` (standard rules use `EmailVerificationEvidence`; local path needs environment `local` and the setting; precedence production → fictional `development` → `local_standard`; per-basis continuing eligibility; unknown basis fails closed; production path still false; environment `testing` or `production` with the setting true stays closed, so there is no test-environment bypass) and create `backend/tests/Feature/Coach/LocalStandardActivationTest.php` (permitted activation creates one Active profile, `coach_profiles.activation_basis` and `coach_status_events.activation_basis` `local_standard`, basis immutable and never in responses; denied for setting off, unverified, manual `email_verified_at` without evidence, evidence of a former address, non-active account, unauthenticated, non-local with both settings on, invalid or missing draft information, existing profile; drafts and draft photos unchanged on every denial; no activation on verification; workspace, profile editing, photo upload, replacement and removal and lifecycle actions while conditions hold; capabilities withheld with status unchanged when the setting is off or not local, restored without automatic resume or reactivation; restriction precedence; resume and reactivation per basis; fictional-account precedence when both admit). Extend `backend/tests/Feature/Coach/ActivationBasisTest.php`, `CoachEligibilityChangeTest.php` and `backend/tests/Unit/Coach/CoachEnumsTest.php` without weakening Feature 002 assertions (supersession rows F002 FR-009, FR-011, FR-085, FR-104, TR-008). Lane: backend-developer. Deps: T043
- [X] T045 [US6] Add `LocalStandard = 'local_standard'` to `backend/app/Enums/ActivationBasis.php` (fits `coach_profiles.activation_basis` and `coach_status_events.activation_basis`; no migration); add `brightpath.local_standard_coach_activation` from `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION` (default false) to `backend/config/brightpath.php`; document it as `false` in `backend/.env.example`; force it to `false` in `backend/phpunit.xml` and `backend/phpunit.mysql.xml`; extend `backend/tests/Feature/Coach/DevelopmentActivationConfigTest.php` for the new key's default and forcing. Lane: backend-developer. Deps: T044
- [X] T046 [US6] Extend `backend/app/Coach/CoachEligibility.php` with `meetsStandardRules()` (active and `EmailVerificationEvidence::holds()`), `localStandardPathSatisfied()` and the `activationBasisFor()` order, and add `LocalStandard` to the per-basis `isEligible()` map, until T044 passes; `backend/app/Coach/Actions/ActivateCoach.php`, `CoachAccess` and `LockedCoach` keep their logic (no second activation path; FR-061). Lane: backend-developer. Deps: T045
- [X] T047 [US6] Write `backend/tests/MySql/LocalStandardActivationConcurrencyTest.php` (AG-3; TR-015 concurrency, US6-12): two simultaneous activations by an eligible verified fictional account produce one profile and one `activated` event; reuse `coach-worker.php` with a `local_standard` setup (environment `local` and the setting set inside the worker, as the fictional-path workers do). The agent does not run it (T051). Lane: backend-developer. Deps: T046
- [X] T048 [P] [US5] Confirm the Coach feedback after verification in `frontend/src/components/coach/CoachOnboarding.tsx` and `frontend/src/components/coach/StatusPanel.tsx` (FR-023, FR-033, FR-036, FR-037; US5-4 to US5-7; US6-2, US6-3): after verification the email line shows met and activation follows the backend's `activation.available`; the status refresh happens when the dashboard shell mounts; no copy implies automatic activation, production availability or identity verification. Change only what the existing Increment 2 work does not already satisfy. Lane: frontend-developer. Deps: T046
- [X] T049 [P] [US6] Add the opt-in `-StandardActivation` switch (default off) to `backend/scripts/browser-test-backend.ps1` (process-only `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION=true`) and add the Coach journeys to `frontend/scripts/verify-email.mjs` (quickstart V13 with the switch; V14 setting-off denial with the draft kept). Lane: lead (script), frontend-developer (harness). Deps: T046

### Increment 3 verification gate (no story label)

- [X] T050 Run the targeted checks and record them: `php artisan test --filter=Coach`, `php artisan test --filter=EmailVerification` (evidence), `vendor/bin/pint --test`; and, if T048 changed frontend files, `npm run lint`, `npx tsc --noEmit`, `npm run build`. Lane: qa-engineer. Deps: T047, T048, T049
- [X] T051 [OWNER] Run the MySQL suite under AG-3 (including `LocalStandardActivationConcurrencyTest` and the existing Feature 002 activation, lifecycle and restriction races) and share the sanitized summary; the lead records it and fixes failures. Deps: T050
- [X] T052 Run the focused Coach browser regression under AG-4 (after the T040 guards pass again): `verify-coach.mjs` with the switch off (quickstart V15; fictional pathway unchanged) and the `verify-email.mjs` Coach journeys with the switch on (V13, V14); record sanitized evidence; `-Stop` with PID verification. Lane: qa-engineer. Deps: T050
- [X] T053 Fix the defects found by T050 to T052, retest the affected tests and journeys, apply the re-verification rule (Notes), record the tested code state, and give the Increment 3 report and **owner acceptance checkpoint**. **Stop**: Increment 4 starts only after the owner explicitly accepts Increment 3. Lane: lead. Deps: T051, T052

---

## Increment 4 — End-to-end verification and closure (no story label)

**Goal**: the complete regression once, final browser verification across every feature, security reconciliation,
requirement reconciliation, the owner's manual journey, release-prerequisite reconciliation and closure.

- [X] T054 Complete backend regression once (TR-010, SC-009): `composer test` (default suite), `vendor/bin/pint --test`, `composer validate`, `composer audit` (advisories reported, never fixed by an unapproved dependency change), `php artisan route:list` reviewed against contracts; record counts. Lane: qa-engineer. Deps: T053
- [X] T055 [OWNER] Decide whether the AG-3 MySQL results of T026 and T051 still apply; if any backend code changed after them, run the MySQL suite once more and share the sanitized summary for the lead to record. Deps: T054
- [X] T056 Complete frontend checks once: `npm run lint`, `npx tsc --noEmit`, `npm run build`. Lane: qa-engineer. Deps: T053
- [X] T057 Final browser verification on the isolated environment under AG-4 (guards re-checked first): `verify-auth.mjs`, `verify-profile.mjs`, `verify-email.mjs` (all journeys, including actual SMTP delivery to the test Mailpit, the branded HTML and plain-text parts checked in memory, and the controlled delivery-failure scenario) and `verify-coach.mjs`, at 320, 768 and 1280 px and, for the verification states, at 200% zoom (as T037); responsive, zoom and keyboard checks; the count-only sensitive-data scan of T041 over this run's isolated logs and evidence; sanitized evidence and the tested code state only; `-Stop` with PID verification (TR-011, TR-014, SC-006, SC-010, SC-014). Lane: qa-engineer. Deps: T055, T056
- [X] T058 Security reconciliation: review the changes made since T022 and confirm that its findings stay resolved; targeted re-review only where code changed materially (FR-059 isolation, SPR-001 to SPR-012). Lane: security-reviewer. Deps: T057
- [X] T059 Requirement and acceptance reconciliation against the evidence: 46 acceptance scenarios, FR-001 to FR-061, SPR-001 to SPR-012, TR-001 to TR-017, SC-001 to SC-015 (SC-003 and SC-015 included), quickstart V1 to V22, research R1 to R19, the supersession table and the decision traceability; list gaps and deviations. Lane: specification-reviewer. Deps: T057, T058
- [X] T060 Fix any gap of T057 to T059 within scope, retest only what the fix affects, apply the re-verification rule (Notes), including an owner-run AG-3 MySQL suite and a targeted security re-review when it requires them, and record the outcome and the final tested code state. Lane: lead. Deps: T059
- [X] T061 [OWNER] Owner manual acceptance in `brightpath_dev` with the owner's existing personal account and saved Coach draft (spec "Owner Manual Verification"; quickstart E): (1) start the normal local environment; (2) start and configure the owner's Mailpit; (3) enable the local standard-activation setting; (4) sign in; (5) request a verification email; (6) inspect the branded email in Mailpit; (7) open the link; (8) explicitly confirm; (9) confirm the verified status on the dashboard and Review step; (10) resume the saved draft; (11) explicitly activate; (12) check the Coach Dashboard, profile editing, photo management and permitted lifecycle actions. Agents do not run, script or observe this through the owner's account (FR-060). The owner reports the outcome without links or personal data; local Mailpit verification is not proof of external mailbox ownership (FR-047). Deps: T060
- [X] T062 [OWNER] Optional at this stage: the manual screen-reader and forced-colours checks of the verification journeys and the main email clients check (PR3-5, PR3-9). If not performed, both stay **Open** release prerequisites. Deps: T060 — **Closed 2026-12-22 by owner decision: optional, not performed; PR3-5 and PR3-9 remain Open.**
- [X] T063 Complete `specs/003-email-verification/verification.md` and write `specs/003-email-verification/closure.md`: results per gate; deviations; known limitations (SMTP and database not atomic; token lost on reload; application-level evidence; local verification is not mailbox proof); the release prerequisites below, all still **Open** unless evidence closes one; and a proposed `CLAUDE.md` §2 update for the owner's approval (not applied without it). Lane: lead. Deps: T061, T062
- [X] T064 Final report (CLAUDE.md §9) and **owner feature acceptance**, with the final `git status` and the recommended commit for the owner. Production release stays blocked. Lane: lead. Deps: T063

---

## Release prerequisites (tracked; outside the approved local scope; never closed by these tasks)

| ID | Item | Status |
|---|---|---|
| PR3-1 | Production email provider, sender identity and credentials through approved secret-safe configuration | Open |
| PR3-2 | Deliverability (sender authentication), bounce and failure monitoring, support handling | Open |
| PR3-3 | Rate-limit keying behind the chosen hosting proxies | Open |
| PR3-4 | F001 OD-3 duplicate-email disclosure revisited before public registration | Open |
| PR3-5 | Manual screen-reader and forced-colours verification (T062 may provide evidence) | Open |
| PR3-6 | HTTPS for verification links and Secure cookies in production | Open |
| PR3-7 | Local capture not used, and unable to receive mail, in any production environment | Open |
| PR3-8 | Both local activation pathways unavailable in production (extends F002 PR2-4) | Open |
| PR3-9 | Branded email rendering in the owner-selected email clients (T062 may provide evidence) | Open |
| PR-P1 | Production scheduling and monitoring of `model:prune` for verification records | Open |
| F002 PR2-2 to PR2-10 | Feature 002 production-release prerequisites | Open (unchanged) |
| F001 closure items | Feature 001 release prerequisites | Open (unchanged) |

---

## Dependencies and execution order

### Increment dependencies (sequential, TC-6)

- **Increment 1** (T001 to T027) blocks everything. Inside it: T001 → foundational T002 to T012 → US1 (T013, T014),
  US2 (T015, T016) and US3 (T017, T018) → T019, T020 → gate T021 to T027.
- **Increment 2** (T028 to T043) starts after the owner accepts Increment 1 (T027).
- **Increment 3** (T044 to T053) starts after the owner accepts Increment 2 (T043).
- **Increment 4** (T054 to T064) starts after the owner accepts Increment 3 (T053).

### User story dependencies

- US1 and US2 (P1) share the foundation (T002 to T012); US2 and US3 depend on `IssueEmailVerification` (T012).
- US4 backend behaviour is delivered by the US1 confirmation tasks (T013, T014); its frontend state is T032.
- US5 depends on the send prompt (T029) and, for Coach feedback, on Increment 3 (T048).
- US6 depends on the verification evidence (T006) and the confirmation journey (T014).

### Critical path

T001 → T003 → T004 → T006/T007 → T011 → T012 → T013 → T014 → T017 → T018 → T019/T020 → T021 → T022 → T023 → T026 →
T027 → T028 → T031 → T032 → T037 → T039 → T040 → T041 → T042 → T043 → T044 → T045 → T046 → T050 → T051/T052 → T053 →
T054 → T057 → T058 → T059 → T060 → T061 → T063 → T064.

### Justified parallel opportunities

- Increment 1: T002, T003 and T008 touch separate files and depend only on T001; T009 after T002 and T008 runs beside
  T004 to T007. T010 is a lead-owned shared file.
- Increment 2: T029 (`EmailVerificationPrompt.tsx`) and T030 (`SignInForm.tsx`); T036 (PowerShell script) runs beside
  the frontend work; T037 and T038 are separate harness files.
- Increment 3: T048 (frontend) and T049 (scripts) after T046.
- Never in parallel: two writers of one file, two agents driving the browser-test environment or the MySQL suite, or
  work across increments.

### Parallel example (Increment 1, after T001)

```text
backend-developer: T002 VerificationToken test then implementation
backend-developer: T003 schema test then migration
backend-developer: T008 transport allowlist test then implementation
lead:              T010 limiter registration
```

---

## Traceability (concise; requirements → tasks)

| Area | Requirements | Tasks |
|---|---|---|
| Links and confirmation | FR-001 to FR-008, FR-020 to FR-023, SPR-001 to SPR-003, SPR-008 | T002, T003, T011 to T014, T031, T032 |
| Registration delivery | FR-009 to FR-011 | T015, T016, T033 |
| Requests and limits | FR-012 to FR-019, FR-044 | T007, T010, T017, T018, T020, T029 |
| Delivery failure and environments | FR-024 to FR-029, FR-045, FR-047 | T008, T011, T012, T017, T024, T025, T036 |
| Unverified capabilities | FR-030, FR-031 | T019 (no new middleware), T034, T054 |
| Coach integration | FR-032 to FR-037, FR-046, FR-048 to FR-052, FR-061 | T035, T044 to T049 |
| Frontend experience | FR-038 to FR-043 | T029 to T035 |
| Branded email | FR-053 to FR-058 | T008, T009, T057 |
| Environment separation | FR-059, FR-060, SPR-012 | Authorizations section, T036 to T038, T040, T061 |
| Privacy and bypass | SPR-004 to SPR-007, SPR-009 to SPR-011 | T008, T014, T019, T044, T046, T058 |
| Tests | TR-001 to TR-017 | TR-001 to TR-004: T013; TR-005: T007, T017, T020; TR-006: T015; TR-007: T019; TR-008: T044; TR-009: T034, T054; TR-010: T044, T054, T057; TR-011: T041, T057; TR-012: T039, T056; TR-013: T011, T017; TR-014: T036, T041; TR-015, TR-016: T044, T047; TR-017: T009 |
| Success criteria | SC-001 to SC-015 | SC-001, SC-002: T013, T041; SC-003: T041; SC-004: T017, T020; SC-005: T015; SC-006: T019, T041; SC-007: T031, T034; SC-008: T044; SC-009: T054, T057; SC-010: T041, T057; SC-011: T011, T017; SC-012, SC-013: T044, T052; SC-014: T009, T057; SC-015: Authorizations section, T059 |
| Acceptance scenarios (46) | US1-1 to US1-7; US2-1 to US2-6; US3-1 to US3-8; US4-1 to US4-5; US5-1 to US5-7; US6-1 to US6-13 | Backend T013, T015, T017, T044; frontend T031 to T035, T048; browser T041, T052, T057; reconciled in T059 |
| Quickstart checks | V1 to V22 | V1 to V6, V8, V11, V16 to V18: T037, T041; V7, V10, V19, V21, V22: T020, T026; V9: T013; V12: T019; V13 to V15: T049, T052; V20: T015 |
| Research decisions | R1 to R19 | R2: T002; R3: T031; R13: T031, T033; R4: T003; R5: T011, T012; R6: T013, T014; R7: T014, T018; R8: T007, T010; R9: T009; R10: T008; R11: T012; R12: T024; R14: T044 to T046; R15: T044; R16: T036 to T041; R17: T005; R18: T019, T037; R19: T015, T016; R1 (custom design): T003 to T014 |
| Supersession | F001 FR-072, FR-079, FR-051; F002 FR-008, FR-009 to FR-011, FR-013, FR-085, FR-104, FR-102, FR-103, TR-008, TR-011, SC-004, PR2-4 | T034, T019, T015, T044 to T046, T035, T048, release prerequisites table |
| Owner decisions | D-EMAIL.1 to D-EMAIL.16, OD-1 Option B, AC-1, PD-A to PD-G, TC-1 to TC-6, SC-1 Option A, AG-3, AG-4 | Covered through the rows above; TC-6 is the increment and gate structure |

---

## Notes

- No task is complete. Check a task only when its evidence exists and is recorded in `verification.md`.
- Owner-only tasks: T024, T025, T026, T051, T055, T061, T062 and the acceptance checkpoints T027, T043, T053, T064.
- No task adds a dependency, framework, queue, package or architecture outside the accepted plan; a need for one stops
  the work for an owner decision.
- Run each full suite once at its boundary; after a correction, retest only what it affects (CLAUDE.md §7).
- **Tested code state (M3)**: every gate records in `verification.md` the commit (`git rev-parse HEAD`), the
  `git status --porcelain` file list, and a deterministic fingerprint of the working tree: the SHA-256 of the sorted
  list of `path` and SHA-256 of each changed or untracked file relevant to the run (no file contents, no secrets;
  `backend/.env` and `storage/` are excluded). Evidence applies only to the recorded state.
- **Re-verification rule (M3)**: when a correction after a gate touches issuance, finalization, confirmation, locking,
  limits, verification evidence, transport selection, token handling or activation eligibility, the lead reassesses the
  affected evidence, reruns the targeted tests, asks the owner for an AG-3 MySQL run when concurrency-sensitive
  behaviour changed, and asks `security-reviewer` for a targeted re-review when the change is security-sensitive.
  Documentation-only or unrelated changes trigger no full-suite rerun.
