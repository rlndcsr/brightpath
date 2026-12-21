# Verification Evidence Log: Coach Onboarding and Management (Feature 002)

**Purpose**: the per-increment evidence record required by tasks.md T001 and quickstart §8 (TR-025). Every TR and SC
starts as **untested** and changes only when evidence has actually been produced in this repository. Statuses:
**passed**, **failed**, **deferred**, **untested** (quickstart §8). One writer at a time: the session running the
checkpoint (tasks.md, "Shared files").

## Increment 1 start checks (T001, 2026-12-11, Session A)

| Check | Result |
|---|---|
| Branch | `002-coach-onboarding`; HEAD `2f66e04` (`docs(specs): finalize coach onboarding implementation tasks`) |
| Working tree | Clean at start (`git status --porcelain` empty) |
| Active feature | `.specify/feature.json` → `specs/002-coach-onboarding`; no `SPECIFY_*` variables |
| `/speckit-analyze` | Completed; its corrections applied and committed in `2f66e04`; no unresolved critical finding |
| Spec quality checklist | `checklists/requirements.md` 16/16 checked |
| Authorization | The project owner approved A1 to A8 for Increment 1 (implementation; two concurrent sessions; `brightpath_test` database and restricted account; destructive migrations on `brightpath_test` only; process-scoped password; PHP concurrency workers; `.env.example` defaults; routine decisions delegated) |
| AG-1: `brightpath_test` | Created and verified by the project owner: the restricted account connects to `brightpath_test` and is denied access to `brightpath_dev` (owner's statement; not independently re-checked by Session A, which holds no password) |
| AG-1: password route | `BRIGHTPATH_TEST_DB_PASSWORD` **absent** from Session A's shell (checked as present or absent only). Route: **developer-run**, or a session launched from the developer's trusted terminal. Session B owns the MySQL suite in Increment 1 |
| Test-isolation preflight | `php artisan about`: Config **NOT CACHED**; no `DB_*` shell variables; no `backend/.env.testing` |
| Platform | PHP 8.3.30, Laravel 13.44.1; `gd`, `exif`, `fileinfo`, `intl`, `zlib`, `pdo_sqlite`, `pdo_mysql` loaded; `proc_open` available |
| Feature 001 baseline | `php artisan test` before any change: **125 passed, 1,147 assertions** |

## Increment 1 — Backend and data foundation

Evidence sources: **executed** means run by the independent reviewer (closure review, 2026-12-18 and 2026-12-19).
**Reported** means run by Session B and reported, not re-executed by the reviewer. **Inspected** means static review
only. All figures below are for the final code (account-first purge), unless stated otherwise.

**Status (2026-12-19)**: Increment 1 is **closed**: all 46 tasks (T001 to T046) are checked. Implementation was
committed locally by the project owner (`8e03b48`). The project owner **accepted Increment 1** (SC-013, owner's
statement, 2026-12-19). The `composer audit` security item is **resolved** by a lock-only dependency update (below),
and the MySQL suite passed on the updated dependencies (owner-run from a trusted terminal, AG-1 item 3), which
completed T046.

### Dependency security remediation (2026-12-19, executed)

| Check | Result |
|---|---|
| Update | `composer update laravel/framework "symfony/*" guzzlehttp/guzzle nesbot/carbon --with-all-dependencies`, exit 0. 25 packages updated, 0 installed, 0 removed; `composer.json` unchanged; only `composer.lock` changed; no major version change. Key versions: `laravel/framework` 13.44.1 → 13.48.0; Symfony components 7.4.2x → 7.4.26/7.4.27; `guzzlehttp/guzzle` 8.6.0 → 8.8.1; `guzzlehttp/psr7` 3.6.0 → 3.7.0; `nesbot/carbon` 3.15.1 → 3.16.0; `monolog/monolog` 3.13.0 → 3.14.0; `league/commonmark` 2.10.10 → 2.10.15; `laravel/prompts` 0.3.28 → 0.3.29; Symfony polyfills 1.43 → 1.44.1. Post-update scripts: package discovery only; no publishable assets |
| `composer audit` | **passed**: "No security vulnerability advisories found", exit 0 (previously 40 advisories) |
| `composer validate`, `composer check-platform-reqs` | passed, exit 0 |
| Test-isolation preflight | Config NOT CACHED; no `DB_*` variables; no `.env.testing`; `phpunit.xml` SQLite `:memory:` |
| `composer test` | passed, exit 0: **869 tests, 866 passed, 3 skipped (symlink, below), 6,159 assertions**, identical to the pre-update run; no test changed |
| `vendor/bin/pint --test`; `git diff --check` | passed, exit 0 |
| Photo roots | Both testing roots hold only their marker; no development root exists |
| MySQL suite (`phpunit.mysql.xml`) on the updated dependencies | **passed (owner-run)**: PHPUnit 12.5.45, PHP 8.3.30, `OK (79 tests, 886 assertions)`, exit code 0, 3 min 38.406 s. Run by the project owner from a trusted terminal per quickstart §3 (the password was not present in the agent's shells). Output and exit code confirmed from the editor's terminal record; not re-executed by the agent |

| Evidence | Status | Notes |
|---|---|---|
| TR-001 to TR-012 (domain level), TR-027 (state level), TR-028 to TR-031 on SQLite | passed | Executed: `composer test` (SQLite `:memory:`), **867 tests, 864 passed, 3 skipped, 6,114 assertions, exit code 0**. Matches Session B's reported 867 / 864 / 3. After T022's test was added (reported by Session B, 2026-12-19): **869 tests, 866 passed, 3 skipped, 6,159 assertions, exit code 0**. The 3 skips are untested cases (below) |
| TR-009 domain level: capability lost before finalize | passed | Executed in the suite: `CoachPhotoStoreTest` (suspension and restriction: 403, reservation `discarded`, committed and purged after commit, other photos unchanged; a failed purge keeps a `discarded` record that cannot be attached and is converged by the prune) and `CoachPhotoPurgeRetryTest` (purge after commit, account-first). The defect found on 2026-12-18 is resolved |
| TR-009 domain level: purge retry and account-first lock order | passed | Executed in the suite: `CoachPhotoPurgeRetryTest`, 16 tests (SQLite, `DatabaseMigrations`, no wrapping transaction): one retry after an injected deadlock; no retry for a non-concurrency error; exactly 3 attempts on exhaustion with the `discarded` row and file kept; confirmed absence on the retry after a rolled-back file deletion; state and references re-checked per attempt (3 cases); the owner's account row locked before the photo row on every attempt; every purge caller (finalize supersession, finalize refusal, profile photo replacement, draft discard, both prune passes) runs the purge as the outermost transaction. SQLite ignores `FOR UPDATE`, so these prove statement order and nesting; MySQL blocking is proven by the worker scenarios. Reported by Session B: removing the account lock made 7 of these tests fail |
| TR-009 domain level: late finalize after the prune retired the `pending` row | passed (reported) | T022, closed 2026-12-19. `CoachPhotoStoreTest::test_late_finalize_after_the_prune_retired_the_reservation_returns_409_and_converges`, 2 cases, 45 assertions, exit code 0 (Session B): the real prune command retires and purges the reservation before the write, or the reservation is retired with its purge deferred; then 409 with the exact message, nothing staged or attached, the prune converges (row and late or orphan file removed), unrelated photos and references unchanged. Consistent with the reviewer's earlier scratch probe. Single-process only |
| TR-013 on `brightpath_test` (guard, schema, constraints, collation, migration over existing data, rollback, lock tests) | passed (reported) | T045. Reported by Session B on the final code: MySQL suite **79 tests**, three consecutive complete runs of 79/79 (set 2). Earlier set 1: 79/79, 78/79, 79/79 (below). Not re-executed by the reviewer |
| TR-013 worker scenarios with contention evidence | passed (reported; evidence inspected) | T045. Evidence file of the last complete run (2026-12-18 08:48:01 to 08:50:11 +08:00, after the final code change at 08:15): 29 entries, 49 contenders. Every scenario reached its expected server-reported waiter count before release (10 for ten activations; 1 to 3 elsewhere; 0 only for the two harness self-checks without contenders). Smallest margins: started 44.5 ms before release, finished 6.9 ms after release; no non-positive value. Includes the two new account-first scenarios (purge waits for the owner's account lock; purge and attach of the same photo serialize on it, purge deletes, attach 409) |
| TR-022 Feature 001 suite, no weakened assertion | passed | Executed: Feature 001 tests pass inside `composer test`. `git diff` of tracked tests: only `tests/Feature/Auth/RouteInventoryTest.php` changed, with 64 added lines and none removed (Coach routes, no `storage/` route, Coach middleware chain) |
| `composer test` | passed | Executed. First run exited 1 although every test passed: PHPUnit 12 treats two data-provider warnings as a failure (`CoachAccessTest::test_no_state_is_eligible_for_future_discovery`, `CapabilityMatrixTest::test_no_state_grants_future_discovery`: the providers pass more arguments than the methods accepted). The agent-compact output of `laravel/pao` hid the warnings. Corrected by adding the unused parameters to both signatures (no assertion changed); re-run exit code 0 |
| `vendor/bin/pint --test` | passed | Executed, after all edits |
| `composer validate` | passed | Executed |
| `composer check-platform-reqs` | passed | Executed; PHP 8.3.30 and all required extensions |
| `composer audit` | failed before remediation; **passed** after the 2026-12-19 lock-only update | Executed: 40 advisories in 9 packages (8 high, 26 medium, 6 low): `laravel/framework` 13.44.1 (fixed in 13.46.0), `symfony/http-foundation`, `http-kernel`, `mime`, `mailer`, `routing`, `error-handler`, `guzzlehttp/guzzle`, `nesbot/carbon`, mostly reported 2026-12-02 to 2026-12-17. `composer.lock` is identical to `origin/dev`; Feature 002 changed no dependency. Exposure today is limited: Increment 1 exposes only `GET /api/v1/coach`, the app does not use `whereRelation`, `wherePivot` or `whereNot`, and no trusted proxy is configured. One high advisory (Symfony `FileBag` crafted multipart, CVE-2026-149603) bears directly on the Increment 2 photo upload. No update was made: dependency changes need developer approval. **Remediation assessed (2026-12-19, dry run only, nothing written)**: `composer update laravel/framework "symfony/*" guzzlehttp/guzzle nesbot/carbon --with-all-dependencies` resolves within the existing `composer.json` constraints to 25 patch or minor updates (lock file only; for example `laravel/framework` 13.48.0, Symfony 7.4.27, `guzzlehttp/guzzle` 8.8.1, `nesbot/carbon` 3.16.0). Checked against every advisory's affected range, the target versions leave 0 of the 40 advisories. **Applied 2026-12-19** (see "Dependency security remediation"): the audit now reports no advisories |
| `git diff --check`; whitespace of untracked files | passed | Executed: `git diff --check` exit 0 (LF-to-CRLF notices only; files are LF in the index and working tree); 121 untracked files with no trailing whitespace or CR |
| PHP syntax | passed | Executed: `php -l` on 127 new or changed PHP files, 0 failures |
| Route inventory | passed | Executed: `php artisan route:list --path=api/v1/coach` lists only `GET api/v1/coach` (contracts §1; the Increment 1 scope) |
| SC-013 developer acceptance of Increment 1 | passed | The project owner accepted the Increment 1 implementation on 2026-12-19 (owner's statement) |

### Interrupted MySQL run (recorded as failed)

Set 1, run 2 (2026-12-18, final code): **78 of 79 passed; one worker scenario failed with a worker timeout.** Session B
attributes it to machine sleep. Corroborated by the Windows System log: Kernel-Power event 42 "entering sleep" at
08:20:48 and Power-Troubleshooter event 1 "returned from a low power state" at 08:38:29, between the final code
change (08:15) and the last complete run (08:48 to 08:50). The harness deadlines are wall-clock (READY 90 s, LOCKED
15 s, waiters 20 s, completion 90 s), so a sleep longer than a deadline fails the scenario. The failing test name and
output of that run were not retained, so the attribution is consistent with the evidence but not proven per test.
Afterwards, with unchanged code: run 3 of set 1 and three consecutive complete runs of set 2 passed 79/79 (reported).
The previously intermittent purge-against-attach scenario passed 10 consecutive times (reported).

### Untested cases (never counted as passed)

- `CoachPhotoDirectoryTest::test_refuses_root_that_is_a_symlink`
- `CoachPhotoDirectoryTest::test_symlink_with_matching_name_is_not_listed_or_deleted`
- `CoachPhotoStoreTest::test_purge_refuses_a_symlink_at_the_photo_path_and_keeps_the_row`

Symbolic links cannot be created without elevation on this Windows workstation, and the OS restriction was not
bypassed. The equivalent junction cases ran and passed, including a junction as the root and junctions with matching
file names.

## Increment 1 closure review (2026-12-18 to 2026-12-19)

Scope: a targeted confirmation of Session B's account-first purge correction and the T045 and T046 checkpoint. It
follows the focused review of the B1 to B5 and M1 to M9 correction cycle (dispositions below) and is not a re-audit.

### Account-first purge (inspected)

| Property | Finding |
|---|---|
| Lock order | Inside its own transaction, `purgePhoto()` reads the owner's ID from the committed row (unlocked), calls `AccountLock::forUpdate($ownerId)`, then locks the photo row. Attach (`CoachPhotoReferences::attachStaged`) loads photos only by the locked account's user ID, and every operation that can reference a photo holds the same account lock, so a purge and an attach of the same photo serialize on the account row |
| Ownership revalidation | The photo row re-read under both locks must still have the locked owner (otherwise `LogicException`, not retried). A missing row is an idempotent success; a missing account with a surviving row throws and keeps the row |
| Caller boundaries | Callers: `CoachPhotoStore::purgeAfterCommit()` (finalize supersession and refusal), `CoachPhotoReferences::retire()` (both `DB::afterCommit()`), and `PruneCoachPhotos` passes 1 and 2 (after their own transaction commits). None holds a Coach lock or an open transaction in production; `CoachPhotoPurgeRetryTest` asserts this for each |
| Retry safety | `DB::transaction(…, 3)` retained. Each attempt repeats the owner lookup, both locks, the ownership, state and reference checks and the guarded file deletion. Only Laravel-classified concurrency errors are retried. Exhaustion keeps the `discarded` row; the prune treats the rethrown `QueryException` (a `RuntimeException`) as deferred and logs the public ID only |
| Capability-loss cleanup | Finalize records the refusal under the locks, discards and schedules the purge in the same transaction, and throws the 403 after commit. A `CoachException` thrown inside the transaction (account gone, reservation no longer pending) still rolls back with nothing changed |
| Existing assertions | Authorization re-checks, the `staged` requirement for attach, the reference checks, `RESTRICT` foreign keys and guarded deletion are unchanged. No existing test assertion was weakened (the only Feature 001 test change is additive) |
| Remaining deadlocks | The identified purge-against-attach cycle is removed. This is not a claim that no database deadlock can occur; the bounded retry stays, and a user request chosen as a victim returns the generic 500 with nothing written |

### Disposition of the earlier findings (2026-12-18 focused review, closed)

| Item | Disposition |
|---|---|
| B1 separate suite roots, exact markers | Resolved: `testing-sqlite` and `testing-mysql` sibling roots; exact, case-sensitive identity; a mismatched marker is never rewritten; the stale SQLite-root marker was removed by Session B |
| B2 confirmed lock contention | Resolved: `LOCKED` before contenders; server-confirmed waiters with no early finish; no shell; PID-scoped termination |
| B3 quickstart §3 scenarios | Resolved: 14 rows, now 25 worker scenarios with the two account-first purge scenarios |
| B4 guarded deletion | Resolved: `deleteFile()` checks immediately before `unlink()`; purge retry now directly tested |
| B5 records | Reconciled (tasks.md, this file, research, plan, quickstart) |
| M1 to M4, M6 to M9 | Resolved |
| M5 afterCommit comments | Resolved: `CoachPhotoStore` and the `CoachPhotoStoreTest` docblock are corrected, including the late-finalize coverage note (2026-12-19, with T022) |
| New 2026-12-18: finalize capability-loss discard rolled back | Resolved (above) |
| New 2026-12-18: purge retry untested | Resolved (`CoachPhotoPurgeRetryTest`) |

### Corrections made in this review

- `tests/Unit/Coach/CoachAccessTest.php` and `tests/Feature/Coach/CapabilityMatrixTest.php` (Session A files): the
  unused data-provider parameters were added to one test signature in each, removing the two PHPUnit warnings that
  made `composer test` exit 1. No assertion changed.
- Comments and documents only: `AccountLock` docblock; research R4, R10 and R16; plan (lock order, S4, S6, retry and
  recovery); quickstart §3; tasks.md; this file.
- A reviewer probe run from the scratchpad (never in the repository) resolved `CoachPhotoDirectory::forEnvironment()`
  after a test helper had switched the environment to `local`, and so created the development root
  `storage/app/coach-photos` with a marker for `:memory:`. That root held only the marker and was removed at once
  (it did not exist before and would have refused the real development database). The repository's tests avoid this
  by pinning the testing directory before any environment switch (`InteractsWithCoach`); the probe did not. The full
  suite did not create the root.

### Open items for acceptance

| # | Item | Owner |
|---|---|---|
| 1 | ~~T022 late-finalize test and `CoachPhotoStoreTest` docblock~~ | Closed 2026-12-19 (Session B) |
| 2 | ~~`composer audit` advisories (40)~~: resolved 2026-12-19 by the lock-only update; audit passes | Closed |
| 3 | ~~SC-013 developer acceptance~~: accepted by the owner 2026-12-19 | Closed |
| 4 | ~~MySQL suite re-run on the updated dependencies~~: 79/79, exit 0 (owner-run 2026-12-19); T046 checked | Closed |

### Limitations and deferred verification

- `Innodb_row_lock_current_waits` is server-wide; it cannot attribute waits to particular worker connections. The
  zero baseline and the no-early-finish check guard against unrelated activity. Per-connection attribution would need
  `performance_schema` privileges, which are deliberately withheld.
- Harness deadlines are wall-clock; machine sleep fails a run (recorded above). Runs must keep the machine awake.
- Symbolic-link cases are untested on this workstation (above). All evidence is from Windows 11 with PHP 8.3.30 and
  MySQL 8.4.3; Linux behavior of the junction and reparse-point checks is not exercised.
- Test helpers switch the environment to `local` in memory; a test that resolves the photo directory after such a
  switch without the pin would use the development root. The pin is a test convention, not an enforced guard.
- Late finalize after a prune retirement and capability loss at finalize are covered single-process only; no MySQL
  worker scenario exercises them.
- Production: the photo directory is refused outside `local` and `testing` until UD-8; no production storage, backup,
  monitoring, scheduled prune or real multi-server locking has been verified. Production readiness needs those
  decisions, and dependency audits must be repeated before any release (advisories appear continuously).
- `brightpath_dev` was not accessed by the reviewer. Session B reports it was never accessed or modified. Its
  protection is structural (forced `phpunit.mysql.xml` values, the isolation guard, grants limited to
  `brightpath_test`) and was not independently verified against the server.
- Browser-test infrastructure (AG-2) and Increment 2 are out of scope.

## Increment 2 — Functional Coach onboarding

Evidence below was **executed** by the implementation lead (2026-12-20) unless marked otherwise. **Status (2026-12-20)**:
Increment 2 is **closed**: all 21 tasks (T047 to T067) are checked. The owner-run MySQL suite (T053) passed, and the
project owner **accepted Increment 2**, including its documented limitations and deviations (SC-013, owner's
statement, 2026-12-20).

### AG-2 browser-test environment (T065)

| Check | Result |
|---|---|
| Database and account | `brightpath_browser_test` on `127.0.0.1:3306`, account `brightpath_browser_test` (`caching_sha2_password`), created by the owner. Credential files `backend/storage/app/browser-test/{app-key,db-password}` are git-ignored and were never displayed |
| Guarded preflight (`BrowserTestPreflightSeeder`) | passed: env `local`, `BRIGHTPATH_BROWSER_TEST`, config not cached, MySQL driver, live `DATABASE()` and `CURRENT_USER()` = `brightpath_browser_test`, `partial_revokes` OFF, `SHOW GRANTS` limited to USAGE plus the escaped `brightpath\_browser\_test` database, browser-test photo root. The first attempt failed closed (`mysql_native_password` plugin not loaded), and nothing was changed. The owner re-created the account |
| `-Reset` | passed: `migrate:fresh` (13 migrations) and `CoachStateFixtureSeeder` (8 fictional accounts on `@browser-test.example`) on `brightpath_browser_test` only. `brightpath_dev` was not accessed |
| `-Build` | passed: `next build` into `.next-browser-test` with `NEXT_PUBLIC_API_URL=http://127.0.0.1:8001`, 24 routes |
| `-Start` / `-Stop` | passed: backend `127.0.0.1:8001` and frontend `127.0.0.1:3001` started with process-only variables. PIDs and command lines were recorded, then re-verified before stopping. Ports 8001 and 3001 were confirmed free afterwards |
| `BrowserTestFixtureGuardTest` | passed: 7 tests, 24 assertions |

### Checks

| Evidence | Status | Notes |
|---|---|---|
| `composer test` (SQLite `:memory:`, isolation preflight passed) | passed | Final code: **1,108 tests, 1,105 passed, 3 skipped (the Increment 1 symlink cases), 8,300 assertions, exit 0** |
| `vendor/bin/pint --test`, `composer validate`, `composer audit` | passed | Exit 0. The audit reports no advisories |
| `npm run lint`, `npx tsc --noEmit` | passed | Exit 0. Lint required ignoring `.next-browser-test/**` (build output) |
| `npm run build` (TR-014) | passed | Standard `.next` build, 24 routes, exit 0. No dev server was running on port 3000 |
| `git diff --check` | passed | Exit 0 |
| Route inventory, CSRF, no-store, rate limits, ownership, restriction confidentiality, capability matrix for draft, photo and activation routes | passed | Inside `composer test` (extended `RouteInventoryTest`, `CoachCsrfTest`, `CoachNoStoreTest`, `CoachRateLimitTest`, `CoachOwnershipTest`, `RestrictionConfidentialityTest`, `CapabilityMatrixTest`) |
| Activation (`CoachActivationTest`, `DevelopmentActivationTest`) | passed | Covers success body, single event, draft removal, photo attachment, 403, 404, 409 and 422 paths, and atomic rollback on an injected failure. Development exception covers all four conditions, other environments, flag off, non-allowlisted and real-looking domains |
| `verify-coach.mjs` J1, J2, J3 (Increment 2 part), J5, J6, J8 against 127.0.0.1:3001/8001 (TR-015, TR-017 to TR-019, TR-023) | passed | **53 PASS, 3 INFO, 1 NOT RUN**, 281 s (run 2). Run 1 had 51/53: J6e and J8e failed on harness defects (row reading; missing wait), which were corrected in the harness only |
| J2b browser-controlled navigation (INFO, recorded per browser) | recorded | Chrome for Testing: reload and tab close raised `beforeunload`. Back and Forward showed no dialog and the unsaved input was lost. Recorded, not asserted (T066 category b) |
| J2d account deactivated mid-session | **untested** | Feature 001 has no deactivation action to trigger it |
| Feature 001 `verify-auth.mjs` on the same instances (TR-022) | passed | **115/115**. Change: `GET /api/v1/coach` allowed and excluded from H3 and H3c (supersession rows 2, 3, 5) |
| Feature 001 `verify-profile.mjs` on the same instances (TR-022) | passed | **21/21** after two harness corrections: M2 counts only `nav [aria-current="page"]` (the workspace switcher uses `aria-current="true"`, supersession row 5), and `navSample` takes a final sample after its loop (race with `forceNavigate`). No product assertion was weakened |
| Playwright MCP responsive pass (320, 375, 768, 1024, 1440 px) | passed | Onboarding wizard (`bt.notlisted`), interim Coach dashboard (`bt.ready`, Active) and interim status view (`bt.deactivated`). `scrollWidth` equal to the viewport width at every width. The only element past the edge was a decorative `aria-hidden` SVG clipped by `overflow:hidden`. Console: only the expected guest `401` on `/api/v1/auth/me`. Browser closed afterwards |
| Focused security review (security-reviewer subagent) | passed | No material findings. Not reviewed: production `php.ini` upload limits and cross-site resource policy (deployment matters) |
| T053 MySQL suite with Increment 2 changes (TR-013) | passed (owner-run) | PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml`: `OK (79 tests, 887 assertions)`, 03:34.364, 62.00 MB. Run by the project owner from a trusted terminal (AG-1). The test count is unchanged from Increment 1; assertions are 887 against 886. Reported by the owner, not re-executed by the agent |
| SC-013 developer acceptance of Increment 2 | passed | The project owner accepted Increment 2 on 2026-12-20, including its documented limitations and deviations (owner's statement) |

### Corrections made during Increment 2 verification

- A `413` response returned the PHP message and no `no-store` header. `bootstrap/app.php` now returns
  `{"message":"Content Too Large"}` with `Cache-Control: no-store, private` for every error response below 500, and for
  the generic 500.
- Process deviation: T052 (activation endpoint) was written before T051's tests, not test-first. The tests were added
  immediately after and cover the same scope (recorded under T052 in tasks.md).

### Limitations

- The browser-test database holds post-harness state. Run `-Reset` before the next harness run.
- `verify-auth.mjs` has the same `navSample` sampling pattern that was corrected in `verify-profile.mjs`. It passed
  and was left unchanged.
- At 768 px the header search placeholder is truncated next to the "Coming soon" badge (Feature 001 header, cosmetic).

## Increment 3 — Coach workspace and profile management

Evidence below was **executed** by the implementation lead (2026-12-21) unless marked otherwise. **Status
(2026-12-21)**: Increment 3 is **closed**: all 13 tasks (T068 to T080) are checked. The owner-run MySQL suite (AG-1)
passed, and the project owner **accepted Increment 3**, including its documented limitations and deviations (SC-013,
owner's statement, 2026-12-21).

### Checks

| Evidence | Status | Notes |
|---|---|---|
| `composer test` (SQLite `:memory:`, isolation preflight passed: config NOT CACHED, no `DB_*` variables, no `.env.testing`) | passed | **1,271 tests, 1,268 passed, 3 skipped (the Increment 1 symlink cases), 9,753 assertions, exit 0** |
| `vendor/bin/pint --test` | passed | Exit 0 |
| New endpoint tests: `CoachProfileTest` (53), `CoachPhotoLifecycleTest` (23), `CoachDashboardTest` (19) | passed | Inside `composer test`. TR-006, TR-007, TR-009 (profile path), TR-010, TR-027 and TR-030 for the profile and dashboard routes |
| Endpoint security set extended with `GET`/`PATCH /coach/profile` and `GET /coach/dashboard` (`RouteInventoryTest`, `CapabilityMatrixTest`, `CoachOwnershipTest`, `CoachCsrfTest`, `CoachNoStoreTest`, `CoachRateLimitTest`, `RestrictionConfidentialityTest`, `CoachNotFoundBodyTest`, `StaleRequestTest`, `CoachFieldValidationTest`) | passed | Inside `composer test`. Route inventory: 12 Coach routes; no lifecycle route yet (Increment 4) |
| `npm run lint`, `npx tsc --noEmit` | passed | Exit 0 (re-run after the focus correction below) |
| `npm run build` (TR-014) | passed | 25 routes including `/coach/profile`, exit 0. No dev server on port 3000 |
| `git diff --check`; untracked files checked separately for trailing whitespace | passed | Exit 0; 0 lines |
| Browser-test environment: `-Reset` (11 fictional accounts, including the new `bt.active`, `bt.paused` and `bt.editor` with photos stored through the real pipeline), `-Build`, `-Start`, `-Stop` | passed | Only `brightpath_browser_test`; `brightpath_dev` not accessed. `-Stop` stopped only the recorded PIDs; ports 8001 and 3001 free afterwards |
| `verify-coach.mjs` J1, J2, J3 (both parts), J4, J5 (both paths), J6 (none, draft, active, paused; deactivated and ineligible routed to `/coach/profile`), J8, J9, J10 (TR-015 to TR-021, TR-023; SC-001) | passed | Final run after the focus correction: **111/111 PASS, 7 INFO, 2 NOT RUN**, 699 s, on a fresh `-Reset`. The pre-correction run had 109/111 (J4j and the first J10 keyboard record: focus after Save) |
| J4 edit-permission revocation (developer-approved row) | passed (UI path) | Exercised with **simulated server responses** (CDP interception): a 403 on `PATCH /coach/profile`, and a `GET /coach` rewritten with `capabilities.edit_profile: false`. No route or Increment 3 fixture can revoke permission mid-session; the real server enforcement (restriction or eligibility loss committed first → 403, profile unchanged) is covered by `CoachProfileTest`. A real-restriction browser check follows with the restricted fixtures of T088 |
| J4 422 path | passed (UI path) | Simulated 422 response (client and server apply the same rules, so a real 422 cannot be provoked from the UI). The real 422 is covered by PHPUnit |
| INFO records | recorded | J2b(1 to 3) unchanged from Increment 2. J4p(b)(1): reload with unsaved edits requests `beforeunload`. J4p(b)(2): Back then Forward shows no dialog and the input is lost (D-TECH.11). J6k: a Paused Coach can edit the profile (`edit_profile` true). J4y(ii): the page view may stay stale until reload after the simulated revocation; the saved value after reload is asserted |
| NOT RUN | not run | J2d account deactivated mid-session (as Increment 2). An open unsaved-changes confirmation closing on a revocation signal: the confirmation is modal and the revocation signals arrive only from Save, which cannot be pressed while it is open |
| Feature 001 `verify-auth.mjs` and `verify-profile.mjs` on the same instances (TR-022) | passed | **115/115** and **21/21**, run before the focus correction. The correction touches only `CoachProfilePage.tsx` focus handling, so they were not repeated |
| Focused security review (security-reviewer subagent) | passed | No material findings: middleware chain and throttles, 404/403 order, capability re-check from locked rows, lock order, revision under lock, envelope and unknown keys, staged-photo attach and purge after commit, explicit allowlists (Suspended variant), fixture seeder guards. MySQL lock behaviour stays with the MySQL suite |
| T073 photo worker scenarios (AG-1) | passed (owner-run) | Part of the MySQL suite run below. No worker or harness code changed; the workers call `UpdateCoachProfile` directly, whose only change is the extracted `validateInput()` |
| T080 MySQL suite re-run (TR-013) | passed (owner-run) | PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml`: **79/79 tests**, 03:27.582, 62 MB, execution successful. Run by the project owner from a trusted terminal (AG-1). Reported by the owner, not re-executed by the agent; no assertion count was reported |
| SC-013 developer acceptance of Increment 3 | passed | The project owner accepted Increment 3 on 2026-12-21, including its documented limitations and deviations (owner's statement) |

### Corrections made during Increment 3 verification

- **Focus after Save (FR-051, ui-routes §6.1)**: after a successful Save, focus landed on `<body>` instead of Edit
  profile. The focus call ran in a frame callback that could fire before React committed the awaited Save's state
  update, while the modal was still open and the page inert. `CoachProfilePage.tsx` now moves focus in an effect after
  the editor has unmounted. Retested: J4 26/26, then the full run above.
- Harness: the J4y baseline record was corrected (harness defect only).

### Decisions and deviations

- `PATCH /coach/profile` in the `none` and `draft` states returns 404 "No Coach profile found." before validation, and
  other states without `EditProfile` return the generic 403 (contracts §0.3 steps 6 and 7).
- Over-length profile values return the strict-rule messages (for example "Use 5 to 80 characters for your
  headline."), not the draft path's "Keep your…" text. Contracts §4.2 applies the strict rules to every sent key; §9 does
  not separate the two cases. A one-line change in `UpdateCoachProfile` if the draft-style text is preferred.
- Process deviation: T068, T072 and T075 were written together with their implementations, not strictly test-first.
  They cover the same scope as the task text.
- Browser: the harnesses ran on headless Microsoft Edge (Chromium-based, `Edg/159`, fresh temporary profile), because
  Playwright's bundled Chromium did not expose a DevTools endpoint on this machine.
- Superseded harness entries (with notes in the record text): J3b now checks "no figure in the metric tiles, no ₱";
  J6e and J6f expect the redirect to `/coach/profile`; the "never `GET /coach/dashboard`" privacy check became a
  documented-paths check.
- The profile page does not show completeness (ui-routes §6 does not list it); the Dashboard reads it each time it
  opens. The interim Dashboard panels (Upcoming sessions, Booking requests, My Services) were removed as unlisted in
  ui-routes §5.

### Limitations

- The browser-test database holds post-harness state. Run `-Reset` before the next harness run.
- `--only` in `verify-coach.mjs` is a debugging aid: it splits on commas, so the journey named
  "J5 profile path, J9, J10" cannot be selected alone, and J9 aggregates pages scanned by other journeys.

## Increment 4 — Coach lifecycle and restrictions

Evidence below was **executed** by the implementation lead (2026-12-21) unless marked otherwise. **Status
(2026-12-21)**: Increment 4 is **closed**: all 9 tasks (T081 to T089) are checked. The owner-run MySQL suite (AG-1)
passed, and the project owner **accepted Increment 4**, including its documented limitations and deviations (SC-013,
owner's statement, 2026-12-21).

### Checks

| Evidence | Status | Notes |
|---|---|---|
| `composer test` (SQLite `:memory:`, isolation preflight passed: config NOT CACHED, no `DB_*` variables, no `.env.testing`) | passed | **1,425 tests, 1,422 passed, 3 skipped (the Increment 1 symlink cases), 13,019 assertions, exit 0** (after the correction below) |
| `vendor/bin/pint --test` | passed | Exit 0 |
| New and completed endpoint tests: `CoachLifecycleTest` (71), `CoachRestrictionTest` (34), `RestrictionConfidentialityTest` (6, all 16 routes), `CoachEligibilityChangeTest` (22, HTTP level: flag disabled, designation removed, non-local environment × Active, Paused, Deactivated), `CapabilityMatrixTest` (69, lifecycle cells for every state incl. none/draft with and without eligibility, suspended, ineligible, account not active) | passed | Inside `composer test`. TR-011, TR-012, TR-027 (complete), TR-029, TR-030; FR-079 to FR-092, FR-102, FR-103, FR-105 to FR-107; SC-010, SC-014, SC-016 (backend part) |
| Endpoint security set extended with the four lifecycle routes (`RouteInventoryTest` exactly 16 Coach routes, `CoachCsrfTest`, `CoachNoStoreTest`, `CoachRateLimitTest` (`coach-lifecycle` 10/min), `CoachOwnershipTest`, `StaleRequestTest` (stale Pause)) | passed | Inside `composer test`. No restriction, lift, audit or administrative route (FR-106, TR-028) |
| `npm run lint`, `npx tsc --noEmit` | passed | Exit 0 |
| `npm run build` (TR-014) | passed | Exit 0 |
| `git diff --check`; untracked files checked separately for trailing whitespace | passed | Exit 0; 0 lines |
| Browser-test environment: `-Reset` (20 fictional accounts: the Increment 4 fixtures Suspended over Active, Paused and Deactivated through `CoachRestrictionService`; eligibility lost while Paused; account not active; lifecycle, stale-Pause, deactivated-not-eligible and revocation accounts), `-Build`, `-Start`, `-Stop` | passed | Only `brightpath_browser_test`; `brightpath_dev` not accessed. The launcher allowlist was extended to match the fixture set (the seeder fails closed on drift). `-Stop` stopped only the recorded PIDs; ports 8001 and 3001 free afterwards |
| `verify-coach.mjs` J1 to J10 (J6 all states, J7, J2(d) and J4(d) real revocation) | passed | Full run: **148/149 PASS, 9 INFO, 2 NOT RUN**, 525 s. The one failure (J7d4) was a harness timing defect (below); after the correction, J7 re-run on a fresh `-Reset`: **all 16 J7 records and both J10 lifecycle viewport records PASS** (J9a to J9c in that subset report `covered: false` only because a subset does not scan the onboarding and dashboard pages, a documented `--only` limitation; they passed in the full run, which scanned the J7 pages) |
| J6 Suspended (×3 underlying statuses) | passed | Only the CR-1 allowlist on screen and in `GET /coach` and `GET /coach/profile`; no reason, category, actor, date, underlying status or `status_revision`; no Edit or lifecycle action; Dashboard and onboarding routed to `/coach/profile` (SC-016) |
| J4(d)/J2(d) real edit-permission revocation | passed | Replaces the Increment 3 simulated-only evidence: tab B deactivates, tab A's Save gets a real 403, the editor closes without the confirmation, the unsaved input is discarded and the page shows the read-only Deactivated mode |
| NOT RUN | not run | J2d account deactivated mid-session (no endpoint or fixture changes an account's status during a session; a non-active account is refused at sign-in in J6). An open unsaved-changes confirmation closing on a revocation signal (as Increment 3) |
| Feature 001 `verify-auth.mjs` and `verify-profile.mjs` on the same instances (TR-022) | passed | **115/115** and **21/21** |
| Focused security review | passed (lead review) | The new code is a thin controller and form request over the existing reviewed `ChangeParticipation` action: the capability comes from the route, never the body; no body or route parameter selects an account; no unlocked fast path, so restriction, stale token, eligibility and transition are decided from the locked rows in the contract's order; unknown keys rejected. No independent security-reviewer subagent was run for this increment |
| T089 MySQL suite with the lifecycle and restriction worker scenarios (AG-1, TR-013) | passed (owner-run) | PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml`: **79/79 tests, 887 assertions**, 03:27.622, 62 MB, exit 0. Includes `LifecycleConcurrencyTest` and `RestrictionConcurrencyTest`. Run by the project owner from a trusted terminal (AG-1). Reported by the owner, not re-executed by the agent |
| SC-013 developer acceptance of Increment 4 | passed | The project owner accepted Increment 4 on 2026-12-21, including its documented limitations and deviations (owner's statement) |

### Corrections made during Increment 4 verification

- `CapabilityMatrixTest`: a new test method took two arguments from a three-argument data provider, so PHPUnit raised
  warnings and `composer test` exited 1 although every test passed. The method now accepts the third argument. Re-run:
  exit 0.
- Harness J7d: the Edit-profile check ran 300 ms after the transition, before the profile reload that follows a state
  change; after Reactivate the button appears only when `GET /coach/profile` returns. The check now waits for it
  (harness defect only; no product change).

### Decisions and deviations

- Lifecycle routes for an account without a Coach profile (`none`, `draft`) return the generic 403, not 404, per the
  data-model §7 matrix and contracts §7 (the profile routes keep their 404).
- A malformed `status_revision` returns 422 before the locked checks (contracts §0.3 step 7), including for a Suspended
  Coach; the body reveals nothing.
- Lifecycle buttons are rendered only when the capability is granted (ui-routes §6.3); a Deactivated Coach without
  eligibility sees "Reactivation isn't available for your account right now." instead of a disabled button.
- Process: T084 and T086 tests were written with the controller in place (the action pre-existed from Increment 1).

### Limitations

- The browser-test database holds post-harness state. Run `-Reset` before the next harness run.
- Carried to Increment 5 (unchanged requirements): manual screen-reader and forced-colours checks of the lifecycle
  confirmations and the Suspended interface (T093); the full MySQL suite with every quickstart §3 worker scenario and
  the SC-003/SC-015 overlap evidence (T090); the full backend and frontend validation (T091); the full harness J1 to
  J10 and Feature 001 harnesses (T092); the remaining T094 to T097 closure tasks.

## Increment 5 — Verification, acceptance and closure

Evidence below was **executed** by the implementation lead (2026-12-21) unless marked otherwise. **Status
(2026-12-21)**: Increment 5 is **closed**: all 8 tasks (T090 to T097) are checked. T090 and T093 were performed by
the project owner and are recorded from the owner's report. The project owner **accepted Increment 5 and Feature 002**,
including the documented limitations and deviations (SC-013, owner's statement, 2026-12-21). The per-requirement
status is in [closure.md](closure.md).

### Checks

| Evidence | Status | Notes |
|---|---|---|
| T091 isolation preflight | passed | Config NOT CACHED; no `DB_*` variables; no `.env.testing`; `phpunit.xml` SQLite `:memory:` |
| T091 `composer test` | passed | **1,425 tests, 1,422 passed, 3 skipped (the Increment 1 symlink cases, untested), 13,019 assertions, exit 0**. Backend code is unchanged by Increment 5 |
| T091 `vendor/bin/pint --test`, `composer validate`, `composer audit`, `composer check-platform-reqs` | passed | Exit 0 each; audit: no advisories; PHP 8.3.30 and every required extension |
| T091 `npm run lint`, `npx tsc --noEmit`, `npm run build` (TR-014) | passed | Exit 0, before and again after the D1 correction (lint repeated after the harness edit) |
| T092 browser-test environment | passed | `-Reset` (20 fictional accounts, `brightpath_browser_test` only), `-Build` (after the D1 correction), `-Start`, `-Stop` (recorded PIDs only; ports 8001 and 3001 free afterwards). `brightpath_dev` not accessed |
| T092 `verify-coach.mjs` J1 to J10 (TR-015 to TR-021, TR-023) | passed | Final full run on a fresh `-Reset`, after the D1 correction: **150/150 PASS, 9 INFO, 2 NOT RUN**, 897 s, headless Edge `Edg/159`. Includes the new J1a2 (switcher marks Coach as current on onboarding). The first full run (137/138) aborted J2 on a harness selector made stale by D1 (below) |
| T092 KI-1 on Coach routes (TR-023, SC-011) | passed, no recurrence observed | J8a (5 repeats each, CPU 4×), J8c and J8d: guests, signed-out users and expired sessions reach `/login` with no Coach information painted. Absence in these runs does not resolve KI-1 (PR2-9 stays open) |
| T092 INFO records | recorded | J2b(1 to 3) and J4p(b)(1, 2): reload and tab close request `beforeunload`; Back then Forward show no dialog and lose the unsaved input (D-TECH.11, as before). J6k and J7: a Paused Coach can edit the profile. J6r: a non-active account is refused at sign-in. J4y(ii): the view may stay stale until reload after the simulated revocation |
| T092 NOT RUN | not run | J2d account deactivated mid-session (no endpoint or fixture changes an account's status during a session). An open unsaved-changes confirmation closing on a revocation signal (the confirmation is modal; the signals arrive only from Save) |
| T092 Feature 001 `verify-auth.mjs`, `verify-profile.mjs` (TR-022) | passed | **115/115** and **21/21** on the same instances, headless Edge, against the D1-corrected build |
| T094 closing security review (security-reviewer subagent, read-only) | passed | All 11 items pass with no findings: no route-model binding or `findOrFail`/`firstOrFail` on Coach routes; no query-builder writes; no Web Storage; no `dangerouslySetInnerHTML` or interpreted text; Coach pages are client components with static metadata only; activation off and allowlist empty in committed configuration, `browser-test.example` fixtures only; no new dependency (`composer.json`, `package.json`, `package-lock.json` unchanged; `composer.lock` only the approved 2026-12-19 security update); CORS, Sanctum, session and CSRF middleware unchanged; every Coach route `auth.no-store`; FR-012 and FR-099 diff searches clean (only the self-reported `certifications` text field, a read-only "not verified" identity row and a "does not verify your identity" disclaimer). Limitation: keyword searches; code read only |
| T095 baseline reconciliation (specification-reviewer subagent, verified by the lead) | passed after correction | See closure.md. One unrecorded deviation found and corrected (D1) |
| T093 manual screen reader and forced colours (TR-024, PR2-8) | passed (owner-performed) | The project owner performed the screen-reader check and the forced-colours check on onboarding, the profile editor and its confirmation, the lifecycle confirmations and the Suspended interface, with fictional browser-test accounts, per the provided instructions, and reported both as passed with no issues (owner's statement, 2026-12-21). No further observations were reported; none are recorded. The agent's emulated forced-colours attempt could not run (Playwright MCP Chromium blocked by Windows Application Control, 0x11C7). WCAG 2.2 AA is targeted, not claimed |
| T090 full MySQL suite with every quickstart §3 worker scenario (TR-013; SC-003, SC-015) | passed (owner-run; evidence inspected) | Run by the project owner from a trusted terminal (AG-1): PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml`, **79/79 tests, 887 assertions**, 03:39.036, 62 MB, exit 0 (owner's report; not re-executed by the agent). Evidence file inspected read-only: the run of 2026-12-21 23:32:09 to 23:35:38 +08:00 wrote 29 entries with 49 contenders; every scenario with contenders reached its expected server-reported waiter count (`Innodb_row_lock_current_waits`) before release (10 for ten activations, 1 to 3 elsewhere; 0 only for the two bootstrap self-checks without contenders); smallest margins 44.8 ms started before release and 6.6 ms finished after release; no non-positive value. All 14 quickstart §3 scenarios are present: ten activations; activation against discard; draft creation against activation; two draft saves with one revision; stale save against a replacement draft; two profile saves with different staged photos; finalize against a newer upload; purge against attach (discarded and staged; account-first serialization); Pause and Deactivate; two Resumes; stale Pause; stale Deactivate (accepted residual); restriction against an edit and against a Resume; account suspension against Coach writes and a draft save. Additional: two Reactivations, attach against a newer upload, restriction lock-wait and controls. SC-003 (MySQL part) and SC-015 overlap evidence: passed |
| `git diff --check`; untracked file whitespace | passed | Exit 0; `closure.md` 0 trailing-whitespace lines |

| AG-5 cleanup (T097) | not performed, by owner decision | The owner directed that `brightpath_test` and `brightpath_browser_test` and their accounts be **retained** for future isolated feature verification (2026-12-21). T097 makes AG-5 cleanup "only as the developer directs"; retention departs from the plan's Cleanup row expectation ("dropped by the developer at feature end") by the owner's decision. Neither database was dropped, reset or modified at closure; the browser-test photo root was not cleared. The accounts remain limited to their own databases |
| SC-013 developer acceptance of Increment 5 and Feature 002 | passed | The project owner accepted the Feature 002 implementation, verification results, documented limitations and deviations on 2026-12-21 (owner's statement) |

### Corrections made during Increment 5 verification

- **D1 (FR-075, US3 scenario 8)**: the workspace switcher marked Learner as current throughout Coach onboarding,
  the baseline gap the spec assigns to FR-075, with no recorded approval. `DashboardShell.tsx` now gives the switcher
  its own mode from the route (`/coach…` → Coach) while the onboarding sidebar keeps the Learner navigation with
  "Become a Coach". Harness: new record J1a2 asserts `Coach (current workspace)` on onboarding; J2a's switcher surface
  now matches the Coach link by prefix because its text carries the accessible "(current workspace)" suffix (the
  assertion is unchanged). Retested: lint, type check, build, full harness 150/150, Feature 001 harnesses.
- First T092 attempt used Playwright's bundled Chromium, which Windows Application Control blocks (harness error
  before any journey); rerun on headless Edge as in Increments 3 and 4.

### Limitations

- The browser-test database holds post-reset fixture state; run `-Reset` before the next harness or manual session.
- **Playwright MCP limitation (recorded, not fixed)**: Playwright MCP (CLAUDE.md §7) cannot launch on this workstation
  because Windows Application Control blocks its bundled Chromium (`chrome.dll`, 0x11C7). The repeatable harnesses
  use headless Edge and are unaffected. Resolving it (allowing that Chromium build, or pointing the MCP server at an
  installed browser through `.mcp.json`) needs a separate owner decision.
- T090 and T093 results are the owner's reports; the agent did not re-execute them.
- The test databases are retained (owner decision); their eventual removal is an owner action.
