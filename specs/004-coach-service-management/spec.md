# Feature Specification: Coach Service Management

**Feature Branch**: `004-coach-service-management` (created from `dev` at `a00d36e`; specification committed as `13ec190`)

**Created**: 2026-12-26

**Status**: Accepted by the owner as the Feature 004 product baseline. All 32 decisions, nine interpretations and three
ambiguity decisions are approved. Specification acceptance only: development acceptance of the implementation (SC-015)
and production approval are separate and remain the owner's

**Input**: User description: "BrightPath — Feature 004: Coach Service Management. Enable eligible Coaches to create,
persist, preview, edit, publish, unpublish, republish and archive actual learning services. Approved product decisions
D-SERVICE.1 to D-SERVICE.30. Specification only." Refined with the owner's decisions D-SERVICE.31 and D-SERVICE.32 and
interpretation clarifications.

## Overview

A Coach can describe themselves on BrightPath today, but cannot yet say what they offer. Feature 004 gives eligible
Coaches real, saved **learning services**: what is taught, for whom, how a session runs and what it costs. It is the
first formal marketplace feature and replaces the service part of the development-only prototype.

It establishes:

- services owned by one Coach profile, each with its own information, price and lifecycle;
- a four-section editor with explicit saving, a private preview, and explicit publication;
- four lifecycle statuses (Draft, Published, Unpublished, Archived) with a closed set of transitions;
- a strict separation between **published** (what the Coach chose), **discoverable** (whether Learners may find it) and
  **bookable** (whether it can be booked);
- a service-level administrative restriction foundation, separate from the Coach's own choices, that preserves private
  evidence of what was restricted;
- a real My Services workspace that does not depend on the prototype setting;
- a real Published Services figure and first-service checklist item on the Coach Dashboard.

**No Learner can find or book a service in this feature.** Publishing records the Coach's intent; public discovery is
Feature 005 and booking is Feature 007.

### Definitions

| Term | Meaning |
|---|---|
| Service status | The stored status: Draft, Published, Unpublished or Archived. Only the Coach's own actions change it |
| Publication-complete | All mandatory information is present and valid (FR-009), with no outdated reference |
| Outdated reference | A learning area or location that was valid when it was saved to the service, but is no longer declared by the Coach or no longer supported (FR-067) |
| Marketplace-ready | The effective service-level discovery eligibility: Published, publication-complete, not restricted, and the Coach's account, restriction, eligibility and participation state all allow participation (FR-041) |
| Discoverable | Marketplace-ready **and** the Coach satisfies production eligibility. Never true in Feature 004 (FR-042) |
| Bookable | Discoverable, plus future availability, booking, identity verification and payment rules. Not evaluated here |
| Service restriction | An administrative restriction on one service, independent of its status and of any Coach restriction |
| Restriction evidence | A private record of the service information that justified a service restriction (FR-065) |

"F001", "F002" and "F003" refer to the specifications of Features 001 to 003.

These layers are separate. None of them grants what another refuses, and only the first is a stored service status:

| Layer | Decided by | Affects |
|---|---|---|
| 1. Service status | The Coach's confirmed actions (FR-029) | Which actions exist for the service |
| 2. Account authorization | F001 rules | All access |
| 3. Coach restriction | F002 rules | Read-only when suspended |
| 4. Coach eligibility and participation | F002 and F003 rules | Which changes are allowed (FR-006) |
| 5. Information validity, including outdated references | FR-009, FR-017, FR-067 | Saving and publishing; never unpublishing or archiving |
| 6. Service restriction | Authorized administrative operations (FR-043 to FR-046) | Publishing and availability |
| 7. Marketplace-ready | Derived from 1 to 6 (FR-041) | Service-level discovery eligibility |
| 8. Public discovery authorization | Production eligibility (FR-042) | Actual discovery; never met in Feature 004 |
| 9. Booking eligibility | Future features | Not evaluated |

### Relationship to existing features

- Coach eligibility, participation status, Coach restrictions and their precedence are defined by F002 (FR-079 to
  FR-107) and F003 (FR-046 to FR-052, FR-061). Feature 004 **uses** that single evaluation. It does not redefine,
  extend or weaken it, or add an activation route.
- F002 FR-010 and F003 FR-051 forbid locally activated Coaches from gaining public discovery, booking, payment or other
  marketplace capabilities. Feature 004 respects this: publication exposes nothing to anyone else, and such a Coach's
  services are never discoverable.
- Existing entries that Feature 004 replaces are listed under "Supersession of Existing Entries". Earlier
  specification files are not modified.

## Clarifications

### Session 2026-12-26 (owner decisions)

- Q1: What may a Coach do with a service under an administrative restriction? → A: **D-SERVICE.31**. View, preview, edit,
  unpublish and archive, under the ordinary rules. Never publish, republish or affect the restriction. Private evidence
  is preserved. Applied in FR-006, FR-044, FR-046, FR-065, SPR-010 and US7.
- Q2: Do the Dashboard's service figure and checklist item become real? → A: **D-SERVICE.32**. Yes: Published Services
  shows the real count, and Create your first service completes with one non-archived service. Applied in FR-056, FR-066
  and US9.
- I-1, I-2 and I-4 → approved with clarifications.

### Session 2026-12-26 (final owner decisions)

- I-3, I-5, I-6, I-7 and I-8 → approved with the clarifications below. I-9 → approved **with revised wording**.
- OA-1, OA-2 and OA-3 → Option A for each, with safeguards. I-2 now covers Unpublished services too.

### Interpretation register

All nine are approved. The original wording is kept as history; the **final meaning** below it governs.

| ID | Original interpretation | Basis | Status |
|---|---|---|---|
| I-1 | A Coach with a profile but without current eligibility has read-only access to their services, like a Deactivated Coach | D-SERVICE.2; F002 FR-102 | **Approved with clarification**, 2026-12-26 |
| I-2 | Drafts and Unpublished services enforce types, supported values, maximums, the title rule, and each supplied skill, outcome and price. Only presence and the description minimum may be incomplete | D-SERVICE.6, .15, .19; F002 FR-028 | **Approved with clarification**, 2026-12-26; extended to Unpublished by OA-1 |
| I-3 | Lengths are counted after trimming, and skills are unique within a service ignoring case | F002 FR-018, FR-021 | **Approved**, 2026-12-26 |
| I-4 | Publishing from the editor saves and publishes the reviewed information as one all-or-nothing operation, for new and existing services | D-SERVICE.16, .24 | **Approved**, 2026-12-26 |
| I-5 | Newly selecting an undeclared learning area is refused. An already saved area that was later removed from the profile does not block saving a Draft or Unpublished service, but blocks publication and any save of a Published service | D-SERVICE.7, .19 | **Approved with clarification**, 2026-12-26 |
| I-6 | Changing a service to Online removes its saved location, after the Coach saves | D-SERVICE.9 | **Approved**, 2026-12-26 |
| I-7 | Status counts cover all of the Coach's services, whatever search or filter is applied. "All" excludes Archived | D-SERVICE.23 | **Approved**, 2026-12-26 |
| I-8 | Browser Back and Forward protection is best effort, with the limits already accepted in F002 FR-108 | D-SERVICE.25 ("where supported") | **Approved**, 2026-12-26 |
| I-9 | The Coach-facing explanation of a service restriction is generic, as for Coach restrictions | D-SERVICE.22; F002 FR-090 | **Approved with revised wording**, 2026-12-26 |

Approved final meaning:

- **I-1**: An ineligible Coach may read their own services only where the existing rules already let them read their own
  professional profile (F002 FR-079, FR-102). Account status and Coach restrictions take precedence. An account that
  cannot authenticate or is not active has no access. Reading never permits a change, and cross-account access stays
  prohibited (FR-006).
- **I-2**: Draft and Unpublished services need a valid title. Everything else may be absent, but every supplied value
  must be valid. The only exceptions are a description below 40 characters, a location that is not yet complete, and an
  unchanged outdated reference (FR-017, FR-067).
- **I-3**: As originally worded. Displayed capitalization is kept, and no uniqueness rule applies to other fields
  (FR-009).
- **I-4**: As originally worded, and explicitly covers direct publication, publishing a Draft with changes, and
  republishing an Unpublished service with changes (FR-032).
