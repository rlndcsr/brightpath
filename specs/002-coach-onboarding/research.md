# Research: Coach Onboarding and Management (Feature 002)

**Spec**: [spec.md](spec.md), accepted at `29ba064` | **Plan**: [plan.md](plan.md) | **Date**: 2026-12-10; corrected
2026-12-11

This document records the technical research behind the plan. Each decision states what was chosen, why, and what
else was considered.

**Approval status**: the developer approved decision groups D-TECH.1 to D-TECH.10 on 2026-12-11, subject to the
corrections recorded here (C-1, B-1 to B-3, M-1 to M-15). The developer also approved D-TECH.11 (Option A) on
2026-12-11: a narrow specification clarification of FR-108 and FR-045 for browser-controlled navigation, which R20
reflects. The approval record and its mapping to TD-1 to TD-25 are in [plan.md](plan.md), "Approval record". The
accepted specification, as clarified, overrides any earlier assessment.

**Inputs**:

- the accepted specification and its checklist;
- the constitution (v1.2.0) and `CLAUDE.md`;
- the Feature 001 artifacts (`plan.md`, `contracts/`, `closure.md`);
- the current backend at `95553d6` (unchanged at `29ba064`);
- the exploratory Coach UI at `ff079d7`;
- the earlier backend assessment and its reconciliation (inputs only);
- the technical plan review of 2026-12-11.

**Status labels**: *Observed* = checked in the repository or runtime. *Proposed* = a recommendation in this plan.
*Approved* = covered by a D-TECH approval.

---

## R1. Existing platform facts (Observed)

| Area | Fact | Source |
|---|---|---|
| Runtime | PHP 8.3.30, Laravel 13.44.1, MySQL 8.4.3 (InnoDB), Next.js 16, React 19, TypeScript strict | Feature 001 plan; `composer.json`; `package.json` |
| Backend dependencies | `laravel/framework ^13.17`, `laravel/sanctum ^4.0`, `laravel/tinker`. No image library | `backend/composer.json` |
| PHP extensions | GD bundled 2.1 with JPEG, PNG, WebP (and AVIF, GIF) support; `exif`; `fileinfo`; `intl` (`Normalizer`); `zlib`; `hash`; `mbstring`; `curl`; `pdo_mysql`. No `imagick`. `proc_open` available; `disable_functions` empty (local build) | `php -m`, `gd_info()`, `extension_loaded()` |
| Local PHP limits | `memory_limit` 512M; `upload_max_filesize` and `post_max_size` 2G (Laragon defaults; production unknown) | `ini_get` |
| Routes | Only `v1/auth/*` and `v1/profile` in `routes/api.php`. No ID route parameters. CSRF cookie route in `web.php`, throttled | `routes/api.php`, `routes/web.php` |
| Middleware | `auth.no-store` (`PreventResponseCaching`: sets `Cache-Control: no-store, private` and `Pragma: no-cache` on any response object, also prepended to the whole `api` group), `remember.current`, `auth:sanctum`, `account.active` (403 and session ended for a non-active account), named per-user `throttle:*` | `bootstrap/app.php`, `PreventResponseCaching.php` |
| Error rendering | API errors below 500 become `{message}` using **the exception's own message** (fixed text only for 419 and 429). 500 is always generic, even with `APP_DEBUG=true`. Validation errors are `{message, errors}`. Exceptions are still reported (logged) by the default reporter | `bootstrap/app.php` |
| Exception preparation | `Handler::render()` calls `prepareException()` **before** the render callbacks (lines 721 to 723). `prepareException()` turns a `ModelNotFoundException` into a `NotFoundHttpException` that keeps the original message, `No query results for model [Class] id` (line 773). The project renderer would therefore return the model class and ID in the 404 body | `vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php` |
| Query exception text | `QueryException::formatMessage()` returns the driver message plus the SQL with the bindings interpolated, unless bindings are masked (lines 85 to 91). MySQL driver messages can themselves contain values (for example `Duplicate entry '…'`) | `vendor/.../Database/QueryException.php` |
| Request conventions | Form Requests normalize in `prepareForValidation` (trim, CRLF to LF), use `bail`, return verbatim user-facing messages, and reject every unknown body key in `after()`. Text-safety patterns: `RegisterRequest::NAME_PATTERN` (no control or bidi characters) and `UpdateProfileRequest::BIO_PATTERN` (line breaks and tabs allowed) | `UpdateProfileRequest.php`, `RegisterRequest.php` |
| Response conventions | Explicit-allowlist `JsonResource`s, `{data}` or `{message, data}` bodies, no internal IDs or timestamps unless required | `ProfileResource.php`, `contracts/profile-api.md` |
| Race handling | `RegisterController` wraps writes in `DB::transaction` and maps `UniqueConstraintViolationException` to a domain error | `RegisterController.php` |
| Rate limits | Named limiters per user (IP fallback): `profile-read` 120/min, `profile-update` 20/min | `AppServiceProvider.php` |
| Development gating | `RegisterRequest::authorize()` requires `app()->environment('local') && config('brightpath.dev_registration') === true`. Committed default `false`; `phpunit.xml` forces it off. Tests switch with `$this->app['env'] = 'local'` | `config/brightpath.php`, `phpunit.xml`, `InteractsWithAuthApi::enableRegistration()` |
| CORS and Sanctum | `allowed_methods` = `GET, POST, PATCH`; allowed origins from `FRONTEND_URL`; fixed header allowlist. Stateful domains from `SANCTUM_STATEFUL_DOMAINS` | `config/cors.php`, `config/sanctum.php` |
| Database configuration | Each connection reads `DB_URL` first (a URL overrides host, port and database) | `config/database.php` |
| Filesystem | `local` disk at `storage/app/private` with `'serve' => true`, which registers signed `GET` and `PUT storage/{path}` routes (inert without signed URLs; not covered by `RouteInventoryTest`, which checks only `api/` and `sanctum/` routes). `storage/app/.gitignore` ignores everything except `private/` and `public/` | `config/filesystems.php`, `storage/app/.gitignore`, `RouteInventoryTest.php` |
| Test lifecycle | `setUp()` runs `refreshApplication()` (which calls `createApplication()`) before `setUpTraits()`; `DatabaseMigrations` migrates inside `setUpTraits()` and calls `beforeRefreshingDatabase()` first | `vendor/.../Testing/Concerns/InteractsWithTestCaseLifecycle.php` lines 104 and 109; `DatabaseMigrations.php` line 19 |
| Scheduling | Nothing scheduled; no scheduler runner exists | `routes/console.php` |
| Tests | PHPUnit 12, in-memory SQLite, `RefreshDatabase`; `InteractsWithAuthApi` imitates a browser (cookie jar, SPA `Origin`, CSRF); `RouteInventoryTest` pins the API route list and middleware order; 125 tests at Feature 001 closure | `backend/tests` |
| Browser harness | `frontend/scripts/verify-auth.mjs` and `verify-profile.mjs`: dependency-free Chrome DevTools Protocol harness with a temporary browser profile; in Feature 001 it ran against the development backend with fictional accounts | `frontend/scripts` |
| Frontend API client | `src/lib/api.ts`: `send()` supports only `GET`, `POST`, `PATCH` and JSON bodies (no multipart); `request()` refreshes CSRF once on 419. The API base comes from the build-time `NEXT_PUBLIC_API_URL` (line 10) | `src/lib/api.ts` |
| Frontend navigation surfaces | `next/link` in `DashboardShell` (logo line 52, sidebar and switcher), `AccountMenu` (Dashboard, My Profile), Coach onboarding (My Profile link line 458), Dashboard and Home cards. **Sign Out is a button** that calls `auth.logout()` and then `router.replace("/login")` (`SignOutButton.tsx` lines 29 to 37). `RequireAuth` redirects with `router.replace("/login")` | Frontend inventory |
| Frontend guard | Client-side `RequireAuth` inside `DashboardShell`; no `middleware.ts` or `proxy.ts` | Frontend inventory |
| Exploratory Coach UI | In-memory `CoachWorkspaceProvider` (no Web Storage, no backend). Onboarding wizard with prototype limits that differ from the spec. The Dashboard hard-codes `0` and `₱0.00` metrics and a completed checklist item. Equal-weight completeness. No modal, no lifecycle controls, no unsaved-changes handling | `src/components/coach/*` |
| Next.js navigation blocking | Next.js 16 documents `Link`'s `onNavigate` (since 15.3) with a shared blocking context as the way to block client-side **link** navigation. `onNavigate` does not run for modifier-key clicks, external URLs or downloads, and the documentation offers no API for blocking `router.push` or browser history navigation | `node_modules/next/dist/docs/01-app/03-api-reference/02-components/link.md`, lines 453 to 503 and 1093 onwards |

## R2. Table set: evaluation of the seven-table proposal (Approved, D-TECH.1)

**Decision**: Keep the seven tables. No eighth table is needed.

| Table | Verdict | Justification |
|---|---|---|
| `coach_profiles` | Required | One persistent profile per account (FR-002), the persisted participation status, the restriction overlay, the activation basis (FR-085), revision counters |
| `coach_onboarding_drafts` | Required | One private draft per account (FR-026), separate from the profile (a draft never grants capability, FR-033) |
| `coach_profile_languages` | Required | Normalized, catalog-validated values with a database-level uniqueness guard (FR-019) |
| `coach_profile_learning_areas` | Required | Same as languages (FR-017) |
| `coach_profile_skills` | Required | Case-insensitive uniqueness needs a normalized key with a unique index (FR-018) |
| `coach_photos` | Required | Upload reservation, staging, ownership, opaque retrieval identifiers, the photo state machine and recoverable deletion (FR-053 to FR-063, FR-109 case 7) cannot be expressed as a path column on drafts and profiles |
| `coach_status_events` | Required | The private, persistent lifecycle record (FR-085, FR-090), including restriction changes |

**Considered and rejected**:

- *A separate `coach_restrictions` table*: the current restriction is one nullable timestamp on the profile, and its
  history (applied, lifted, reason category) lives in `coach_status_events`. A second table would duplicate that
  history.
- *Verification tables*: FR-094 requires the statuses to be representable and always "not verified". A code-level
  enum with a derived, constant status meets this without any column that could ever be set to "verified" by mistake
  (see R12).
- *A portfolio links table*: at most three ordered strings that are never queried. A validated JSON column is enough.
- *A stored completeness or checklist*: both are derived from saved data on read (R13), so they cannot drift.

Database-enforced constraints and application-enforced invariants are listed separately in
[data-model.md](data-model.md) §9 (M-15).

## R3. Draft storage: validated JSON versus relational mirror (Approved, D-TECH.1)

**Decision**: Store draft content in one `data` JSON column, with a `schema_version`, validated on every save by a
draft-level rule set (types, catalogs, maximum lengths and counts, unknown keys) and strictly re-validated at
activation.

**Rationale**:

- A draft may be legitimately incomplete (FR-028). A JSON document holds partial data naturally.
- One row per draft avoids a nullable copy of every profile table and avoids rewriting child tables on every save.
- Drafts are never queried by content.
- The Laravel `array` cast behaves the same on SQLite and MySQL.

**Alternatives**:

- *Relational mirror (`draft_*` tables)*: rejected. It would roughly double the schema, with every column nullable
  and two-way migration maintenance, for no integrity benefit, because activation re-validates everything.
