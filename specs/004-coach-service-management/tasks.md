# Tasks: Coach Service Management (Feature 004)

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md),
[contracts/](contracts/), [quickstart.md](quickstart.md)

**Tests**: mandatory (constitution Principle V; spec TR-001 to TR-017). Rules, authorization and transitions are written
test-first.

**Marking**: a task is ticked only when it is implemented **and** its checks have passed. Results are in
[verification.md](verification.md). `[P]` means different files and no dependency on an unfinished task.

Paths: `B/` = `backend/`, `F/` = `frontend/`, `S/` = `F/src/components/services/`.

## Phase 1: Setup

- [X] T001 Create the progress and evidence record in specs/004-coach-service-management/verification.md
- [X] T002 [P] Read the Next.js 16 guides for dynamic routes, metadata and client navigation in F/node_modules/next/dist/docs/ before any frontend change

## Phase 2: Foundational (Increment 1)

**Goal**: schema, vocabulary, location reference and rules. Blocks every story.

- [X] T003 [P] Write unit tests for price parsing and formatting at every boundary (TR-001, SC-009) in B/tests/Unit/CoachServices/ServicePriceTest.php
- [X] T004 [P] Write unit tests for progressive and complete validation: every FR-009 limit, normalization, duplicates, unsupported formats (TR-001) in B/tests/Unit/CoachServices/ServiceRulesTest.php
- [X] T005 [P] Write unit tests for the location loader and builder: identity, aliases, renames, successors, removals, malformed files and CSV, fictional-data refusal (FR-067) in B/tests/Unit/CoachServices/LocationReferenceTest.php
- [X] T006 Create the enums ServiceStatus, ServiceExperienceLevel, ServiceDeliveryFormat and ServiceRestrictionEvent in B/app/Enums/, with the values of data-model.md coach_services.status, coach_services.experience_level, coach_services.delivery_format and coach_service_restriction_events.event
- [X] T007 Create the migration for data-model.md §1 and §2 with explicit index names, including data-model.md coach_services.public_id, coach_services.area_name, coach_services.city_name, coach_services.revision and coach_service_restriction_events.coach_service_id in B/database/migrations/2026_12_29_100000_create_coach_services_tables.php, with a migration test in B/tests/Feature/CoachServices/CoachServiceMigrationTest.php
- [X] T008 Create the models CoachService and CoachServiceRestrictionEvent (hidden attributes, no deletion, append-only events) in B/app/Models/, with factories in B/database/factories/, following data-model.md coach_services.* and coach_service_restriction_events.*
- [X] T009 Implement LocationReference and LocationReferenceBuilder in B/app/CoachServices/Locations/, the empty reference in B/resources/reference/philippine-locations.json, the script B/scripts/build-location-reference.php and the fictional fixture B/database/seeders/BrowserTest/locations.fictional.json (data-model.md §5)
- [X] T010 Implement ServicePrice in B/app/CoachServices/ServicePrice.php (data-model.md coach_services.price_centavos)
- [X] T011 Implement ServiceRules (validation, publication issues and outdated references) in B/app/CoachServices/ServiceRules.php for data-model.md coach_services.title, .learning_area, .description, .skills, .outcomes, .experience_level, .preparation, .delivery_format, .area_id, .city_id, .duration_minutes and .price_centavos
- [X] T012 Add ViewServices, ManageServices and PublishServices to B/app/Enums/CoachCapability.php and B/app/Coach/CoachAccess.php, the service refusals to B/app/Coach/CoachException.php and the two throttles to B/app/Providers/AppServiceProvider.php; extend the capability assertions in B/tests

**Checkpoint**: T003 to T005 pass.

## Phase 3: User Story 1 — Create a service and keep it as a draft (P1) 🎯 MVP

**Independent test**: a Coach saves a title-only draft, signs out and in, and finds it unchanged; a repeated request creates no second service.

