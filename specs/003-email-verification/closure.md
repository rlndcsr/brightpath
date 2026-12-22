# Feature 003 Closure Record — Email Verification

**Feature**: `003-email-verification` · **Spec**: [spec.md](spec.md) · **Plan**: [plan.md](plan.md) · **Tasks**:
[tasks.md](tasks.md) · **Evidence**: [verification.md](verification.md) · **Prepared**: 2026-12-22 (Increment 4, T063; finalized at T064 acceptance, 2026-12-22)
by the implementation lead.

This record summarises; [verification.md](verification.md) is the authoritative evidence log and wins where they
differ. Nothing here was re-executed for closure.

## Status

| Item | Status |
|---|---|
| Increment 1 (T001 to T027): backend verification and branded email | Accepted by the owner, 2026-12-22 (commit `6519830`) |
| Increment 2 (T028 to T043): frontend verification and isolated browser verification | Accepted by the owner, 2026-12-22 (commit `fa56eea`) |
| Increment 3 (T044 to T053): standard Coach activation | Accepted by the owner, 2026-12-22 (commit `e1cb462`) |
| Increment 4 (T054 to T064): end-to-end verification and closure | Accepted by the owner, 2026-12-22 (T064); 11/11. Committed by the owner after T064 |
| Tasks | 64/64 (Increment 1 27/27, Increment 2 16/16, Increment 3 10/10, Increment 4 11/11) |
| Feature acceptance | **Accepted** by the owner on 2026-12-22 (T064) as complete **for local development** within the approved scope, including the four increments, the evidence, the reviews, T061, the missing-migration incident and recovery, the approved deviations, corrections and limitations, the FR-029 and FR-060 deferrals and the T062 disposition. Not an authorization for production deployment, production Coach activation or external email delivery |
| Local standard Coach activation (FR-046 to FR-052) | **Local development only.** Effective only when the environment is exactly `local` and `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION` is exactly `true`, with current-email verification evidence. Committed default `false` (`.env.example`); forced off in both PHPUnit configurations. A `local_standard` profile never becomes production-eligible (FR-050) |
| Public production release | **Blocked**: PR3-1 to PR3-9, PR-P1, Feature 002 PR2-2 to PR2-10 and Feature 001 PR-1 to PR-12 remain open |

Statuses: **Passed**, **Failed**, **Not run**, **Deferred**, **Not applicable**. "Passed" cites executed evidence
only. Owner-run and owner-attested results are labelled as such.

## Delivered scope

- **Verification records and tokens** (backend):
  - The `email_verifications` table (additive migration `2026_12_22_100000`).
  - 32-byte base64url tokens, stored only as their SHA-256.
  - Single use, 60-minute expiry, supersession by a newer sent link, binding to the current email address.
  - Pruning of unconsumed rows after 7 days (production scheduling is PR-P1).
- **Issuing and delivery**:
  - A verification email on registration and on request (`POST /api/v1/auth/email-verification`).
  - Per-account limits: 60 s cooldown and an hourly limit.
  - A reserve, deliver and finalize sequence with delivery outside the transactions and a 120 s finalize deadline.
  - An "unconfirmed" outcome when the SMTP hand-off fails.
  - A mail-transport allowlist (`VerificationTransport`) that refuses mailer `url` and legacy `driver` overrides.
- **Confirmation** (`POST /api/v1/auth/email-verification/confirm`):
  - Authenticated, active accounts only; POST only, with an explicit click (opening the link changes nothing).
  - An account-scoped lookup with one fixed generic `invalid` response.
  - A failed-attempt limit.
  - Atomic, idempotent verification with a consistent lock order.
- **Branded email** (D-EMAIL.16): HTML and plain-text parts; sender "BrightPath"; subject "Verify your email address |
  BrightPath"; first-name greeting, button, fallback link and expiry notice; no tracking or remote images.
- **Frontend**:
  - The `/verify-email` page: token in the URL fragment only, removed with `replaceState` and kept only in page state;
    `no-referrer` and `noindex`; sign-in on the page itself; "Switch account".
  - Every outcome state, plus the verification prompt with its countdown.
  - Real status on the dashboard, `/home` and the Coach Review step; the registration notice.
- **Standard Coach activation (local only)**:
  - Eligibility from current-email evidence (`EmailVerificationEvidence`), through the existing single activation path
    (FR-061).
  - An immutable `local_standard` activation basis, hidden from API responses.
  - The fictional-account pathway is kept and takes precedence.
  - The Review step explains that a verified email is a requirement, not an automatic activation.