- *Browser storage*: prohibited (FR-031).

**Risk and mitigation**: there are no database constraints inside the JSON. Every write passes the draft rule set,
and activation applies the strict rule set before any relational row is written.

## R4. Concurrency model (FR-035, FR-109, BL-1; Approved, D-TECH.3)

**Decision**: combine five mechanisms.

1. **Account-level serialization.** Every state-changing Coach operation opens a transaction and first locks the
   account's `users` row with `AccountLock::forUpdate($userId)`, which runs `SELECT … FOR UPDATE` and **returns the
   freshly read `User` row**. This covers draft create, save, discard and activate; profile update; the photo upload
   reservation and finalization, attach, replace, remove and staged discard; lifecycle transitions; and restriction
   apply and lift (the fixture service). All Coach writes for one account therefore run one at a time.
2. **Fixed lock order**: `users`, then `coach_profiles` or `coach_onboarding_drafts`, then `coach_photos`. No
   operation acquires these explicitly in another order. The photo purge (R10) explicitly locks only a single
   `coach_photos` row. *Corrected 2026-12-18 (independent review of Increment 1)*: the earlier claim that the purge
   therefore "cannot take part in a cycle" was wrong. On MySQL, the purge's `DELETE` also takes implicit locks: the
   `RESTRICT` foreign-key checks place shared locks on the referencing `photo_id` index records of `coach_profiles`
   and `coach_onboarding_drafts`. An attach of the same photo that already holds the account and profile locks and
   waits for the photo row can therefore form a cycle with it. Error 1213 was observed in the purge-against-attach
   worker scenario. The exact lock cycle was diagnosed by the implementing session and was not captured independently
   from the InnoDB status.

   *Resolution (2026-12-18, accepted in the Increment 1 closure review)*: **the purge is account-first.** Inside its
   own transaction it reads the owner's ID from the committed photo row (unlocked), locks the owner's `users` row with
   `AccountLock::forUpdate()`, then locks the photo row, revalidates that the locked account still owns it, and only
   then checks state and references, deletes the file and deletes the row. Every operation that can reference a
   photo (attach, activation, draft save and discard) holds the same account lock, and attach only loads photos of
   the locked account, so a purge and an attach of the same photo now serialize on the account row instead of meeting
   on the photo row and the foreign-key indexes. That removes the observed cycle.
   **Caller requirement**: a purge must never be called while its caller holds a Coach lock or is inside a
   transaction; every caller runs it after commit (`DB::afterCommit()`) or from the prune command between its own
   transactions. Taking the account lock while already holding another Coach lock would break the fixed order.
   **Retained safeguard**: the purge still retries its own transaction at most three times when Laravel classifies
   the error as a concurrency error (deadlock or lock-wait timeout). Every attempt repeats every lock and check, and
   exhaustion leaves the `discarded` row as the recovery record (R10). User requests are not retried. This design
   removes the identified cycle; it does not prove that no other database deadlock can occur (for example from
   InnoDB gap or next-key locks under future queries). If any user request is chosen as a deadlock victim, it returns
   the generic 500 with nothing written.
3. **Current-state validation under the lock (M-2).** After locking, the operation re-evaluates every precondition
   from authoritative state read inside the transaction. **It never uses the `User` instance that the authentication
   middleware loaded**, because that instance was read before the lock and may be stale.

   | Input | Authoritative source inside the transaction |
   |---|---|
   | Account status | `status` of the `User` row returned by `AccountLock::forUpdate()` |
   | Account email and development designation | `email` of that same locked row, compared with the configuration read in the same request (R7) |
   | Current eligibility | `CoachEligibility::for($lockedUser, $profile)`: the environment, configuration and locked row, plus the profile's `activation_basis` |
   | Administrative restriction | `restricted_at` of the `coach_profiles` row re-read with `lockForUpdate()` after the account lock |
   | Participation status | `participation_status` of that same locked profile row |
   | Draft existence and tokens | The `coach_onboarding_drafts` row re-read with `lockForUpdate()` after the account lock |

   `CoachAccess` exposes `stateFor($lockedUser, $profile, $draft)`, which takes these freshly read rows explicitly.
   The request-time pre-check (`CoachAccess::stateFor($request->user(), …)` without locks) is only a fast failure path,
   never the decision. Any future operation that changes account status or restrictions (for example a future operator
   tool) must take the same account lock first, so Coach writes and restriction changes always serialize.
4. **Conflict tokens**:
   - *Draft generation identifier* (`public_id`, a ULID, sent as `draft_id`). It is new for every draft, so a request
     for a discarded draft can never match a newer draft, even one with the same `revision` (FR-109 cases 1 and 2).
   - *Draft `revision`* and *profile `revision`*: incremented on every committed content or photo change. A mismatch
     returns 409 with nothing written.
   - *Profile `status_revision`*: incremented on every lifecycle transition and restriction change. It is required for
     **Pause, Resume and Reactivate**; Deactivate is evaluated against the committed status (R5, M-1).
5. **Database guards as the last line**:
   - `UNIQUE(user_id)` on profiles and drafts;
   - `UNIQUE(photo_id)` on profiles and drafts;
   - `RESTRICT` foreign keys from `photo_id` to `coach_photos`, so a referenced photo row cannot be deleted;
   - `UNIQUE(coach_profile_id, name_key)` on skills, and per-profile uniqueness on languages and learning areas.

   A `UniqueConstraintViolationException` is mapped to 409, following `RegisterController`.

**Why account-level serialization**: several races cross tables, and per-row locks cannot express them. The clearest
is *draft creation racing activation*. InnoDB makes a duplicate-key insert wait for an uncommitted delete. A draft
insert could therefore succeed the moment activation commits its draft deletion, leaving a draft beside the new
profile. Locking the account row first makes "check that no profile exists, then insert" atomic. Contention is
negligible, because only one person acts on one account, and the lock is held only for short transactions (file
writes happen outside it, R10).

**How each required case is handled**:

| FR-109 case | Mechanism |
|---|---|
| 1. An old tab cannot recreate a discarded draft | Only `POST /onboarding-draft` creates drafts; a save never does. A save for a discarded draft finds **no draft** (404) or **a different draft** whose `draft_id` does not match (409) |
| 2. A stale request cannot overwrite a replacement draft | The replacement has a new `draft_id`, so the old ID never matches: 409 |
| 3. No draft for an activated account | Create and save lock the account row and refuse when a profile exists: 409 |
| 4. No duplicate profiles | Account lock, a re-check under the lock, and `UNIQUE(coach_profiles.user_id)` |
| 5. Activation and discard cannot both consume one draft | Both lock the account row and then check, in order, profile, draft and tokens (contracts §2.4, §3). If activation commits first, the discard finds the new profile (409). If the discard commits first, activation finds no draft (404) |
| 6. Consistent concurrent transitions | Account lock; Pause, Resume and Reactivate require `status_revision`; Deactivate is evaluated against the committed status (US7 scenario 9); the event is written in the same transaction as the change (R5) |
| 7. No deletion of a referenced image | A photo is attached only from `staged` under lock; `discarded` is terminal; the purge re-checks references under the photo row lock and is also blocked by the `RESTRICT` foreign keys; the file is deleted only for a terminally discarded, unreferenced row (R10) |
| 8. A restriction cannot be bypassed | The restriction service takes the same account lock first. A voluntary action committed after it re-reads `restricted_at` from the locked profile row and is refused (403). A pending Pause, Resume or Reactivate also fails its `status_revision` check |

**Concurrency evidence**: `lockForUpdate()` is a no-op on SQLite, and one PHP process cannot run two blocking
operations at once. SQLite tests prove the *logic* (tokens, re-checks, constraint mapping) sequentially. Concurrency is
proven only by the independent-process MySQL harness (R16, B-2). SQLite results and sequential requests are never
reported as concurrency evidence.

**Alternatives**:

- *Revision counters only*: rejected. They are insufficient for discarded and replacement drafts (the spec's explicit
  warning) and for cross-table races.
- *Optimistic `UPDATE … WHERE revision = ?` without locks*: suitable for a single row, but it cannot make
  check-then-insert across tables atomic.
- *`ETag` and `If-Match` headers*: rejected. They need CORS header changes, and the body token is simpler for the
  SPA and future mobile clients.
- *Advisory locks (`GET_LOCK`)*: rejected. They are MySQL-specific, not transactional, and cannot be tested on SQLite.

## R5. Lifecycle stale-request policy (corrected per M-1; Approved, D-TECH.3)

**Spec constraints**:

- US7 scenario 9: Pause and Deactivate submitted concurrently on an Active Coach are each "evaluated against the
  participation status committed at that moment". The permitted outcomes are *Deactivated* or *Paused followed by
  Deactivated*.
- US7 scenario 10: of two concurrent Resumes, exactly one commits.
- FR-109: stale or conflicting requests are detected and rejected without silently overwriting newer information.

**Decision**:

| Action | Body | Stale protection | Why |
|---|---|---|---|
| Pause *(R)* | `{ "status_revision": n }` | Required | A token on Pause does not change scenario 9's outcomes: if Deactivate commits first, Pause is invalid from Deactivated anyway; if Pause commits first, Deactivate still commits. The token rejects a stale Pause after a newer Pause and Resume |
| Resume *(E)* | `{ "status_revision": n }` | Required | Rejects the second of two Resumes (scenario 10) and a stale Resume after a newer Resume and Pause |
| Reactivate *(E)* | `{ "status_revision": n }` | Required | Rejects a stale Reactivate after a newer Reactivate and Deactivate, or after a restriction change |
| Deactivate *(R)* | `{}` | Evaluated against the committed participation status under the lock | Scenario 9's outcome *Paused followed by Deactivated* requires a Deactivate prepared while Active to commit after a concurrent Pause. A token on Deactivate would reject it and leave the Coach Paused, which is not a permitted outcome |

All four actions take the account lock first and then check, in order: restriction (403); for Pause, Resume and
Reactivate the `status_revision` (409); eligibility for Resume and Reactivate (403); the transition being permitted
from the committed participation status (409). A repeated action (Pause while Paused, Deactivate while Deactivated) is
not permitted from the committed status and returns 409 (TD-18).

**Worked scenarios** (each is a planned test):

| Scenario | Result |
|---|---|
| Browser A loads Active (`status_revision` 3). Browser B pauses (4) and resumes (5). A submits Pause with 3 | **409 stale**. The Coach stays Active; no event is written |
| Pause and Deactivate concurrently from Active (both prepared at 3) | Deactivate first: Deactivated; Pause then fails (stale and invalid). Pause first: Paused, then Deactivate commits from Paused: Deactivated. Two events exactly match the commits |
| Browser A loads Active. B pauses and resumes. A submits Deactivate | **Accepted**: the committed status (Active) permits it. The Coach is Deactivated and one event is written |
| Two Resumes with the same `status_revision` | One commits (one `resumed` event); the other gets 409 |
| Any action while restricted | 403; nothing written |
| Any action for an account that is not active | 403 from `account.active`; nothing written |