- [X] T013 [P] [US1] Write feature tests for creation, progressive drafts, protected fields, duplicate submission, `already_created` and saved values read back unchanged (SC-002; FR-001 to FR-005, FR-015 to FR-018, FR-024) in B/tests/Feature/CoachServices/ServiceCreateTest.php
- [X] T014 [US1] Implement LockedService and CreateService in B/app/CoachServices/ (data-model.md coach_services.creation_key, coach_services.coach_profile_id)
- [X] T015 [US1] Implement CoachServiceController store and show, ServiceLocationController, CoachServiceResource and the routes in B/app/Http/ and B/routes/api.php; extend B/tests/Feature/Auth/RouteInventoryTest.php and CoachRateLimitTest.php (SPR-004, SPR-006)
- [X] T016 [US1] Add the service types and client to F/src/lib/api.ts, and the catalog, form model and price helpers to F/src/lib/services/
- [X] T017 [US1] Build the editor with all sections, field errors, unsaved-changes guard and Save Draft in S/ServiceEditor.tsx and its parts; route F/src/app/(dashboard)/coach/services/new/page.tsx

## Phase 4: User Story 2 — Preview and publish (P1) 🎯 MVP

**Independent test**: an Active Coach previews unsaved input, publishes, and sees Published with the honest visibility message; each missing condition alone refuses publication and changes nothing.

- [X] T018 [P] [US2] Write feature tests for every FR-031 condition, direct creation, publish with edits and unchanged state after refusal (TR-004) in B/tests/Feature/CoachServices/ServicePublicationTest.php
- [X] T019 [US2] Implement publish in B/app/CoachServices/Actions/ChangeServiceStatus.php and CreateService, with the controller method
- [X] T020 [US2] Build ServicePreview, the saved-preview screen and the publish confirmation in S/ and F/src/app/(dashboard)/coach/services/[id]/page.tsx

## Phase 5: User Story 3 — Edit services safely (P1)

**Independent test**: an incomplete save on a Published service is refused whole; an outdated save from a second tab is refused and keeps its input.

- [X] T021 [P] [US3] Write feature tests for saves in each status, field removal, format change to Online, stale revisions, price precision and Archived read-only (TR-006, FR-012, FR-019 to FR-023) in B/tests/Feature/CoachServices/ServiceSaveTest.php
- [X] T022 [P] [US3] Write feature tests for every FR-067 row for learning areas and locations in each status (TR-017) in B/tests/Feature/CoachServices/OutdatedReferenceTest.php
- [X] T023 [US3] Implement UpdateService in B/app/CoachServices/Actions/UpdateService.php (data-model.md coach_services.revision) with the controller method
- [X] T024 [US3] Build edit mode, conflict handling and outdated-reference guidance in S/ServiceEditor.tsx; route F/src/app/(dashboard)/coach/services/[id]/edit/page.tsx

## Phase 6: User Story 6 — Account and Coach state take precedence (P1)

**Independent test**: every cell of the FR-006 matrix by direct request; a service of another account answers exactly like a missing one.

- [X] T025 [P] [US6] Write the capability matrix, unauthenticated, CSRF and no-store tests (TR-002, SPR-003, SPR-004) in B/tests/Feature/CoachServices/ServiceCapabilityMatrixTest.php
- [X] T026 [P] [US6] Write ownership and identical-response tests (TR-005) in B/tests/Feature/CoachServices/ServiceOwnershipTest.php
- [X] T027 [P] [US6] Write availability tests for each FR-041 condition lost and restored, and never discoverable (TR-008) in B/tests/Feature/CoachServices/ServiceAvailabilityTest.php
- [X] T028 [US6] Implement ServiceAvailability in B/app/CoachServices/ServiceAvailability.php and expose reasons in CoachServiceResource
- [X] T029 [US6] Add the services page to CoachGate, read-only presentation and unavailable reasons in F/src/components/coach/CoachGate.tsx and S/

