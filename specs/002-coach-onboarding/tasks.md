---

description: "Implementation tasks for Feature 002 — Coach Onboarding and Management"
---

# Tasks: Coach Onboarding and Management (Feature 002)

**Input**: the accepted design documents in `specs/002-coach-onboarding/`: [spec.md](spec.md),
[plan.md](plan.md) (accepted 2026-12-11, `1493d1d`), [research.md](research.md), [data-model.md](data-model.md),
[contracts/coach-api.md](contracts/coach-api.md), [contracts/ui-routes.md](contracts/ui-routes.md),
[quickstart.md](quickstart.md).

**Status**: generated 2026-12-11. **Nothing here is implemented, run or verified.** Every evidence item stays
**untested** until it is actually produced. The mandatory `/speckit-analyze` must run, and its critical findings must be
resolved, before T001 starts.

**Tests are mandatory.** The constitution (Principle V) and the spec's Testing Requirements (TR-001 to TR-031) override
the template's optional-test default. Test-first applies to every security-critical and data-integrity task: eligibility,
`CoachAccess`, the domain actions, the tokens, the image validator, inspector and sanitizer, the directory validator,
the photo store and purge, and the restriction service. Write those tests first and confirm they fail for the expected
reason before implementing. Existing tests are extended, never weakened, removed or bypassed.

**Organization**: the five approved increments (plan, "Increment sequencing") are the top-level structure. Inside
Increments 2 to 4, tasks are grouped and labelled by user story. Increment 1 tasks are foundational for every story and
carry no story label. Each increment ends with a verification checkpoint that also carries no story label.

## Format: `[ID] [P?] [Story?] Description`

- **[P]**: can run in parallel with the other [P] tasks of the same group once its listed dependencies are done
  (different files, no shared-file conflict). [P] is never used merely to increase concurrency.