- **I-5**: One rule with OA-2 and OA-3, stated in FR-067. A Published service with an outdated reference can still be
  saved when that save corrects it.
- **I-6**: The location is removed only by a successful save. A failed save, a cancelled edit or a preview keeps it
  (FR-012).
- **I-7**: As originally worded, and also independent of the page shown. The number of matching results is a separate
  figure (FR-050).
- **I-8**: As originally worded. The limits do not excuse leaving out protection that browsers do support (FR-025).
- **I-9**: *Replaces the original.* The Coach always sees a generic restriction notice and, when one exists, an
  additional explanation explicitly authorized for Coach visibility. Internal reasons, evidence and records are never
  shown (FR-047, FR-068).

### Resolved ambiguities

| ID | Ambiguity | Options considered | Decision (2026-12-26) |
|---|---|---|---|
| OA-1 | The first I-2 clarification covered Drafts only, and D-SERVICE.19 did not state the save rules for Unpublished services | A: same rules as a Draft. B: must stay complete | **A** (FR-017) |
| OA-2 | The I-2 clarification required a valid learning area when supplied, while I-5 let a service keep one the Coach later removed | A: keep and flag it. B: refuse every save until changed | **A**, with the I-5 safeguards (FR-067) |
| OA-3 | No decision covered a saved city or municipality that later leaves the supported list | A: keep the status, unavailable until corrected. B: valid until the next edit | **A**, with safeguards; renaming alone never invalidates a location (FR-067) |

## User Scenarios & Testing *(mandatory)*

Unless stated otherwise, "a Coach" is Active, eligible and not suspended, and uses a fictional account.

**Priorities order the work; they do not make anything optional.** Every story, and every security, privacy,
authorization, restriction and prototype isolation requirement, is mandatory for Feature 004 acceptance. A safeguard
applies from the moment the behaviour it protects exists.

### User Story 1 - Create a service and keep it as a draft (Priority: P1) 🎯 MVP

A Coach opens My Services, starts a new service, fills in what they know and saves a draft. They return later, on any
device, and continue.

**Why this priority**: Persistent, owned service records are the base of every other story and later marketplace feature.

**Independent Test**: Create a service with only a title, sign out, sign in again and complete it.

**Acceptance Scenarios**:

1. **Given** a Coach with no services, **When** they open My Services, **Then** they see an honest empty state with a way
   to create their first service.
2. **Given** a Coach who opens the creation editor and leaves without saving, **When** they return to My Services,
   **Then** no service exists.
3. **Given** a valid title and nothing else, **When** the Coach saves a draft, **Then** one Draft service exists with
   that title, and the interface confirms the save only after the backend confirms it.
4. **Given** a saved draft, **When** the Coach refreshes, or signs out and in again, **Then** every saved value is
   restored.
5. **Given** a title of 4 or 81 characters, or only spaces, **When** the Coach saves a draft, **Then** nothing is saved,
   the title error is shown at the field, and the input is kept.
6. **Given** a valid title and an invalid supplied value (for example a 1-character skill, a price of ₱0 or a price with
   three decimals), **When** the Coach saves a draft, **Then** the save is refused with a field-level error.
7. **Given** a valid title and a 10-character description, **When** the Coach saves a draft, **Then** the save succeeds
   and the description is shown as incomplete for publication. The same description with 2,001 characters is refused.
8. **Given** a save whose response is lost, **When** the same submission is repeated, **Then** exactly one service
   exists.
9. **Given** an existing service, **When** the Coach deliberately creates another with the same title, **Then** both
   exist independently.
10. **Given** a Paused, otherwise eligible Coach, **When** they create and save a draft, **Then** it succeeds.
11. **Given** a valid title and an unsupported learning area, level, format, duration or location, **When** the Coach
    saves a draft, **Then** the save is refused; leaving any of them empty is accepted.
12. **Given** the skill "React" in a service, **When** the Coach adds "react" or " React ", **Then** it is refused as a
    duplicate, and "React" keeps its capitalization.

---

### User Story 2 - Preview and publish a service (Priority: P1) 🎯 MVP

A Coach checks how the service will look to Learners, then explicitly publishes it, with or without an earlier draft.

**Why this priority**: Publication turns private notes into an offering that Feature 005 can list.

**Independent Test**: Complete a new service, preview it, confirm publication, and see it as Published with an honest
availability explanation.

**Acceptance Scenarios**:

1. **Given** unsaved input in the editor, **When** the Coach opens the preview, **Then** it shows the current input and
   nothing is saved or published.
2. **Given** an open editor preview, **When** the Coach returns to editing, **Then** all unsaved input is intact.
3. **Given** a complete new service with no saved draft, **When** the Coach publishes and confirms, **Then** exactly one
   service exists, in Published status, with the reviewed information.
4. **Given** a complete Draft, **When** the Coach publishes and confirms, **Then** it becomes Published.
5. **Given** the confirmation, **When** the Coach cancels it, **Then** nothing changes.
6. **Given** missing or invalid mandatory information, **When** publication is attempted, **Then** it is refused, every
   problem is identified, the saved service is unchanged (or, if new, none is created), and the input is kept.
7. **Given** a learning area the Coach no longer declares, **When** publication is attempted, **Then** it is refused with
   an explanation of how to resolve it.
8. **Given** a repeated or simultaneous publish request for a new service, **When** both are processed, **Then** exactly
   one service exists.
9. **Given** a successful publication, **When** the confirmation is shown, **Then** it says the service is published and
   that Learners cannot find or book it yet.
10. **Given** a Coach whose identity is not verified, **When** they meet every publication requirement, **Then**
    publication succeeds and nothing suggests that paid bookings are allowed.
11. **Given** a Paused Coach, **When** they try to publish, including by direct request, **Then** it is refused with the
    reason, and saving a draft still works.
12. **Given** an incomplete draft, **When** it is previewed, **Then** missing information is marked as missing and no
    placeholder value is invented.
13. **Given** a Draft or Unpublished service with changes in the editor, **When** the Coach publishes or republishes and
    confirms, **Then** the changes and the Published status are saved together.
14. **Given** scenario 13, **When** any part of the operation fails, **Then** the previous information and status are both
    unchanged, and the editor keeps the input and explains the failure.

---

### User Story 3 - Edit services safely (Priority: P1)

A Coach updates a service. Changes to a Published service take effect at once, and only if the result is still valid.

**Why this priority**: Incorrect or lost edits to a published price or format would damage trust and later bookings.

**Independent Test**: Edit a Published service validly, then invalidly, then from two browser tabs.

**Acceptance Scenarios**:

1. **Given** a Published service, **When** the Coach saves valid changes, **Then** they take effect immediately and the
   service stays Published.
2. **Given** a Published service, **When** a save contains one invalid value among valid ones, **Then** nothing changes
   and the previous version remains.
3. **Given** a Published service, **When** the Coach removes mandatory information and saves, **Then** the save is
   refused, with the option to unpublish first explained.
4. **Given** an Unpublished service, **When** the Coach saves incomplete but otherwise valid information, **Then** it is
   saved and the status is unchanged.
5. **Given** the same service open in two tabs, **When** the older tab saves after the newer one, **Then** the older save
   is refused, the newer information is preserved, and the Coach keeps their input and can load the newer version.
6. **Given** unsaved changes, **When** the Coach cancels or navigates inside the application, **Then** they must confirm
   discarding; without unsaved changes no confirmation appears.
7. **Given** unsaved changes, **When** the Coach reloads, closes the tab or uses browser Back or Forward, **Then** the
   existing best-effort protection applies (F002 FR-108), and the last saved version is intact whether or not a warning
   appeared.
8. **Given** a failed save (validation, connection or server), **When** the error is shown, **Then** the input is kept
   and the Coach can retry.
9. **Given** a successful save, **When** the Coach leaves, **Then** no unsaved-changes prompt appears.
10. **Given** a preview of unsaved changes to a Published service, **When** the saved service is viewed elsewhere,
    **Then** it still shows the last saved version.
11. **Given** a Paused, otherwise eligible Coach, **When** they save valid changes to a Published service, **Then** they
    are saved and the service stays Published but not marketplace-ready.
