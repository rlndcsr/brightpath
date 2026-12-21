# Feature 002 Closure Record — Coach Onboarding and Management

**Feature**: `002-coach-onboarding` · **Spec**: [spec.md](spec.md) · **Tasks**: [tasks.md](tasks.md) · **Evidence**:
[verification.md](verification.md) · **Prepared**: 2026-12-21 (Increment 5, T095 to T097) by the implementation lead.

## Status

| Item | Status |
|---|---|
| Increments 1 to 4 | Closed and accepted by the owner (2026-12-19, 2026-12-20, 2026-12-21, 2026-12-21); 89/89 tasks |
| Increment 5 (T090 to T097) | Closed; 8/8 tasks. T090 and T093 owner-performed |
| Feature acceptance (SC-013) | **Accepted** by the owner on 2026-12-21, including the documented limitations and deviations. Feature 002: 97/97 tasks |
| Development activation (FR-104) | **Development-only**. `dev_coach_activation` defaults to `false` and `dev_coach_accounts` to empty in committed configuration; the exception works only in the `local` environment for allowlisted fictional accounts, records a durable development activation basis, and never grants production eligibility. No workflow converts a development-activated profile into a production-eligible one |
| Public production release | **Blocked** (PR2-1 to PR2-10 open; UD-1 to UD-5, UD-7, UD-8 unresolved; Feature 001 PR-1 to PR-12 unchanged) |

Statuses follow TR-025 and quickstart §8: **passed**, **failed**, **deferred**, **untested**. "Passed" cites executed
evidence only; owner-run results are labelled as such.

## Requirement status (SC-012, TR-025)

### Functional requirements (FR-001 to FR-109)

| Requirements | Status | Evidence |
|---|---|---|
| FR-001 to FR-007 (account model, relationship) | passed | Increment 1 domain and migration tests (`composer test`); MySQL schema and constraint tests (TR-001, TR-002) |
| FR-008 to FR-013 (eligibility, activation gating) | passed | `DevelopmentActivationTest`, `CoachActivationTest`, capability matrix; production eligibility fails closed (FR-104). FR-012: T094 diff search |
| FR-014 to FR-025 (visual direction, onboarding information, validation) | passed | `CoachFieldValidationTest` (exact, one below, one above), harness J1, J4; baseline reconciliation (T095) |
| FR-026 to FR-037 (drafts) | passed | Draft endpoint tests, harness J1 (resume on a second profile), J2 |
| FR-038 to FR-042 (activation) | passed | Activation tests (single event, draft consumed, atomic rollback), harness J3; concurrent part: T090 |
| FR-043 to FR-052 (profile view and modal) | passed | `CoachProfileTest`, harness J4 (incl. focus return, Increment 3 correction) |
| FR-053 to FR-063 (photo) | passed | Photo store, lifecycle and prune tests; quickstart §4 matrix; harness J5; photo worker scenarios (T090) |
| FR-064 to FR-070 (completeness, checklist) | passed | `CoachDashboardTest`, completeness tests (70/73/100), harness J3 Increment 3 part, J9 |
| FR-071 to FR-078 (workspaces, navigation) | passed | Harness J6, J8; FR-075 switcher defect corrected in Increment 5 (D1 below) and asserted by new harness record J1a2 |
| FR-079 to FR-092 (lifecycle, matrix, restrictions) | passed | `CoachLifecycleTest`, `CoachRestrictionTest`, `CapabilityMatrixTest`, `RestrictionConfidentialityTest`; harness J6, J7; lifecycle and restriction worker scenarios (T090). FR-085, FR-090, FR-092 operational mechanism: deferred to PR2-10 by design (FR-106) |
| FR-093 to FR-099 (verification and trust foundations) | passed | Statuses stay "not verified"; harness J9; T094 (FR-099 search) |
| FR-100, FR-101 (baseline reconciliation, supersession) | passed | T095 below |
| FR-102 to FR-107 (eligibility changes, restriction foundation, no operator tools) | passed | `CoachEligibilityChangeTest`, `RouteInventoryTest` (16 Coach routes, no administrative route); FR-104 above |
| FR-108 (unsaved changes, D-TECH.11; edit-permission revocation) | passed, with documented untested cases | Harness J2, J4 (a), (c), (d) asserted; (b) recorded per browser. **Untested**: J2d account deactivated mid-session (no endpoint or fixture); an open confirmation closing on a revocation signal (cannot be triggered while modal) |
| FR-109 (concurrency and stale requests) | passed: SQLite and MySQL parts; passed (T090 owner-run 79/79; overlap evidence inspected) | `StaleRequestTest` and SQLite stale scenarios; MySQL worker scenarios (T090) |

