# Implementation Plan: Coach Onboarding and Management

**Branch**: `002-coach-onboarding` | **Date**: 2026-12-10; corrected 2026-12-11 | **Spec**: [spec.md](spec.md)
(accepted, `29ba064`)

**Input**: the accepted Feature 002 specification (9 user stories, 100 scenarios, FR-001 to FR-109, SPR-001 to SPR-012,
TR-001 to TR-031, SC-001 to SC-016), the constitution v1.2.0, `CLAUDE.md`, the Feature 001 artifacts, the repository
at `29ba064`, the earlier backend assessment and reconciliation (inputs only), and the technical plan review of
2026-12-11.

**Status**: **accepted by the developer (2026-12-11; committed in `1493d1d`)**: technical decisions D-TECH.1 to
D-TECH.10 approved, corrections applied, the D-TECH.11 specification clarification (FR-108 browser-controlled
navigation) applied. Two details approved with the acceptance are recorded in the artifacts: edit-permission
revocation closes the profile editor without confirmation (ui-routes §6.1), and the success-criteria evidence map
(quickstart §8.1). Tasks are generated in [tasks.md](tasks.md); the mandatory `/speckit-analyze` follows before any
implementation.

- This plan authorizes no implementation, database or account creation, dependency installation, migration,
  environment change, worktree, branch or process launch.
- The infrastructure in TD-15 and TD-16 is approved **at the design level only**. Creating it needs separate developer
  authorization (see "Implementation-time approvals").
- `/speckit-tasks` and the mandatory `/speckit-analyze` follow only after the developer accepts this corrected plan.

**Artifacts**:

- [research.md](research.md): decisions R1 to R21;
- [data-model.md](data-model.md): schema, ER diagram, photo and lifecycle state models, capability mapping,
  migrations, constraints and invariants;
- [contracts/coach-api.md](contracts/coach-api.md): 16 REST endpoints;
- [contracts/ui-routes.md](contracts/ui-routes.md): routes, navigation protection, dialogs and behaviour;
- [quickstart.md](quickstart.md): the validation guide.

## How to read this plan

| Label | Meaning |
|---|---|
| **Approved requirement** | In the accepted spec (FR, SPR, TR, SC, OD, CR, BL, M, DA). Not reopened here |
| **Existing constraint** | Already approved: the constitution, the stack, Feature 001 conventions and closure decisions |
| **TD-n** | A technical decision. TD-1 to TD-25 are approved through the D-TECH groups below, with the recorded corrections |
| **D-TECH.n** | A developer approval group (2026-12-11) |
| **C-1, B-n, M-n** | Findings of the technical plan review of 2026-12-11, all approved for correction (D-TECH.10). These M-n identifiers are distinct from the spec's own M-1 to M-12 |
| **Deferred (stakeholder)** | UD-1 to UD-9, not decided here |
| **Public-release blocker** | PR2-1 to PR2-10, and the Feature 001 `closure.md` checklist |

## Approval record (D-TECH.1 to D-TECH.10)

The developer approved all ten decision groups on 2026-12-11. The original TD identifiers and rationale are preserved
in "Technical decisions" below; each TD now names its approval group.

| Group | Approved scope | TDs | Corrections applied |
|---|---|---|---|
| D-TECH.1 Database and backend architecture | Seven tables; five additive migrations; validated JSON drafts; normalized profile information; domain actions under `app/Coach`; explicit application-enforced invariants | TD-1, TD-2, TD-4 | M-14 (application-enforced immutability), M-15 |
| D-TECH.2 API and authorization | 16 endpoints; Feature 001 response conventions; POST action endpoints; body conflict tokens; centralized eligibility and capability checks; rate limits; explicit response allowlists; restricted Coach response protections | TD-5, TD-6, TD-7, TD-13, TD-14 | M-2, M-5, M-14 (404 versus 409, activation order, entry versus lifecycle, TD-14) |
| D-TECH.3 Concurrency and lifecycle | Account-row locking; consistent lock order; draft identity and revision tokens; profile revision; lifecycle revisions for Pause, Resume and Reactivate; Deactivate against the committed state; transactional lifecycle audit records | TD-3, TD-17, TD-18, TD-22 | M-1, M-2 |
| D-TECH.4 Professional photo architecture | Strict validation and rejection; GD sanitization and re-encoding; one unreferenced staged photo per account; dedicated private storage; recoverable pending deletion; hardened orphan cleanup; owner-only retrieval | TD-8, TD-20, TD-23 | C-1, B-1, B-3, M-3, M-4, M-14 (output size) |
| D-TECH.5 Shared security infrastructure | Disabling Laravel local file serving; safe database error log redaction; Feature 001 regression protection; route inventory and sensitive-information tests | TD-9, TD-10 | M-5, M-6 |
| D-TECH.6 Frontend integration | `/coach/profile`; native dialog editor; explicit Save and Cancel; unsaved-changes navigation safeguards; documented browser limitations consistent with the spec | TD-19, TD-21 | M-7, M-8, M-9 |
| D-TECH.7 Testing infrastructure (design level only) | Dedicated MySQL integration database; dedicated browser-test database; separate restricted accounts; independent PHP concurrency workers; isolated browser-test processes; fictional fixtures; dedicated test storage | TD-15, TD-16 | B-2, M-10, M-11 |
| D-TECH.8 Validation and catalogs | Unicode normalization; case-folded skill uniqueness; consistent character counting; language and learning-area codes; portfolio URL rules; generated image fixtures | TD-11, TD-12, TD-24 | — |
| D-TECH.9 Implementation sequencing | Five increments; MySQL verification as an Increment 1 exit criterion; browser-test infrastructure from Increment 2; security and authorization tests with each exposed endpoint; single-owner shared files | TD-25 | M-12, M-13 |
| D-TECH.10 Final plan corrections | C-1, B-1 to B-3, M-1 to M-15 and the additional TD-9 and TD-10 safeguards | All affected TDs | See "Corrections log" |
| D-TECH.11 Browser-controlled navigation clarification (Option A) | A narrow specification clarification: FR-108 distinguishes application-controlled from browser-controlled navigation, documents the best-effort limits (no guaranteed dialog or warning; Back and Forward between application pages may proceed without either; saved backend information intact) and gives mandatory authentication and authorization redirects precedence. FR-045, US1, US4, edge cases, TR-015, TR-016 and traceability updated | None new; confirms the design behind TD-21 | Resolves "Specification observations" item 4 (M-8) |

All 25 TDs are covered: 3 + 5 + 4 + 3 + 2 + 2 + 2 + 3 + 1 = 25. D-TECH.11 adds no TD and changes no technical
decision; it aligns the accepted specification with the approved TD-21 design.

## Corrections log (technical plan review, 2026-12-11)

| Finding | Correction | Where |
|---|---|---|
| C-1 Photo cleanup and reset safety | Fixed per-environment roots (no free-form configuration), canonical path checks, refusal of dangerous locations, a marker that is necessary but never sufficient, strict generated names, no recursion, no links followed, re-validation before each batch, database conditions before every deletion. Upload liveness from the state machine, never file age. Negative tests with surviving decoys | research R10; data-model §3.1; quickstart §4; this plan, "Professional photo architecture" |
| B-1 Staged-photo lockout | One unreferenced staged photo per account; a new upload supersedes it; successful saves, activation and draft discard retire staged photos; superseded photos are terminal and give 409 on attach; no cap error exists | research R10; data-model §3.1, §9; contracts §2.3, §2.4, §3, §4.2, §5; ui-routes §6.2; quickstart §3, §4 |
| B-2 MySQL concurrency evidence | Independent PHP worker processes through `proc_open`, a barrier, a holder with timing evidence, real domain actions, bounded timeouts, termination of own processes only, committed-state and event checks. Capability checks; untested (never passed) if child processes are blocked; concurrent web server as the fallback | research R16; quickstart §3; this plan, "Testing strategy" |
| B-3 Malicious-image rejection | Format-specific structural validation (JPEG markers, PNG chunks and CRCs, WebP RIFF), no data after the format end, MPF rejected, embedded-content checks, bounded inflation, re-encoding always, output re-validation. Re-encoding is never a substitute for rejection. Boundaries and residuals documented | research R9; contracts §9; quickstart §4 |
| M-1 Lifecycle conflict protection | `status_revision` on Pause, Resume and Reactivate; Deactivate against the committed state (US7 scenario 9); stale Deactivate as an explicit accepted residual; repeated actions 409; one event per transition | research R5; contracts §7; data-model §6; ui-routes §6.3; quickstart §2, §3 |
| M-2 Freshly locked account | Every in-transaction re-check reads the freshly locked account row, never the middleware's user instance; authoritative sources documented; future restriction or account-status writers follow the same lock order | research R4, R18; contracts §0.3 |
| M-3 Upload authorization re-check | Reserve and finalize re-check the capability under the lock; failures retire the new row and file; previous photos unchanged until a successful finalize or save | research R10; contracts §5.1; S6 below |
| M-4 Recoverable deletion | `discarded` is the recoverable deletion marker; purge order: state, references, directory, file, then row; failures keep the row; concurrent and interrupted purges converge | research R10; data-model §3.1; S4 below |
| M-5 Not-found responses | No route-model binding or `findOrFail`; owner-scoped photo lookup; one exact 404 body; tests on exact bodies and on the absence of class names and IDs | research R19; contracts §0.4, §5.2 |
| M-6 Database log redaction | Logs only class, SQLSTATE, driver code, connection name, operation category and application frame; never messages, SQL, bindings or traces with arguments; regression tests | research R19; TD-10 |
| M-7 Navigation protection | One `NavigationBlocker` with `GuardedLink`, `guardedNavigate()` and `forceNavigate()`; every surface enumerated, including Sign Out; forced redirects never blocked | research R20; ui-routes §3.1; quickstart J2 |
| M-8 Browser history | Supported behaviour documented per navigation type; no history manipulation; the FR-108 and FR-045 wording gap identified, then closed by the approved D-TECH.11 specification clarification | research R20; ui-routes §3.2; spec FR-108 and FR-045; "Specification observations" |
| M-9 Native dialog safeguards | Re-open on unexpected close, backdrop handling, `closedby` as enhancement, stacked confirmation, focus rules; repeated Escape and backdrop verified in the browser | research R20; ui-routes §6.1; quickstart J4 |
| M-10 MySQL test safety | Forced `phpunit.mysql.xml` values including empty `DB_URL`; dedicated password variable; guard in `createApplication()` before migrations; live database, user and grant checks | research R16; quickstart §3 |
| M-11 Browser-test isolation | `127.0.0.1` host for separate cookies; process-only `APP_KEY`; distinct session cookie; port checks; recorded processes; separate build output (option c) with a rebuild fallback; guarded seeding and reset | research R17; quickstart §5 |
| M-12 Increment sequencing | MySQL schema, constraint and applicable concurrency verification before Increment 1 acceptance; browser-test infrastructure from Increment 2; the endpoint security test set with every endpoint; requirement-to-increment mapping | "Increment sequencing" below |
| M-13 Shared-file ownership | Expanded single-owner list for backend and frontend shared files | "Shared files" below |
| M-14 Cross-artifact consistency | 404 versus 409 wording; entry information versus lifecycle status; activation check order; application-enforced immutability; EX-002.1 wording with the adapted pre-flight; image output size; TD-14 Suspended response with the generic explanation | contracts §0.4, §1, §3; data-model §7, §9; research R9; "Complexity Tracking" |
| M-15 Application-enforced invariants | Separate tables for database-enforced constraints and application-enforced invariants, with enforcement points, locks, transactions and tests; no claim that model hooks stop direct SQL | data-model §9 |