- **Test isolation and tooling**:
  - `IsolatedMailManager` and `NetworkBlockedTransport` (test-only); MySQL concurrency suites.
  - Launcher test-Mailpit lifecycle and guards (SHA-256-pinned binary, loopback, ports 1026/8026, mail guard,
    `-StandardActivation`, count-only `-ActivationBasisReport`).
  - The `verify-email.mjs` harness; endpoint refusals in the Feature 001 and 002 harnesses.

No new dependency. One additive migration. Feature 001 and 002 artifacts are unchanged. Superseded entries are listed in
the spec's "Feature 001 and 002 Supersession" section.

## Increment summary

| Increment | Delivered | Key gates and evidence | Notable events (all recorded in verification.md) |
|---|---|---|---|
| 1 | Backend foundation, branded email, test mail isolation, MySQL concurrency suite | T021 targeted checks; T022 security review (Medium and Low fixed); T023 recovery and independent re-review (High and I1 fixed); T024 and T025 owner Mailpit setup and smoke test; T026 owner MySQL runs (run 1 failed, run 2 91/91, run 3 13/13) | **Incident**: one fictional test message reached the owner's local Mailpit before the isolation fix (contained, root cause fixed, closed). T026 run 1 failure: a stale Feature 002 rollback-count assumption, test corrected. V22 email-change scenario added with owner approval |
| 2 | Verification UI, launcher test Mailpit and guards, browser harness | T039 static checks; T040 guard checks; T041 browser runs 1 to 6 (complementary, no single 144/144 run); T042 security fixes L1 to L3; focused L2/L3 re-review (no material concern) | 8 recorded deviations accepted; unplanned start on a stale build (no evidence taken from it); TR-011 FR-021 gap found and covered by run 6 |
| 3 | Standard Coach activation, strict local-only setting | T050 targeted checks; independent security review (one Low, then corrected under the pre-T051 remediation; re-check: no findings); T052 and replacement browser runs; T051 owner MySQL 94/94 | Harness 1280 px check fixed; first-start launcher logs never inspected (replacement evidence taken); D-INC3.6 quickstart TC-6 correction |
| 4 | Integrated verification and closure | T054 to T061 (below); T062 closed by owner decision | Harness defect D-INC4.1 fixed; Env D workstation stall; duplicate guarded reset; T061 initial HTTP 500 (missing migration) and recovery |

## Final verification evidence

Counts are per execution, as recorded. Complementary runs are not added together into one run.

| Gate | Evidence | Status |
|---|---|---|
| Backend default suite (T054, at `e1cb462`) | `composer test`: 1777 tests, 1774 passed, 3 skipped (pre-existing Feature 002 platform fixtures; no Feature 003 skip), 0 failed, 15608 assertions | Passed |
| Formatting and Composer (T054) | `pint --test`, `composer validate`, `composer audit` (no advisories) | Passed |
| Route contract (T054) | 24 API routes; both verification routes carry the contract §0 middleware; no GET verification route | Passed |
| MySQL suite (AG-3, owner-run) | **T051**: one full run, 94/94, 1271 assertions, exit 0, at fingerprint `284416a8…b899`; 43 concurrency entries (41 contention scenarios with lock-wait evidence, 2 holder-only bootstrap checks). **T055**: the lead found `e1cb462` identical to that fingerprint; the owner confirmed that the evidence still applies, so there was no new run. Earlier runs (T026 run 2 91/91, run 3 13/13) were complementary executions at earlier code states and are historical | Passed (owner-run) |
| Frontend (T056) | `npm run lint`, `npx tsc --noEmit`, `npm run build` | Passed |
| Browser, isolated environment (T057, AG-4; headless Edge 159 over CDP) | Env A: `verify-coach.mjs` 150/150 (2 by-design not run), `verify-auth.mjs` 115/115, `verify-profile.mjs` 21/21. **Env E: `verify-email.mjs` 172/172 in one complete run** (4 by-design not run); a separate start with standard activation enabled: V13/V14 23/23 (1 not run); basis report consistent. Envs B and C failed 168/172 (harness defect D-INC4.1); Env D stalled at 146/149, then its retest passed 36/36 | Passed |
| Sensitive-data scan (T057) | Count-only, run before every stop: links, `token=`, tokens, recipients, 1025/8025 and passwords were all 0 in launcher logs and Feature 003 harness outputs. Documented exceptions: 14 fictional `example.com` addresses printed by design by the Feature 001 harnesses; one false positive in a migration name | Passed |
| Security (T058, independent `security-reviewer`) | No unresolved or new findings; every earlier finding is still resolved; fingerprints matched | Passed |
| Requirements (T059, independent `specification-reviewer`) | 46/46 scenarios; FR 59 passed and 2 deferred; SPR 12/12; TR 17/17; SC 15/15; V1 to V22; R1 to R19 | Passed |
| Owner manual acceptance (T061, `brightpath_dev`, owner-attested) | Every T061 step passed after recovery from an initial HTTP 500 (missing migration, below); Coach regression 49/49 | Passed after recovery (owner-attested) |
| Feature acceptance (T064) | Owner accepted Feature 003 for local development, 2026-12-22 | Passed (owner decision) |
| Optional manual checks (T062) | Not performed; closed by owner decision | Not run (PR3-5 and PR3-9 open) |