### Security and privacy requirements (SPR-001 to SPR-012)

| Requirements | Status | Evidence |
|---|---|---|
| SPR-001 to SPR-012 | passed | Endpoint security set in `composer test` (ownership on all 16 routes, CSRF, no-store, rate limits, confidentiality); focused reviews in Increments 1 to 3; Increment 4 lead review; T094 closing review (11/11 items, no findings) |

### Testing requirements (TR-001 to TR-031)

| Requirement | Status | Evidence |
|---|---|---|
| TR-001, TR-002 | passed: SQLite and MySQL (schema, constraint and rollback) parts; passed (T090 owner-run 79/79; overlap evidence inspected) | SQLite suite; MySQL migration, constraint and rollback tests (T090) |
| TR-003, TR-004 | passed: logic and concurrent parts; passed (T090 owner-run 79/79; overlap evidence inspected) | Draft and activation tests; harness J1, J3; concurrent activation worker scenarios (T090) |
| TR-005, TR-006 | passed | Field validation and ownership tests |
| TR-007 | passed: logic and concurrency parts; passed (T090 owner-run 79/79; overlap evidence inspected) | Stale-request tests (SQLite); worker scenarios (T090) |
| TR-008, TR-031 | passed | Development activation tests (flag, allowlist, environment, domain) |
| TR-009 | passed | Photo tests and §4 matrix; 3 symlink cases **untested** (Windows without elevation; junction equivalents passed) |
| TR-010 | passed | Completeness tests; harness J3, J9 |
| TR-011, TR-012 | passed | Lifecycle, restriction and eligibility tests; harness J6, J7 |
| TR-013 | passed (T090 owner-run 79/79; overlap evidence inspected) | T090 |
| TR-014 | passed | T091: lint, `tsc --noEmit`, build (re-run after the D1 correction) |
| TR-015 to TR-021, TR-023 | passed: T092 full run 150/150 PASS, 9 INFO, 2 NOT RUN (J2d account deactivated mid-session; confirmation closing on revocation, both untested); no KI-1 recurrence observed | T092 |
| TR-022 | passed: Feature 001 PHPUnit inside `composer test`; `verify-auth.mjs` 115/115, `verify-profile.mjs` 21/21 | Feature 001 PHPUnit inside `composer test` (T091); Feature 001 harnesses (T092) |
| TR-024 | passed (owner-performed): screen reader and forced colours on onboarding, the modal, the lifecycle confirmations and the Suspended interface, no issues reported. WCAG 2.2 AA targeted, not claimed | T093 |
| TR-025, TR-026 | passed | This record; checklists below |
| TR-027 to TR-030 | passed | Capability matrix, route inventory (no administrative route), upload and exposure tests, session tests |

### Success criteria (SC-001 to SC-016, quickstart §8.1)

| SC | Status | Evidence |
|---|---|---|
| SC-001 | passed | J1, J3 both parts |
| SC-002 | passed | J1; draft tests |
| SC-003 | passed: SQLite and MySQL parts; passed (T090 owner-run 79/79; overlap evidence inspected) | SQLite repeat 409; MySQL "10 concurrent activations" and "activation against discard" with overlap (T090) |
| SC-004 | passed | Development activation matrix, lifecycle eligibility tests |
| SC-005 | passed | Completeness tests; J4, J9 |
| SC-006 | passed | J9; dashboard tests |
| SC-007 | passed | Ownership, protected keys, capability matrix, route inventory |
| SC-008 | passed: SQLite, §4 and photo concurrency parts; passed (T090 owner-run 79/79; overlap evidence inspected) | §4 validation (GPS removed), prune matrices; photo worker scenarios (T090) |
| SC-009 | passed: J10 (five widths, keyboard-only) and §7 manual checks (owner-performed, T093) | J10 (five widths, keyboard); §7 manual checks (T093) |
| SC-010 | passed | FR-079 matrix tests; J6, J7 |
| SC-011 | passed (no KI-1 recurrence observed; KI-1 itself unresolved, PR2-9) | Feature 001 suites (T091, T092); KI-1 repeats on Coach routes (J8) |
| SC-012 | passed | This record: every FR, SPR, TR and SC has a status |
| SC-013 | passed | Increments 1 to 5 and Feature 002 accepted by the owner (2026-12-19 to 2026-12-21) |
| SC-014 | passed | Eligibility loss and restoration tests |
| SC-015 | passed: logic cases and every MySQL worker scenario with overlap evidence; passed (T090 owner-run 79/79; overlap evidence inspected) | Stale and invariant tests (SQLite, logic only); every worker scenario with overlap evidence (T090) |
| SC-016 | passed | Restriction confidentiality tests (every response); J6 Suspended |