## Summary

Feature 002 lets an existing BrightPath account become a Coach with the same account. Laravel stays authoritative
for every rule. The technical approach:

- **Data**: seven new tables, all additive (research R2), with no change to `users` or `user_profiles`.
  - One profile per account and one draft per account, enforced by unique keys.
  - Drafts are validated JSON documents (R3).
  - Profiles are normalized: languages, learning areas and skills are child rows with database uniqueness.
  - Voluntary participation and the administrative restriction are separate columns.
  - The activation basis is write-once, enforced by the application (R8, data-model §9).
  - An append-only (application-enforced) status-event table holds the lifecycle record.
- **Authorization**: one `CoachAccess` evaluator derives the effective state and capabilities in the spec's order of
  precedence: account status, then restriction, then eligibility, then participation (R6). One `CoachEligibility`
  component holds an explicit production rule that fails closed, plus the four-condition local development exception
  (R7). Inside transactions, every re-check uses the freshly locked account row (R4).
- **Integrity**: every Coach write locks the account row first, then validates the current state and conflict tokens
  under that lock. The tokens are a draft generation ULID, revisions, and a lifecycle `status_revision` for Pause,
  Resume and Reactivate. Unique and `RESTRICT` constraints are the last line of defence (R4, R5).
- **Photos**: strict format-specific validation that rejects prohibited content, then GD re-encoding that strips
  metadata, with no new dependency (R9). A `pending`, `staged`, `attached`, `discarded` state machine where every file
  has a committed row first, one staged photo per account, and recoverable deletion (file first, row after). Every
  write and deletion goes through a fail-closed directory validator. Photos are served only to their owner (R10).
- **API**: 16 session-owner REST endpoints under `/api/v1/coach` that reuse the Feature 001 middleware chain, error
  shapes and no-store headers. They need no CORS change (contracts/coach-api.md).
- **Frontend**: the in-memory prototype state is replaced by a backend-confirmed status provider and a gate per page.
  The plan adds `/coach/profile` with a native-dialog editor and lifecycle controls, and one unsaved-changes mechanism
  covering every application-controlled navigation surface. The CEO-approved visual direction is preserved (R20).
- **Testing**: PHPUnit on SQLite for logic; a separate isolated MySQL suite for constraints and, through independent
  worker processes, concurrency; a browser harness against isolated `127.0.0.1` instances with guarded fixtures. The
  infrastructure needs separate authorization before it is created (R16, R17).

## Technical Context

**Language/Version**: PHP 8.3.30, Laravel 13.44.1; TypeScript 5 (strict), React 19, Next.js 16; MySQL 8.4.3.

**Primary Dependencies**: existing only: `laravel/framework`, `laravel/sanctum`, the PHP extensions `gd` (with
WebP), `exif`, `fileinfo`, `intl`, `zlib` and `hash`, and Next.js. **No new package** (R9; `intervention/image` is the
documented fallback and would need approval).

**Storage**:

- MySQL: seven new tables (data-model.md).
- Private local filesystem: a new `coach_photos` disk whose root is **fixed per environment kind** (`testing-sqlite`,
  `testing-mysql`, browser-test, development; production refused until UD-8), validated by `CoachPhotoDirectory` (R10).
- Tests use in-memory SQLite plus the approved-in-design isolated `brightpath_test` MySQL database (TD-15).

**Testing**:

- PHPUnit 12 (feature and unit, SQLite) and a MySQL suite (`phpunit.mysql.xml`) with worker processes;
- Pint; `composer validate`, `audit` and `check-platform-reqs`;
- ESLint, `tsc` and the Next.js build;
- the CDP browser harness (`verify-coach.mjs`), the Feature 001 harnesses, and manual assistive-technology checks.

No new testing framework.

**Target Platform**: local development (frontend `localhost:3000`, backend `localhost:8000`; the browser-test
instances use `127.0.0.1:3001` and `127.0.0.1:8001`). Production hosting is deferred (UD-8). Production PHP
requirements are documented (TD-23).

**Project Type**: web application (`frontend/` Next.js and `backend/` Laravel in one repository).

**Performance Goals**:

- Coach reads are a handful of indexed queries by `user_id`.
- Completeness is calculated in memory from loaded rows.
- Photo processing stays bounded: linear structural parsing with at most 1,024 segments or chunks, a 64 KiB inflation
  bound for compressed metadata, header-checked dimensions of at most 4,096², and about 128 MiB peak memory during a
  rotation.

These are not formal latency targets; the spec sets none.

**Constraints**:

- session cookies only, with no tokens in the browser;
- no CSRF exemptions and no CORS widening;
- no private data in server-rendered HTML;
- no Web Storage for drafts;
- no automatic retries of uncertain writes;
- no public photo URLs and no storage-serving routes;
- the visual direction of `ff079d7` is preserved;
- Feature 001 behaviour is unchanged except for the superseded entries recorded in the spec.

**Scale/Scope**:

- 16 endpoints and 5 migrations;
- about 50 backend files (7 models, 12 enums, about 10 controllers, about 6 Form Requests, 5 resources, about 15
  domain classes, 1 command, 1 fixture seeder, configuration, routes);
- about 35 test classes, plus the MySQL test case, isolation guard and worker script;
- about 15 new and 12 modified frontend files;
- 1 harness and 1 launcher script.

## Constitution Check

*GATE: checked before Phase 0, re-checked after Phase 1 design, and re-confirmed after the 2026-12-11 corrections.
**Result: Pass, with recorded justifications (Complexity Tracking) and the approvals D-TECH.1 to D-TECH.10.***

| Principle | Check | Pre-design | Post-design | After corrections |
|---|---|---|---|---|
| I. SDD | The spec is accepted (`29ba064`). Its only change since is the developer-approved D-TECH.11 clarification of FR-108 and FR-045 (2026-12-11), which records the planned browser behaviour and adds no functional scope. The plan stays within scope and introduces no new functional behaviour. `/speckit-tasks` and the **mandatory `/speckit-analyze`** follow, after acceptance. EX-002.1 is recorded below | Pass | Pass | Pass |
| II. Architecture | Laravel is authoritative for validation, authorization, ownership, eligibility, completeness and the checklist. The frontend talks only through the documented contracts. Schema changes only through migrations. One Laravel application with a `Coach` domain namespace. The REST API is reusable by future mobile clients. No microservices | Pass | Pass | Pass |
| III. Simplicity | No new dependency. JSON drafts instead of mirror tables. No repository layer. Small actions only where a transaction and lock are needed. Derived completeness, checklist and verification. No catalog endpoint, state library or test framework. New patterns (domain namespace, account-level locking, structural image validation, directory validator, worker processes, a second browser-test instance) are justified in Complexity Tracking | Pass, with justification | Pass, with justification | Pass, with justification |
| IV. Security and privacy | Backend enforcement on every request (FR-105), re-checked from freshly locked rows. Positive and negative tests for every security behaviour (TR-006, TR-008, TR-012, TR-027 to TR-031). Restriction confidentiality by allowlists (CR-1). Production activation blocked by an explicit rule. Uploads: strict structural validation and rejection (TR-029), re-encoding, metadata removal, bounded parsing and decoding, inert headers. Private storage, no URLs, `local.serve` off. Fail-closed photo directory safety. Generic not-found bodies. Redacted database exception logs. Data minimization. Fictional data only. RA 10173: compliance is not claimed; retention is UD-7 | Pass | Pass | Pass |
| V. Testing | Every one of TR-001 to TR-031 is mapped to concrete tests below. Test-first for security-critical and data-integrity logic. SQLite and MySQL evidence are separated; concurrency counts only with worker overlap evidence. Endpoint security tests ship with each endpoint. Isolated environments only. Feature 001 tests extended, never weakened. `/speckit-analyze` is mandatory before implementation | Pass | Pass | Pass |
| VI. UI/UX | The approved prototype direction is preserved. Loading, empty, error, success, conflict and restricted states are defined. Responsive widths, keyboard, dialog and screen-reader obligations are stated. WCAG 2.2 AA is targeted, not claimed. Browser limitations are documented honestly. The fabricated metrics and fake completion are removed | Pass | Pass | Pass |
| VII. Git | Work stays on the existing feature branch (EX-002.1). No staging, commit, push or merge without authorization. No worktree. No destructive operations | Pass | Pass | Pass |
| Deferred decisions | **Database schemas** (TD-1), **detailed API conventions** (TD-5) and **image dependency avoidance** (TD-8) are now approved (D-TECH.1, D-TECH.2, D-TECH.4). Not decided here: frontend test framework, hosting, CI/CD, scheduler, design tokens, verification provider, production photo location. No authentication package change | Pass, pending approval | Pass, pending approval | Pass (approved) |

**Feature 001 obligations preserved**: closure decisions D-CLOSE.1 to D-CLOSE.8; the pre-release checklist PR-1 to
PR-12; KI-1 to KI-3 are carried forward (KI-1 is added to Coach regression coverage, TR-023); FR-094 and FR-095 stay
deferred (personal photo and location are out of scope).

## Project Structure

### Documentation (this feature)

