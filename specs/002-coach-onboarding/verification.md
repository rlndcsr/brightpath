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

All TR and SC evidence for this increment: **untested** (not started).

## Increment 3 — Coach workspace and profile management

All TR and SC evidence for this increment: **untested** (not started).

## Increment 4 — Coach lifecycle and restrictions

All TR and SC evidence for this increment: **untested** (not started).

## Increment 5 — Verification, acceptance and closure

| Item | Status |
|---|---|
| TR-001 to TR-031 | untested |
| SC-001 to SC-016 | untested |