## Requirement status

| Group | Passed | Deferred | Not run | Failed |
|---|---|---|---|---|
| Acceptance scenarios US1 to US6 (46) | 46 | 0 | 0 | 0 |
| FR-001 to FR-061 | 59 | 2 | 0 | 0 |
| SPR-001 to SPR-012 | 12 | 0 | 0 | 0 |
| TR-001 to TR-017 | 17 | 0 | 0 | 0 |
| SC-001 to SC-015 | 15 | 0 | 0 | 0 |
| Quickstart V1 to V22 | 22 | 0 | 0 | 0 |

- **FR-029 (deferred)**: production email configuration, tracked as PR3-1 and PR3-2.
- **FR-060 (deferred)**: agents never run, script or observe the owner's journey. This held at every gate. The owner's
  journey itself was performed by the owner as T061.
- **Automated part only**: FR-042 and TR-011. Screen reader and forced colours are PR3-5. WCAG 2.2 AA is targeted, not
  claimed.
- **Content checked, rendering not**: the email content passes (SC-014). Rendering in real email clients is PR3-9.
- **Partly not run in the browser, covered by other layers**: the FR-021 expired and account-not-active outcomes
  (backend tests); V1 "Coach notices unaffected" (`verify-coach.mjs`); V14 non-local (backend tests).
- **SC-015**: no automated run touched `brightpath_dev`, the owner's account or the owner's Mailpit. The Increment 1
  incident is a closed historical exception.

## Owner manual acceptance (T061) and the missing-migration incident

The owner performed T061 personally on 2026-12-22, with their existing account and saved Coach draft. No agent ran,
scripted or observed it (FR-060).

1. **Initial failure.** The first verification request returned **HTTP 500** (SQLSTATE `42S02`, MySQL 1146,
   `app/EmailVerification/VerificationLimits.php:78`). `migrate:status` showed the Feature 003 migration
   `2026_12_22_100000_create_email_verifications_table` pending in `brightpath_dev`. This was an omission in preparing
   the environment, not an application defect. The quickstart E procedure and the lead's T061 instructions also
   lacked a migration-readiness step.
2. **Recovery.** The owner applied the pending migration personally, under their own authority, and repeated the
   journey. No code changed. This was not an uninterrupted first-attempt pass.
3. **Results after the recovery** (owner-attested): every journey step from sending to explicit activation passed. The
   Coach regression passed 49/49 (profile 8, photos 10, lifecycle 19, workspaces and sessions 12).
4. **Evidence specificity, kept as recorded**:
   - (a) The owner reported that the verification status updated without signing in again, but did not separately
     report "Verified" on the dashboard and on the Review step.
   - (b) That nothing reached the external mailbox is a conclusion supported by the confirmed configuration (SMTP to
     the loopback Mailpit, no URL override). It is not a separate observation.
5. **Privacy.** A local verification link appeared in the owner's conversation during testing. It is not reproduced
   anywhere; that token was then consumed by the successful confirmation.
6. **Cleanup and owner decisions.**
   - The message was deleted, the inbox confirmed empty, Mailpit stopped, and no listener remained on 1025 or 8025.
   - The local setting is intentionally kept `true` in the owner's development configuration; the application default
     stays `false`. No production activation is authorized.
7. **Limits.** This proves the local journey only. It is not evidence of external delivery, of real mailbox ownership,
   or of production verification (FR-047, FR-050).

## Process improvement: migration readiness (owner-approved, 2026-12-22)