```text
specs/002-coach-onboarding/
├── spec.md                 # accepted (29ba064); not modified by this plan
├── checklists/requirements.md
├── plan.md                 # this file
├── research.md             # Phase 0
├── data-model.md           # Phase 1
├── quickstart.md           # Phase 1
├── contracts/
│   ├── coach-api.md        # Phase 1: REST contract
│   └── ui-routes.md        # Phase 1: UI routes and behaviour
└── tasks.md                # Phase 2 (/speckit-tasks)
```

### Source code (planned; *new* unless marked *modified*)

```text
backend/
├── app/
│   ├── Coach/                                   # domain namespace (TD-4)
│   │   ├── CoachAccess.php                      # effective state + capability matrix (R6)
│   │   ├── CoachEligibility.php                 # production rule (fails closed) + development exception (R7)
│   │   ├── CoachProfileCompleteness.php         # weights, components, suggestions (R13)
│   │   ├── CoachReadinessChecklist.php
│   │   ├── CoachRestrictionService.php          # apply/lift (tests, workers and guarded seeder only, R18)
│   │   ├── Actions/                             # one transaction each; lock account first (R4)
│   │   │   ├── CreateOnboardingDraft.php  SaveOnboardingDraft.php  DiscardOnboardingDraft.php
│   │   │   ├── ActivateCoach.php  UpdateCoachProfile.php  ChangeParticipation.php
│   │   ├── Photos/
│   │   │   ├── CoachImageStructureValidator.php # JPEG/PNG/WebP structure, boundaries, embedded content (R9)
│   │   │   ├── CoachPhotoInspector.php          # size, magic bytes + finfo, header dimensions, getimagesize cross-check
│   │   │   ├── CoachPhotoSanitizer.php          # decode, orient, re-encode, output re-validation and size
│   │   │   ├── CoachPhotoStore.php              # reserve/write/finalize, supersession, retirement, purge (R10)
│   │   │   └── CoachPhotoDirectory.php          # fixed per-kind roots, canonical checks, marker, file-level rules (C-1)
│   │   └── Support/
│   │       ├── AccountLock.php                  # forUpdate() on users: the first lock, the fixed order
│   │       ├── CoachText.php                    # NFC, trim, collapse, case-fold key
│   │       ├── PortfolioLink.php                # URL rules + duplicate key
│   │       └── CoachRules.php                   # draft and strict rule sets shared by requests and activation
│   ├── Enums/                                   # ParticipationStatus, CoachLifecycleStatus, CoachState,
│   │                                            # CoachCapability, ActivationBasis, CoachPhotoState,
│   │                                            # CoachStatusEvent, CoachActorType, RestrictionReasonCategory,
│   │                                            # CoachLanguage, LearningArea, VerificationType
│   ├── Http/Controllers/Api/V1/Coach/           # thin controllers: pre-check → validate → action → resource
│   │   ├── CoachStatusController.php            # GET /coach (invokable)
│   │   ├── OnboardingDraftController.php        # show, store, update
│   │   ├── DiscardOnboardingDraftController.php ActivateCoachController.php
│   │   ├── CoachProfileController.php           # show, update
│   │   ├── CoachPhotoController.php             # store, show (owner-scoped query; no model binding)
│   │   ├── DiscardCoachPhotoController.php      CoachDashboardController.php
│   │   └── ParticipationController.php          # pause, resume, deactivate, reactivate
│   ├── Http/Requests/Coach/                     # unknown-key rejection, normalization, verbatim messages
│   ├── Http/Resources/Coach/                    # explicit allowlists; suspended variants
│   ├── Models/                                  # CoachProfile, CoachOnboardingDraft, CoachPhoto,
│   │                                            # CoachProfileLanguage, CoachProfileLearningArea,
│   │                                            # CoachProfileSkill, CoachStatusEvent; User (modified: relations)
│   ├── Console/Commands/Coach/PruneCoachPhotos.php  # coach:photos:prune (manual, technical cleanup)
│   └── Providers/AppServiceProvider.php         # modified: Coach rate limiters
├── bootstrap/app.php                            # modified: redacted QueryException report callback (TD-10)
├── config/brightpath.php                        # modified: dev_coach_activation, dev_coach_accounts
├── .env.example                                 # modified (documentation only): BRIGHTPATH_DEV_COACH_ACTIVATION=false,
│                                                #   empty BRIGHTPATH_DEV_COACH_ACCOUNTS=; backend/.env never edited
├── config/filesystems.php                       # modified: coach_photos disk (no serve, no url); local.serve=false (TD-9)
├── routes/api.php                               # modified: the Coach group
├── database/migrations/                         # 5 additive migrations (data-model §8)
├── database/factories/                          # CoachProfileFactory, CoachOnboardingDraftFactory, CoachPhotoFactory
├── database/seeders/BrowserTest/CoachStateFixtureSeeder.php   # guarded (TD-16)
├── phpunit.xml                                  # modified: BRIGHTPATH_DEV_COACH_ACTIVATION=false, accounts empty
├── phpunit.mysql.xml                            # TD-15: forced isolated settings, suite tests/MySql
├── scripts/browser-test-backend.ps1             # TD-16: -Reset, -Build, -Start, -Stop; process-only variables
└── tests/
    ├── Concerns/InteractsWithCoach.php          # makeCoach(state), generated images, eligibility toggles
    ├── Support/CoachImageFixtures.php           # byte-level builders for the R9 fixtures (TD-24)
    ├── Feature/Coach/…                          # see the testing map
    ├── Unit/Coach/…
    └── MySql/
        ├── MySqlTestCase.php                    # createApplication() → MySqlIsolationGuard::assert()
        ├── MySqlIsolationGuard.php              # forced settings, live database/user/grant checks (M-10)
        ├── Support/coach-worker.php             # independent worker process (B-2); not an Artisan command
        └── …                                    # schema, constraint, lock and concurrency tests

frontend/
├── src/lib/api.ts                               # modified: multipart send, coachApi, types
├── src/lib/coach/catalog.ts                     # languages, learning areas, suggested skills
├── src/lib/coach/text.ts                        # NFC/trim/code-point counting, client checks
├── src/components/navigation/NavigationBlocker.tsx   # context; GuardedLink; guardedNavigate; forceNavigate; beforeunload
├── src/components/ui/Dialog.tsx                 # native <dialog> wrapper with M-9 safeguards; ConfirmDialog; UnsavedChangesDialog
├── src/components/auth/guards.tsx               # modified: RequireAuth redirects through forceNavigate()
├── src/components/dashboard/DashboardShell.tsx  # modified: switcher and nav from status; GuardedLink
├── src/components/dashboard/AccountMenu.tsx     # modified: GuardedLink
├── src/components/dashboard/SignOutButton.tsx   # modified: guardedNavigate() around sign-out
├── src/components/dashboard/HomeView.tsx        # modified: Become a Coach card per state; GuardedLink
├── src/components/coach/CoachStatusProvider.tsx # replaces CoachWorkspace.tsx (in-memory state removed)
├── src/components/coach/CoachGate.tsx
├── src/components/coach/CoachOnboarding.tsx     # modified: server draft, Continue/Save and exit/discard/activate
├── src/components/coach/CoachDashboard.tsx      # modified: API data; Coming soon metrics; verification panel
├── src/components/coach/CoachProfilePage.tsx    # profile view + status panel + lifecycle section
├── src/components/coach/CoachProfileEditor.tsx  # the modal editor
├── src/components/coach/PhotoField.tsx          # shared by onboarding and the modal; staging and object URLs
├── src/components/coach/LifecyclePanel.tsx  StatusPanel.tsx
├── src/components/coach/data.ts, fields.tsx     # modified: spec limits; equal-weight completeness removed
├── src/components/coach/BecomeCoachActions.tsx  # modified: signed-in action per status
├── src/components/coach/CoachWorkspace.tsx      # removed (replaced by CoachStatusProvider)
├── src/app/(dashboard)/coach/profile/page.tsx   # new route (TD-19)
├── next.config.ts                               # modified only if option (c) is approved: distDir from BRIGHTPATH_NEXT_DIST_DIR
├── .gitignore                                   # modified only with option (c): .next-browser-test
└── scripts/verify-coach.mjs                     # CDP harness (TD-16)
```

`backend/storage/app/coach-photos/` and `backend/storage/app/browser-test/` are already git-ignored by
`storage/app/.gitignore`; no ignore rule changes on the backend.

**Structure decision**: the existing two-application monorepo. Backend Coach code is grouped by domain under
`app/Coach`, with Laravel's standard HTTP, model and enum folders. The frontend keeps the App Router `(dashboard)`
group and the `src/components/coach` module.

## Backend architecture and responsibilities

| Component | Responsibility | Boundary |
|---|---|---|
| Controllers (`Api\V1\Coach\*`) | Pre-check the capability (a fast 403, 404 or 409), validate through the Form Request, call one action, return one resource | No business rules, no direct writes, no route-model binding |
| Form Requests | Normalization (R11); the draft or strict rule sets from `CoachRules`; unknown-key rejection; verbatim messages (contracts §9) | No state lookups beyond what validation needs |
| `CoachRules` | One source of truth for field rules, used by requests **and** by activation's strict re-validation of the saved draft | Pure |
| Actions | One transaction each: `AccountLock::forUpdate()` → re-read state from the locked rows → `CoachAccess` re-check → tokens → write → events → schedule photo purges `afterCommit` | The only writers of Coach tables; Eloquent only (no query-builder writes) |
| `CoachAccess` | State resolution and the FR-079 matrix (data-model §7); `stateFor(lockedUser, lockedProfile)` inside transactions; `require(capability)` throws a generic 403 | Reads only |
| `CoachEligibility` | Production rule (always not eligible, explicit) and development exception (R7); evaluated from the given (locked) account | Reads config, environment and email only; never writes |
| `CoachRestrictionService` | Apply and lift with the FR-107 rules, under the account lock, with events | No route, command or policy calls it in Feature 002 |
| `CoachImageStructureValidator`, `CoachPhotoInspector`, `CoachPhotoSanitizer` | The R9 pipeline: structure, boundaries, embedded content, dimensions, decode, re-encode, output re-validation | Pure processing; no storage |
| `CoachPhotoStore` | Reserve, write, finalize; supersession and retirement; purge (R10) | Only the store touches the `coach_photos` disk, always through `CoachPhotoDirectory` |
| `CoachPhotoDirectory` | Root derivation per environment kind, canonical and dangerous-location checks, marker, file-level checks (C-1) | Fails closed: nothing written or deleted on any failure |
| Completeness and checklist | Pure calculation from saved models | No storage |
| Resources | Explicit allowlists, including a dedicated Suspended shape | Never serialize internal IDs, paths, basis, restriction fields, events or unauthorized tokens |
| `PruneCoachPhotos` | Manual technical cleanup (R10) | Never touches `staged` or `attached` photos |