**Accepted residual (explicit, not an omission)**: a stale Deactivate succeeds whenever the committed status permits it,
because the spec's scenario 9 requires Deactivate to be evaluated against the committed status. The outcome reduces
capability, is owner-initiated, requires explicit confirmation in the UI, and is recorded. Reactivation (while
eligible) restores the same profile.

## R6. Authorization and effective capabilities (Approved, D-TECH.2)

**Decision**: one backend component, `CoachAccess`, computes the effective Coach state and capability set for an
account from four inputs, in the spec's order of precedence:

1. account status;
2. administrative restriction;
3. current eligibility;
4. participation status.

The non-Coach states (no profile, draft) come from the presence of a draft.

- **Reads** (status, draft, profile, photo, dashboard) ask `CoachAccess` before building a response.
- **Writes** ask twice: once before the lock (a fast 403) and authoritatively inside the transaction, using the freshly
  locked rows (R4, M-2).
- The capability matrix is one table in code (`CoachCapability` enum × `CoachState` enum), mirrored from FR-079 and
  pinned by TR-027 tests.

**Alternatives**:

- *Laravel Policies or Gates*: considered. They evaluate outside the write transaction and would duplicate the
  state-machine checks the actions must repeat under lock. A Policy can still delegate to `CoachAccess` later if a
  second actor type (an operator) needs it. That is future work.
- *Route middleware per capability*: rejected as the sole control, because it also runs before the lock. Existing
  middleware (`auth:sanctum`, `account.active`) still enforces the account-status precedence first.

**Effective state values**: `none`, `draft`, `active`, `paused`, `deactivated`, `suspended`, `ineligible`. Here
`ineligible` means Active or Paused without current eligibility. A not-active account never reaches the controller,
because `account.active` ends the session first; inside transactions the locked row is re-checked anyway (M-2).

## R7. Coach eligibility and the development activation exception (Approved, D-TECH.2)

**Decision**: one `CoachEligibility` component, used by activation, resume, reactivation, every capability check and
`GET /coach`.

- **Production path**: an explicit rule that returns *not eligible* for every account, with the documented reason
  that the mandatory prerequisites (email verification, age eligibility, legal prerequisites, production eligibility
  enforcement; UD-1 to UD-4) are not implemented and approved. Only a reviewed code change can enable it; no
  configuration value can. It does not depend on `email_verified_at` being null. A manually verified email is still
  refused (FR-008, FR-104).
- **Development path**: eligible only if **all** of these hold:
  - (a) `app()->environment('local')` exactly. `production`, `staging` and `testing` never qualify, mirroring
    Feature 001 registration.
  - (b) `config('brightpath.dev_coach_activation') === true`. The default is `false` from
    `BRIGHTPATH_DEV_COACH_ACTIVATION`, and `phpunit.xml` forces it to `false`.
  - (c) The account is authenticated and active (inside transactions: the locked row, M-2).
  - (d) The account's email (inside transactions: from the locked row) is in the `brightpath.dev_coach_accounts`
    allowlist (from `BRIGHTPATH_DEV_COACH_ACCOUNTS`, comma-separated, normalized to lowercase, empty by default)
    **and** uses a reserved fictional domain: `example.com`, `example.net`, `example.org`, or a domain ending in
    `.test`, `.example` or `.invalid`. The domain list is a code constant, not configuration, so configuration alone
    cannot designate a real address.
- **Per-profile rule** (FR-104, M-1 of the spec): a profile's current eligibility is evaluated by the path that
  matches its `activation_basis`.
  - A `development` profile is eligible only while conditions (a) to (d) hold. It can never pass the production path,
    even after its email is verified.
  - A `production` profile, which is impossible in Feature 002, would use the production path.
  - Feature 002 contains no conversion path between the two.
- **After activation**:
  - If the flag is turned off, the account leaves the allowlist, or the environment stops being `local`, then the
    persisted status is unchanged (FR-102) and the eligibility-dependent capabilities are denied on the next request.
  - Restoring the condition restores capabilities without any transition (FR-103).
- **Never**: the exception never writes `email_verified_at` or any verification status. It grants no discovery or
  transactional capability; none exists in Feature 002.

**Testing approach**:

- `phpunit.xml` adds `BRIGHTPATH_DEV_COACH_ACTIVATION=false` and `BRIGHTPATH_DEV_COACH_ACCOUNTS=""`.
- Tests that need the permitted path set `$this->app['env'] = 'local'` and the config values in memory, the same way
  as `enableRegistration()`. No environment file is read or changed.
- Denial tests cover `production`, `staging` and `testing` with the flag on, a non-allowlisted account, an allowlisted
  real-looking domain, the flag off, and a verified email without the development path (TR-008, TR-011, TR-031).
- A test changes the account's email in the database after authentication and confirms that the in-transaction
  decision uses the locked row, not the middleware's copy (M-2).

**Alternatives**:

- *Allowlist only*: rejected. A real address could be added by mistake.
- *Reserved domain only*: rejected. Every fictional account would then qualify, and the designation would not be
  explicit (FR-009 d).
- *Database flag on users*: rejected. It would be data a user-facing path might reach, and FR-009 d requires
  development configuration.

## R8. Activation basis durability (spec M-1, DA-2; Approved, D-TECH.1)

**Decision**: the `coach_profiles.activation_basis` column (`development` or `production`) is written once at
insert. Its immutability is **application-enforced** (M-14, M-15); the database does not prevent a direct `UPDATE`.

- It is not in the model's fillable list, and no request field maps to it.
- A model `updating` hook throws if it is dirty, which covers every Eloquent model save.
- **Coach code never updates `coach_profiles` through the query builder** (`CoachProfile::query()->update()`,
  `DB::table()->update()`), because those bypass model events. A test scans the `app/Coach` and controller code for
  query-builder updates on Coach tables and fails if one appears, and a behaviour test confirms that a profile update,
  lifecycle action, onboarding request and restriction change all leave the basis unchanged.
- The `activated` event in `coach_status_events` also records it, but the profile column, not the audit record, is
  authoritative. The basis therefore survives any future audit retention policy (UD-7).
- It is never returned to the client (TD-14). The UI never claims production status, because no such status exists in
  Feature 002.
- Direct database modification by an administrator with database access is outside the application's control and is
  not claimed to be prevented.

## R9. Professional photo validation and sanitization (corrected per B-3; Approved, D-TECH.4)

**Decision**: reject before accepting. Every upload passes format-specific structural validation and embedded-content
checks **before** decoding. Accepted images are then always decoded, re-encoded and re-validated. Only the installed
GD, `exif`, `fileinfo`, `zlib` and `hash` extensions are used; no new dependency is added. Re-encoding is a
defence-in-depth step, **never a substitute for rejection** (TR-029).

**Validation pipeline, in order** (each step rejects with a specific message, contracts §9; nothing is written before
step 9):

1. **Request shape**: exactly one file field, `photo`; the upload is valid (`UploadedFile::isValid()`).
2. **Size**: 1 to 2,097,152 bytes inclusive, by exact byte count (FR-054).
3. **Actual format**: the magic bytes must be one of JPEG (`FF D8 FF`), PNG (`89 50 4E 47 0D 0A 1A 0A`) or WebP
   (`RIFF` + 4-byte size + `WEBP`), and `finfo` must report the same type. The file name and client MIME type are
   ignored. SVG, GIF, AVIF, HEIC, BMP, TIFF and everything else are rejected.
4. **Structural validation** (`CoachImageStructureValidator`, pure PHP, linear in the input size). Every length field
   is checked against the remaining bytes before it is read, and at most 1,024 segments or chunks are accepted.
   - **JPEG**:
     - starts with SOI;
     - marker segments are parsed in order;
     - allowed markers before the scan: `APP0` to `APP15`, `COM`, `DQT`, `DHT`, `DRI`, and exactly one frame header of
       type `SOF0`, `SOF1` or `SOF2` (baseline, extended sequential, progressive);
     - lossless, hierarchical and arithmetic-coded frames (`SOF3`, `SOF5` to `SOF7`, `SOF9` to `SOF15`), `DNL`, `DHP`,
       `EXP` and unknown markers are rejected;
     - entropy-coded data may contain only stuffed bytes (`FF 00`) and `RST0` to `RST7`; progressive files may repeat
       `DHT`, `DQT` and `SOS` between scans;
     - the file must end with exactly one `EOI` and **no byte may follow it**;
     - an `APP2` segment declaring a Multi-Picture Format index (`MPF\0`) is rejected, because the approved photo is a
       single static image. Appended secondary images, gain maps or video (as in some "motion" or HDR phone photos) are
       therefore rejected with a message asking for a standard still image.
   - **PNG**:
     - correct signature; `IHDR` first, 13 bytes, with a valid bit-depth and colour-type combination, compression 0,
       filter 0 and interlace 0 or 1;
     - every chunk's CRC is verified (`hash('crc32b')`);
     - chunk allowlist: `IHDR`, `PLTE`, `IDAT` (contiguous), `tRNS`, `cHRM`, `gAMA`, `iCCP`, `sBIT`, `sRGB`, `bKGD`,
       `pHYs`, `tIME`, `tEXt`, `zTXt`, `iTXt`, `eXIf`, `IEND`;
     - **animation chunks (`acTL`, `fcTL`, `fdAT`) and every other chunk are rejected**;
     - `IEND` is last with length 0, and **no byte may follow it**;
     - compressed text (`zTXt`, compressed `iTXt`, `iCCP`) is inflated with a 64 KiB output bound; exceeding it rejects
       the file (decompression bomb).
   - **WebP**:
     - the `RIFF` size must equal the file size minus 8, so **no byte may follow the RIFF container**;
     - the first chunk is `VP8 `, `VP8L` or `VP8X`;
     - with `VP8X`: the animation flag must be clear; the allowed chunks are `ICCP`, `ALPH`, exactly one `VP8 ` or
       `VP8L`, `EXIF` and `XMP `; **`ANIM`, `ANMF` and every other chunk are rejected**;
     - chunk sizes are bounds-checked and odd sizes are padded;
     - the bitstream header's dimensions must match the `VP8X` canvas.
5. **Embedded-content checks** on every metadata payload: JPEG `APPn` and `COM` segments, PNG text and `eXIf` chunks
   (after bounded inflation), WebP `EXIF` and `XMP ` chunks. A payload is rejected if it contains:
   - markup that has no place in image metadata: `<script`, `<html`, `<body`, `<iframe`, `<object`, `<embed`, `<svg`,
     `<!doctype html` (case-insensitive). XMP is XML and stays allowed, but its content is scanned too;
   - server-side code openers: `<?php`, `<?=`, `<%`;
   - embedded container or executable signatures: `PK\x03\x04` (ZIP, JAR, Office), `%PDF-`, `\x7FELF`, and `MZ` at
     the start of a payload.

   In addition, the **whole file** is rejected if it contains `<?php`, `<?=` or `<script` anywhere. These sequences
   have no legitimate place in a JPEG, PNG or WebP byte stream; the chance of them occurring by accident in compressed
   data is negligible and is accepted as a documented false-positive risk. These signature checks are a supplementary
   layer. **The primary controls are the strict structure, chunk allowlists and format boundaries in step 4.**
6. **Dimensions before decoding**: the width and height from the parsed header must be 128 to 4,096 inclusive. A
   second, independent parser (`getimagesize()`) must report the same type and dimensions. This bounds decoding memory:
   the largest accepted image is 16.8 megapixels, about 64 MiB as a GD true-colour bitmap and about 128 MiB during a
   rotation.