Required preparation for every future owner manual acceptance against a persistent database. It describes a procedure;
it is not an authorization to perform database operations.

1. Confirm the intended application environment and database: the effective `app()->environment()` and the configured
   database name, read without printing secrets.
2. Run `php artisan migrate:status`, which is read-only.
3. Identify every pending migration, and in particular those of the feature under acceptance.
4. Before any migration is applied to the development database, obtain the owner's authorization. The owner applies it
   personally; agents never do so without explicit authorization (CLAUDE.md §6, §7).
5. Run `migrate:status` again and confirm that nothing required is pending, before functional acceptance starts.

**Documentation changes** (owner-approved and applied at T064, 2026-12-22):

- **`quickstart.md` section E**: insert, before step 1,

  > 0. Migration readiness: confirm the environment is `local` and the database is `brightpath_dev`; run
  > `php artisan migrate:status`; if any migration is pending, apply it yourself only after deciding to (owner action),
  > then re-run `migrate:status` and confirm nothing required is pending before continuing.

- **`CLAUDE.md` §7**: add one bullet under "Backend testing requirements" or "Verification rules":

  > - Owner manual acceptance against a persistent database (e.g. `brightpath_dev`) starts with a migration-readiness
  >   check: confirm the environment and database, run `php artisan migrate:status`, and have the owner apply any
  >   pending migration (owner authorization required) and confirm completion before functional testing.

- **Future feature quickstarts and tasks**: include the same step in every owner manual-acceptance procedure.

## Release prerequisites (all open unless stated)

### Feature 003

| # | Item | Status |
|---|---|---|
| PR3-1 | Production email provider, sender identity and credentials through approved secret-safe configuration | Open |
| PR3-2 | Deliverability (sender authentication), bounce and failure monitoring, support handling | Open |
| PR3-3 | Rate-limit keying behind the chosen hosting proxies | Open |
| PR3-4 | F001 OD-3 duplicate-email disclosure revisited before public registration | Open |
| PR3-5 | Manual screen-reader and forced-colours verification of the verification journeys | Open. T062 was closed as optional, not performed (owner decision, 2026-12-22); the decision does not satisfy PR3-5 |
| PR3-6 | HTTPS for verification links and Secure cookies in production | Open |
| PR3-7 | Local capture not used, and unable to receive mail, in any production environment | Open |
| PR3-8 | Both local activation pathways unavailable in production (extends F002 PR2-4) | Open |
| PR3-9 | Branded email rendering in owner-selected real email clients, HTML and plain text | Open. Same T062 decision; Mailpit preview is not a client test |
| PR-P1 | Production scheduling and monitoring of `model:prune` for verification records | Open |

### Feature 002 and Feature 001

- **Feature 002 PR2-1** (email verification implemented and required for production activation): **satisfied for
  development only**, by the owner's acceptance of Feature 003 (T064, 2026-12-22). It is not satisfied for production:
  production activation stays blocked by PR2-2, PR2-3 and PR2-4, plus PR3-1 to PR3-9. The Feature 002 closure record is
  not modified (Feature 001 and 002 files are unchanged by Feature 003).
- **Feature 002 PR2-2 to PR2-10**: unchanged; status as in `specs/002-coach-onboarding/closure.md` (PR2-8 done in
  development and to be repeated on the release candidate).
- **Feature 001 PR-1 to PR-12**: unchanged; as recorded in `specs/001-account-foundation/closure.md`.
- **Release review**: public release also requires repeating `composer audit` and the frontend dependency review.

## Known limitations and deviations (accepted, carried forward)

### Design limitations

- SMTP acceptance is not mailbox delivery, and bounces are invisible (FR-026).
- SMTP and the database cannot commit atomically. In the PD-A windows a delivered email can carry a dead link; the user
  is told delivery is unconfirmed and can recover by resending.
- Registration waits for the SMTP hand-off (bounded at 10 s).
- The token lives only in page state, so a reload, navigation away or closing the tab loses it (TC-1). The user reopens
  the link.
- Verification evidence is application-level: unrestricted database write access could forge it (PD-D).
- Locally captured verification never proves external mailbox ownership.

### Verification limitations

- **Owner-reported evidence**: the MySQL results (T026, T051, confirmed for T055) and the T024, T025 and T061 results
  came from the owner. The agent inspected the concurrency evidence file for T051.
- **Mail isolation** in tests is application-level, not an operating-system network sandbox. Deletion of the Increment
  1 incident message from the earlier Laragon Mailpit instance was not established.