Feature 001 conventions are reused: the middleware chain, `#[Fillable]`/`#[Hidden]`, enum fail-closed casts, the
`UniqueConstraintViolationException` to 409 mapping, the sanitized renderer, and named per-user limiters.

## Authorization, eligibility and lifecycle design

- **Order of precedence** (approved): account status, then restriction, then eligibility, then participation. It is
  implemented as the state resolution in data-model §7: `account.active` middleware first, then
  `CoachAccess::state()`, and inside every transaction `CoachAccess::stateFor()` from the freshly locked rows (M-2).
- **Authoritative sources inside a transaction** (R4): account status, email and the development designation come
  from the locked `users` row; eligibility is computed from that row and the current configuration; restriction and
  participation come from the locked `coach_profiles` row. The middleware's user instance is never used for these
  re-checks. Any future operation that changes restrictions or account status takes the same account lock first.
- **Matrix mapping**: every FR-079 cell maps to a `CoachCapability` check on a named route (data-model §7). The final
  capability matrix decision is implemented directly:
  - completeness, the checklist and the verification panel are served only by `GET /dashboard`, which requires
    `ViewDashboard` (eligible Active or Paused);
  - Deactivated, Suspended and ineligible Coaches get only `ViewProfile`, `ViewPhoto`, `ViewStatus` and the permitted
    reducing actions.
- **Entry versus lifecycle** (M-14): accounts without a profile (`none`, `draft`) receive entry information only;
  `lifecycle_status` is `null` for them (contracts §1).
- **Workspace switching** has no backend representation, so it cannot change authorization. Every request is decided
  from current backend state (FR-006, SPR-012).
- **Eligibility changes** are evaluated per request. They never write `participation_status` (FR-102) and never
  create events. Restoring eligibility simply re-enables capabilities (FR-103).
- **Reactivation** updates the same profile row (FR-081). Activation refuses when any profile exists (409).
- **Restrictions** are a separate column. No voluntary action writes it, and every voluntary action checks it under
  the lock (FR-089).
- **Lifecycle tokens** (M-1, TD-17): Pause, Resume and Reactivate require `status_revision`; Deactivate is evaluated
  against the committed participation status (R5).

## Development activation safeguards (FR-008 to FR-011, FR-104, SPR-009)

- **Configuration** (`config/brightpath.php`):
  - `dev_coach_activation => (bool) env('BRIGHTPATH_DEV_COACH_ACTIVATION', false)`;
  - `dev_coach_accounts => env('BRIGHTPATH_DEV_COACH_ACCOUNTS', '')`.

  The committed defaults are disabled and empty, and `phpunit.xml` and `phpunit.mysql.xml` force both off.
  `backend/.env.example` documents both keys with the same disabled and empty values (following the Feature 001
  `BRIGHTPATH_DEV_REGISTRATION` precedent); `backend/.env` is never edited.
- **All four conditions are required** (R7): the exact `local` environment, the flag on, an active authenticated
  account, and an allowlisted email on a reserved fictional domain. The domain list is in code.
- **The production path** is a separate explicit rule that is never satisfied. It is independent of
  `email_verified_at`.
- **The development path never**:
  - sets `email_verified_at`, or any verification or eligibility claim;
  - exists outside `local`, whatever the configuration;
  - converts to production.
- **Basis durability** (application-enforced, M-14): `activation_basis` is not fillable, never serialized, guarded by
  a model `updating` hook, and no query-builder write touches Coach tables (a code scan in the tests). This protects
  every application write path; it does not stop direct SQL (data-model §9).
- **Access after the conditions change**: the persisted status is unchanged, and eligibility-dependent capabilities
  are denied on the next request. The read-only view, reducing actions and Learner access remain (data-model §7).
- **Tests**: permitted local path; denials for `production`, `staging` and `testing` with the flag on; non-allowlisted
  accounts; real-looking domains; flag off; and a verified email without the development path (TR-008, TR-011,
  TR-031).

## Concurrency and data integrity (FR-035, FR-109)

The mechanisms and the case-by-case mapping are in research R4 and R5. **Lock order** for every Coach write: the
`users` row, then the profile or draft row, then photo rows. The purge follows the same order: it locks the photo
owner's `users` row and then the photo row, and it runs only after commit or from the prune command, never while
its caller holds a Coach lock (research R4, resolution 2026-12-18).

### S1. Activation (atomic, duplicate-safe; FR-038 to FR-040)

```mermaid
sequenceDiagram
    participant C as Client
    participant A as ActivateCoach
    participant DB as MySQL (one transaction)
    C->>A: POST activate {draft_id, revision}
    A->>A: fast path: profile → 409; no draft → 404; not eligible → 403
    A->>DB: BEGIN; SELECT users WHERE id=? FOR UPDATE
    A->>DB: SELECT coach_profiles WHERE user_id=? (exists → ROLLBACK, 409)
    A->>DB: SELECT draft FOR UPDATE (none → 404; draft_id/revision differ → 409)
    A->>A: re-check account + eligibility from the locked row (403)
    A->>A: strict rules on SAVED data (422)
    A->>DB: INSERT coach_profiles (basis, active, revision=1, status_revision=1)
    A->>DB: INSERT languages / learning_areas / skills
    A->>DB: profile.photo_id = draft.photo_id (state stays attached)
    A->>DB: other staged photos of the account → discarded
    A->>DB: INSERT coach_status_events (activated, owner, basis)
    A->>DB: DELETE draft
    A->>DB: COMMIT (unique user_id violation → 409)
    A-->>C: 201 + status
    Note over A,DB: afterCommit: purge each photo discarded here (S4)
```

### S2. Activation racing discard (FR-109 case 5)

```mermaid
sequenceDiagram
    participant T1 as Tab 1: activate
    participant T2 as Tab 2: discard
    participant DB as MySQL
    T1->>DB: BEGIN; lock users row
    T2->>DB: BEGIN; lock users row (waits)
    T1->>DB: verify draft_id+revision; create profile; delete draft; COMMIT
    DB-->>T2: lock granted
    T2->>DB: profile exists → ROLLBACK
    T2-->>T2: 409 → client reloads status (now a Coach)
```

The reverse order ends with the draft discarded, and activation gets 404. Never both, never neither.

### S3. Draft creation racing activation, and stale tabs (FR-109 cases 1 to 3)

```mermaid
sequenceDiagram
    participant Old as Old tab (draft_id=A, rev=4)
    participant New as New tab
    participant DB as MySQL
    New->>DB: discard A (lock users; delete A) COMMIT
    Old->>DB: PATCH {draft_id: A, revision: 4} (lock users)
    DB-->>Old: no draft → 404, nothing written
    New->>DB: create draft (lock users; no profile, no draft) → draft B, rev 1
    Old->>DB: PATCH {draft_id: A, revision: 4} (lock users)
    DB-->>Old: current draft is B ≠ A → 409, nothing written
    Note over Old,DB: a stale save never creates a draft (only POST creates)
    New->>DB: activate B → profile exists
    Old->>DB: POST create draft (lock users) → profile exists → 409
```

### S4. Photo replacement and recoverable deletion (FR-060, FR-061, FR-109 case 7; M-4)

```mermaid
sequenceDiagram
    participant C as Client
    participant U as UpdateCoachProfile
    participant P as Purge (afterCommit or prune)
    participant DB as MySQL
    participant FS as coach_photos root
    C->>U: PATCH {revision: 7, photo_id: P2}
    U->>DB: BEGIN; lock users; lock profile (revision 7 ok; capability from locked rows)
    U->>DB: SELECT P2 FOR UPDATE: owner = user AND state = staged (else 409)
    U->>DB: profile.photo_id = P2; P2 → attached; P1 → discarded; other staged → discarded; revision 8
    U->>DB: COMMIT (failure → ROLLBACK: P1 still attached, P2 still staged)
    P->>DB: BEGIN; read P1 owner; lock owner's users row; lock P1 row (same owner); discarded AND unreferenced? (else stop)
    P->>FS: CoachPhotoDirectory checks; delete P1 file (absent = confirmed safe absence)
    P->>DB: DELETE P1 row; COMMIT
    Note over P,DB: runs only after commit, holding no other lock; file deletion fails → ROLLBACK, the discarded row stays for retry
```

### S5. Voluntary resume racing an administrative restriction (FR-089, FR-109 case 8)

```mermaid
sequenceDiagram
    participant R as Restriction (fixture)
    participant V as Resume (owner, status_revision 4)
    participant DB as MySQL
    R->>DB: BEGIN; lock users; lock profile; restricted_at = now; status_revision 4→5; event restricted; COMMIT
    V->>DB: BEGIN; lock users; lock profile
    V->>DB: restricted_at set → 403; ROLLBACK
    Note over R,V: had Resume locked first, it commits, then the restriction applies on top (Suspended)
```

### S6. Photo upload: reserve, write, finalize (B-1, M-3)

```mermaid
sequenceDiagram
    participant C as Client
    participant S as CoachPhotoStore
    participant DB as MySQL
    participant FS as coach_photos root
    C->>S: POST /photos (multipart)
    S->>S: R9 pipeline in memory (any failure → 422; nothing reserved or written)
    S->>DB: BEGIN; lock users; capability from locked rows (403); earlier pending → discarded; INSERT pending; COMMIT
    S->>FS: CoachPhotoDirectory checks; exclusive create of {ULID}.{ext} (failure → row discarded; 500)
    S->>DB: BEGIN; lock users; lock row; capability again (403 → row discarded, committed, purged after commit)
    S->>DB: still pending? (no → 409 superseded); → staged; previous staged → discarded; COMMIT
    S-->>C: 201 {photo}
    Note over S,DB: afterCommit: purge each photo discarded here (S4)
```

### S7. Pause racing Deactivate (US7 scenario 9; M-1)

```mermaid
sequenceDiagram
    participant P as Pause (status_revision 3)
    participant D as Deactivate (no token)
    participant DB as MySQL
    P->>DB: BEGIN; lock users; lock profile (Active, 3)
    D->>DB: BEGIN; lock users (waits)
    P->>DB: token ok; Active → Paused; status_revision 4; event paused; COMMIT
    DB-->>D: lock granted; committed status Paused permits Deactivate
    D->>DB: Paused → Deactivated; status_revision 5; event deactivated; COMMIT
    Note over P,D: reverse order: Deactivated, then Pause fails (stale token and not permitted from Deactivated)
```

