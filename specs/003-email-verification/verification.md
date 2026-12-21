# Verification Record: Email Verification (Feature 003)

Evidence log per increment and gate (tasks.md). Every item is **untested** until evidence is recorded here. No token,
verification link, recipient address, password or other secret is ever recorded. "Tested code state" follows tasks.md
Notes (M3): the commit, the `git status --porcelain` file list and a SHA-256 fingerprint of the sorted
`path  sha256(file)` lines of the changed and untracked files relevant to the run (`backend/.env` and `storage/`
excluded).

Statuses: **Passed** · **Failed** · **Not run** (reason) · **Not applicable** · **Manual verification required** ·
**Untested**.

---

## Increment 1 — Backend verification and branded email

### T001 Preflight (2026-12-22)

| Check | Result |
|---|---|
| Branch | `003-email-verification`, tracking `origin/003-email-verification`, `0 0` ahead/behind after `git fetch origin` |
| Working tree at start | Clean (`git status --porcelain --untracked-files=all` empty) |
| Starting commit | `bde7aa178c39326283c49b1b68847b16ade62ff1` (accepted tasks.md and analysis remediation) |
| Active feature | `.specify/feature.json` → `specs/003-email-verification`; no `SPECIFY_*` variables |
| Config cache | `php artisan about`: Config **NOT CACHED** |
| Shell variables (names only) | No `DB_*`, no `MAIL_*`, no `BRIGHTPATH_*` variable present |
| `backend/.env.testing` | Absent |
| Checklists | `checklists/requirements.md` 16/16 checked |
| Extension hooks | `.specify/extensions.yml` absent; none dispatched |

### N3 disposition — test mail isolation established before any test ran

Analysis finding N3 required T008's mail isolation before the first automated test. Order actually followed: the
isolation changes below were made first; the first test executed was `TestMailIsolationTest` alone; the baseline suite
ran only after it passed.

| Safeguard | Where |
|---|---|
| `MAIL_MAILER=array` with `force="true"` | `backend/phpunit.xml`, `backend/phpunit.mysql.xml` |
| MySQL workers forced to `MAIL_MAILER=array` | `backend/tests/MySql/Support/WorkerHarness.php` (`childEnvironment()`) |
| Runtime guard before every test: no inherited shell `MAIL_*` variable (names only reported), `MAIL_MAILER`, `mail.default` and the array mailer's transport all `array`, resolved Symfony transport is `ArrayTransport` | `backend/tests/Support/MailIsolation.php`, called from `backend/tests/TestCase.php::setUp()` and `backend/tests/MySql/MySqlTestCase.php::setUp()` |
| Browser-test SMTP (T036, Increment 2) and the owner's `backend/.env` | Untouched; the array exception is limited to the testing environment by the transport allowlist (T008) |

| Run | Result |
|---|---|
| `php artisan test --filter=TestMailIsolationTest` (first test run of the increment) | **Passed** — 6 tests, 17 assertions |

### T001 Baseline (default suite, with the N3 guard in place)

| Command | Result |
|---|---|
| `php artisan test` | **Passed** — 1431 tests (1425 pre-existing + 6 isolation tests): 1428 passed, 3 skipped, 0 failed; 13036 assertions |

The 3 skips are pre-existing Feature 002 platform checks in `tests/Support/PhotoDirectoryFixtures.php` (symbolic link,
junction or read-only permission behaviour not available on this workstation).

### Implementation evidence (T002 to T020)

Test-first: each new test file was run before its implementation and failed for the expected reason (missing class,
table or route), except T013, whose route did not exist yet (all its requests would have answered 404/405). T009 was
delegated (`backend-developer`); its test failed first with the Mailable class missing.

