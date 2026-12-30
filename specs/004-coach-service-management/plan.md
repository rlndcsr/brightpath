# Implementation Plan: Coach Service Management

**Branch**: `004-coach-service-management` | **Date**: 2026-12-29 | **Spec**: [spec.md](spec.md) (accepted)

**Status**: Written and self-reviewed by the implementation lead under the owner's 2026-12-29 development brief, which
waived intermediate planning approval. Decisions are listed below for the owner's review.

## Summary

Coaches get real, owned services with a progressive draft, atomic publication, a closed lifecycle and a private preview. The
backend adds two tables, eight routes and one domain module (`App\CoachServices`) on top of Feature 002's account lock,
eligibility and capability matrix. The frontend replaces the service prototype. Nothing becomes public.

## Technical Context

**Language/Version**: PHP ^8.3 (Laravel 13), TypeScript (Next.js 16 App Router, React 19)

**Primary Dependencies**: existing only; no new Composer or npm package

**Storage**: MySQL; SQLite in memory for the default suite; one versioned JSON reference file

**Testing**: PHPUnit (default and MySQL suites), Pint, ESLint, `tsc`, `next build`, dependency-free browser harness

**Target Platform**: modern browsers; Windows development workstation

**Project Type**: web application (`frontend/` + `backend/`)

**Performance Goals**: list, search and counts for 200 services in three indexed queries; each write is one short transaction

**Constraints**: no discovery, booking or payment behaviour; no floating-point money; private restriction data; existing
activation rules unchanged

**Scale/Scope**: 2 tables, 8 routes, 4 pages, 1 harness, 1 MySQL concurrency class

## Constitution Check

*Checked before research and again after design: pass, no exception needed.*

| Principle | Result |
|---|---|
| I. SDD | Accepted spec; plan, tasks, mandatory analysis, then implementation |
| II. Architecture | Approved stack; one backend module; documented REST contract; migrations only |
| III. Simplicity | Reuses the lock, eligibility, text rules, dialogs and navigation blocker. No package, repository layer or event system |
| IV. Security and privacy | Enforced under lock; owner-scoped lookups; private evidence; no free-text location; redacted logs already exist |
| V. Testing | Test-first areas and MySQL concurrency from the spec; every TR has tasks |
| VI. UI/UX | DESIGN.md primitives and the accepted prototype layout; WCAG 2.2 AA targeted |
| VII. Git | No Git writes by agents |
| Deferred decisions | The schema and response additions are approved through this plan's review; nothing else deferred is selected |

## Project Structure

```text
backend/
├── app/CoachServices/
│   ├── Actions/{CreateService,UpdateService,ChangeServiceStatus}.php
│   ├── Locations/{LocationReference,LocationReferenceBuilder}.php
│   ├── ServiceRules.php            # validation, publication issues, outdated references
│   ├── ServicePrice.php            # string ⇄ centavos
│   ├── ServiceAvailability.php     # marketplace-ready, discoverable, reasons
│   ├── ServiceRestrictionService.php
│   ├── ServiceList.php             # list, search, counts
│   └── LockedService.php           # account → profile → service
├── app/Enums/{ServiceStatus,ServiceExperienceLevel,ServiceDeliveryFormat,ServiceRestrictionEvent}.php
├── app/Models/{CoachService,CoachServiceRestrictionEvent}.php
├── app/Http/Controllers/Api/V1/Coach/{CoachServiceController,ServiceLocationController}.php
├── app/Http/Resources/Coach/CoachServiceResource.php
├── database/migrations/2026_12_29_100000_create_coach_services_tables.php
├── resources/reference/philippine-locations.json
├── scripts/build-location-reference.php
└── tests/{Unit,Feature}/CoachServices, tests/MySql/CoachService*Test.php
frontend/
├── src/lib/api.ts, src/lib/services/{catalog,form,price}.ts
├── src/components/services/…
├── src/app/(dashboard)/coach/services/…
└── scripts/verify-services.mjs
```

**Structure Decision**: the feature is its own backend module beside `App\Coach`, because it uses the Coach domain and the
Coach domain does not depend on it (except the Dashboard figure and checklist, through the model).

## Design

### Backend

