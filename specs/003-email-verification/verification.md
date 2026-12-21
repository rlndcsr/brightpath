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

## Increment 2 — Frontend verification and isolated browser verification

AG-4 effective for Increment 2 by the owner's brief (2026-12-22). AG-3 unchanged: no MySQL PHPUnit run by the agent.
The owner's Mailpit (1025/8025), `brightpath_dev` and `backend/.env` were not accessed.

### Preflight (2026-12-22)

- Branch `003-email-verification`, HEAD `6519830`, clean tree, `dev...origin` 0/0, no `SPECIFY_*` variables,
  `feature.json` → `specs/003-email-verification`, no extension hooks. Tasks 27/64.
- Found a stale Feature 002 browser-test environment (backend pid 3888 on 8001, frontend pid 28012 on 3001), verified
  launcher-owned (PIDs and command lines equal to `processes.json`); stopped with the launcher's `-Stop`.

### Implementation (T028 to T038)

- T028 `lib/api.ts`: `verificationApi.send()` / `confirm(token)` with typed outcomes; `RegisterResponse` with
  `meta.verification_email`.
- T029 to T035 (frontend-developer lane, lead-reviewed): `EmailVerificationPrompt`, `useCountdown`, `/verify-email`
  (`page.tsx` noindex + `no-referrer`, `VerifyEmailView`), `SignInForm` `onSignedIn`, the registration notice
  (`RegistrationNoticeProvider`, `SignUpForm`, `HomeView`), dashboard status, Coach Review "Email address".
- T036 launcher: test Mailpit lifecycle (`-MailpitPath` SHA-256 pinned to the owner-approved v1.35.1 binary,
  `-StopMailpit`, `-StartMailpit`), mail environment pinned to 127.0.0.1:1026 with null URL, scheme and credentials,
  `LOG_CHANNEL=stderr`, effective-config mail guard (verdict only), loopback/port/ownership checks, `MP_*` cleared,
  `--quiet` (no recipients in Mailpit logs), guarded Mailpit storage deletion.
- T037 `scripts/verify-email.mjs` (frontend-developer lane; completed and corrected by the lead).
- T038 the three Feature 001/002 harnesses refuse any endpoint other than 127.0.0.1:3001 / 127.0.0.1:8001
  (negative tests: `--base http://localhost:3000`, `--api http://127.0.0.1:8000`, a bare `--base`,
  `VERIFY_API_URL=http://localhost:8000` → exit 2, nothing started).

### Recorded deviations and interpretations

1. `AuthProvider.register` returns `{ account, verificationEmail }` (T033 said "AuthProvider itself unchanged"): the
   notice needs the 201 `meta` without a second request; no other caller.