- **Browser evidence**:
  - Increment 2 was complementary runs. Increment 4 Env E is the single complete run.
  - Increment 3's original first-start launcher logs were never inspected; replacement evidence exists.
  - Launcher L2 and L3 failure paths are verified by inspection only. The process-handle improvement was deferred.
  - The launcher does not check build freshness; the documented order is `-Build` before `-Start`.
- **Not run in the browser by design**: the FR-021 expired and account-not-active outcomes; non-local refusal (V14).
  All are covered by backend tests.
- **Accessibility**: WCAG 2.2 AA is targeted, not claimed. Manual screen-reader and forced-colours checks were not
  performed (PR3-5).
- **Playwright MCP** cannot launch on this workstation (Windows Application Control blocks its Chromium). The headless
  Edge harnesses are used instead. Resolution needs an owner decision.
- **SC-003 timing** (4.1 s) is a controlled automated measure, not a real-user usability measure.

### Increment 4 events, accepted by the owner (2026-12-22)

- **D-INC4.1**: the FR-021 step reused V11's account key. Envs B and C failed 168/172 (harness-only). The harness was
  fixed and now refuses duplicate keys; the retest was 172/172.
- **Env D workstation stall**: CDP timeouts, then a passing retest.
- **Duplicate guarded reset**: a `-Reset` ran twice in Env A.
- **T055 order deviation**: T057 ran before the owner confirmed T055.
- **T061 missing migration**: described above.

### Deviations recorded per increment

See verification.md: Increment 2's eight deviations, Increment 3's accepted deviations, and D-INC3.6.

## Final repository and task state (at T064)

- **Branch and commit**: `003-email-verification` at HEAD `e1cb462`. Increment 4 is committed by the owner after T064.
- **Working tree**:
  - `frontend/scripts/verify-email.mjs` (D-INC4.1, SHA-256 `0918ae44…ec92`), `tasks.md`, `verification.md`,
    `quickstart.md` (section E step 0) and `CLAUDE.md` (§1, §2, §7) modified.
  - `closure.md` new (untracked).
- **Application code**: identical to `e1cb462` (fingerprint `284416a8…b899`); no application change in Increment 4.
- **Tasks**: 64/64. Increment 1 27/27, Increment 2 16/16, Increment 3 10/10, Increment 4 11/11.
- **Test databases**: `brightpath_browser_test` holds the Env E post-run state, so run `-Reset` before the next harness
  session. `brightpath_test` and `brightpath_browser_test` stay retained by the owner's earlier decision.
- **Owner environment**: `brightpath_dev` now has the Feature 003 migration, which the owner applied during T061.

## `CLAUDE.md` §2 update (owner-approved; applied at T064, 2026-12-22)

Previous text (§2, last paragraph):

> Backend business logic, schemas and API contracts exist only where an approved feature has
> implemented them (`specs/001-account-foundation/`, `specs/002-coach-onboarding/`). Treat each
> feature's artifacts as the source for what is built; everything else still needs the SDD workflow.
> Feature 001 (account foundation) and Feature 002 (Coach onboarding and management, accepted by the owner
> 2026-12-21) are implemented; each `closure.md` lists its open public-release prerequisites, which still
> block production release. Coach activation is development-only (Feature 002 FR-104).

Applied text (acceptance date 2026-12-22):

> Backend business logic, schemas and API contracts exist only where an approved feature has
> implemented them (`specs/001-account-foundation/`, `specs/002-coach-onboarding/`,
> `specs/003-email-verification/`). Treat each feature's artifacts as the source for what is built;
> everything else still needs the SDD workflow.
> Feature 001 (account foundation), Feature 002 (Coach onboarding and management, accepted by the owner
> 2026-12-21) and Feature 003 (email verification, accepted by the owner 2026-12-22) are implemented; each
> `closure.md` lists its open public-release prerequisites, which still block production release. Coach
> activation is local-development-only: the fictional-account pathway (Feature 002 FR-104) and the standard
> pathway for verified accounts (Feature 003 FR-046 to FR-052; `local` environment and an explicit `true`
> setting only). Local email capture (Mailpit) is not proof of mailbox ownership.

Also applied:

- **§1 "Existing docs"**: change "(001 account foundation, 002 coach onboarding)" to "(001 account foundation, 002
  coach onboarding, 003 email verification)".
- **§7**: the migration-readiness bullet above.

No rule changes.