**Retry and recovery**:

- User requests are never retried automatically.
- On 409, the client keeps the user's input and offers to load the latest version.
- On 403, the client reloads the status.
- Lock waits use the MySQL default timeout. A lock timeout or deadlock surfaces as a generic 500 with nothing written,
  and the user can retry. Every Coach write takes the account lock first and then follows the fixed order. A deadlock
  between the photo purge and an attach of the same photo was observed on MySQL (the purge's `DELETE` takes implicit
  foreign-key locks; research R4). It is resolved by making the purge account-first: it locks the owner's account
  row before the photo row, so it serializes with every operation that can reference the photo. A purge runs only
  after commit or from the prune command, never while its caller holds a Coach lock. As a technical operation, the
  purge also keeps a bounded retry (up to three attempts on a deadlock or lock-wait timeout) and leaves the
  `discarded` row as the recovery record if every attempt fails (R10). This removes the identified cycle; it is not a
  proof that no other database deadlock can occur, and any user request chosen as a victim gets the generic 500.

**Database and filesystem**: database transactions do not make file operations atomic, and this plan does not claim
they do. Ordering provides recoverability instead: every file has a committed row before it is written, and a row is
deleted only after its file is confirmed deleted or absent. The `discarded` row is the durable deletion intent; purges
are idempotent; orphan files (no row in any state) are removed by the manual prune command (R10).

## Professional photo architecture

See research R9 and R10, data-model §3.1 and contracts §5:

- **Validation** (B-3, TR-029): request shape, exact size, magic bytes plus `finfo`, format-specific structural
  validation with no data after the format end, MPF and animation rejected, embedded-content checks, bounded
  inflation, header dimensions cross-checked with `getimagesize()`, decode, orientation, same-format re-encoding,
  output re-validation, and rejection of output over 2,097,152 bytes (M-14). Re-encoding is never a substitute for
  rejection; universal polyglot detection is not claimed.
- **Retrieval**: owner-scoped lookup, exact generic 404, inert headers (`nosniff`, `sandbox` CSP, CORP, no-store).
- **Staging** (B-1): one `staged` photo per account; uploads supersede it; successful saves, activation and draft
  discard retire unused staged photos; superseded photos are terminal and give 409 on attach.
- **Upload protocol** (M-3): reserve, write, finalize (S6), with capability re-checks under the lock.
- **Recoverable deletion** (M-4): the purge (S4).
- **Liveness** (C-1): completed, in-progress and abandoned uploads are told apart by the state machine (rows precede
  files), never by file age. The 1-hour liveness window only decides when the prune retires an abandoned `pending`
  row, under the locks; a misjudgement fails safely (409 at finalize).
- **Directory safety** (C-1): `CoachPhotoDirectory` for every write and every deletion: fixed per-kind roots,
  canonical path checks, refusal of dangerous locations, a marker that is necessary but not sufficient, strict file
  names, regular files only, no recursion, re-validation before each batch.
- **Prune**: manual `coach:photos:prune` with `--dry-run`.

**Business retention is not decided**. Drafts, saved photos and an unused staged photo persist until the user acts
(UD-7). The liveness window is a technical safety margin, not a retention policy.

## Validation and supported catalogs

See research R11, data-model §4 and contracts §8 and §9:

- NFC plus trimming;
- code-point counting on both ends;
- the Feature 001 text-safety patterns;
- identical rules for every skill (no "suggested" input exists);
- case-folded binary keys;
- URL rules and the duplicate key;
- BCP 47 language codes and the learning-area codes.

The frontend mirrors limits and catalogs for feedback only. The backend decides.

## Completeness and readiness

See research R13:

- pure calculation from saved rows, with integer weights summing to 100 (required items 70);
- suggestions for zero-score components;
- checklist item 1 complete whenever a profile exists, items 2 to 4 always `coming_soon`;
- verification statuses always `not_verified`;
- no metric values in any response.

Draft progress uses the same weights and is labelled as draft progress.

## Frontend integration strategy

See research R20 and contracts/ui-routes.md.

1. **API layer**: `coachApi` with typed contracts and a multipart path in `send()` (same CSRF and credentials). No
   new HTTP method.
2. **State**: `CoachStatusProvider` (backend-confirmed and keyed by account) replaces the in-memory
   `CoachWorkspaceProvider`. Pages load their own resources with the `ProfileView` stale-response guard. No Web
   Storage and no new library.
3. **Gate and entry**: `CoachGate` maps `state` to the entry route (ui-routes §2) and redirects with
   `forceNavigate()`. Navigation, the switcher, the home card and `BecomeCoachActions` use `capabilities` and `state`.
4. **Onboarding**: the server draft is the source of truth, with local form state per step. Continue sends
   `advance: true`; Save and exit; discard. Activation is shown as unavailable (never enabled) when it isn't
   available. The fake completion is removed and the spec limits applied.
5. **Unsaved changes** (M-7, M-8; spec FR-108 as clarified by D-TECH.11): one `NavigationBlocker` with
   `GuardedLink` (`onNavigate`), `guardedNavigate()` for user-initiated programmatic navigation including Sign Out,
   and `forceNavigate()` for forced redirects, which are never blocked and discard the unsaved input. The three-choice
   dialog for every application-controlled surface (ui-routes §3.1); `beforeunload` while dirty; the
   browser-controlled limitations documented (ui-routes §3.2).
6. **Profile page and modal** (M-9): a native `<dialog>` with explicit Save and Cancel, re-open on unexpected close,
   backdrop handling, a stacked confirmation dialog, and focus rules (ui-routes §6.1).
7. **Photos** (B-1): staging on selection, one staged photo per account, discard on Cancel with 404 and 409 ignored,
   revoked object URLs (ui-routes §6.2).
8. **Lifecycle**: Pause, Resume and Reactivate send `status_revision`; Deactivate sends `{}` (ui-routes §6.3).
9. **Restricted, limited and eligibility-lost views**: `StatusPanel` text per state. The Suspended view shows only
   the CR-1 allowlist, including the generic explanation.
10. **Dashboard**: API completeness, checklist and verification. Coming soon metrics. Paused banner.
11. **States**: loading skeletons, error cards with retry, empty states, success announcements, conflict notices.
12. **Regression protection**: Feature 001 harnesses re-run; Feature 001 routes, `/home` as the default destination
    and Sign Out behaviour without unsaved changes are unchanged.

Before writing frontend code, the implementer reads the relevant guides in `frontend/node_modules/next/dist/docs/`
(`frontend/AGENTS.md`).

## Testing strategy

**SQLite** (default `composer test`): everything database-agnostic, including token logic, validation, ownership,
the matrix, the photo pipeline and fixtures, directory safety, exact error bodies and the redaction checks.

**MySQL** (`phpunit.mysql.xml`, TD-15): schema, constraints, collation, strict mode, `RESTRICT`, the migration against
existing data, supplementary single-process lock tests, and concurrency through independent worker processes (R16).
Concurrency counts as evidence only with the recorded overlap timings; if child processes cannot run, those tests are
reported as untested.

**Browser** (TD-16): journeys on the isolated `127.0.0.1` instances (R17).

Test-first applies to: eligibility, `CoachAccess`, the actions, tokens, the structure validator, inspector and
sanitizer, the directory validator and purge, and the restriction service.

**Endpoint security set** (M-12), written with every endpoint in the increment that exposes it: authentication
(401), ownership (two users), the capability-matrix rows for the route, authorization (403, including from freshly
locked rows), CSRF (419) on writes, per-user rate limit (429), response privacy (allowlist, exact error bodies,
no-store), and conflict and integrity (404, 409, nothing written on failure).

