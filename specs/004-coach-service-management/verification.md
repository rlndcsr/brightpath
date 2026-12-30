# Progress and Verification Record: Feature 004

Statuses: Passed, Failed, Blocked, Not run, Not applicable. Times are +08:00. First pass: 2026-12-29; correction pass:
2026-12-29 and 2026-12-30.

## Progress

| Item | State |
|---|---|
| Session start | 03:51:41 |
| First implementation pass finished | 05:09 |
| Independent post-development review | Conditionally ready, nine findings |
| Correction pass | All nine findings corrected; see "Correction pass" |
| MySQL suite (T044, T045), 2026-12-30 | Owner's first complete run failed (107 of 108); worker isolation defect corrected (112 of 112); parent isolation hardened; final complete suite passed 120 of 120. See "MySQL suite" |
| Composer security integration (T052), 2026-12-30 | Advisories resolved; every required check passed on the integrated code, the MySQL suite included (120 of 120). See "Composer security integration" |
| Tasks | 55 of 57 complete. T056 and T057 are open |
| Next task | T056 and T057 (owner) |
| Open | T056 and T057 (owner) |
| Acceptance preparation, 2026-12-30 | Mailpit blocked again; accessibility pre-check done, one defect corrected; owner checklists ready. See "Acceptance preparation" |
| Mail journeys (T051), 2026-12-30 | Passed with the test mail catcher; IR-01 resolved for automated testing. See "Mail journeys" |

The feature is **not accepted**. Acceptance is the owner's decision (SC-015).

## Analysis gate (`/speckit-analyze`)

| ID | Severity | Finding | Correction |
|---|---|---|---|
| E1 | High | Four constrained columns cited only by wildcard | Named in T007 |
| C1 | Medium | Face-to-face paths depend on the PSGC data | Recorded as an acceptance condition in plan.md |
| C2 | Medium | Location with Online or without a format was undefined | Contract §5 |
| C3 | Low | SC-002 and SC-010 had no named check | T013, T047 |
| E2 | Low | SPR-004 and SPR-006 to SPR-009 covered only by a range | T015, T053 |

Critical findings: 0. Constitution conflicts: 0. Every FR, SPR and TR has at least one task. The corrections were
documentation only and leave no open finding.

## Results

"Final code" means the code after the correction pass. "Earlier" means the first pass, before that pass changed shared
code; those results are kept as history and are not evidence for the final code. After the full PHPUnit run only one browser
fixture and the browser harness changed; the launcher and fixture tests were repeated and passed.

### Executed on the final code

| Check | Status | Evidence |
|---|---|---|
| PHPUnit, complete suite (in-memory SQLite) | Passed | 1969 tests, 1966 passed, 3 skipped (the baseline before the feature also had 3) |
| Pint, `composer validate`, platform requirements | Passed | |
| ESLint, type check, `npm run build` | Passed | |
| Service journeys at 360 px (T048) | Passed | 161 of 161, production build |
| Service journeys at 768 px (T048) | Passed | 161 of 161, production build |
| Service journeys at 1280 px (T048) | Passed | 161 of 161, production build |
| Prototype setting off and on, development server (T049) | Passed | 10 of 10 each. The production build is covered by US8 in T048. Evidence for IR-02, which the owner closes |
| Feature 002 journeys, `verify-coach.mjs` (T050) | Passed, without Mailpit | 150 of 150, 9 INFO, 2 not run (the same two as when Feature 002 closed) |
| Feature 001 journeys, `verify-auth.mjs`, `verify-profile.mjs` (T050) | Passed, without Mailpit | 115 of 115 and 21 of 21. No mail delivery was checked |
| Composer audit | **Failed**, resolved on 2026-12-30 | 7 advisories in 4 packages; none after the update, see "Composer security integration" |
| MySQL suite, complete, after the isolation correction and hardening (T045) | Passed, before the dependency update | 120 of 120, 1758 assertions, exit code 0; see "MySQL suite" |
| `CoachServiceConcurrencyTest` on MySQL (T044) | Passed | 14 of 14, owner's targeted run, and again within the complete suite |

### Not executed

| Check | Status | Reason |
|---|---|---|
| MySQL suite on PHP 8.3 | Not run | The MySQL suite ran on PHP 8.4.22 only; the SQLite suite passed on both |
| Screen reader and forced colours (T056) | Not run | Owner check |
| Installing the PSGC reference, manual acceptance (T057) | Not run | Owner action |

### What the evidence does not show