12. **Given** a saved Face-to-face service with a location, **When** the Coach changes it to Online and the save
    succeeds, **Then** the location is removed, and choosing Face-to-face or Both again needs a valid location before
    publication.
13. **Given** the same change, **When** it is only previewed, cancelled, or fails to save, **Then** the saved format and
    location are unchanged.

---

### User Story 4 - Unpublish, republish and archive (Priority: P2)

A Coach withdraws a service, brings it back later, or retires it permanently.

**Why this priority**: Coaches need control over what they offer, but only after services can be published.

**Independent Test**: Take one service through every permitted transition and attempt every prohibited one.

**Acceptance Scenarios**:

1. **Given** a Published service, **When** the Coach confirms unpublishing, **Then** it becomes Unpublished and keeps its
   information.
2. **Given** a complete Unpublished service, **When** the Coach confirms republishing, **Then** every publication
   requirement is evaluated again and it becomes Published.
3. **Given** an Unpublished service that no longer meets a requirement, **When** republishing is attempted, **Then** it
   is refused and stays Unpublished.
4. **Given** a Draft or Unpublished service, **When** the Coach confirms archiving, **Then** it becomes Archived; the
   confirmation states that this cannot be undone.
5. **Given** a Published service, **When** archiving is attempted, **Then** it is refused, with an explanation that it
   must be unpublished first.
6. **Given** an Archived service, **When** any edit or status change is attempted, including by direct request, **Then**
   it is refused; the Coach can still open its read-only preview.
7. **Given** any transition not listed in FR-029, **When** it is requested, **Then** it is refused and nothing changes.
8. **Given** a Paused, otherwise eligible Coach, **When** they unpublish or archive, **Then** it succeeds where the
   transition is permitted; republishing is refused.
9. **Given** a repeated request for a transition that already succeeded, **When** it is processed, **Then** the status
   stays as it is and no other effect occurs.
10. **Given** a Published service with an outdated reference or a service restriction, **When** an authorized Coach
    unpublishes it, **Then** it succeeds without the information being corrected first.
11. **Given** a Draft or Unpublished service that is incomplete, has an outdated reference or is restricted, **When** an
    authorized Coach archives it, **Then** it succeeds.

---

### User Story 5 - Manage a list of services (Priority: P2)

A Coach finds any of their services and understands its real state at a glance.

**Why this priority**: Needed once a Coach has several services; the MVP works with a short list.

**Independent Test**: With enough services to fill several pages across all statuses, search, filter and page through
them.

**Acceptance Scenarios**:

1. **Given** services in every status, **When** My Services opens, **Then** All shows the Coach's own services except
   Archived ones, most recently updated first.
2. **Given** a status filter, **When** Archived is chosen, **Then** only Archived services are listed.
3. **Given** a title search, **When** part of a title is entered in any letter case, **Then** only matching services in
   the current filter are listed.
4. **Given** no match, **When** results are shown, **Then** the empty result is distinct from having no services and
   offers a way to clear the search.
5. **Given** services in several statuses, **When** counts are shown, **Then** each equals the number of saved services in
   that status.
6. **Given** services updated at the same moment, **When** the Coach pages through the list, **Then** none is repeated or
   skipped while the data is unchanged.
7. **Given** a loading failure, **When** the list cannot be read, **Then** an error with a retry is shown, never an empty
   list or a zero count.
8. **Given** a Published service that is not marketplace-ready, **When** it is listed, **Then** its status and the reason
   it is unavailable are shown separately.
9. **Given** any search, filter or page, **When** it changes, **Then** the status counts stay the same, and the number
   of matching results is shown separately.

---

### User Story 6 - Account and Coach state always take precedence (Priority: P1)

Whatever a service's status says, a Coach who may not participate cannot offer services, and nobody can reach another
Coach's services.

**Why this priority**: These are the authorization and safety rules of the marketplace.

**Independent Test**: Attempt every operation in every account and Coach state, as the owner and as another account,
through the interface and by direct request.

**Acceptance Scenarios**:

1. **Given** a Coach with a Published service, **When** they pause, deactivate, are suspended or lose eligibility,
   **Then** the stored status is unchanged and the service stops being marketplace-ready.
2. **Given** that Coach's participation becomes Active and eligible again, **When** all other conditions hold, **Then**
   the Published service is marketplace-ready again, and Draft, Unpublished and Archived services are unchanged.
3. **Given** a Deactivated, Suspended or ineligible Coach whose account is active, **When** they open My Services,
   **Then** they can read their saved services with an explanation, and every change is refused.
4. **Given** a user without a Coach profile, **When** they request any service page or operation, **Then** no service
   information is returned and no change is made.
5. **Given** another Coach's service, **When** an account tries to view, preview, edit or change it, **Then** the
   response is the same as for a service that does not exist.
6. **Given** a guest or an account that is no longer active, **When** any service operation is requested, **Then** it is
   refused under the existing account rules.
7. **Given** a Published service, **When** the Coach removes its learning area from their profile, **Then** the service
   stays Published, stops being marketplace-ready, and My Services explains why and how to resolve it.
8. **Given** scenario 7, **When** the Coach declares the area again, or saves the service with a declared area and
   otherwise valid information, **Then** the inconsistency is cleared, and the service is marketplace-ready again if
   every other condition holds, without republishing.
9. **Given** an open editor, **When** the Coach is suspended and then saves, **Then** the save is refused and the saved
   service is unchanged.
10. **Given** a request that also sends an owner, a status, a restriction or another protected value, **When** it is
    processed, **Then** those values have no effect.
11. **Given** a locally activated, eligible Coach whose service is Published and meets every service-level condition,
    **When** its state is evaluated, **Then** it is Published and marketplace-ready but **not discoverable**, and no
    Learner or guest can reach it.
12. **Given** a Coach activated through either local pathway, **When** they publish, **Then** their activation basis,
    production eligibility, verification statuses and paid booking eligibility are unchanged.
13. **Given** a Draft or Unpublished service with an outdated learning area or location, **When** the Coach changes
    something else and saves, **Then** the save succeeds with a warning that says how to correct it, and publishing is
    refused until it is corrected.
14. **Given** a Published service with an outdated learning area or location, **When** the Coach saves other changes
    without correcting it, **Then** the save is refused, nothing changes, and the ways to correct it are explained.
15. **Given** any service, **When** the Coach newly selects an undeclared learning area or an unsupported location,
    including one the service used to have, **Then** the save is refused.
16. **Given** a Published service whose location is no longer supported, **When** its state is evaluated, **Then** it
    stays Published but is not marketplace-ready, until the Coach saves a supported location or changes it to Online.
17. **Given** a saved city or province that has only been renamed or given a new reference identifier, **When** the
    service is evaluated, **Then** it is not treated as outdated.

---

### User Story 7 - Restrict an individual service (Priority: P1)

BrightPath can represent and enforce a restriction on one service without affecting the Coach's other services.

**Why this priority**: Restriction enforcement is a safeguard on publication itself, so it cannot follow later. No
operational tool is delivered here; controlled test mechanisms establish the restriction.

**Independent Test**: Apply a restriction through an isolated test mechanism, edit, unpublish and archive the service,
attempt to bypass the restriction, check the evidence, then lift it.

**Acceptance Scenarios**:

1. **Given** a restricted Published service, **When** its state is evaluated, **Then** it is not marketplace-ready, its
   stored status is still Published, and the Coach's other services are unaffected.
2. **Given** a restricted Draft or Unpublished service, **When** publishing or republishing is attempted, **Then** it is
   refused.
3. **Given** a restricted service, **When** the Coach performs any operation, **Then** the restriction still applies
   afterwards.
4. **Given** a restricted service without a Coach-facing explanation, **When** the Coach views it, **Then** they see the
   generic restriction notice only.
5. **Given** a restriction is lifted, **When** the service is evaluated again, **Then** its stored status is unchanged
   and all other conditions apply normally.
6. **Given** a restriction and a publish request at the same time, **When** both are processed, **Then** the service is
   never both restricted and marketplace-ready.
7. **Given** a restricted Published service and an Active or Paused eligible Coach, **When** they save valid changes,
   **Then** the changes are saved, the service stays Published and restricted, and the evidence still shows the
   information that was restricted.
8. **Given** a restricted Published service, **When** the Coach unpublishes and then archives it, **Then** both succeed
   under the ordinary rules, and the restriction, its records and its evidence are preserved.