| Task | Test file(s) | Result |
|---|---|---|
| T002 | `tests/Unit/EmailVerification/VerificationTokenTest.php` | Passed |
| T003 | `tests/Feature/EmailVerification/EmailVerificationSchemaTest.php` | Passed |
| T004 | `tests/Unit/EmailVerification/EmailVerificationStatusTest.php`, `tests/Feature/EmailVerification/EmailVerificationModelTest.php` | Passed |
| T005 | `EmailVerificationPruningTest.php` | Passed |
| T006 | `EmailVerificationEvidenceTest.php` | Passed |
| T007 | `VerificationLimitsTest.php` | Passed |
| T008 | `TestMailIsolationTest.php`, `TransportSafetyTest.php` | Passed |
| T009 | `VerificationEmailContentTest.php` (WCAG contrast computed in the test; no email-client rendering claim, PR3-9) | Passed |
| T010 | Exercised by T013 and T017 | Passed |
| T011, T012 | `IssueEmailVerificationTest.php` (one negative test per TC-5 condition) | Passed |
| T013, T014 | `ConfirmEmailVerificationTest.php` | Passed |
| T015, T016 | `RegistrationVerificationEmailTest.php`; `tests/Feature/Auth/RegistrationTest.php` extended (meta added to its exact-JSON assertion, per supersession F001 FR-051) | Passed |
| T017, T018 | `SendEmailVerificationTest.php`; `tests/Feature/Auth/RouteInventoryTest.php` extended (2 routes, chain test) | Passed |
| T019 | `VerificationPrivacyTest.php` | Passed |
| T020 | `tests/MySql/EmailVerificationConcurrencyTest.php` (11 scenarios), `tests/MySql/Support/verification-worker.php`; `WorkerHarness::useWorkerScript()` (default stays `coach-worker.php`) | **Not run** — owner-executed under AG-3 (T026). Linted (`php -l`) and Pint-clean only |

Implementation notes (no requirement change):