## Baseline reconciliation and supersession (T095; FR-100, FR-101, FR-012, FR-099)

Reviewed against `ff079d7` and the spec's "Existing UI Baseline" and "Feature 001 Contract Supersession" sections
(specification reviewer, read-only, 2026-12-21; verified by the lead).

| Item | Result |
|---|---|
| Become a Coach page; four-step onboarding with live preview; dashboard layout; Coach navigation with Coming soon items | Preserved as specified; content now backend-confirmed |
| Baseline gaps: in-memory state and fake completion, edits without Save/Cancel, field limits, 10 languages, duplicate links, any `image/*` photo, client-only access, missing restricted states, unsaved-changes confirmation | Each replaced as recorded (backend state, modal editor, `data.ts` limits, 16-language catalog, normalized duplicate key, jpeg/png/webp ≤ 2 MiB with released previews, `CoachGate`/`StatusPanel`/`LifecyclePanel`, `NavigationBlocker`) |
| Baseline gap "switcher marks Learner as current during Coach onboarding" (FR-075, US3 scenario 8) | **Was not corrected — defect D1, corrected in Increment 5**: `DashboardShell.tsx` now derives the switcher's current workspace from the route (`/coach…` → Coach), while the onboarding sidebar keeps the Learner navigation with "Become a Coach". New harness record J1a2 asserts `Coach (current workspace)` on onboarding |
| Prototype content | `frontend/src/data/tutors.ts` is used only by the public `/coaches`, `/coaches/[id]`, `/` pages and their components; no Coach page imports it |
| FR-012, FR-099 | No date of birth, age, identity-document or evidence-file field or upload; no Terms, agreement, consent or legal control or wording in onboarding or profile management. Only read-only "not verified" verification rows and a disclaimer that BrightPath does not verify identity. Confirmed by the T094 diff search |
| Supersession rows 1 to 3 and the Sign Out note | Reflected: `BecomeCoachActions.tsx` (row 1), `DashboardShell.tsx` Learner "Become a Coach" for `none`/`draft` only (row 2), `HomeView.tsx` card by state (row 3), `SignOutButton.tsx` and `AccountMenu.tsx` through `guardedNavigate` |
| Feature 001 harness changes | Only for superseded entries (`verify-auth.mjs`: `GET /api/v1/coach` allowed; `verify-profile.mjs`: M2 `aria-current="page"`, labelled navs, final `navSample`); no product assertion removed |

**T095 result**: passed after the D1 correction (retested in T092).

## Pre-release checklist (TR-026)

### Feature 002 (PR2-1 to PR2-10) — all open

| # | Item | Status |
|---|---|---|
| PR2-1 | Email verification implemented and required for production activation (UD-2) | Open |
| PR2-2 | Age eligibility and minors policy approved and enforced (UD-1) | Open |
| PR2-3 | Legal agreements and consent approved and implemented (UD-3) | Open |
| PR2-4 | Production eligibility enforcement; development exception confirmed unavailable in production (UD-4) | Open |
| PR2-5 | Draft, photo and audit retention, deletion and data subject rights (RA 10173, UD-7) | Open |
| PR2-6 | Production photo storage and hosting decided and verified private (UD-8) | Open |
| PR2-7 | Verification provider selected before any verification workflow or paid booking (UD-5) | Open |
| PR2-8 | Manual screen-reader and forced-colours verification of Coach journeys (TR-024) | Done for Feature 002 in development (T093, owner-performed, 2026-12-21); repeat on the release candidate before public release |
| PR2-9 | KI-1 resolved or confirmed absent on a production-like server, including Coach routes | Open |
| PR2-10 | Approved operational mechanism for applying and lifting restrictions, with operator authorization (FR-085, FR-090, FR-092, FR-107) | Open (future feature) |

### Feature 001 (PR-1 to PR-12)

Unchanged by Feature 002 (`specs/001-account-foundation/closure.md` has no diff on this branch); carried forward as
recorded there.

### Production PHP requirements (TD-23)

Verified at hosting time (deferred decision): `upload_max_filesize` ≥ 3M, `post_max_size` ≥ 4M, `memory_limit` ≥
256M, GD with JPEG, PNG and WebP, `zlib`, `exif`, `fileinfo`. The local Windows build is not proof of Linux codec
support. No production photo root is approved until UD-8; the directory validator refuses production locations.