9. **Given** a restricted service whose content the Coach has corrected, **When** they try to republish it, **Then** it is
   refused until an authorized administrative operation lifts the restriction.
10. **Given** a restricted service of a Deactivated, Suspended or ineligible Coach, **When** they try to edit, unpublish
    or archive it, **Then** it is refused, as for any of their services.
11. **Given** internal reasons, records and evidence exist, **When** the Coach uses any page, preview, list, save or
    refused action, **Then** nothing reveals them, or that evidence exists.
12. **Given** an edit and a restriction at the same time, **When** both are processed, **Then** the evidence matches the
    saved information to which the restriction was applied.
13. **Given** a restricted service with an explanation authorized for the Coach, **When** the Coach views it, **Then**
    they see that explanation with the generic notice, and nothing internal.
14. **Given** a restricted service, **When** a service request also sends a restriction or explanation value, **Then**
    the restriction and its explanation are unchanged.

---

### User Story 8 - Real services alongside isolated prototypes (Priority: P1)

Service management is real in every environment where a Coach is eligible, and the remaining prototypes stay fictional
and development-only.

**Why this priority**: Mixing real and simulated data would mislead users or leak information.

**Independent Test**: Use My Services with the prototype setting off and on, and check each remaining prototype route.

**Acceptance Scenarios**:

1. **Given** the prototype setting is off, **When** a Coach uses My Services and the Dashboard's Create a Service action,
   **Then** both work with real saved services.
2. **Given** the prototype setting is on, **When** a Coach uses My Services, **Then** it shows the same real services and
   no fictional ones.
3. **Given** the prototype setting is on, **When** any remaining prototype is opened, **Then** it shows only fictional
   data and makes no request for real services.
4. **Given** the setting is off or the build is for production, **When** a remaining prototype route is opened, **Then**
   its functionality is not available.
5. **Given** a converted service route, **When** the service does not exist or is not the Coach's, **Then** the page says
   it was not found, with an accurate title and no prototype wording.

---

### User Story 9 - See real service progress on the Coach Dashboard (Priority: P2)

The Coach Dashboard shows how many services are published and whether the Coach has started their first one.

**Why this priority**: It keeps the Dashboard honest once services exist, but the core journeys work without it.

**Independent Test**: Move services through each status and compare the Dashboard with the saved services.

**Acceptance Scenarios**:

1. **Given** two Published, one Draft, one Unpublished and one Archived service, **When** the Dashboard opens, **Then**
   Published Services shows 2.
2. **Given** no Published service, **When** the Dashboard opens, **Then** Published Services shows an actual 0.
3. **Given** a Published service that is restricted, or whose Coach is Paused, **When** the Dashboard opens, **Then** it
   is still counted, and nothing says that Learners can find or book it.
4. **Given** the figure is loading or cannot be loaded, **When** the Dashboard is shown, **Then** no number appears, and a
   failure is shown as a failure.
5. **Given** a Coach with one Draft and nothing else, **When** they view the checklist, **Then** Create your first service
   is complete. The same holds for one Published or one Unpublished service.
6. **Given** a Coach with no services, or only Archived ones, **When** they view the checklist, **Then** the item is not
   complete, even if it was complete before.
7. **Given** an Active or Paused eligible Coach, **When** they use Create a Service, **Then** the real creation editor
   opens and nothing is created yet.
8. **Given** the Dashboard, **When** it is viewed, **Then** Upcoming Sessions, Booking Requests, Total Earnings, Verify
   identity and Set availability still show Coming soon.
9. **Given** a Coach state that has no Dashboard today (Deactivated, Suspended, ineligible), **When** the figure or
   checklist is requested directly, **Then** the existing refusal applies and no count is returned.

---

### Edge Cases

- **Simultaneous operations on one service** (save, publish, unpublish, archive): the result is always one permitted
  state with complete information; the losing request is refused as outdated.
- **Publishing something that changed elsewhere**: refused, so a Coach never publishes information they did not review.
- **Archived in another tab while being edited**: the save is refused and the Coach is told the service is now read-only.
- **Learning area removed while a save or publish is processed**: the area is checked against the profile at the moment
  the change is committed.
- **Session expiry while editing**: existing session behaviour applies; unsaved input is discarded, saved information is
  intact (F002 FR-108).
- **Both references outdated at once**: both are flagged, and a Published service can be saved only when the save
  corrects both.
- **Markup, emoji or very long words** in text: stored and shown as plain text, without breaking the layout.
- **Prices**: ₱1 and ₱100,000 are accepted; ₱0.99, ₱100,000.01, negative and non-numeric values are refused, never
  rounded.
- **Page beyond the last** after services are archived: the Coach is returned to valid results.
- **Account with an unfinished onboarding draft**: treated as having no Coach profile.
- **Restriction applied again after being lifted**: each application keeps its own evidence.
- **All services archived**: the Dashboard figure is 0 and the checklist item is no longer complete.

## Requirements *(mandatory)*

### Functional Requirements

#### A. Service and ownership (D-SERVICE.1, .3, .4, .5)

- **FR-001**: A service MUST be an independent learning offering belonging to exactly one Coach profile. It MUST NOT
  represent a booking, schedule or payment.
- **FR-002**: A Coach MAY own any number of services. There MUST be no product-level maximum, subscription limit or paid
  tier. Duplicate titles MUST be allowed. Abuse is controlled by rate limits (SPR-006) and pagination (FR-051).
- **FR-003**: The backend MUST enforce authentication, ownership, account status, Coach state and lifecycle rules for
  every read and change, at the time of the operation. Hiding an action in the interface is never the enforcement.
- **FR-004**: A service's owner MUST be set by the system at creation and MUST NOT change.
- **FR-005**: Coach profile information (name, headline, photo) MUST come from the Coach profile and MUST NOT need to be
  re-entered or copied per service.

#### B. Who may do what (D-SERVICE.2, .18)

- **FR-006**: The backend MUST enforce this matrix. Precedence is the existing one: account status, Coach restriction,
  eligibility, participation status (F002 FR-079). Service rules apply after it.

  | Capability | Active, eligible | Paused, eligible | Deactivated | Suspended | Not eligible (I-1) | No Coach profile | Account inactive |
  |---|---|---|---|---|---|---|---|
  | List and view own services, saved preview | Yes | Yes | Read-only | Read-only | Read-only | No | No |
  | Create, edit, editor preview | Yes | Yes | No | No | No | No | No |
  | Publish, republish | Yes | No | No | No | No | No | No |
  | Unpublish, archive | Yes | Yes | No | No | No | No | No |

  Lifecycle rules (FR-029) and service restrictions (section F) limit these further and never add a permission.
  Read-only access applies only where the existing rules already allow the Coach to read their own saved professional
  profile (F002 FR-079, FR-102).
- **FR-007**: When an action is unavailable, the interface MUST explain why in plain language, without implying it will
  become available automatically. Explanations for Suspended Coaches MUST follow F002 FR-090.
- **FR-008**: Publication MUST NOT authorize paid bookings. Identity verification remains mandatory before participation
  in paid bookings and MUST NOT be required to create, edit, preview, publish or, later, discover a service.

#### C. Service information (D-SERVICE.6 to .12)

- **FR-009**: Service information MUST follow these rules, enforced by the backend and mirrored by the interface.
  Lengths are counted after trimming, and a value of only spaces counts as empty (F002 FR-021). Displayed capitalization
  is kept:

  | Item | Rule | Needed to publish |
  |---|---|---|
  | Title | 5–80 characters | Yes (also needed for any save) |
  | Learning area | Exactly one of the six supported areas (F002 FR-017), declared by the Coach | Yes |
  | Description | 40–2,000 characters | Yes |
  | Skills or topics | 1–8 entries, each 2–50 characters, unique ignoring case | Yes |
  | Experience level | Beginner, Intermediate, Advanced or All Levels | Yes |
  | Learning outcomes | 1–5 entries, each 5–200 characters | Yes |
  | Prerequisites and preparation | Up to 1,000 characters | No |
  | Delivery format | Online, Face-to-face or Both | Yes |
  | Location | Supported Philippine city or municipality with its province or equivalent area | Only for Face-to-face or Both |
  | Session duration | 30, 45, 60, 90 or 120 minutes | Yes |
  | Price | ₱1 to ₱100,000 per session, at most two decimals | Yes |