7. **Decode** with `imagecreatefromjpeg/png/webp`. Any failure, including a truncated or corrupt stream, rejects the
   file with "We couldn't read this image." Warnings are converted to failures, never echoed.
8. **Sanitize**:
   - Orientation: for JPEG, read the EXIF `Orientation` tag with `exif_read_data` from the validated input, and apply
     the rotation or flip with `imagerotate` or `imageflip` before re-encoding. PNG and WebP orientation metadata is
     rare and not applied (documented limitation).
   - Re-encode in the input's format: JPEG at quality 85; PNG at compression level 9; WebP at quality 85. For PNG and
     WebP, alpha is kept (`imagealphablending(false)`, `imagesavealpha(true)`). Re-encoding drops all EXIF, GPS, XMP,
     ICC and text metadata (FR-055). Removing the ICC profile can shift colours slightly for wide-gamut images
     (documented). 16-bit PNGs are stored as 8-bit.
   - No resizing in Feature 002.
9. **Re-validate the output**: the re-encoded bytes must pass steps 3 to 6 again, and their size must be at most
   2,097,152 bytes.
   - **Output size rule (M-14)**: if re-encoding produces more than 2,097,152 bytes, the upload is **rejected** with
     "We couldn't prepare this image within the 2 MB limit. Choose a smaller image." This keeps every stored file
     within the FR-054 limit and bounds storage. Rejection is rare in practice: JPEG and WebP at quality 85 are
     usually smaller than typical inputs, and PNG uses maximum compression.
   - The stored dimensions and byte size are those of the re-encoded file.

**Validation boundaries and residual limitations**:

- The structural rules accept the legitimate structures of still JPEG, PNG and WebP images, including EXIF, ICC and
  XMP metadata (which is then removed), progressive JPEG, interlaced PNG, palette and alpha images.
- They deliberately reject multi-picture JPEG (MPF), anything appended after the format's end, animation, unknown
  chunks or markers, and the rarer JPEG coding modes. Some genuine phone images are therefore rejected and must be
  exported as a standard still image. This is consistent with the approved static-image requirement; no exception is
  introduced.
- No validator can detect every theoretically possible polyglot. For example, data that another parser could
  interpret may be hidden inside the compressed image data itself. Such content cannot be executed as served (an image
  content type, `nosniff`, `Content-Security-Policy: sandbox`), and re-encoding destroys it. Detection beyond the
  structural rules is best-effort and is not claimed to be universal.
- The existing PHP capabilities are sufficient for these checks. If review finds the custom parser too risky,
  `intervention/image` remains a fallback, but it would not replace the structural rules (GD stays the decoder) and
  would need dependency approval.

**Representative malicious and invalid fixtures** (generated in tests, TD-24): a JPEG with appended HTML, a JPEG with
`<script>` in a `COM` segment, a JPEG with `<?php` in EXIF, a JPEG with an MPF index and an appended second image, a
JPEG with an appended ZIP archive, a JPEG with no `EOI` (truncated), a lossless (`SOF3`) JPEG, a PNG with data after
`IEND`, a PNG with a ZIP after `IEND`, a PNG with `<?php` in `tEXt`, a PNG with a corrupt CRC, a PNG with an unknown
chunk, an APNG, a PNG with a `zTXt` decompression bomb, a WebP whose RIFF size is smaller than the file, an animated
WebP (`VP8X` flag and `ANIM`), a WebP with an unknown chunk, an SVG renamed to `.png`, an HTML file renamed to `.jpg`,
and a GIF renamed to `.webp`.

**Storage and retrieval**:

- A dedicated private disk, `coach_photos`, whose root is **fixed per environment kind**, not free-form configuration
  (C-1, R10). It has **no** `serve` option and no URL.
- File names are application-generated, `{ULID}.{jpg|png|webp}`, and never derived from client input (FR-056).
- Records hold references, never image binaries.
- **Retrieval**: `GET /api/v1/coach/photos/{id}` (an opaque ULID), owner-only, with a lookup scoped to the session
  user's own photos (M-5, R19). Response headers:
  - `Content-Type` set from the stored, server-determined MIME type;
  - `X-Content-Type-Options: nosniff`;
  - `Content-Disposition: inline; filename="photo.{ext}"`;
  - `Content-Security-Policy: default-src 'none'; sandbox`, so the image is inert even if opened directly;
  - `Cross-Origin-Resource-Policy: same-site`;
  - `Cache-Control: no-store, private` and `Pragma: no-cache` from the existing middleware.
- The frontend fetches the image with credentials and displays it through an object URL, which it revokes when the
  image changes or the account changes (FR-063).

**Existing `serve => true` on the `local` disk (TD-9, D-TECH.5)**: Coach photos do not use the `local` disk. The plan
sets `local.serve` to `false` and adds a route inventory assertion that no `storage/*` route exists in the full route
list. The `coach_photos` disk is defined without `serve` and without a `url`, so it registers no serving route.

**Alternatives**:

- *`intervention/image`*: see the residual limitations above.
- *`imagick`*: rejected. It is not installed, and ImageMagick has a broad attack surface (policy configuration,
  delegates). It would need platform changes.
- *Re-encoding as rejection* (the original proposal for polyglots): rejected by the developer (B-3). TR-029 keeps
  rejection.
- *Normalizing every output to WebP*: rejected for now. It would change the user's format, and it is not required.

**Platform note for deployment (deferred decision, TD-23)**: production PHP needs `upload_max_filesize` ≥ 3M,
`post_max_size` ≥ 4M, `memory_limit` ≥ 256M, GD with JPEG, PNG and WebP, `zlib`, `exif` and `fileinfo`. The local
Windows (Laragon) build is not proof of a Linux build's codec support. A production photo root location must be
approved with the hosting decision (UD-8); until then the directory validator refuses any production location (R10).

## R10. Photo lifecycle, recoverable deletion and directory safety (corrected per C-1, B-1, M-3, M-4; Approved, D-TECH.4)

### States

| State | Meaning | Referenced? |
|---|---|---|
| `pending` | An upload reservation: the row exists before the file is written. The upload is in progress, or it was interrupted | No |
| `staged` | A validated, stored upload that is not yet saved to a draft or profile. **At most one per account** | No |
| `attached` | Referenced by exactly one draft **or** one profile. A draft's photo is `attached` to the draft; it is not a staged asset | Yes |
| `discarded` | Terminal. No longer referenced; the row is the **recoverable pending-deletion marker** | No |

Transitions: `pending → staged`, `pending → discarded`, `staged → attached`, `staged → discarded`,
`attached → discarded`. Nothing leaves `discarded` except deletion of the row, so a discarded photo can never be
attached again. The photo row lock and the state check are both required for every transition.

### Upload protocol (B-1, M-3): reserve, write, finalize

Validation and sanitization (R9) run first, in memory and in PHP's own upload temporary file, outside the photo
directory. Only a fully validated, re-encoded image reaches these steps.

1. **Reserve** (transaction, short):
   - lock the account row (M-2) and re-check the capability (`ManageDraftPhoto` or `ManageProfilePhoto`) from the
     locked rows; a failure gives 403 and nothing is written;
   - mark any earlier `pending` row of the account `discarded`, so an older in-progress upload can no longer finalize
     (the newest upload wins);
   - insert a `pending` row with a new `public_id` and generated `path`; commit.

   The row is committed **before** the file exists. Every file the application writes therefore has a committed row
   first.
2. **Write** (no database locks held): validate the directory (below), then create the file with an exclusive create
   (`fopen(…, 'x')`), so an existing file is never overwritten.
3. **Finalize** (transaction):
   - lock the account row, then the `pending` row;
   - re-check the capability from the locked rows (US5 scenario 10);
   - require the row to be still `pending` (it may have been superseded or retired);
   - set it to `staged`; set the account's previous `staged` photo, if any, to `discarded` (**one staged photo per
     account**); commit. Return 201.
4. **Failure handling**:
   - Validation failure (steps 1 to 9 of R9): nothing is reserved or written.
   - Reserve fails: nothing is written.
   - Write fails: a short transaction sets the row to `discarded`; the purge handles any partial file. The previous
     staged and attached photos are unchanged.
   - Finalize finds a failed capability: it sets the row to `discarded` (in the same transaction) and returns 403. The
     previous staged and attached photos are unchanged.
   - Finalize finds the row no longer `pending` (superseded): 409 "This photo can't be used. Upload it again." The row
     is already `discarded`, and the purge removes the file.
   - Finalize fails with a database error: the transaction rolls back and the row stays `pending`. A best-effort
     transaction then marks it `discarded`; if that also fails, the `pending` row remains as the recovery record
     (below).

   In every failure path, the previously valid `staged` and `attached` photos stay exactly as they were, because they
   change only in a successful finalize or save.

   *Implementation status (Increment 1 closure review, 2026-12-18)*:
   - A failed write after the exclusive create removes only the file that request created, and the row is set to
     `discarded` (best effort).
   - Superseded reservations, and reservations left `pending` or `discarded` by a failed write or a database error,
     are purged by the next prune run. Photos discarded by a successful finalize or save, and a reservation discarded
     by a failed capability check at finalize, are purged after commit.
   - **Capability failure at finalize (defect found 2026-12-18, resolved)**: finalize records the refusal under the
     locks, sets the reservation `discarded` in the same transaction, schedules its after-commit purge and throws the
     403 only after the transaction commits. The account's other `staged` and `attached` photos are not changed.
     Covered for account suspension and Coach restriction by `CoachPhotoStoreTest` (discard and purge, and a failed
     purge that keeps a `discarded` recovery record which cannot be attached and is converged by the prune), and by
     `CoachPhotoPurgeRetryTest` (account-first purge after commit). Not covered by a MySQL worker scenario; the MySQL
     suspension scenario refuses the upload at reservation.

### Distinguishing in-progress, completed and abandoned uploads

- **Completed**: `staged` or `attached`.
- **In progress**: `pending`, owned by a request that is still between reserve and finalize.
- **Abandoned**: `pending`, owned by a request that crashed or timed out.

File age is **never** used as proof. Safety comes from the state machine:

- A file never exists without a committed row, so a file with **no row in any state** cannot belong to an in-progress
  upload. It is either a leftover from a retired upload whose late write finished after retirement, or a file the
  application did not create.
- An abandoned `pending` row is retired either by the account's next upload (reserve step) or by the prune command.
  The prune retires a `pending` row only if it is older than a liveness window (1 hour, far beyond any request's
  duration) **and** it can lock the account row and then the `pending` row and still find it `pending`. If the window
  ever misjudges a live upload, that upload's finalize finds the row `discarded` and fails safely with 409, and its
  file is purged. The window affects only *when* recovery happens, never *whether* a referenced or staged image is
  safe.

### Supersession and retirement of unused staged photos (B-1)

- **A new upload** supersedes the account's previous `staged` photo at finalize, and any earlier `pending` reservation
  at reserve.
- **A successful draft save, profile save, activation or draft discard** marks every `staged` photo of the account
  `discarded`, except the one the same save attaches. A save whose attach fails (409) changes nothing.