## Unresolved decisions and public-release blockers (carried forward unchanged)

| ID | Decision | Status |
|---|---|---|
| UD-1 | Age eligibility and minors policy | Unresolved; production activation blocked; no date of birth collected |
| UD-2 | Actual email verification | Unresolved; production activation blocked |
| UD-3 | Legal agreements and consent | Unresolved; no acceptance controls or claims |
| UD-4 | Production eligibility enforcement prerequisites | Unresolved; production activation, resume and reactivation fail closed |
| UD-5 | Verification provider | Unresolved; statuses stay "not verified" |
| UD-6 | Language catalog | Resolved 2026-12-10 (16 languages, FR-019) |
| UD-7 | Retention, deletion and data subject rights | Unresolved; no expiry or deletion |
| UD-8 | Production storage and hosting | Unresolved; local development storage only |
| UD-9 | Technical representation of statuses and restrictions | Decided in the plan |

Public release additionally requires repeating `composer audit` and the frontend dependency review before release.

## Final review (T097)

| Check | Result |
|---|---|
| `git diff --check` | passed, exit 0 |
| Untracked files (`closure.md`) trailing whitespace | passed, 0 lines |
| Increment 5 diff against scope | Product change limited to the D1 correction (`frontend/src/components/dashboard/DashboardShell.tsx`, switcher mode only); harness `frontend/scripts/verify-coach.mjs` (new J1a2, J2a prefix match); records `tasks.md`, `verification.md`, `closure.md`; `CLAUDE.md` status update (owner-approved). No backend change, dependency, configuration, schema or design change |
| Feature 002 diff (`95553d6..HEAD` plus the above) | Reviewed through T094 (security, 11/11) and T095 (scope and supersession); matches the approved scope |
| Recorded processes | Browser-test instances stopped by recorded PID after re-verification; ports 8001 and 3001 free |
| AG-5 cleanup | **Not performed, by owner decision (2026-12-21)**: `brightpath_test` and `brightpath_browser_test` and their accounts are retained for future isolated feature verification. T097 makes AG-5 cleanup "only as the developer directs", so retention is not a conflict with a mandatory requirement; it departs, by the owner's decision, from the plan's Cleanup row ("dropped by the developer at feature end"). Neither database was dropped, reset or modified at closure; the browser-test photo root was not cleared. Removal stays an owner action |
| `CLAUDE.md` update | Applied with the owner's approval (2026-12-21): Feature 002 recorded as implemented and accepted (§1, §2, §6), the retained isolated test databases (§6), and the Playwright MCP limitation (§7). No rule changed |
| SC-013 acceptance of Increment 5 and of Feature 002 | **Accepted** by the owner on 2026-12-21, including the documented limitations and deviations |

## Known limitations and deviations (accepted, carried forward)

- **Untested cases** (never counted as passed): 3 symlink cases (Windows without elevation; junction equivalents
  passed); J2d account deactivated mid-session (no endpoint or fixture); an open unsaved-changes confirmation closing on
  a revocation signal (cannot be triggered while the confirmation is open).
- **Browser-controlled navigation** (D-TECH.11): reload and tab close request `beforeunload`; Back and Forward lose
  unsaved input without a dialog. Recorded per browser (headless Edge), not asserted.
- **KI-1** did not recur in the Feature 002 runs, but remains unresolved (PR2-9).
- **Owner-reported evidence**: every MySQL suite result (T046, T053, T080, T089, T090) and the T093 manual checks were
  performed by the owner and recorded from the owner's report; the agent inspected the concurrency evidence file.
- **Concurrency evidence limits**: `Innodb_row_lock_current_waits` is server-wide (no per-connection attribution);
  deadlines are wall-clock, so machine sleep fails a run. Late finalize after a prune and capability loss at finalize
  are single-process only. All evidence is from Windows 11, PHP 8.3.30 and MySQL 8.4.3.
- **Playwright MCP** cannot launch on this workstation: Windows Application Control blocks its bundled Chromium
  (`chrome.dll`, 0x11C7). Recorded, not fixed; the repeatable harnesses use headless Edge. Resolution needs an owner
  decision.
- **Accessibility**: WCAG 2.2 AA is targeted, not claimed. Manual checks were done in development; repeat them on the
  release candidate (PR2-8).
- **Deviations recorded per increment** in verification.md (for example 404 versus 403 for routes without a profile,
  strict-rule messages on profile saves, test-written-with-implementation process deviations, the D1 correction in
  Increment 5).
- **Test databases retained** (owner decision); `brightpath_browser_test` holds post-reset fixture state, so run
  `-Reset` before the next harness session.