- **FR-010**: Service skills MAY differ from the Coach profile's skills.
- **FR-011**: Learning outcomes MUST be presented as intended objectives, not guaranteed results.
- **FR-012**: An Online service MUST NOT require a location. Saving a change to Online MUST remove the saved location; a
  failed save, a cancelled edit or a preview MUST NOT. For other formats only the city or municipality and its province
  or equivalent area are recorded, and the pair MUST match the reference data. The interface MUST NOT ask for a street
  address or exact meeting place, and MUST tell Coaches not to include one in text fields.
- **FR-013**: Every service is for individual, one-on-one sessions with one fixed duration. The interface MUST state
  this and MUST NOT offer group, recurring or package options.
- **FR-014**: Each service MUST have one listed base price, in Philippine pesos, per session, set by the Coach. Amounts
  MUST be stored, compared and returned exactly; values with more than two decimals MUST be refused, not rounded.
- **FR-015**: The interface MUST NOT present the listed price as the Coach's earnings, or show commissions, fees,
  discounts, negotiation or free options.
- **FR-016**: User-provided text MUST always be shown as plain text and never interpreted (F002 FR-025).
- **FR-017**: Saving a Draft or Unpublished service MUST distinguish the validity of supplied values from completeness for
  publication (I-2, OA-1). The same rules apply to both statuses:

  | Item | May be absent | When supplied |
  |---|---|---|
  | Title | No | 5–80 characters |
  | Description | Yes | At most 2,000 characters; may be under 40 |
  | Learning area | Yes | A supported area declared by the Coach, or an unchanged outdated reference (FR-067) |
  | Skills; outcomes | Yes (0 entries) | At most 8 and 5 entries; each entry within its FR-009 limits |
  | Level, format, duration | Yes | An approved value |
  | Price | Yes | A valid amount under FR-009 |
  | Location | Yes, or province or equivalent area only | Supported values that belong together, or an unchanged outdated reference (FR-067) |
  | Prerequisites and preparation | Yes | At most 1,000 characters |

  An invalid supplied value MUST never be saved because the service is a Draft or Unpublished.
- **FR-067**: An **outdated reference** is a learning area or location that was valid when it was saved to the service
  and is no longer declared by the Coach, or no longer supported by the location reference. One rule applies to both:

  | Situation | Rule |
  |---|---|
  | Newly selecting an undeclared area or unsupported location | Refused in every status |
  | Viewing and private preview | Allowed, with the problem flagged |
  | Saving a Draft or Unpublished service with the reference unchanged | Allowed, with a warning |
  | Saving a Published service | Allowed only if the result has no outdated reference and is publication-complete |
  | Publishing or republishing | Refused until corrected |
  | Unpublishing, and archiving where FR-029 permits | Allowed |
  | Marketplace-ready | No, until corrected |

  The stored status MUST NOT change, and the service MUST NOT be deleted, unpublished or archived because of it. The Coach
  MUST be told what is wrong and how to correct it: declare the area again or choose a declared one; choose a supported
  location or change to Online. A place that has only been renamed or given a new identifier MUST NOT be treated as
  outdated. This rule never adds a permission that FR-006 refuses.

#### D. Saving and editing (D-SERVICE.13, .15, .19, .24, .25)

- **FR-018**: Opening the creation editor MUST NOT create a record. The first record is created only by an explicit Save
  Draft or Publish.
- **FR-019**: Saved services MUST survive navigation, refresh and later sessions, on any device.
- **FR-020**: Saving MUST be explicit: Save Draft for new and Draft services, Save Changes for Published and Unpublished
  ones. There MUST be no autosave and no browser storage of service input.
- **FR-021**: Every save MUST be all-or-nothing. A refused or failed save MUST leave the last saved version unchanged.
- **FR-022**: A save of a Published service MUST be refused unless the result is publication-complete, including the
  correction of any outdated reference (FR-067). When accepted, it takes effect immediately and MUST NOT change the
  status or bypass any restriction. There MUST be no parallel draft of a Published service and no revision approval.
- **FR-023**: A save or lifecycle action based on outdated information MUST be refused without overwriting anything. The
  Coach MUST be told that the service changed elsewhere, keep their unsaved input, and be able to load the newer version.
- **FR-024**: A repeated or simultaneous submission of the same creation MUST produce at most one service and never a
  partial one. Deliberately creating a similar service MUST remain possible.
- **FR-025**: Unsaved changes MUST be protected as in F002 FR-108. Cancelling and in-application navigation MUST ask for
  confirmation. Reload, tab or window closure and browser Back and Forward MUST have the best-effort protection the
  browser supports, with the limits F002 FR-108 accepts; saved information is never affected. Mandatory security
  redirects are never blocked. The Coach MUST be able at least to stay or to discard.
- **FR-026**: Failed saves MUST keep the entered information and allow a retry. A successful save MUST clear the
  unsaved-changes state.
- **FR-027**: Changes to a service MUST NOT be described as changing terms already agreed with a Learner. Preserving
  agreed terms belongs to Feature 007; this feature introduces no booking records or snapshots.

#### E. Lifecycle and publication (D-SERVICE.14, .16, .20, .21)

- **FR-028**: Every service MUST have exactly one status: Draft, Published, Unpublished or Archived. There MUST be no
  approval, review or rejection status.
- **FR-029**: Only these transitions are permitted; every other MUST be refused:

  | From | To | Action |
  |---|---|---|
  | (new) | Draft | Save Draft |
  | (new) | Published | Publish without an earlier draft (FR-032) |
  | Draft | Published | Publish |
  | Draft | Archived | Archive |
  | Published | Unpublished | Unpublish |
  | Unpublished | Published | Republish |
  | Unpublished | Archived | Archive |

- **FR-030**: Publishing and republishing MUST happen only through an explicit, confirmed Coach action. No other event
  may publish a service.
- **FR-031**: At publication and republication the backend MUST verify all of these together:
  - an authenticated account in good standing;
  - an Active Coach profile with current Coach eligibility, including the email rule of the pathway that applies to that
    Coach (F003 FR-049);
  - ownership;
  - a publication-complete service (FR-009), with no outdated reference (FR-067);
  - no applicable Coach or service restriction;
  - current information (FR-023).
- **FR-032**: Publishing from the editor MUST save the submitted information and set the Published status as one operation
  (I-4). This covers a new service, a Draft with changes and an Unpublished service with changes. If any part fails, no
  new service remains, an existing service keeps both its previous information and its status, and the editor keeps the
  input and explains the failure. FR-023 and FR-024 apply to repeated and simultaneous requests.
- **FR-033**: A refused publication MUST identify every unmet requirement the Coach can act on, linked to the relevant
  section or field, and disclose no confidential restriction information.
- **FR-034**: Unpublishing MUST keep the service and its information, and make it unavailable for future discovery and new
  bookings. It MUST NOT by itself affect existing booking obligations.
- **FR-035**: Archiving MUST be available only for Draft and Unpublished services. Archived is final: read-only, never
  edited, restored or republished. Unpublishing and archiving MUST NOT be refused because the service is incomplete, has
  an outdated reference or is restricted.
- **FR-036**: There MUST be no Coach-initiated permanent deletion. This does not authorize indefinite retention or
  override legal erasure obligations (SPR-008).
- **FR-037**: The interface MUST require confirmation, stating the consequences, for Publish, Republish, Unpublish,
  Archive and discarding unsaved changes. Saving and previewing MUST NOT require confirmation.
- **FR-038**: Repeating a completed lifecycle request MUST NOT change the outcome or produce another effect.

#### F. Availability and restrictions (D-SERVICE.5, .7, .17, .18, .22, .31)

- **FR-039**: Status, discoverability and bookability MUST be separate. Discoverability MUST be derived when needed and
  never stored as, or inferred only from, the status.
- **FR-040**: Changes to the account, Coach participation, eligibility, Coach restriction or declared learning areas MUST
  NOT change any stored service status, and MUST NOT cancel obligations.