- **Capabilities**: `ViewServices`, `ManageServices` and `PublishServices` join `CoachCapability` and `CoachAccess`, so FR-006
  has one evaluation. Existing cells do not change.
- **Write path**: controller → action → transaction → `LockedService` → order of contract §7. The controller's unlocked check
  is a fast path only.
- **Atomicity**: information and status are columns of one row, written by one save.
- **Restriction**: `ServiceRestrictionService` uses the same lock and writes the overlay and its event together.
- **Response safety**: `CoachServiceResource` is an allowlist; both models hide their attributes.
- **Migration**: additive. `down()` drops the two tables, which destroys services: rollback is for environments without
  real services only.

### Frontend

- `lib/services/form.ts` holds the form model, conversion and immediate feedback; backend messages are shown as they come.
- `ServiceEditor` owns input and submission, `ServicePreview` is presentational, `useServiceActions` runs lifecycle
  confirmations for both the list and the preview.
- `CoachGate` gains the page `services`. `DashboardShell` takes only booking links from the prototype.

### Verification

| Requirement | Evidence |
|---|---|
| TR-001, TR-017 | `ServiceRulesTest`, `ServicePriceTest`, `OutdatedReferenceTest` |
| TR-002, TR-005 | `ServiceCapabilityMatrixTest`, `ServiceOwnershipTest` |
| TR-003, TR-004, TR-006 | `ServiceLifecycleTest`, `ServicePublicationTest`, `ServiceSaveTest` |
| TR-007 | `tests/MySql/CoachServiceConcurrencyTest` (owner-run) |
| TR-008, TR-009 | `ServiceAvailabilityTest`, `ServiceRestrictionTest` |
| TR-010, TR-016 | `ServiceListTest`, `CoachDashboardTest` |
| TR-011, TR-012 | `verify-services.mjs`; prototype checks on a development server and the production build |
| TR-013, TR-014 | Full suite, Feature 001 to 003 harnesses, Pint, lint, types, build |
| TR-015 | Manual, owner |

### Increments

1. Foundation: location reference, schema, enums, price, rules.
2. Service API: create, read, save, publish, lifecycle, list.
3. Safety: availability, restriction, evidence, Dashboard.
4. Frontend conversion.
5. Integrated verification, review and convergence.

Restriction enforcement is part of publication from increment 2.

## Decisions for owner review

| # | Decision | Research |
|---|---|---|
| PD4-1 | File-based location reference, shipped empty until the owner installs verified PSGC data | R1 |
| PD4-2 | Region as the "equivalent area" for cities outside any province | R1 |
| PD4-3 | Prices as integer centavos, decimal strings in the API | R2 |
| PD4-4 | One revision token for information and status | R4 |
| PD4-5 | Client creation key against duplicates | R5 |
| PD4-6 | Repeated lifecycle requests answer 409 | R6 |
| PD4-7 | One evidence snapshot per applied restriction; explanation up to 500 characters | R9 |
| PD4-8 | 12 services per page; 120 reads and 30 writes per minute | R11 |
| PD4-9 | `-WithoutMail` launcher start (first named `-WithoutMailpit`) for journeys that send no email | R12 |
| PD4-10 | Test mail catcher instead of Mailpit in automated tests (owner-approved 2026-12-30) | R14 |

**Approved by the owner on 2026-12-29, within these limits** (the other decisions remain for review at acceptance):

- **PD4-2**: labels stay understandable, and no relationship is invented.
- **PD4-6**: a repeat never creates a second record, event or other effect.
- **PD4-7**: each distinct restriction keeps its own evidence. No ordinary edit, unpublishing or archiving can replace or
  remove it. The explanation is the only text a Coach sees; there is no internal fallback text. PR4-1 stays open.
- **PD4-9**: every other guard stays, and a run without a mail service is never reported as a passed regression run that includes
  the mandatory mail journeys.

## External dependencies and limits

- **PSGC data** (owner): needed before a Face-to-face or Both service can be published outside tests. Until
  then those paths are verified with fictional locations only, and acceptance of them is conditional.
- **MySQL suite** (owner): the `brightpath_test` password is never available to agents.
- **IR-01**: resolved for automated testing on 2026-12-30 with the test mail catcher (R14).

## Complexity Tracking

No constitution violation.