- **MySQL.** The MySQL evidence covers `brightpath_test` on the owner's workstation (Laragon MySQL, client 8.4.3; PHP 8.4.22). It says
  nothing about another server version, operating system or production data volume.
- **SC-001 and SC-010 times** are those of the script, which types prepared content. They show that the application does not
  hold the Coach up; they are not times of people.
- **Locations** in every browser journey are fictional fixtures. Nothing was checked with PSA data.
- **Accessibility.** Keyboard, focus and reduced motion were checked by script. That is not a WCAG 2.2 conformance claim.

### Times measured by the harness

| Criterion | Limit | 360 px | 768 px | 1280 px |
|---|---|---|---|---|
| SC-001 create, preview and publish in one visit | 600 s | 9.6 s | 15.2 s | 6.1 s |
| SC-010 open My Services with 200 services | 30 s | 9.9 s | 8.9 s | 3.4 s |
| SC-010 find and open one of 200 by title | 30 s | 15.2 s | 14.4 s | 4.8 s |

### Earlier results, corrected

- The first pass recorded the service journeys as "119 of 119 at 360, 768 and 1280 px". That was misleading: the journeys ran
  at 1280 px only, and the other two widths had a layout audit of some pages. The table above replaces it.
- It also recorded 1957 of 1960 PHPUnit tests and the regression runs of T049 and T050. They were made before the correction
  pass changed the shared dialog, navigation guard and tag input. Only the repeated runs above count.

## MySQL suite (T044, T045), 2026-12-30

PHP 8.4.22, PHPUnit 12.5.45, `phpunit.mysql.xml`, database `brightpath_test` only. Isolation checked before each agent run:
configuration not cached, no `DB_*` shell variable, no `.env.testing`; the password came from the process environment and
was never displayed.

### Owner runs on the committed code (`64f7c6a`), kept as recorded

| Run | Result |
|---|---|
| `--filter=CoachService` | Passed: 14 of 14, 294 assertions, 01:01.300, exit code 0 |
| Complete suite | **Failed**: 108 tests, 107 passed, 1 failure, 1559 assertions, 04:42.892, exit code 1 |
| The failing test alone | **Failed**: 1 test, 19 assertions, 00:03.758, exit code 1 |

Failure: `LocalStandardActivationConcurrencyTest::test_without_the_local_standard_setting_concurrent_activations_create_nothing`,
line 66, "Failed asserting that actual size 1 matches expected size 0". The agent reproduced it before any change: 1 failure,
19 assertions, exit code 1.

### Root cause: test isolation defect, not a product defect

The setting reached the workers from `backend/.env`. Each step was confirmed by execution:

1. PHPUnit's XML loader reads `value="false"` as a boolean, so `<env ... value="false" force="true"/>` sets the variable to an
   empty string (parent: `getenv()` and `$_ENV` were `""`; the parent's effective setting was false).
2. `WorkerHarness::childEnvironment()` passed that empty value on, and did not force the local standard setting.
3. The empty value does not reach the child process (observed with `proc_open` on Windows, PHP 8.3.30 and 8.4.22). The
   worker's Dotenv then read the key from `backend/.env`, where the owner had enabled it for Feature 003 manual acceptance.
   Effective setting in a worker: **true**.
4. `activate-draft` always switches the worker to the `local` environment (to enable the development exception in
   memory), so one of the two contenders was admitted through the local standard pathway. The other got 409.

The record created was one Coach profile with its `activated` event, in `brightpath_test` only. That is exactly what
`CoachEligibility` must do when the setting is true in `local`. Application code, eligibility, locking and atomicity behaved
correctly, so it is not a security or authorization defect of the product. The failure hid that the test was not
proving what it claims whenever `backend/.env` enables the setting. `BRIGHTPATH_DEV_REGISTRATION` leaked the same way.

Second path, same class: `<env force>` never sets `$_SERVER`, and Laravel's `env()` reads `$_SERVER` first. A value exported
in the calling shell (for example by `browser-test-backend.ps1`) enabled the setting in the parent process too, and the
harness copied it to every worker. Demonstrated with a scratch diagnostic; not the cause of the owner's failure (the
setting is not set at user or machine scope, and the failure reproduced in a clean shell).

Origin: Feature 003. `WorkerHarness.php` was last changed in `e1cb462` (Feature 003); Feature 004 did not touch the harness,
the eligibility code or this test. The owner's Feature 003 run (2026-12-22, PHP 8.3.30) passed, 94 of 94. The two PHP versions
behave the same in the diagnostic, so the difference is most likely the `.env` change (last modified 2026-12-22 18:42).
This is an inference: the time of that run is not recorded.