## Phase 7: User Story 7 — Restrict an individual service (P1)

**Independent test**: a controlled mechanism restricts a service; the Coach sees only the generic notice, can correct it, and cannot publish it.

- [X] T030 [P] [US7] Write tests for apply, reapply, explanation change and lift, evidence content, permitted and refused operations, privacy of every response, and no entry point (TR-009, SPR-005, SPR-010, SC-016) in B/tests/Feature/CoachServices/ServiceRestrictionTest.php
- [X] T031 [US7] Implement ServiceRestrictionService in B/app/CoachServices/ServiceRestrictionService.php (data-model.md coach_services.restricted_at, coach_services.restriction_explanation; coach_service_restriction_events.actor_type, .reason_category, .coach_explanation, .evidence)
- [X] T032 [US7] Show the restriction notice and authorized explanation in S/ServiceNotices.tsx

## Phase 8: User Story 4 — Unpublish, republish and archive (P2)

**Independent test**: every status pair through the interface and by direct request.

- [X] T033 [P] [US4] Write the 16-pair transition tests and repeated-request tests (TR-003, FR-029, FR-038) in B/tests/Feature/CoachServices/ServiceLifecycleTest.php
- [X] T034 [US4] Implement unpublish and archive in B/app/CoachServices/Actions/ChangeServiceStatus.php and the controller
- [X] T035 [US4] Build the lifecycle confirmations in S/useServiceActions.tsx

## Phase 9: User Story 5 — Manage a list of services (P2)

**Independent test**: search, filters, counts and paging over 200 services.

- [X] T036 [P] [US5] Write list tests: ownership, search with wildcards, filters, ties, page limits, counts (TR-010, FR-049 to FR-052) in B/tests/Feature/CoachServices/ServiceListTest.php
- [X] T037 [US5] Implement ServiceList and the index method in B/app/CoachServices/ServiceList.php and CoachServiceController
- [X] T038 [US5] Build My Services in S/MyServices.tsx and F/src/app/(dashboard)/coach/services/page.tsx

## Phase 10: User Story 9 — Coach Dashboard (P2)

**Independent test**: figure and checklist item match every mix of statuses.

- [X] T039 [P] [US9] Extend Dashboard and checklist tests for every status mix (TR-016) in B/tests/Feature/Coach/CoachDashboardTest.php and B/tests/Unit/Coach/CoachReadinessChecklistTest.php, changing only superseded assertions
- [X] T040 [US9] Add the figure and checklist state in B/app/Coach/CoachReadinessChecklist.php and the Dashboard resource and controller
- [X] T041 [US9] Show the figure, checklist item and Create a Service action in F/src/components/coach/CoachDashboard.tsx

## Phase 11: User Story 8 — Real services beside isolated prototypes (P1)

**Independent test**: with the setting off, on and in a production build, service routes show only real services and the other prototypes stay isolated.

- [X] T042 [US8] Remove the service prototype modules in F/src/prototype/marketplace/ and the prototype layout, and take My Services out of the prototype links in F/src/components/dashboard/DashboardShell.tsx
- [X] T043 [US8] Set accurate titles, noindex and honest not-found states on the four service routes in F/src/app/(dashboard)/coach/services/

## Phase 12: Verification and cross-cutting