- **Cancel** in the editor or onboarding calls `POST /photos/{id}/discard` for its own staged photo. A 404 or 409 (the
  photo was already superseded or retired) is ignored.
- **Concurrent tabs**: an older tab's save that sends a superseded or retired `photo_id` gets 409 ("This photo can't be
  used. Upload it again."), and its stale `revision` would fail anyway. No older request can attach a superseded
  photo or overwrite newer saved information.
- **Abandoned staged photos** therefore cannot block uploads: there is no cap error at all; the next upload replaces
  them. At most one `staged` and one `pending` row per account can remain if the user never returns. That bounded
  residual is not a retention policy (UD-7).

### Attachment, replacement and removal

| Event | Database (inside the account-locked transaction) | Filesystem |
|---|---|---|
| Attach or replace (draft or profile save with a `photo_id`) | Lock the photo row; require same owner and `staged`; set `attached`; set the previously attached photo, if any, to `discarded`; retire other `staged` photos; bump the revision | None |
| Remove (`photo_id: null`) | Set the reference to null; set the old photo to `discarded`; retire `staged` photos | None |
| Discard a draft | Delete the draft; set its photo and any `staged` photo to `discarded` | None |
| Activation | Move the draft's attached photo to the profile (same row, still `attached`); retire `staged` photos | None |
| Discard a staged photo | Require the user's own `staged` photo; set `discarded` | None |
| After commit | Schedule the purge (below) for each photo discarded by the transaction | Deletion |

### Recoverable deletion (M-4): the purge

`CoachPhotoStore::purge($photo)` runs after commit (through `DB::afterCommit`) and in the prune command. For one photo:

1. Begin a transaction. Read the owner's ID from the committed photo row (unlocked; a missing row means the purge is
   already done), lock the owner's `users` row (`AccountLock::forUpdate()`), then lock the photo row (`FOR UPDATE`)
   and require that it still belongs to the locked account. This is the account-first order of R4 (resolution
   2026-12-18). The `DELETE` also takes implicit foreign-key and index locks on MySQL, but only while the account
   lock already serializes it with every operation that can reference the photo.
2. Require state `discarded`. Otherwise stop (it is not deletable).
3. Require that no draft and no profile references it (a query). The `RESTRICT` foreign keys back this up.
4. Validate the photo directory and the file path (below).
5. Delete the file. If it is already absent, that is a **confirmed safe absence**.
6. Only after a confirmed deletion or confirmed absence, delete the row and commit.

- **If file deletion fails**: roll back. The `discarded` row stays as the retry record, and the failure is logged with
  the photo's public ID only.
- **If the commit fails after the file was deleted**: the row stays `discarded`; the next purge finds the file absent
  and deletes the row.
- **Concurrent purges** of the same photo serialize on the account lock; the second finds the row gone and does
  nothing.
- **Callers**: the purge is never called while the caller holds a Coach lock or is inside a transaction. The
  after-commit callbacks (finalize supersession, finalize capability failure, `CoachPhotoReferences` retirement) and
  the prune command (between its own transactions) satisfy this. A new caller must too (R4).
- **Deadlock or lock-wait timeout** (R4): retained as a safeguard after the account-first resolution. The purge
  transaction is retried at most three times, and only for errors that Laravel classifies as concurrency errors.
  Each attempt repeats steps 1 to 6 from the start, so every lock is taken again and state and references are
  re-checked. If an earlier attempt deleted the file before rolling back, the next attempt finds a confirmed safe
  absence. If every attempt fails, the `discarded` row stays as the recovery record. The retry applies only when the
  purge is not nested in another transaction (Laravel does not retry nested transactions), which holds for every
  caller above. Covered by `CoachPhotoPurgeRetryTest` on SQLite with injected errors.
- **Interrupted purges** (a crash at any point) leave either a `discarded` row with or without its file, which the
  next purge completes.
- Database transactions do **not** make file operations atomic. Recovery relies on the `discarded` row being the
  durable deletion intent and on deletions being idempotent.

### Orphan files

A file in the photo directory whose generated name matches the pattern but which has **no row in any state** is an
orphan. It can only come from a retired upload whose late write completed after retirement. The prune command deletes
it after the directory, path and link checks below. Files with any row (`pending`, `staged`, `attached` or
`discarded`) are never treated as orphans.

### Photo directory safety (C-1)

Every destructive photo operation (the purge, the orphan sweep, the prune command and the browser-test reset) and the
upload write go through `CoachPhotoDirectory::assertSafe()`. It fails closed: if any check fails, the operation
deletes nothing, writes nothing and logs a configuration error.

1. **Fixed, permitted locations.** The root is not free-form configuration. It is derived from the environment kind:

   | Kind | Condition | Root |
   |---|---|---|
   | `testing-sqlite` | `APP_ENV=testing`, default connection `sqlite`, driver `sqlite`, database `:memory:` (the SQLite suite, `phpunit.xml`) | `storage/framework/testing/disks/coach_photos` |
   | `testing-mysql` | `APP_ENV=testing`, default connection `mysql`, driver `mysql`, database `brightpath_test` (the MySQL suite, `phpunit.mysql.xml`) | `storage/framework/testing/disks/coach_photos_mysql` |
   | any other testing identity | `APP_ENV=testing` with any other connection, driver or database | **None**: refused |
   | `browser-test` | `APP_ENV=local`, `BRIGHTPATH_BROWSER_TEST=true` and database `brightpath_browser_test` | `storage/app/browser-test/coach-photos` |
   | `development` | `APP_ENV=local`, not browser-test | `storage/app/coach-photos` |
   | `production` and anything else | — | **None**: refused until a location is approved with UD-8 |

   Both `storage/app/coach-photos` and `storage/app/browser-test/` are git-ignored by `storage/app/.gitignore`. Neither
   is the `local` disk root (`storage/app/private`).
2. **Canonical path validation.** `realpath()` of the root must equal the canonical form of
   `realpath(storage_path())` plus the expected relative path (case-insensitive on Windows). A symbolic link, junction
   or other reparse point anywhere between `storage/` and the root changes the canonical path and is refused. The root
   itself must be a directory and not a link (`is_link()` false).