2. 200% zoom (T037 H1 replaced per the owner's brief E.2): genuine browser zoom, a fresh Edge profile with
   `partition.default_zoom_level` = log(2)/log(1.2) and `--window-size=1280,900`, no `Emulation` override. Proven per
   run: outerWidth 1280, innerWidth 628, devicePixelRatio 2, visualViewport.scale 1; 100% control innerWidth 1256, dpr 1.
3. An already-verified account arriving with a token sees "Already verified" without a request; the token is kept so
   "Switch account" can still verify the link's owner.
4. The token is kept after expired, invalid, rate-limited and error outcomes (cleared on verified, already verified,
   403 and Cancel), so the user can switch account or retry without the email.
5. If the account becomes verified while an error view shows, the view switches to "Already verified".
6. Registration notice cooldown text is a snapshot; the live countdown is on the prompt's button.
7. `EmailVerificationPrompt` has an optional `idleLabel`; `HomeView` defers the one-time `take()` with
   `queueMicrotask` (React `set-state-in-effect` rule).
8. V3 Coach Review uses the fixture `bt.ready` (unverified, complete draft); it verifies that fixture, so the
   database is reset (`-Reset`) before `verify-coach.mjs`.

### T039 static checks

`npx tsc --noEmit` Passed · `npm run lint` Passed (0 problems, final state) · `npm run build` Passed
(`/verify-email` static).

### T040 AG-4 guard checks

- Refusals (nothing started): no action; two actions; `-StopMailpit` / `-StartMailpit` with no recorded environment;
  `-Start` without `-MailpitPath`; `-Start` with a non-approved binary (SHA-256 mismatch).
- With the environment running: `-StartMailpit` while the recorded Mailpit runs → refused; `-StopMailpit` with the
  record's PID pointed at another process (the test frontend) → refused ("different command line"); record restored
  byte-identical; all listeners unchanged.
- `-Reset` preflight passed (database identity, grants, uncached config) before `migrate:fresh` of
  `brightpath_browser_test` (needed: it lacked the Increment 1 `email_verifications` table).
- `-Start`: preflight passed; mail guard `MAIL-GUARD-OK` (SMTP 127.0.0.1:1026, no URL or legacy driver, no
  1025/8025, log channel stderr, frontend URL 127.0.0.1:3001); Mailpit on 127.0.0.1:1026 and 127.0.0.1:8026 only,
  owned by its PID; 1025/8025 not listening throughout.
- Note: an intended "no build" refusal case started the environment instead, because a Feature 002 build existed in
  `.next-browser-test`; all guards passed on that start, nothing was exercised, and it was stopped at once with `-Stop`.

### T041 browser verification (headless Edge 159 over CDP; isolated instances)

- Run 1 (full): 142/144 in 538 s. Journeys V1, V3, V4, V5, V6, V8 (both halves), V11, V16, V17, V18, V2 with M1
  (launcher `-StopMailpit` → port 1026 closed → 201 `unconfirmed` notice and 503 resend → `-StartMailpit` → older link
  A still verifies), states at 320, 768 and 1280 px (15 checks each) and at genuine 200% zoom (16), keyboard
  (Tab/Enter), focus to the outcome heading, status/alert announcements. SC-003 controlled automated timing 2.1 s
  (signed-out link → Verified; not a real-user usability measure).
- The two failures were harness defects (T042), not product defects.
- Regression on a freshly reset database: `verify-auth.mjs` 115/115, `verify-profile.mjs` 21/21, `verify-coach.mjs`
  150/150 (2 not run, unchanged Feature 002 items).
- Count-only scan (M2, brief E.1): `backend.out.log`, `backend.err.log`, `frontend.*.log`, `mailpit.*.log` of both
  environments and every harness output: verification links 0, `token=` 0, 43-character raw tokens 0, test recipients
  0, fixture passwords 0. No match printed.
- Test inbox: `verify-email.mjs` deleted every message it read (0 left). 5 messages from `verify-auth`/`verify-coach`
  registrations stayed in the isolated store, removed with it by `-Stop`.
- `-Stop` (PID and command line verified) after each environment: all processes stopped, ports 8001, 3001, 1026, 8026
  closed, `processes.json` and the Mailpit storage removed.

### T042 corrections

- Security review (independent, read-only): no Critical, High or Medium. Low fixed:
  - L1 `VerifyEmailView`: the cached Coach-draft flag is bound to the account id (no state of account A shown to B
    after "Switch account"); retested by V3 Coach Review ("Continue Coach onboarding" offered for the right account).
  - L2 launcher: a Mailpit that fails the listener check is stopped before the error (it was not yet recorded).
  - L3 launcher: storage deletion also refuses if `storage`, `storage/app` or `storage/app/browser-test` is a link or
    junction.
- Harness: V5 read the first confirm body after navigating away (Chromium discards it) → read it first; rerun: both
  responses 422 `invalid`, byte-identical. V4 counted Next.js prefetches of `/login` and pre-journey history as
  navigations → documents and journey history only; rerun passes (documents `/verify-email` only). V3 Coach Review
  added (previously not run); 7/7. Unused variable removed (lint).
- Retests: V4 + V5 22/22 → V4 12/12 → V3 Coach Review 13/13 (each with the V18 checks).

### Tested code state (SHA-256, first 16 hex)

| File | Fingerprint |
|---|---|
| backend/scripts/browser-test-backend.ps1 | 9d6315114bc591f3 |
| frontend/scripts/verify-auth.mjs | 617ac5cd167034a9 |
| frontend/scripts/verify-coach.mjs | d1c58f9522cf3bcf |
| frontend/scripts/verify-profile.mjs | fa4b42c10eb229f9 |
| frontend/scripts/verify-email.mjs | bca2fd942cceabb1 (only an unused variable removed after the last run) |
| frontend/src/app/layout.tsx | 50223986e1dabbfd |
| frontend/src/app/(site)/verify-email/page.tsx | bebc94d406ad1a76 |
| frontend/src/components/auth/AuthProvider.tsx | c0064f552a292d76 |
| frontend/src/components/auth/SignInForm.tsx | 999243b719dc5c35 |
| frontend/src/components/auth/SignUpForm.tsx | 4074ac5e7c806937 |
| frontend/src/components/coach/CoachOnboarding.tsx | 7584756d24d9fbc3 |
| frontend/src/components/dashboard/DashboardView.tsx | 77f67e4ede4a5f2d |
| frontend/src/components/dashboard/HomeView.tsx | 185ecefb05caf1e6 |
| frontend/src/components/notices/RegistrationNoticeProvider.tsx | fb395d5cd5d323a4 |
| frontend/src/components/verification/EmailVerificationPrompt.tsx | d49e9a9533e240c7 |
| frontend/src/components/verification/VerifyEmailView.tsx | 5baf9b953ef78e4d |
| frontend/src/components/verification/useCountdown.ts | c844b0b107cc33fb |

### Limitations

- Headless Edge only (Playwright MCP blocked by Windows Application Control); no screen-reader run; WCAG 2.2 AA is
  not claimed — keyboard, focus, announcements, 320 px reflow and genuine 200% zoom were checked automatically.
- No real-mailbox or external delivery tested (isolated Mailpit only); V7, V9, V10, V19, V21, V22 are backend suites.
- ~~Not re-run after the security fixes: the full `verify-email.mjs` pass; the changes were retested through the
  affected journeys (L1 by V3 Coach Review; L2/L3 by every later launcher start, stop and refusal).~~ **Corrected in
  the reconciliation below:** the L1, L2 and L3 fixes predate the `-Build` and both environment starts, so run 1 and
  every later run already exercised the corrected code.

### Increment 2 status

T028 to T042 complete (42/64). **T043 open: awaiting the owner's explicit acceptance.** T044 and Increment 3 not
started. Production release remains blocked.

### Increment 2 evidence reconciliation (owner request, 2026-12-22)

**A. Browser evidence (complementary runs; no single 144/144 run occurred)**

| Run | Harness state | Scope | Result |
|---|---|---|---|
| 1 | original | full | 142/144; 2 not run (V1 Coach notices; V3 Coach Review) |
| 2 | V4 + V5 fixes | `--only V4,V5` | 21/22 (V5 passes; V4 still counted pre-journey history) |
| 3 | V4 history scoped | `--only V4` | 12/12 |
| 4 | V3 Review added | `--only "V3 Review"` | 5/7 (harness: clicked the Home Coach card before it loaded) |
| 5 | card wait added | `--only "V3 Review"` | 13/13 (7 Review + 6 V18) |
| 6 | FR-021/L1 step added (`f4a0e81cbc26cb06`) | `--only "FR-021 L1"` | 19/19; 2 not run (expired, account not active) |

- Run 1 failures: "V4: no /login navigation and no query string carrying a token" (the check counted Next.js RSC
  prefetches of `/login` from the header link; documents navigated: `/verify-email` only) and "V5: the confirm
  response for the other account's token is identical to an unknown well-formed token" (the first response body was
  read after navigating away, which Chromium discards; compared against an empty string).