| TR | Planned tests (backend paths under `backend/tests`) | Kind | MySQL needed |
|---|---|---|---|
| TR-001 | `Feature/Coach/CoachSchemaTest` (constraints, `down()`); `Feature/Coach/CoachInvariantTest` (data-model §9 application-enforced invariants after each action); `MySql/CoachMigrationTest` (existing fictional accounts unchanged; exact rollback) | Feature, MySQL | Yes (partly) |
| TR-002 | `Feature/Coach/LearnerCapabilityPreservationTest` (`/auth/me` and `/profile` per Coach state; account suspension wins) | Feature | No |
| TR-003 | `Unit/Coach/Actions/OnboardingDraftActionsTest` (domain); `Feature/Coach/OnboardingDraftTest` (create, save, advance, resume step, discard, draft-time maximums versus deferred minimums, staged photos retired) | Unit, Feature | No |
| TR-004 | `Unit/Coach/Actions/ActivateCoachTest` (domain); `Feature/Coach/CoachActivationTest` (check order, atomicity on injected failure, draft kept, repeat 409, saved data validated, eligibility lost before activation); `MySql/ActivationConcurrencyTest` (workers) | Unit, Feature, MySQL | Yes (concurrency) |
| TR-005 | `Feature/Coach/CoachFieldValidationTest` (every boundary, catalogs, the "suggested" label ignored, markup stored as text); `Unit/Coach/CoachTextTest`, `PortfolioLinkTest`, `CatalogTest` | Feature, Unit | No (collation on MySQL) |
| TR-006 | `Feature/Coach/CoachOwnershipTest` (two users on all 16 routes; photo IDs with exact 404 bodies; protected keys) | Feature | No |
| TR-007 | `Feature/Coach/StaleRequestTest` (old tab after discard 404; replacement draft 409; after activation 409; profile 409; stale Pause 409; superseded photo 409; no partial writes); `MySql/LockingTest`; `MySql/StaleRequestConcurrencyTest` (workers) | Feature, MySQL | Yes (concurrency) |
| TR-008 | `Feature/Coach/DevelopmentActivationTest` (all conditions; each missing; environments; verification untouched) | Feature | No |
| TR-009 | `Unit/Coach/CoachImageStructureValidatorTest`, `CoachPhotoInspectorTest`, `CoachPhotoSanitizerTest` (the R9 fixtures, including output over 2 MiB); `Unit/Coach/CoachPhotoDirectoryTest` (C-1 negative tests with decoys); `Feature/Coach/CoachPhotoUploadTest`, `CoachPhotoLifecycleTest` (supersession, retirement, capability lost before finalize, write failure, attach conflicts, purge failure and absence, prune); `MySql/PhotoConcurrencyTest` (workers: finalize against a newer upload, purge against attach, two attaches) | Unit, Feature, MySQL | `RESTRICT` and races on MySQL |
| TR-010 | `Unit/Coach/CoachProfileCompletenessTest`, `CoachReadinessChecklistTest`; `Feature/Coach/CoachDashboardTest` | Unit, Feature | No |
| TR-011 | `Unit/Coach/Actions/ChangeParticipationTest` (domain); `Feature/Coach/CoachLifecycleTest` (every pair, tokens on Pause, Resume and Reactivate, stale Deactivate accepted, repeats 409, eligibility for Resume and Reactivate, reducing actions without eligibility, one event per transition); `CoachEligibilityChangeTest`; `ActivationBasisTest` (write-once, code scan); `MySql/LifecycleConcurrencyTest` (workers) | Unit, Feature, MySQL | Concurrency on MySQL |
| TR-012 | `Unit/Coach/CoachRestrictionServiceTest` (domain); `Feature/Coach/CoachRestrictionTest` (precedence, lifting rules, events); `RestrictionConfidentialityTest` (Suspended allowlist present including the generic explanation; underlying status, `status_revision`, reasons and events absent from every response, including errors and denials); `MySql/RestrictionConcurrencyTest` (workers) | Unit, Feature, MySQL | Concurrency on MySQL |
| TR-013 | `tests/MySql/*`: isolation guard, schema and constraints, lock tests, and the worker scenarios (quickstart §3) | MySQL | Yes |
| TR-014 | `npm run lint`, `npx tsc --noEmit`, `npm run build` | Static | — |
| TR-015 to TR-021 | `frontend/scripts/verify-coach.mjs` journeys J1 to J10 (quickstart §5), run per increment from Increment 2. J2 and J4 distinguish application-controlled navigation (confirmation required), browser-controlled navigation (documented limits, outcome recorded), saved information intact, and security-driven redirects (never blocked), per FR-108 as clarified by D-TECH.11 | Browser | Browser-test DB |
| TR-022 | the full Feature 001 PHPUnit suite + `verify-auth.mjs`, `verify-profile.mjs` | Regression | — |
| TR-023 | KI-1 repeats on Coach routes in the harness | Browser | — |
| TR-024 | Manual screen reader and forced colours (PR2-8) | Manual | — |
| TR-025 | Report format (quickstart §8) | Process | — |
| TR-026 | Pre-release checklist PR2-1 to PR2-10 kept current | Process | — |
| TR-027 | `Unit/Coach/CoachAccessTest` (state × capability); `Feature/Coach/CapabilityMatrixTest` (every state × capability by direct request, grown with each endpoint) | Unit, Feature | No |
| TR-028 | `Feature/Auth/RouteInventoryTest` (extended with the 16 Coach routes and a full-list assertion that no `storage/*` route exists; nothing loosened); `Feature/Coach/CommandInventoryTest` (no restriction or lift command) | Feature | No |
| TR-029 | `Feature/Coach/CoachPhotoResponseSecurityTest` (headers; rejected polyglots and embedded content); `CoachNotFoundBodyTest` (exact bodies; no class names or IDs); `QueryExceptionRedactionTest` (Feature 001 and Coach routes: duplicate-email mapping unchanged, generic 500, no bindings, SQL or messages in the log, safe diagnostics present, non-database exceptions reported normally) | Feature | No |
| TR-030 | `Feature/Coach/CoachCsrfTest`, `CoachNoStoreTest`, `CoachRateLimitTest` (per user, across sessions), grown with each endpoint | Feature | No |
| TR-031 | `Feature/Coach/DevelopmentActivationConfigTest` (defaults off, non-local denial, no verification, committed config scan) | Feature | No |

**Fixtures** (TD-24): images are generated in tests. GD output covers valid images. EXIF, GPS, MPF, `COM`, chunk,
CRC, `zTXt` and RIFF variants are assembled from bytes in `CoachImageFixtures`. No personal images are used, and no
binary fixtures are committed unless a case cannot be built in code (that would need approval).

### Isolation infrastructure (designs only; nothing created)