3. **Dangerous locations are refused explicitly**, even if a code change ever made the root configurable. The root
   must not equal, or be an ancestor of, any of these:
   - a filesystem root (`/`, `C:\`);
   - the user's home directory;
   - the repository root (`base_path('..')`) or `base_path()`;
   - `storage_path()`, `storage_path('app')`, `storage_path('app/private')` (the `local` disk root) or
     `storage_path('app/public')`;
   - any directory that contains another environment kind's root.
4. **Marker file.** The root must contain `.brightpath-coach-photos.json`, created by the application only when it
   creates the root itself (an empty or new directory). It records `{"purpose": "coach-photos", "kind": "<kind>",
   "database": "<database name>"}`. The marker's `kind` and `database` must equal the current environment kind and
   database. A directory that exists without a valid marker and is not empty is refused. **The marker is necessary but
   never sufficient**: checks 1 to 3 always apply as well.
   *Corrected 2026-12-18 (developer-authorized correction cycle, B1)*: the two automated suites have separate fixed
   roots and markers (`testing-sqlite` with `:memory:`, `testing-mysql` with `brightpath_test`). Identities match
   exactly and case-sensitively. A mismatched marker is never refreshed, adopted or rewritten, and an operator must
   resolve it by hand. An interim design that let the suites share one root and rewrite its marker was withdrawn.
   The one marker it had rewritten, in the SQLite root, was removed by hand; the application then recreated it in the
   empty root.
5. **File-level checks before any deletion**:
   - the name matches `^[0-9A-HJKMNP-TV-Z]{26}\.(jpg|png|webp)$` exactly (the marker never matches);
   - the entry is directly in the root: no subdirectory traversal, no `..`, and `realpath(dirname($file))` equals the
     root;
   - the entry is a regular file and not a link (`is_link()` false, `is_file()` true);
   - the required database condition holds: a locked `discarded`, unreferenced row (purge), or no row in any state
     (orphan sweep).

   *Implementation (B4, 2026-12-18)*: the file-level checks run once, in `CoachPhotoDirectory::deleteFile()`,
   immediately before `unlink()`. The purge and the orphan sweep both use it. The sweep re-checks the database
   condition for each file right before deleting it.
6. **No recursion.** Listing uses one non-recursive `scandir()` of the root. Subdirectories, links and non-matching
   names are skipped and never deleted. Directories are never deleted.
7. **Substitution between checks.** The root is re-validated at the start of every purge, sweep and reset batch, and
   each file's parent is re-checked right before deletion. A local attacker who can already rewrite `storage/` between
   those checks is outside the threat model; this residual is documented, not claimed to be eliminated.

**Negative tests (C-1)**, each with decoy files that must survive:

- files with non-matching names, a matching name inside a subdirectory, and a subdirectory itself;
- a symbolic link and, on Windows where the test environment can create one, a junction pointing outside the root.
  Where creation is not permitted, that case is reported as **untested**, never as passed;
- a missing, malformed, wrong-kind and wrong-database marker;
- roots replaced by `storage/app/private`, `storage/app`, `base_path()` and a temporary directory outside `storage/`;
- the browser-test reset attempted with the development root or the development database;
- a referenced (`attached`) photo, a `staged` photo and a `pending` upload with and without its file.

### Prune command

`php artisan coach:photos:prune` (manual; no scheduler exists, and a scheduler is a deferred hosting decision):

- purges every `discarded` row (above);
- retires `pending` rows older than the liveness window, under the account and row locks, and purges them;
- deletes orphan files (no row in any state);
- never touches `staged` or `attached` photos;
- `--dry-run` lists counts only.

This is **technical cleanup, not business retention**. No retention period is invented: drafts, saved photos and an
unused staged photo remain until the user acts, pending UD-7.

## R11. Text normalization, character counting and catalogs (Approved, D-TECH.8)

**Decision**:

- **Normalization**, before validation and storage, for every text field:
  - convert line breaks to `\n` (multi-line fields only);
  - Unicode NFC (`Normalizer::normalize`, from `intl`);
  - trim leading and trailing whitespace (`Str::trim`, which is Unicode-aware) (FR-021, I-1).

  A whitespace-only value becomes empty, which means absent for optional fields and "required" for required ones.
- **Counting**: Unicode code points after normalization, which is what Laravel's `max` and `min` (`mb_strlen`)
  already count. The frontend counts the same way: `Array.from(value.normalize('NFC').trim()).length`, never
  `value.length` (UTF-16 units). Grapheme counting was considered and rejected: PHP and JavaScript grapheme
  segmentation can disagree, and code points match the database's `VARCHAR(n)` semantics.
- **Text safety**:
  - single-line fields (headline, skills) use the `NAME_PATTERN` rule (no control or bidi override characters);
  - multi-line fields (introduction, experience, education, certifications) use the `BIO_PATTERN` rule (line breaks
    and tabs allowed).

  Both patterns are reused from Feature 001.
- **Skills** (FR-018, BL-2): the same rules apply to every skill, whether suggested or custom.
  - Internal whitespace runs collapse to one space (this matches the prototype's `TagInput`).
  - The name is 2–50 code points after normalization.
  - The comparison key `name_key` is `mb_convert_case(NFC(name), MB_CASE_FOLD)`. Full case folding makes "Python"
    and "python" duplicates (and "Straße" and "STRASSE").
  - Accents stay significant ("Español" ≠ "Espanol"): `name_key` uses `utf8mb4_bin`, as Feature 001 research R31 did
    for email.
  - The request has no "suggested" flag at all, so a skill cannot claim a trusted origin.
- **Portfolio links** (FR-020, OD-4b):
  - trimmed;
  - 1–2,048 characters;
  - Laravel `url:http,https`;
  - a host is required;
  - **no embedded credentials** (`user:pass@`), a safety rule that narrows accepted input (TD-11, approved).

  **Duplicate key** (comparison only; the link is stored as entered):
  - lowercase the scheme and host;
  - convert an IDN host to ASCII (`idn_to_ascii`);
  - drop the default port (`:80` for http, `:443` for https);
  - an empty path becomes `/`;
  - the path and query are kept exactly, including case and parameter order;
  - the fragment is dropped.

  Links that differ in path case or in query parameters are therefore distinct; links that differ only in host case,
  default port, trailing root slash or fragment are duplicates.
- **Language catalog** (FR-019): a PHP backed enum `CoachLanguage` with BCP 47 codes and English labels.

  | Code | Label | Code | Label |
  |---|---|---|---|
  | `fil` | Filipino | `en` | English |
  | `ceb` | Cebuano | `cmn` | Mandarin Chinese |
  | `hil` | Hiligaynon | `ja` | Japanese |
  | `ilo` | Ilocano | `ko` | Korean |
  | `war` | Waray | `es` | Spanish |
  | `pam` | Kapampangan | `fr` | French |
  | `bik` | Bikol | `de` | German |
  | `pag` | Pangasinan | `ar` | Arabic |

  The catalog is extended by adding enum cases; there is no schema change (stored as `VARCHAR(8)`).
- **Learning areas** (FR-017): a backed enum `LearningArea` with codes `academics`, `technology`, `languages`,
  `creative_skills`, `career_business`, `gaming_hobbies`.
- **Frontend consistency**: the frontend keeps a typed copy of both catalogs (codes and labels) in one module. A
  backend test pins the exact enum values to the contract list, and the contract document is the shared reference.
  A catalog endpoint was considered and rejected as unnecessary for two fixed lists (YAGNI); it can be added if the
  lists start changing often.

## R12. Verification foundations without fabrication (FR-093 to FR-098)

**Decision**: no verification columns or tables.

- A `VerificationType` enum (`identity`, `credential`, `mobile`, `financial`) and a derived `VerificationStatus` that
  is always `not_verified` in Feature 002 represent the four statuses independently.
- The dashboard response exposes them read-only, as `{type, status: "not_verified", available: false}`.
- No column exists that a bug or request could set to "verified", and no request field maps to verification.
- Activation creates only `participation_status`, `activation_basis` and content.
- Future verification features will add their own storage under their own specifications.
- Any future marketplace or transactional check must also require a production `activation_basis`. That rule is
  recorded now (plan, "Notes for future features") so that development profiles cannot slip into marketplace
  features.

## R13. Completeness and readiness (FR-064 to FR-070)

**Decision**: pure functions over saved data, calculated on each read; nothing is stored.

- `CoachProfileCompleteness` applies the approved weights. A component contributes its full weight only if the
  *saved* value is present and passes the current validation rules (FR-065), and contributes 0 otherwise.
  - The total is an integer, because every weight is an integer, so no rounding is needed.
  - The required items sum to 70, so a freshly activated profile scores exactly 70.
  - Unsaved edits never reach the function, because it reads only persisted rows (FR-066).
- **Suggestions** are the keys of the components that score 0, in weight order. The frontend maps them to text
  (FR-068).
- `CoachReadinessChecklist` returns four items in order:
  - `profile_setup`: `complete` whenever a Coach profile exists;
  - `identity_verification`, `first_service`, `availability`: always `coming_soon`. A unit test asserts they can never
    be complete (FR-069).
- **Onboarding progress (FR-070)**: if shown, it is calculated by the backend from the saved draft with the same
  weights, returned as `draft.progress`, and labelled as draft progress, not profile completeness.
- **Dashboard metrics (OD-4c)**: the backend returns no metric values at all. The frontend renders the four Coming
  soon states as fixed content. That makes a `0` or `₱0.00` impossible to show.

## R14. API style decisions (Approved, D-TECH.2)

- **Prefix and chain**: `/api/v1/coach/...` with the Feature 001 chain `auth.no-store`, `remember.current`,
  `auth:sanctum`, `account.active`, and per-route named throttles.
- **Session-owner routes**: no user or profile IDs in routes. The only route parameter is the photo's opaque ULID,
  resolved through an owner-scoped query, never through route-model binding (M-5).
- **POST action endpoints instead of DELETE**, for draft discard, staged-photo discard and lifecycle transitions:
  - Discard needs a body (`draft_id`, `revision`). Bodies on `DELETE` are not reliably supported by clients and
    proxies.
  - Using `DELETE` would also need a CORS change (`allowed_methods`) and a new method in the frontend client.
  - Lifecycle transitions are state-machine actions, not resource deletions.
  - `DELETE` with query parameters was considered and rejected: it puts concurrency tokens in URLs and server logs.
  - **Result**: no CORS change is needed.
- **Concurrency tokens in the body**, not headers (R4).
- **Status codes**:
  - 403 for capability denials (restriction, eligibility, wrong state for the capability), with a generic message;
  - 404 for an absent draft, profile or photo, always with the fixed messages in contracts §0.4;
  - 409 for stale tokens, invalid transitions, an existing profile or draft, and an unusable photo ID;
  - 413 for oversized multipart bodies (framework);
  - 419, 422, 429 as in Feature 001.
- **Error bodies**: the Feature 001 shapes, `{message}` or `{message, errors}`. No new `code` field is introduced. After
  a 403 or 409 the client reloads `GET /coach` (and the resource) to learn the current state. Messages are generic and
  never include restriction details (FR-090).

## R15. Rate limits (SPR-008, I-5; Approved, D-TECH.2)

**Decision**: Feature 001-style named limiters keyed by user ID, with IP fallback.

| Limiter | Limit | Routes |
|---|---|---|
| `coach-read` | 120 per minute | all `GET` Coach routes except photo retrieval |
| `coach-photo-read` | 120 per minute | `GET /coach/photos/{id}` |
| `coach-write` | 30 per minute | draft create, save and discard; profile update; staged-photo discard |
| `coach-activate` | 10 per minute | activation |
| `coach-lifecycle` | 10 per minute | the four lifecycle actions |
| `coach-photo-upload` | 10 per minute **and** 50 per day | photo upload |

The key is the authenticated user ID, so new sessions or tabs of the same account share one bucket (TR-030). The
daily upload cap bounds image-processing cost.

## R16. Isolated MySQL verification and concurrency evidence (corrected per B-2, M-10; Approved at design level, D-TECH.7)

**Proposal** (nothing is created until separately authorized, TD-15).

### Database and account

- Database `brightpath_test`, used only by account `brightpath_test`.
- The account has privileges on `brightpath_test.*` only: no global privileges beyond `USAGE`, and no privilege on
  `brightpath_dev` or any other database. The developer creates both.
- `brightpath_dev` and its account are never used.

### How `phpunit.mysql.xml` and the test bootstrap establish isolation (M-10)

- `backend/phpunit.mysql.xml` (committed, no secrets) runs only `tests/MySql`. It sets these with `force="true"`, so
  shell variables and `.env` values cannot override them:
  - `APP_ENV=testing`;
  - `DB_CONNECTION=mysql`, `DB_URL=""` (a URL would override the other settings), `DB_HOST=127.0.0.1`,
    `DB_PORT=3306`, `DB_DATABASE=brightpath_test`, `DB_USERNAME=brightpath_test`, `DB_PASSWORD=""`;
  - `BRIGHTPATH_DEV_COACH_ACTIVATION=false`, `BRIGHTPATH_DEV_COACH_ACCOUNTS=""`;
  - `SESSION_DRIVER=array`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`.
- **Password**: the forced empty `DB_PASSWORD` means the development password in `.env` can never be used. The guard
  reads the dedicated process variable `BRIGHTPATH_TEST_DB_PASSWORD`, refuses to continue if it is empty, and sets
  it into the connection configuration before the first connection. It is never logged or printed.
- **Guard placement**: `MySqlTestCase::createApplication()` boots the application and immediately calls
  `MySqlIsolationGuard::assert()`. The framework calls `createApplication()` inside `refreshApplication()`, before
  `setUpTraits()` runs `DatabaseMigrations` (R1), so the guard runs before any migration or reset.
  `beforeRefreshingDatabase()` calls it again as a second line.
- **Guard checks** (any failure throws and stops the test before any database statement):
  - `APP_ENV` is `testing`, and the configuration is not cached (`configurationIsCached()` is false);
  - driver `mysql`; `url` empty; host `127.0.0.1` or `localhost`; port 3306 (or the value of
    `BRIGHTPATH_TEST_DB_PORT` when set); database exactly `brightpath_test`; username exactly `brightpath_test`;
  - a live check on a fresh connection: `SELECT DATABASE(), CURRENT_USER()` returns `brightpath_test` and
    `brightpath_test@…`;
  - `SHOW GRANTS` lists no global privilege other than `USAGE` and no grant on `brightpath_dev` or `*.*`.
- **Isolation strategy**: `DatabaseMigrations` (migrate fresh per class) on the test database only, not
  `RefreshDatabase`, whose wrapping transaction would hide one connection's writes from the other processes.

### Concurrency harness (B-2): independent PHP worker processes

The approved primary approach. One PHPUnit process cannot run two blocking operations at once, and `php artisan serve`
handles requests one at a time on Windows, so neither can produce concurrency evidence.

- **Workers**: `tests/MySql/Support/coach-worker.php`, a test-only script (not an Artisan command, so the TR-028
  command inventory is unaffected). The parent test starts each worker with `proc_open()` using the array command form
  (`[PHP_BINARY, $script, <base64 JSON scenario>]`), which starts PHP directly without a shell. Each worker:
  - boots the application with the same forced environment and runs `MySqlIsolationGuard::assertSafe()` itself;
  - opens its own MySQL connection;
  - prepares its inputs (for example the `draft_id` and `revision` it read), then prints `READY` and waits on standard
    input;
  - on `GO`, a contender prints `STARTED` with a high-resolution start time and calls the **real domain action** (for
    example `ActivateCoach`, `SaveOnboardingDraft`, `ChangeParticipation`, `CoachPhotoStore::store`,
    `CoachRestrictionService::apply`);
  - prints one `DONE` line with a JSON result (outcome, HTTP-equivalent status, start and end times) and exits.
    Standard output and standard error go to per-run files (Windows pipes cannot be polled without blocking), which
    are removed afterwards.
- **Barrier**: the parent waits until every worker has printed `READY`. It sends `GO` to the holder first and to the
  contenders only after the holder has reported `LOCKED`.
- **Deterministic contention** (*corrected 2026-12-18, B2: confirmed contention replaces the fixed holding period*):
  the *holder* worker opens a transaction, takes the lock (the account row or, for the purge scenarios, one photo row),
  and only then prints `LOCKED` with the time it acquired the lock. After `LOCKED`, the contenders are released. The
  parent then polls MySQL's `Innodb_row_lock_current_waits` (through `SHOW GLOBAL STATUS`, which needs no extra
  privilege) until the server reports at least the expected number of waiting transactions. It requires that no
  contender has finished, and only then tells the holder to release. The holder runs any competing change (for example
  a discard, a restriction or a suspension) inside the same locked transaction, records its release time and commits.
  **Evidence of genuine contention**: each scenario starts with zero row-lock waits on the server; MySQL reported the
  expected waiters while the lock was held; no contender finished before the release; and each contender started after
  the holder locked, started before the release and finished at or after it. Each scenario's timings and outcomes are
  appended to the git-ignored `storage/framework/testing/mysql-concurrency-evidence.json`. Limitation: the counter is
  server-wide, so it cannot attribute waits to particular connections. The zero baseline and the requirement that no
  contender finishes early guard against unrelated activity on the same server. Attributing waits per connection
  (`performance_schema`) would need privileges the test account deliberately lacks.