### Correction (test infrastructure only; no application, configuration or migration change)

| File | Change |
|---|---|
| `tests/MySql/Support/WorkerHarness.php` | Forced worker environment now also sets `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION` and `BRIGHTPATH_DEV_REGISTRATION` to `false`. No value given to a worker is empty: empty values become Laravel's `(empty)` literal, read back as `''`. The test password is forwarded only when set. New fail-closed `assertForcedWorkerConfiguration()` |
| `tests/MySql/Support/coach-worker.php`, `verification-worker.php` | Run that check before READY and before any in-memory change; a leaked setting stops the worker. `activate-draft` takes an optional `environment` |
| `phpunit.mysql.xml` | `<server>` pins for the four activation and registration settings, so the shell cannot enable them in the parent |

The failing assertion, its test and the strict setting are unchanged. `backend/.env` was not read for values or changed.

### Regression coverage

| Test | Proves |
|---|---|
| `LocalStandardActivationConcurrencyTest`: disabled scenario with the surrounding environment enabling the local standard setting, the development exception and an allowlist holding this account | Workers still start from the forced configuration; both contenders 403; no profile, no event, draft kept |
| Same class: setting enabled in memory under `testing`, `staging` and `production` | Non-local environments admit nobody under real contention; 403, nothing created |
| `WorkerBootstrapTest`: child environment | Activation settings forced; no empty value passed to a worker |
| `WorkerBootstrapTest`: forced-configuration check | Passes in the pinned parent; refuses each leaked setting, naming settings only |
| `DevelopmentActivationConfigTest` (SQLite) | The `$_SERVER` pin is present in `phpunit.mysql.xml` |

The existing enabled scenario (one 201, one 409, basis `local_standard`, one event) still passes.

### Agent runs on the first correction (superseded by "Final isolation hardening")

| Run | Result |
|---|---|
| The failing test alone | Passed: 1 test, 24 assertions, exit code 0 |
| `LocalStandardActivationConcurrencyTest` and `WorkerBootstrapTest` | Passed: 10 tests, 207 assertions, exit code 0 |
| Same, with both activation settings exported as `true` in the shell | Passed: 10 tests, 207 assertions, exit code 0 |
| Complete MySQL suite | **Passed: 112 of 112, 1681 assertions, 05:19, exit code 0** (108 + 4 new tests) |
| SQLite: `DevelopmentActivationConfigTest`, `LocalStandardActivationTest`, `CoachEligibilityTest` | Passed: 133 of 133, 887 assertions, exit code 0 |
| Pint `--test` on the changed files; `php -l` on both workers; `git diff --check` | Passed |

During the complete run the harness import was changed by hand, from a fully qualified class name to a `use` statement
(Pint), and a comment was reworded afterwards. Both are formatting-only and were not rerun. A worker started in the seconds
between the two halves of the import edit could have failed; none did.