- Reconciled: the 142 run-1 passes, V5 from run 2 (both 422 `invalid`, byte-identical) and V4 from run 3 (corrected
  criterion: document navigations and journey history) give valid passing evidence for all 144 original checks, from
  complementary runs.
- Separately: V2 (Mailpit outage, M1) and V8 are within run 1's 144, not additional. V3 Coach Review (7 checks, run 5)
  and the FR-021/L1 checks (13 + 6 V18, run 6) are additional. V1 "Coach notices unaffected" stays not run in this
  harness (covered by `verify-coach.mjs` 150/150).
- TR-011 gap found during reconciliation: run 1 did not exercise, or report as not run, the FR-021 outcomes already
  verified, unexpected error and rate-limited. Run 6 covers them: a stale tab's confirm returns 200
  `already_verified` and shows "Already verified" (announced, focus on heading); reopening the link while verified
  sends no request; a network-failed confirm shows "We couldn't verify your email" and Retry verifies; ten failed
  confirms (422) then 429 `too_many_attempts` show "Too many attempts" with a countdown. Expired (needs the 60-minute
  lifetime) and account not active (no mid-session status change) are reported as not run; the backend suites cover
  them (V9, account status tests).
- Security corrections and the tested build: build `.next-browser-test` written 04:22:39, after the last application
  source change (`VerifyEmailView.tsx`, L1, 04:20:22); launcher L2/L3 changed 04:22:20; environment starts 05:09,
  05:23 and the run-6 start. All browser evidence (runs 1 to 6) therefore exercised the corrected application and
  launcher; no check needed a rerun because of the security fixes.

**B. Security findings L1 to L3**