- **Timeouts**: every protocol phase has a bounded deadline (READY 90 s, LOCKED 15 s, waiters 20 s, completion 90 s),
  and lock waits use the server's `innodb_lock_wait_timeout`. On any failure or timeout, the parent closes standard
  input and calls `proc_terminate()` **only on the process handles it created**, after confirming that each handle's
  PID is unchanged. It closes their pipes and fails the test. It never stops any other process. A dedicated test
  confirms that a timed-out holder is terminated and that MySQL releases its lock. The deadlines are wall-clock: if
  the machine sleeps during a run, a phase can exceed its deadline and the scenario fails with a worker timeout
  (observed once on 2026-12-18; verification.md). Such a run is reported as failed, never as passed, and is repeated
  with the machine kept awake.
- **Verification**: after all workers finish, the parent checks the committed state through its own connection: the
  number of profiles and drafts, the participation status, the `coach_status_events` rows (exactly one per committed
  transition, none for rejected ones), photo states and references, and the files in the testing photo root.
- **Scenarios**: 10 concurrent activations of one draft; activation against discard; draft creation against
  activation; two concurrent draft saves; a stale save against a replacement draft; two concurrent profile saves;
  Pause against Deactivate; two Resumes; two attaches of different staged photos; an upload finalize against a newer
  upload's supersession; a purge against an attach attempt (holding the photo row, and holding the owner's account
  row); a purge waiting for the owner's account lock; a restriction against an edit and against a Resume; an
  account suspension (the holder updates `users.status`) against a Coach write.
- **Environment capability checks** (run before the concurrency tests): `proc_open` exists and is not in
  `disable_functions`; a trivial child (`PHP_BINARY -r "echo 'ok';"`) starts and returns; a child can connect to
  `brightpath_test` through the guard. If Windows Application Control, or any other policy, prevents child processes,
  the concurrency tests are **skipped with the reason recorded and reported as untested**, never as passed. The policy
  is never bypassed.
- **Fallback** (separate approval needed): a web server that runs requests concurrently, such as Laragon's nginx or
  Apache with a FastCGI pool of at least four PHP processes, serving a backend on `brightpath_test` with process-only
  variables. The PHPUnit process acts as the holder on its own connection while it drives parallel requests with
  `curl_multi`, and overlap is proven with the same timing evidence. Sequential HTTP results are never counted.
- **Supplementary single-process tests** stay: a second connection in the same process holds a lock, and the
  operation under test must time out with a lock-wait error (a short `innodb_lock_wait_timeout`). They prove that the
  lock is taken, not how interleavings resolve.

### MySQL-only coverage

- unique constraints, the `utf8mb4_bin` skill key, `VARCHAR` length enforcement in strict mode, JSON round-trip and the
  `RESTRICT` foreign keys;
- lock ordering under the scenarios above. The purge-against-attach deadlock (R4, corrected 2026-12-18) is resolved by
  the account-first purge: the scenarios confirm that a purge waits for the owner's account lock and that a purge and
  an attach of the same photo serialize on it (purge deletes, attach refused with 409), with the bounded retry kept as
  a safeguard. The scenarios cover the interleavings listed above, not every possible lock interaction;
- the migrations applied to a database that already holds fictional Feature 001 accounts, which stay unchanged, and
  `down()` returning to the Feature 001 schema.

**Cleanup**: each class migrates fresh at start, and workers' connections close when they exit. Dropping the database
is the developer's choice after the feature.

## R17. Isolated browser-test environment (corrected per M-11; Approved at design level, D-TECH.7)

**Proposal** (nothing is created or launched until separately authorized, TD-16).

- **Purpose**: browser journeys for every state, including states unreachable through ordinary journeys (Suspended,
  eligibility lost), without touching `brightpath_dev`. Needed from Increment 2 (M-12).
- **Database and account**: database `brightpath_browser_test`, used only by account `brightpath_browser_test`, with
  privileges on that database only (the same grant rules as R16).
- **Host isolation for cookies**: cookies are scoped by host, **not by port**, so a second instance on
  `localhost:3001` would share `XSRF-TOKEN`, the session cookie and the remember-me cookie with the development
  instance on `localhost:3000`. The browser-test instances therefore use the **`127.0.0.1` host**, which has a separate
  cookie jar:
  - backend `http://127.0.0.1:8001`, frontend `http://127.0.0.1:3001`;
  - `FRONTEND_URL=http://127.0.0.1:3001` (CORS), `SANCTUM_STATEFUL_DOMAINS=127.0.0.1:3001`, `SESSION_DOMAIN` empty
    (host-only cookies), and a distinct `SESSION_COOKIE` name as a second layer.
- **Process-only application key**: a separate `APP_KEY`, kept in the git-ignored file
  `storage/app/browser-test/app-key` and generated once with `php artisan key:generate --show` (which prints a key and
  writes no environment file). With a different key, cookies from one instance cannot be decrypted by the other.