- [X] T044 Write MySQL tests for constraints, collation search and concurrency: duplicate creation, edit against publish, archive, Coach restriction and service restriction, and lost updates (TR-007) in B/tests/MySql/CoachServiceConcurrencyTest.php and B/tests/MySql/Support/coach-worker.php. Reopened on 2026-12-29: one test could not pass as written. Closed on 2026-12-30: the 14 tests passed on MySQL (owner run, then the complete suite in T045)
- [X] T045 Run the MySQL suite on `brightpath_test` (TR-007, TR-013). The owner's first complete run on 2026-12-30 failed (107 of 108): a worker isolation defect of Feature 003's harness, corrected the same day. The complete suite then passed, 112 of 112, and after the isolation hardening 120 of 120, with the concurrency evidence reviewed (verification.md, "MySQL suite")
- [X] T046 Add service fixtures to B/database/seeders/BrowserTest/CoachStateFixtureSeeder.php, and the matching allowlist, fictional locations and `-WithoutMailpit` to B/scripts/browser-test-backend.ps1, with the launcher tests
- [X] T047 Write the journey harness for US1 to US9 at 360, 768 and 1280 px, including a 200-service list (TR-011, SC-010) in F/scripts/verify-services.mjs
- [X] T048 Run the service harness in the isolated environment and fix defects (TR-011, SC-001, SC-011, SC-013). Reopened on 2026-12-29, because the first run used only 1280 px for the journeys; every journey now passes at 360, 768 and 1280 px
- [X] T049 Verify prototype isolation with the setting off, on and in a production build (TR-012, SC-012)
- [X] T050 Run the Feature 001 and 002 browser harnesses (TR-013)
- [X] T051 Run the Feature 003 mail harness (TR-013). Done on 2026-12-30 with the owner-approved test mail catcher (research R14), because Windows still blocks Mailpit: 173 of 173, then 23 of 23 with standard activation on (verification.md, "Mail journeys")
- [X] T052 Run the full PHPUnit suite, Pint, Composer validate and audit, lint, type check and build (TR-013, TR-014). The 7 advisories were resolved on 2026-12-30 (`54ddba9`, merged with `7db79af`) and every check passed again on the merged code. The MySQL suite then passed on the updated dependencies, 120 of 120, with the concurrency evidence reviewed (verification.md, "Composer security integration")
- [X] T053 Independent security review and correction of its findings (SPR-001 to SPR-010, including log content SPR-007, minimal data SPR-008 and unchanged activation SPR-009)
- [X] T054 Independent specification review and correction of its findings (SC-001 to SC-018)
- [X] T055 Update CLAUDE.md §1, §2 and quickstart.md to the implemented state, and list the open prerequisites in verification.md
- [ ] T056 Owner: screen-reader and forced-colours checks (TR-015; quickstart §G). The automated pre-check is done and is not a substitute
- [ ] T057 Owner: install the verified PSGC reference (quickstart §F) and manual acceptance (quickstart §E, SC-015)

## Dependencies

Phase 1 → 2 → US1 → US2 → US3. US6, US7, US4, US5 and US9 need US1's backend; publication refusals of US6 and US7 are part
of T019. US8 needs the four real routes. Phase 12 is last, except T044, which can follow Phase 9.

**Parallel examples**: T003, T004 and T005; T025, T026 and T027; backend lane (Phases 6 to 10) and frontend lane once T015
fixes the contract. No two agents edit the same file.

**MVP**: US1 and US2. All stories are required for acceptance.

## Requirement coverage

| Requirements | Tasks |
|---|---|
| FR-001 to FR-008 | T012 to T015, T025, T026 |
| FR-009 to FR-018 | T003, T004, T010, T011, T013, T017 |
| FR-019 to FR-025 | T013, T014, T017, T021, T023, T024 |
| FR-026 to FR-028 | T020, T048 |
| FR-029 to FR-038 | T008, T018, T019, T033 to T035 |
| FR-039 to FR-042 | T027 to T029 |
| FR-043 to FR-048, FR-065, FR-068 | T030 to T032 |
| FR-049 to FR-055 | T036 to T038 |
| FR-056, FR-066 | T039 to T041 |
| FR-057 to FR-064 | T017, T038, T042, T043, T047 to T049 |
| FR-067 | T005, T009, T022 to T024 |
| SPR-001 to SPR-010 | T012, T015, T025, T026, T030, T053 |
| TR-001 to TR-017 | T003 to T005, T013, T018, T021, T022, T025 to T027, T030, T033, T036, T039, T044, T045, T047 to T052, T056 |