| | Root cause | Correction | Post-correction evidence | Independent re-review |
|---|---|---|---|---|
| L1 | `coachDraft` cached once per page instance, not per account | flag stored with its `userId`; refetched when the account changes | Run 6: verified P with bt.draft's link → no Coach offer; Switch account → bt.draft verified → "Continue Coach onboarding" offered (designed to fail with the old code; not executed against it); run 5 Coach Review | Not requested (Low, small fix; CLAUDE.md §10) |
| L2 | Mailpit recorded only after its listener check; a failing check left it running unrecorded | `Wait-MailpitListeners` in try/catch, the just-started PID stopped before rethrow | Code inspection; the success path ran on 3 starts and 1 restart. The failure path was not induced (needs a listener timeout or non-loopback bind) | Not requested |
| L3 | Reparse-point check only on `mailpit\`, not its parents | `storage`, `storage\app`, `storage\app\browser-test` refused if reparse points (all plain directories, verified) | Storage removal succeeded on 4 `-Stop`s; the refusal path was not induced (would require creating a junction in the repository) | Not requested |

Residual: the L2 and L3 refusal paths are verified by inspection only. Smallest further action, if wanted: a
read-only `security-reviewer` re-check of the two launcher hunks (no environment needed).

**C. Unplanned start (T040 refusal case "Start no build") — preserved**

- The launcher's `-Start` requires only that `frontend/.next-browser-test/BUILD_ID` exists; it does not establish
  that the build is current. The case was designed on the wrong premise that no build existed; a Feature 002 build
  did, so the guards ran, all passed, and the environment started (Mailpit, backend, frontend on the old frontend).
- No approved requirement demands build freshness: R16 / quickstart define the documented order `-Reset`, `-Build`,
  `-Start`, and Feature 002 the same; no violation.
- No evidence came from the stale build: that environment was stopped with `-Stop` without any harness, browser or
  mail traffic; `-Build` (04:22:39) then rebuilt from the final sources, and every recorded run (runs 1 to 6 and the
  regression harnesses) started afterwards, from that build (BUILD_ID time re-checked at the run-6 start).
- Disposition: addressed by the documented usage (always `-Build` before `-Start`) and the provenance recorded here.
  No launcher change proposed; a freshness check would be a new design decision for the owner.

**D. Final cleanup (read-only, after run 6)**

Ports 3001, 8001, 1026, 8026, 1025, 8025: no listeners. No launcher, harness or `mailpit.exe` process running; no
temporary browser profile left; `processes.json` and the Mailpit storage removed. Every `Stop-Process` came from
`-Stop`/`-StopMailpit` after PID, command-line (and for Mailpit executable) verification; outputs name only recorded
PIDs. Storage `storage/app/browser-test` holds only the AG-2 files, `coach-photos` and the launcher logs (git-ignored).
Change set: 14 modified and 6 new source, script and spec files; no log, database, browser artifact, `.env`, key or
password file (`git check-ignore` confirms the state files, `.next-browser-test` and `backend/.env`). The only
credential-like strings are the committed Feature 002 fixture value and the launcher's file read of `db-password`.
`brightpath_browser_test` is left with run-6 data: run `-Reset` before the next `verify-coach.mjs`.

**E. Backend and accessibility**

- Backend since `6519830`: only `backend/scripts/browser-test-backend.ps1` (not loaded by PHPUnit or the MySQL
  suite); no application, migration, test or MySQL worker change, so Increment 1's MySQL evidence stands.
- FR-042 / TR-011 (mandatory): 320 px upward, keyboard operation, focus management and announced status changes are
  covered by runs 1, 5 and 6. Manual screen-reader and forced-colours verification is PR3-5, a release prerequisite
  (open), not an Increment 2 acceptance check. WCAG 2.2 AA conformance is not claimed.

Fingerprint update: `frontend/scripts/verify-email.mjs` `f4a0e81cbc26cb06` (run 6). All other fingerprints in the
table above are unchanged.

### Final focused security review of L2 and L3 (owner-requested, 2026-12-22)

Independent `security-reviewer`, read-only, scope limited to the two launcher corrections and the surrounding guards
(`Start-TestMailpit`, `Wait-MailpitListeners`, `Assert-RecordedMailpit`, `Assert-MailpitDirectory`,
`Remove-MailpitDirectory`, the `-Start`, `-StartMailpit`, `-StopMailpit` and `-Stop` blocks; diff against `6519830`).
No environment, process, database or storage operation. **Verdict: no material (medium or higher) unresolved concern.**

- **L2 — resolved, informational residual.** Every refusal in `Wait-MailpitListeners` throws; the catch stops only the
  process this invocation started (`Start-Process -PassThru` object; its open handle prevents PID reuse in that
  window) and rethrows the original error (`Stop-Process -ErrorAction SilentlyContinue` cannot mask it); nothing is
  recorded or continued. On `-StartMailpit` failure the old record stays `stopped` and `-Stop` skips it. Residual
  (informational, introduced): if that `Stop-Process` itself failed, the Mailpit would keep running unrecorded without a
  warning; still fail-closed (the next `-Start` refuses the busy ports). Optional improvement offered (stop through the
  handle with a warning); **not applied** — no launcher changes were authorized at closure.
- **L3 — resolved.** The target and `storage`, `storage\app`, `storage\app\browser-test` are refused as reparse points;
  children must be plain files matching `^mailpit\.db(-wal|-shm|-journal)?$`; the only recursive delete is the fixed
  `$MailpitDir` after these checks; a missing parent throws (refusal). Directories above `$BackendDir` are not checked,
  acceptable because the path derives from the script's own location. Residual (informational, pre-existing): a
  check-to-delete window exploitable only by a same-user process that could delete the files anyway.
- Existing storage and process-ownership safeguards are unchanged (only checks were added).
- **Evidence type:** code inspection only for the L2 failure path and every L3 refusal path — none was induced at
  runtime, and none is claimed as runtime-tested. Runtime evidence covers the success paths only (3 environment starts,
  one `-StopMailpit`/`-StartMailpit` cycle, 4 storage removals by `-Stop`).

### Increment 2 closure (owner acceptance, 2026-12-22)

- **Acceptance**: the owner explicitly accepted Feature 003 Increment 2 on 2026-12-22, conditional on the focused
  security review finding no material unresolved concern; the condition is met (above). Accepted with it: the
  implementation approach, the eight recorded deviations, the complementary browser evidence (no single 144/144 run),
  the stale-build limitation (documented `-Build` before `-Start`; no launcher change) and the recorded accessibility
  and browser coverage limitations (PR3-5 open; WCAG 2.2 AA not claimed).
- **Not required by the owner**: an additional full browser regression and the owner MySQL PHPUnit run (no backend
  application, migration or test change since `6519830`).
- **Tasks**: Increment 2 16/16 (T028 to T043); Feature 003 43/64. T044 and Increment 3 not started.
- **Final fingerprints**: unchanged since the reconciliation — the table above, with `frontend/scripts/verify-email.mjs`
  `f4a0e81cbc26cb06`.
- **Open**: Increments 3 and 4; release prerequisites PR3-1 to PR3-9, PR-P1, F002 PR2-2 to PR2-10 and the F001 closure
  items. `brightpath_browser_test` holds run-6 data (`-Reset` before the next `verify-coach.mjs`). Production release
  remains blocked.

---

## Increment 3: Standard Coach activation (T044 to T053)

Pre-flight (read-only, 2026-12-22): branch `003-email-verification`, HEAD `fa56eea`, clean tree, divergence 0/0, no
`SPECIFY_*` variables, `feature.json` → `specs/003-email-verification`, `checklists/requirements.md` 16/16, config
not cached, no `DB_*`/`MAIL_*` shell variables, no `.env.testing`, ports 3001, 8001, 1026, 8026, 1025, 8025 free.

### Implementation (T044 to T049)

- **T045, T046**: `ActivationBasis::LocalStandard = 'local_standard'` (fits the existing `string(16)` columns; no
  migration). `brightpath.local_standard_coach_activation` from `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION` (default
  false; `.env.example` false; forced false in `phpunit.xml` and `phpunit.mysql.xml`). `CoachEligibility` gains
  `meetsStandardRules()` (active account and `EmailVerificationEvidence::holds()`, the current-email evidence) and
  `localStandardPathSatisfied()` (environment exactly `local`, setting exactly `true`, then the standard rules; the
  safeguard is checked first, so no evidence query runs while it is closed). `activationBasisFor()` order: production
  (still false) → development (fictional) → local_standard; `isEligible()` maps `LocalStandard` to its own path only.
  `ActivateCoach`, `CoachAccess` and `LockedCoach` are unchanged (FR-061: no second activation path).
- **T044 tests (written first; red run 115 tests, 82 passed, failures as expected)**: `CoachEligibilityTest` (now
  `RefreshDatabase`, since the evidence reads the database), new `LocalStandardActivationTest`, and additions to
  `ActivationBasisTest`, `CoachEligibilityChangeTest`, `DevelopmentActivationConfigTest`; helpers in
  `InteractsWithCoach`. Covered: activation through the real confirm endpoint then explicit Activate (201, one profile,
  basis `local_standard` on profile and event, never in responses, immutable, duplicate 409); fictional precedence;
  setting off, unverified, timestamp without evidence, former-address evidence, inactive status, unauthenticated,
  invalid draft, existing profile; non-local environments (`testing`, `staging`, `production`, `Local`, `local `) and
  non-boolean setting values; draft and draft photo kept on denial; workspace and lifecycle while eligible; eligibility
  loss (setting, environment, evidence) withholds capabilities without status change or events, restoration resumes
  nothing; restriction precedence; per-basis continuing eligibility in both directions.
- **T047**: `tests/MySql/LocalStandardActivationConcurrencyTest.php` (2 tests: two concurrent activations → one 201, one
  409, one profile, one `activated` event, basis `local_standard`; setting off → both 403, draft kept, no event).
  `coach-worker.php` gains an opt-in `local_standard` setup (environment `local` and the setting, in memory). Not run by
  the agent (AG-3, T051).
- **T048**: `StatusPanel.tsx` unchanged (Activate already follows `activation.available`; the status refreshes when the
  shell mounts). `CoachOnboarding.tsx` `EmailStatus`: one sentence shown only while the email is unverified and
  activation is unavailable (US6-3, FR-036): "A verified email address is one of the requirements for Coach activation.
  Verifying it doesn't make activation available on its own." No promise of automatic activation.
- **T049**: launcher `-Start -StandardActivation` (process-only setting `true`; otherwise pinned `false`, so
  `backend/.env` cannot enable it; refused with any other action; the effective-config guard checks the value) and a
  read-only `-ActivationBasisReport` (preflight guard, then grouped counts per basis only). `verify-email.mjs`:
  `--standard-activation on|off` and the step "Coach V13 V14" (V13 with the switch; V14 unverified with the switch;
  V14 setting off without it).

**Deviations (routine, within scope)**: `CoachEnumsTest` basis value set updated to the three values (FR-050
supersedes F002 FR-085/FR-104 for this enum); the unit eligibility test now uses `RefreshDatabase`; the
`-ActivationBasisReport` action was added so the browser run can confirm the recorded basis without exposing it to
users; the T048 copy sentence above.

### T050 targeted checks (isolation confirmed: config NOT CACHED, no `DB_*`/`MAIL_*`, no `.env.testing`)

| Check | Result |
|---|---|
| `php artisan test --filter=Coach` | **Passed**: 1299 tests, 1296 passed, 3 skipped (the pre-existing Feature 002 platform skips), 12553 assertions |
| `php artisan test --filter=EmailVerification` | **Passed**: 266/266, 1756 assertions |
| `vendor/bin/pint --test` | **Passed** |
| `npm run lint`; `npx tsc --noEmit`; `npm run build` | **Passed** |
| `git diff --check`; untracked files (CRLF, no trailing whitespace, final newline) | **Passed** |
| Independent security review (security-reviewer, read-only) | **No material findings**. One Low note: `(bool) env()` turns a non-boolean string such as `off` into true; limited to `APP_ENV=local` with current-email evidence; the same pattern as the two Feature 002 flags. Not changed: an owner choice (optional `FILTER_VALIDATE_BOOL` for all three flags) |

### T052 browser regression (AG-4; headless Edge 159 over CDP)

Sequence: `-Reset` (20 fixture accounts) → `-Build` (`BUILD_ID` 06:23:42, after the newest `frontend/src` change at
06:19:45, so the build matches the code under test) → `-Start` (guard: standard activation **off**) → runs →
`-Stop` → `-Start -StandardActivation` (guard: **ENABLED**) → runs → `-Stop`. Every stop re-verified the recorded PIDs
and command lines; afterwards no listener on 8001, 3001, 1026, 8026, 1025 or 8025. Owner Mailpit not started or
contacted; development database and personal accounts not accessed.

| Run | Result |
|---|---|
| `verify-coach.mjs` (V15, switch off; fictional pathway unchanged) | **Passed**: 150/150, 9 INFO, 2 not run (the known by-design J4 entries) |
| `verify-email.mjs --only "Coach V13 V14" --standard-activation off` (V14 setting off: verified non-designated account; Activate disabled with the note; nothing sent; direct POST 403; draft kept, no profile) | **Passed**: 14/14, 1 not run |
| Same, `--standard-activation on`, first run | **22/23**: harness defect — the 1280 px layout check counted the verification page's controls (0 on Review); no horizontal overflow (1265 ≤ 1280). Fixed (`minControls` 0) |
| Same, rerun after the harness fix (V13: verify by link, draft, Review enabled, one POST 201, dashboard, no basis in `/coach`, repeat 409; V14 unverified with the switch: requirement sentence and send action shown, 403, draft kept) | **Passed**: 23/23, 1 not run |
| `-ActivationBasisReport` after the runs | profiles development 15 (14 fixtures + 1 `verify-coach`), local_standard 2 (both V13 runs); `activated` events development 1, local_standard 2. The setting-off and unverified runs created nothing |
| Count-only log scan (6 launcher logs of the second start; 4 harness logs) | **Passed**: links, `token=`, 43-character tokens, test recipients, 1025/8025, passwords all 0. Shared `storage/logs/laravel.log` last written 2026-12-21 (untouched) |

**Not run**: V14 non-local with both settings on in the browser (the isolated environment is always `local`; covered
by `LocalStandardActivationTest` and `CoachEligibilityTest`). **Historical limitation (kept)**: the launcher logs of the first start (`verify-coach.mjs` V15 and
V14 setting off) were replaced by the second start before they were inspected; they were never scanned (the scan above covers
the second start only). Replacement evidence: "Pre-T051 remediation" below. Playwright MCP not used (WDAC limitation).

### Tested code state (T050 to T052)

HEAD `fa56eea0520f4f09a1383c3c44d5d06fbba70c2e`; 16 modified and 2 untracked files (specs/ excluded). Fingerprint
(SHA-256 of the sorted `path  sha256` lines): `caf9b65792c95272f4118f3cdd42e56aaa4ec8f904852ab4f75c3ff783a773e1`.

| File | SHA-256 (first 16 hex) |
|---|---|
| `backend/.env.example` | `5982c6503a8c5e99` |
| `backend/app/Coach/CoachEligibility.php` | `dd1ff9d08b3f47a4` |
| `backend/app/Enums/ActivationBasis.php` | `fcad7d9c26e56136` |
| `backend/config/brightpath.php` | `e50face2a3675c6a` |
| `backend/phpunit.mysql.xml` | `8bc37ad021716282` |
| `backend/phpunit.xml` | `e5350845bc1ad9f1` |
| `backend/scripts/browser-test-backend.ps1` | `348f5fe5dae3271b` |
| `backend/tests/Concerns/InteractsWithCoach.php` | `ef512ecf8fe557fc` |
| `backend/tests/Feature/Coach/ActivationBasisTest.php` | `7ac8e0a8be727899` |
| `backend/tests/Feature/Coach/CoachEligibilityChangeTest.php` | `96e11bebbaa799d7` |
| `backend/tests/Feature/Coach/DevelopmentActivationConfigTest.php` | `955632c9b7cc8b3d` |
| `backend/tests/Feature/Coach/LocalStandardActivationTest.php` | `f26927e3f7ab3e20` |
| `backend/tests/MySql/LocalStandardActivationConcurrencyTest.php` | `3f7452d08f72c3d4` |
| `backend/tests/MySql/Support/coach-worker.php` | `d7798f99c0cb98e3` |
| `backend/tests/Unit/Coach/CoachEligibilityTest.php` | `a158d8bee245c97e` |
| `backend/tests/Unit/Coach/CoachEnumsTest.php` | `6f69aaf38fef9523` |
| `frontend/scripts/verify-email.mjs` | `ae9338269cfe468b` |
| `frontend/src/components/coach/CoachOnboarding.tsx` | `4268b93b8c93b9b6` |

### Pre-T051 remediation (owner-approved, 2026-12-22)

**A. Strict setting.** `config/brightpath.php`: `'local_standard_coach_activation' =>
env('BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION', false) === true` (was `(bool) env(...)`). Laravel's `env()` maps only
`true` / `(true)` (any letter case) to boolean true, so only that explicit literal enables the safeguard; missing,
`false`, empty, `null`, `empty` and malformed values (`1`, `yes`, `on`, `off`, `enabled`, padded or process-quoted
`true`) fail closed. In a `.env` file, `KEY="true"` is unquoted by phpdotenv and is the same literal. Default off, the
exact `local` check and the current-email evidence are unchanged (`CoachEligibility` untouched). The two Feature 002
flags are unchanged (no Feature 003 requirement needs them changed). Reconciliation: R14 and PD-E require default
false and `config(...) === true`; the correction only narrows which raw values produce true, so spec, plan and
research need no change.

Finding while testing: PHPUnit applies `<env ... value="false" force="true"/>` as an empty string (its XML loader reads
"false" as a boolean). Both the old and the new expression read that as off; the forced setting stays effective.

Tests added (`DevelopmentActivationConfigTest`, real `config/brightpath.php` through Laravel's `env()` with controlled
`$_SERVER`, `$_ENV` and `putenv` values, restored afterwards): 23 raw values (4 enable, 19 fail closed); the restore
leaves the forced test value in place; end to end from 9 raw values to `localStandardPathSatisfied` and
`activationBasisFor` (`local_standard` only for the explicit true); the explicit true still needs exactly `local`
(`testing`, `staging`, `production` refused) and current-email evidence (timestamp only refused). The source-text
assertion of the default test was updated to the new expression (same intent, stricter).

| Check | Result |
|---|---|
| Focused: `DevelopmentActivationConfigTest`, `CoachEligibilityTest`, `LocalStandardActivationTest`, `ActivationBasisTest`, `CoachEligibilityChangeTest` | **Passed**: 163/163, 1661 assertions (first run 162/163: my restore test wrongly expected `'false'`; corrected to compare the values captured before the call) |
| `php artisan test --filter=Coach` (the setting is read by every Coach eligibility decision) | **Passed**: 1333 tests, 1330 passed, 3 skipped (known Feature 002 platform skips), 12614 assertions (1299 + 34 new) |
| `vendor/bin/pint --test`; `git diff --check`; CRLF and trailing whitespace of the two changed files | **Passed** |
| Focused independent security re-check (security-reviewer, read-only) | **No findings**; the Low finding is resolved; no regression (dotenv quoting, cached config, launcher guard, test isolation checked) |

**Evidence impact**: `--filter=EmailVerification` (266) not rerun (no Email Verification code or test reads the
setting). Frontend lint, type check and build unaffected (no frontend change). The browser evidence of T052 predates
the correction and is superseded by B below. MySQL count unchanged (no MySQL test change; `phpunit.mysql.xml` forces
the setting off and the worker enables it with a real boolean in memory).

**B. Replacement first-start log evidence (AG-4).** The original first-start logs remain uninspected (historical
limitation above); the following is new evidence from a new run, not a reconstruction of the original. Journeys of
the original first start: `verify-coach.mjs` (V15) and `verify-email.mjs --only "Coach V13 V14" --standard-activation
off` (V14 setting off). Sequence: ports free → `-Reset` (20 fixtures) → `-Build` (`BUILD_ID` 07:09:14, after the newest
`frontend/src` change at 06:19:45) → `-Start` (guard: standard activation **off**, under the strict setting) → the two
journeys → log scan **before** stop → `-Stop` → `-Start -StandardActivation` (guard: **ENABLED**, i.e. the launcher's
`true` passes the strict parse) → V13 and V14 unverified → log scan → `-ActivationBasisReport` → `-Stop`. Every stop
re-verified the recorded PIDs and command lines; afterwards no listener on 8001, 3001, 1026, 8026, 1025 or 8025, and
none of the six recorded PIDs alive. Owner Mailpit, development database and personal accounts not touched.

| Run | Result |
|---|---|
| Start 1: `verify-coach.mjs` (V15) | **Passed**: 150/150, 9 INFO, 2 not run (known by-design J4 entries) |
| Start 1: V14 setting off | **Passed**: 14/14, 1 not run (non-local, backend-only) |
| Start 1 log scan (before stop): `backend.err.log` 116067 chars, `backend.out.log` 85958, `frontend.out.log` 147, `frontend.err.log`, `mailpit.*.log` 0; both harness logs | **Passed**: links, `token=`, 43-character tokens, test recipients, 1025/8025, passwords all 0 |
| Start 2 (switch on): V13 and V14 unverified | **Passed**: 23/23, 1 not run |
| Start 2 log scan: `backend.err.log` 7814, `backend.out.log` 6014, `frontend.out.log` 147, others 0; harness log | **Passed**: all 0 |
| `-ActivationBasisReport` | profiles development 15 (14 fixtures + 1 `verify-coach`), local_standard 1 (V13); `activated` events development 1, local_standard 1 |
| Shared `storage/logs/laravel.log` | last written 2026-12-21 (untouched) |

### Tested code state (after the remediation; supersedes the T050 to T052 table for these files)

HEAD `fa56eea0520f4f09a1383c3c44d5d06fbba70c2e`; 16 modified and 2 untracked files (specs/ excluded). Fingerprint:
`284416a82ffdf58257d1afa0e1a5bdee0c043bfb94b291f8c190a88bb805b899`. Changed since the T050 to T052 state:
`backend/config/brightpath.php` and `backend/tests/Feature/Coach/DevelopmentActivationConfigTest.php` only.

| File | SHA-256 (first 16 hex) |
|---|---|
| `backend/.env.example` | `5982c6503a8c5e99` |
| `backend/app/Coach/CoachEligibility.php` | `dd1ff9d08b3f47a4` |
| `backend/app/Enums/ActivationBasis.php` | `fcad7d9c26e56136` |
| `backend/config/brightpath.php` | `12fe74e399247b6c` |
| `backend/phpunit.mysql.xml` | `8bc37ad021716282` |
| `backend/phpunit.xml` | `e5350845bc1ad9f1` |
| `backend/scripts/browser-test-backend.ps1` | `348f5fe5dae3271b` |
| `backend/tests/Concerns/InteractsWithCoach.php` | `ef512ecf8fe557fc` |
| `backend/tests/Feature/Coach/ActivationBasisTest.php` | `7ac8e0a8be727899` |
| `backend/tests/Feature/Coach/CoachEligibilityChangeTest.php` | `96e11bebbaa799d7` |
| `backend/tests/Feature/Coach/DevelopmentActivationConfigTest.php` | `e4a187ffc45d80ac` |
| `backend/tests/Feature/Coach/LocalStandardActivationTest.php` | `f26927e3f7ab3e20` |
| `backend/tests/MySql/LocalStandardActivationConcurrencyTest.php` | `3f7452d08f72c3d4` |
| `backend/tests/MySql/Support/coach-worker.php` | `d7798f99c0cb98e3` |
| `backend/tests/Unit/Coach/CoachEligibilityTest.php` | `a158d8bee245c97e` |
| `backend/tests/Unit/Coach/CoachEnumsTest.php` | `6f69aaf38fef9523` |
| `frontend/scripts/verify-email.mjs` | `ae9338269cfe468b` |
| `frontend/src/components/coach/CoachOnboarding.tsx` | `4268b93b8c93b9b6` |

### T051 owner MySQL run (AG-3): **Passed** (owner, 2026-12-22)

Expected scope (stated before the run): the whole MySQL suite (`coach-worker.php` changed, so every Coach race reruns):
**94 tests**, being the 91 of run 2, the V22 test (run 3) and the 2 new `LocalStandardActivationConcurrencyTest` tests;
87 test methods, one of which has an 8-case provider. State to run: fingerprint `284416a8…b899`.

Owner-reported evidence (the agent did not see the owner's terminal):
- Branch `003-email-verification`, HEAD `fa56eea`; PHPUnit 12.5.45, PHP 8.3.30, `phpunit.mysql.xml`.
- `OK (94 tests, 1271 assertions)`: 0 failures, errors and skips; 04:40.627, 62.00 MB, exit code 0.
- `php artisan config:clear` succeeded first (the preceding `cd backend` failed harmlessly: the owner was already in
  `backend/`). Hidden-password procedure used; the variable was unset afterwards.

Reconciliation (read-only, by the lead):
- **State**: the fingerprint, recomputed after the run, is still
  `284416a82ffdf58257d1afa0e1a5bdee0c043bfb94b291f8c190a88bb805b899` on `fa56eea`; the newest fingerprinted file
  (`DevelopmentActivationConfigTest.php`, 07:08:24) predates the run (first scenario 07:26:11).
- **Scope**: 94 executed = 94 expected; 0 skips, so no MySQL test was skipped for missing workers.
- **Concurrency evidence**: the git-ignored `storage/framework/testing/mysql-concurrency-evidence.json` (timings,
  outcomes and status codes only; it accumulates across runs, so the run was isolated by its time window, 07:26:11 to
  07:30:40, which matches the reported 04:40 and the file's last write). An entry is appended only after every
  `contend()` assertion passed (lock-wait observed, no contender finished while the lock was held, each contender
  started after the lock was taken and before its release, and finished after the release). Entries in the window: 43
  = the `contend()` calls of the suite: Activation 4, EmailVerification 12 (its 13th test, the unique-index test, uses
  no contention), Lifecycle 5, LocalStandardActivation 2, Photo 8, Restriction 7, StaleRequest 2, WorkerBootstrap 3.
  The two WorkerBootstrap holder-only entries record 0 waiters by design (`expectedWaiters` 0, no contenders). Across
  all contender entries: minimum 14.6 ms started before release, minimum 8.6 ms finished after release.
- **Local standard scenarios (US6-12, TR-015)**: setting on: 2 waiters; one `activate-draft` ok, the other 409
  (45.9 ms before / 67.6 and 73.5 ms after release); the test's own assertions (one profile, one `activated` event,
  basis `local_standard`) passed in the OK run. Setting off: 2 waiters; both 403; draft kept, 0 events (test assertions).
- **Existing races**: Feature 002 activation, lifecycle, restriction, photo and stale-request races, and the 12 Feature
  003 email verification contention scenarios (V7, V10, V19, V21, V22), all present and passing on this state.
- No missing, incomplete or inconsistent evidence. **T051 closed.**

### Increment 3 final reconciliation (T044 to T052)

| Obligation | Evidence | Status |
|---|---|---|
| Standard activation (US6-1, US6-4 to US6-13; FR-046 to FR-052, FR-061; SC-012) | `LocalStandardActivationTest`, `CoachEligibilityTest`, `ActivationBasisTest`; V13 (browser, twice); T051 concurrency | **Passed** |
| Strict, default-off setting; exact `local`; no test bypass (PD-E, R14) | Config defaults and forcing tests; 23 raw values through the real config; end-to-end eligibility; non-local refusal (backend only, accepted); launcher guard both ways | **Passed** |
| Current-email evidence (FR-047) | Timestamp-only and former-address denials (unit, feature, strict-flag end-to-end); V14 unverified | **Passed** |
| Verification never activates (SC-008, US6-1) | Feature test: no profile after confirm until Activate; activation never changes verification data | **Passed** |
| Fictional pathway compatibility and precedence (SC-013) | Precedence tests; V15 `verify-coach.mjs` 150/150 (twice); Feature 002 suites in `--filter=Coach`; Feature 002 MySQL races | **Passed** |
| Immutable basis, per-basis lifecycle, restriction precedence, loss without status change | `ActivationBasisTest`, `CoachEligibilityChangeTest`, `LocalStandardActivationTest` | **Passed** |
| Frontend (T048; US6-2, US6-3, FR-036) | Review copy (accepted); lint, tsc, build; V13 and V14 Review checks | **Passed** |
| Security | Independent review: no material findings (one Low, then corrected); focused re-check: no findings | **Passed** |
| Backend checks | `--filter=Coach` 1333 (1330 + 3 known skips) after the correction; `--filter=EmailVerification` 266 (unaffected by the correction); Pint | **Passed** |
| Browser (AG-4) | T052 runs (first-start logs never inspected: historical limitation); replacement runs after the correction with log scans of both starts, all counts 0 | **Passed** |
| Owner MySQL (AG-3) | T051 above | **Passed** |

**Historical failures and corrections (kept)**: red run before implementation (expected); harness 1280 px layout
check misapplied to Review (harness fix, rerun passed); Low finding on `(bool) env()` (corrected, re-checked); a restore
assertion in the new config test expected the wrong value (test fix); CRLF lines briefly introduced into this record
(normalized).

**Accepted deviations (owner, 2026-12-22)**: Review explanatory copy; `CoachEnumsTest` value-set update;
database-backed unit eligibility test; count-only `-ActivationBasisReport`; backend-only verification of non-local
refusal; existing fictional precedence; Increment 1 and 2 limitations.

**Remaining limitations**: the original first-start launcher logs were never inspected (replacement evidence only);
non-local refusal is not browser-verifiable in the isolated environment; Playwright MCP blocked by WDAC (Edge CDP
harnesses used); Increment 2 carry-forwards (complementary browser runs, fresh-build workflow, L2/L3 failure paths by
inspection, deferred launcher process-handle improvement, Laragon Mailpit message deletion not established, mail
isolation is not an OS sandbox); WCAG 2.2 AA not claimed. Documentation note: quickstart TC-6 lists V13 under the
Increment 2 browser gate, whereas tasks.md (T049, T052) and the work place it in Increment 3 (not corrected; approved
artifact).

### Increment 3 status (at the T053 gate, before acceptance)

T044 to T052 complete (9/10); T053 awaited explicit owner acceptance. Feature 003: 52/64.

### Documentation correction D-INC3.6 (owner-authorized, 2026-12-22)

`quickstart.md` TC-6 assigned V13 to the Increment 2 browser gate, contradicting tasks.md (T049, T052) and the actual
execution (V13 to V15 ran in Increment 3, T052 and the pre-T051 remediation). Corrected, documentation only: "Increment 2
runs the focused browser journeys V3 to V5, V11 and V16 to V18 …; Increment 3 runs the Coach journeys V13 to V15
(tasks.md T049, T052) …". No scenario requirement, acceptance criterion, verification obligation or architecture changed;
the Increment 2 execution records above are unchanged (V13 did not exist as a runnable journey in Increment 2).

### Increment 3 closure (owner acceptance, 2026-12-22)

- **Acceptance**: the owner explicitly accepted Feature 003 Increment 3 (T053) on 2026-12-22, with the owner MySQL
  execution (T051: 94/94 tests, 1271 assertions, exit code 0) and the final reconciliation above. Accepted: standard
  verified-account Coach activation; the strict, default-off local safeguard; authoritative current-email evidence;
  fictional-pathway compatibility and precedence; the immutable activation basis; eligibility, authorization and
  lifecycle enforcement; non-local refusal (backend-verified); the independent security review and focused re-check;
  backend and browser verification; the replacement log evidence; the 43 recorded concurrency entries. Of these, 41
  are contention scenarios with lock-wait evidence and 2 are holder-only `WorkerBootstrapTest` checks (0 waiters by
  design); the third `WorkerBootstrapTest` entry is a contention check.
- **Deviations and limitations**: accepted as recorded (final reconciliation above) without weakening any production
  release prerequisite. The original first-start launcher logs remain uninspected.
- **No further implementation or testing** was required for closure; nothing was rerun after the T051 reconciliation.
- **Final fingerprint** (unchanged since the remediation):
  `284416a82ffdf58257d1afa0e1a5bdee0c043bfb94b291f8c190a88bb805b899` on `fa56eea` (specs/ excluded).
- **Tasks**: Increment 1 27/27, Increment 2 16/16, Increment 3 10/10, Increment 4 0/11; Feature 003 53/64 (82.8%).
  T054 and Increment 4 not started.
- **Open**: Increment 4; release prerequisites PR3-1 to PR3-9, PR-P1, F002 PR2-2 to PR2-10 and the F001 closure items.
  Production release remains blocked.