- **FR-041**: A service MUST be marketplace-ready only while all of these hold:
  - its status is Published;
  - it is publication-complete, with no outdated reference;
  - no service restriction applies;
  - the account is active, no Coach restriction applies, the Coach is eligible and participation is Active.

  When they hold again, it MUST become marketplace-ready again without a Coach action.
- **FR-042**: A service MUST be discoverable only if it is marketplace-ready **and** its Coach satisfies production
  eligibility. Because production eligibility fails closed (F002 FR-104, F003 FR-032) and local pathways cannot grant
  discovery, no service is discoverable in Feature 004. The evaluation MUST be available to later features; no public
  or Learner-facing access to services may be added.
- **FR-043**: The system MUST represent a restriction on an individual service, separate from its status and from Coach
  restrictions. Each application and lifting MUST be recorded privately with the service, action, time, actor category
  and reason category, reusing the F002 foundations where appropriate.
- **FR-044**: A restricted service MUST NOT be marketplace-ready, published or republished. No Coach action may remove,
  weaken, override or avoid the restriction, and correcting the service MUST NOT lift it. Lifting it MUST leave the status
  unchanged.
- **FR-045**: Only authorized administrative operations may apply or lift a service restriction, or set its Coach-facing
  explanation. As in F002 FR-106, this feature MUST NOT provide an administrative screen, operational endpoint or
  command. Restricted states are established only through isolated test mechanisms.
- **FR-046**: While a service restriction applies, a Coach whom FR-006 allows to do so MUST be able to view and preview
  the service, edit it, unpublish it when Published, and archive it when Draft or Unpublished, under the ordinary
  validation and lifecycle rules. A service restriction MUST NOT grant anything those rules refuse.
- **FR-047**: The Coach MUST see a generic notice that a restricted service is unavailable. Internal reasons,
  categories, notes, actors, reporter identities, investigation details, detection signals, records and evidence MUST be
  excluded from every Coach-facing response, including errors.
- **FR-068**: A service restriction MUST support an optional explanation that is explicitly authorized for the Coach and
  kept separate from internal reasons and evidence. When present, it MUST be shown with the generic notice, as plain
  text, to help the Coach correct the service; when absent, only the generic notice is shown. Internal text MUST NOT be
  shown by default or as a substitute. Coaches MUST NOT be able to change it. The rules for Coach restrictions (F002
  FR-090) are unchanged.
- **FR-065**: Applying a service restriction MUST preserve private evidence sufficient to show the service information
  that justified it, at least as saved when the restriction was applied. The evidence, the restriction and its records
  MUST survive later edits, unpublishing, archiving and lifting, subject to SPR-010. This MUST NOT become a general
  revision history or a case management system. The mechanism is decided in planning.

#### G. My Services and preview (D-SERVICE.23, .26, .27)

- **FR-048**: My Services MUST use the existing locations: `/coach/services`, `/coach/services/new`,
  `/coach/services/[id]` and `/coach/services/[id]/edit`. The My Services navigation item and the Dashboard's Create a
  Service action MUST be real and follow the Coach's permitted capabilities.
- **FR-049**: The list MUST show only the Coach's own services, with title search (any letter case, part of a title) and
  a status filter: All (excluding Archived), Draft, Published, Unpublished, Archived.
- **FR-050**: Lifecycle status counts MUST come from saved data and cover all of the Coach's services, whatever the
  search, filter or page. The number of results matching the current search and filter MUST be distinguished from them.
  While loading or after a failure, no number MUST appear.
- **FR-051**: The backend MUST order results by most recent update with a fixed tie-break, and return them in pages.
- **FR-052**: Each listed service MUST show its status and, separately, whether it is currently available and why not. The
  wording MUST NOT claim that Learners can find or book it.
- **FR-053**: Two private previews MUST exist and be clearly labelled: the **editor preview** (current unsaved input) and
  the **saved preview** (last saved version). Neither may save or publish anything.
- **FR-054**: Previews MUST show the actual service information and the Coach's professional name, headline and photo,
  mark missing items honestly, and contain no private account information (for example the email address), sample
  ratings, badges or working booking action. The Coach's name follows the existing Coach profile presentation.
- **FR-055**: Only the owner may open a preview. It MUST NOT be shareable or indexed.
- **FR-056**: The Dashboard figure Active Services MUST be renamed **Published Services** and show the number of the
  Coach's services whose stored status is Published, including an actual 0. It MUST include Published services that are
  currently unavailable, and exclude every other status. It MUST NOT be presented as discoverable, available or bookable
  services, and MUST NOT show a number while loading or after a failure. Existing Dashboard access rules apply.
- **FR-066**: The readiness checklist item for the first service MUST be complete exactly while the Coach owns at least
  one Draft, Published or Unpublished service, as confirmed by the backend from saved data. It MUST stop being complete
  when every service is Archived. All other Dashboard figures and checklist items, and the Dashboard design, MUST stay
  unchanged. No service analytics are added.
- **FR-057**: Loading, empty, no-result, error with retry, saving, success and refusal states MUST be shown accurately
  from backend-confirmed results.

#### H. Editor, design and accessibility (D-SERVICE.24, .25, .28)

- **FR-058**: One editor MUST serve creation and editing, with the four sections Basic information, Learning experience,
  Session details and Pricing, and with Save, Preview, Cancel and, where permitted, Publish or Republish.
- **FR-059**: The interface MUST follow `DESIGN.md`, reuse existing components and the accepted prototype layout, and add
  no major design dependency.
- **FR-060**: All pages MUST work on mobile, tablet and desktop widths without horizontal scrolling of the page.
- **FR-061**: All pages MUST target WCAG 2.2 AA: keyboard operation, visible focus, labelled fields, errors linked to
  their fields and announced, managed focus in dialogs and after actions, status not conveyed by colour alone, and
  reduced-motion support. Full conformance MUST NOT be claimed from automated checks alone.

#### I. Prototype replacement (D-SERVICE.29)

- **FR-062**: Fictional services, simulated actions and temporary state MUST be removed from the service management
  routes. Those routes MUST NOT depend on the prototype setting.
- **FR-063**: The remaining prototypes (Discover, public Coach profile, booking request, Learner bookings, Coach bookings)
  MUST stay development-only, behind their setting, with fictional data. They MUST NOT read real services or personal
  information, and MUST NOT be available in production builds.
- **FR-064**: Converted routes MUST have accurate titles and an honest not-found result (the applicable part of IR-03).

### Security and Privacy Requirements *(mandatory — Constitution Principle IV)*

- **SPR-001**: Services, drafts, previews, searches and counts MUST be accessible only to the owning Coach. A request for
  another Coach's service MUST be indistinguishable from one for a service that does not exist.
- **SPR-002**: All input MUST be treated as untrusted and validated by the backend. Owner, status, restriction,
  timestamps and derived availability MUST NOT be settable through service information.
- **SPR-003**: Authorization MUST use the current backend state at the time each change is committed, never
  client-held state. A restriction or loss of eligibility committed first MUST win over a later or simultaneous change.
- **SPR-004**: State-changing operations MUST use the existing session, request-forgery and no-store protections.
- **SPR-005**: Restriction, audit and evidence records MUST be available only to authorized internal mechanisms. Only
  the notice and an explanation explicitly authorized for the Coach (FR-068) may reach the Coach.
- **SPR-006**: Service changes, lists and searches MUST be rate-limited consistently with existing conventions, without
  blocking ordinary use. Limits are set in planning.
- **SPR-007**: Logs and errors MUST NOT contain service text, restriction reasons or unnecessary personal information.
- **SPR-008**: Only the information in FR-009 is collected from the Coach, to describe a service. Location is limited to
  the city or municipality level. Retention, erasure and data subject rights (RA 10173) remain unresolved for services
  as for Coach profiles (F002 UD-7); technical implementation does not establish legal compliance.
- **SPR-009**: Local activation settings, activation basis and production eligibility rules MUST be unchanged. No service
  operation may activate a Coach, convert an activation basis, promote local evidence into production verification
  evidence, or mark anything as verified. No development discovery bypass may be added.
- **SPR-010**: Restriction evidence MUST be limited to what is needed to justify the restriction, protected as restriction
  records are (SPR-005), and kept out of logs. Coach operations MUST NOT change or remove it. Preserving it does not
  authorize indefinite retention: it stays subject to approved retention rules, privacy law and authorized erasure.