| | MySQL test database (TR-013, TD-15) | Browser-test environment (TR-015 to TR-021, TD-16) |
|---|---|---|
| Purpose | Prove constraints, collation, locks and concurrency on the production engine | Browser journeys for every state, including Suspended and eligibility lost |
| Database and account | `brightpath_test` / `brightpath_test`, privileges on that database only, nothing on `brightpath_dev` | `brightpath_browser_test` / `brightpath_browser_test`, the same grant rules |
| Configuration | `phpunit.mysql.xml` forces `APP_ENV=testing`, `DB_URL=""`, host, port, database and username; password only from `BRIGHTPATH_TEST_DB_PASSWORD` | `backend/scripts/browser-test-backend.ps1` sets process-only variables: `APP_ENV=local`, `BRIGHTPATH_BROWSER_TEST=true`, `APP_KEY` from a git-ignored file, database, development flag and fixture allowlist, `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` for `127.0.0.1:3001`, host-only cookies, a distinct session cookie |
| Isolation | `MySqlIsolationGuard` in `createApplication()`, before migrations: forced values, live `DATABASE()` and `CURRENT_USER()`, `SHOW GRANTS`, config not cached; fails closed | `127.0.0.1` host (separate cookie jar), separate `APP_KEY`, port checks for 8001 and 3001, recorded processes, fresh browser profile, separate build output (option c) or documented rebuild (a) |
| Concurrency | Worker processes (`coach-worker.php`, `proc_open` without a shell), barrier, a holder released only after MySQL reports the contenders waiting (`Innodb_row_lock_current_waits`), timings; fallback: a concurrent web server (separate approval) | — |
| Data | Factories; fictional `example.com` accounts | Fixed fixture accounts on `@browser-test.example`; generated images |
| Storage | `storage/framework/testing/disks/coach_photos_mysql` (`testing-mysql` kind, separate from the SQLite suite's `testing-sqlite` root; marker with database name) | `storage/app/browser-test/coach-photos` (`browser-test` kind, marker with database name) |
| Cleanup | Migrate fresh per class; database dropped by the developer at feature end | Guarded `migrate:fresh --seed` and file-level photo clearing; refuses the development root or database |

## Implementation-time approvals (not granted by this plan)

Each needs separate, explicit developer authorization when its task is reached:

1. Creating `brightpath_test` and its restricted account (TD-15), and running destructive migrations on it.
2. Creating `brightpath_browser_test` and its restricted account (TD-16), the git-ignored key and password files, the
   launcher, the fixture seeder, and the guarded reset on that database.
3. Running the second instances on ports 8001 and 3001.
4. The frontend build-output choice: option (c) (`next.config.ts` `distDir` from `BRIGHTPATH_NEXT_DIST_DIR` and a
   `frontend/.gitignore` entry) or the fallback (a), a documented rebuild.
5. The concurrent web-server fallback, only if child processes are unavailable.
6. Applying the Feature 002 migrations to `brightpath_dev` (CLAUDE.md §7).
7. Any binary image fixture that cannot be generated in code (TD-24).

## Increment sequencing (the five approved increments; M-12)

| Increment | Technical scope | Depends on | Exit evidence |
|---|---|---|---|
| **1 — Backend and data foundation** | Migrations, models, enums, factories; `CoachRules`, `CoachText`, `PortfolioLink`, catalogs; `CoachEligibility` and configuration; `CoachAccess` and the matrix; `AccountLock`; **all domain actions** and `CoachRestrictionService`; the photo validator, inspector, sanitizer, store and directory, plus the prune command; completeness and checklist; `GET /coach` with its endpoint security set; limiters; shared security changes (TD-9, TD-10) with their regression tests; `phpunit.xml`; inventory tests; the MySQL suite, guard and worker harness | Acceptance of this plan, tasks and analyze; TD-15 infrastructure authorized | Domain-level TR-001 to TR-012, TR-027 (state level), TR-028 to TR-031 pass on SQLite. **Before acceptance**: TR-013 on `brightpath_test`: schema, constraints, collation, migration against existing data, rollback, lock tests, and the domain-level worker scenarios (activation, draft, photo, lifecycle, restriction). If child processes are blocked, the concurrency part is reported untested and acceptance needs the developer's decision on the fallback |
| **2 — Functional Coach onboarding** | Draft, activation and photo staging endpoints, each with the endpoint security set; frontend API layer, `CoachStatusProvider`, `CoachGate`, onboarding integration, `NavigationBlocker` on every surface, the dialog family, Become a Coach entry points (supersession rows 1 to 3); US3 partial: the interim backend-confirmed Dashboard (Coming soon placeholders, no figures) and the interim in-place status panel for `deactivated`, `suspended` and `ineligible` (ui-routes §2.1); `CoachWorkspace.tsx` removed after its last consumer is migrated. **Browser-test infrastructure (TD-16) available** | Increment 1 | Endpoint TR-003, TR-004, TR-006, TR-007, TR-009 (draft path), TR-027, TR-029, TR-030 for these routes; worker scenarios re-run; browser J1, J2, J3 (Increment 2 part: activation to the interim Dashboard), J5 (onboarding), J6 (`none`, `draft` and the interim status view), J8 |
| **3 — Coach workspace and profile management** | Profile and dashboard endpoints and the profile photo path, each with the endpoint security set; `/coach/profile`, the modal editor (M-9 safeguards), `PhotoField`, Dashboard integration (Coming soon metrics, verification panel) | Increment 2 | Endpoint TR-006, TR-007, TR-009 (profile path), TR-010, TR-027, TR-029, TR-030 for these routes; profile worker scenarios re-run; browser J3 (Increment 3 part: 70% and SC-001 values after reload and on a second browser profile), J4, J5, J6 (`active`, `paused`), J9, J10 for these pages |
| **4 — Coach lifecycle and restrictions** | Participation endpoints with the endpoint security set; `LifecyclePanel`, confirmations; restricted, limited and eligibility-lost interfaces; confidentiality at the HTTP level | Increment 3 | Endpoint TR-011, TR-012, TR-027 complete, TR-029, TR-030; lifecycle and restriction worker scenarios re-run; browser J6 (all states), J7 |
| **5 — Verification, acceptance and closure** | Full MySQL suite and worker scenarios; full harness runs; Feature 001 regression; KI-1 repeats; manual checks; requirement reconciliation (FR-100, FR-101); closure report | Increments 1 to 4 | SC-001 to SC-016 reported as passed, failed, deferred or untested; developer acceptance (SC-013) |

**Requirement-to-increment mapping** (domain = Increment 1 foundation; endpoint = the increment exposing the route;
browser = journeys from Increment 2; Increment 5 consolidates every row):

| Requirement | Increment 1 (domain and foundation) | Endpoint increment | Browser |
|---|---|---|---|
| TR-001, TR-002, TR-005, TR-008, TR-031 | All | — | — |
| TR-003, TR-004 (drafts, activation) | Domain actions | 2 | J1, J3 (2) |
| TR-006 (ownership) | `GET /coach` | 2, 3, 4 per route | — |
| TR-007 (stale requests) | Domain actions | 2 (drafts), 3 (profile, photo), 4 (lifecycle) | J4, J7 |
| TR-009 (photos) | Validator, store, directory, prune | 2 (draft path), 3 (profile path) | J5 (2, 3) |
| TR-010 (completeness) | Calculation | 3 | J9 (3) |
| TR-011, TR-012 (lifecycle, restrictions) | Domain actions and service | 4 | J6, J7 (4) |
| TR-013 (MySQL) | **Required before acceptance** | Re-run in 2 to 4 | — |
| TR-014 | — | 2 to 4 (frontend changes) | — |
| TR-015 to TR-021, TR-023 | — | — | From 2, per increment |
| TR-022 | Feature 001 PHPUnit suite | 2 to 4 | Feature 001 harnesses (2 to 4) |
| TR-024 | — | — | 5 (manual) |
| TR-025, TR-026 | Ongoing | Ongoing | 5 |
| TR-027 | `CoachAccess` matrix | 1 to 4, per route | — |
| TR-028 | Route and command inventory | Grown with each route | — |
| TR-029 | Pipeline, bodies, redaction | Grown with each route | — |
| TR-030 | `GET /coach` | Grown with each route | — |
| FR-001 to FR-025, FR-079 to FR-099, FR-102 to FR-107, FR-109, SPR-001 to SPR-012 | Foundations | Interfaces in 2 to 4 | — |
| FR-026 to FR-042, FR-108 | — | 2 | J1 to J3 |
| FR-071 to FR-076 (partial: backend-confirmed entry, interim views) | — | 2 (`GET /coach`) | J3 (2), J6 (2), J8 |
| FR-043 to FR-078 | — | 3 | J3 (3), J4, J5, J9 |
| FR-079 to FR-092, FR-102 to FR-105 (interfaces) | — | 4 | J6, J7 |
| FR-100, FR-101 | — | 2 (onboarding, entry points), 3 (workspace) | 5 (final reconciliation) |

**Increment-boundary interpretation (TD-25, corrected per M-12; reported, not a spec change)**: the spec's increment
map assigns TR-001 to TR-013 and TR-027 to TR-031 to Increment 1, while their user-facing functions land in
Increments 2 to 4. The plan provides **domain-level** evidence for those TRs in Increment 1 (including the MySQL
evidence before acceptance), and writes the **endpoint-level** security, conflict and privacy tests with each endpoint
in the increment that exposes it. Essential security testing is never postponed to Increment 5, which only
consolidates. Each test is still written within the increment that delivers its code, as the spec requires.

### Shared files (single owner; M-13)

Parallel implementation is **not** authorized by this plan. If the developer later authorizes parallel work, each
file below has exactly one owner at a time, and changes to it are made sequentially.

| Area | Shared files | Boundary |
|---|---|---|
| Backend bootstrap and configuration | `bootstrap/app.php`, `config/brightpath.php`, `config/filesystems.php`, `app/Providers/AppServiceProvider.php`, `phpunit.xml`, `phpunit.mysql.xml`, `.env.example` (documentation only) | Changed in Increment 1 only |
| Backend models and schema | `app/Models/User.php`, `database/migrations/` | Increment 1 only; migrations written sequentially by one owner |
| Backend routes and middleware | `routes/api.php`, `routes/web.php` (no change planned), `app/Http/Middleware/*` (no change planned) | One owner per increment for `routes/api.php`; middleware unchanged |
| Backend shared tests | `tests/Feature/Auth/RouteInventoryTest.php`, `tests/Concerns/*`, `tests/TestCase.php` | One owner; extended, never loosened |
| Frontend API and authentication | `src/lib/api.ts`, `src/components/auth/AuthProvider.tsx`, `src/components/auth/guards.tsx` | One owner; `api.ts` gains multipart and `coachApi` in Increment 2 |
| Frontend shell and navigation | `src/components/dashboard/DashboardShell.tsx`, `AccountMenu.tsx`, `SignOutButton.tsx`, `HomeView.tsx`, `src/components/navigation/*`, `src/components/ui/Dialog.tsx` | One owner; navigation protection lands in Increment 2 as one change |
| Frontend Coach module | `src/components/coach/data.ts`, `CoachWorkspace.tsx` (removed in Increment 2 after its last consumer is migrated), `BecomeCoachActions.tsx`, `CoachStatusProvider.tsx`, `CoachGate.tsx`, `StatusPanel.tsx` (interim in Increment 2, completed in Increment 4) | One owner per increment |
| Frontend configuration | `next.config.ts`, `frontend/.gitignore` | Only with the option (c) approval |

Realistic parallelism after Increment 1, if authorized: frontend work for an increment against its accepted contract
while the same increment's backend endpoints are built, without touching another owner's shared files.

## Security, privacy and operational considerations

- **Threats addressed**:
  - cross-account access (session-owner routes, owner-scoped photo lookups, one generic 404);
  - mass assignment (fillable allowlists, unknown-key rejection);
  - restriction bypass (lock, re-check from freshly locked rows, tokens);
  - eligibility spoofing (code-level domain list, exact environment);
  - malicious uploads (structural rejection, R9);
  - private photo exposure (private disk, owner-only streaming, no URLs, `local.serve` off, no `storage/*` route);
  - destructive file operations (the fail-closed directory validator, C-1);
  - information leakage (allowlist resources, generic denials, exact bodies, log redaction);
  - denial of service (per-user limits, the daily upload limit, one staged photo per account, bounded parsing and
    decoding);
  - race conditions (R4, R5, R10).
- **Privacy**: purpose-limited fields only (SPR-003). No IP address, user agent, date of birth, documents or
  free-text reasons. Metadata is stripped from photos. Events hold categories only.
- **Retention and deletion** are unresolved (UD-7, PR2-5). The cascade foreign keys do not pre-empt future lawful
  deletion (data-model §6).
- **Operations**: the photo prune command is manual (there is no scheduler; hosting is deferred). Production PHP
  limits are documented (TD-23). A production photo root is refused until UD-8. Development photos sit under OneDrive
  sync, so only generated images may be used. No production deployment is in scope.

## Technical decisions (approved 2026-12-11)

| ID | Decision | Group | Alternatives | Reference |
|---|---|---|---|---|
| TD-1 | The seven-table schema (a constitutional deferred decision) | D-TECH.1 | Fewer tables (JSON arrays for languages, areas and skills); separate restriction or verification tables | data-model; R2 |
| TD-2 | Validated JSON draft document with `schema_version` | D-TECH.1 | Relational mirror tables | R3 |
| TD-3 | Account-row locking with a fixed lock order (users, then profile or draft, then photos); draft generation ULID; `revision`; `status_revision`. **Corrected (M-2)**: in-transaction re-checks use the freshly locked rows | D-TECH.3 | Revision only; optimistic updates without locks; `ETag`; advisory locks | R4 |
| TD-4 | `app/Coach` domain namespace with focused action classes and the `CoachAccess` and `CoachEligibility` components (new patterns for this codebase) | D-TECH.1 | Logic in controllers and models (Feature 001 style); Policies | R6; Complexity Tracking |
| TD-5 | The API contract: 16 endpoints, POST action endpoints instead of DELETE, body tokens, error messages and shapes (a deferred decision). **Corrected (M-5, M-14)**: no model binding; exact 404 bodies; 404 when no draft and 409 when a different draft exists; activation check order | D-TECH.2 | DELETE with a CORS change; header tokens | contracts/coach-api.md; R14 |
| TD-6 | Rate-limit values | D-TECH.2 | Other values | R15 |
| TD-7 | Development activation configuration: the flag, the email allowlist and the code-level reserved domain list; `phpunit.xml` forces it off | D-TECH.2 | Allowlist only; domain only | R7 |
| TD-8 | Photo pipeline on GD, `exif`, `fileinfo`, `zlib` and `hash` with no new dependency; same-format re-encoding; no resizing; a dedicated `coach_photos` disk; manual `coach:photos:prune`. **Corrected**: strict structural validation and rejection (B-3); output over 2 MiB rejected (M-14); one staged photo per account with supersession and retirement (B-1); reserve, write, finalize (M-3); recoverable purge (M-4); roots fixed per environment kind and the directory validator (C-1); the 1-hour window applies only to retiring abandoned `pending` rows | D-TECH.4 | `intervention/image`; `imagick`; normalize to WebP; resize; a scheduler; a three-photo staging limit (replaced, B-1); re-encoding instead of rejection (rejected, B-3) | R9; R10 |
| TD-9 | Set `local.serve` to `false`; the `coach_photos` disk has no `serve` and no `url`; assert on the full route list that no `storage/*` route exists; Feature 001 routes unchanged (shared configuration) | D-TECH.5 | Leave it as is (inert, but an unnecessary surface) | R9; contracts §10 |
| TD-10 | Redacted reporting of `QueryException` in `bootstrap/app.php` (shared, global). **Corrected (M-6)**: logs class, SQLSTATE, driver code, connection name, operation category and application frame only; never messages, SQL (raw or interpolated), bindings or traces with arguments; regression tests | D-TECH.5 | Rely on not logging; accept bindings in logs; log SQL templates (rejected: not established to be literal-free) | R19 |
| TD-11 | Text rules: NFC, code-point counting, collapsing internal whitespace in skills, the case-fold key; URL duplicate normalization; **rejecting embedded URL credentials** (narrows accepted input) | D-TECH.8 | Grapheme counting; no collapsing; accepting credentials | R11 |
| TD-12 | Language codes (BCP 47) and learning-area codes; mirrored frontend constants with no catalog endpoint | D-TECH.8 | ISO 639-3 for all; a catalog endpoint | R11 |
| TD-13 | The account name shown is the first and last name from My Profile (not `display_name`) | D-TECH.2 | `display_name` when set | ui-routes §7 |
| TD-14 | Suspended responses: **corrected (M-14)**: they contain the effective status `suspended`, the generic explanation and the capability flags, and omit the underlying participation status, `status_revision`, restriction details, reasons, actors and events. Activation availability has no reason codes; the activation basis is never exposed | D-TECH.2 | Expose reason codes or basis | contracts §1, §4.1 |
| TD-15 | Isolated MySQL test database `brightpath_test` with its restricted account, `phpunit.mysql.xml`, `MySqlTestCase` and `MySqlIsolationGuard`, and destructive migrations on that database. **Corrected (B-2, M-10)**: forced settings including `DB_URL`; dedicated password variable; guard before migrations; worker-process concurrency harness with capability checks; the concurrent web server only as an approved fallback. Approved at the design level; creation needs separate authorization | D-TECH.7 | None that satisfies TR-013; sequential HTTP (not concurrency evidence) | R16 |
| TD-16 | Isolated browser-test environment: database and account `brightpath_browser_test`, the launcher, the guarded fixture seeder and reset, ports 8001 and 3001, the `verify-coach.mjs` harness. **Corrected (M-11)**: `127.0.0.1` host, process-only `APP_KEY`, distinct cookies, port checks, recorded processes, separate build output (c) or rebuild (a). Approved at the design level; creation needs separate authorization | D-TECH.7 | Simulated API responses (do not meet the spec's M-2); a shared development database (prohibited); an isolated worktree (needs its own dependency installation) | R17 |
| TD-17 | Lifecycle stale policy. **Corrected (M-1)**: `status_revision` required for Pause, Resume and Reactivate; Deactivate evaluated against the committed participation status (US7 scenario 9); the stale Deactivate is an explicitly accepted residual | D-TECH.3 | Token for all transitions (contradicts US7 scenario 9); tokens only for Resume and Reactivate (original proposal; allowed a stale Pause) | R5 |
| TD-18 | A repeated lifecycle action returns 409 (not a silent success) | D-TECH.3 | Idempotent 200 | R5 |
| TD-19 | Add the `/coach/profile` route (no existing route changed) | D-TECH.6 | Keep the profile inside the onboarding wizard (contradicts FR-043 and FR-044) | ui-routes §1 |
| TD-20 | Photo upload on selection (staging) for server validation feedback; attached only on Save. **Corrected (B-1)**: one staged photo per account; Cancel discards it; 404 and 409 on discard ignored | D-TECH.4 | Upload only at Save time | R10; R20 |
| TD-21 | A small native-`<dialog>` component family (Dialog, ConfirmDialog, UnsavedChangesDialog) and the `NavigationBlocker` context; no UI library. **Corrected (M-7, M-9)**: `guardedNavigate()` and `forceNavigate()`; every surface covered; dialog re-open and backdrop safeguards | D-TECH.6 | A UI library (needs approval); history manipulation (rejected, M-8) | R20 |
| TD-22 | `CoachRestrictionService` exists in application code, called only by tests, the workers and the guarded seeder; inventory tests prove no route or command uses it; it takes the account lock first | D-TECH.3 | Test-only helper (then the FR-107 rules would not live in the domain for future use) | R18 |
| TD-23 | Documented production PHP requirements (upload and post limits, memory, GD with JPEG, PNG and WebP, `zlib`, `exif`, `fileinfo`), verified at hosting time | D-TECH.4 | — | R9 |
| TD-24 | Test images generated in code, including the malicious and invalid fixtures; no committed binary fixtures unless unavoidable | D-TECH.8 | Committed fixture files | Testing strategy |
| TD-25 | The increment-boundary interpretation. **Corrected (M-12)**: domain evidence and MySQL verification in Increment 1; the endpoint security set with every endpoint; browser infrastructure from Increment 2 | D-TECH.9 | Move draft and activation tests to Increment 2 | Increment sequencing |

## Stakeholder decisions and public-release blockers (unchanged)

- **Deferred stakeholder decisions**: UD-1 (age and minors), UD-2 (email verification), UD-3 (legal agreements and
  consent), UD-4 (production eligibility prerequisites), UD-5 (verification provider), UD-7 (retention, deletion,
  data subject rights), UD-8 (production storage and hosting, including the production photo root), UD-9 (technical
  representation; now covered by TD-1, approved). UD-6 is resolved.
- **Public-release blockers**: PR2-1 to PR2-10 (spec) and the Feature 001 `closure.md` checklist PR-1 to PR-12. None
  is removed or weakened by this plan. PR2-10 (an approved operational restriction mechanism, satisfying FR-085,
  FR-090, FR-092 and FR-107) is untouched; this plan adds no operator mechanism.

## Notes for future features (recorded now, not implemented)

- Any future discovery, booking, payment or other marketplace capability must require `activation_basis =
  production` **and** its own eligibility. A development-activated profile must never qualify (FR-104).
- A future operator mechanism (PR2-10) should call `CoachRestrictionService` behind its own approved authorization
  and audit design, and take the account lock first.
- Future account deletion must define the order in which Coach data and photo files are removed, and retention
  (data-model §6, UD-7).
- A production photo root must be approved with hosting (UD-8); the directory validator refuses one until then.
- Resizing or derivative images may be needed for public profiles.

## Specification observations (no spec change made)

1. **US7 scenario 9 and stale lifecycle requests**: reconciled by the corrected TD-17 (R5) without contradicting the
   spec. The stale Deactivate is an accepted residual that the scenario itself requires.
2. **The increment map lists Increment 1 tests whose features land later**: reconciled by the corrected TD-25.
3. **"Account name" composition is not specified**: TD-13 uses first and last name. It is presentational and
   reversible.
4. **FR-108 and FR-045, browser Back and Forward between client-side routes** (M-8): **resolved by the approved
   D-TECH.11 clarification (2026-12-11).** Before it, FR-108 named neither browser Back nor Forward between
   application pages, for which the design provides neither a dialog nor a warning (the App Router handles them
   without an unload, and `onNavigate` does not run; research R20). FR-108 now:
   - defines application-controlled navigation (sidebar, dashboard shell, workspace switcher, account menu,
     application links, user-initiated programmatic navigation, Sign Out), which keeps the three-choice dialog;
   - defines browser-controlled navigation (Back, Forward, reload, tab or window closure, address bar entry), which
     receives best-effort protection with no guaranteed dialog or warning, while saved backend information stays
     intact;
   - gives mandatory authentication and authorization redirects precedence, with unsaved input discarded.

   FR-045 refers to FR-108 for the same limits. The design (ui-routes §3, research R20) already matched this, so no
   technical decision changed.

No other observation requires a specification change, and no contradiction remains.

## Complexity Tracking

| Item | Why needed | Simpler alternative rejected because |
|---|---|---|
| **EX-002.1: existing feature branch and pre-specification UI checkpoint** | Approved explicitly by the developer on 2026-12-10, after the Feature 002 preflight report (spec, "Governance Exception EX-002.1"). **Deviation**: the exploratory Coach UI (`ff079d7`, frontend only) was committed on `002-coach-onboarding` (base `95553d6`) before the specification existed, reversing the specify → plan → tasks → implement order and departing from the CLAUDE.md §8 procedure. **Justification**: the UI was built to support a stakeholder meeting, and the CEO subsequently approved its Coach onboarding visual direction. **Scope, exactly as accepted**: (a) running Feature 002's Spec Kit workflow on the existing branch, with no new branch and no new feature number; (b) keeping `ff079d7` as the visual baseline; (c) replacing the standard pre-flight with the **adapted pre-flight** (correct branch and HEAD, clean tree, successful fetch, `dev` synchronized with `origin/dev`, the feature branch synchronized with its remote and 0 behind / 1 ahead of `dev`, number 002 uniquely assigned, the spec directory absent, no `SPECIFY_*` variables; all passed on 2026-12-10). **Safeguards**: no permanent change to the constitution or CLAUDE.md; `/speckit-plan`, `/speckit-tasks` and the mandatory `/speckit-analyze` are not skipped; no security, privacy, testing or acceptance requirement is waived; the exploratory UI is not a completed implementation and its behaviour must be reconciled with the spec (FR-100) | Starting a new branch from `dev` and discarding `ff079d7` would lose the CEO-approved visual direction. The exception covers nothing else, and this plan introduces no other deviation |
| `app/Coach` domain namespace with action classes (TD-4) | Activation, saves and transitions need a transaction, the account lock, re-checks and events in one place, reused by tests, workers and the restriction service | Controller-embedded logic would duplicate the lock and re-check sequence across six controllers. A repository or service layer per model is unnecessary |
| Account-level row locking plus two concurrency counters (TD-3, TD-17) | Required by FR-109's cross-table cases and the lifecycle stale cases (R5) | Revision counters alone cannot handle discarded or replacement drafts or cross-table races. One counter for content and lifecycle would make edits and pauses conflict needlessly |
| Custom structural image validation instead of a library (TD-8, B-3) | TR-029 requires rejecting prohibited content before acceptance. Format-boundary, chunk and marker rules are needed regardless of the decoder; GD is already present and is the decoder either way | `intervention/image` adds a dependency without providing the structural rules. `imagick` is not installed and has a wider attack surface. Re-encoding alone would not satisfy TR-029 |
| Photo directory validator and reserve, write, finalize protocol (C-1, B-1, M-3, M-4) | Destructive file operations must fail closed, and uploads must never lose a valid photo or leave an untracked file | A configurable root with a simple prefix check, or an age-based orphan sweep, could delete unrelated or in-progress files |
| Worker-process concurrency harness (TD-15, B-2) | One PHPUnit process cannot run blocking operations concurrently, and `php artisan serve` is single-request on Windows, so neither proves concurrency | Sequential HTTP requests and same-process tests prove only lock acquisition, not race outcomes |
| A second backend and frontend instance for browser tests (TD-16) | The spec's M-2 requires an isolated browser-test backend with controlled fixtures. Suspended and eligibility-lost states cannot be reached through ordinary journeys | Simulated API responses do not exercise the backend. Using `brightpath_dev` is prohibited for tests |

## Agent context

The installed `speckit-plan` workflow has no agent-context update step in this version, and no hook is registered
(`.specify/extensions.yml` is absent). **`CLAUDE.md` and other agent files were not modified.** Updating `CLAUDE.md`
(for example to correct its outdated "unmodified skeleton" backend description, or to add Feature 002 commands) needs
separate developer approval.