- **[USn]**: the user story the task serves (spec.md, User Stories 1 to 9).
- **Session A / Session B**: the suggested stream when two Claude sessions run concurrently (see "Two-session
  execution"). The label is a suggestion; the dependencies are binding.
- **Deps**: tasks that must be complete first. **AG-n**: an infrastructure approval group that must be granted first.
- Field constraints are cited from `data-model.md` as `table.column` (for example `coach_photos.state`); the canonical
  definition is in data-model §3 to §5 and is not repeated here.

## Path conventions

- Backend: `backend/` (Laravel 13). Paths such as `app/…`, `tests/…`, `config/…` are relative to `backend/`.
- Frontend: `frontend/` (Next.js 16). Paths such as `src/…`, `scripts/…` are relative to `frontend/`.
- Evidence: `specs/002-coach-onboarding/verification.md` (per-increment evidence log, created in T001) and
  `specs/002-coach-onboarding/closure.md` (Increment 5).

---

## Infrastructure approval groups (consolidated; none is granted by this file)

Each group needs explicit developer authorization before the first task that uses it. Writing the code for an
infrastructure component (for example `phpunit.mysql.xml` or the launcher) needs no approval; creating databases or
accounts, running destructive commands, starting extra servers and changing approval-gated files does.

| Group | Needed before | Operations | Source |
|---|---|---|---|
| **AG-1 — Increment 1: isolated MySQL verification** | **The start of Increment 1** (readiness checked in T001), because T043 and T044 are written test-first against `brightpath_test`; it then covers T045 and every later MySQL run (T053, T073, T080, T089, T090) | 1. The developer creates database `brightpath_test` and account `brightpath_test` with privileges on that database only (nothing on `brightpath_dev`). 2. Standing approval for destructive migrations (`migrate:fresh`, `down()` rollback tests) **on `brightpath_test` only**, run by the MySQL suite. 3. **Process-scoped password only** (quickstart §3): the developer enters `BRIGHTPATH_TEST_DB_PASSWORD` with a hidden prompt in a trusted local terminal and starts from that terminal the process that runs the suite. If the agent's shells actually inherit the variable (checked as present or absent only, never displayed), the agent runs the MySQL suite; otherwise the developer runs it in that terminal and shares the output, which the agent records. The password is never written to a file, a persistent user or system variable, a log, a prompt, a report or a commit, and no environment file is edited. 4. Running independent PHP worker processes through `proc_open` during the MySQL suite | plan "Implementation-time approvals" 1; TD-15; research R16 |
| **AG-1F — conditional fallback** | Only if T045 finds child processes unavailable or blocked | A concurrent web server on `brightpath_test` for the concurrency scenarios. Until approved, those scenarios are reported **untested** and Increment 1 acceptance needs the developer's decision | plan approvals 5; research R16 |
| **AG-2 — Increment 2: browser-test environment and local development database** | T065 (files and processes), T067 (first harness run) | 1. The developer creates database `brightpath_browser_test` and account `brightpath_browser_test` (same grant rules). 2. The git-ignored key and password files under `backend/storage/app/browser-test/`. 3. Standing approval for the guarded reset and seed (`migrate:fresh --seed` and photo clearing) **on `brightpath_browser_test` only**, for Increments 2 to 5. 4. Running the second instances on `127.0.0.1:8001` and `127.0.0.1:3001`. 5. The build-output choice: option (c) (`frontend/next.config.ts` `distDir` from `BRIGHTPATH_NEXT_DIST_DIR` plus a `frontend/.gitignore` entry) or fallback (a), a documented rebuild. 6. Applying the five Feature 002 migrations to `brightpath_dev` (non-destructive `migrate`; needed for ordinary local development on `localhost:8000` from Increment 2) | plan approvals 2, 3, 4, 6; TD-16; research R17; CLAUDE.md §7 |
| **AG-X — only if it arises** | Any task | A binary image fixture that cannot be generated in code (TD-24); any new dependency (for example the `intervention/image` fallback, R9). Neither is expected | plan approvals 7; TD-8 |
| **AG-5 — Increment 5: final cleanup** | T097 | Dropping `brightpath_test` and `brightpath_browser_test` and their accounts at feature end (a developer action); clearing the browser-test photo root | plan "Isolation infrastructure", Cleanup row |

Git operations (staging, commits, pushes, merges) are never implied by any task. Each needs separate developer
authorization (CLAUDE.md §8). Running two Claude sessions concurrently also needs the developer's go-ahead at
implementation time (plan, "Shared files": parallel work is permitted only once authorized).

---

## Increment 1 — Backend and data foundation (blocking for every user story)

**Goal**: the schema, models, rules, eligibility, capability matrix, account lock, all domain actions, the restriction
service, the photo pipeline, store, directory validator and prune command, completeness, `GET /api/v1/coach`, the
shared security changes and the isolated MySQL suite.

**Exit evidence (plan, Increment 1)**: domain-level TR-001 to TR-012, TR-027 (state level), TR-028 to TR-031 pass on
SQLite. **Before acceptance**: TR-013 on `brightpath_test` (schema, constraints, collation, migration against existing
data, rollback, lock tests, domain-level worker scenarios), or the concurrency part reported untested with the
developer's decision on AG-1F.

### Phase 1: Setup

- [X] T001 Run the Increment 1 start checks and create the evidence log `specs/002-coach-onboarding/verification.md`: branch `002-coach-onboarding`, clean tree, `/speckit-analyze` completed with no unresolved critical finding, **AG-1 granted and `brightpath_test` ready** (the database and restricted account exist; the password route decided: inherited by the agent's shells, checked as present or absent without displaying it, or developer-run), and the backend test-isolation preflight (`php artisan about` shows config NOT CACHED; no `DB_*` shell variables; no `backend/.env.testing`). The log has one section per increment with every TR and SC listed as **untested** (quickstart §8, §8.1). Session A
- [X] T002 Add `dev_coach_activation` (`(bool) env('BRIGHTPATH_DEV_COACH_ACTIVATION', false)`) and `dev_coach_accounts` (`env('BRIGHTPATH_DEV_COACH_ACCOUNTS', '')`) to `backend/config/brightpath.php`, and force `BRIGHTPATH_DEV_COACH_ACTIVATION=false` and an empty `BRIGHTPATH_DEV_COACH_ACCOUNTS` in `backend/phpunit.xml` (plan, "Development activation safeguards"; R7; FR-008 to FR-011, SPR-009). Document both keys in `backend/.env.example` as `BRIGHTPATH_DEV_COACH_ACTIVATION=false` and an empty `BRIGHTPATH_DEV_COACH_ACCOUNTS=`, with no secret and no account, following the Feature 001 `BRIGHTPATH_DEV_REGISTRATION` precedent (CLAUDE.md §6; developer-approved 2026-12-11 for implementation time). `backend/.env` and any other environment file are never edited. Deps: T001. Session A
- [X] T003 In `backend/config/filesystems.php`, add the private `coach_photos` disk with no `serve` and no `url`, and set `local.serve` to `false` (TD-9; contracts §10; research R10). The disk root is derived per environment kind by `CoachPhotoDirectory` (T021), never from free-form configuration. Deps: T001. Session A

### Phase 2: Foundational

#### 2a. Schema, enums and models (Session A)

- [X] T004 Write `backend/tests/Feature/Coach/CoachSchemaTest.php` first (TR-001): every database-enforced constraint in data-model §9 (unique `user_id` on drafts and profiles, unique `photo_id` on both, unique `public_id` and `path`, the three per-profile unique keys, foreign keys, `RESTRICT` on photo references), and `down()` of each migration dropping only its own tables in reverse order. Confirm it fails before T005. Deps: T001
- [X] T005 Create the five additive migrations in `backend/database/migrations/`, in data-model §8 order, written sequentially by one owner: (1) `create_coach_photos_table` with `coach_photos.public_id`, `coach_photos.user_id`, `coach_photos.state`, `coach_photos.path`, `coach_photos.mime`, `coach_photos.width`, `coach_photos.height`, `coach_photos.size_bytes`, `coach_photos.state_changed_at` and its four indexes; (2) `create_coach_profiles_table` with `coach_profiles.user_id`, `coach_profiles.headline`, `coach_profiles.introduction`, `coach_profiles.experience`, `coach_profiles.education`, `coach_profiles.certifications`, `coach_profiles.portfolio_links`, `coach_profiles.photo_id`, `coach_profiles.participation_status`, `coach_profiles.restricted_at`, `coach_profiles.activation_basis`, `coach_profiles.activated_at`, `coach_profiles.revision`, `coach_profiles.status_revision`; (3) `create_coach_profile_attribute_tables` with `coach_profile_languages.language`, `coach_profile_languages.position`, `coach_profile_learning_areas.learning_area`, `coach_profile_learning_areas.position`, `coach_profile_skills.name`, `coach_profile_skills.name_key` (the `utf8mb4_bin` statement guarded by driver), `coach_profile_skills.position`; (4) `create_coach_onboarding_drafts_table` with `coach_onboarding_drafts.public_id`, `coach_onboarding_drafts.user_id`, `coach_onboarding_drafts.current_step`, `coach_onboarding_drafts.data`, `coach_onboarding_drafts.schema_version`, `coach_onboarding_drafts.photo_id`, `coach_onboarding_drafts.revision`; (5) `create_coach_status_events_table` with `coach_status_events.event`, `coach_status_events.from_status`, `coach_status_events.to_status`, `coach_status_events.participation_status`, `coach_status_events.actor_type`, `coach_status_events.activation_basis`, `coach_status_events.reason_category`, `coach_status_events.created_at`. No change to `users`, `user_profiles` or `sessions`. T004 passes on SQLite. Do **not** run them against `brightpath_dev` (AG-2 item 6). Deps: T004
- [X] T006 [P] Create the twelve backed enums in `backend/app/Enums/` (data-model §5: `ParticipationStatus`, `CoachLifecycleStatus`, `CoachState`, `CoachCapability`, `ActivationBasis`, `CoachPhotoState`, `CoachStatusEvent`, `CoachActorType`, `RestrictionReasonCategory`, `CoachLanguage` with the 16 BCP 47 codes of contracts §8.1, `LearningArea` with the 6 codes of §8.2, `VerificationType`) with `backend/tests/Unit/Coach/CoachEnumsTest.php`: catalogs exact, unknown stored values fail closed (no capability). Deps: T001
- [X] T007 Create the models in `backend/app/Models/` (`CoachProfile`, `CoachOnboardingDraft`, `CoachPhoto`, `CoachProfileLanguage`, `CoachProfileLearningArea`, `CoachProfileSkill`, `CoachStatusEvent`) and add the Coach relations to `backend/app/Models/User.php`, following Feature 001 conventions (`#[Fillable]`/`#[Hidden]`, fail-closed enum casts). Application-enforced protections (data-model §9): `coach_profiles.activation_basis` not fillable and guarded by an `updating` hook that throws when dirty; `CoachStatusEvent` throws on `update` and `delete`, and `coach_status_events.reason_category` is hidden; `coach_photos.path` and every internal ID hidden. Deps: T005, T006
- [X] T008 Create `backend/database/factories/CoachProfileFactory.php`, `CoachOnboardingDraftFactory.php`, `CoachPhotoFactory.php` and `backend/tests/Concerns/InteractsWithCoach.php` (`makeCoach(state)` for every `CoachState`, eligibility toggles for the development exception, fictional `example.com` accounts only, generated images through `CoachImageFixtures` once T017 exists). Deps: T007

#### 2b. Text, catalogs and validation rules

- [X] T009 [P] Write `backend/tests/Unit/Coach/CoachTextTest.php`, `PortfolioLinkTest.php` and `CatalogTest.php` first (TR-005, research R11): NFC, trimming, internal-whitespace collapse for skills, code-point counting, the case-fold key (`Python`/`python` equal, `Español`/`Espanol` distinct), URL schemes, embedded credentials rejected (TD-11), duplicate-link normalization (path case and meaningful query parameters stay distinct), 2,048 limit. Deps: T001
- [X] T010 [P] Implement `backend/app/Coach/Support/CoachText.php` and `backend/app/Coach/Support/PortfolioLink.php` until T009 passes. Deps: T009
- [X] T011 Write `backend/tests/Unit/Coach/CoachRulesTest.php` first (TR-005 domain level, FR-015 to FR-025, FR-028): every boundary at exact, −1 and +1 for headline 5/80, introduction 40/600, skill 2/50, skills 1/12, experience 1,000, education 500, certifications 500, links 3 × 2,048; draft rule set versus strict rule set (data-model §4); unknown and protected keys rejected, including any date-of-birth, age, identity-document, qualification-evidence or legal-acceptance key such as `date_of_birth`, `age`, `id_document`, `terms_accepted` or `consent` (FR-012, FR-099); a "suggested" label has no effect (BL-2); markup kept as text; each catalog value accepted and unknown, custom, duplicate and empty selections rejected; verbatim messages from contracts §9. Deps: T006, T010
- [X] T012 Implement `backend/app/Coach/Support/CoachRules.php` (draft and strict rule sets shared by Form Requests and activation) covering the draft keys `coach_onboarding_drafts.data` (data-model §4) and the profile columns `coach_profiles.headline`, `coach_profiles.introduction`, `coach_profiles.experience`, `coach_profiles.education`, `coach_profiles.certifications`, `coach_profiles.portfolio_links`, `coach_profile_languages.language`, `coach_profile_learning_areas.learning_area`, `coach_profile_skills.name`, until T011 passes. Deps: T011

#### 2c. Eligibility, capability matrix and account lock (test-first)

- [X] T013 Write `backend/tests/Unit/Coach/CoachEligibilityTest.php` and `backend/tests/Feature/Coach/DevelopmentActivationConfigTest.php` first (TR-008 domain level, TR-031, SPR-009, FR-008 to FR-011, FR-104): all four conditions required (exact `local` environment, flag on, active account, allowlisted email on a reserved fictional domain); each missing condition denies; `production`, `staging` and `testing` deny with the flag on; real-looking domains deny; the production rule is never satisfied and is independent of `email_verified_at`; committed defaults off and empty; no secret or real account in committed configuration (a scan). Deps: T002, T007
- [X] T014 Implement `backend/app/Coach/CoachEligibility.php` (code-level reserved domain list; evaluated from the given, possibly locked, account; never writes) until T013 passes. Deps: T013
- [X] T015 Write `backend/tests/Unit/Coach/CoachAccessTest.php` first (TR-027 state level, FR-079, FR-083, FR-087, FR-102, FR-103): state resolution in the data-model §7 order (account status, restriction, profile or draft, deactivated, eligibility, participation); every state × capability cell of data-model §7 with its denial code (403, 404 or 409); `stateFor()` uses the passed locked rows, never the middleware user; `eligibleForFutureDiscovery()` false in every state. Deps: T007, T014
- [X] T016 Implement `backend/app/Coach/CoachAccess.php` (`state()`, `stateFor(lockedUser, lockedProfile)`, capability flags, `require()` throwing the generic 403 of contracts §0.4) and `backend/app/Coach/Support/AccountLock.php` (`forUpdate()` on the `users` row, always the first lock; lock order users → profile or draft → photos) until T015 passes. Deps: T015

#### 2d. Photo pipeline, directory safety, store and prune (Session B)

- [X] T017 [P] Create `backend/tests/Support/CoachImageFixtures.php`: byte-level builders for every quickstart §4 fixture (GD-generated valid JPEG baseline and progressive, PNG palette, alpha and interlaced, WebP lossy, lossless and alpha; EXIF with GPS and Orientation 6; `COM` with `<script>`; `<?php` in EXIF and `tEXt`; data or ZIP after `EOI` and `IEND`; MPF with a second image; `SOF3`; corrupt CRC; truncated JPEG; `zTXt` bomb; RIFF size mismatch; unknown chunks; APNG; animated WebP; 127/128/4,096/4,097 dimension cases; exact 2,097,152 and 2,097,153-byte inputs; a forced over-2-MiB re-encode case). No personal images; no committed binary files (TD-24; AG-X if a case cannot be built). Deps: T001
- [X] T018 [P] Write `backend/tests/Unit/Coach/CoachImageStructureValidatorTest.php`, `CoachPhotoInspectorTest.php` and `CoachPhotoSanitizerTest.php` first (TR-009, TR-029, SPR-004, B-3): every validation row of quickstart §4 with its verbatim message (contracts §9); bounded parsing (at most 1,024 segments or chunks, 64 KiB inflation bound, header dimensions checked before decoding); GPS and all metadata removed; orientation applied; alpha preserved; same-format re-encoding; output re-validated; output over 2,097,152 bytes rejected. Deps: T017
- [X] T019 Implement `backend/app/Coach/Photos/CoachImageStructureValidator.php`, `CoachPhotoInspector.php` and `CoachPhotoSanitizer.php` (pure processing, no storage; GD, `exif`, `fileinfo`, `zlib`, `hash`; no new dependency) until T018 passes. Re-encoding never substitutes for rejection. Deps: T018
- [X] T020 Write `backend/tests/Unit/Coach/CoachPhotoDirectoryTest.php` first (C-1, research R10): fixed per-kind roots (`testing-sqlite`, `testing-mysql`, browser-test, development; production refused until UD-8; each suite identity matched exactly, never adopted or rewritten); canonical path checks; refusal of `storage/app/private`, `storage/app`, `base_path()` and anything outside `storage/`; missing, malformed, wrong-kind or wrong-database marker refuses; strict `{ULID}.{jpg|png|webp}` names; regular files only; no recursion; symbolic links not followed and a junction case where the environment permits (otherwise recorded **untested**); decoy files and directories survive every case. Deps: T003
- [X] T021 Implement `backend/app/Coach/Photos/CoachPhotoDirectory.php` (fails closed: nothing written or deleted on any failure; re-validation before each batch) until T020 passes. Deps: T020
- [X] T022 Write `backend/tests/Feature/Coach/CoachPhotoStoreTest.php` first (TR-009, FR-053 to FR-063, B-1, M-3, M-4, research R10 and S4/S6): reserve → exclusive write → finalize; capability re-checked under the lock at reserve and finalize (lost before finalize → 403, the new row `discarded` and its file purged, previous staged and attached photos unchanged); write failure leaves previous photos unchanged; at most one `staged` photo per account (a newer finalize supersedes the older, which gets 409 and is `discarded`); **late finalize after the prune retired the `pending` row → 409, nothing staged, and the late file becomes an orphan swept later**; purge order (lock row, `discarded` and unreferenced, directory checks, delete file, delete row); file deletion failure keeps the row for retry; an absent file counts as safe absence; purge refuses `staged`, `attached` or referenced rows; purges are idempotent and converge when concurrent or interrupted; `discarded` is terminal. Uses the `testing-sqlite`-kind root. Deps: T008, T016, T019, T021
- [X] T023 Implement `backend/app/Coach/Photos/CoachPhotoStore.php` (reserve, write, finalize, supersession, retirement, purge scheduled `afterCommit`), maintaining `coach_photos.state`, `coach_photos.state_changed_at`, `coach_photos.path`, `coach_photos.public_id`, `coach_photos.mime`, `coach_photos.width`, `coach_photos.height` and `coach_photos.size_bytes`, until T022 passes. Only the store touches the `coach_photos` disk, always through `CoachPhotoDirectory`. Deps: T022
  - **Resolved (Increment 1 closure review, 2026-12-18; Session B)**: (1) a capability lost before finalize now commits the reservation's `discarded` state, purges it after commit and only then returns 403 (`CoachPhotoStoreTest`, suspension and restriction, including a failed purge that keeps a non-attachable recovery record). (2) The purge is account-first (research R4) and keeps its bounded retry; `backend/tests/Feature/Coach/CoachPhotoPurgeRetryTest.php` (16 tests, SQLite without a wrapping transaction) covers the retry, confirmed absence on the retry, no retry for other errors, the `discarded` row kept on exhaustion, checks repeated per attempt, the account-before-photo lock order and every purge caller running outside a transaction. See verification.md, "Increment 1 closure review".
  - **Closed (2026-12-19; Session B)**: T022's bolded case is covered by `CoachPhotoStoreTest::test_late_finalize_after_the_prune_retired_the_reservation_returns_409_and_converges`, two cases (the real prune command retires and purges the reservation before the write; the reservation retired with its purge deferred): retirement before the write, 409 with the exact message, nothing staged or attached, the prune converges (row and late or orphan file removed), unrelated photos and references unchanged. 2 tests, 45 assertions. The class docblock no longer claims MySQL or prune-suite coverage of late finalize. Test-only change; no production code changed.
- [X] T024 Write `backend/tests/Feature/Coach/PruneCoachPhotosTest.php` first (C-1, M-4, quickstart §4 "Directory safety and prune"): `--dry-run` deletes nothing and reports; a real run purges `discarded` unreferenced rows and files; retires `pending` rows older than the 1-hour liveness window **under the locks** and purges them; never touches a `pending` row inside the window or its in-progress file (liveness from the state machine, never from file age); removes orphan files (no row in any state) only; leaves `staged` and `attached` photos and files untouched; every decoy survives; refuses on any directory-validator failure. Deps: T023
- [X] T025 Implement `backend/app/Console/Commands/Coach/PruneCoachPhotos.php` (`coach:photos:prune`, manual, `--dry-run`) until T024 passes. Deps: T024

#### 2e. Domain actions and restriction service (Session A; test-first)

- [X] T026 Write `backend/tests/Unit/Coach/Actions/OnboardingDraftActionsTest.php` first (TR-003, TR-007 logic, FR-026 to FR-037, FR-109 cases 1 to 3, research R4 and S3): create refuses when a draft or profile exists (409); save requires `draft_id` and `revision` (missing draft 404, different draft 409, stale revision 409, nothing written); a stale save never creates a draft; draft-time maximums versus deferred minimums (a 1- or 51-character skill rejected in a saved draft); `advance` applies the strict rules of the current step; `resume_step` per data-model §4; attaching another user's or a non-`staged` photo → 409; successful save and discard retire other `staged` photos; discard removes the draft and discards its photo. Deps: T012, T016, T023
- [X] T027 Implement `backend/app/Coach/Actions/CreateOnboardingDraft.php`, `SaveOnboardingDraft.php` and `DiscardOnboardingDraft.php` (one transaction each; `AccountLock` first; re-check from locked rows; tokens; events none), maintaining `coach_onboarding_drafts.public_id`, `coach_onboarding_drafts.current_step`, `coach_onboarding_drafts.data`, `coach_onboarding_drafts.schema_version`, `coach_onboarding_drafts.photo_id` and `coach_onboarding_drafts.revision`, until T026 passes. Deps: T026
- [X] T028 Write `backend/tests/Unit/Coach/Actions/ActivateCoachTest.php` first (TR-004, FR-038 to FR-042, FR-109 case 5, research S1 and S2): check order (profile 409, no draft 404, stale token 409, eligibility or account status from the locked row 403, strict rules on the **saved** draft 422); atomicity on an injected failure (draft kept, nothing created); exactly one profile with `activation_basis = development`, Active, `revision = 1`, `status_revision = 1`; one `activated` event with the basis; the draft photo moves to the profile and stays `attached`; other `staged` photos discarded; draft deleted; repeat → 409; activation against discard resolves to exactly one outcome. Deps: T027
- [X] T029 Implement `backend/app/Coach/Actions/ActivateCoach.php`, writing `coach_profiles.activation_basis`, `coach_profiles.activated_at`, `coach_profiles.participation_status`, `coach_profiles.revision`, `coach_profiles.status_revision`, the attribute tables and `coach_status_events.event`, `coach_status_events.to_status`, `coach_status_events.participation_status`, `coach_status_events.actor_type`, `coach_status_events.activation_basis` in one transaction, until T028 passes. Deps: T028
- [X] T030 Write `backend/tests/Unit/Coach/Actions/UpdateCoachProfileTest.php` first (TR-007, TR-009 domain, FR-045 to FR-052, FR-060, FR-061, research S4): `revision` required (stale 409, nothing written); `EditProfile` and `ManageProfilePhoto` re-checked from the locked rows (a restriction or eligibility loss committed first → 403, saved profile unchanged); attach a `staged` photo → old photo `discarded` and purged after commit, other `staged` retired; remove (`photo_id: null`); a failed save keeps the old photo attached and the new one staged; attribute sets replaced as a whole; protected fields untouched. Deps: T029
- [X] T031 Implement `backend/app/Coach/Actions/UpdateCoachProfile.php`, maintaining `coach_profiles.revision`, `coach_profiles.photo_id`, the text columns and the attribute tables (`coach_profile_languages.position`, `coach_profile_learning_areas.position`, `coach_profile_skills.name_key`, `coach_profile_skills.position`), until T030 passes. Deps: T030
- [X] T032 Write `backend/tests/Unit/Coach/Actions/ChangeParticipationTest.php` and `backend/tests/Unit/Coach/CoachRestrictionServiceTest.php` first (TR-011, TR-012, FR-080 to FR-092, FR-102, FR-103, FR-107, research R5 and S5, S7): every permitted and non-permitted pair; `status_revision` required for Pause, Resume and Reactivate; Deactivate evaluated against the committed status (the stale Deactivate accepted as the documented residual); repeats 409; eligibility required for Resume and Reactivate; Pause and Deactivate allowed without eligibility; exactly one event per committed transition and none for rejected ones; restriction overlay preserves `participation_status`; lifting restores it, rechecks eligibility, never reactivates; restriction checked under the lock by every voluntary action. Deps: T029
- [X] T033 Implement `backend/app/Coach/Actions/ChangeParticipation.php` and `backend/app/Coach/CoachRestrictionService.php` (apply and lift under the account lock, with events; called only by tests, workers and the guarded seeder), maintaining `coach_profiles.participation_status`, `coach_profiles.restricted_at`, `coach_profiles.status_revision`, `coach_status_events.from_status` and `coach_status_events.reason_category`, until T032 passes. Deps: T032
- [X] T034 Write and pass `backend/tests/Feature/Coach/CoachInvariantTest.php` (every application-enforced invariant of data-model §9 checked after each action), `ActivationBasisTest.php` (write-once through every application path; a code scan proving no query-builder writes to Coach tables) and `CoachEligibilityChangeTest.php` at the domain level (TR-011, SC-014: flag disabled, designation removed, non-local environment; persisted status and saved information unchanged; matrix capabilities denied; restoration never resumes, reactivates or lifts). Deps: T025, T031, T033

#### 2f. Completeness and readiness

- [X] T035 [P] Write `backend/tests/Unit/Coach/CoachProfileCompletenessTest.php` and `CoachReadinessChecklistTest.php` first (TR-010, FR-064 to FR-070, research R13), then implement `backend/app/Coach/CoachProfileCompleteness.php` and `CoachReadinessChecklist.php`: integer weights summing to 100 (required items 70), each component present and absent, 70 / 73 / 100, suggestions for zero-score components, only saved data counted, checklist item 1 complete only when a profile exists, items 2 to 4 always `coming_soon`, verification always `not_verified`, no metric values. Deps: T007

#### 2g. Shared security changes and `GET /api/v1/coach` (Session A; single owner of the shared backend files)

- [X] T036 Write `backend/tests/Feature/Coach/QueryExceptionRedactionTest.php` first (TR-029, SPR-006, TD-10, M-6), then add the redacted `QueryException` report callback to `backend/bootstrap/app.php`: logs only class, SQLSTATE, driver code, connection name, operation category and application frame; never messages, SQL, bindings or traces with arguments; generic 500 body; the Feature 001 duplicate-email 422 response unchanged (owner decision, 2026-12-11; Feature 001 never mapped it to 409); non-database exceptions reported normally. Deps: T001
- [X] T037 Add the six named per-user limiters (`coach-read` 120/min, `coach-photo-read` 120/min, `coach-write` 30/min, `coach-activate` 10/min, `coach-lifecycle` 10/min, `coach-photo-upload` 10/min and 50/day; contracts §0.5, TD-6) to `backend/app/Providers/AppServiceProvider.php`. Deps: T001
- [X] T038 Write the `GET /api/v1/coach` endpoint security set first (plan "Endpoint security set"; TR-002, TR-006, TR-012 confidentiality, TR-027 state level, TR-030): `backend/tests/Feature/Coach/CoachStatusTest.php` (shape per state per contracts §1; `lifecycle_status: null` for `none` and `draft`; the Suspended allowlist with the generic explanation and no underlying status or `status_revision`), `CapabilityMatrixTest.php` (state-level capability flags for every state), `CoachOwnershipTest.php`, `CoachNoStoreTest.php`, `CoachRateLimitTest.php` (per user, across sessions), `RestrictionConfidentialityTest.php` (this route) and `LearnerCapabilityPreservationTest.php` (`/auth/me` and `/profile` per Coach state; account status wins). These classes are grown by every later endpoint task. Deps: T008, T016
- [X] T039 Implement `GET /api/v1/coach`: `backend/app/Http/Resources/Coach/CoachStatusResource.php` (explicit allowlist; Suspended variant), `backend/app/Http/Controllers/Api/V1/Coach/CoachStatusController.php` (invokable) and the Coach route group in `backend/routes/api.php` with the Feature 001 middleware chain (`auth.no-store`, `remember.current`, `auth:sanctum`, `account.active`, named throttle), until T038 passes. Deps: T037, T038
- [X] T040 Extend `backend/tests/Feature/Auth/RouteInventoryTest.php` (the Coach routes registered so far, growing to the 16 of contracts §10; a full-route-list assertion that no URI starts with `storage/`; Feature 001 assertions unchanged) and add `backend/tests/Feature/Coach/CommandInventoryTest.php` (no restriction, lift or administrative route or command; only `coach:photos:prune`) (TR-028, TD-9). Deps: T003, T025, T039

#### 2h. Isolated MySQL suite and worker harness (Session B; code only, execution needs AG-1)

- [X] T041 Create `backend/phpunit.mysql.xml` (suite `tests/MySql` only; forces `APP_ENV=testing`, `DB_URL=""`, host, port, database `brightpath_test`, username `brightpath_test`, development activation off; password only from `BRIGHTPATH_TEST_DB_PASSWORD`), `backend/tests/MySql/MySqlTestCase.php` (`createApplication()` calls the guard before any migration) and `backend/tests/MySql/MySqlIsolationGuard.php` (forced values, config not cached, live `DATABASE()` and `CURRENT_USER()`, `SHOW GRANTS` limited to `brightpath_test`; fails closed) (TR-013, M-10, research R16). Deps: T001
- [X] T042 Create the worker harness `backend/tests/MySql/Support/coach-worker.php` (independent process; not an Artisan command; runs the real domain actions) and `backend/tests/MySql/Support/WorkerHarness.php` (`proc_open` with an argument array, no shell; the forced test environment passed **explicitly** to every child so the guard also holds there; `READY`/`GO` barrier; a holder that takes the lock, signals `LOCKED` and is released only after MySQL reports the contenders waiting on it; recorded lock, release, start and finish timings; bounded timeouts; terminates only its own child processes; a capability check that marks the concurrency tests **skipped as untested**, never passed, when child processes are unavailable) (B-2). Deps: T041
- [X] T043 [P] **[AG-1]** Write, test-first against `brightpath_test`, `backend/tests/MySql/CoachMigrationTest.php` (migrations applied over fictional Feature 001 accounts, which stay unchanged; `down()` restores the exact Feature 001 schema), `CoachConstraintTest.php` (unique keys, `utf8mb4_bin` `coach_profile_skills.name_key`, strict-mode `VARCHAR` limits, JSON round-trip of `coach_onboarding_drafts.data` and `coach_profiles.portfolio_links`, `RESTRICT` on `coach_photos` references) and `LockingTest.php` (single-process supplementary lock tests for every Coach write). Deps: T005, T041
- [X] T044 **[AG-1]** Write, test-first against `brightpath_test`, the domain-level worker scenarios of quickstart §3 in `backend/tests/MySql/ActivationConcurrencyTest.php`, `StaleRequestConcurrencyTest.php`, `PhotoConcurrencyTest.php` (two attaches, finalize against a newer upload, purge against attach), `LifecycleConcurrencyTest.php` (Pause and Deactivate, two Resumes, stale Pause, stale Deactivate) and `RestrictionConcurrencyTest.php` (restriction against an edit and a Resume; `users.status` suspension against a Coach write), each asserting the committed state, the event counts and the overlap evidence. Deps: T023, T033, T042
  - T024 and T044 were re-confirmed against the corrected T023 code: the SQLite suite (T024) and the MySQL runs recorded under T045 (T044, which gained two account-first purge scenarios).

#### Increment 1 verification checkpoint (no story label)

- [X] T045 **[AG-1]** Run the complete `php vendor/bin/phpunit -c phpunit.mysql.xml` suite on `brightpath_test` per quickstart §3 (through the agent's inherited process-scoped password or by the developer, per AG-1 item 3) and record in `specs/002-coach-onboarding/verification.md`: the guard result, schema, constraint and migration results, and for each worker scenario either the overlap timings or **untested** with the reason. If child processes are blocked, stop and ask for the AG-1F decision. Deps: T043, T044
  - Recorded 2026-12-18 in verification.md: executed by Session B (the designated MySQL executor) with the process-scoped password; three consecutive complete runs of 79/79 on unchanged code, after one earlier run interrupted by machine sleep (recorded as failed). Child processes were available, so AG-1F was not needed. Overlap timings come from the evidence file of the last complete run. Not re-executed by the reviewer.
- [X] T046 Run the Increment 1 validation from `backend/` and record it: test-isolation preflight, `composer test`, `vendor/bin/pint --test`, `composer validate`, `composer audit`, `composer check-platform-reqs`; `git diff --check` plus a separate whitespace check of untracked files; the full Feature 001 suite passing with no weakened assertion (TR-022). Request developer acceptance of Increment 1 (SC-013). Deps: T034, T035, T036, T040, T045
  - **Run 2026-12-18/19 (independent closure review), awaiting the developer**: every command passed except `composer audit`, which reports advisories in the committed dependency set (`composer.lock` is unchanged from `origin/dev`; no update was made, because dependency changes need approval). `composer test` first exited 1 on two PHPUnit data-provider warnings (corrected in `CoachAccessTest` and `CapabilityMatrixTest`, signatures only, no assertion changed), then passed. After T022 closed, `composer test` passed again with exit code 0 (869 tests, 866 passed, 3 skipped, 6,159 assertions). **Implementation of Increment 1 is complete (T001 to T045)** and committed locally by the owner (`8e03b48`).
  - **2026-12-19 remediation and acceptance**: the lock-only dependency update (25 packages, no `composer.json` change, no major version) resolved all 40 advisories: `composer audit` passes; `composer validate`, `check-platform-reqs`, `composer test` (869 / 866 / 3 skipped / 6,159, exit 0), Pint and `git diff --check` pass. The owner accepted Increment 1 (SC-013). **T046 remains open for one item only**: the MySQL suite re-run on the updated dependencies (quickstart §3), which needs the process-scoped password from the owner's trusted terminal; check T046 when it passes. See verification.md.
  - **2026-12-19 closure**: the owner ran the MySQL suite on the updated dependencies from a trusted terminal (`php vendor/bin/phpunit -c phpunit.mysql.xml`; PHPUnit 12.5.45, PHP 8.3.30): `OK (79 tests, 886 assertions)`, exit code 0, 3 min 38.406 s. Output and exit code confirmed from the editor's terminal record; not re-executed by the agent. **T046 complete; Increment 1 closed, 46 of 46 tasks.**

**Checkpoint**: the foundation is ready; no user-facing behaviour exists yet. Increment 2 starts only after acceptance.

---

## Increment 2 — Functional Coach onboarding (US1, US2; US3 partial)

**Goal**: persistent drafts, draft photos, activation, backend-confirmed entry, navigation protection on every
application-controlled surface, the interim backend-confirmed Coach dashboard and status view (ui-routes §2.1), and
the browser-test environment. US3 is partial here: entry for `none` and `draft`, and the interim views for the other
states; the full workspace follows in Increments 3 and 4 (spec, "Increments").

**Exit evidence (plan, Increment 2)**: endpoint-level TR-003, TR-004, TR-006, TR-007, TR-009 (draft path), TR-027,
TR-029, TR-030 for these routes; worker scenarios re-run; browser J1, J2, J3 (Increment 2 part), J5 (onboarding), J6
(`none`, `draft`, interim status view), J8; TR-014; Feature 001 harnesses.

### Phase 3: User Story 1 — Save and resume Coach onboarding (P1) 🎯 MVP

**Independent test**: spec US1 (complete steps 1 and 2, Save and exit, resume at step 3 on a second browser, discard;
no Coach capability granted).

- [X] T047 [US1] Write the draft endpoint tests first (contracts §2; TR-003, TR-005, TR-006, TR-007, TR-027, TR-030; FR-026 to FR-037): `backend/tests/Feature/Coach/OnboardingDraftTest.php` (GET, POST, PATCH with and without `advance`, `POST /discard`, resume step, Save and exit, staged-photo retirement), `CoachFieldValidationTest.php` (draft path: every boundary, catalogs and verbatim messages over HTTP), `StaleRequestTest.php` (old tab after discard 404; replacement draft 409; save after activation 409; no partial writes), and the four draft routes added to `CoachOwnershipTest`, `CoachCsrfTest.php` (new), `CoachNoStoreTest`, `CoachRateLimitTest`, `CapabilityMatrixTest` and `CoachNotFoundBodyTest.php` (new; exact 404 bodies, no class names or IDs). Session A. Deps: T046
- [X] T048 [US1] Implement the draft endpoints: `backend/app/Http/Requests/Coach/UpdateOnboardingDraftRequest.php` and `DiscardOnboardingDraftRequest.php` (normalization, `CoachRules`, unknown-key rejection, tokens), `backend/app/Http/Resources/Coach/OnboardingDraftResource.php`, `backend/app/Http/Controllers/Api/V1/Coach/OnboardingDraftController.php` (show, store, update), `DiscardOnboardingDraftController.php`, and the routes in `backend/routes/api.php`, until T047 passes. No route-model binding. Session A. Deps: T027, T039, T047
- [X] T049 [US1] Write the photo endpoint tests first (contracts §5; TR-009 draft path, TR-029, TR-030; FR-053 to FR-063; SPR-004): `backend/tests/Feature/Coach/CoachPhotoUploadTest.php` (multipart; verbatim messages; 201 `staged`; supersession; 413; daily limit 50), `CoachPhotoResponseSecurityTest.php` (owner-only retrieval; `nosniff`, `sandbox` CSP, CORP, no-store, server-chosen `Content-Type`; no path in any response; polyglot and embedded content rejected), the exact `{"message":"Photo not found."}` cases in `CoachNotFoundBodyTest`, and the three photo routes in the endpoint security set. Session A. Deps: T048
- [X] T050 [US1] Implement `backend/app/Http/Requests/Coach/UploadCoachPhotoRequest.php`, `backend/app/Http/Controllers/Api/V1/Coach/CoachPhotoController.php` (store; show by an owner-scoped query on `coach_photos.public_id` and `coach_photos.user_id`, never `findOrFail` or model binding; streams through `CoachPhotoStore`), `DiscardCoachPhotoController.php` and their routes in `backend/routes/api.php`, until T049 passes. Session A. Deps: T023, T049

### Phase 4: User Story 2 — Activate Coach participation (P1) 🎯 MVP

**Independent test**: spec US2 (activate a designated fictional account under approved local conditions; exactly one
Active profile; draft consumed; repeat and simultaneous attempts create no duplicate; every TR-008 denial).

- [X] T051 [US2] Write the activation endpoint tests first (contracts §3; TR-004, TR-008, TR-027, TR-030, TR-031; FR-038 to FR-042, FR-013): `backend/tests/Feature/Coach/CoachActivationTest.php` (check order and bodies; atomicity on an injected failure; draft kept on failure; repeat 409; 201 with the status; eligibility or account status lost between Review and activation → 403 with the draft preserved) and `DevelopmentActivationTest.php` (every condition and each missing; environments; non-designated, unauthenticated and non-active accounts; invalid information; verification untouched), plus the activate route in the endpoint security set. Session A. Deps: T050
- [X] T052 [US2] Implement `backend/app/Http/Requests/Coach/ActivateCoachRequest.php`, `backend/app/Http/Controllers/Api/V1/Coach/ActivateCoachController.php` and its route in `backend/routes/api.php`, until T051 passes; extend `RouteInventoryTest` with the Increment 2 routes. Session A. Deps: T029, T051
  - **2026-12-20 (lead)**: T047 to T050 by the backend-developer subagent (test-first); it stopped on an API spend limit before T051. T051 and T052 completed by the lead. **Deviation**: T052's thin route, request and controller were written before T051's tests (not test-first); the tests were written immediately after and pass. The domain action they wrap (T028/T029) was test-first in Increment 1. Contract correction found while closing T049: a 413 returned `The POST data is too large.` without no-store headers; `bootstrap/app.php` now answers `{"message":"Content Too Large"}` (contracts §0.4) with `Cache-Control: no-store, private` and `Pragma: no-cache` on renderer-built API errors (contracts §0.2). See verification.md, Increment 2.
- [X] T053 [US2] Re-run the MySQL suite in `backend/` with the Increment 2 changes (**AG-1**; `phpunit.mysql.xml`) and record the activation, draft and photo worker outcomes in `specs/002-coach-onboarding/verification.md`, reporting any change from Increment 1. Session A. Deps: T052

### Phase 5: Frontend onboarding, entry and navigation protection (US1, US2, US3)

Before writing frontend code, read the relevant guides in `frontend/node_modules/next/dist/docs/` (routing and
navigation, `Link` `onNavigate`, `useRouter`, client components, `next.config`) and heed deprecation notices
(`frontend/AGENTS.md`). Frontend tasks can start against the accepted contracts as soon as Increment 1 is accepted;
integration checks wait for the matching backend task.

- [X] T054 [US1] Extend `frontend/src/lib/api.ts` with the multipart path in `send()` (`FormData`, no manual `Content-Type`, the same CSRF and credentials) and a typed `coachApi` module with the contracts' shapes and error bodies (contracts §0 to §7); no new HTTP method. Single owner. Session B. Deps: T046
- [X] T055 [P] [US1] Create `frontend/src/lib/coach/catalog.ts` (16 languages, 6 learning areas, suggested skills; feedback only) and `frontend/src/lib/coach/text.ts` (NFC, trim, code-point counting), and update `frontend/src/components/coach/data.ts` and `fields.tsx` to the spec limits, removing the prototype's equal-weight completeness and limits (FR-100, research R11). Session B. Deps: T046
- [X] T056 [US1] Create `frontend/src/components/navigation/NavigationBlocker.tsx` (dirty state and pending destination; `GuardedLink` using `onNavigate`; `guardedNavigate(action)`; `forceNavigate(href)` that clears the dirty state, discards unsaved input and is never blocked or delayed; `beforeunload` registered only while dirty; no history manipulation) and `frontend/src/components/ui/Dialog.tsx` (native `<dialog>` family `Dialog`, `ConfirmDialog`, `UnsavedChangesDialog` with Stay, Leave without saving, Save and exit, and the M-9 safeguards of ui-routes §6.1), per ui-routes §3.1 and §3.2 and FR-108 as clarified by D-TECH.11. No Web Storage. Session B. Deps: T046
- [X] T057 [US3] Create `frontend/src/components/coach/CoachStatusProvider.tsx` (loads `GET /coach`, keyed by account ID, refreshes after every Coach mutation and on 403 or 409, stale-response guard) and `CoachGate.tsx` (allowed page per state, ui-routes §2; redirects with `forceNavigate()`; renders nothing private meanwhile; skeleton and error card with retry), and mount the provider for the `(dashboard)` Coach pages. **Interim rule (Increments 2 and 3, ui-routes §2.1)**: the gate never redirects to a route that does not exist yet; until `/coach/profile` exists (T070), the `deactivated`, `suspended` and `ineligible` states render the interim status view of T058 in place, with no Coach action. `CoachWorkspace.tsx` stays until T064 (FR-073, FR-074, FR-076). Session B. Deps: T054, T056
- [X] T058 [US3] Create the interim backend-confirmed Coach views (ui-routes §2.1): (1) rewrite `frontend/src/components/coach/CoachDashboard.tsx` to read only `CoachStatusProvider` (no `useCoachWorkspace`, no `profileProgress`, no in-memory data): the read-only account name, the backend-confirmed Active or Paused status, and the completeness, readiness checklist, verification panel and the four metrics shown as **Coming soon** with no number, `0`, `₱0.00`, percentage or completed milestone, and no `GET /dashboard` call (FR-077, OD-4c, SC-006); (2) create an interim `frontend/src/components/coach/StatusPanel.tsx` that `CoachGate` renders in place for `deactivated`, `suspended` and `ineligible`: only the lifecycle status and the generic explanation from `GET /coach` (Suspended: the CR-1 allowlist only, FR-090), a `GuardedLink` to `/home`, and **no** edit, photo, lifecycle, Dashboard or onboarding action, so no capability beyond the backend's is ever offered (FR-075, FR-087). Both are replaced or completed in Increment 3 (T077) and Increment 4 (T085, T087). Session B. Deps: T057
- [X] T059 [US1] Apply navigation protection and status-driven navigation as one change to the shared shell files: `frontend/src/components/auth/guards.tsx` (`RequireAuth` uses `forceNavigate()`), `frontend/src/components/dashboard/DashboardShell.tsx` (logo and sidebar `GuardedLink`; workspace switcher and Learner sidebar "Become a Coach" for `none` and `draft` from `CoachStatusProvider`; `aria-current`), `AccountMenu.tsx` (`GuardedLink`), `SignOutButton.tsx` (`guardedNavigate()` around the whole sign-out; Save and exit signs out only after a confirmed save) and `HomeView.tsx` (Become a Coach card per state; `GuardedLink`). Without unsaved changes, Sign Out and account-menu behaviour are exactly Feature 001's (FR-071 to FR-075, FR-108, supersession rows 1 to 3). Session B. Deps: T057
- [X] T060 [P] [US3] Update `frontend/src/components/coach/BecomeCoachActions.tsx` so `/become-a-coach` shows guests Sign In and Sign Up and signed-in users one action leading to their backend-confirmed Coach entry, with no Coach, draft or account data on the public page (FR-071, FR-073). Session B. Deps: T057
- [X] T061 [US1] Create `frontend/src/components/coach/PhotoField.tsx` (immediate client type and size checks; object-URL preview; upload to staging on selection; one staged photo; 409 superseded clears the selection; discard on cancel with 404 and 409 ignored; object URLs revoked on replacement, cancel, unmount and account change; initials fallback) per ui-routes §6.2 (FR-053 to FR-063). Session B. Deps: T054
- [X] T062 [US1] Integrate `frontend/src/components/coach/CoachOnboarding.tsx` with the server draft (ui-routes §4): introduction "Get started"; Continue sends `advance: true` and advances only after a 200; the in-wizard Back keeps input without a request; Save and exit shows "Saved" only after a 200; discard with confirmation; 409 keeps input and offers Load latest version; 404 refreshes `GET /coach` and follows the gate; counters in code points; Review with Edit links and self-reported labels; Draft progress label; dirty registration with `NavigationBlocker`; `PhotoField` in step 1; account name read-only with a `GuardedLink` to My Profile; the fake completion, `completed` flag and unsaved welcome message removed (FR-026 to FR-037, FR-100, FR-108). Session B. Deps: T055, T059, T061
- [X] T063 [US2] Add activation to the Review step of `frontend/src/components/coach/CoachOnboarding.tsx`: Activate enabled only when `activation.available` is true; otherwise not rendered as enabled, with the honest explanation and draft functions still available (FR-013); on 201 refresh the status and go to `/coach/dashboard`; 403, 404, 409 and 422 handled per contracts §3 (FR-038 to FR-042). Session B. Deps: T062
- [X] T064 [US3] Remove `frontend/src/components/coach/CoachWorkspace.tsx` and its in-memory state only after every consumer is migrated (`CoachDashboard.tsx` in T058, `DashboardShell.tsx` and `HomeView.tsx` in T059, `CoachOnboarding.tsx` in T062): first confirm that no file under `frontend/src` imports `CoachWorkspace`, `useCoachWorkspace`, `CoachWorkspaceProvider` or `profileProgress`, then delete the file and pass `npm run lint` and `npx tsc --noEmit` (FR-100). Session B. Deps: T058, T059, T062, T063

### Increment 2 verification checkpoint (no story label)

- [X] T065 **[AG-2]** Create `backend/scripts/browser-test-backend.ps1` (`-Reset`, `-Build`, `-Start`, `-Stop`; process-only variables incl. `APP_ENV=local`, `BRIGHTPATH_BROWSER_TEST=true`, the `APP_KEY` from the git-ignored file, database `brightpath_browser_test`, development flag and fixture allowlist, `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` for `127.0.0.1:3001`, host-only cookies and a distinct session cookie; port checks for 8001 and 3001; recorded process IDs; stops only its own processes after re-verifying ID and command line; refuses the development database or photo root) and `backend/database/seeders/BrowserTest/CoachStateFixtureSeeder.php` (guarded; fixed accounts on `@browser-test.example` for `none`, `draft` and one activation-ready draft, plus one Deactivated or eligibility-lost account for the interim status view; extended in T079 and T088), plus option (c) in `frontend/next.config.ts` and `frontend/.gitignore` only if that option is approved (otherwise document fallback (a)) (TD-16, M-11, research R17). Session B. Deps: T052
  - **2026-12-20 (lead)**: AG-2 granted by the owner (items 1 to 5; item 6, migrations on `brightpath_dev`, deferred). Option (c) applied (`next.config.ts` accepts only `.next` or `.next-browser-test`; `.gitignore`; consequential: `eslint.config.mjs` ignore and two `tsconfig.json` include entries that `next build` adds for the new `distDir`). Guards in `Database\Seeders\BrowserTest\BrowserTestEnvironment` (exact `local`, flag, config not cached, MySQL, live `DATABASE()` and `CURRENT_USER()`, `SHOW GRANTS` limited to the escaped `brightpath\_browser\_test` with `partial_revokes` OFF, browser-test photo root) run in a read-only preflight seeder before `migrate:fresh`; `BrowserTestFixtureGuardTest` (7 tests). Fixture accounts: none, none2, draft, ready, photo, notlisted, deactivated, ineligible. The launcher also sets `BRIGHTPATH_DEV_REGISTRATION=true` (process-only) so the Feature 001 harnesses can register accounts on the same instances.
- [X] T066 Create `frontend/scripts/verify-coach.mjs` (CDP harness in the style of `verify-auth.mjs`; fresh temporary browser profile; `--browser`, `--base`, `--api`) with journeys J1, J2 (all four categories: (a) application-controlled navigation asserted, (b) browser-controlled navigation recorded per browser, (c) saved draft intact asserted, (d) security-driven redirects without dialog or delay and no unsaved input shown after signing in again), J3 **Increment 2 part** (activation reaches `/coach/dashboard` with the backend-confirmed Active status on the interim dashboard, which shows no figure; the non-allowlisted denial; quickstart J3), J5 (onboarding path), J6 (`none`, `draft`, and the interim status view for one Deactivated or eligibility-lost fixture: no Coach action offered, no redirect to a missing route) and J8 (guest redirects, `/become-a-coach` public, session expiry, KI-1 repeats on Coach routes) per quickstart §5 (TR-015, TR-017 to TR-019, TR-023). Session B. Deps: T063, T065
- [X] T067 **[AG-2]** Run and record the Increment 2 evidence in `specs/002-coach-onboarding/verification.md`: backend suite and Pint (T046 commands); `npm run lint`, `npx tsc --noEmit`, `npm run build` (TR-014); the browser-test reset, build and start; `verify-coach.mjs` J1, J2, J3 (Increment 2 part), J5, J6, J8; the Feature 001 harnesses `verify-auth.mjs` and `verify-profile.mjs` against the same instances (TR-022), with assertions changed only for superseded entries; stop the recorded processes. Request developer acceptance of Increment 2 (SC-013). Deps: T053, T066
  - **2026-12-20 (lead)**: every T067 check that needs no AG-1 password was run and recorded in `verification.md`, all passed (see "Increment 2"). Closed after T053 passed: the owner-run MySQL suite gave `OK (79 tests, 887 assertions)`. The owner accepted Increment 2 on 2026-12-20 (SC-013), including its documented limitations and deviations. Increment 2: 21/21 tasks.

**Checkpoint**: US1 and US2 work end to end; entry for `none` and `draft` is backend-confirmed; Active, Paused and
the other Coach states see honest interim views with no fabricated data and no unauthorized action.

---

## Increment 3 — Coach workspace, professional profile and photo management (US3, US4, US5, US6)

**Goal**: profile view and modal editing, the profile photo path, the Coach Dashboard with completeness, checklist and
verification panel, and entry and navigation for Active and Paused Coaches.

**Exit evidence (plan, Increment 3)**: endpoint-level TR-006, TR-007, TR-009 (profile path), TR-010, TR-027, TR-029,
TR-030 for these routes; profile worker scenarios re-run; browser J4, J5, J6 (`active`, `paused`), J9, J10 for these
pages; TR-014; Feature 001 harnesses.

### Phase 6: User Story 4 — View and edit my professional profile (P2)

**Independent test**: spec US4 (open the editor, cancel without change, save a headline change and see it after a
reload in the view, Dashboard and completeness; failed, conflicting and invalid saves).

- [X] T068 [US4] Write the profile endpoint tests first (contracts §4; TR-005 profile path, TR-006, TR-007, TR-027, TR-030; FR-043 to FR-052): `backend/tests/Feature/Coach/CoachProfileTest.php` (GET per state including read-only modes; PATCH with `revision`; 422 keeps the saved profile; unknown and protected keys rejected; a restriction or eligibility loss committed first → 403 with the profile unchanged), profile cases in `CoachFieldValidationTest` and `StaleRequestTest`, and the two routes in the endpoint security set and `CoachNotFoundBodyTest` ("No Coach profile found."). Session A. Deps: T067
- [X] T069 [US4] Implement `backend/app/Http/Requests/Coach/UpdateCoachProfileRequest.php`, `backend/app/Http/Resources/Coach/CoachProfileResource.php` (explicit allowlist; Suspended read-only variant; account name from first and last name, TD-13) and `backend/app/Http/Controllers/Api/V1/Coach/CoachProfileController.php` (show, update) with their routes in `backend/routes/api.php`, until T068 passes. Session A. Deps: T031, T068
- [X] T070 [US4] Create `frontend/src/app/(dashboard)/coach/profile/page.tsx` (TD-19) and `frontend/src/components/coach/CoachProfilePage.tsx` (all saved fields, photo or initials, the status panel from T058 until T085 and T087 complete it, a slot for the lifecycle panel of T083, read-only modes without an Edit button; loading, error and empty states) per ui-routes §6. Now that the route exists, switch `CoachGate.tsx` from the interim in-place view to the ui-routes §2 redirect of `deactivated`, `suspended` and `ineligible` to `/coach/profile` (ui-routes §2.1), still offering no action beyond the backend's capabilities. Session B. Deps: T058, T067
- [X] T071 [US4] Create `frontend/src/components/coach/CoachProfileEditor.tsx` (native modal via `Dialog.tsx`; explicit Save and Cancel; single submit; success closes, announces "Profile saved." and refreshes view and completeness; 422 keeps input with field errors; 409 stale offers Load latest version; 409 photo clears the selection; every ui-routes §6.1 row, including re-open on unexpected close, backdrop handling, stacked confirmation and focus return; dirty registration with `NavigationBlocker`) and the developer-approved **edit-permission revocation** row: only on a 403 on Save or a refreshed `GET /coach` with `capabilities.edit_profile` false, the editor and any confirmation close without the unsaved-changes confirmation, the input is discarded and not shown again, the dirty registration is cleared, and the read-only mode appears with no restriction details (FR-044 to FR-052, FR-079, FR-108). Session B. Deps: T056, T069, T070

### Phase 7: User Story 5 — Manage my professional photo (P2)

**Independent test**: spec US5 (GPS JPEG stored without location and owner-only; every rejected input; replace, remove
and failed replacement with no orphans and the previous photo kept).

- [X] T072 [US5] Write `backend/tests/Feature/Coach/CoachPhotoLifecycleTest.php` first (TR-009 profile path, SC-008; FR-053 to FR-063, FR-109 case 7; quickstart §4 lifecycle table): upload under `ManageProfilePhoto`; attach on profile save; replace (old photo `discarded` and purged after commit); remove; failed replacement keeps the old photo attached; superseded or retired `photo_id` → 409 with nothing saved; capability lost before finalize → 403 with previous photos unchanged; GPS removed; no orphan file after replace, remove, discard, failed-save and failed-storage cases; no referenced file ever deleted. Session A. Deps: T069
- [X] T073 [US5] Complete the profile photo path in `backend/app/Http/Controllers/Api/V1/Coach/CoachPhotoController.php` and `DiscardCoachPhotoController.php` (capability selection: `ManageDraftPhoto` for a draft, `ManageProfilePhoto` for a profile, from the locked rows) until T072 passes, then re-run the photo worker scenarios (**AG-1**) and record them. Session A. Deps: T050, T072
- [X] T074 [US5] Use `PhotoField` in `frontend/src/components/coach/CoachProfileEditor.tsx`: Save sends the staged `photo_id`; Cancel and discarding changes call `POST /photos/{id}/discard` ignoring 404 and 409; Remove sends `photo_id: null`; initials fallback; the saved photo unchanged until a confirmed save (ui-routes §6.2). Session B. Deps: T061, T071

### Phase 8: User Story 6 — See my profile completeness and readiness (P2)

**Independent test**: spec US6 (completeness equals the weight sum after reload and after removals; checklist item 1
complete only after activation; items 2 to 4 Coming soon).

- [X] T075 [US6] Write `backend/tests/Feature/Coach/CoachDashboardTest.php` first (contracts §6; TR-010, TR-021 backend part, TR-027; FR-064 to FR-070, FR-077, FR-095, FR-096): `ViewDashboard` cells per state; completeness and suggestions from saved data; checklist; verification rows `not_verified`; no metric values; Paused; plus the route in the endpoint security set. Session A. Deps: T069
- [X] T076 [US6] Implement `backend/app/Http/Resources/Coach/CoachDashboardResource.php`, `backend/app/Http/Controllers/Api/V1/Coach/CoachDashboardController.php` and its route in `backend/routes/api.php` until T075 passes; extend `RouteInventoryTest` with the Increment 3 routes. Session A. Deps: T035, T075
- [X] T077 [US6] Replace the interim dashboard of T058 by integrating `frontend/src/components/coach/CoachDashboard.tsx` with `GET /dashboard`: profile summary card (name, headline, up to 5 skills, photo or initials, completeness as text and progressbar, next suggestion), readiness checklist, private verification panel with no badge, Active Services, Upcoming Sessions, Booking Requests and Total Earnings as **Coming soon** (the `0` and `₱0.00` removed), and the Paused banner with a `GuardedLink` to the lifecycle section (ui-routes §5; FR-064 to FR-070, FR-077, OD-4c). Session B. Deps: T058, T067

### Phase 9: User Story 3 — Enter the right workspace (P1; Active and Paused entry)

**Independent test**: spec US3 for the `active` and `paused` rows. The `none` and `draft` rows are delivered in T057
to T060, with the interim views of T058; the `deactivated`, `suspended` and `ineligible` rows route to `/coach/profile`
from T070, are completed in T085 and T087, and are verified with the account-not-active row in T088.

- [X] T078 [US3] Complete status-driven navigation for Coaches in `frontend/src/components/dashboard/DashboardShell.tsx` and `HomeView.tsx`: Coach sidebar Overview → `/coach/dashboard` and My Coach Profile → `/coach/profile`; Services, Bookings, Availability, Messages and Earnings stay Coming soon placeholders; items shown from `capabilities` and never offered as working links when unavailable; workspace switcher "Coach" → `/coach/dashboard` then the gate; home card "Go to Coach workspace" (ui-routes §3; FR-071 to FR-077). Session B. Deps: T059, T070

### Increment 3 verification checkpoint (no story label)

- [X] T079 Extend `backend/database/seeders/BrowserTest/CoachStateFixtureSeeder.php` with Active and Paused fixtures (and generated photos) and `frontend/scripts/verify-coach.mjs` with the J3 **Increment 3 part** (the activated fixture's Dashboard shows 70% completeness, and 100% of saved profile values match on the Dashboard and `/coach/profile` after a reload and on a second browser profile: SC-001), J4 (including the four FR-108 categories and edit-permission revocation), J5 (profile path), J6 (`active`, `paused`; `deactivated` now routed to `/coach/profile`), J9 (no `0`, `₱0.00`, rating, badge or completed future milestone; and, on every Coach page and form, no date-of-birth, age, identity-document or qualification-evidence field or upload (FR-012), and no Terms, Coach-agreement, consent or legal-policy control or wording (FR-099)) and J10 (320, 375, 768, 1024, 1440 px; keyboard-only for the pages delivered so far) (TR-016, TR-017, TR-020, TR-021). Session B. Deps: T071, T074, T077, T078
- [X] T080 **[AG-1, AG-2]** Run and record the Increment 3 evidence in `specs/002-coach-onboarding/verification.md`: backend suite and Pint; MySQL suite re-run; `npm run lint`, `npx tsc --noEmit`, `npm run build`; harness J1, J2, J3 (both parts), J4 to J6, J8, J9, J10 on the isolated instances; Feature 001 harnesses; stop the recorded processes. Request developer acceptance of Increment 3 (SC-013). Deps: T073, T076, T079

  - **2026-12-21 (lead)**: T068 to T072 and T074 to T079 complete. T073 is code-complete (no photo controller change was needed: `requirePhotoCapability` already selects the capability from the locked rows; `CoachPhotoLifecycleTest` passes); its AG-1 worker re-run is pending with the owner. Every T080 check that needs no AG-1 password was run and recorded in `verification.md` ("Increment 3"), all passed; the MySQL suite (AG-1) and developer acceptance (SC-013) remain.
  - **2026-12-21 (lead)**: closed. The owner-run MySQL suite (AG-1, including the photo worker scenarios for T073) passed: PHPUnit 12.5.45, PHP 8.3.30, 79/79 tests, 03:27.582, 62 MB. The owner accepted Increment 3 on 2026-12-21, including its documented limitations and deviations (SC-013). Increment 3: 13/13 tasks.

**Checkpoint**: Active and Paused Coaches can view, edit and photograph their profile and see an honest Dashboard.

---

## Increment 4 — Coach lifecycle and restrictions (US7, US8, US9)

**Goal**: voluntary lifecycle actions, restriction and eligibility-loss enforcement at the HTTP level, and the
restricted, limited and eligibility-lost interfaces.

**Exit evidence (plan, Increment 4)**: endpoint-level TR-011, TR-012, TR-027 complete, TR-029, TR-030; lifecycle and
restriction worker scenarios re-run; browser J6 (all states) and J7; TR-014; Feature 001 harnesses.

### Phase 10: User Story 7 — Pause, resume, deactivate and reactivate (P3)

**Independent test**: spec US7 (each permitted transition with confirmation; status, matrix and audit record after
each; every non-permitted transition denied).

- [X] T081 [US7] Write `backend/tests/Feature/Coach/CoachLifecycleTest.php` first (contracts §7; TR-011, TR-027, TR-030; FR-080 to FR-086): every pair over HTTP; `status_revision` required for Pause, Resume and Reactivate (missing or malformed 422, stale 409); Deactivate with `{}` against the committed status; repeats 409 "This change can't be made from your current status."; eligibility for Resume and Reactivate; reducing actions without eligibility; one event per committed transition; reactivation reuses the same profile; plus the four routes in the endpoint security set and the stale Pause in `StaleRequestTest`. Session A. Deps: T080
- [X] T082 [US7] Implement the lifecycle request validation in `backend/app/Http/Requests/Coach/ChangeParticipationRequest.php`, `backend/app/Http/Controllers/Api/V1/Coach/ParticipationController.php` (pause, resume, deactivate, reactivate) and the routes in `backend/routes/api.php` until T081 passes; `RouteInventoryTest` now asserts exactly the 16 Coach routes. Session A. Deps: T033, T081
- [X] T083 [US7] Create `frontend/src/components/coach/LifecyclePanel.tsx` and add it to `CoachProfilePage.tsx`: buttons per `capabilities`; a confirmation dialog stating the consequences for each (FR-080); Pause, Resume and Reactivate send the `status_revision` from the latest `GET /coach`; Deactivate sends `{}`; success refreshes the status; 409 or 403 refreshes and shows "Your Coach status changed. Review it and try again." (ui-routes §6.3). Session B. Deps: T080

### Phase 11: User Story 8 — Administrative restriction takes precedence (P3)

**Independent test**: spec US8 (fixture-suspended Coaches see the restricted read-only interface; every voluntary
transition, edit, photo write, Dashboard and onboarding request is denied, including direct requests; nothing
confidential is shown).

- [X] T084 [US8] Write and pass `backend/tests/Feature/Coach/CoachRestrictionTest.php` (TR-012, FR-079, FR-085 to FR-092, FR-106, FR-107; restriction applied through `CoachRestrictionService` only: the OD-1 Suspended matrix by direct request on all 16 routes, precedence over every voluntary action and eligibility, voluntary actions never change a Suspended Coach's status, lifting rules, records) and complete `RestrictionConfidentialityTest.php` across all 16 routes, including errors and denials (CR-1, SC-016). Correct the resources or controllers from T039, T048, T050, T069 and T076 only where a test exposes a gap. Session A. Deps: T082
- [X] T085 [US8] Complete the interim `frontend/src/components/coach/StatusPanel.tsx` (T058) and use it in `CoachProfilePage.tsx` and `CoachGate.tsx`: Suspended shows only the CR-1 allowlist ("Suspended", the generic `status_explanation`, the list of unavailable capabilities, the read-only profile and photo) and nothing else (FR-090); Deactivated shows Reactivate only when `capabilities.reactivate`; plain-language explanations per FR-087; entry for `deactivated` and `suspended` routed to `/coach/profile` since T070 (ui-routes §2). Session B. Deps: T070, T083

### Phase 12: User Story 9 — Coach capabilities follow current eligibility (P2)

**Independent test**: spec US9 (for Active, Paused and Deactivated Coaches, each eligibility-loss cause leaves the
persisted status unchanged, denies the dependent capabilities by direct request, and keeps the read-only view and
Learner capabilities; restoration changes nothing automatically).

- [X] T086 [US9] Extend `backend/tests/Feature/Coach/CoachEligibilityChangeTest.php` to the HTTP level for every cause (flag disabled, designation removed, non-local environment) × Active, Paused and Deactivated, and complete `CapabilityMatrixTest.php` for every combination of TR-027 (non-Coach states with and without eligibility; participation status; restriction; eligibility; account status) on every route (FR-079, FR-102, FR-103, FR-105, SC-010, SC-014). Session A. Deps: T084
- [X] T087 [US9] Complete the `ineligible` experience: the `StatusPanel` text "Coach features are currently unavailable" with no claim of pause, deactivation or suspension (FR-087); `CoachGate` entry to `/coach/profile`; Pause (Active only) and Deactivate offered; eligibility-dependent actions never rendered as enabled; Learner workspace unaffected (ui-routes §2) in `frontend/src/components/coach/StatusPanel.tsx`, `CoachGate.tsx` and `LifecyclePanel.tsx`. Session B. Deps: T085

### Increment 4 verification checkpoint (no story label)

- [X] T088 Extend `backend/database/seeders/BrowserTest/CoachStateFixtureSeeder.php` with every remaining FR-073 state (Deactivated; Suspended over each underlying status, through `CoachRestrictionService`; eligibility lost after activation; account not active) and `frontend/scripts/verify-coach.mjs` with J6 for all states (no lifecycle status for `none` and `draft`; no confidential text in the Suspended interface), J7 (confirm and cancel for every permitted transition; denied transitions not offered; stale Pause from a second tab), and J2(d) and J4(d) for a Coach-state change and loss of edit permission (TR-018, SC-010, SC-016). Session B. Deps: T086, T087
- [X] T089 **[AG-1, AG-2]** Run and record the Increment 4 evidence in `specs/002-coach-onboarding/verification.md`: backend suite and Pint; MySQL suite including the lifecycle and restriction worker scenarios; `npm run lint`, `npx tsc --noEmit`, `npm run build`; harness J1 to J10; Feature 001 harnesses; stop the recorded processes. Request developer acceptance of Increment 4 (SC-013). Deps: T088

  - **2026-12-21 (lead)**: T081 to T088 complete. Every T089 check that needs no AG-1 password was run and recorded in `verification.md` ("Increment 4"), all passed after one test-definition correction and one harness timing correction. The MySQL suite with the lifecycle and restriction worker scenarios (AG-1, owner-run) and developer acceptance (SC-013) remain.
  - **2026-12-21 (lead)**: closed. The owner-run MySQL suite (AG-1, including the lifecycle and restriction worker scenarios) passed: PHPUnit 12.5.45, PHP 8.3.30, 79/79 tests, 887 assertions, 03:27.622, 62 MB, exit 0. The owner accepted Increment 4 on 2026-12-21, including its documented limitations and deviations (SC-013). Increment 4: 9/9 tasks.

**Checkpoint**: all nine user stories are functional and independently verified.

---

## Increment 5 — Verification, acceptance and closure (cross-cutting; no story label)

**Goal**: consolidated evidence for every requirement, Feature 001 regression, manual accessibility checks, the
specification reconciliation and the closure report. No new behaviour.

- [X] T090 **[AG-1]** Run the full MySQL suite (`backend/phpunit.mysql.xml`) with every worker scenario of quickstart §3 and record in `specs/002-coach-onboarding/verification.md` the overlap evidence for SC-003 (production-equivalent part) and SC-015, or **untested** with the reason. Deps: T089
- [X] T091 [P] Run the full backend validation (isolation preflight, `composer test`, `vendor/bin/pint --test`, `composer validate`, `composer audit`, `composer check-platform-reqs`) and the frontend checks (`npm run lint`, `npx tsc --noEmit`, `npm run build`) and record them in `specs/002-coach-onboarding/verification.md` (TR-014, TR-022). Deps: T089
- [X] T092 **[AG-2]** Run the full `frontend/scripts/verify-coach.mjs` J1 to J10 and the Feature 001 harnesses on the isolated instances; report every KI-1 recurrence on Coach routes without assuming its cause (TR-015 to TR-023, SC-011). Deps: T091
- [X] T093 Perform the manual checks of quickstart §7 and record them in `specs/002-coach-onboarding/verification.md`: NVDA or Narrator on onboarding, the modal, the lifecycle confirmations and the Suspended interface; forced colours; WCAG 2.2 AA is reported as targeted, never claimed (TR-024, PR2-8, SC-009). Deps: T092
- [X] T094 [P] Run the closing security review over the Feature 002 diff (`backend/`, `frontend/`) and record the result in `specs/002-coach-onboarding/verification.md`: no route-model binding, `findOrFail` or `firstOrFail` on Coach routes; no query-builder writes to Coach tables; no Web Storage of Coach data; no `dangerouslySetInnerHTML` or interpreted user text; no private data in server-rendered HTML; committed configuration with activation off, no secrets and no real accounts; no new dependency; no CORS or CSRF change; every Coach response no-store (SPR-001 to SPR-012); **no prohibited collection or wording**: no migration column, model attribute, request rule, resource field, form field, upload or label for a date of birth, age, identity document or qualification-evidence file (FR-012), and no Terms, Coach-agreement, consent or legal-policy control, checkbox or wording in onboarding or profile management (FR-099), checked by a search of the Feature 002 diff and recorded with the J9 result. Deps: T089
- [X] T095 Reconcile the exploratory UI and the Feature 001 supersession (FR-100, FR-101): every behaviour of `ff079d7` either matches the spec or was replaced as recorded; prototype content is not presented as real data; no prototype field, copy or control collects a date of birth, age or identity document or implies acceptance of Terms, agreements or consent (FR-012, FR-099); supersession entries 1 to 3 and the Sign Out note verified. Record the result in `specs/002-coach-onboarding/closure.md`. Deps: T092
- [X] T096 Complete `specs/002-coach-onboarding/closure.md`: every FR, SPR, TR and SC reported as passed, failed, deferred or untested with its evidence per quickstart §8 and §8.1 (SC-012, TR-025); the pre-release checklist PR2-1 to PR2-10 kept current and the Feature 001 PR-1 to PR-12 unchanged (TR-026); the production PHP requirements of TD-23; the unresolved UD-1 to UD-9 items and public-release blockers carried forward unchanged; development activation recorded as development-only (FR-104). Deps: T090, T091, T092, T093, T094, T095
- [X] T097 Final review, recorded in `specs/002-coach-onboarding/closure.md`: `git diff --check` and an untracked-file whitespace check; review the complete diff against the approved scope; **AG-5** cleanup only as the developer directs (stop recorded processes after re-verification; the developer drops the test databases and accounts); request developer acceptance of Increment 5 and of the feature (SC-013). A `CLAUDE.md` update (for example its outdated backend description) is proposed to the developer, never applied without approval. Deps: T096

  - **2026-12-21 (lead)**: T091, T092, T094 and T095 complete (verification.md "Increment 5"). T095 found one unrecorded deviation (D1: switcher marked Learner as current during Coach onboarding, FR-075, US3 scenario 8), corrected in `DashboardShell.tsx` and asserted by harness J1a2; full harness re-run 150/150. T096: `closure.md` written; it stays open until the T090 and T093 results are recorded. T090 awaits the owner-run MySQL suite (AG-1 password not in the agent's shells). T093 awaits the owner's manual screen-reader and forced-colours checks (Playwright MCP's Chromium is blocked by Windows Application Control). T097: checks recorded in `closure.md`; AG-5 cleanup and SC-013 acceptance pending with the owner. Increment 5: 4/8 tasks.
  - **2026-12-21 (lead)**: closed. T090: owner-run MySQL suite passed (PHPUnit 12.5.45, PHP 8.3.30, 79/79 tests, 887 assertions, 03:39.036, 62 MB, exit 0); the evidence file was inspected read-only and covers all 14 quickstart §3 scenarios with server-confirmed waits and positive overlap margins (SC-003 MySQL part, SC-015). T093: the owner performed the screen-reader and forced-colours checks and reported both passed with no issues; WCAG 2.2 AA is targeted, not claimed. T096: `closure.md` complete. T097: `git diff --check` passed; AG-5 cleanup not performed by owner decision (`brightpath_test` and `brightpath_browser_test` retained); `CLAUDE.md` updated with the owner's approval. The owner accepted Increment 5 and Feature 002 on 2026-12-21, including the documented limitations and deviations (SC-013). Increment 5: 8/8 tasks; Feature 002: 97/97.

---

## Dependencies and execution order

### Increment and phase dependencies

- **Increment 1** (T001 to T046) blocks everything. AG-1 is needed from its start (T001 readiness; T043 to T045). Increment 1 acceptance (T046) gates Increment 2.
- **Increment 2** (T047 to T067): backend T047 → T048 → T049 → T050 → T051 → T052 → T053 (one owner of
  `routes/api.php`); frontend T054 to T064 (T064 last, after every `CoachWorkspace` consumer is migrated);
  infrastructure T065 to T067 need AG-2.
- **Increment 3** (T068 to T080) starts after T067 acceptance.
- **Increment 4** (T081 to T089) starts after T080 acceptance.
- **Increment 5** (T090 to T097) starts after T089 acceptance.

### User story dependencies

| Story | Depends on | Notes |
|---|---|---|
| US1 (P1) | Increment 1 | MVP part 1 |
| US2 (P1) | US1 backend (draft) | MVP part 2; activation consumes the draft |
| US3 (P1) | Increment 1 (`GET /coach`) | Partial in Increment 2: entry for `none`/`draft` and the interim views (T057 to T060, T064); Active and Paused, and routing to `/coach/profile`, in Increment 3 (T070, T078); remaining states completed in Increment 4 (T085, T087) |
| US4 (P2) | US2 (a profile must exist) | |
| US5 (P2) | US1 photo endpoints (T050), US4 | Profile photo path |
| US6 (P2) | US2 | Dashboard needs an Active or Paused profile |
| US7 (P3) | US4 (profile page) | |
| US8 (P3) | US7 | Restriction precedence over every voluntary action |
| US9 (P2) | US7, US8 | Listed after US8 because its HTTP and UI work completes the matrix; its domain tests are in T034 |

### Critical path

T001 → T004 → T005 → T007 → T008 → (T016, T023) → T026 → T027 → T029 → T031 → T033 → T034 → T046 → T047 → T048 → T049
→ T050 → T051 → T052 → T065 → T066 → T067 → T068 → T069 → T071 → T079 → T080 → T081 → T082 → T084 → T086 → T088 →
T089 → T090 → T096 → T097.

---

## Two-session execution

Two Claude sessions may work concurrently **only once the developer authorizes it** at implementation time. Both
sessions use the same branch and working tree (no new branch or worktree). Neither session stages, commits, stashes,
switches branches or runs any other state-changing Git command.

### Streams

| Increment | Session A (backend domain and endpoints) | Session B (photo pipeline, test infrastructure, frontend) |
|---|---|---|
| 1 | See "Increment 1 batch schedule" below | See "Increment 1 batch schedule" below |
| 2 | T047 to T053 | T054 to T064 against the accepted contracts → T065, T066 (after T052) → T067 |
| 3 | T068, T069, T072, T073, T075, T076 | T070, T071 (after T069), T074, T077, T078 → T079 → T080 |
| 4 | T081, T082, T084, T086 | T083, T085, T087 → T088 → T089 |
| 5 | T090, T094 | T091, T092, T093; then one session (A) does T095 to T097 |

**Cross-session hand-offs (every one is also a task dependency)**:

| Increment | Producer (session) | Consumer (session) |
|---|---|---|
| 1 | T003 (A) | T020 (B) |
| 1 | T005 (A) | T043 (B) |
| 1 | T007 (A) | T035 (B) |
| 1 | T008, T016 (A) | T022 (B) |
| 1 | T023, T024, T025 (B) | T026 (A): Session A starts the domain actions only after the photo store and prune are complete, which also hands over the photo-disk test runs (below) |
| 1 | T025 (B) | T034, T040 (A) |
| 1 | T029, T033 (A) | T044 (B): activation and draft scenarios after T029; lifecycle and restriction scenarios after T033 |
| 1 | T034, T035, T036, T040 (A); T045 (B) | T046 (A) |
| 2 | T052 (A) | T065 (B) |
| 3 | T069 (A) | T071 (B) |
| 3 | T073, T076 (A) | T080 (verification run) |
| 4 | T086 (A) | T088 (B) |

Each increment's verification task (T046, T067, T080, T089) is run by one session after both streams finish.

### Increment 1 batch schedule

AG-1 is granted and `brightpath_test` is ready before Batch 0 ends (T001).

| Batch | Session A | Session B | Hand-offs out of the batch |
|---|---|---|---|
| 0 | T001 | — | Both sessions may start |
| 1 | T002, T003 (shared configuration), T004 → T005, T006 | T017 → T018 → T019 (pure image processing; no database, no photo disk) | T003 → T020; T005 → T043 |
| 2 | T007 → T008; T009 → T010 → T011 → T012; T036, T037 (shared bootstrap and provider) | T020 → T021; T041 → T042; T043 (test-first on `brightpath_test`) | T007 → T035; T008 → T022 |
| 3 | T013 → T014 → T015 → T016; T038 → T039 | T035; after T016: T022 → T023 → T024 → T025 | T023 to T025 → T026; T025 → T034, T040 |
| 4 | T026 → T027 → T028 → T029 → T030 → T031 → T032 → T033 | T044 (scenarios as their actions land) | T029, T033 → T044 |
| 5 | T034, T040 | T045 (complete MySQL run) | Both → T046 |
| 6 | T046 (full validation; acceptance request) | — | — |

### Dependency-ready on day one of Increment 1

T001, then in parallel: T002, T003, T004, T006, T009 (Session A) and T017 (Session B).

### Parallel examples

```text
# Increment 1: see the batch schedule above.

# Increment 2, after Increment 1 acceptance:
Session A: T047 → T048 → T049 → T050 → T051 → T052 → T053
Session B: T054, T055, T056 → T057 → T058 → T059, T060 → T061 → T062 → T063 → T064

# Increment 3:
Session A: T068 → T069 → T072 → T073; T075 → T076
Session B: T070, T077 → T071 (after T069) → T074; T078
```

### Shared files: single writer (plan, "Shared files", M-13)

| File or area | Owner | When |
|---|---|---|
| `backend/config/brightpath.php`, `.env.example` (documentation of the two keys only), `config/filesystems.php`, `phpunit.xml`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php` | Session A | Increment 1 only (T002, T003, T036, T037) |
| `backend/phpunit.mysql.xml`, `tests/MySql/**` | Session B | Increment 1 (T041 to T044); later re-runs by either session, one at a time |
| `backend/database/migrations/` | Session A | Increment 1 only (T005), written sequentially |
| `backend/app/Models/User.php` | Session A | Increment 1 only (T007) |
| `backend/routes/api.php` | Session A | Every increment; endpoint tasks in sequence |
| `backend/tests/Feature/Auth/RouteInventoryTest.php`, `tests/Concerns/*`, `tests/TestCase.php` | Session A | Extended, never loosened |
| Endpoint security classes (`CoachOwnershipTest`, `CoachCsrfTest`, `CoachNoStoreTest`, `CoachRateLimitTest`, `CapabilityMatrixTest`, `CoachNotFoundBodyTest`, `RestrictionConfidentialityTest`, `StaleRequestTest`, `CoachFieldValidationTest`) | Session A | Grown with each endpoint task |
| `backend/tests/Support/CoachImageFixtures.php`, `app/Coach/Photos/**`, `app/Console/Commands/Coach/PruneCoachPhotos.php` | Session B | Increment 1; changes after that by Session A only through T073 |
| `backend/scripts/browser-test-backend.ps1`, `database/seeders/BrowserTest/**` | Session B | Increments 2 to 4 |
| `frontend/src/lib/api.ts`, `src/components/auth/*` | Session B | Increment 2 (T054, T059) |
| `frontend/src/components/dashboard/*`, `src/components/navigation/*`, `src/components/ui/Dialog.tsx` | Session B | T056, T059, T078 |
| `frontend/src/components/coach/*`, `frontend/scripts/verify-coach.mjs` | Session B | Increments 2 to 4 |
| `frontend/next.config.ts`, `frontend/.gitignore` | Session B | Only with the option (c) approval (T065) |
| `specs/002-coach-onboarding/verification.md`, `closure.md` | The session running the checkpoint | One writer at a time |

### Operations that need coordination between sessions

- **Targeted test runs**: during a batch, each session runs only its own test files or filters (for example
  `php artisan test tests/Unit/Coach/CoachRulesTest.php`). SQLite in-memory databases are per process, so these runs
  do not collide unless they touch the photo disk.
- **Photo-disk tests**: tests that write to the fixed `testing-sqlite` photo root (the directory validator, store, prune
  and photo tests, and every domain-action test that attaches or purges a photo) run in one session at a time: Session B
  until T025 is complete, then Session A. The MySQL photo worker scenarios (T044, T045) use the separate `testing-mysql`
  root (research R10), so they never share files with the SQLite suite. Each suite still runs from one session at a time.
- **Full suite**: `composer test` runs only at the verification checkpoints (T046, T067, T080, T089, T091) and from
  one session, with the other session's test runs paused.
- **MySQL suite**: it resets `brightpath_test`; in Increment 1 only Session B runs it, and never from both sessions at
  once. The password follows AG-1 item 3 in both sessions.
- **Read-only checks**: `vendor/bin/pint --test`, `composer validate` and `git diff --check` may run at any time;
  `vendor/bin/pint` without `--test` rewrites files and is used only on the session's own files.
- **Increment 1 has no frontend work**: no `npm`, build, port or server use.
- **Browser-test environment**: the reset, the ports 8001 and 3001, the build output and the recorded process IDs
  belong to the session running the harness.
- **Frontend builds**: `npm run build` writes `frontend/.next` (or `.next-browser-test` under option (c)); one build
  at a time, and never while the user's development server depends on it. Run `next` and `npm` from `frontend/`.
- **Development database**: AG-2 item 6 is a one-time developer-approved step; neither session runs destructive
  commands against `brightpath_dev`.
- **Processes**: a session stops only processes it started, after re-verifying the process ID and command line.

---

## Coverage

### Requirements to tasks

| Requirements | Tasks |
|---|---|
| FR-001 to FR-007 (account model, relationship) | T005, T007, T016, T038, T039 |
| FR-008 to FR-013 (eligibility, activation gating) | T002, T013, T014, T051, T063 |
| FR-014 to FR-025 (visual direction, onboarding information, validation) | T009 to T012, T047, T062, T068, T077 |
| FR-026 to FR-037 (drafts) | T026, T027, T047, T048, T062 |
| FR-038 to FR-042 (activation) | T028, T029, T051, T052, T063 |
| FR-043 to FR-052 (profile view and modal) | T030, T031, T068 to T071 |
| FR-053 to FR-063 (photo) | T017 to T025, T049, T050, T061, T072 to T074 |
| FR-064 to FR-070 (completeness, checklist) | T035, T075 to T077 |
| FR-012, FR-099 (no prohibited collection; no legal or consent wording) | T011, T079 (J9), T094, T095 |
| FR-071 to FR-078 (workspaces, navigation; interim views in Increment 2) | T057 to T060, T070, T078, T066 (J6, J8) |
| FR-079 to FR-092 (lifecycle, matrix, restrictions) | T015, T016, T032, T033, T081 to T087 |
| FR-093 to FR-099 (verification and trust foundations) | T006, T035, T075, T077 |
| FR-100, FR-101 (baseline reconciliation, supersession) | T055, T058, T059, T062, T064, T077, T095 |
| FR-102 to FR-107 (eligibility changes, restriction foundation, no operator tools) | T013 to T016, T033, T034, T040, T086, T087 |
| FR-108 (unsaved changes, D-TECH.11) and the approved edit-permission revocation | T056, T059, T062, T071, T066 (J2), T079 (J4), T088 |
| FR-109 (concurrency and stale requests) | T016, T022, T026 to T033, T042 to T045, T047, T053, T068, T073, T081 |
| SPR-001 to SPR-012 | T007, T036 to T040, T049, T050, T084, T094 |
| TR-001, TR-002 | T004, T005, T034, T038, T043 |
| TR-003, TR-004 | T026 to T029, T047, T051 |
| TR-005 | T009 to T012, T047, T068 |
| TR-006, TR-007 | T026, T038, T047, T068, T081 |
| TR-008, TR-031 | T013, T014, T051 |
| TR-009 | T017 to T025, T049, T072, T073 |
| TR-010 | T035, T075 |
| TR-011, TR-012 | T032 to T034, T081, T084, T086 |
| TR-013 | T041 to T045, T053, T073, T080, T089, T090 |
| TR-014 | T067, T080, T089, T091 |
| TR-015 to TR-021, TR-023 | T066, T067, T079, T080, T088, T089, T092 |
| TR-022 | T046, T067, T080, T089, T091, T092 |
| TR-024 | T093 |
| TR-025, TR-026 | T001, T096 |
| TR-027 | T015, T038, T047, T068, T075, T081, T086 |
| TR-028 | T040, T082 |
| TR-029 | T018, T036, T049, T084 |
| TR-030 | T038, T047, T049, T051, T068, T075, T081 |

### Success criteria to evidence (quickstart §8.1)

| SC | Evidence tasks |
|---|---|
| SC-001 | Increment 2 part: T066 (J1, J3 Increment 2 part), T067. Increment 3 part (70% and saved values after reload and on a second browser profile): T079 (J3 Increment 3 part), T080. Passed only when both parts have passed |
| SC-002 | T047, T066 (J1) |
| SC-003 | T028, T044, T045, T090 |
| SC-004 | T013, T032, T051, T081 |
| SC-005 | T035, T075, T079 (J4, J9) |
| SC-006 | T058 (interim views), T075, T079 (J9) |
| SC-007 | T038, T047, T068, T084, T086, T040 |
| SC-008 | T018, T022, T024, T072 |
| SC-009 | T079 (J10), T093 |
| SC-010 | T086, T088 (J6, J7) |
| SC-011 | T046, T067, T092 |
| SC-012 | T096 |
| SC-013 | T046, T067, T080, T089, T097 |
| SC-014 | T034, T086 |
| SC-015 | T044, T045, T090 |
| SC-016 | T038, T084, T088 |

---

## Implementation strategy

1. **Increment 1 first, completely**, including the MySQL evidence (or the developer's AG-1F decision) before
   acceptance. No endpoint other than `GET /coach` is exposed.
2. **MVP = US1 + US2 (Increment 2)**: a designated fictional account saves, resumes and activates a draft under the
   local development exception, with navigation protection and the browser harness. Stop and validate before
   Increment 3.
3. **Increments 3 and 4** add one coherent capability each; every endpoint ships with its endpoint security set, and
   each increment re-runs the MySQL suite and the harness.
4. **Increment 5** only consolidates evidence and closes; it adds no behaviour.
5. Each increment needs developer acceptance (SC-013). Commits happen only when the developer authorizes them.

## Notes

- Public-release blockers PR2-1 to PR2-10 and the Feature 001 `closure.md` checklist stay open; nothing here makes the
  feature production-ready. Development activation stays local-only and never satisfies production eligibility
  (FR-104).
- Retention (UD-7) and the production photo root (UD-8) are not decided by any task.
- If a task finds a contradiction with the spec or plan, stop and report it; do not resolve it silently.