### Testing Requirements *(mandatory — Constitution Principle V)*

Risk: high (authorization, lifecycle, concurrency). Test-first applies to ownership, the capability matrix, transitions,
publication, restrictions, exact prices and concurrency. Tests use isolated databases and fictional accounts, and existing
tests MUST NOT be weakened.

- **TR-001**: Every FR-009 limit at, just below and just above its boundary, for each save and publish case in FR-017,
  including trimmed lengths, spaces only, case-insensitive skill duplicates, unsupported values, location by format,
  removal of the location only on a successful change to Online, and exact price handling.
- **TR-002**: Every cell of the FR-006 matrix, by direct request, plus unauthenticated requests.
- **TR-003**: Every pair of statuses: each permitted transition succeeds; each other is refused and changes nothing.
- **TR-004**: Publication: each FR-031 condition failing alone, all passing, direct creation, and unchanged state after
  each failure. Combined save and publish is covered for new, Draft and Unpublished services. Both local pathways are
  covered, including a fictional account without a verified email.
- **TR-005**: Ownership: cross-account reads, previews and changes, with responses identical to not found; protected
  values ignored or refused.
- **TR-006**: Atomicity and stale edits: refused saves leave the last version; outdated saves and lifecycle actions are
  refused; a current one succeeds.
- **TR-007**: Concurrency, using isolated MySQL integration tests where behaviour depends on the database: duplicate
  creation; save against publish, unpublish and archive; publish against restriction, suspension, pause and learning area
  removal; edit against restriction, with matching evidence.
- **TR-008**: Availability: each FR-041 condition lost and restored, status unchanged throughout; never discoverable for
  locally activated Coaches or outside the local environment. Status, service-level conditions, Coach discovery limits and
  the absence of public access are each checked separately.
- **TR-009**: Service restrictions: apply, lift and reapply; permitted edit, unpublish and archive; the same refused where
  FR-006 refuses them; bypass attempts through each Coach operation; evidence and records preserved after each; the notice
  with and without an authorized explanation, which Coaches cannot change; and no internal information in any response or
  log.
- **TR-010**: List: ownership, search, filters, ordering ties, page boundaries and changing data; status counts
  independent of search, filter and page, and separate from the number of matches.
- **TR-011**: Browser verification of US1 to US9 at mobile, tablet and desktop widths: keyboard use, focus, announcements,
  unsaved changes, failed and repeated saves, two-tab conflicts, both previews and reduced motion.
- **TR-012**: Prototype isolation with the setting off, on and in a production build, including evidence that remaining
  prototypes request no real service data.
- **TR-013**: Regression: existing Feature 001 to 003 backend, MySQL and browser suites pass. Assertions may change only
  for entries listed under "Supersession of Existing Entries", without weakening. The integrated suite needs IR-01
  resolved first.
- **TR-014**: Backend formatting, frontend lint, type check and production build pass. No frontend testing framework is
  introduced.
- **TR-015**: Manual screen-reader and forced-colours checks of the main journeys, with results reported accurately.
- **TR-016**: Dashboard: the figure and checklist item for every mix of statuses, including none and only Archived;
  restricted and Paused cases counted; refused for states without a Dashboard; loading and failure without a number;
  every other figure and item still Coming soon.
- **TR-017**: Outdated references: every FR-067 row, for learning areas and for locations, in each status; correction by
  each route; both at once; a renamed place; and unpublishing and archiving of incomplete, outdated and restricted
  services.

### Key Entities

- **Service**: a learning offering owned by one Coach profile, holding the FR-009 information, one status and its last
  update. Independent of the Coach's other services.
- **Coach profile** (existing, F002): owner of services; source of the Coach's identity, declared learning areas,
  participation status, restriction and eligibility.
- **Learning area** (existing, F002): the six supported values. A service has one.
- **Service location**: a supported Philippine city or municipality with its province or equivalent area.
- **Service restriction**: an administrative restriction on one service, independent of its status.
- **Service restriction record**: the private history of applying and lifting it.
- **Restriction evidence**: the private, limited record of the service information that justified a restriction.
- **Coach-facing explanation**: optional text of a service restriction, explicitly authorized for the Coach to read.
- **Service availability** (derived, not stored as a status): marketplace-ready and discoverable results with the
  Coach-visible reasons.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A Coach can create, preview and publish a complete service in one visit in under 10 minutes, measured with
  prepared content.
- **SC-002**: 100% of saved service information is present and unchanged after refresh and after signing in again.
- **SC-003**: In every tested failed, repeated or simultaneous submission, at most one service is created and no partial
  or unintended change is saved.
- **SC-004**: 100% of attempts to read or change another account's service are refused, with no difference from a
  service that does not exist.
- **SC-005**: Every combination of the capability matrix and every status pair behaves as specified, through the
  interface and by direct request.
- **SC-006**: 100% of outdated saves are refused, and the Coach's input is still present afterwards.
- **SC-007**: No service of a Coach who is Paused, Deactivated, Suspended or ineligible, no restricted service and no
  service with an outdated reference is ever marketplace-ready, and no stored status changes as a result of those
  conditions.
- **SC-008**: No service information is reachable by a Learner, a guest or a remaining prototype.
- **SC-009**: Every price from ₱1 to ₱100,000 with up to two decimals is shown exactly as saved.
- **SC-010**: With 200 services, a Coach can find one by title within 30 seconds, and paging shows each exactly once.
- **SC-011**: All journeys can be completed by keyboard alone and at mobile, tablet and desktop widths without horizontal
  page scrolling.
- **SC-012**: My Services shows no fictional service with the prototype setting off or on.
- **SC-013**: No screen states or implies that Learners can find or book a service, that identity is verified, or that
  the listed price equals earnings.
- **SC-014**: All applicable existing Feature 001 to 003 checks still pass.
- **SC-015**: The owner accepts the feature for development. This is not production approval.
- **SC-016**: After every permitted Coach operation on a restricted service, 100% of restrictions, explanations, records
  and evidence are intact, and no Coach-facing response contains any internal item.
- **SC-017**: The Published Services figure and first-service item match the saved services in 100% of tested cases, and
  never show a number that was not loaded.
- **SC-018**: In 100% of tested cases, a Coach with an outdated reference is told how to correct it, can correct it in
  one save, and is never prevented from unpublishing or archiving because of it.

## Assumptions

- "Supported Philippine city or municipality" means a current city or municipality in the chosen reference data
  (Dependencies). No location or administrative relationship may be invented.
- Page size, rate limits, exact copy and the technical approach to every rule are planning decisions.
- The prototype's limits differ in places (800-character description, whole-peso prices, free-text location, an "Active"
  label). The approved decisions replace them.
- Only fictional accounts and content are used in development and automated tests.

## Dependencies

- Features 001 to 003, as implemented on `dev`.
- **IR-01** (Mailpit blocked by Windows Smart App Control): must be resolved, without weakening Windows security, before
  Feature 004 acceptance. It does not block specification or planning. **Resolved for automated testing on 2026-12-30**: the
  owner approved a test mail catcher in place of Mailpit, and the complete mail journeys passed with it (research R14,
  verification.md). Windows still blocks Mailpit on the owner's workstation; that is a known limitation of that workstation and
  no longer blocks this feature.
- **IR-02** (browser check of prototype routes with the setting off): still open; TR-012 provides an opportunity to
  close it.
- **IR-03**: the converted routes are resolved here (FR-064); the remaining routes stay open until public release.
- [SOFT_LAUNCH.md](../../SOFT_LAUNCH.md): planning context only. Its dates do not relax any requirement.

- **Philippine location reference data** (planning dependency): none exists in the project. The Philippine Standard
  Geographic Code (PSGC) of the Philippine Statistics Authority is the recommended authoritative reference to evaluate.
  Planning assesses sources, stable identifiers, cities, municipalities, provinces and equivalent areas (including highly
  urbanized and independent component cities), licensing and redistribution, versioning and maintenance, and whether a
  versioned local copy is appropriate. It also decides how renamed places and changed identifiers keep their identity
  (FR-067). Nothing is selected or downloaded yet.

## Out of Scope