- `app/EmailVerification/PendingVerification.php` is an additional small value class (not in the plan's file list):
  it carries the raw token from reservation to hand-off and keeps it out of debug output, JSON and serialization.
- `VerificationTransport` decides on the configured `transport` of the default mailer (not its name); the log message
  is the tasks.md wording "Verification email not sent: mailer not allowed".
- The confirmation request has no failing validation rule: a malformed token must answer the generic `invalid` and
  only after the already-verified check (contracts §2 precedence).
- Contract §0 precedence lists 403 (account not active) before the route throttle's 429. As on every existing route,
  the framework's middleware priority runs the throttle before `account.active`, so a non-active account over its
  route limit sees 429 first. Pre-existing behaviour, already reported for Feature 002 (`RouteInventoryTest`); not
  changed here.
- T020 fixture note (from the lane): pending rows in the races are requested 30 s in the future so worker start-up
  cannot consume the 120 s finalize deadline; the deadline scenario uses a past row.

### T021 Increment 1 targeted checks (2026-12-22)

**Tested code state**: commit `bde7aa178c39326283c49b1b68847b16ade62ff1` plus the uncommitted changes listed by
`git status --porcelain` (15 modified, 39 untracked files at this gate); fingerprint over the 53 code and test files
(specs/ excluded) `b3f5de296c3ddc277fa8a05f21815b356c6a0ef3508303788372a23a48a8f90a`.

| Check | Result |
|---|---|
| `php artisan test --filter=EmailVerification` | **Passed** — 222 tests |
| `php artisan test tests/Feature/Auth` (via filter `Tests\Feature\Auth`) | **Passed** — 93 tests |
| `vendor/bin/pint --test` (whole backend) | **Passed** |
| `git diff --check` | **Passed** (no output) |
| Untracked files: trailing whitespace and final newline (39 files) | **Passed** |
| `phpunit.xml` and `phpunit.mysql.xml` force `MAIL_MAILER=array` | **Passed** (asserted by `TestMailIsolationTest`) |
| Response bodies against contracts/verification-api.md §1 to §3 | **Passed** — every 200, 409, 422, 429, 503 and 403 body asserted with exact JSON (or byte-identical content for `invalid`) in the send, confirm and registration tests; route throttles verified for 10/min and 30/min |
| MySQL concurrency suite | **Not run** — AG-3, owner (T026) |

### T022 independent security review (2026-12-22)

Reviewer: `security-reviewer` subagent, read-only, on the T021 code state. No critical or high findings.

| Severity | Finding | T023 disposition |
|---|---|---|
| Medium | A mailer `url` (e.g. `MAIL_URL=log://localhost`) or the legacy `mail.driver` replaces the transport after the allowlist check, so the link could reach the log transport | **Fixed**: `VerificationTransport` refuses when either is set. `TransportSafetyTest::test_configuration_that_overrides_the_transport_is_refused` (4 cases) failed before the fix and passes after (T023 below) |
| Low | On MySQL, the confirmation's locking read through the `token_hash` index could lock another account's row or a gap (narrow timing signal; lock-order deviation) | **Fixed**: non-locking id lookup scoped to the account, then a locking read by primary key that re-checks `user_id` and `token_hash`. Query-shape tests in `ConfirmEmailVerificationTest` (SQLite drops `FOR UPDATE`, so actual InnoDB locking rests on the owner-run MySQL suite, T026) |
| Info | Failed-confirmation limiter is check-then-hit; plain-text part prints the first name unescaped (correct for text/plain); `frontend_url` not validated | No change; `frontend_url` validation belongs to release prerequisite PR3-1 |

### Incident: one test message reached the owner's local Mailpit (2026-12-22)

While writing the T023 regression test, one data-set case (`mail.mailers.smtp.url = smtp://127.0.0.1:1025`) ran
before the fix existed and the code resolved a real SMTP transport. The owner's Mailpit was listening on
127.0.0.1:1025 and accepted **one** message: recipient `transport.check@example.test`, a fictional first name, and a
link holding a fixed non-functional fixture token (not valid for any account). No personal data, credentials or real
token. The two `log` cases wrote nothing (`LOG_CHANNEL=null` under PHPUnit; `storage/logs/laravel.log` unchanged).
Mailpit itself was not opened, read or operated; the message is left for the owner to delete.

**Unauthorized delivery**: one SMTP delivery to the owner's development Mailpit, which the brief placed out of bounds
("Do not access or modify the owner's Mailpit instance"). **Affected recipient**: the fictional
`transport.check@example.test`. **Exposure assessment**: no personal data, credentials or real token. The link's token
was a fixed test string that matches no `token_hash`, and the instance is a local, loopback SMTP listener. Its inbox
was observed bound to all interfaces (`:::8025`), so the message was reachable from the local network while it ran.

**Containment**: test runs stopped immediately; the owner was told and stopped Mailpit. Before any further test run, a
read-only `Get-NetTCPConnection` check confirmed no listener on 1025 or 8025; it was repeated before each run in the
recovery and after the last one. The agent never opened, read, cleared or started Mailpit. Removing the message is an
owner action (T025 instructions).

**Root cause**: the N3 guard checked only the mail state each test starts from. A test that reconfigured a mailer
inside its own body (here a mailer `url`) made Laravel resolve a real SMTP transport. A second, latent cause was
found during the recovery. The first correction blocked transports by name, and Laravel finds a transport's creator
with PHP's case-insensitive `method_exists`. So `SMTP`, `Smtp` or `send_mail` would still have reached the real SMTP or
sendmail creator. That first correction was replaced before any test ran with it.

**Corrective implementation** (test-only code, `autoload-dev`; nothing under `app/`, `bootstrap/`, `config/` or
`routes/` refers to it, which a test asserts):

- `Tests\Support\IsolatedMailManager` replaces the application's mail manager in every test application
  (`TestCase`, `MySqlTestCase`) and in both MySQL worker scripts (`verification-worker.php`, `coach-worker.php`).
- It is an exact allowlist in `createSymfonyTransport()`, the method every mailer, `url`, legacy `mail.driver`,
  `Mail::build()`, failover and round-robin member passes through. It builds only `array`, `log` (`LOG_CHANNEL=null`
  under PHPUnit), `failover` and `roundrobin`.
- Everything else, including smtp, sendmail, PHP `mail()`, provider APIs, unknown or case variants, and custom
  creators (`Mail::extend`) even under an allowlisted name, becomes `Tests\Support\NetworkBlockedTransport`. That
  transport refuses each message without opening a socket, starting a process or making an HTTP request.
- The deferred `MailServiceProvider` is loaded before the replacement, and `mailer` and `Markdown` are resolved and
  re-checked in setUp. A later resolution therefore cannot re-register the stock manager (re-review finding, below).
- In addition, `VerificationTransport` (application code) refuses a mailer `url` or legacy `mail.driver` (T022
  Medium).

**Limitations**: this is application-level isolation of Laravel's mail paths, not an operating-system network
sandbox. Test code that builds its own `MailManager` or Symfony transport, calls `mail()` or `fsockopen` directly,
installs a real transport with `setSymfonyTransport()`, re-registers the mail provider or points the log transport at a
networked log channel is not covered. The test suite contains none of these. Tests that need SMTP behaviour install an
in-memory transport (`useInMemorySmtp`).

### T023 recovery verification (2026-12-22, owner-authorized recovery)

**Tested code state**: commit `bde7aa178c39326283c49b1b68847b16ade62ff1` plus uncommitted changes (17 modified, 41
untracked); fingerprint over the 56 code and test files (specs/ excluded)
`f3ff26585432b9d3678add6a290c2a8134084362daf5ffcd337de5d26cf16e80`. Ports 1025 and 8025: no listener before every run
and after the last.

| Step | Check | Result |
|---|---|---|
| 1 | `php -l` on changed files; static inspection of the mail paths in `MailManager`, `MailServiceProvider`, the facade cache and the workers | **Passed**. Found the name-keyed bypass above and replaced it before running |
| 2 | `TestMailIsolationTest` only (resolution and in-memory checks; nothing sent) | **Passed**: 42 tests. Covers SMTP (incl. case variants), sendmail (incl. `send_mail`), PHP mail, provider transports, unknown or missing transport, `url`, `smtps` url, legacy `mail.driver`, failover and round-robin members, `Mail::build`, purge and `forgetMailers`, the facade, container and `mailer` binding, deferred-provider triggers (render, Markdown, `mailer`, `Mailer`), custom creators, the refusing transport, test-only placement. One test-code error on the first run (private member list read without reflection), fixed |
| 3 | `TransportSafetyTest` (Medium) | **Passed**: 74 tests |
| 4 | `ConfirmEmailVerificationTest` (Low; 1 new test) | **Passed**: 19 tests |
| 5 | `--filter=EmailVerification`; `--filter=Tests\Feature\Auth`; full default suite (the setup change reaches every test) | **Passed**: 258 and 93 at the pre-re-review state; full suite at the final state **1689 tests, 1686 passed, 3 skipped** (the pre-existing Feature 002 platform skips), 0 failed |
| 6 | `pint --test` (whole backend); `git diff --check`; untracked whitespace and final newline (41 files); contract bodies (exact-JSON tests, in the suite) | **Passed** |
| — | MySQL suite (T020, T026) | **Not run**: AG-3, owner |

**Independent security re-review** (`security-reviewer`, read-only, fresh, not relying on T022):

| Severity | Finding | Disposition |
|---|---|---|
| High | `MailServiceProvider` is deferred. Once the isolated manager was installed, a later first resolution of `mailer`, `Markdown` or the mail factory (e.g. rendering a mailable) could register the provider and drop the isolated instance | **Fixed** (load the provider before the replacement; resolve and re-check in setUp). Not reproducible here: the regression test passed before the fix too, so in this environment the provider was already loaded when tests started. The fix is defensive and was confirmed closed by a bounded re-check |
| Info I1 | A custom creator under an allowlisted name bypassed the allowlist | **Fixed** (blocked); test added |
| Info I2 to I5 | Networked log channel; application-level scope only; mailer caching after runtime config change (not reachable in production); SQLite does not prove InnoDB locks | Recorded as limitations above; locking proof is T026 |
| None | `VerificationTransport` allowlist; confirmation lookup: users lock first, one transaction, ownership, `email_hash` binding, superseded, consumed and expiry checks, no cross-account lock, consistent lock order with issue and finalize, serialized double confirmation | No material findings |

**Re-assessed evidence**: the T001 baseline and the T021 results were produced before the isolation and code
corrections and no longer describe the current code. They are superseded by the runs above at fingerprint `f3ff2658…`,
where every T002 to T019 test passed again within the full suite. The incident did not affect any earlier result (no
earlier test sent to a real transport; the delivering case was the T023 test itself).

### Increment 1 owner gates (T024 to T026)

Owner-reported evidence; the agent did not inspect the email, the inbox or the owner's terminal output.

**T024 (owner, 2026-12-22): Passed.**
- Official standalone Mailpit v1.35.1, Windows AMD64. The archive's SHA-256 matched the official GitHub release asset
  digest: `9d2c3cff5066130b4ec441a6d4e8bc53bc291ad9eaaab640ae120f912d708d27`.
- Executable `C:\Tools\Mailpit\1.35.1\mailpit.exe`; version and required options verified.
- No Windows Application Control restriction. The existing Laragon Mailpit installation was left unchanged.

**T025 (owner, 2026-12-22): smoke test passed; two confirmations outstanding.**
- Mailpit was started with `--smtp 127.0.0.1:1025 --listen 127.0.0.1:8025 --max 200 --allowed-hosts
  127.0.0.1,localhost --disable-version-check`.
- Listeners were `127.0.0.1:1025` and `127.0.0.1:8025` only, one owning process, no wildcard bindings.
- Effective Laravel configuration: local environment; smtp mailer at 127.0.0.1:1025; timeout 10; no `MAIL_URL`; no
  legacy driver; no SMTP credentials; sender "BrightPath" `no-reply@brightpath.test`.
- The owner confirmed all nine branded email checks: delivery, sender, recipient, subject, greeting, branding, button,
  expiry notice and plain-text part.
- Mailpit was then stopped, and the owner verified no listener on 1025 or 8025.
- **Not yet recorded**: explicit deletion of the smoke message, and the check that no inherited `MP_*` environment
  variables were set.
- Incident message: it was absent from this new instance. That does not establish deletion from the earlier Laragon
  instance.

**T026 run 1 (owner, 2026-12-22): Failed.**
- `php vendor/bin/phpunit -c phpunit.mysql.xml` on PHPUnit 12.5.45 and PHP 8.3.30: Tests 91, Assertions 1148,
  Failures 1, exit code 1, 04:15.542.
- Failing test: `Tests\MySql\CoachMigrationTest::test_rollback_drops_coach_tables_and_preserves_feature_001`, with
  "Coach table coach_photos must not exist after rollback" (`CoachMigrationTest.php:185`).
- No other failure or skip was reported, so the 11 Feature 003 concurrency scenarios (T020) did not fail in this run.
  T020 stays open until a fully passing run.

**T026 remediation (2026-12-22).**
- **Root cause, a stale test assumption, not a migration defect.** `MySqlTestCase` runs `migrate:fresh`, which records
  every migration in one batch.
- `migrate:rollback --step=N` rolls back the newest N migrations by batch, then by name descending
  (`DatabaseMigrationRepository::getMigrations`).
- The Feature 002 test hard-coded `--step 5` on the assumption that the coach migrations were the five newest. Feature
  003's `2026_12_22_100000_create_email_verifications_table` is now the newest.
- So five steps rolled back `email_verifications` and four coach migrations, and left `coach_photos`
  (`2026_12_11_100000`), the first table the test asserts.
- Feature 003's `down()` (`dropIfExists('email_verifications')`; its only foreign key references `users`) and the
  coach migrations are correct.
- **Correction**: `tests/MySql/CoachMigrationTest.php` now derives the rollback from the recorded migrations instead of
  a fixed count.
  - It asserts that the five named coach migrations ran consecutively, in order.
  - It rolls back to the boundary before the first of them, and asserts the rollback's exit code.
  - It asserts that exactly the pre-coach migrations remain recorded, and that later tables (`email_verifications`)
    are gone.
  - Every original assertion is unchanged: all seven coach tables dropped; the seven Feature 001 tables, the user row,
    and the `users` and `user_profiles` columns survive.
- **New test** `tests/Feature/EmailVerification/EmailVerificationMigrationRollbackTest.php` (SQLite):
  - Feature 003 is the newest migration and rolls back alone, keeping the coach and Feature 001 tables.
  - The derived coach boundary leaves exactly Feature 001.
  - A third test documents that five steps leave `coach_photos`, reproducing the run-1 failure.
- No other test depends on migration counts (searched).

| Check (remediated state) | Result |
|---|---|
| Ports 1025 and 8025 without listeners before the run | Confirmed |
| `php -l`, `pint --test` on both changed test files | **Passed** |
| `EmailVerificationMigrationRollbackTest` | **Passed**: 3 tests |
| `git diff --check` | **Passed** |
| Corrected `CoachMigrationTest` on MySQL | **Not run**: AG-3, owner (T026 run 2) |

**Tested code state**: commit `bde7aa178c39326283c49b1b68847b16ade62ff1` plus uncommitted changes (18 modified, 42
untracked); fingerprint over the 58 code and test files (specs/ excluded)
`ac67f82dabf9dc2c8fd2d4d8c6dacf3e9dc3c69e86779604f7cd5269630270f9`.

**Evidence impact**:
- Only test files changed: one MySQL-only test and one new SQLite test. No application, migration or
  isolation-safeguard code changed.
- The T023 recovery results at `f3ff2658…` therefore still describe all application code, and the default suite was
  not repeated.
- T026 run 1 remains the recorded result until run 2.

**T025 final confirmations (owner, 2026-12-22): Passed, with the limits stated.**
- **Smoke message**: not manually deleted before the original shutdown. After the owner restarted Mailpit v1.35.1 with
  the same loopback configuration, the inbox showed zero messages (owner-reviewed screenshot). The message was absent
  after the restart; no deletion is claimed.
- **Environment**: `Get-ChildItem Env:MP_*` returned nothing in the Mailpit PowerShell window, both before the restart
  and after the final shutdown. These checks do not independently prove the environment of the original startup.
  Listener checks at that startup had shown loopback-only bindings.
- **Shutdown**: Mailpit stopped with Ctrl+C; the owner verified no listener on 1025 or 8025.
- **Branded email**: all nine smoke-test checks were owner-confirmed. The agent did not inspect the email.
- **Incident message**: absent from the standalone inbox. Deletion from the earlier Laragon instance was not
  established.

**T026 run 2 (owner, 2026-12-22): Passed.**
- Run from `backend/` with the established Git Bash hidden-password procedure (password unset afterwards), after the
  configuration cache was cleared.
- PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml`: `OK (91 tests, 1187 assertions)`. 91 passed; 0 failures, errors
  and skipped; 04:27.446, 62.00 MB, exit code 0.
- **State correspondence**: the working-tree fingerprint, recomputed read-only after the owner's run, is still
  `ac67f82dabf9dc2c8fd2d4d8c6dacf3e9dc3c69e86779604f7cd5269630270f9` on commit `bde7aa1`. That is the remediated
  state handed over for run 2, so no file changed between remediation and reconciliation.
- **Inventory**: the `MySql` suite (`tests/MySql`) has 84 test methods; one data provider expands to 8 cases, giving
  91. So every test ran, including the 12 in `EmailVerificationConcurrencyTest` and the corrected `CoachMigrationTest`,
  and none was skipped.

**Migration rollback (run 2)**: the corrected `CoachMigrationTest::test_rollback_drops_coach_tables_and_preserves_feature_001`
passed on MySQL.
- **Feature 001**: tables, the user row and the columns survive.
- **Feature 002**: all seven coach tables are dropped at the derived boundary, and the five coach migrations ran in
  order.
- **Feature 003**: `email_verifications` is rolled back first and only the pre-coach migrations remain. Feature 003's
  stand-alone rollback is covered on SQLite (`EmailVerificationMigrationRollbackTest`).

**T020 scenario reconciliation (run 2).** Each test asserts its outcome individually. Every contended scenario also
passes the harness assertions (`ConcurrencyAssertions::contend`): MySQL reports the contenders waiting on the held
account lock, none finishes before the release, and every worker runs the mail isolation guard.

| Required scenario (T020; quickstart) | Test | Asserted outcome |
|---|---|---|
| Simultaneous sends (V7) | `test_concurrent_sends_produce_one_email_and_one_row` | 5 contenders: 1 sent, 4 rate-limited (retry_after ≥ 1), one row, one message, row `sent` |
| Limits under concurrency (V7) | `test_hourly_limit_holds_under_concurrency` | 4 prior rows + 3 contenders: 1 sent, 2 rate-limited, 5 rows; a further request refused |
| Out-of-order successful finalization (V19) | `test_out_of_order_successful_finalization_never_leaves_an_older_link_current`, `test_older_reservation_finalized_after_a_newer_one_is_failed` | Newer B `sent` and current; never older-sent with newer-failed; older A finalized later is `failed` with no hash |
| Duplicate finalization (V22) | `test_duplicate_finalization_sends_once`, `test_finalization_after_the_deadline_never_sends` | 3 duplicates: one row `sent`, hash kept; 2 duplicates past the deadline: both `unconfirmed`, row `failed` |
| Failed or ambiguous outcome keeps the earlier link (V19, V22) | `test_failed_newer_outcome_keeps_the_earlier_link` | B not accepted → `failed`, no hash, no `sent_at`; A still verifies; `email_verified_at` equals A's `consumed_at` |
| Confirmation racing a pending resend (V19) | `test_confirmation_racing_a_pending_resend_ends_in_a_consistent_state` | Exactly one of two consistent end states (confirm first, or resend first) |
| Concurrent and duplicate confirmations (V10) | `test_concurrent_duplicate_confirmations_verify_once` | 5 contenders: 1 `verified`, 4 `already_verified` (both 200 success, contracts §2); one consumed row; `email_verified_at` set once |
| A verified while B pending, then B finalizes (V21) | `test_pending_resend_finalized_after_verification_is_failed_and_changes_nothing` | B `already_verified` → `failed`, no hash, no `sent_at`; A consumed; `email_verified_at` unchanged |
| Deactivation during delivery (V22) | `test_deactivation_during_delivery_fails_the_reservation` | `inactive`; B `failed`, no hash, no `sent_at` |
| Finalize past the 120 s deadline (V22) | `test_finalization_after_the_deadline_never_sends` | As above |
| Unique `token_hash` | `test_token_hash_is_unique_and_null_is_repeatable` | Duplicate hash rejected by the unique index; NULL repeats |

HTTP status mapping for these outcomes is asserted by the SQLite controller tests: 200/429 send, 409
`already_verified`, 503 `unconfirmed`.

**Gap: quickstart V22 email change (not in T020's list).** V22 also names "change its stored email (test-only) while
B is in delivery".
- TC-5 condition 5 (email identity unchanged) is tested sequentially on SQLite
  (`IssueEmailVerificationTest::test_condition_5_the_email_identity_must_be_unchanged`).
- It is not exercised as a MySQL contention scenario; the worker has no change-email action.
- The finalize path re-reads the account under the same users-row lock for conditions 4 and 5. Condition 4
  (deactivation) is proven under contention.
- **Smallest closing action, if the owner wants it**:
  - Add a `change-email` worker action and one test mirroring the deactivation scenario.
  - Then the owner runs `php vendor/bin/phpunit -c phpunit.mysql.xml --filter EmailVerificationConcurrencyTest`.
  - This needs the owner's approval (test-only change).

### V22 email-change scenario (owner-approved test-only change, 2026-12-22)

The owner approved closing the gap above with a test-only change.

**Changes**:
- `tests/MySql/Support/verification-worker.php`: new `change-email {user_id, email}` action. It accepts only a fictional
  `@example.test` address, takes the account lock like `suspend-account`, and outputs `ok` only, never the address.
- `tests/MySql/EmailVerificationConcurrencyTest.php`: new
  `test_email_change_during_delivery_fails_the_reservation_and_invalidates_the_old_address_link`.
- No application code changed. No existing action, assertion or test changed.

**Scenario and assertions**:
- An earlier link A is `sent` for the original address.
- B is reserved through the real `IssueEmailVerification::reserve()`. The test asserts B is `pending`, has a token hash,
  and its `email_hash` equals the original address's hash.
- Contention: the holder keeps the account lock until MySQL reports B's `finalize` (accepted hand-off) waiting on it.
  The holder then changes the stored email under that lock and commits.
- Every other TC-5 condition is shown to hold: within the 120 s deadline, account active and unverified, no newer
  sent row. Condition 5, re-read under the account lock in `finalize`, therefore decides the outcome.
- Outcome:
  - `finalize` answers `unconfirmed`.
  - B is `failed`, with no `token_hash`, `sent_at` or `consumed_at`.
  - `email_verified_at` stays null.
  - Confirming with A afterwards gives the generic `invalid` (A is bound to the previous address); A is not consumed.
  - No usable link exists for the new address.
- Actual concurrency is established by the existing `ConcurrencyAssertions::contend()` checks, not by timing: MySQL
  reports the lock wait, the contender starts while the lock is held and finishes only after the release, and the
  holder's change step succeeds.

**Checks** (fingerprint over 58 code and test files, specs/ excluded:
`116f9b66ce17bcd93c13b169fbe2c7d4a411095200d9a8e462a9e4502f6db8e3`; ports 1025 and 8025 without listeners):

| Check | Result |
|---|---|
| `php -l` on both files | **Passed** |
| `pint --test tests/MySql` | **Passed** |
| `git diff --check`; whitespace and final newline of both files | **Passed** |
| Non-MySQL tests referencing the changed files | None (searched), so no default-suite run is needed |
| `EmailVerificationConcurrencyTest` on MySQL (13 tests) | **Not run**: AG-3, owner |

**Evidence impact**:
- The worker change adds one action; the existing actions, protocol and guards are unchanged.
- The owner's filtered rerun of the whole class re-executes all 12 earlier scenarios on this state, with the new one.
- T026 run 2 (91 tests) remains the record for the rest of the MySQL suite, whose files are unchanged.
- The SQLite evidence is unaffected.

**T026 run 3, V22 filtered (owner, 2026-12-22): Passed.**
- PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml --filter EmailVerificationConcurrencyTest`.
- `OK (13 tests, 327 assertions)`: 13 passed; 0 failures, errors and skipped; 00:37.244, 56.00 MB, exit code 0.
- The configuration cache was cleared first; the hidden-password procedure was used and the variable unset afterwards.
- **State correspondence**: the fingerprint, recomputed read-only after the run, is still
  `116f9b66ce17bcd93c13b169fbe2c7d4a411095200d9a8e462a9e4502f6db8e3` on `bde7aa1`, the state handed over for this run.
- **Count**: the class has 13 test methods and no data providers. So the 12 earlier scenarios and the new V22 test
  all ran and passed, including the new test's `contend()` lock-wait, start-before-release and finish-after-release
  assertions and its scenario assertions above.
- **V22 closed**: the email change during delivery is now proven under MySQL contention, alongside deactivation,
  deadline and duplicate finalization.

**Complementary MySQL coverage**:
- 92 distinct MySQL tests have passed across two owner executions, not in a single 92-test run.
- Run 2: the full suite, 91 tests at `ac67f82d…`.
- Run 3: the filtered class, 13 tests at `116f9b66…`, adding the one new test and re-running the 12 earlier scenarios.
- Between the two states only the verification worker (one new action) and the concurrency test class (one new test)
  changed. All other MySQL suite files are byte-identical, so run 2 remains valid for them.

### Increment 1 status (accepted by the owner, 2026-12-22)

- **Acceptance**: the owner explicitly accepted Feature 003 Increment 1 on 2026-12-22, subject to final reconciliation.
  The reconciliation found no material discrepancy.
- **Tasks**: T001 to T027 complete (27/27) with recorded evidence.
- **Mail isolation incident**: closed.
  - Containment verified; the corrective implementation independently re-reviewed (High fixed and re-checked); no
    further delivery.
  - Residual limitations as recorded above: application-level isolation only; Laragon instance deletion not
    established.
- **Open, outside Increment 1**:
  - Increment 2 (frontend and isolated browser verification, AG-4 not yet effective), Increment 3 (standard Coach
    activation), Increment 4.
  - Release prerequisites PR3-1 to PR3-9, PR-P1, F002 PR2-2 to PR2-10 and the F001 closure items.
  - Production release remains blocked.