- **Launcher**: `backend/scripts/browser-test-backend.ps1` (committed, no secrets) sets process-only environment
  variables and starts the processes. Laravel's environment repository is immutable, so process variables take
  precedence over `.env`, and no environment file is edited. Variables:
  - `APP_ENV=local`, `BRIGHTPATH_BROWSER_TEST=true`, `APP_KEY` from the key file;
  - `DB_URL=""`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=brightpath_browser_test`, `DB_USERNAME=brightpath_browser_test`,
    and the password from the git-ignored local file `storage/app/browser-test/db-password` or a prompt;
  - `BRIGHTPATH_DEV_COACH_ACTIVATION=true`, `BRIGHTPATH_DEV_COACH_ACCOUNTS` set to the fixture addresses;
  - the cookie and CORS variables above.

  The photo root follows automatically from the environment kind (`storage/app/browser-test/coach-photos`, R10).
- **Ports and processes**:
  - before starting, the launcher checks that ports 8001 and 3001 are free and refuses to start otherwise; it never
    attaches to or stops an existing process;
  - it starts processes with `Start-Process -PassThru` and records their process IDs and command lines in
    `storage/app/browser-test/processes.json`;
  - its `-Stop` action stops only the recorded processes, after re-verifying each process ID and command line.
- **Frontend build output**: `npm run build` writes `frontend/.next`, which would replace the ordinary production
  build with one pointed at the test backend. Options evaluated:
  - (a) a documented rebuild: no change needed, but the ordinary `npm run start` serves the test build until rebuilt;
  - (b) an isolated Git worktree: complete isolation, but it needs its own `node_modules` (a dependency installation)
    and its own approval;
  - (c) a process-only `BRIGHTPATH_NEXT_DIST_DIR` read by `next.config.ts` as `distDir` (default `.next`), writing
    the test build to `.next-browser-test`, plus a `.gitignore` entry. This is a small shared-configuration change.

  **Recommended: (c)**, approved at implementation time with the infrastructure; **(a)** is the fallback. (b) is not
  recommended.
- **Browser profile**: the harness always uses a fresh temporary browser profile, deleted afterwards, so no cookie or
  storage state crosses into or out of the developer's ordinary browser.
- **Fixtures**: a seeder, `Database\Seeders\BrowserTest\CoachStateFixtureSeeder`, creates **fixed** fictional accounts
  on `@browser-test.example` in each state:
  - no profile; an unfinished draft;
  - Active, Paused and Deactivated Coaches;
  - Suspended (over each underlying status);
  - eligibility lost (a Coach not on the fixture allowlist);
  - a suspended account.

  Restricted states are created with the restriction service (R18), recorded with actor `system`.
- **Safety guards**: the seeder and the reset refuse unless **all** of these hold:
  - `BRIGHTPATH_BROWSER_TEST=true` and the environment is exactly `local`;
  - the connection's database is exactly `brightpath_browser_test` and `SELECT CURRENT_USER()` is
    `brightpath_browser_test@…`;
  - `CoachPhotoDirectory::assertSafe()` passes for kind `browser-test` (R10: the fixed location, a canonical path, and
    a marker whose kind and database match).

  The seeder takes no account argument and cannot target any other account, so it is a controlled fixture, not an
  operational suspension command (FR-106, TR-028).
- **Reset**: `migrate:fresh --seed` against the browser-test database only, through the guarded wrapper, plus deletion
  of the generated photo files in the browser-test root using the R10 file-level rules (matching names, regular files,
  no recursion). The directory and marker are kept. This is a destructive command on an isolated database and is part
  of the infrastructure approval.
- **Harness**: `frontend/scripts/verify-coach.mjs`, in the Feature 001 harness style (CDP, no dependencies, temporary
  browser profile, redaction). It covers the TR-015 to TR-021 journeys against `127.0.0.1:3001` and `127.0.0.1:8001`.
- **Data**: fictional only. Generated test images only, never personal photos, because the repository is under
  OneDrive sync.

## R18. Restriction foundation without operational tools (OD-2, FR-106, FR-107; Approved, D-TECH.3)

**Decision**: a domain service, `CoachRestrictionService`, with `apply(profile, reasonCategory, actor)` and
`lift(profile, actor)`, implementing FR-088, FR-089 and FR-107.

- It takes the account lock first (`AccountLock::forUpdate()`), then locks the profile row, the same order as every
  Coach write (R4). Any future operation that changes restrictions or account status must follow the same order.
- It preserves `participation_status`, bumps `status_revision` and writes an event with the internal reason category,
  in the same transaction.
- On lift, eligibility is re-evaluated for capability purposes. Lift never changes `participation_status`, so a
  Deactivated Coach stays Deactivated and a lifted Active Coach without eligibility is simply `ineligible`.

**How it may be called**: in Feature 002 only by PHPUnit tests, the concurrency workers and the guarded browser-test
seeder. There is no route, controller, Artisan command, policy or operator role (TR-028). A `RouteInventoryTest`
assertion and an Artisan command inventory assertion pin this. The service is not an authorization mechanism; the
future operator authorization belongs to a future specification (PR2-10).

## R19. Logging and error-exposure protection (corrected per M-5, M-6; Approved, D-TECH.5)

### Coach code

No Coach code logs request bodies, profile content, photo bytes, file paths or restriction reasons. Image failures log
only the failure class and the photo's public ID.

### Not-found responses (M-5)

Observed (R1): `ModelNotFoundException` becomes a 404 whose message names the model class and the requested ID, and
the project renderer returns that message. Therefore:

- Coach routes never use route-model binding, `findOrFail()` or `firstOrFail()`.
- Photos are looked up with an owner-scoped query (`user_id` = session user, `public_id` = the parameter, state
  `staged` or `attached`). Anything else (malformed ID, unknown ID, another user's photo, `pending`, `discarded`, a
  missing file) returns `abort(404, 'Photo not found.')`.
- The `{photo}` route parameter has no route-level pattern constraint, because a route-level mismatch would produce a
  different 404 body ("Not Found").
- Drafts and profiles are looked up by the session user; absence returns the fixed messages in contracts §0.4.
- Tests assert the **exact JSON body** for each case, and a test asserts that no Coach response body contains
  `App\`, `Models`, `No query results` or a numeric internal ID.

### Database exception reports (M-6, TD-10)

The default reporter logs the `QueryException` message, which contains the driver message and the SQL with bindings
interpolated (R1). MySQL driver messages can also embed values, such as a duplicate email. The plan adds one
`report` callback in `bootstrap/app.php` for `QueryException` (which includes `UniqueConstraintViolationException`)
that writes a redacted entry and stops the default report.

**Logged** (all demonstrably free of user data):

- the exception class;
- the SQLSTATE (`errorInfo[0]`) and the driver error code (`errorInfo[1]`);
- the connection name (a configuration identifier such as `mysql`);
- the operation category: the first keyword of the SQL template, mapped to `select`, `insert`, `update`, `delete`,
  `ddl` or `other`;
- the first application frame (`app/…` relative file and line).

**Never logged**:

- the exception message or the previous `PDOException` message;
- the SQL template, raw or interpolated. Templates are not established to be literal-free (raw expressions and
  migrations can embed literals), so none is logged;
- bindings, request data, profile content, credentials or file paths;
- the stack trace with arguments (when `zend.exception_ignore_args` is off, traces can contain argument values).

**Regression tests** (Feature 001 and Feature 002):

- registration with a duplicate email still returns the existing Feature 001 error, because `RegisterController`
  catches the exception before it is reported;
- a forced database failure on a Feature 001 route and on a Coach route still returns the generic 500 body;
- the captured log contains the SQLSTATE, driver code, operation and application frame, and does not contain the
  submitted values, the email or profile text, the SQL text or `Connection:` details from the original message;
- a non-database exception is still reported by the default reporter with its normal content.

The existing renderer already returns generic 500 bodies; that behaviour is unchanged.

## R20. Frontend integration approach (corrected per M-7, M-8, M-9; Approved, D-TECH.6)

### API and state

- **API client**: extend `src/lib/api.ts` with a `coachApi` module and typed shapes, and add a multipart path to
  `send()` (`FormData` body, no manual `Content-Type`, the same CSRF and credentials). No new HTTP method.
- **State**: replace the in-memory `CoachWorkspaceProvider` with a backend-confirmed `CoachStatusProvider` (loads
  `GET /coach`, keyed by the account ID, refreshes after every Coach mutation and on 403 or 409). Per-page data
  (draft, profile, dashboard) is loaded by the page with the `ProfileView` sequence-counter pattern. There is no Web
  Storage and no state library.
- **Routes**: keep `/coach/onboarding` and `/coach/dashboard`; add `/coach/profile` (TD-19). A `CoachGate` component
  redirects each Coach page to the entry for the backend-confirmed state (FR-073, FR-076).
- **Photos**: immediate client checks for type and size, a local object-URL preview, staging upload on selection for
  authoritative validation, attachment only on Save, and discard of the staged photo on Cancel (TD-20, R10).

### Unsaved-changes protection (M-7)

One mechanism, a `NavigationBlocker` context, holds the dirty state and the pending destination. It offers:

- `GuardedLink`: `next/link` with `onNavigate` that calls `preventDefault()` while dirty and opens the
  `UnsavedChangesDialog` (as the installed Next.js documentation describes);
- `guardedNavigate(action)`: for every programmatic navigation initiated by a user action. It runs the action at once
  when nothing is dirty, and otherwise opens the same dialog first;
- `forceNavigate(href)`: for forced redirects. It clears the dirty state and navigates without a dialog.

The dialog offers **Stay** (cancel), **Leave without saving** (discard only the unsaved changes) and **Save and exit**
(save, then continue to the destination; on failure, stay with the input and a failure message). No dialog appears
when nothing is unsaved (FR-108).

| Surface | Covered by |
|---|---|
| Dashboard shell logo (`DashboardShell` line 52) | `GuardedLink` |
| Sidebar items (Learner and Coach) | `GuardedLink` |
| Workspace switcher | `GuardedLink` |
| Account menu: Dashboard, My Profile | `GuardedLink` |
| Sign Out (`SignOutButton`, a button) | `guardedNavigate()` wraps the whole sign-out. With unsaved changes, the dialog's Leave signs out without saving; Save and exit saves first and signs out only after a confirmed save |
| In-page links: the My Profile link in onboarding step 1, Dashboard and Home cards, the Paused banner link | `GuardedLink` |
| Programmatic navigation after user actions (Save and exit's own redirect, "Go to dashboard", post-activation redirect) | These save first and then clear the dirty state, so they never prompt; any other user-initiated `router.push` goes through `guardedNavigate()` |
| Profile modal dismissal (Escape, backdrop, Cancel, close button) | The modal's own confirmation (M-9) |
| Forced redirects: `RequireAuth` on 401 (session expired), the Feature 001 handling of an inactive account (403), `CoachGate` after a 403 or a state change | `forceNavigate()`: **never blocked or delayed**, and no unsaved-changes dialog appears (FR-108, security precedence). The unsaved input is discarded: it lives only in component state, which unmounts, and no Web Storage holds it, so it is not retained or shown again, including after the user signs in again. Saved draft and profile information is intact on the backend (spec edge case "Session expiry"). If a refreshed state no longer permits profile editing while the editor is open on `/coach/profile`, the editor closes without its confirmation and discards its input in the same way |
| Reload, tab or window close, address bar entry, external navigation | `beforeunload`, registered only while dirty (browser-controlled) |
| Browser Back and Forward | See M-8 below |

A code rule keeps coverage complete: inside the dashboard shell, the account menu and `src/components/coach`, every
`next/link` import is replaced by `GuardedLink`, and every `router.push` or `router.replace` goes through
`guardedNavigate()` or `forceNavigate()`. The harness (J2) exercises each surface.

### Browser history and other browser-controlled navigation (M-8)

Actual supported behaviour, documented rather than hidden:

| Navigation | Behaviour with unsaved changes |
|---|---|
| Reload, tab or window close | `beforeunload` asks the browser to show its native warning. Whether it appears is browser-dependent (for example, Chromium shows it only after the user has interacted with the page), and its wording cannot be customized |
| Address bar entry, external links | Same as reload (`beforeunload`) |
| Browser Back or Forward **leaving the application** (to another site or a full page load) | Same as reload (`beforeunload`) |
| Browser Back or Forward **between client-side routes** (`popstate` handled by the App Router) | **No dialog and no native warning.** The App Router handles history navigation, `onNavigate` does not run for it, and no page unload occurs, so the browser shows no warning. The unsaved input on the page is lost; saved draft and profile information is intact. Onboarding steps share one route, so Back from any step leaves onboarding |

Best-effort protection is limited to this. History manipulation (pushing sentinel entries or intercepting `popstate`)
is not used: it conflicts with the App Router's own history state and is fragile.

**Consistency with the specification (FR-108 and FR-045 as clarified by D-TECH.11, 2026-12-11)**:

- **Application-controlled navigation** (sidebar, dashboard shell, workspace switcher, account menu, application
  links, user-initiated programmatic navigation, Sign Out) requires the three-choice dialog. Every surface in the
  table above is covered. Profile editor dismissal keeps its own confirmation (FR-045, M-9).
- **Browser-controlled navigation** (Back, Forward, reload, tab or window closure, address bar entry) requires
  appropriate, supported best-effort protection, with no guaranteed dialog or warning. `beforeunload` requests the
  native warning on reload, closure and navigation away from the application. Browser Back and Forward between
  client-side routes proceed without a dialog or warning, which the clarified FR-108 explicitly permits; the unsaved
  input is lost and saved backend information is intact. History is not manipulated, as FR-108 now requires.
- **Security precedence**: forced redirects use `forceNavigate()`, are never blocked, show no dialog and discard the
  unsaved input (table above).
- Before D-TECH.11, Back and Forward between client-side routes fell in neither of FR-108's lists (a wording gap
  identified during the plan review, M-8). The clarification closed that gap without changing this design. The
  behaviour is verified in the browser journeys (quickstart J2, J4).

### Native dialog safeguards (M-9)

The profile editor is a native `<dialog>` opened with `showModal()`. Intercepting one `cancel` event does not
guarantee the dialog stays open: under the HTML close-watcher rules that current Chromium follows, `cancel` is not
cancellable when there has been no user activation since the dialog opened or since the last cancel, so a repeated
Escape can close it. The design therefore:

- **Escape**: listens for `cancel`. With unsaved changes it calls `preventDefault()` and opens the confirmation. Where
  supported, the dialog also sets `closedby="none"` so that Escape and light dismiss do not close it; this is a
  progressive enhancement, not a guarantee.
- **Unexpected closure**: listens for `close`. If the dialog closes while unsaved changes exist and the close was not
  initiated by Save or by a confirmed discard, it **immediately re-opens** with `showModal()` and shows the
  confirmation. The edit state lives in the React component, which stays mounted, so no input is lost.
- **Backdrop clicks**: a native modal dialog does not close on a backdrop click by itself. A click whose target is the
  `<dialog>` element outside its content box is treated as a dismissal request: the dialog closes when nothing is
  unsaved, and otherwise asks for confirmation.
- **Confirmation dialog**: a second native modal dialog, opened with `showModal()` on top (top-layer stacking). It has a
  label, a description of the consequence, initial focus on the least destructive choice ("Keep editing"), and
  "Discard changes". It closes back to the editor with focus restored inside it.
- **Focus**: `showModal()` moves focus into the dialog and makes the rest of the page inert; Tab and Shift+Tab stay
  within the dialog, except that browsers may let focus reach their own interface, which is native behaviour. On the
  final close, focus returns to the control that opened the editor (FR-051).
- **Keyboard**: every control is reachable and operable by keyboard; Enter does not submit from multi-line fields.
- **Navigation while open**: covered by the `NavigationBlocker` (the editor registers as dirty).
- **Verification**: J4 covers a single Escape, repeated Escape with no interaction in between, a backdrop click with
  and without changes, focus containment and return, and screen-reader announcements (TR-016, TR-020, TR-024).

### Testing

No frontend test framework is introduced (a deferred decision). The checks are ESLint, `tsc`, the build, and the CDP
harness (R17).

## R21. Items carried forward unchanged

- KI-1 (Feature 001 intermittent protected-route redirection) stays unresolved; Coach routes are added to its
  regression coverage (TR-023).
- No CI, scheduler, hosting or HTTPS decisions are made (deferred).
- `CLAUDE.md` still describes the backend as an "unmodified skeleton", which has been out of date since Feature 001.
  Correcting it is a separate documentation fix that needs developer approval. This plan does not modify `CLAUDE.md`.