- Public discovery of real services; public Coach profiles.
- Availability calendars, booking requests, scheduling, agreed-terms snapshots, payments.
- Price negotiation, commissions, fees, discounts, free services, subscriptions.
- Identity verification workflow; full moderation or administrative interface, reports and appeals.
- Images and galleries, group sessions, packages, recurring sessions, custom durations.
- Ratings and reviews, service duplication, templates, restoration, permanent deletion, ownership transfer.
- Advanced sorting, bulk actions, exports, analytics; maps, GPS and radius search.
- Service revision history, moderation case management, other Dashboard changes, any development discovery bypass.
- Production release or any change to production eligibility.

## Unresolved Decisions and Production Prerequisites

All open items in the Feature 001, 002 and 003 closure records remain open and authoritative; nothing here satisfies
them. Feature 004 adds these, all **open**, before public release. They cover production policy and operations only: the
restriction foundation, evidence preservation and Coach-facing explanation (FR-043 to FR-047, FR-065, FR-068) are
Feature 004 requirements and are not deferred.

| # | Item |
|---|---|
| PR4-1 | Retention, erasure and data subject rights for services, restriction records and restriction evidence (with F002 UD-7, PR2-5) |
| PR4-2 | An authorized operational mechanism to apply and lift service restrictions, set Coach-facing explanations and review evidence (with F002 PR2-10) |
| PR4-3 | Approved content and marketplace rules for services, and the related legal terms (with F002 UD-3, PR2-3) |
| PR4-4 | Manual screen-reader and forced-colours checks repeated on the release candidate |
| PR4-5 | Remaining prototype routes unavailable, and IR-03 fully resolved, in the release build |

**For Feature 005**: locally activated Coaches can never be discoverable (FR-042). How discovery is demonstrated and
tested before production eligibility exists, with isolated test data, needs an owner decision there. This does not block
Feature 004.

## Supersession of Existing Entries

Recorded here for Feature 004 only; earlier files are not modified.

| Source | Existing entry | Feature 004 replacement |
|---|---|---|
| F002 FR-077 | Services is an honest placeholder; My Services shows Coming soon | Real My Services navigation and Create a Service action (FR-048). Bookings, availability, messages and earnings are unchanged |
| F002 FR-077, OD-4c, US6 scenario 8, TR-021 (Active Services clause only) | Active Services shows Coming soon, with no count | Published Services shows the real count, including 0 (FR-056, D-SERVICE.32). Upcoming Sessions, Booking Requests and Total Earnings are unchanged |
| F002 FR-069, US6 scenario 6, TR-010, Readiness Checklist entity (item 3 only) | "Create first coaching service" shows Coming soon and is never complete | Completed from saved services (FR-066, D-SERVICE.32). Items 1, 2 and 4 and the order are unchanged |
| F002 FR-079; F003 FR-052 | Capability matrix without service capabilities | Extended by FR-006. Existing cells are unchanged |
| F002 "Out of Scope" | Coaching service management excluded | Delivered here |
| F001 FR-045 (location clause) | No location collected | A service may hold a city or municipality (FR-012). Personal location remains excluded |

## Decision Traceability

| Decision | Requirements | Verification |
|---|---|---|
| D-SERVICE.1 Service definition | FR-001 | US1, TR-005 |
| D-SERVICE.2 Management eligibility | FR-006 to FR-008 | US6, TR-002, SC-005 |
| D-SERVICE.3 Multiple services | FR-002, FR-051, SPR-006 | US1-9, US5, TR-010 |
| D-SERVICE.4 Ownership | FR-003, FR-004, SPR-001 to SPR-003 | US6, TR-005, SC-004 |
| D-SERVICE.5 Profile relationship | FR-005, FR-039, FR-040 | US6, TR-008 |
| D-SERVICE.6 Basic information | FR-009, FR-016, FR-017 | US1, TR-001 |
| D-SERVICE.7 Learning areas and skills | FR-009, FR-010, FR-040, FR-041, FR-067 | US6-7, US6-8, US6-13 to US6-15, TR-008, TR-017 |
| D-SERVICE.8 Learning experience | FR-009, FR-011 | TR-001 |
| D-SERVICE.9 Formats and location | FR-009, FR-012, FR-067, SPR-008 | US3-12, US3-13, US6-16, US6-17, TR-001, TR-017 |
| D-SERVICE.10 Duration and type | FR-009, FR-013 | TR-001 |
| D-SERVICE.11 Pricing | FR-009, FR-014 | TR-001, SC-009 |
| D-SERVICE.12 Negotiation, monetization | FR-014, FR-015 | US2-10, SC-013 |
| D-SERVICE.13 Booking integrity | FR-027 | TR-011 (copy) |
| D-SERVICE.14 Statuses | FR-028, FR-029, FR-038 | US4, TR-003 |
| D-SERVICE.15 Draft persistence | FR-017 to FR-020 | US1, SC-002 |
| D-SERVICE.16 Publication eligibility | FR-008, FR-030 to FR-033, SPR-009 | US2, TR-004 |
| D-SERVICE.17 Separate concepts | FR-039, FR-041, FR-042 | US6-11, TR-008, SC-007 |
| D-SERVICE.18 Coach precedence | FR-006, FR-040, FR-041 | US6-1, US6-2, TR-008 |
| D-SERVICE.19 Editing published | FR-021 to FR-023 | US3, TR-006 |
| D-SERVICE.20 Unpublish, republish | FR-029, FR-031, FR-034 | US4, TR-003, TR-004 |
| D-SERVICE.21 Archive, deletion | FR-035, FR-036, SPR-008 | US4, TR-003 |
| D-SERVICE.22 Restrictions | FR-043 to FR-047, FR-068, SPR-005 | US7, TR-009 |
| D-SERVICE.23 My Services | FR-048 to FR-052, FR-057 | US5, TR-010 |
| D-SERVICE.24 Creation workflow | FR-018, FR-024, FR-032, FR-058 | US1, US2, TR-004, TR-007 |
| D-SERVICE.25 Unsaved changes | FR-020, FR-023, FR-025, FR-026 | US3, TR-011 |
| D-SERVICE.26 Private preview | FR-053 to FR-055 | US2, US3-10, TR-011 |
| D-SERVICE.27 Actions and feedback | FR-007, FR-037, FR-052, FR-057 | US2-9, US4, SC-013 |
| D-SERVICE.28 Design, accessibility | FR-059 to FR-061 | TR-011, TR-015, SC-011 |
| D-SERVICE.29 Prototype replacement | FR-062 to FR-064 | US8, TR-012, SC-012 |
| D-SERVICE.30 Scope and acceptance | Out of Scope; FR-042 | SC-014, SC-015 |
| D-SERVICE.31 Restricted service management | FR-006, FR-035, FR-044, FR-046, FR-047, FR-065, FR-068, SPR-005, SPR-010 | US7, TR-007, TR-009, SC-016 |
| D-SERVICE.32 Dashboard integration | FR-048, FR-056, FR-066 | US9, TR-016, SC-017 |
| Cross-cutting (constitution, Principles IV and V) | SPR-004, SPR-007 | TR-013, TR-014, SC-001, SC-003, SC-006, SC-008, SC-010 |

| Interpretation or ambiguity | Requirements | Verification |
|---|---|---|
| I-1 | FR-006 | US6-3, US6-6, TR-002 |
| I-2, OA-1 | FR-009, FR-017 | US1-3, US1-6, US1-7, US1-11, US3-4, TR-001 |
| I-3 | FR-009 | US1-5, US1-12, TR-001 |
| I-4 | FR-032 | US2-3, US2-8, US2-13, US2-14, TR-004, TR-007 |
| I-5, OA-2 | FR-022, FR-031, FR-041, FR-067 | US2-7, US6-7, US6-8, US6-13 to US6-15, US4-10, US4-11, TR-017, SC-018 |
| I-6 | FR-012 | US3-12, US3-13, TR-001 |
| I-7 | FR-050 | US5-5, US5-9, TR-010 |
| I-8 | FR-025 | US3-6, US3-7, US3-9, TR-011 |
| I-9 | FR-045, FR-047, FR-068, SPR-005 | US7-4, US7-11, US7-13, US7-14, TR-009, SC-016 |
| OA-3 | FR-012, FR-022, FR-031, FR-041, FR-067 | US6-13 to US6-17, US4-10, US4-11, TR-017, SC-018 |