Concurrency evidence of the complete run (`storage/framework/testing/mysql-concurrency-evidence.json`, git-ignored; the
owner's earlier file was removed before this run, unread):

- 60 scenarios with 114 contenders. In every scenario MySQL reported at least as many row-lock waits
  (`Innodb_row_lock_current_waits`) as contenders, before release. Every contender started before the holder released the
  lock (at least 29.8 ms before) and finished after it (at least 12.8 ms after). So the races ran concurrently, not one
  after another.
- Local standard scenarios: enabled, one success and one 409; disabled, hostile surrounding environment and the three
  non-local environments, both 403.
- Cleanup: no worker I/O directory left, no PHP process running afterwards.

Independent review (security-reviewer, read-only): no critical, high or medium finding; root cause confirmed in code.
Two Low points:

- **Wording.** PHP's `proc_open` may skip empty values on every platform, not only Windows. The comment now states only what
  was observed.
- **Existing gap.** A shell-exported `DB_URL` or `APP_ENV` still won in the parent process. Corrected in "Final isolation
  hardening" below.

Limitation: no test edits `backend/.env` itself (it is the owner's file). That path is covered by the "no empty value"
check and by the configuration check every worker runs; it was also proven with the owner's real `.env` in this run.

### Final isolation hardening (owner-authorized, 2026-12-30)

**Gap (existed before Feature 004).** `<env force>` never sets `$_SERVER`, and Laravel's `env()` reads `$_SERVER` first, so a
variable exported in the terminal won in the parent test process. `browser-test-backend.ps1` exports `APP_ENV=local` and
`DB_URL`, among others, into the PowerShell session.

- **`DB_URL`.** Laravel's `ConfigurationUrlParser` lets a URL replace host, port, database, username and password. The guard
  checked the configured host and database and opened its **own** PDO connection to the expected values. Laravel's connection,
  used by `migrate:fresh` and every test, could therefore have gone elsewhere unnoticed. `DB_SOCKET` is a second such channel:
  `MySqlConnector` then drops host and port from the DSN.
- **`APP_ENV`.** The parent ran in that environment. Under `local` it resolves the development Coach photo root
  (`CoachPhotoDirectory::forEnvironment()`), and local-only code paths apply.

Not exploited in any recorded run; `backend/.env` sets neither `DB_URL` nor `DB_SOCKET`.

**Correction: refused, not pinned.** A dangerous value is reported, never hidden. Test infrastructure only.

| File | Change |
|---|---|
| `tests/MySql/MySqlIsolationGuard.php` | Refuses an environment other than exactly `testing`, and a non-empty URL or socket, before any connection; the URL and socket values are never shown. After the password injection it rebuilds Laravel's own default connection and requires the same `@@server_uuid`, `DATABASE()` and `CURRENT_USER()` as the verified PDO connection. Driver errors are not propagated |
| `phpunit.mysql.xml` | `DB_SOCKET` forced empty (so `.env` cannot set it); comment on what is refused |
| `tests/MySql/Support/WorkerHarness.php` | Workers get `DB_SOCKET` empty. The parent guard runs first in every test, so a worker never hides a refused value |

Worker scenarios that switch to `local`, `staging` or `production` still work: they switch in memory after the guard. The
four BRIGHTPATH flags stay pinned with `<server>`; they are feature switches, not connection settings.

**Regression coverage.**

| Test | Proves |
|---|---|
| `MySqlIsolationGuardEnvironmentTest` (MySQL suite; subprocess `guard-probe.php`) | With `APP_ENV` `local`, `production`, `staging` or `Testing`, a fictional `DB_URL` (192.0.2.10, TEST-NET-1), a URL repeating the expected values, or a `DB_SOCKET` exported, the effective configuration is refused before connecting, without showing the value. The forced environment and the launcher's literal `DB_URL=null` are accepted |
| `MySqlIsolationGuardConfigTest` (unit) | Empty URL and socket accepted as `null` or `''`; any URL or socket refused without its value |
| `MySqlIsolationGuardConnectionTest` (unit) | Only `testing` accepted; another server, database, account, connection name or driver refused |

Direct check of the real parent process (one MySQL test, value exported in the shell): `APP_ENV=local` and a fictional
`DB_URL` were each refused by the guard with exit code 2, before any connection or migration; the value was not shown.

**Final verification** (all code, formatting and static checks finished before the run; no file changed during it):

| Check | Result |
|---|---|
| Pint `--test` (`tests/MySql`, `tests/Unit/MySql`, the config test); `php -l`; XML parse of `phpunit.mysql.xml` | Passed |
| SQLite: guard unit tests and `DevelopmentActivationConfigTest` | Passed: 112 of 112, 291 assertions, exit code 0 |
| MySQL targeted: `MySqlIsolationGuardEnvironmentTest`, `WorkerBootstrapTest`, `LocalStandardActivationConcurrencyTest` | Passed: 18 of 18, 285 assertions, exit code 0 |
| **Complete MySQL suite** | **Passed: 120 of 120, 1758 assertions, 04:36, exit code 0** |
| `git diff --check`; new files (no trailing whitespace, final newline) | Passed |

The SQLite Coach eligibility tests of the first correction (133 of 133) are unaffected; their files did not change since.

Concurrency evidence of the final run: 60 scenarios, 114 contenders. In every scenario MySQL reported at least as many
row-lock waits as contenders, before release. Every contender started before the release (at least 15.2 ms) and finished
after it (at least 6.2 ms). Local standard scenarios: enabled, one success and one 409; disabled, hostile surrounding
environment and the three non-local environments, both 403. No worker or probe file and no PHP process remained. The
previous evidence file (69 entries: the 112-test run and later targeted runs) was copied to the agent's scratch area
before this run; it is generated and git-ignored.

Final independent review (security-reviewer, read-only, of both corrections together): no finding at any severity; no
production code changed. Two observations, no action: refusals show non-secret values such as the environment or the
host (URL, socket, driver errors and grants stay hidden); a regressed guard would make a probe case slow, never reach an
unauthorized database.

## Correction pass

| # | Finding of the post-development review | Correction |
|---|---|---|
| 1 | A MySQL test could not pass, because it looked up the service by a wrong value | Test corrected; same key with different content, and edit and archive against a restriction, added. Passed on MySQL on 2026-12-30 (T045) |
| 2 | The journeys ran at one width; no keyboard-only journey; no times | `--width` runs every journey at one width; journey `keys`; times printed and checked |
| 3 | Leaving during a save could discard input or bring the Coach back | The dialog explains a save in progress; a late answer never navigates; newer input is kept and marked unsaved |
| 4 | Skill text that was typed but not added was lost without notice | It counts as unsaved input and stops saving until it is added or cleared |
| 5 | After a 5xx the interface said that the action had failed | It says that the result is unconfirmed, rereads the status and never repeats the action by itself |
| 6 | An empty and an unavailable location list looked alike | Separate messages, a retry, and a link to the format; Face-to-face still cannot be published |
| 7 | The importer skipped unknown geographic levels | It refuses them and names the rows |
| 8 | Weak assertions: reduced motion, focus ring, archived service | Compared with a control; focus compared before and after; 409 and unchanged data checked through the API |
| 9 | A damaged location file broke every service page | Only location work fails (503, reason in the log); it is never treated as an empty list; imports are written atomically |

A focused independent review of this pass found nothing critical or high. All findings were corrected:

| Severity | Finding | Correction |
|---|---|---|
| Medium | Input typed between a successful save and the page change was lost | Fields are locked in that moment |
| Medium | The dialog said that everything was being saved when newer input was not | Separate text for newer input |
| Low | Browser Back while the dialog waits; Leave now with a failed Sign Out; an old answer clearing newer state; loading the latest version over new typing | Corrected in `NavigationBlocker.tsx` and `ServiceEditor.tsx` |
| Low | An unbalanced quotation mark could hide rows from the importer; a missing current file was accepted | Both refused |

A second independent review read the browser harness and these records. It found nothing critical. All findings were
corrected before the final runs:

| Severity | Finding | Correction |
|---|---|---|
| High | The keyboard journey covered one Online service only | Locations, filters, paging, search, conflict, Stay and Save and exit added |
| High | Twelve acceptance scenarios had no browser check | Added: US1-1, US1-4, US2-4, US2-7, US2-14, US3-11, US4-3, US4-5, US5-3, US9-3, US9-6, US9-8 |
| Medium | A search assertion could pass without results; page width was measured only after clicks; the navigation check ignored the drawer below 1024 px | Corrected |
| Medium | T049 and T050 were ticked on earlier evidence; runs without Mailpit were not labelled | Reopened until repeated; labelled |
| Low | Weak checks of Escape, focus, reduced motion, unavailable locations, preview flags, prototypes and indexing | Strengthened |
| Low | T044 was ticked although its tests have never run | Reopened |

Approved decisions: PD4-2, PD4-6, PD4-7 and PD4-9 are recorded with their limits in plan.md. PR4-1 stays open.

Advisory, outside this feature: the skills field of the Feature 002 onboarding still loses text that was typed but not added.

## Security review (T053)

No critical, high or medium finding.

| ID | Severity | Finding | Correction |
|---|---|---|---|
| F1 | Low | The locking lookup of the creation key could deadlock two Coaches creating their first service at once | Plain read under the account lock; test added to `CoachServiceConcurrencyTest` |
| U1 | Unverified point | Search text that is not valid UTF-8 | Refused with 422; test added |

## Specification review (T054)

No critical or high finding. All were corrected, and the interface corrections are checked in `verify-services.mjs`.

| Requirement | Finding | Correction |
|---|---|---|
| FR-026, FR-007 | The editor closed and lost its input when the Coach lost the capability while editing | The editor stays, with the refusal and the limit |
| FR-067 | The editor preview did not flag an outdated learning area or location | Flagged |
| FR-061 | The skills error was not linked to its field | Linked |
| Edge case | A service archived elsewhere was reported only as changed | Archived is checked before the revision; the editor says it is read-only |
| FR-037 | Loading the latest version discarded input without a confirmation | Confirmation added |
| SC-013 | The Unpublish text implied that the service was on offer | Reworded |
| FR-043 | A restriction could be lifted without a reason category | Required |
| TR-007, TR-008, TR-009, TR-011 | Missing cases | Added: MySQL unpublish, pause, suspension and area removal; other environments; log content; reload, Back, announcements, lost capability, reduced motion |

`/speckit-converge` afterwards found no missing, partial, contradicting or unrequested work outside the open tasks.

## Defect of an earlier feature

`verify-coach.mjs` J10 found 4 px of horizontal overflow in the Coach profile editor from 768 px. Commit `0c99bfb` had
changed the dialog padding but not the matching footer margin. Corrected in `CoachProfileEditor.tsx`.

## Composer advisories (state before the update, kept as history)

Published between 2026-12-22 and 2026-12-28. This feature did not change `composer.json` or `composer.lock`.

| Package | Locked | Fixed in | Highest severity |
|---|---|---|---|
| egulias/email-validator | 4.0.5 | 4.0.7 | High: SMTP command injection; quadratic CPU use |
| league/commonmark | 2.10.15 | 2.12.0 | Medium |
| nesbot/carbon | 3.16.0 | 3.17.0 | Medium |
| nette/utils | 4.1.6 | 4.1.7 | Low |

Exposure check for the injection: the registration rule and the mailer both refused the four line-break forms tried
(quoted text folded and unfolded, comment, domain literal), and the 255-character limit bounds the CPU cost. The update is
an owner decision, because it changes the dependencies of Features 001 to 003. Proposed: a separate branch
`fix/composer-security-updates` from `dev`, with
`composer update egulias/email-validator league/commonmark nesbot/carbon nette/utils`, then the full test suite. All seven
advisories were unresolved at that time and kept T052 open.

## Composer security integration (T052), 2026-12-30

The update was made and independently reviewed on `fix/composer-security-updates` (commit `54ddba9`; details in
`backend/SECURITY_MAINTENANCE.md`) and merged into this branch with `7db79af`. The merge changed only
`backend/composer.lock` and added that record. No integration correction was needed.

| Package | Before | Integrated |
|---|---|---|
| egulias/email-validator | 4.0.5 | 4.0.7 |
| league/commonmark | 2.10.15 | 2.12.0 |
| nesbot/carbon | 3.16.0 | 3.17.0 |
| nette/utils | 4.1.6 | 4.1.7 |

Executed on `7db79af` with a clean working tree. Configuration not cached; no `APP_*` or `DB_*` shell variable; no
`.env.testing`.

| Check | Status | Evidence |
|---|---|---|
| `composer install` from the lockfile | Passed | Nothing to change; class map rebuilt (it had none of this feature's classes after the branch change). Manifest and lockfile unchanged |
| Installed packages against the lockfile | Passed | 112 of 112, versions and commits |
| `composer audit`, locked and installed | Passed | No advisories, exit code 0 each; no ignore rule or disabled protection |
| `composer validate --strict`, platform requirements | Passed | Exit code 0 each |
| PHPUnit, complete default suite (in-memory SQLite), PHP 8.4.22 | Passed | 1984 tests, 1981 passed, 3 skipped, 27,744 assertions, exit code 0 |
| Same suite, PHP 8.3.30 (existing Laragon runtime, called by path) | Passed | Same tests, counts and skips, exit code 0 |
| Pint, application start and route list (35 routes), `git diff --check` | Passed | Exit code 0 each |
| ESLint, type check, `npm run build` | Passed | Exit code 0 each; the frontend has not changed since `64f7c6a` |
| **MySQL suite (`phpunit.mysql.xml`), PHP 8.4.22, run by the owner** | **Passed** | 120 of 120, 1758 assertions, 04:01.644, 64.00 MB, exit code 0 |

- Each suite ran as five parallel parts that together cover all 1984 tests, each with exit code 0. By area: Auth 93, Coach
  808, Coach services 80, email verification 242, profile 25, unit tests 735, example test 1.
- The 3 skips are Coach photo tests that need symbolic links, which this Windows account may not create: one in
  `CoachPhotoStoreTest`, two in `CoachPhotoDirectoryTest`.

**Sources.** The agent ran every check above except the MySQL suite. The owner ran that one and supplied its terminal output
(PHPUnit 12.5.45); the agent then inspected the concurrency evidence file that the run generated.

**Concurrency evidence of the integrated run.** The file has no run identifier, so it was matched by time: its locks run from
15:59:19 to 16:03:09 on 2026-12-30, which fits the reported 04:01.644, and it was generated after the merge (14:52:14). No
backend source or installed package changed after 15:40, and the lockfile and installed packages still match (112 of 112).

| Item | Before the update | Integrated run |
|---|---|---|
| Locks held between | 13:38:45 and 13:43:09 | 15:59:19 and 16:03:09 |
| Scenarios, contenders | 60, 114 | 60, 114 |
| Row-lock waits reported by MySQL before release | Equal to the contenders in every scenario | The same |
| Contenders started before the release | 15.2 to 97.7 ms | 14.9 to 99.3 ms |
| Contenders finished after the release | 6.2 to 73.6 ms | 5.8 to 85.0 ms |
| Outcomes | 61 accepted; 28 refused with 409, 24 with 403, 1 with 422 | The same |

- Two scenarios had a different winner than before: save against unpublication, and archive against edit. Either order is
  valid there: one request succeeds and the other gets 409, and the tests check that the result is coherent.
- Two of the 60 scenarios are harness checks without contenders (`WorkerBootstrapTest`), as before.
- Cleanup: the evidence file does not record it. The suite itself asserts that finished and timed-out workers have exited
  (`WorkerBootstrapTest`). Inspected after the run: no PHP process, and the worker and probe directories were empty.
- An evidence file of another run (15:44:56 to 15:48:51) also exists. It is complete and consistent (60 scenarios, 114
  contenders), but no terminal result was supplied for that run, so it is not counted as evidence here.
- Earlier evidence files are kept next to the new one as `mysql-concurrency-evidence.before-integration-*.json`. They are
  generated and git-ignored.

T052 is complete. This is not an acceptance of the feature.

## Acceptance preparation, 2026-12-30

Base: `573258d`, clean. No acceptance is claimed, and no task was closed.

### IR-01 and T051: still blocked at that time

History; resolved later the same day, see "Mail journeys".

| Check | Result |
|---|---|
| Six inbound rules for Laragon Mailpit, MySQL and Apache | Disabled; no other active inbound rule for a Laragon program |
| Laragon Mailpit 1.22.3 | Not running; ports 1025 and 8025 closed. Still enabled in Laragon (`[mailpit] Use=-1`), so it can start again with Laragon: an open persistent setting for the owner, not the cause of the block |
| Windows Firewall, Defender, Smart App Control | On, unchanged |
| Approved Mailpit 1.35.1 | SHA-256 matches the pinned value and the official release |
| One launch with `-Start -MailpitPath` | **Blocked** at 17:20:59: "An Application Control policy has blocked this file"; events 3033, 3077, 3118. The database preflight and mail guard had passed |
| Clean-up | `-Stop` removed the empty Mailpit directory; no process or listener remained |

`verify-email.mjs` was **not run**, and `brightpath_browser_test` was not reset. Options: research R12.

### Accessibility pre-check for T056 (automated)

Isolated environment, `-WithoutMailpit`, production build, headless Edge at 1280 px with forced colours emulated; scratch script, not kept
in the repository. Screens: My Services, Dashboard, new service, the same with errors, preview, unpublish dialog.

| Check | Result |
|---|---|
| Every control, image and dialog has an accessible name; heading levels; page title, one `h1`, one `main`, language | Passed on all six |
| Each Tab stop keeps an outline (My Services 31, new service 41, preview 18) | Passed |
| Fields, buttons, errors, chosen format and dialog recognizable in the pictures | Passed |
| Chosen status filter recognizable | **Failed**, corrected below |

- **Defect A11Y-1 (corrected)**: in forced colours, the chosen status filter looked like the others, because background and ring are
  removed in that mode. `MyServices.tsx` now gives the chosen filter a border in that mode only (`forced-colors:border-2`). Retest: the
  border follows the selection, and the ordinary appearance has none.
- **Observation (not changed)**: the menu link of the current page has the same weakness. It is in the shell shared with Features 001 and
  002, each page still has its heading, and `aria-current` is set. The owner decides in T056.
- **Limits**: emulation is not a Windows contrast theme, and names in the accessibility tree are not what a person hears. T056 stays open.

| Checks after the correction | Result |
|---|---|
| ESLint, type check, production build | Passed |
| `verify-services.mjs --only us5,keylist`, 1280 px | Passed, 17 of 17. Run without a new `-Reset`: these two journeys only read `bt.svcmany` |
| PHPUnit, MySQL suite, Pint, Composer, other journeys and widths | Not repeated: reused. The only code change is one style class that has no effect outside forced colours; no backend file or dependency changed |

### PSGC data for T057

- `psa.gov.ph` still answers automated requests with HTTP 403. It was not worked around, no copy exists locally, and no dry run was
  possible. The reference file is unchanged and empty, so Face-to-face and Both still can't be published.
- Search-engine extracts mention an edition as of 30 September 2026 (third quarter of 2026). Not read at the source; the owner confirms the
  edition and licence there (quickstart §F).

## Mail journeys (T051, IR-01), 2026-12-30

Base: `573258d` plus the uncommitted changes of this scope. The mail service was the test mail catcher (research R14), Node.js 24.14.0.
Laravel sent every message over real SMTP to 127.0.0.1:1026.

| Run | Result |
|---|---|
| `-Reset`, `-Build`, `-Start` | Passed: database identity and grants, mail guard, listeners on 127.0.0.1 only |
| `verify-email.mjs`, complete, standard activation off | **Passed: 173 of 173**, 4 not run, 649 s, one uninterrupted run |
| `verify-email.mjs --only "Coach V13 V14"`, standard activation on | Passed: 23 of 23, 1 not run |
| `-ActivationBasisReport` | development 21 (14 fixtures of Feature 003 and 7 of this feature), local_standard 1, `activated` events local_standard 1 |
| `verify-auth.mjs`, `verify-profile.mjs`, now with a mail service | Passed: 115 of 115 and 21 of 21 |
| Mail catcher tests | Passed: 18 of 18 |
| `LauncherFixturesTest` | Passed: 3 tests, 53 assertions |
| Launcher refusals: unapproved Mailpit file, port 1026 in use, contradictory options, second mail service | Passed: each refused, and nothing was started |
| Pint, ESLint, type check, production build | Passed |
| Logs of every service, searched for links, tokens and test addresses (counts only) | None found |

**Not run, by design, the same four as in Feature 003**: V1 Coach notices (`verify-coach.mjs` covers them), V14 outside `local`, an expired
link, and an account that is not active (backend tests cover these three).

**Comparison with the accepted Feature 003 run (172 of 172)**

- A comparison of the check statements in the harness, before and after, shows that none is gone. Only the word "Mailpit" changed in
  some names.
- One check is new: the raw message has exactly a text part and an HTML part, no attachment and no other recipient. 172 + 1 = 173.
- The delivery failure and recovery journey (V2) can no longer be skipped for lack of a Mailpit path. It really stops and restarts the
  mail service.
- The previous run's list of check names was not kept, so the comparison uses the harness source and the totals.

**Independent reviews before the complete run**

| Reviewer | Result | Action |
|---|---|---|
| Security | Nothing blocking; one Low: the built-in SQLite module ignores the Node.js sandbox | Module switched off; the catcher refuses to start with it |
| QA | Nothing blocking; two tests added, three strengthened; one new check could pass if a field was missing | Check tightened |

**Harness defect corrected**: `verify-email.mjs` left its headless Edge and temporary profile behind, because Edge relaunches itself. It now
asks the browser to close and retries the removal. Corrected after the complete run; it changes only the clean-up, and a run of the 200%
zoom group (22 of 22) left nothing behind. `verify-auth.mjs` and `verify-profile.mjs` have the same defect, which was not changed; their
leftovers were removed by hand.

**IR-01**: resolved for automated testing. The blocked provider was replaced, no Windows protection was changed, and the mail journeys
passed. Known limitation: Windows still blocks Mailpit 1.35.1 on the owner's workstation, so a manual inbox with that file is not
available there.

**Reused, not repeated**: complete PHPUnit suite, MySQL suite and Composer checks (no application code, migration or Composer dependency
changed; `LauncherFixturesTest` was run alone), `verify-coach.mjs` 150 of 150 and `verify-services.mjs`. `npm audit` reports one moderate advisory
in `minimatch` (through `typescript-eslint`), older than this scope and not in the application.

## Superseded assertions of earlier features

Only assertions that the spec replaces were changed; each now states the exact new value.

| Where | Before | Now |
|---|---|---|
| Feature 002 PHPUnit tests | No services figure; first service "Coming soon" | Real count and state; new capabilities, routes, limits and migration listed |
| `verify-coach.mjs` J6n | A Suspended Coach has only `view_profile` | Only `view_profile` and `view_services` (FR-006) |
| `verify-coach.mjs` J3b, J9a | No digit in the Dashboard tiles; three checklist rows "Coming soon" | Published Services is exactly 0 for Coaches without services and no other tile has a figure; first service is "Not done yet", two rows stay "Coming soon" |

## Open prerequisites

Before owner acceptance of this feature:

- T056: screen-reader and forced-colours checks.
- T057: verified PSGC reference (quickstart §F) and manual acceptance (quickstart §E). Until the reference is installed,
  Face-to-face services can be drafted but not published.
- The Feature 004 migration on `brightpath_dev`, applied by the owner (quickstart §E, step 0).

Before public release: IR-02, IR-03, PR4-1 to PR4-5, a repeated `composer audit`, the geographic maintenance duty of
FR-067, and every open prerequisite in the `closure.md` of Features 001 to 003. None is resolved by this feature.
