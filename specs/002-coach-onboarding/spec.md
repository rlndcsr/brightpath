# Feature Specification: Coach Onboarding and Management

**Feature Branch**: `002-coach-onboarding`

**Created**: 2026-12-10

**Status**: Draft, clarified and corrected 2026-12-10. The developer approved OD-1 to OD-4, the UD-6 language catalog,
inferences I-1 to I-6, the review corrections CR-1, BL-1 to BL-3 and M-1 to M-12, and the derived additions DA-1 to
DA-3. The developer accepted the final capability matrix and the completed specification on 2026-12-10. Clarified
2026-12-11 by the developer-approved D-TECH.11 (browser-controlled navigation limits, FR-108 and FR-045). Technical
plan accepted by the developer on 2026-12-11 (`1493d1d`); tasks generated; the mandatory `/speckit-analyze` is pending.
No functional implementation exists.

**Input**: Developer brief "Feature 002 — Coach Onboarding and Management" (2026-12-10), with approved product decisions
D4.1 to D4.8 (Section 4), approved Feature 002 requirements D-COACH.1 to D-COACH.8, approved implementation increments
1 to 5, explicit scope exclusions, unresolved decisions, and the approved governance exception EX-002.1.

## Overview

BrightPath is a Philippines-first learning and coaching marketplace. Feature 001 (Account Foundation, integrated into
`dev`) established one account per user, Learner capabilities through ordinary registration, sign-in, a personal
profile, and the signed-in Learner workspace.

Feature 002 lets an eligible existing user become a Coach **with the same account**. It establishes:

- a persistent, private, resumable four-step onboarding draft;
- backend-enforced, atomic, duplicate-safe Coach activation, which is **blocked in production** until its prerequisites
  exist and is available only through a restricted development exception for designated fictional accounts;
- a private professional profile, edited through an explicit Save/Cancel modal, with an optional private professional
  photo;
- backend-calculated weighted profile completeness and an honest readiness checklist;
- dedicated Learner and Coach workspaces whose entry and navigation reflect backend-confirmed status;
- an independent Coach lifecycle (Active, Paused, Deactivated, Suspended) with administrative-restriction precedence;
- dynamic eligibility enforcement: effective Coach capabilities are recalculated from the persisted participation
  status, administrative restrictions, account status and current eligibility, and the persisted status never changes
  merely because eligibility did;
- foundations for independent verification statuses that are never self-assigned or fabricated.

Nothing in Feature 002 publishes a Coach, makes a Coach discoverable, or enables services, bookings, payments,
messaging or any other marketplace transaction. Feature 002 provides no operational administrative tools.

## Clarifications

### Session 2026-12-10

All answers are developer-approved decisions supplied with the clarification request. No interactive questions were
asked.

- Q: What may a Coach with Suspended status do (OD-1)? → A: **Restricted, read-only access.**
  - *Allowed*:
    - the Learner workspace, if the account status permits it;
    - viewing their own saved professional profile;
    - viewing private restriction and participation status information;
    - viewing their existing professional photo through authorized access.
  - *Denied*:
    - the full Coach Dashboard;
    - profile editing;
    - photo upload, replacement or removal;
    - pause, resume, deactivate and reactivate;
    - repeating onboarding;
    - bypassing the restriction through another workspace or direct requests.
  - Account-level restrictions take precedence.
  - Corrective-action, support and obligation-resolution capabilities are outside Feature 002.
  - The backend enforces all of this independently of the frontend.
  - Applied in FR-052, FR-057, FR-073, FR-079, FR-105, US8 and TR-027.
- Q: How are administrative restrictions established in Feature 002, and what must future lifting do (OD-2)? → A:
  **Backend foundation only.**
  - *Provided*: a persistent restriction representation, an independent voluntary participation status, backend
    enforcement, lifecycle and restriction audit foundations, automated precedence tests, and restricted workspace and
    profile access.
  - *Not provided*: an administrative dashboard, an operational restriction or lifting endpoint, a developer-facing
    command for operational suspension, or investigation, reporting or appeal workflows. Restricted states are
    established for verification only through controlled test fixtures and isolated test mechanisms.
  - *Future lifting* must preserve the underlying voluntary status, recheck eligibility before allowing Active
    capabilities, never automatically restore a Deactivated Coach to Active, and record the restriction change and any
    resulting lifecycle change.
  - The future operator authorization mechanism is not established.
  - Applied in FR-088, FR-090, FR-106, FR-107, US8 and TR-028.
- Q: What happens when an existing Coach loses eligibility (OD-3)? → A: **Dynamic capability restriction; the
  persisted status is unchanged.**
  - Persisted participation status and effective permissions are separate concepts.
  - Losing eligibility never changes the persisted status. Causes include:
    - the development flag being disabled;
    - an account being removed from the designation;
    - the application leaving the local environment;
    - another prerequisite failing.
  - Instead, the backend restricts capabilities:
    - Denied: the full Dashboard, editing, photo writes, resume and reactivation.
    - Kept: the read-only profile and status view, and Learner capabilities.
  - Information is preserved. Nothing is fabricated. No marketplace capability is granted.
  - Voluntary participation-reducing actions remain subject to the lifecycle rules and restriction precedence.
  - When eligibility is restored, capabilities are recalculated, and a Paused or Deactivated Coach is never
    reactivated automatically.
  - Production activation is blocked by an explicit rule, not merely by the missing email-verification flow.
    Development-created profiles must not automatically acquire production eligibility.
  - Applied in FR-008, FR-010, FR-011, FR-073, FR-079, FR-080, FR-085, FR-102 to FR-105, US9, TR-011 and TR-027.
- Q: What happens when a user tries to leave onboarding with unsaved changes (OD-4a)? → A: **A confirmation dialog.**
  - The options are: cancel and keep editing; leave and discard only the unsaved changes; or Save and exit.
  - Saved draft information stays intact, and a failed save is never presented as successful.
  - Continue and Back keep their approved behaviour. There is no dialog when nothing is unsaved.
  - Applied in FR-108, US1 and TR-015.
- Q: Are duplicate portfolio links allowed (OD-4b)? → A: **No.**
  - Exact duplicate URLs are rejected after normalization.
  - Distinct case-sensitive paths and meaningful query parameters are not duplicates.
  - The existing limits are unchanged, and frontend and backend stay consistent.
  - The normalization algorithm is decided in planning.
  - Applied in FR-020 and TR-005.
- Q: What do the Dashboard metrics show for functions that do not exist yet (OD-4c)? → A: **Coming soon states.**
  - This applies to Active Services, Upcoming Sessions, Booking Requests and Total Earnings.
  - No fabricated zero counts or ₱0.00, and the visual direction and structure are preserved where practical.
  - Applied in FR-077, US6 and TR-021.
- Q: Which languages can a Coach select (UD-6)? → A: **A fixed, extensible catalog of 16 languages.**
  - *Philippine*: Filipino, Cebuano, Hiligaynon, Ilocano, Waray, Kapampangan, Bikol, Pangasinan.
  - *International*: English, Mandarin Chinese, Japanese, Korean, Spanish, French, German, Arabic.
  - Selection rules: multiple selection, at least one, no duplicates, no custom free text, backend validation against
    the catalog, and consistent values on frontend and backend.
  - The catalog can be extended without restructuring existing profiles.
  - The languages are those a Coach can communicate or coach in, not necessarily subjects taught. Codes and
    representation are decided in planning.
  - Applied in FR-019.
- Q: Are the six inferences disclosed in the specification report approved? → A: **Yes**, and only as stated:
  - I-1: character counting after trimming (FR-021);
  - I-2: no mandatory reason for voluntary lifecycle changes (FR-080);
  - I-3: automated content moderation outside Feature 002 (Out of Scope);
  - I-4: preserve the existing `/coach/*` routes unless an approved technical plan justifies a change (FR-071);
  - I-5: write rate limiting consistent with Feature 001 conventions (SPR-008);
  - I-6: the six learning areas are a supported value set for Coach professional profiles (FR-017).

### Session 2026-12-10 — final specification corrections

An independent specification review raised one critical, three blocking and twelve minor findings. The developer
approved every correction, the three derived additions, and the deferral of technical mechanisms to `/speckit-plan`.
No product decision was reopened.

- Q: What restriction information may a Suspended Coach receive (CR-1)? → A: **Only:**
  - their own suspension status;
  - a generic explanation that Coach participation is restricted;
  - their permitted read-only profile and photo;
  - information about unavailable capabilities.

  The backend excludes everything else from Coach-facing responses entirely: internal reasons and reason categories,
  investigation records, reporter information, administrative actor details, raw restriction records, internal
  lifecycle audit records, and other confidential administrative information. This refines the OD-1 item "viewing
  private restriction and participation status information". Applied in FR-073, FR-079, FR-090, SPR-001, SPR-010,
  US8, TR-012, TR-018 and SC-016.
- Q: How are concurrent state-changing operations handled (BL-1)? → A: Every state change is validated against the
  current authoritative saved state, current authorization and eligibility. Stale or conflicting requests are rejected
  without overwriting information or leaving partial changes, with the eight explicit cases listed in FR-109. Database
  and file storage outcomes are kept consistent through failure handling; a database transaction alone is not assumed
  to make file operations atomic. Applied in FR-109, US1, US2, US4, US5, US7, US8, Edge Cases, TR-004, TR-007,
  TR-009, TR-011, TR-012, TR-013 and SC-015.
- Q: Do suggested skills follow the same validation as custom skills (BL-2)? → A: **Yes.** Every skill name is 2–50
  characters after trimming and validated by the backend. "Suggested" is not a trusted category. Applied in FR-018,
  FR-028, US1 and TR-005.
- Q: Which security requirements need explicit tests (BL-3)? → A: SPR-004, SPR-006, SPR-007, SPR-008 and SPR-009, with
  positive and negative tests. Applied in TR-029 to TR-031.
- Q: How durable is the activation basis (M-1)? → A: It is system-managed, stays associated with the Coach profile for
  its whole lifetime independently of audit retention, and cannot be changed by any ordinary operation. Development
  profiles must not automatically acquire production eligibility. Feature 002 includes no development-to-production
  conversion workflow. Applied in FR-104, FR-085 and TR-011.
- Q: How are restricted Coach states verified in a browser (M-2)? → A: Through an isolated browser-test backend with
  controlled test fixtures. This approves the approach only; the infrastructure requires approval during planning.
  Applied in TR-018 and Dependencies.
- Q: What happens on browser-controlled navigation with unsaved changes (M-3)? → A: The three-choice dialog applies to
  in-app navigation only. On reload, tab closure and other browser-controlled navigation, the native browser warning is
  used where supported, with no guarantee of delivery. Saved information is always intact. Applied in FR-108, FR-045,
  US1, US4, TR-015 and TR-016. *Refined on 2026-12-11 by D-TECH.11 (below)*: browser Back and Forward between
  application pages may proceed without any dialog or warning.
- Remaining minor corrections:
  - complete capability matrix, including non-Coach states (M-4, FR-079);
  - increment coverage (M-5);
  - production-equivalent MySQL verification (M-6, TR-013, SC-003);
  - Feature 001 FR-045 supersession (M-7);
  - public versus protected Coach routes (M-8, FR-071, TR-019);
  - no enabled Activate action when activation is unavailable (M-9, FR-013, FR-075);
  - workspace entry coverage (M-10, US3);
  - PR2-10 required before public release (M-11);
  - technical mechanisms removed from Key Entities (M-12).

**Approved derived additions (developer approval 2026-12-10)**:

| ID | Addition | Where applied |
|---|---|---|
| DA-1 | An approved operational mechanism for applying and lifting restrictions is required before public release | PR2-10 |
| DA-2 | The system-managed activation basis is recorded and preserved | FR-085, FR-104 |
| DA-3 | Ordered, first-match workspace entry rules reflecting authorization precedence | FR-073 |

**Final acceptance (developer approval 2026-12-10)**:

- Q: Who may view profile completeness, the readiness checklist and the private verification status panel (final
  capability matrix decision)? → A: **Only eligible Active and Paused Coaches.** Deactivated, Suspended and
  ineligible Coaches keep only their previously approved restricted capabilities: read-only professional profile
  access, authorized professional photo viewing, participation status information, the applicable eligibility or
  restriction explanation, permitted Learner workspace access, and permitted participation-reducing actions.
  Account-level restriction and administrative restriction precedence are unchanged. Applied in FR-079 and TR-027.
- The developer accepted the final capability matrix, the completed specification, all clarification decisions and
  corrections, and the derived additions DA-1 to DA-3.

### Session 2026-12-11 — technical planning clarification (D-TECH.11)

During final technical plan verification, the developer approved Option A of D-TECH.11: document the limits of
browser-controlled navigation. No other requirement changed, and no requirement ID was added or renumbered.

- Q: What protects unsaved changes when navigation is controlled by the browser rather than by BrightPath
  (D-TECH.11)? → A: **Best-effort protection with documented limits.**
  - *Application-controlled navigation* keeps the approved confirmation and the explicit Save and Cancel behaviour. It
    covers the sidebar, the dashboard shell, the workspace switcher, the account menu, application links, navigation
    the application performs in response to a user action, Sign Out, and dismissal of the profile editor.
  - *Browser-controlled navigation* covers Back, Forward, reload, tab or window closure and address bar entry. It
    receives appropriate, supported best-effort protection. No custom dialog or native browser warning is guaranteed:
    Back and Forward between application pages may proceed without either, and unsaved input may be lost. Previously
    saved backend information always remains intact. Browser history is not manipulated solely to guarantee
    interception.
  - *Security precedence*: mandatory authentication and authorization redirects (for example session expiry, an
    account that is no longer active, revoked access or a restriction) are never blocked by unsaved-changes
    protection. Unsaved input is not retained or shown again after them.
  - Applied in FR-108, FR-045, US1, US4, Edge Cases, the Sign Out note under Feature 001 Contract Supersession, TR-015
    and TR-016.

## Governance Exception EX-002.1 — Existing Feature Branch and Pre-Specification UI Checkpoint

| Item | Record |
|---|---|
| Identifier | EX-002.1 |
| Approved by | The developer (project owner), explicitly, on 2026-12-10, after reviewing the Feature 002 preflight report |
| Feature | 002 — Coach Onboarding and Management |
| Existing branch | `002-coach-onboarding` (tracks `origin/002-coach-onboarding`) |
| Base commit | `95553d6` (the tip of `dev` when the branch was created, and still the tip of `dev` on 2026-12-10) |
| Existing UI checkpoint | `ff079d7` "feat(coach): add exploratory onboarding and coach workspace UI" (frontend only, 13 files) |
| Specification directory | `specs/002-coach-onboarding` |

**Deviation.** An exploratory Coach onboarding and workspace UI was implemented and committed before this
specification existed. That reverses the specify → plan → tasks → implement order required by Constitution Principle I.
It also departs from the CLAUDE.md §8 procedure, which starts on `dev`, allocates a new feature number, and creates the
branch only after `/speckit-specify`.

**Justification.** The UI was built to support a stakeholder meeting. The CEO subsequently approved its Coach
onboarding visual direction.

**Scope.** The exception covers only:

- starting Feature 002's Spec Kit workflow on the existing branch, with no new branch and no new feature number;
- keeping commit `ff079d7` as the visual baseline;
- replacing the standard pre-flight with an adapted pre-flight. The adapted checks: correct branch and HEAD, clean
  tree, successful fetch, `dev` synchronized with `origin/dev`, the feature branch synchronized with its remote and
  0 behind / 1 ahead of `dev`, number 002 uniquely assigned, the spec directory absent, and no `SPECIFY_*`
  environment variables. All passed on 2026-12-10 before this file was created.

**Safeguards.** The exception does **not** authorize:

- permanent changes to the constitution or CLAUDE.md;
- skipping `/speckit-plan`, `/speckit-tasks` or the mandatory `/speckit-analyze`;
- waiving any security, privacy, testing or acceptance requirement;
- treating the exploratory UI as a completed functional implementation. Its behaviour is non-authoritative and MUST be
  reconciled with this specification (FR-100).

This specification was initialized with an explicit `SPECIFY_FEATURE_DIRECTORY=specs/002-coach-onboarding` override.
No branch was created or switched, and the plan's Complexity Tracking MUST reference EX-002.1.

## Existing UI Baseline (`ff079d7`)

The CEO-approved visual direction of the Coach onboarding UI in `ff079d7` is preserved. It includes:

- the public Become a Coach page and its signed-in actions;
- the four-step onboarding (Profile, Expertise, Experience, Review) with a live preview;
- the Coach Dashboard layout;
- the Learner/Coach workspace switcher;
- Coach navigation with Coming soon items.

The following baseline behaviours are **implementation gaps, not approved requirements**. Each must be reconciled:

| Gap in `ff079d7` | Governing requirements |
|---|---|
| Temporary in-memory state; all information is lost on refresh | FR-026 to FR-037, FR-074 |
| No persistent Coach backend | FR-001 to FR-013, FR-038 to FR-042 |
| "Activation" is a client-side flag; no backend-confirmed activation | FR-038 to FR-042 |
| Profile edits apply immediately, with no explicit Save or Cancel | FR-044 to FR-051 |
| Provisional completeness uses 8 equal weights and ignores minimum lengths | FR-064 to FR-070 |
| Readiness checklist item 1 is hardcoded as done | FR-069 |
| Field limits differ from approved values or are not enforced (experience, education, certifications, skill length, headline minimum) | FR-015 to FR-022 |
| Photo preview accepts any `image/*` with no size check | FR-054, FR-063 |
| A previous photo preview may not be released when the signed-in account changes | FR-063 |
| Coach workspace access is client-side only; any signed-in user can reach the Coach Dashboard by finishing the UI flow | FR-006, FR-073, FR-076 |
| "Your Coach setup is complete" implies activation without backend confirmation | FR-013, FR-041 |
| Dashboard metrics show hardcoded values (0, ₱0.00) for unavailable functions | FR-077 (OD-4c) |
| The switcher marks "Learner" as current while the user is in Coach onboarding | FR-075 |
| A provisional 10-language list differs from the approved 16-language catalog | FR-019 (UD-6) |
| No confirmation when leaving onboarding with unsaved changes | FR-108 (OD-4a) |
| Duplicate portfolio links are not rejected | FR-020 (OD-4b) |
| No restricted or eligibility-lost states; Coach access depends only on a client-side completion flag | FR-073, FR-079, FR-102 to FR-105 |

## Increments

The increments set development priorities. Exact task dependencies and boundaries are refined in `/speckit-plan`.

| Increment | Scope | Primary user stories | Primary requirements |
|---|---|---|---|
| 1 — Backend and Data Foundation | Persistent Coach data and relationships, validation, authorization, lifecycle and verification foundations, eligibility gating, backend tests | Foundations for all stories | FR-001 to FR-025, FR-079 to FR-099, FR-102 to FR-107, FR-109, SPR-001 to SPR-012, TR-001 to TR-013, TR-027 to TR-031 |
| 2 — Functional Coach Onboarding | Persistent drafts, activation, integration with the existing four-step UI; backend-confirmed Coach entry with interim workspace and status views that show only confirmed status and honest Coming soon placeholders | US1, US2; US3 (partial) | FR-026 to FR-042, FR-108, FR-109 (draft and activation operations), FR-071 to FR-076 (partial: backend-confirmed entry and interim views), FR-100 and FR-101 (onboarding and entry points) |
| 3 — Coach Workspace and Profile Management | Persistent Coach Dashboard, profile editing modal, professional photo, completeness, readiness checklist; completion of the Coach workspace entry | US3 (remainder), US4, US5, US6 | FR-043 to FR-078, FR-109 (profile and photo operations), FR-100 and FR-101 (workspace, Dashboard and navigation) |
| 4 — Coach Lifecycle and Restrictions | Lifecycle interfaces, permitted transitions, restriction enforcement, restricted and eligibility-lost workspace experiences | US7, US8, US9 | FR-079 to FR-092, FR-102 to FR-105 (interfaces), FR-109 (lifecycle operations) |
| 5 — Verification, Acceptance and Closure | Automated tests, browser verification, Feature 001 regression, responsive and accessibility verification, developer acceptance, specification reconciliation | All | TR-014 to TR-026, SC-001 to SC-016, final FR-100 and FR-101 reconciliation |

Each increment's tests are written within that increment, with test-first development for security-critical and
data-integrity behaviour. Increment 5 completes and consolidates verification. Each increment requires developer
acceptance before closure (D-COACH.8).

## User Scenarios & Testing *(mandatory)*

Actors:

- **User**: a signed-in BrightPath account holder with Learner capabilities.
- **Coach**: a user with an activated Coach profile.
- **Authorized administrator**: a future actor permitted to apply or lift administrative restrictions. Feature 002
  provides no operational tool for this actor. Restricted states are established only through controlled test fixtures
  (OD-2, FR-106).
- **Developer**: configures the local development activation exception.

All verification uses fictional accounts only.

### User Story 1 - Save and resume Coach onboarding (Priority: P1) 🎯 MVP

A signed-in user starts Becoming a Coach and works through the four steps. Each completed step is saved privately, so
the user can leave and later resume exactly where they stopped, on the same or another device. They can also discard
the draft entirely.

**Why this priority**: Persistent drafts are the base of functional onboarding and replace the exploratory UI's
in-memory state, which loses everything on refresh.

**Independent Test**: With a fictional account, complete steps 1–2, choose Save and exit, then sign in on a second
browser. Onboarding resumes at step 3 with all saved values. Discard the draft and confirm it is gone on both browsers.
No Coach capability is granted at any point.

**Acceptance Scenarios**:

1. **Given** a signed-in user with no draft and no Coach profile, **When** they open the Coach workspace, **Then** they
   see the onboarding introduction, and no draft exists until they first save.
2. **Given** step 1 holds valid information, **When** the user selects Continue, **Then** the step is validated and
   saved before step 2 opens, and a saved state is shown.
3. **Given** step 1 has a 4-character headline, **When** the user selects Continue, **Then** they stay on step 1. An
   accessible error identifies the field, focus moves to the first invalid field, and their input is retained.
4. **Given** the save fails (network or server error), **When** the user selects Continue, **Then** they stay on the
   step with their input intact and see a failure message. The interface never shows "saved".
5. **Given** a user on step 3, **When** they select Back, **Then** step 2 opens with its information, and the step 3
   information they entered is not lost.
6. **Given** a partially completed step, **When** the user selects Save and exit, **Then** the information is saved
   (maximum lengths, counts and supported values enforced; minimums not yet required) and they leave onboarding.
7. **Given** a saved draft at step 3, **When** the user signs in on another device and opens the Coach workspace,
   **Then** onboarding offers to resume at step 3 with every saved value.
8. **Given** a saved draft, **When** the user chooses Discard and confirms, **Then** the draft and any draft-only photo
   are removed, and the next visit starts from the introduction. **When** they cancel the confirmation, **Then**
   nothing changes.
9. **Given** the same draft is open in two browsers, **When** browser A saves and then browser B saves from its older
   copy, **Then** browser B's save is rejected without overwriting A's information. B is told the draft changed
   elsewhere, keeps its unsaved input, and can reload the saved version.
10. **Given** any draft, **When** another account tries to read, change or discard it, **Then** the attempt is denied
    without revealing whether the draft exists.
11. **Given** unsaved changes on the current step, **When** the user tries to leave onboarding through
    application-controlled navigation (for example the sidebar, the workspace switcher, the account menu, an
    application link or Sign Out), **Then** a confirmation dialog offers three choices:
    - cancel and keep editing;
    - leave and discard only the unsaved changes, with previously saved draft information intact;
    - Save and exit.

    **Given** no unsaved changes, **When** the user leaves, **Then** no dialog appears. **Given** unsaved changes,
    **When** the user reloads or closes the tab, **Then** the browser's native warning is requested where the browser
    supports it. **When** the user uses the browser's Back or Forward between application pages, **Then** navigation
    may proceed without any dialog or warning. No custom dialog is promised for browser-controlled navigation, unsaved
    input may be lost, and saved draft information is intact either way. **Given** unsaved changes, **When** the
    session expires or access is revoked, **Then** the required redirect happens without the dialog, the unsaved input
    is not kept, and saved draft information is intact (FR-108).
12. **Given** step 1, **When** a language outside the 16-language catalog, a custom free-text language or a duplicate
    language is submitted (including directly to the backend), **Then** it is rejected.
13. **Given** step 3, **When** the user enters two links that are exact duplicates after normalization, **Then** the
    duplicate is rejected with an accessible message. **When** the links differ only in path letter case (for example
    `https://example.com/Work` and `https://example.com/work`) or in a meaningful query parameter, **Then** both are
    accepted.
14. **Given** a skill name of 1 character or 51 characters after trimming, **When** it is submitted as either a
    suggested or a custom skill (including a direct request that labels it "suggested"), **Then** it is rejected. A
    2-character or 50-character name is accepted.
15. **Given** a draft discarded in browser A, **When** browser B submits a save based on the discarded draft, **Then**
    the save is rejected as stale. No draft is recreated, and browser B keeps its unsaved input with an explanation.
16. **Given** a draft discarded and a new draft then started in browser A, **When** browser B submits a save based on
    the old draft, **Then** the save is rejected and the new draft is unchanged.
17. **Given** an account whose Coach profile was activated, **When** any request tries to create or save an onboarding
    draft, **Then** it is rejected and no draft exists.

---

### User Story 2 - Activate Coach participation (Priority: P1) 🎯 MVP

A user who has completed onboarding reviews all their information and activates Coach participation. In production,
activation is blocked until email verification, age eligibility and legal prerequisites exist. In local development,
only an explicitly designated fictional account can activate, through the restricted development exception.

**Why this priority**: Activation turns a draft into a persistent Coach profile. It is the gate every later story
depends on, and it carries the main security and data-integrity risks.

**Independent Test**: Under approved local conditions, with a designated fictional account, activate from Review and
confirm exactly one Coach profile exists, in Active status, with the draft consumed. Repeat the activation attempt
(including simultaneously) and confirm no duplicate. Confirm denial for every non-permitted condition in TR-008.

**Acceptance Scenarios**:

1. **Given** the local environment with development activation enabled, a designated fictional account, and a draft
   whose required information is valid, **When** the user activates from Review, **Then** one Coach profile is created
   in Active status from the draft. The draft is consumed, readiness item 1 becomes complete, and the user reaches the
   Coach Dashboard.
2. **Given** activation succeeded, **When** the user reloads or signs in elsewhere, **Then** they enter the Coach
   Dashboard directly and are never asked to repeat onboarding.
3. **Given** valid conditions, **When** two activation requests arrive at the same time or are repeated, **Then** at
   most one Coach profile exists, and no second profile or duplicate side effect occurs.
4. **Given** development activation is disabled (the default), **When** a user reaches the Review step, **Then** no
   enabled Activate action is offered. They see an honest explanation that Coach activation is not yet available, and
   they can still save, edit and discard their draft. **When** an activation request is sent directly to the backend,
   **Then** it is denied, and the draft is preserved.
5. **Given** a non-local environment with development activation enabled, **When** any user tries to activate,
   **Then** activation is denied.
6. **Given** valid local conditions but an account that is not designated, **When** it tries to activate, **Then**
   activation is denied and its draft is preserved.
7. **Given** a designated account whose draft lacks a required item (for example, no skill), **When** it activates,
   **Then** activation is denied with the specific missing requirement, and nothing is created.
8. **Given** a failure part-way through activation, **When** activation ends, **Then** no Coach profile exists, the
   draft and draft photo are unchanged, and the user can retry.
9. **Given** an unauthenticated visitor or a non-active account, **When** activation is attempted, **Then** it is
   denied.
10. **Given** an activation request that also tries to set a verification status, lifecycle status, completeness or
    restriction, **When** it is processed, **Then** those values are rejected or ignored, and no verification status
    becomes verified.
11. **Given** a successful development activation, **When** the Coach views their status, **Then** nothing states or
    implies identity verification, credential verification, email verification, public visibility, or eligibility
    for paid bookings or payments.
12. **Given** an activation and a discard of the same draft submitted concurrently, **When** both are processed,
    **Then** exactly one succeeds. Either a Coach profile exists and the draft is consumed, or the draft is discarded
    and no profile exists, never both and never a partial state.
13. **Given** an activation request based on a draft version older than the latest saved one, **When** it is
    processed, **Then** activation validates the current saved draft, not the outdated submission. If that saved
    draft is invalid, activation is denied and nothing is created.

---

### User Story 3 - Enter the right workspace (Priority: P1)

A user moves between the Learner and Coach workspaces without signing out. The Coach entry always reflects the
backend-confirmed state:
- onboarding, or resume onboarding;
- the Coach Dashboard (Active or Paused, with eligibility);
- a read-only interface (eligibility lost);
- a limited interface (Deactivated);
- a restricted interface (Suspended).

Account-level restrictions always prevail, and otherwise permitted Learner access is preserved.

**Why this priority**: Status-correct entry and navigation replace the baseline's client-side gate. They are how users
reach everything else, and they must never act as authorization.

**Independent Test**: Use fictional accounts in each FR-073 state: no draft, draft, Active, Paused, Deactivated,
Suspended, eligibility lost after activation, and account not active. Suspended states come from the isolated
browser-test backend with controlled fixtures (TR-018).
1. Sign in and confirm the user lands on `/home`, or, for a non-active account, that Feature 001 rules apply.
2. Open the Coach workspace and confirm the destination matches FR-073.
3. Switch to the Learner workspace and confirm otherwise permitted Learner access.
4. Reload each protected Coach page and confirm persisted information returns.
5. Call Coach operations directly with a non-Coach account and confirm the backend denies them.

**Acceptance Scenarios**:

1. **Given** any signed-in user, **When** they sign in, **Then** they land on `/home` (Feature 001 FR-097 unchanged).
2. **Given** a user in the Learner workspace, **When** they switch to Coach, **Then** they reach the destination in
   FR-073 for their backend-confirmed status, without signing out, and their permissions are unchanged.
3. **Given** an Active or Paused Coach, **When** they switch to Learner, **Then** they reach the Learner workspace with
   all Learner capabilities.
4. **Given** a user with no Coach profile, **When** they navigate directly to the Coach Dashboard address, **Then** no
   Coach data is returned, and they are shown the onboarding entry appropriate to their state.
5. **Given** a protected Coach onboarding or workspace page, **When** the user reloads it, **Then** all persisted
   information is restored from the backend.
6. **Given** the session expires while the user is on a protected Coach page, **When** their next action needs the
   backend, **Then** Feature 001 session behaviour applies (sign-in required), and previously saved information remains
   intact.
7. **Given** a guest, **When** they open any protected Coach onboarding or workspace route, **Then** they are sent to
   `/login` and no Coach information is shown. This is included in the regression coverage for the unresolved KI-1.
   **When** a guest opens the public `/become-a-coach` page, **Then** it is shown, with sign-in and sign-up actions
   (FR-071).
8. **Given** the workspace switcher, **When** the user is anywhere in Coach onboarding or the Coach workspace, **Then**
   the switcher identifies Coach as the current workspace accessibly, not only by colour.
9. **Given** an Active Coach who has lost eligibility, **When** they open the Coach workspace, **Then** they see a
   read-only professional profile and status view explaining that Coach capabilities are currently unavailable. They
   do not see the full Dashboard, and they are not sent to onboarding.
10. **Given** an Active, Paused, Deactivated or Suspended Coach, or a Coach without eligibility, **When** they open any
    onboarding address, **Then** onboarding is not repeated, and they reach the entry for their status.
11. **Given** a Suspended Coach whose account is active, **When** they open the Coach workspace, **Then** they reach
    the restricted read-only interface (FR-073). **When** they switch to Learner, **Then** their otherwise permitted
    Learner access is available.
12. **Given** a Paused Coach who has lost eligibility, **When** they open the Coach workspace, **Then** they reach the
    read-only profile and status interface, not the Dashboard. **When** they switch to Learner, **Then** their Learner
    access is unchanged.
13. **Given** an account that is not active, **When** any Coach or Learner workspace route or Coach operation is
    requested, **Then** Feature 001 account rules apply and nothing is returned, whatever the Coach status.

---

### User Story 4 - View and edit my professional profile (Priority: P2)

An Active or Paused Coach views their private professional profile and edits it in a modal. Changes apply only after
an explicit Save. Cancel restores the saved information, and unsaved changes are protected from accidental dismissal.

**Why this priority**: Profile management keeps Coach information accurate after activation. It also replaces the
baseline's immediate-edit behaviour.

**Independent Test**: As an Active fictional Coach, open the editor, change the headline, cancel, and confirm nothing
changed. Change it again, save, and confirm the profile view, Dashboard and completeness update after reload. Test the
failed-save, conflicting-save and invalid-input paths.

**Acceptance Scenarios**:

1. **Given** an Active Coach, **When** they open the editor, **Then** it shows their current saved information, moves
   focus into the modal, and makes the background non-interactive.
2. **Given** unsaved edits, **When** the user selects Cancel, presses Escape or dismisses the modal, **Then** they are
   asked to confirm discarding the changes. If they confirm, the saved information is unchanged. **Given** unsaved
   edits, **When** the user starts application-controlled navigation away from the editor, **Then** the same
   unsaved-changes dialog applies (FR-108). **When** the user reloads or closes the tab, **Then** a native browser
   warning is requested where the browser supports it; browser Back and Forward between application pages may proceed
   without any warning. Delivery and wording are not guaranteed, no three-choice dialog is promised for
   browser-controlled navigation, and the saved profile is unchanged (FR-108).
3. **Given** valid edits, **When** the user selects Save, **Then** a submitting state is shown and repeated
   activation is ignored. On success the modal closes, success feedback is announced, and the profile view and
   Dashboard (including completeness) show the saved values.
4. **Given** an edit that empties a required field (for example, removes every language), **When** the user saves,
   **Then** the save is rejected with accessible field errors, and their input is retained.
5. **Given** an optional field (experience, education, certifications, links, photo), **When** the user clears it and
   saves, **Then** it is removed, and completeness falls by that component's weight.
6. **Given** a save that fails (network or server), **When** the failure is reported, **Then** the modal stays open
   with the user's input, and the previously saved profile remains unchanged.
7. **Given** a profile saved elsewhere after the editor was opened, **When** the user saves, **Then** the save is
   rejected without overwriting the newer information, and the user can reload it.
8. **Given** an edit request that includes lifecycle, verification, restriction, completeness, checklist or account
   name values, **When** it is processed, **Then** those values are rejected or ignored.
9. **Given** a small screen, **When** the editor opens, **Then** it may present full screen, with no horizontal
   overflow, and stays fully keyboard and screen-reader operable.
10. **Given** the account name, **When** the Coach views the profile, **Then** it is shown read-only and links to My
    Profile for changes.
11. **Given** an editor opened while the Coach was Active, **When** a restriction or loss of eligibility takes effect
    before Save, **Then** the save is rejected against the current authorization, the saved profile is unchanged, and
    the user is told the change could not be saved, without any confidential restriction information (FR-090).

---

### User Story 5 - Manage my professional photo (Priority: P2)

A user adds, replaces or removes an optional professional photo, separate from any personal account photo. The photo
is validated by its actual content, stripped of metadata, kept private, and saved or discarded only by explicit action.

**Why this priority**: The photo is optional but carries real privacy and security risk, because user-uploaded files
can contain location data or malicious content.

**Independent Test**: Upload a valid JPEG containing GPS metadata, save, and confirm the stored image has no location
metadata and is retrievable only by its owner. Then try an SVG, an animated image, a renamed non-image, a 2,097,153-byte
file, a 127 × 127 image and a 4,097-pixel-wide image, and confirm each is rejected. Then replace, remove and fail a
replacement, confirming that no orphaned files remain and the previous photo survives a failure.

**Acceptance Scenarios**:

1. **Given** a selected valid JPEG, PNG or WebP image, **When** it is chosen, **Then** a local preview appears, and
   nothing is saved until the user saves.
2. **Given** a selected photo, **When** the user cancels, **Then** the preview is discarded, and the saved photo (or
   initials fallback) is unchanged.
3. **Given** a file that is SVG, animated, not really an image, larger than 2,097,152 bytes, smaller than 128 × 128,
   or larger than 4,096 pixels in either dimension, **When** it is submitted, **Then** it is rejected with a specific,
   accessible message. Any previous photo is unchanged.
4. **Given** a valid photo with embedded location or other metadata, **When** it is saved, **Then** the stored image
   contains no such metadata.
5. **Given** a saved photo, **When** another account or a guest requests it, **Then** access is denied. No public
   address for the photo exists.
6. **Given** a saved photo, **When** a replacement fails, **Then** the previous photo remains the saved photo.
7. **Given** a saved photo, **When** the user removes it and saves, **Then** the initials avatar appears,
   completeness falls by 10 percentage points, and the removed image is cleaned up.
8. **Given** a draft photo, **When** the draft is discarded, **Then** the draft photo is removed. **When** the draft
   is activated, **Then** it becomes the Coach profile photo.
9. **Given** two conflicting photo operations, such as a replacement in one tab and a removal in another, **When**
   both are submitted, **Then** at most one succeeds against the current saved state, and the other is rejected as
   stale. No image referenced by the committed saved information is deleted, and no unreferenced image is left
   behind.
10. **Given** a Coach whose restriction or loss of eligibility takes effect while a photo upload is in progress,
    **When** the upload completes, **Then** it is rejected, the previously saved photo is unchanged, and the uploaded
    file is cleaned up.

---

### User Story 6 - See my profile completeness and readiness (Priority: P2)

A Coach sees how complete their professional profile is (weighted, calculated by the backend), useful suggestions for
improving it, and a readiness checklist that shows only real milestones.

**Why this priority**: It replaces the baseline's provisional equal weights and hardcoded checklist, and prevents
misleading progress or trust signals.

**Independent Test**: For a set of fictional profiles covering each component present and absent, confirm the
displayed completeness equals the sum of the approved weights, both after reload and after optional items are
removed. Confirm the checklist shows item 1 complete only after activation, and items 2–4 as Coming soon.

**Acceptance Scenarios**:

1. **Given** a newly activated Coach with only the required information, **When** they open the Dashboard, **Then**
   completeness is 70%.
2. **Given** a Coach who has every optional component, **When** they view the Dashboard, **Then** completeness is
   100%.
3. **Given** a Coach with only education added beyond the required items, **When** they view completeness, **Then**
   it is 73%.
4. **Given** unsaved edits in the modal, **When** the Dashboard completeness is shown, **Then** it reflects only saved
   information.
5. **Given** missing optional components, **When** the Coach views suggestions, **Then** each missing component is
   suggested in text. Completeness is conveyed by text and percentage, not by colour alone.
6. **Given** any Coach, **When** they view the readiness checklist, **Then** "Complete professional profile setup" is
   complete, and "Verify identity", "Create first coaching service" and "Set availability" show Coming soon. None is
   ever shown complete in Feature 002.
7. **Given** any profile, **When** completeness is shown, **Then** it is never presented as verification, eligibility,
   ranking, reputation or coaching quality.
8. **Given** the Coach Dashboard, **When** it shows Active Services, Upcoming Sessions, Booking Requests and Total
   Earnings, **Then** each shows a Coming soon state. No 0 count or ₱0.00 value is displayed as though those systems
   existed.

---

### User Story 7 - Pause, resume, deactivate and reactivate (Priority: P3)

A Coach can pause participation and resume it, or deactivate and later reactivate. Each change needs explicit
confirmation, is recorded, and keeps the same professional profile.

**Why this priority**: Lifecycle control gives Coaches agency and sets the future rules for discovery and bookings. No
marketplace function depends on it yet.

**Independent Test**: With fictional Coaches under approved local conditions, perform each permitted transition with
confirmation and confirm the status, capability matrix and audit record after each. Attempt each non-permitted
transition and confirm denial.

**Acceptance Scenarios**:

1. **Given** an Active Coach, **When** they pause and confirm, **Then** their status is Paused. The Dashboard shows
   the paused status, the profile remains editable, and the transition is recorded.
2. **Given** a Paused Coach who meets eligibility, **When** they resume and confirm, **Then** they are Active.
   **Given** eligibility is not met, **Then** resume is denied with an explanation.
3. **Given** an Active or Paused Coach, **When** they deactivate and confirm, **Then** they are Deactivated. They see
   a limited management interface with their read-only profile and a reactivate action (offered only while
   eligibility holds), and they keep all Learner capabilities.
4. **Given** a Deactivated Coach who meets eligibility, **When** they reactivate and confirm, **Then** the same
   profile becomes Active with its information preserved. No new profile is created, and onboarding is not repeated.
5. **Given** any lifecycle action, **When** the user cancels the confirmation, **Then** nothing changes.
6. **Given** a non-permitted transition (for example, Deactivated → Paused, Active → resume, or a direct request to
   set Active), **When** it is requested, **Then** it is denied.
7. **Given** any transition, **When** it completes, **Then** a private record captures the previous status, new
   status, actor category and time. No reason is required from the Coach (I-2).
8. **Given** an Active or Paused Coach who has lost eligibility, **When** they pause (Active only) or deactivate and
   confirm, **Then** the transition is permitted and recorded, because participation-reducing actions stay available
   (FR-080).
9. **Given** an Active Coach, **When** Pause and Deactivate are submitted concurrently, **Then** each is evaluated
   against the participation status committed at that moment. The final state is one of the permitted outcomes
   (Deactivated, or Paused followed by Deactivated). A transition invalid for the then-current status, such as Pause
   from Deactivated, is rejected. Each committed transition has exactly one matching record, and no record exists for
   a rejected one.
10. **Given** a Paused Coach, **When** two Resume requests are submitted concurrently, **Then** exactly one transition
    to Active is committed and recorded, and the other is rejected as stale or invalid.

---

### User Story 8 - Administrative restriction takes precedence (Priority: P3)

When safety, security, fraud, eligibility or policy concerns justify it, a Coach can be restricted (Suspended). The
Coach keeps restricted, read-only access to their own profile and status. They cannot lift or bypass the restriction
through voluntary actions, another workspace or direct requests, and the account's own restrictions always prevail.

**Why this priority**: The foundation must exist so that later marketplace features can rely on it. Feature 002
provides the backend foundation only. Operational administrative tools are excluded (FR-106).

**Independent Test**: Using controlled test fixtures, put fictional Coaches into the Suspended state. Confirm:
- the restricted read-only interface appears;
- every voluntary transition, edit, photo write, Dashboard request and onboarding request is denied, including direct
  requests;
- the restriction is recorded internally;
- no confidential restriction information appears in any Coach-facing response (FR-090).

Then suspend the underlying account (Feature 001 status) and confirm no access at all. Browser verification uses the
isolated browser-test backend with controlled fixtures (TR-018).

**Acceptance Scenarios**:

1. **Given** an Active, Paused or Deactivated Coach, **When** a restriction is established through a controlled test
   fixture, **Then** the Coach's lifecycle status is Suspended. Their voluntary participation status is preserved
   underneath, and the restriction is recorded internally with actor category, time and reason category. None of
   that internal record is returned to the Coach.
2. **Given** a Suspended Coach, **When** they attempt pause, resume, deactivate or reactivate, **Then** each is denied
   and the restriction remains.
3. **Given** a Suspended Coach whose account is active, **When** they open the Coach workspace, **Then** they see a
   read-only restricted interface showing only:
   - their suspension status;
   - a generic explanation that Coach participation is restricted;
   - their saved professional profile and existing photo;
   - which capabilities are unavailable.

   The full Dashboard is unavailable.
4. **Given** a Suspended Coach, **When** any Coach-facing response is returned to them (workspace data, profile,
   photo, status, a denial or an error), **Then** it contains none of the following: an internal reason, a reason
   category, an investigation record, reporter information, administrative actor details, a raw restriction record,
   an internal lifecycle audit record, or other confidential administrative information. This holds whatever the
   frontend displays.
5. **Given** a Suspended Coach, **When** they send direct requests to edit the profile, upload, replace or remove the
   photo, load Dashboard data, start onboarding or change status, **Then** every request is denied by the backend,
   whatever the frontend shows.
6. **Given** a Suspended Coach whose account is active, **When** they switch to the Learner workspace, **Then** their
   otherwise permitted Learner capabilities are available, and no Coach capability is reachable from it.
7. **Given** any user, **When** they attempt to apply or lift a restriction, or assign themselves administrative
   permissions, **Then** the attempt is denied, and no operational endpoint or command for it exists.
8. **Given** a Coach whose BrightPath account is not active, **When** they attempt any Coach or Learner access,
   **Then** Feature 001 account rules apply and no Coach functionality is available, whatever the Coach status.
9. **Given** a restriction removed through an isolated test mechanism, **When** effective capabilities are
   recalculated, **Then**:
   - the preserved voluntary status applies;
   - Active capabilities are granted only if eligibility currently holds;
   - a Deactivated Coach stays Deactivated;
   - the restriction change and any resulting lifecycle change are recorded.
10. **Given** a restriction established through a controlled test fixture while a voluntary transition or profile
    save from the Coach is in progress, **When** both complete, **Then** the voluntary operation does not commit after
    the restriction. The Coach remains Suspended, and no voluntary transition record contradicts the restriction.

---

### User Story 9 - Coach capabilities follow current eligibility (Priority: P2)

An existing Coach's eligibility can change: the development flag is disabled, a designation is removed, the
application leaves the local environment, or another prerequisite fails. Their saved profile and persisted
participation status stay exactly as they were, while the backend dynamically limits what they can do. Restoring
eligibility recalculates capabilities without changing status.

**Why this priority**: It prevents eligibility changes from either granting unearned capability or silently rewriting
a Coach's participation status. Tests for this are security-critical.

**Independent Test**: For fictional Coaches in Active, Paused and Deactivated status:
1. Remove eligibility in each supported way.
2. Confirm the persisted status is unchanged, the denied capabilities are refused for direct requests, and the
   read-only view and Learner capabilities remain.
3. Restore eligibility and confirm capabilities follow the persisted status, with no automatic resume or reactivation.

**Acceptance Scenarios**:

1. **Given** an Active Coach, **When** development activation is disabled, **Then**:
   - their persisted status remains Active;
   - the full Dashboard, profile editing and photo writes are denied;
   - their read-only profile and status remain viewable;
   - their information is unchanged.
2. **Given** an Active Coach, **When** their account is removed from the designation, or the application is no longer
   running in the local environment, **Then** the same restrictions apply.
3. **Given** a Coach without eligibility, **When** they send direct requests for denied capabilities, **Then** the
   backend denies each request.
4. **Given** a Paused Coach without eligibility, **When** they try to resume, **Then** it is denied. **Given** a
   Deactivated Coach without eligibility, **When** they try to reactivate, **Then** it is denied.
5. **Given** an Active Coach whose eligibility was lost, **When** eligibility is restored, **Then** their full
   capabilities return, with no transition recorded, because the status never changed.
6. **Given** a Paused or Deactivated Coach, **When** eligibility is restored, **Then** they remain Paused or
   Deactivated until they choose to resume or reactivate.
7. **Given** a Suspended Coach, **When** eligibility is restored, **Then** they remain Suspended. Eligibility never
   lifts a restriction.
8. **Given** a Coach without eligibility, **When** they view their status, **Then** nothing claims verification,
   production eligibility or marketplace capability, and their Learner capabilities are intact.

---

### Edge Cases

- **Draft and step validity**: A resumed draft whose saved step is later than its last valid step opens at the
  earliest step that needs attention, without losing saved information.
- **Over-limit drafting**: Information over a maximum length or count is rejected even during Save and exit.
  Information below a minimum (for example, a 10-character introduction) may be saved as a draft but blocks Continue
  and activation.
- **Whitespace**: Whitespace-only values count as empty. Leading and trailing whitespace does not count towards
  lengths.
- **Skills**: Duplicates that differ only in letter case are rejected, for example "Python" and "python", including a
  custom entry that duplicates a suggestion. Adding a 13th skill is rejected with a visible, accessible message, not
  silently ignored.
- **Links**: Each link must be an `http` or `https` address of at most 2,048 characters. Other schemes (for example
  `javascript:`, `ftp:` or `data:`) are rejected. Exact duplicates after normalization are rejected. Links that differ
  in path letter case or in meaningful query parameters are distinct (OD-4b).
- **Languages**: A language value outside the 16-language catalog, a custom free-text language, or a repeated language
  is rejected, including when it is sent directly to the backend.
- **Account name**: If the name changes in My Profile, Coach pages show the new name after reload. If the personal
  name is empty, the initials fallback still renders without errors.
- **Already a Coach**: A Coach in any status who opens onboarding is taken to the entry for their status (FR-073).
  Onboarding is never repeated, and a leftover draft never coexists with a Coach profile.
- **Eligibility lost while Active**: The persisted status stays Active. The backend denies the full Dashboard,
  editing and photo writes, including direct requests, while the read-only profile and status view and Learner
  capabilities remain (FR-102). Pause and deactivation remain available.
- **Eligibility lost during an edit**: A save submitted after eligibility is lost is denied. The modal keeps the
  user's input and explains that editing is currently unavailable. Saved information is unchanged.
- **Eligibility restored**: Capabilities are recalculated from the persisted status and any restriction. A Paused or
  Deactivated Coach is never resumed or reactivated automatically, and a restriction is never lifted (FR-103).
- **Suspended and ineligible at once**: The restriction governs. The Suspended capabilities apply, and restoring
  eligibility changes nothing while the restriction remains.
- **Direct requests**: Requests from Suspended or ineligible Coaches for denied capabilities are refused by the
  backend, whatever frontend state, workspace or cached page they come from (FR-105).
- **Activation race**: Discarding a draft at the same moment as activation results in either a completed activation
  or a discarded draft, never both and never a partial state. Concurrent activation requests create at most one Coach
  profile (FR-109).
- **Stale tab after discard or activation**: A save or Continue from an old onboarding tab after the draft was
  discarded or activated is rejected. It never recreates the discarded draft, overwrites a newer replacement draft, or
  creates a draft for an account that already has a Coach profile (FR-109).
- **Storage failure**: If the file is saved but the record update fails (or the reverse), no orphaned file remains and
  the previously saved state is preserved. Saved information and stored files are kept consistent by explicit design,
  not by assuming that a database transaction also covers file operations (FR-109).
- **Conflicting photo operations**: Concurrent photo replacements or a replacement racing a removal never delete an
  image that the committed saved information still references, and never leave the saved information pointing at a
  missing image (FR-109).
- **Concurrent lifecycle actions**: Concurrent transitions are each evaluated against the committed status. They
  never produce a status that the transition rules do not allow, and the records match the transitions that were
  actually committed (FR-109).
- **Restriction during a voluntary action**: A restriction that takes effect while a voluntary action is in progress
  prevails. The voluntary action does not commit afterwards and cannot be used to bypass the restriction (FR-109).
- **Browser-controlled navigation with unsaved input**: Back, Forward, reload, tab or window closure and address bar
  entry are controlled by the browser. Protection is best effort: the browser's own warning is requested where
  supported (reload, closure, leaving the application), but no dialog or warning is guaranteed, and browser Back and
  Forward between application pages may proceed without either. Unsaved in-browser input may be lost; saved draft and
  profile information is not (FR-108, clarified 2026-12-11).
- **Probing for restriction details**: A Suspended Coach who requests workspace data, profile, status, audit or
  restriction information directly, or who triggers error responses, never receives the internal reason, reason
  category, actor details or any other confidential restriction information (FR-090).
- **Session expiry**: Saving in the modal or onboarding after the session expires fails without data loss on the
  server; the user is asked to sign in again. Unsaved-changes protection never blocks that redirect, and unsaved
  in-browser input is not kept or shown again after it (FR-108). Saved draft and profile information is never lost.
- **Suspended account**: A Feature 001 account suspended while signed in loses access on its next backend request,
  whatever the Coach status.
- **Multiple tabs**: Two tabs editing the same profile are protected by FR-035. Lifecycle changes in one tab are
  reflected in the other after its next backend response or reload.
- **Large or malformed images**: Decoding never exceeds the approved dimension limits. A truncated or corrupted image
  is rejected without affecting the saved photo.
- **Leaving onboarding with unsaved step input**: A confirmation dialog offers cancel, leave (discarding only the
  unsaved changes), or Save and exit. If the Save and exit save fails, the user stays with their input and sees a
  failure message, never "saved". No dialog appears when nothing is unsaved (FR-108).
- **Workspace switch as a bypass**: Switching to the Learner workspace and back, or opening Coach addresses directly,
  never restores a capability denied by restriction, eligibility or account status.

## Requirements *(mandatory)*

Requirement IDs in this document are Feature 002 IDs. Feature 001 requirements are cited as "F001 FR-xxx". IDs added
during clarification on 2026-12-10 are placed in their thematic groups and marked "added 2026-12-10": FR-102 to FR-108,
SPR-012, TR-027, TR-028 and SC-014. IDs added during the final corrections on 2026-12-10 are marked "added in final
corrections": FR-109, TR-029 to TR-031, SC-015 and SC-016. No earlier ID was removed or renumbered. FR-045 and FR-108
were clarified on 2026-12-11 (D-TECH.11) without adding, removing or renumbering any ID.

### Functional Requirements

#### A. Account model and Coach relationship (D4.1, D4.2, Section 5 account requirements)

- **FR-001**: Coach participation MUST extend an existing BrightPath account, using the same sign-in and personal
  identity. Feature 002 MUST NOT introduce Coach-only registration or a separate Coach account.
- **FR-002**: An account MUST have at most one Coach profile for its whole lifetime, including through deactivation and
  reactivation.
- **FR-003**: Becoming a Coach, and any Coach lifecycle status, MUST NOT remove otherwise permitted Learner
  capabilities. Coach-specific restrictions and loss of Coach eligibility MUST NOT remove Learner capabilities that the
  account status otherwise permits (OD-1, OD-3).
- **FR-004**: Account-level restrictions (F001 FR-043 account status) MUST take precedence over every Coach status and
  permission. An account that is not active MUST NOT access any Coach functionality.
- **FR-005**: Personal account information (account name, email, personal profile) and professional Coach information
  MUST remain logically distinct. Coach experiences MUST show the account name read-only, sourced from the personal
  profile and changed only through My Profile.
- **FR-006**: Workspace selection MUST NOT grant, change or imply permissions. Every Coach operation MUST be authorized
  by the backend from backend-confirmed account and Coach state; frontend visibility is never the control.
- **FR-007**: No user-submitted action may assign administrative permissions, verification statuses, eligibility,
  lifecycle status, restriction state or marketplace capabilities to any account, including the user's own.
- **FR-105** *(added 2026-12-10, OD-1, OD-3)*: The backend MUST enforce effective Coach capabilities (FR-079) on every
  request, including direct requests that bypass the interface. Requests from Suspended Coaches, Coaches without current
  eligibility, or accounts that are not active MUST be denied for every capability those states exclude, whatever
  workspace, page or frontend state they come from. Frontend navigation and visibility MUST mirror backend results and
  MUST NOT be the enforcement.

#### B. Eligibility and activation gating (D4.1, D4.3, D-COACH.1)

- **FR-008**: Production Coach activation MUST require a verified email address and applicable eligibility. Email
  verification is not implemented, and the age eligibility and minors policy (D3.5) and legal prerequisites are
  unresolved. While that remains so, activation by any route other than FR-009 MUST be denied in every environment
  (fail closed). The block MUST be an explicit rule (FR-104). It MUST NOT depend merely on the current absence of an
  email-verification flow.
- **FR-009**: The development activation exception MUST permit activation only when **all** of these hold:
  - (a) the application runs in the local environment;
  - (b) development activation is explicitly enabled by development configuration and is disabled by default;
  - (c) the requester is authenticated, with an active account;
  - (d) the account is explicitly designated as a fictional development account through development configuration
    (designation MUST NOT be possible through any user-facing action);
  - (e) the draft's required information is valid (FR-038).
- **FR-010**: The development exception MUST be unavailable outside the local environment, even if enabled. It MUST NOT
  mark email, identity or any other verification as verified, and MUST NOT grant public discovery, booking, payment or
  any other marketplace or transactional capability. It MUST preserve ordinary authentication, ownership and account
  restrictions. Eligibility through the exception MUST end as soon as any of conditions (a) to (d) stops holding
  (OD-3).
- **FR-011**: **Coach eligibility** MUST be evaluated whenever a capability depends on it, not only at activation. An
  account currently has Coach eligibility only if either:
  - production eligibility is satisfied (FR-008; unattainable in Feature 002); or
  - the development exception conditions FR-009 (a) to (d) all hold.

  Resume (Paused → Active) and reactivation (Deactivated → Active) MUST require current Coach eligibility.
- **FR-012**: Feature 002 MUST NOT collect dates of birth, ages, identity documents, qualification evidence files,
  or other information whose eligibility purpose is unresolved.
- **FR-013**: When activation is unavailable or denied, the user MUST see an honest explanation (for example, that
  Coach activation is not yet available), with their draft preserved. The interface MUST NOT state or imply that
  activation succeeded, is pending review, or will happen automatically. While activation is unavailable, the
  interface MUST NOT offer an enabled Activate action; draft save, resume, editing and discard MUST remain available.
  A direct activation request MUST still be denied by the backend (FR-075, FR-105).
- **FR-102** *(added 2026-12-10, OD-3)*: A Coach's persisted participation status and their effective capabilities MUST
  be separate concepts. Loss of Coach eligibility MUST NOT change the persisted status (it never becomes Paused,
  Deactivated or Suspended for that reason) and MUST NOT alter saved professional information. Instead, the backend
  MUST dynamically restrict capabilities per FR-079:
  - *Denied*: the full Coach Dashboard, profile editing, photo upload, replacement and removal, resume, and
    reactivation.
  - *Kept*: the private read-only professional profile and status view, participation-reducing actions per FR-080, and
    otherwise permitted Learner capabilities.

  Loss of eligibility MUST NOT fabricate verification or production eligibility, or grant any marketplace or
  transactional capability.
- **FR-103** *(added 2026-12-10, OD-3)*: When Coach eligibility is restored, effective capabilities MUST be
  recalculated from the persisted participation status and any administrative restriction. Restoration MUST NOT
  resume a Paused Coach, reactivate a Deactivated Coach, or lift a restriction.
- **FR-104** *(added 2026-12-10, OD-3, D-COACH.1)*: Production Coach eligibility MUST evaluate as not satisfied for
  every account until all mandatory prerequisites are implemented, approved and satisfied: email verification, age
  eligibility, legal prerequisites and production eligibility enforcement (UD-1 to UD-4). Coach profiles created
  through the development exception MUST NOT acquire production eligibility automatically. Each such profile MUST
  carry a durable, system-managed activation basis identifying the development exception (FR-085). Feature 002 MUST
  NOT provide any workflow that converts a development-activated profile into a production-eligible one; any such
  path requires a future approved specification.

#### C. Onboarding information and validation (D4.2, D4.4, D-COACH.2)

- **FR-014**: Onboarding MUST keep the four-step structure (1 Profile, 2 Expertise, 3 Experience, 4 Review) and the
  CEO-approved visual direction of `ff079d7`.
- **FR-015**: Required information:

  | Item | Rule |
  |---|---|
  | Account name | From the personal profile; read-only in onboarding |
  | Professional headline | 5–80 characters |
  | Professional introduction | 40–600 characters |
  | Languages | At least one, from the supported language catalog (UD-6), each at most once |
  | Learning areas | At least one, from FR-017, each at most once |
  | Skills | 1–12 unique skills (FR-018) |

- **FR-016**: Optional information (omitting any of it MUST NOT prevent activation):

  | Item | Rule |
  |---|---|
  | Professional photo | FR-053 to FR-063 |
  | Experience | At most 1,000 characters |
  | Education | At most 500 characters |
  | Certifications | At most 500 characters |
  | Portfolio links | Up to 3 (FR-020) |

- **FR-017**: The supported learning areas MUST be exactly: Academics, Technology, Languages, Creative Skills,
  Career & Business, Gaming & Hobbies. They are a supported value set for Coach professional profiles (approved
  inference I-6). *This supersedes, for Coach onboarding only, the F001 FR-101 statement that the learning areas are
  "illustrative content, not a taxonomy"* (see Feature 001 Contract Supersession).
- **FR-018**: Skills MUST support suggested and custom entries in the interface. The following rules apply to every
  skill, whether chosen from suggestions or entered as custom (corrected 2026-12-10, BL-2):
  - each skill name MUST be 2–50 characters after trimming (FR-021);
  - a Coach MUST have 1–12 skills;
  - uniqueness MUST be enforced case-insensitively across all skills;
  - the backend MUST validate every submitted skill against these rules;
  - skill names MUST be rendered safely as text (FR-025).

  "Suggested" is an interface convenience, not a trusted category. A request MUST NOT bypass validation by labelling a
  skill as suggested. Attempts to exceed 12 skills MUST be rejected with visible, accessible feedback.
- **FR-019**: Languages MUST come from the approved supported language catalog (UD-6, resolved 2026-12-10). It has 16
  entries:
  - *Philippine languages*: Filipino, Cebuano, Hiligaynon, Ilocano, Waray, Kapampangan, Bikol, Pangasinan.
  - *International languages*: English, Mandarin Chinese, Japanese, Korean, Spanish, French, German, Arabic.

  Selection rules:
  - Coaches MAY select multiple languages and MUST select at least one.
  - Duplicate selections and custom free-text languages MUST be rejected.
  - The backend MUST validate every selected language against the catalog.
  - Frontend and backend MUST use consistent values.
  - The catalog MUST be extensible without restructuring existing professional profiles.

  The languages are those in which a Coach can communicate or conduct coaching sessions, not necessarily subjects they
  teach. Language codes and the catalog's technical representation are decided in planning.
- **FR-020**: Each portfolio link MUST be a valid `http` or `https` address of at most 2,048 characters. Links that are
  exact duplicates after normalization MUST be rejected (OD-4b). Links that differ in case-sensitive path segments or
  in meaningful query parameters MUST NOT be treated as duplicates. Frontend and backend MUST apply the same rule. The
  normalization algorithm is decided in planning.
- **FR-021**: Length rules MUST ignore leading and trailing whitespace: characters are counted after trimming
  (approved inference I-1). Whitespace-only values MUST count as empty. Frontend and backend MUST count characters the
  same way.
- **FR-022**: The backend MUST enforce all required information, supported values, uniqueness, limits and ownership.
  Frontend validation MUST be consistent with backend rules and MUST NOT be the sole enforcement.
- **FR-023**: Education, certifications, experience and links MUST be treated and labelled as self-reported. They MUST
  NOT be represented as independently verified.
- **FR-024**: Before final submission, the Review step MUST show all information and let the user return to any
  section to correct it.
- **FR-025**: User-provided content MUST be rendered safely as text and never interpreted as markup or script. Links
  MUST be presented only if they use `http` or `https`.

#### D. Persistent onboarding drafts (D-COACH.3)

- **FR-026**: Each authenticated account without a Coach profile MUST have at most one private, unfinished onboarding
  draft. Only its owner may access it. An account that already has a Coach profile, in any status, MUST NOT start a new
  draft (FR-002, FR-042).
- **FR-027**: Users MUST be able to create, retrieve and update a draft, save the current step, save and exit, resume
  across sessions and devices, and discard the draft after confirmation.
- **FR-028**: Saving a draft MUST enforce structural, security and maximum-length rules (data types, supported values,
  maximum lengths and counts, link format, safe content) at all times. Minimum lengths and required presence MAY be
  incomplete in a saved draft; they are enforced by Continue (FR-029) and activation (FR-038). Each individual skill
  entered in a draft MUST already meet the 2–50 character rule (FR-018); only the minimum count of one skill MAY be
  incomplete.
- **FR-029**: Continue MUST validate the current step completely and confirm the save before advancing. On failure,
  the user MUST stay on the step with their input retained and accessible errors shown.
- **FR-030**: Back MUST retain the information currently in the form and MUST NOT require validation.
- **FR-031**: Browser storage (localStorage, sessionStorage or similar) MUST NOT be the authoritative draft store
  (D-COACH.3). Continuous autosave, offline synchronization, version history and automatic merging MUST NOT be
  introduced.
- **FR-032**: Resuming MUST restore all saved values and open the saved step, subject to the draft-validity edge case.
- **FR-033**: A draft MUST NOT grant Coach capabilities or any visibility to other users.
- **FR-034**: Discarding MUST require confirmation, remove the draft and any draft-only photo, and return the user to
  the onboarding introduction state.
- **FR-035**: Concurrent updates MUST NOT silently overwrite newer saved information, for both drafts and Coach
  profiles. A save based on outdated information MUST be rejected. The user MUST be told that the information changed
  elsewhere, keep their unsaved input, and be able to load the newer saved version.
- **FR-036**: The interface MUST show accurate loading, saving, saved and failure states. It MUST NOT show "saved"
  unless the backend has confirmed the save.
- **FR-037**: No draft expiry or automatic deletion may be implemented until a retention period is approved (UD-7).
- **FR-108** *(added 2026-12-10, OD-4a; corrected 2026-12-10, M-3; clarified 2026-12-11, D-TECH.11)*: When the user
  tries to leave onboarding with unsaved changes through application-controlled navigation, a confirmation dialog MUST
  appear with three choices:
  - cancel the navigation and continue editing;
  - confirm leaving, which discards only the unsaved changes and leaves previously saved draft information intact;
  - Save and exit.

  A failed Save and exit MUST keep the user in onboarding with their input and a failure message, and MUST NOT be
  presented as successful. No dialog may appear when there are no unsaved changes. FR-029 (Continue) and FR-030 (Back)
  are unchanged.

  *Application-controlled navigation* (also called in-app navigation) is navigation started through BrightPath's
  interface: the sidebar, the dashboard shell, the workspace switcher, the account menu, application links,
  navigation the application performs in response to a user action, and Sign Out. All of it is subject to the
  confirmation above. Dismissal of the profile editor follows FR-045.

  *Browser-controlled navigation* is navigation started through the browser itself: Back, Forward, reload, tab or
  window closure, and address bar entry. For browser-controlled navigation, the application MUST use appropriate,
  supported best-effort unsaved-changes protection. Where the browser supports it, this includes requesting the
  browser's native leave warning on reload, tab or window closure, and navigation away from the application while
  unsaved changes exist. A custom confirmation dialog or native browser warning is not guaranteed: browser Back and
  Forward between application pages MAY proceed without any dialog or warning, and unsaved input may then be lost.
  Previously saved backend information MUST remain intact. Browser history MUST NOT be manipulated solely to
  guarantee interception.

  *Security precedence*: unsaved-changes protection MUST NOT block or delay mandatory authentication or authorization
  redirects, such as those for session expiry (FR-078), an account that is no longer active (FR-004), an
  administrative restriction or another change in permitted Coach capabilities (FR-079). These redirects show no
  unsaved-changes dialog. The unsaved input is discarded and MUST NOT be retained or shown again after the redirect.
  Previously saved backend information remains intact.
- **FR-109** *(added in final corrections, BL-1)*: Every state-changing Coach operation MUST be safe under concurrent
  and stale requests. This covers:
  - draft creation, update and discard;
  - activation;
  - profile updates;
  - photo attach, replace and remove (draft and profile);
  - voluntary lifecycle transitions;
  - enforcement of an administrative restriction that takes effect during any of these.

  Each such operation MUST:
  - validate against the current authoritative saved state, not the state the client last saw;
  - enforce current authorization, account status, restriction and Coach eligibility at the time it commits;
  - detect stale or conflicting requests and reject them without silently overwriting newer information;
  - leave no partial change: either the whole operation is committed, or the last committed information is preserved;
  - keep saved information and stored files consistent, without assuming that a database transaction alone makes
    file operations atomic.

  In particular:
  1. A request from an old tab MUST NOT recreate a discarded draft.
  2. A stale request MUST NOT overwrite a newer replacement draft.
  3. No draft may be created or saved for an account that already has a Coach profile.
  4. Concurrent activation requests MUST NOT create more than one Coach profile.
  5. Activation and discard MUST NOT both consume the same draft.
  6. Concurrent lifecycle transitions MUST NOT produce a status outside the permitted transitions (FR-080) or
     lifecycle records that do not match the committed transitions.
  7. Conflicting photo operations MUST NOT delete an image that committed saved information still references, and
     MUST NOT leave saved information referencing a missing image.
  8. A restriction MUST NOT be bypassed through a concurrent voluntary action or edit: once the restriction is
     committed, no voluntary action may commit on top of it.

  Concurrency mechanisms (for example locking, versioning or constraints) are decided in planning.

#### E. Coach activation (D4.1, D-COACH.1, D-COACH.3)

- **FR-038**: Activation MUST independently re-validate all required information (FR-015) and eligibility (FR-008 to
  FR-010) at the time of activation, whatever earlier step validation showed.
- **FR-039**: Activation MUST be atomic. Either all of these happen together, or nothing changes and the draft and
  draft photo are preserved:
  - one Coach profile is created in Active status from the draft information;
  - the draft photo becomes the profile photo;
  - the draft is consumed;
  - the activation is recorded (FR-085).
- **FR-040**: Activation MUST be duplicate-safe. Repeated or simultaneous requests MUST result in at most one Coach
  profile. A repeat after success MUST NOT create anything new.
- **FR-041**: Activation MUST NOT imply identity verification, credential verification, email verification, public
  profile publication, paid booking eligibility or payment eligibility. Post-activation wording MUST reflect this.
- **FR-042**: After activation, the Coach MUST be taken to the Coach Dashboard. They MUST NOT be asked to repeat
  onboarding in any later status (Active, Paused, Deactivated or Suspended), or when they lack eligibility. Become a
  Coach entry points MUST lead activated users to the Coach workspace entry for their status (FR-073).

#### F. Professional profile view and editing modal (D4.2, D-COACH.4)

- **FR-043**: Coaches MUST have a dedicated, private professional profile view showing their saved information and
  lifecycle status. Feature 002 MUST NOT publish it.
- **FR-044**: Editing MUST use a modal or popup overlay that opens with the current saved information. A full-screen
  presentation on small screens is acceptable.
- **FR-045**: The editor MUST hold unsaved form state separately from saved information and offer explicit Save and
  Cancel. Cancel MUST leave saved information unchanged. Dismissal or application-controlled navigation away with
  unsaved changes MUST ask for confirmation. Browser-controlled navigation and mandatory authentication or
  authorization redirects follow FR-108, with the same limits and precedence (clarified 2026-12-11, D-TECH.11).
- **FR-046**: Saved required information MUST remain valid after editing (FR-015). Optional information MAY be
  cleared.
- **FR-047**: The editor MUST provide accessible validation feedback, loading and submitting states, success feedback
  and failed-save recovery. Failed saves MUST keep the user's input. Repeated Save activation while submitting MUST be
  ignored.
- **FR-048**: A successful save MUST update the profile view and Coach Dashboard, including completeness, from
  backend-confirmed information.
- **FR-049**: Ordinary profile editing MUST NOT modify protected fields: lifecycle status, verification statuses,
  restriction state, completeness, checklist results, ownership, timestamps and the account name. Submitted values for
  them MUST be rejected or ignored.
- **FR-050**: Profile updates MUST be validated atomically (all changes in one save succeed or none do), MUST be
  limited to the owner, and are subject to FR-035.
- **FR-051**: The modal MUST:
  - support responsive layouts;
  - move focus into the modal on open and keep it there while open;
  - make the background non-interactive;
  - follow the unsaved-change rule on Escape and dismissal;
  - return focus to the triggering control on close;
  - associate errors with their fields accessibly;
  - announce status changes.
- **FR-052**: Profile editing and photo writes (upload, replacement, removal) MUST be available only when all of the
  following hold:
  - the account is active;
  - the persisted participation status is Active or Paused;
  - no administrative restriction applies;
  - Coach eligibility currently holds (FR-011).

  They MUST NOT be available to Deactivated or Suspended Coaches (OD-1), or to Coaches without eligibility (OD-3).

#### G. Professional photo (D-COACH.6)

- **FR-053**: A Coach profile or draft MUST support one optional professional photo, independent from any personal
  account photo. Personal photo management (F001 FR-094) remains deferred and out of scope.
- **FR-054**: Accepted photos MUST meet all of these rules:
  - format JPEG, PNG or WebP;
  - at most 2,097,152 bytes (2 MiB);
  - at least 128 × 128 pixels and at most 4,096 × 4,096 pixels;
  - not animated;
  - not SVG.

  The backend MUST judge the image by its actual content, not by its file name or client-supplied metadata. All other
  files MUST be rejected with a specific message.
- **FR-055**: Stored photos MUST have unnecessary metadata removed, including embedded location (GPS) information.
- **FR-056**: Stored photos MUST use application-generated names and be stored through the application's file storage
  abstraction. Records MUST hold image references, not image binaries (D-COACH.6).
- **FR-057**: Photos MUST be private: retrievable only by their authenticated owner whose account is active. That
  includes Deactivated and Suspended Coaches and Coaches without eligibility, for read-only viewing (OD-1, OD-3). No
  public address or public profile publication may exist in Feature 002.
- **FR-058**: Users MUST be able to preview a selected photo locally, save or cancel explicitly, replace and remove a
  saved photo (subject to FR-052), and see an initials avatar when no photo exists.
- **FR-059**: A draft photo MUST be stored privately, MUST become the profile photo on activation, and MUST be removed
  when the draft is discarded.
- **FR-060**: A failed replacement MUST keep the previously saved photo. Failures in file storage or record updates MUST
  leave saved state consistent.
- **FR-061**: Replaced, removed, discarded and orphaned images MUST be cleaned up safely.
- **FR-062**: A professional photo MUST NOT establish or imply identity verification.
- **FR-063**: The interface MUST give immediate feedback for unsupported type and size consistent with FR-054, and MUST
  release local previews when they are replaced, cancelled or no longer needed, including when the signed-in account
  changes.

#### H. Profile completeness and readiness checklist (D-COACH.5, D4.7)

- **FR-064**: Profile completeness MUST use these approved weights:

  | Component | Weight | Contributes when |
  |---|---:|---|
  | Headline | 15% | A valid headline is saved (FR-015) |
  | Professional introduction | 20% | A valid introduction is saved (FR-015) |
  | Languages | 10% | At least one supported language is saved |
  | Learning areas | 10% | At least one supported learning area is saved |
  | Skills | 15% | 1–12 valid unique skills are saved |
  | Professional photo | 10% | A valid photo is saved (FR-054) |
  | Experience | 10% | Non-empty valid experience is saved |
  | Education | 3% | Non-empty valid education is saved |
  | Certifications | 2% | Non-empty valid certifications are saved |
  | Portfolio links | 5% | At least one valid link is saved |
  | **Total** | **100%** | Required items 70%, optional items 30% |

- **FR-065**: A component MUST contribute its full weight only when its presence and validity conditions are met, and
  nothing otherwise (no partial credit).
- **FR-066**: The backend MUST calculate completeness from saved information only. Unsaved edits MUST NOT affect it.
  Removing optional information MUST reduce it. Users MUST NOT be able to set it.
- **FR-067**: Completeness MUST be independent from activation, eligibility, verification, reputation, ranking and
  coaching quality. It MUST NOT be presented as any of these. No gate may require optional information through
  completeness.
- **FR-068**: The Coach MUST see improvement suggestions for missing components. Completeness and checklist states MUST
  be conveyed by text and not by colour alone.
- **FR-069**: The readiness checklist MUST contain, in order: (1) Complete professional profile setup, (2) Verify
  identity, (3) Create first coaching service, (4) Set availability. Item 1 MUST be complete only after successful
  activation, as confirmed by the backend. Items 2–4 MUST show Coming soon and MUST NOT be shown complete. The backend
  MUST be authoritative for checklist results.
- **FR-070**: If onboarding shows a progress or completeness indicator, it MUST be derived from saved draft information
  using the same weights. It MUST NOT be presented as the Coach profile's completeness.

#### I. Workspaces and navigation (D-COACH.7)

- **FR-071**: Learner and Coach workspaces MUST be dedicated experiences under the same authenticated account. `/home`
  MUST remain the default signed-in destination (F001 FR-097). The existing `/coach/*` routes from `ff079d7` MUST be
  preserved unless an approved technical plan establishes a justified change (approved inference I-4). Coach routes
  fall into three categories (corrected 2026-12-10, M-8):
  - *Public Coach informational pages*, including `/become-a-coach`: available to guests and signed-in users. They
    show no Coach, draft or account information, and offer sign-in and sign-up actions to guests or the entry for
    their status (FR-073) to signed-in users.
  - *Protected onboarding routes*: require an authenticated, active account. Guests are sent to `/login`.
  - *Protected Coach workspace and management routes* (Dashboard, professional profile, lifecycle management):
    require an authenticated, active account and return only what the backend permits for the user's state (FR-079).
    Guests are sent to `/login`.
- **FR-072**: Switching workspaces MUST NOT require signing out and MUST NOT change permissions.
- **FR-073**: Coach workspace entry MUST follow backend-confirmed status:

  Rows are evaluated top to bottom; the first match applies.

  | Backend-confirmed state | Coach workspace entry |
  |---|---|
  | Account not active | Account-level restrictions apply (FR-004); no Coach access |
  | Suspended (any persisted status, any eligibility) | Restricted read-only interface: suspension status, a generic explanation that participation is restricted, saved profile, existing photo, and which capabilities are unavailable; no confidential restriction information (OD-1, FR-090) |
  | Active or Paused, without Coach eligibility | Read-only profile and status interface explaining that Coach capabilities are currently unavailable; pause (Active only) and deactivate available (OD-3) |
  | Deactivated (with or without eligibility) | Limited management interface: status, read-only profile; reactivate offered only while eligibility holds |
  | Active, with eligibility | Coach Dashboard |
  | Paused, with eligibility | Coach Dashboard showing paused status |
  | Unfinished draft | Resume onboarding |
  | No Coach profile and no draft | Onboarding introduction |

- **FR-074**: Reloading any authorized Coach page MUST restore persisted information from the backend. No Coach
  behaviour may depend on in-memory state surviving a reload.
- **FR-075**: Navigation, the workspace switcher and available actions MUST reflect backend-confirmed status. The
  current workspace MUST be identified accessibly. Actions that are unavailable in the current state MUST NOT be
  offered as working, enabled actions. Where an unavailable action is shown, it MUST be accompanied by a plain-language
  explanation and MUST NOT imply that it succeeded or will happen later. This includes Activate when activation is
  unavailable (FR-013). Hiding or disabling an action never replaces backend enforcement (FR-105).
- **FR-076**: Direct navigation to a Coach page that is not permitted for the user's status MUST return no
  unauthorized data from the backend. The interface MUST present the entry appropriate to the user's status.
- **FR-077**: Services, bookings, availability, messages and earnings MUST remain honest placeholders (Coming soon or
  honest empty states). The Dashboard metrics Active Services, Upcoming Sessions, Booking Requests and Total Earnings
  MUST show Coming soon states instead of 0 counts or ₱0.00 (OD-4c). Operational figures MUST NOT be presented as real
  data. The existing visual direction and Dashboard structure MUST be preserved where practical.
- **FR-078**: Session expiry during Coach workflows MUST follow Feature 001 session behaviour. Saved draft and profile
  information MUST never be lost because of expiry.

#### J. Coach lifecycle (D4.6, D-COACH.7)

- **FR-079**: Effective Coach capabilities MUST be derived from four separate inputs:
  1. the account status (Feature 001);
  2. any **administrative restriction** (FR-088);
  3. the persisted **participation status**: Active, Paused or Deactivated, changed only by activation and voluntary
     transitions;
  4. current **Coach eligibility** (FR-011).

  The conceptual **lifecycle status** shown to the Coach is Suspended while a restriction applies; otherwise it is the
  participation status. Losing eligibility is not a lifecycle status, and it never changes the participation status
  (FR-102). Precedence runs: account status, then restriction, then eligibility, then participation status. The
  technical representation is decided in planning (UD-9).

  The matrix covers every state an active account can be in for Feature 002, including accounts that are not yet
  Coaches (completed 2026-12-10, M-4). Columns:
  - **None**: no Coach profile and no draft;
  - **Draft**: an unfinished onboarding draft, no Coach profile;
  - **Active** and **Paused**: that participation status, with current eligibility, not Suspended;
  - **Deactivated**: with or without eligibility, not Suspended;
  - **Suspended**: any participation status, any eligibility;
  - **No elig.**: Active or Paused without current eligibility, not Suspended;
  - **Acct. inactive**: the account status is not active (any Coach state).

  Action kinds are marked in the first column: *(E)* eligibility-dependent, requiring current Coach eligibility
  (FR-011) in addition to the listed state; *(R)* participation-reducing, available without eligibility (FR-080).

  | Capability | None | Draft | Active | Paused | Deactivated | Suspended | No elig. | Acct. inactive |
  |---|---|---|---|---|---|---|---|---|
  | Learner workspace | Yes | Yes | Yes | Yes | Yes | Yes | Yes | No (F001 rules) |
  | Start onboarding (create a draft) | Yes | No (one draft only) | No | No | No | No | No | No |
  | View and resume own draft | No | Yes | No | No | No | No | No | No |
  | Save draft, Save and exit, manage draft photo | No | Yes | No | No | No | No | No | No |
  | Discard own draft | No | Yes | No | No | No | No | No | No |
  | Initial activation *(E)* | No | Yes, if eligible (FR-009) | No | No | No | No | No | No |
  | Full Coach Dashboard *(E)* | No | No | Yes | Yes | No | No | No | No |
  | View completeness and suggestions *(E)* | No | No | Yes | Yes | No | No | No | No |
  | View readiness checklist *(E)* | No | No | Yes | Yes | No | No | No | No |
  | View own verification statuses (private) *(E)* | No | No | Yes | Yes | No | No | No | No |
  | View own saved professional profile (read-only) | No | No | Yes | Yes | Yes | Yes | Yes | No |
  | View own professional photo | No | No | Yes | Yes | Yes | Yes | Yes | No |
  | View own lifecycle status and explanation | No | No | Yes | Yes | Yes | Yes, generic only (FR-090) | Yes | No |
  | Edit professional profile *(E)* | No | No | Yes | Yes | No | No | No | No |
  | Upload, replace or remove profile photo *(E)* | No | No | Yes | Yes | No | No | No | No |
  | Pause *(R)* | No | No | Yes | No | No | No | Yes, if Active | No |
  | Voluntarily deactivate *(R)* | No | No | Yes | Yes | No | No | Yes | No |
  | Resume *(E)* | No | No | No | Yes | No | No | No | No |
  | Reactivate *(E)* | No | No | No | No | Yes, if eligible | No | No | No |
  | Future public discovery | No | No | Subject to production eligibility | No | No | No | No | No |
  | Future new booking opportunities | No | No | Subject to production eligibility | No | No | No | No | No |

  Rules for reading the matrix:
  - The "None" and "Draft" columns depend only on the account being active; eligibility affects only initial
    activation. Administrative restrictions apply to Coach profiles, not drafts.
  - Viewing the draft photo is part of viewing the draft. The draft progress indicator follows FR-070.
  - Completeness, checklist and verification-status views are parts of the full Coach Dashboard and follow its
    availability (FR-102): only eligible Active and Paused Coaches have them (developer-approved final capability
    matrix decision, 2026-12-10).
  - A Coach in any status can never start onboarding again (FR-042); the "Start onboarding" row shows this.
  - For a Suspended Coach, the "Suspended" column applies regardless of eligibility and participation status.
  - Corrective-action, support and obligation-resolution capabilities for Suspended Coaches are outside Feature 002
    (OD-1).
  - The matrix introduces no capability beyond those defined elsewhere in this specification.
  - The backend enforces every cell (FR-105), including against concurrent and stale requests (FR-109).
- **FR-080**: The only voluntary transitions are:
  - Pause: Active → Paused;
  - Resume: Paused → Active, which requires current eligibility (FR-011);
  - Deactivate: Active or Paused → Deactivated;
  - Reactivate: Deactivated → Active, which requires current eligibility (FR-011).

  Each MUST require explicit confirmation that states its consequences. No user-provided reason is required (approved
  inference I-2).

  The participation-reducing transitions (pause, deactivate) remain available without eligibility. Every voluntary
  transition MUST be denied while a restriction applies or the account is not active. All other voluntary transitions
  MUST be denied.
- **FR-081**: Reactivation MUST restore the existing Coach profile and its information. It MUST NOT create a duplicate
  or require repeating onboarding.
- **FR-082**: Professional information MUST be preserved through pause, deactivation and suspension, subject to
  privacy and retention policies (UD-7).
- **FR-083**: Paused, Deactivated and Suspended Coaches, and Coaches without current eligibility, MUST be identifiable
  as ineligible for future public discovery and future new coaching opportunities. Feature 002 provides no discovery or
  booking, but this information MUST be available to future features for this rule.
- **FR-084**: Lifecycle changes MUST NOT automatically cancel existing confirmed obligations. Feature 002 creates no
  obligations; the rule is recorded for future features.
- **FR-085**: Every activation, voluntary transition and restriction change MUST be persisted and recorded privately,
  including any lifecycle change resulting from a restriction change. Each record MUST hold:
  - the Coach profile;
  - previous and new status;
  - actor category (owner, authorized administrator or system);
  - time;
  - for activation, the route used (for example, the development exception, FR-104);
  - for administrative actions, the reason category.

  Changes in eligibility are not transitions and MUST NOT be recorded as status changes. Coaches MUST NOT be able to
  edit or delete these records, and no user-facing operation may do so. Audit retention is unresolved (UD-7).

  Separately from these records, each Coach profile MUST carry its **activation basis** (for example, the development
  exception) for its whole lifetime (corrected 2026-12-10, M-1). The activation basis:
  - is set by the system at activation and is system-managed;
  - MUST NOT be modifiable by the Coach or through profile updates, lifecycle actions, onboarding or any other
    user-facing operation;
  - MUST remain available independently of audit record retention (UD-7);
  - MUST NOT be converted from the development exception to production eligibility by any Feature 002 workflow
    (FR-104).
- **FR-086**: Lifecycle management MUST be placed within the professional profile management experience, not in a
  separate settings module.
- **FR-087**: The Coach workspace MUST show the current lifecycle status accurately, with a plain-language explanation
  of what it means and which actions are available. When eligibility is lost, it MUST explain that Coach capabilities
  are currently unavailable, without claiming the Coach was paused, deactivated or suspended.

#### K. Administrative restrictions (D4.5, D4.6, D4.8)

- **FR-088**: The system MUST persistently represent administrative restrictions on Coach participation (lifecycle
  status Suspended) for safety, security, fraud, eligibility or policy reasons. The restriction MUST stay independent
  from the voluntary participation status, and the backend MUST enforce it (FR-105). Only authorized actors may apply
  or lift a restriction. Coaches can never do either. Feature 002 establishes the representation and enforcement, not
  an operational mechanism for applying or lifting (FR-106).
- **FR-089**: While a restriction applies, no voluntary transition may change the lifecycle status or restore
  participation. A restriction MUST take precedence over the underlying voluntary status and over eligibility.
- **FR-090**: Each application and lifting of a restriction MUST be recorded internally with the actor category, time,
  action and reason category (FR-085). Restriction confidentiality (corrected 2026-12-10, CR-1):
  - *A Suspended Coach MAY receive only*: their own suspension status; a generic explanation that their Coach
    participation is restricted; their permitted read-only professional profile and photo (FR-079); and information
    about which capabilities are unavailable.
  - *A Suspended Coach MUST NOT receive*: internal reasons; reason categories; investigation records; reporter
    information; administrative actor details; raw restriction records; internal lifecycle audit records; or any other
    confidential administrative information.

  The backend MUST exclude the confidential items from every Coach-facing response entirely, including errors and
  denials; hiding them in the interface is not sufficient. Internal restriction and audit records MUST be accessible
  only to authorized internal mechanisms. Feature 002 provides none outside controlled test fixtures (FR-106).
- **FR-091**: Full administrative review, reporting, investigation, appeal and moderation interfaces are excluded from
  Feature 002.
- **FR-092**: Enforcement MUST be authorized, proportionate and recorded (D4.8). Feature 002 MUST NOT invent legal
  policies, service rules or claims that users accepted policies that do not exist.
- **FR-106** *(added 2026-12-10, OD-2)*: Feature 002 MUST NOT provide any of the following:
  - an administrative dashboard;
  - an operational endpoint for applying or lifting restrictions;
  - a developer-facing command for operational suspension management;
  - investigation, reporting or appeal workflows.

  Restricted Coach states MUST be established only through controlled test fixtures and isolated test mechanisms, for
  verification. The future operator authorization mechanism MUST NOT be established prematurely.
- **FR-107** *(added 2026-12-10, OD-2)*: The restriction foundation MUST support these rules for future authorized
  lifting, and tests MUST demonstrate them through isolated test mechanisms:
  - the underlying voluntary participation status is preserved;
  - eligibility is rechecked before Active capabilities are allowed, and they are withheld when it is not satisfied;
  - a previously Deactivated Coach is never automatically restored to Active;
  - the restriction change and any resulting lifecycle change are recorded (FR-085).

#### L. Verification and trust foundations (D4.3, D4.4, D4.7)

- **FR-093**: Activation, email verification, identity verification, credential verification, mobile verification,
  financial verification and marketplace eligibility MUST be treated as independent concepts. None implies another.
- **FR-094**: The system MUST be able to represent identity, credential, mobile and financial verification statuses for
  a Coach independently. In Feature 002 every such status MUST remain "not verified", because no verification workflow
  exists. Users MUST NOT be able to set any of them. The technical representation is decided in planning (UD-9).
- **FR-095**: Coaches MAY see their own verification statuses privately, shown honestly (for example, "Identity
  verification — Coming soon"). No public trust badge may be shown.
- **FR-096**: No screen may show fabricated ratings, reviews, completed-session counts, verification badges, New Coach
  indicators or other reputation information. Verification MUST NOT be described as a guarantee of safety or coaching
  quality.
- **FR-097**: Sensitive verification information MUST remain private to the Coach and authorized persons.
- **FR-098**: Future credential verification MUST apply to specific evidence or qualifications. Feature 002 MUST NOT
  verify, or present as verified, any professional claim.
- **FR-099**: Onboarding and profile management MUST NOT include any control or wording that records or implies
  acceptance of Terms, Coach agreements, consent or other legal policies. Those policies are unresolved (UD-3).

#### M. Baseline reconciliation and Feature 001 supersession (EX-002.1, D-COACH.2, D-COACH.7)

- **FR-100**: The CEO-approved visual direction of `ff079d7` MUST be preserved. Its behaviour MUST be brought into
  conformance with this specification, closing every gap in "Existing UI Baseline". The baseline is not a completed
  implementation.
- **FR-101**: The Feature 001 UI-contract entries listed in "Feature 001 Contract Supersession" are superseded for
  Feature 002 as recorded there. Feature 001 specification files MUST NOT be modified.

### Security and Privacy Requirements *(mandatory — Constitution Principle IV)*

- **SPR-001**: Drafts, Coach profiles, photos and verification statuses MUST be accessible only to their owner and to
  authorized persons. Internal lifecycle records and restriction records MUST NOT be accessible to the Coach they
  concern; the Coach receives only the status information permitted by FR-090. Requests for another account's
  resources MUST be denied without revealing whether they exist.
- **SPR-002**: All input MUST be treated as untrusted and validated by the backend. Protected fields submitted in any
  request MUST be rejected or ignored (FR-049).
- **SPR-003**: Only the information defined in FR-015 and FR-016 is collected for the Coach profile. Each item serves
  the defined purpose of a professional Coach profile. No date of birth, identity document or evidence file is
  collected (FR-012).
- **SPR-004**: Uploaded files MUST be treated as untrusted. Their content is verified (FR-054), they are never executed
  or served as active content, and decoding is bounded by the approved dimension limits.
- **SPR-005**: Location and other unnecessary metadata MUST be removed from stored photos (FR-055).
- **SPR-006**: Logs and error responses MUST NOT include profile content, photo content, restriction reasons or other
  personal information beyond what is necessary.
- **SPR-007**: New state-changing operations MUST use the existing Feature 001 session, CSRF and no-store protections.
- **SPR-008**: Write operations, including photo uploads, MUST be rate-limited consistently with Feature 001's
  conventions (approved inference I-5). The limits are set in planning.
- **SPR-009**: The development activation configuration MUST be disabled by default in committed configuration. It
  MUST contain no secrets in version control, and only fictional accounts may be designated.
- **SPR-010**: Lifecycle, restriction and audit records MUST be access-restricted to authorized internal mechanisms.
  Coach-facing responses, including error and denial responses, MUST contain only the status information permitted by
  FR-090 and none of the confidential items it lists.
- **SPR-011**: Development MUST support compliance with the Data Privacy Act of 2012 (RA 10173). Retention, deletion and
  data subject rights for Coach information are unresolved (UD-7). Technical implementation does not establish legal
  compliance.
- **SPR-012** *(added 2026-12-10, OD-1 to OD-3)*: Authorization decisions for Coach capabilities MUST be made by the
  backend at request time, from the current account status, restriction, participation status and eligibility. They
  MUST NOT be trusted from client-held state, cached permissions or the selected workspace.

### Testing Requirements *(mandatory — Constitution Principle V, D-COACH.8)*

Test-first development applies to security-critical and data-integrity functionality: activation, eligibility gating,
ownership, protected fields, concurrency, photo validation, lifecycle and restriction precedence. Existing tests MUST
NOT be weakened, removed or bypassed. Failed tests are investigated, not weakened.

**Backend (automated, isolated)**

- **TR-001**: Migration safety and database constraints, including one Coach profile and one draft per account. All
  testing is non-destructive to existing development accounts and personal profiles.
- **TR-002**: Account–Coach relationships, Learner-capability preservation, and account-restriction precedence.
- **TR-003**: Draft creation, retrieval, update, step saving, resumption and discard (including draft photo cleanup).
  Draft-time enforcement of maximum lengths and counts versus deferred minimums, including rejection of a 1- or
  51-character skill in a saved draft.
- **TR-004**: Atomic activation, duplicate prevention (repeated and simultaneous requests), draft consumption only on
  success, and draft preservation on failure. Also (FR-109):
  - concurrent activation and discard of the same draft: exactly one succeeds, never both;
  - activation validates the current saved draft, not the client's last-seen version;
  - eligibility or account status lost between Review and activation: activation denied, draft preserved;
  - positive case: a single valid activation succeeds and creates exactly one profile with its activation basis.
- **TR-005**: Required and optional field validation at every boundary, using exact limit, one below and one above:
  headline 5/80, introduction 40/600, skill name 2/50 (for suggested and custom skills alike), skills 1/12,
  experience 1,000, education 500, certifications 500, links 3 and 2,048 characters. Also:
  - a direct request that labels an invalid skill as suggested is rejected (BL-2);
  - skill names containing markup are stored and returned as plain text, never interpreted;
  - case-insensitive skill uniqueness;
  - whitespace handling and link schemes;
  - the 16-language catalog: each accepted, with rejection of an unknown value, a custom free-text value, a duplicate
    and an empty selection;
  - the six learning areas;
  - duplicate links rejected after normalization, while links differing in path case or meaningful query parameters
    are accepted.
- **TR-006**: Ownership (cross-account denial without existence disclosure), unauthenticated denial, and rejection of
  protected fields.
- **TR-007**: Concurrent and stale request protection (FR-035, FR-109), with positive and negative cases:
  - a stale draft or profile save is rejected and the newer data preserved; a current save succeeds;
  - a save from an old tab after discard does not recreate the draft;
  - a stale save does not overwrite a newer replacement draft;
  - no draft can be created or saved after activation;
  - a profile save submitted after a restriction or loss of eligibility takes effect is denied, with the saved profile
    unchanged;
  - a failed operation leaves the last committed information intact, with no partial change.
- **TR-008**: Development activation:
  - permitted for an eligible designated fictional account under approved local conditions;
  - denied when the flag is disabled;
  - denied outside the local environment even with the flag enabled;
  - denied for non-designated accounts;
  - denied for unauthenticated and non-active accounts;
  - denied for invalid onboarding information;
  - duplicate-safe;
  - rejects verification assignments.

  Production activation is always denied (FR-008).
- **TR-009**: Photo handling:
  - accepted JPEG, PNG and WebP;
  - rejected SVG, animated images, renamed non-images, and files of 2,097,153 bytes or more;
  - dimension boundaries 127/128 and 4,096/4,097 pixels;
  - metadata (GPS) removal;
  - owner-only retrieval;
  - replacement, removal, failed replacement, cleanup, and storage or record failure consistency;
  - conflicting photo operations (concurrent replacements, replacement against removal): no referenced image is
    deleted, the saved information never references a missing image, and no unreferenced image remains (FR-109);
  - a photo write completing after a restriction or loss of eligibility is rejected, with the previous photo kept.

  Isolated test file storage is required.
- **TR-010**: Completeness calculation for each component present and absent, 70% after activation, 100% maximum,
  reduction on removal, and only saved data counted. Checklist states before and after activation; items 2–4 never
  complete.
- **TR-011**: Lifecycle transitions and eligibility:
  - every permitted and non-permitted lifecycle transition;
  - eligibility required for resume and reactivation;
  - pause and deactivate still permitted without eligibility;
  - reactivation without duplication;
  - transition records, including the activation route;
  - concurrent transitions (for example, Pause with Deactivate, or two Resume requests): the final status is one that
    the permitted transitions allow, and records match exactly the committed transitions (FR-109);
  - the activation basis cannot be changed through profile updates, lifecycle actions, onboarding or any other
    user-facing request, and remains present on the profile (FR-085, M-1).

  Eligibility loss is tested for every supported cause: flag disabled, designation removed, non-local environment. For
  each, confirm the persisted status and saved information are unchanged and the matrix capabilities are denied.
  Eligibility restoration must not resume or reactivate a Coach automatically, and must not lift a restriction.
  Production eligibility is never satisfied in Feature 002, and development-created profiles must not automatically
  acquire it.
- **TR-012**: Administrative restrictions, established only through controlled test fixtures:
  - precedence over every voluntary transition and over eligibility;
  - denial of user-initiated restriction changes and self-assigned administrative permissions;
  - restriction records;
  - account-restriction precedence;
  - the OD-1 Suspended matrix: the allowed read-only profile, photo and status views, and denial of the Dashboard,
    editing, photo writes, lifecycle actions and onboarding;
  - the FR-107 lifting rules: underlying status preserved, eligibility rechecked, Deactivated never restored to
    Active, changes recorded;
  - restriction confidentiality (FR-090, CR-1): positive checks that a Suspended Coach receives their suspension
    status, the generic explanation, their read-only profile and photo, and the list of unavailable capabilities;
    negative checks that no workspace, profile, photo, status, denial or error response contains an internal reason,
    reason category, investigation record, reporter information, administrative actor details, raw restriction
    record or internal lifecycle audit record;
  - a restriction committed during a concurrent voluntary transition or profile save prevails, and the voluntary
    operation does not commit afterwards (FR-109).
- **TR-013**: Tests MUST use isolated test databases and file storage. In-memory SQLite is permitted for behaviour that
  does not depend on the production database engine. Production-equivalent MySQL verification, against a separate,
  isolated MySQL test database, MUST cover (corrected 2026-12-10, M-6):
  - uniqueness constraints (one Coach profile and one draft per account);
  - concurrent activation;
  - the transactional and locking behaviour the plan relies on;
  - conflicting and stale requests (FR-109);
  - other database-specific constraints the plan introduces.

  SQLite results MUST NOT be reported as evidence of MySQL concurrency behaviour. The existing development database
  MUST never be used for tests. Creating the isolated MySQL test database or account requires developer approval (see
  Dependencies). No destructive command may be run against development data.

**Frontend (automated and browser)**

- **TR-014**: ESLint, TypeScript type check and production build MUST pass.
- **TR-015**: Real-browser journeys against the real backend with fictional accounts:
  - onboarding with step saves, Save and exit, resume on a second browser, and discard;
  - application-controlled navigation away from onboarding with unsaved changes, from each surface listed in FR-108
    (including Sign Out): the dialog with cancel, leave, Save and exit, and failed Save and exit; no dialog without
    changes;
  - browser-controlled navigation with unsaved changes, with documented limits (D-TECH.11): on reload or tab close a
    native leave warning is requested where the browser supports it, and its appearance is recorded per tested
    browser, not asserted as guaranteed (M-3); browser Back and Forward between application pages are exercised and
    their actual behaviour is recorded, with no dialog or warning required;
  - previously saved draft information is intact after every browser-controlled navigation;
  - mandatory authentication and authorization redirects (session expiry, an account no longer active, a change in
    permitted Coach capabilities) proceed without the unsaved-changes dialog, and the unsaved input is not shown
    again;
  - activation under approved local conditions, and the denial messaging with no enabled Activate action when
    activation is unavailable (FR-013);
  - reload restoration on every protected Coach page the user is authorized to view (FR-074).
- **TR-016**: The profile editing modal: open, Save, Cancel, unsaved-change confirmation on dismissal and
  application-controlled navigation, browser-controlled navigation with its documented limits and security-driven
  redirects (FR-045, FR-108, D-TECH.11), validation, failed save, conflicting save, and focus management.
- **TR-017**: Photo management: preview, client-side rejection, save, cancel, replace, remove, initials fallback.
- **TR-018**: Workspace switching and entry for each row of FR-073, including Suspended and eligibility-lost Coaches.
  Lifecycle controls with confirmations. Restricted, limited and eligibility-lost interfaces, including the absence of
  confidential restriction information in the Suspended interface. No repeated onboarding for Coaches in any status.
  States that cannot be reached through ordinary journeys (Suspended, eligibility lost) are verified in the browser
  against an isolated browser-test backend with controlled fixtures (corrected 2026-12-10, M-2). That backend MUST NOT
  use the development database. Its setup is decided in planning and requires developer approval (see Dependencies).
- **TR-019**: Session expiration during Coach workflows; guest access to every protected onboarding, workspace and
  management route (redirected to `/login`, no Coach information shown); guest and signed-in access to the public
  Coach informational pages, including `/become-a-coach` (FR-071); and unauthorized direct navigation.
- **TR-020**: Responsive layouts with no horizontal overflow at 320, 375, 768, 1024 and 1440 px. Keyboard-only
  operation with visible focus. Accessible validation and status announcements. The modal's focus containment and
  return.
- **TR-021**: Honesty checks: no fabricated verification, ratings, sessions, milestones or operational data on any
  Coach page. Active Services, Upcoming Sessions, Booking Requests and Total Earnings show Coming soon, with no 0 or
  ₱0.00 values.

**Regression, manual verification and reporting**

- **TR-022**: Applicable Feature 001 regression verification, including the authentication harness and profile
  journey, with no weakened assertions. Harness assertions may be updated only where a superseded contract entry
  changed approved behaviour (see Feature 001 Contract Supersession).
- **TR-023**: The unresolved Feature 001 KI-1 (intermittent protected-route redirection) MUST be included in regression
  coverage for Coach routes, without assuming its root cause.
- **TR-024**: Manual verification: screen reader on onboarding, the modal and lifecycle confirmations; forced colours;
  and developer acceptance of each increment.
- **TR-025**: Test reports MUST distinguish passed, failed, deferred and untested requirements.
- **TR-026**: Outstanding production prerequisites MUST be tracked in the Pre-release Checklist below. Development
  integration readiness and public release readiness are separate milestones.
- **TR-027** *(added 2026-12-10, OD-1, OD-3)*: The FR-079 effective-capability matrix is tested on the backend through
  direct requests, independently of the frontend. Combinations cover:
  - non-Coach states: no profile and no draft; unfinished draft (with and without eligibility);
  - participation status: Active, Paused, Deactivated;
  - restriction: present or absent;
  - eligibility: held or lost;
  - account status: active or not active.

  Every capability cell must be allowed or denied as specified, and no workspace switch or direct address bypasses a
  denial.
- **TR-028** *(added 2026-12-10, OD-2)*: Review and tests confirm that no administrative dashboard, operational
  restriction or lifting endpoint, or developer-facing suspension command exists. Restricted states in tests are
  created only through controlled fixtures in isolated test environments.
- **TR-029** *(added in final corrections, BL-3)*: Upload and information-exposure security, with positive and negative
  cases:
  - SPR-004: a valid photo is retrieved by its owner as an image only, with responses that prevent it from being
    interpreted or executed as active content; files with embedded script, polyglot or disguised content are rejected;
    photo retrieval responses do not disclose storage paths;
  - SPR-006: logs and error responses produced by validation failures, denied requests and forced internal failures
    contain no profile content, photo content, restriction reasons or other confidential restriction details, and no
    internal exception details are returned to the user.
- **TR-030** *(added in final corrections, BL-3)*: Session protections, with positive and negative cases:
  - SPR-007: every new state-changing Coach operation is rejected without a valid CSRF token and succeeds with one;
    private Coach responses (drafts, profiles, photos, status) are marked not to be stored by caches;
  - SPR-008: write operations, including photo uploads, are rate-limited as planned. Requests beyond the limit are
    rejected, and ordinary request variations (for example, repeated sessions of the same account, or alternating
    operations) do not bypass the limit.
- **TR-031** *(added in final corrections, BL-3)*: Development activation configuration (SPR-009), with positive and
  negative cases:
  - development activation is disabled by default in committed configuration, and activation is denied when it is not
    explicitly enabled;
  - enabling it outside the local environment never authorizes activation;
  - enabling it never marks any verification as verified, never satisfies production eligibility, and never grants
    marketplace capability;
  - committed configuration contains no secrets and designates no real accounts.

### Key Entities

- **Account** *(existing, Feature 001)*: sign-in identity with account status (`active` and `suspended`; only
  `active` permits access) and email-verification state. It owns at most one Coach Onboarding Draft and at most one
  Coach Profile.
- **Personal Profile** *(existing, Feature 001)*: the account name and personal details. Coach experiences show the
  name read-only. It stays distinct from professional information.
- **Coach Onboarding Draft**: private, unfinished professional information for one account. It holds the saved step,
  partially valid onboarding information and an optional draft photo. Saves based on outdated information are
  detectable and rejected (FR-035, FR-109). It is consumed by successful activation or removed by discard.
- **Coach Profile**: the single persistent professional profile of an account. It holds the onboarding information,
  an optional photo, the persisted voluntary **participation status** (Active, Paused or Deactivated), and its
  system-managed **activation basis** (FR-085). Saves based on outdated information are detectable and rejected
  (FR-035, FR-109). It is created only by activation and never duplicated. Its participation status changes only
  through activation and voluntary transitions, never because eligibility changed.
- **Professional Photo**: a private, validated, metadata-stripped image belonging to a draft or Coach Profile. Its
  storage arrangement is decided in planning, within FR-056.
- **Language** (an extensible catalog of 16 approved values, FR-019) and **Learning Area** (six approved values,
  FR-017): supported value sets selected by the Coach.
- **Skill**: a suggested or custom skill name attached to a draft or profile, unique case-insensitively within it.
- **Portfolio Link**: up to three `http` or `https` addresses attached to a draft or profile.
- **Lifecycle Transition Record**: an internal record of each activation (including its route), voluntary transition
  and restriction change: previous and new status, actor category, time, and reason category where applicable. It
  cannot be modified or deleted by Coaches or through any user-facing operation, and it is not returned to the Coach
  it concerns (FR-090). Eligibility changes are not recorded as transitions.
- **Administrative Restriction**: a persistent restriction on Coach participation, independent from the participation
  status, with internal applied and lifted records (actor category, time, reason category). While it applies, the
  lifecycle status is Suspended and it overrides both the participation status and eligibility. Its internal details
  are confidential (FR-090). In Feature 002 it is created only by controlled test fixtures (FR-106).
- **Coach Eligibility** *(derived, evaluated at request time)*: whether production eligibility (never satisfied in
  Feature 002) or the development exception conditions currently hold (FR-011). It is not stored as a status.
- **Effective Coach Capabilities** *(derived)*: the permitted actions, calculated from account status, restriction,
  eligibility and participation status (FR-079). The backend enforces them on every request.
- **Verification Status** (per type: identity, credential, mobile, financial): independent, not user-settable, and
  always "not verified" in Feature 002.
- **Profile Completeness** *(derived)*: the weighted percentage calculated by the backend from saved information.
- **Readiness Checklist** *(derived)*: four milestones. Only item 1 can be complete in Feature 002.
- **Development Activation Designation** *(configuration)*: the local-only enablement flag and the list of designated
  fictional accounts. It is not data a user can change.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Under approved local conditions, a designated fictional account can complete all four steps, activate,
  and reach the Coach Dashboard. After a reload and on a second browser, 100% of saved profile values are shown
  unchanged.
- **SC-002**: In every tested case, a draft saved at any step resumes on another browser at the saved step with 100% of
  saved values.
- **SC-003**: Across repeated and simultaneous activation attempts in automated tests, the number of duplicate Coach
  profiles is 0. This holds both in the isolated test environment and in the production-equivalent database
  verification of TR-013, which covers uniqueness, concurrent activation, conflicting requests and the
  database-specific constraints the plan relies on. Results from a different database engine do not count towards
  the production-equivalent result.
- **SC-004**: Activation, resume and reactivation are denied in 100% of the tested non-permitted conditions in TR-008
  and TR-011, and production activation succeeds in 0 tests.
- **SC-005**: Displayed completeness equals the weight-table sum for 100% of tested component combinations, ranges from
  70% (required only) to 100%, and changes only after a confirmed save.
- **SC-006**: 0 Coach pages or responses show a fabricated verification status, badge, rating, session count,
  completed milestone, or operational figure presented as real data.
- **SC-007**: 0 successful cross-account access attempts, protected-field modifications or self-assigned
  verification, lifecycle, restriction or administrative changes occur across the automated security tests.
- **SC-008**: 100% of tested photos with embedded location metadata are stored without it, and 0 orphaned image files
  remain after the tested replace, remove, discard, failed-save and failed-storage scenarios.
- **SC-009**: Onboarding, the editing modal, photo management and lifecycle confirmations can be completed by keyboard
  alone with visible focus, and show no horizontal overflow at 320, 375, 768, 1024 and 1440 px widths.
- **SC-010**: In every tested combination of participation status, restriction, eligibility and account status, the
  Coach workspace entry, available actions and backend responses to direct requests match FR-073 and FR-079 (100% of
  matrix cells), and voluntary actions never change the status of a Suspended Coach.
- **SC-011**: Feature 001 regression suites pass with no weakened assertions. Coach routes are included in the KI-1
  coverage, and any recurrence is reported, not hidden.
- **SC-012**: Every requirement is reported as passed, failed, deferred or untested at closure, with no unreported
  skipped check.
- **SC-013**: The developer accepts each of Increments 1–5 before it is closed.
- **SC-014** *(added 2026-12-10)*: In 100% of tested eligibility-loss and restoration cases, the persisted participation
  status and saved professional information are unchanged. The number of automatic resumptions, reactivations or
  restriction liftings caused by eligibility changes is 0.
- **SC-015** *(added in final corrections, BL-1)*: Across all concurrency and stale-request tests (TR-004, TR-007,
  TR-009, TR-011, TR-012 and the production-equivalent verification of TR-013), the number of duplicate profiles or
  drafts, recreated discarded drafts, silently overwritten saves, inconsistent statuses, unmatched lifecycle records,
  deleted-but-referenced or orphaned images, and voluntary actions committed after a restriction is 0.
- **SC-016** *(added in final corrections, CR-1)*: Across all tested Coach-facing responses to Suspended Coaches,
  including errors and denials, the number of responses containing an internal reason, reason category, investigation
  record, reporter information, administrative actor details, raw restriction record or internal lifecycle audit
  record is 0.

## Assumptions

- Feature 001 is integrated into `dev`, and its account, session, CSRF, rate-limit, personal-profile and route-guard
  behaviour is reused unchanged. Its outstanding pre-release items remain tracked in Feature 001's `closure.md`.
- Only fictional accounts are used in development and verification. Existing `brightpath_dev` accounts and personal
  profiles are preserved.
- The exact method of counting characters (for example, user-perceived characters) is fixed in planning, identical on
  frontend and backend, within approved inference I-1.
- Final route and API contracts are defined in planning, within approved inference I-4.
- The exploratory suggested-skill lists are provisional content. Suggested skills are a convenience, not a closed
  taxonomy and not a trusted category (FR-018).

**Approved inferences (developer approval 2026-12-10; approved only as stated, not extended to other decisions)**:

| ID | Inference | Where applied |
|---|---|---|
| I-1 | Character counting occurs after applicable trimming | FR-021 |
| I-2 | Voluntary lifecycle changes do not require a user-provided reason | FR-080 |
| I-3 | Automated content moderation is outside Feature 002 | Out of Scope |
| I-4 | Preserve the existing `/coach/*` routes unless an approved technical plan establishes a justified change | FR-071 |
| I-5 | Write rate limiting consistent with Feature 001 conventions | SPR-008 |
| I-6 | The six learning areas are a supported value set for Coach professional profiles | FR-017 |

## Dependencies

- Feature 001 account model, authentication, session handling and personal profile (Feature 001
  requirements FR-043, FR-082 to FR-093 and FR-096 to FR-102, cited from `specs/001-account-foundation/spec.md`).
- The approved stack and boundaries (Constitution II). The backend is authoritative for every rule in this
  specification.
- Developer approval of any new dependency, for example image processing (Constitution III), during planning.
- Developer approval, during planning, of a separate, isolated MySQL test database and account for the
  production-equivalent verification in TR-013 (M-6). Until approved and available, that verification cannot be
  reported as passed, and the affected requirements are reported as untested (TR-025).
- Developer approval, during planning, of the isolated browser-test backend with controlled fixtures for TR-018
  (M-2). This specification approves the approach only, not the creation of any infrastructure.
- The supported language catalog (UD-6) and decisions OD-1 to OD-4 were approved on 2026-12-10 (see Clarifications). No
  functional clarification remains outstanding. The remaining dependencies are the stakeholder decisions UD-1 to UD-5
  and UD-7 to UD-9, which gate production readiness, not development.

## Out of Scope

Excluded from Feature 002; future functionality is referenced only to set current boundaries:

- direct Coach-only registration;
- personal account photo management (F001 FR-094 remains deferred);
- public Coach discovery and public Coach profile publication;
- coaching service management, booking and scheduling, introductory sessions, negotiation workflows;
- payment processing, earnings and payouts;
- messaging and notifications infrastructure;
- ratings and reviews;
- actual identity verification, credential verification workflows, identity document or evidence collection;
- full administrative management, advanced moderation and appeals;
- operational administrative restriction tools (OD-2, FR-106):
  - an administrative dashboard;
  - restriction apply or lift endpoints;
  - developer-facing suspension commands;
  - the future operator authorization mechanism;
- corrective-action, support and obligation-resolution capabilities for Suspended Coaches (OD-1);
- automated content moderation, such as profanity or content filtering, beyond validation and safe rendering
  (approved inference I-3; review is exception-based, D4.5);
- custom free-text languages (FR-019);
- native mobile applications and production deployment;
- advanced photo cropping, filters, galleries, cloud storage, CDN integration;
- continuous autosave, offline synchronization, draft version history, automatic merging;
- email verification, the age and minors policy, legal agreements and consent recording (prerequisites tracked below,
  not delivered here).

## Unresolved Decisions and Production Blockers

These are explicitly unresolved. None may be silently resolved, and none permits bypassing a prerequisite.

| ID | Decision | Effect in Feature 002 |
|---|---|---|
| UD-1 | Age eligibility and minors policy (D3.5) | Production activation blocked (FR-008); no date of birth collected |
| UD-2 | Actual email verification | Production activation blocked; the development exception never marks email verified |
| UD-3 | Applicable legal agreements and consent requirements | No acceptance controls or claims (FR-099) |
| UD-4 | Production eligibility enforcement prerequisites | Production activation, resume and reactivation fail closed |
| UD-5 | Verification provider selection | Verification statuses remain "not verified" (FR-094) |
| UD-6 | Exact supported language catalog | **Resolved 2026-12-10**: the 16-language catalog in FR-019. Language codes and representation remain a planning decision |
| UD-7 | Draft, photo and audit retention periods; deletion and data subject rights for Coach information | No expiry or automatic deletion (FR-037); information and records preserved (FR-082, FR-085) |
| UD-8 | Production storage and hosting | Local development storage only; production storage is a deferred decision |
| UD-9 | Exact technical representation of verification statuses, participation status and administrative restrictions | Decided in `/speckit-plan` within the approved functional rules of FR-079 to FR-094 and FR-102 to FR-107 |

## Open Decisions for Clarification

None remain. OD-1, OD-2, OD-3 and OD-4 (a, b, c) were resolved by developer decision on 2026-12-10. The decisions are
recorded under Clarifications and applied throughout this specification. Their former recommended defaults are
superseded where they differed from the approved decisions:
- OD-2: a lifted restriction no longer moves an Active Coach to Paused. Eligibility now restricts capabilities instead
  (FR-107).
- OD-4b: duplicates are now compared after normalization, with path case significant (FR-020).

## Feature 001 Contract Supersession

Feature 001 files are not modified (FR-101). The following Feature 001 entries are superseded **for Feature 002**:

| Feature 001 source | Superseded entry | Feature 002 replacement |
|---|---|---|
| `contracts/ui-routes.md`, "Public Coach route rename" | `/become-a-coach` is a "Coming soon page" | A Become a Coach page with actions to sign in or sign up (guests) or to enter the Coach workspace for the user's status (signed in) |
| `contracts/ui-routes.md`, Increment 4 Navigation; spec F001 FR-099 | Sidebar "Become a Coach" is an inert Coming soon item | A working entry to the Coach workspace (FR-073), shown to users who are not yet Coaches |
| spec F001 FR-101; `contracts/ui-routes.md`, Increment 4 Page content | `/home` Become a Coach card "marked Coming soon" | A working card leading to the Coach workspace entry for the user's status |
| spec F001 FR-101 | Learning areas are "illustrative content, not a taxonomy" | For Coach onboarding, the six areas are a supported value set (FR-017). The `/home` illustrative presentation is otherwise unchanged |
| `contracts/ui-routes.md`, "Signed-in workspace shell" and Increment 4 Navigation | Shell navigation has Learner items only | A Learner/Coach workspace switcher and Coach navigation, both driven by backend-confirmed status (FR-071 to FR-077) |
| spec F001 FR-045 (M-7) | No Coach profile records may be introduced, and no profile photo may be collected | Only to the extent needed for Feature 002: Coach onboarding draft and Coach profile records (FR-026, FR-039), and an optional professional photo for those records (FR-053 to FR-063). The rest of F001 FR-045 still applies: no learner profile records; no role or permission records; no date of birth, mobile number or location; and personal account photo management remains deferred and out of scope (F001 FR-094) |

Everything else in Feature 001 is unchanged, including `/home` as the default destination (F001 FR-097), Sign Out
behaviour, `/discover`, the account menu and the 307 redirects. The only addition is FR-108's unsaved-changes
confirmation, which appears before Sign Out or an account-menu navigation only while Coach input is unsaved
(D-TECH.11); without unsaved changes these behave exactly as in Feature 001. Harness assertions for superseded entries may be
updated without weakening (TR-022).

## Pre-release Checklist (Feature 002)

These items block public release; they are not required for development integration. They are in addition to Feature
001's `closure.md` checklist.

| # | Item | Source | Status |
|---|---|---|---|
| PR2-1 | Email verification implemented and required for production activation | UD-2, D4.3 | Open |
| PR2-2 | Age eligibility and minors policy approved and enforced | UD-1, D3.5 | Open |
| PR2-3 | Legal agreements and consent requirements approved and implemented | UD-3, D4.8 | Open |
| PR2-4 | Production eligibility enforcement in place; development exception confirmed unavailable in production | UD-4, D-COACH.1 | Open |
| PR2-5 | Draft, photo and audit retention, deletion and data subject rights decided | UD-7, RA 10173 | Open |
| PR2-6 | Production photo storage and hosting decided and verified private | UD-8 | Open |
| PR2-7 | Verification provider selected before any verification workflow or paid booking | UD-5, D4.3 | Open |
| PR2-8 | Manual screen-reader and forced-colours verification of Coach journeys | TR-024 | Open |
| PR2-9 | KI-1 resolved or confirmed absent on a production-like server, including Coach routes | TR-023 | Open |
| PR2-10 | An approved operational mechanism for applying and lifting restrictions, with operator authorization, is specified, implemented and verified before public release. It satisfies FR-085 (recording), FR-090 (confidentiality), FR-092 (authorized, proportionate, recorded enforcement) and FR-107 (lifting rules) | OD-2, D4.5, D4.8, DA-1, M-11 | Open (future feature) |

## Decision Traceability

| Decision | Requirements | Tests and success criteria |
|---|---|---|
| EX-002.1 | FR-100, FR-101; governance section | Post-specification verification; plan Complexity Tracking |
| D4.1 Progressive self-service activation | FR-001, FR-002, FR-008 to FR-013, FR-038 to FR-042, FR-104 | TR-004, TR-008, SC-001, SC-003, SC-004 |
| D4.2 Progressive professional profile | FR-005, FR-015, FR-016, FR-023, FR-025, FR-043 to FR-052 | TR-005, TR-006, TR-016, SC-007 |
| D4.3 Progressive verification | FR-008, FR-010, FR-012, FR-093 to FR-097, FR-104 | TR-008, TR-011, TR-021, SC-004, SC-006 |
| D4.4 Flexible qualifications | FR-016, FR-023, FR-067, FR-098 | TR-005, TR-010, SC-005 |
| D4.5 Exception-based review | FR-088 to FR-091, FR-106, FR-107, SPR-010 | TR-012, TR-028, SC-007, SC-010 |
| D4.6 Independent lifecycle | FR-002, FR-079 to FR-087, FR-089, FR-102, FR-103 | TR-011, TR-012, TR-018, TR-027, SC-010, SC-014 |
| D4.7 Evidence-based trust indicators | FR-069, FR-077, FR-094 to FR-096 | TR-010, TR-021, SC-006 |
| D4.8 Responsibilities and proportionate restrictions | FR-084, FR-090, FR-092, FR-099; PR2-10 | TR-012, SC-016 |
| Section 5 account requirements | FR-001 to FR-007, FR-105, SPR-012 | TR-002, TR-006, TR-027, SC-007 |
| D-COACH.1 Scope and eligibility | FR-008 to FR-013, FR-102 to FR-104; Out of Scope; UD-1 to UD-4 | TR-008, TR-011, SC-004, SC-014 |
| D-COACH.2 Onboarding information | FR-014 to FR-025 | TR-005, TR-015, SC-001 |
| D-COACH.3 Persistent drafts | FR-026 to FR-037, FR-039, FR-059, FR-108, FR-109 | TR-003, TR-004, TR-007, TR-015, SC-002, SC-015 |
| D-COACH.4 Editing modal | FR-043 to FR-052 | TR-016, TR-020, SC-009 |
| D-COACH.5 Completeness and checklist | FR-064 to FR-070 | TR-010, SC-005 |
| D-COACH.6 Professional photo | FR-053 to FR-063, SPR-004, SPR-005 | TR-009, TR-017, SC-008 |
| D-COACH.7 Workspaces and lifecycle experience | FR-071 to FR-087 | TR-018, TR-019, SC-010 |
| D-COACH.8 Risk-based testing | TR-001 to TR-031 | SC-011 to SC-016 |
| OD-1 Restricted read-only Suspended Coach | FR-003, FR-052, FR-057, FR-073, FR-079, FR-090, FR-105 | TR-012, TR-018, TR-027, SC-010, SC-016 |
| OD-2 Backend restriction foundation | FR-088 to FR-090, FR-106, FR-107 | TR-012, TR-028, SC-007 |
| OD-3 Dynamic eligibility enforcement | FR-008, FR-010, FR-011, FR-073, FR-079, FR-080, FR-085, FR-087, FR-102 to FR-105, SPR-012 | TR-011, TR-027, SC-010, SC-014 |
| OD-4a Unsaved onboarding changes | FR-108 | TR-015 |
| OD-4b Duplicate portfolio links | FR-020 | TR-005 |
| OD-4c Honest Dashboard metrics | FR-077 | TR-021, SC-006 |
| UD-6 Language catalog | FR-019 | TR-005 |
| I-1 to I-6 Approved inferences | FR-021, FR-080, Out of Scope, FR-071, SPR-008, FR-017 | TR-005, TR-011 |
| CR-1 Restriction confidentiality | FR-073, FR-079, FR-090, SPR-001, SPR-010; US8 | TR-012, TR-018, SC-016 |
| BL-1 Concurrency and stale requests | FR-035, FR-039, FR-040, FR-109; US1, US2, US4, US5, US7, US8 | TR-004, TR-007, TR-009, TR-011, TR-012, TR-013, SC-003, SC-015 |
| BL-2 Skill validation | FR-018, FR-028, FR-025; US1 | TR-003, TR-005 |
| BL-3 Security testing coverage | SPR-004, SPR-006 to SPR-009 | TR-029, TR-030, TR-031 |
| M-1 Durable activation basis | FR-085, FR-104 | TR-011 |
| M-2 Isolated browser-test backend | Dependencies | TR-018 |
| M-3 Browser-controlled navigation (refined by D-TECH.11) | FR-045, FR-108; US1, US4 | TR-015, TR-016 |
| M-4 Complete capability matrix | FR-079 | TR-027, SC-010 |
| M-5 Increment coverage | Increments | SC-013 |
| M-6 Production-equivalent database verification | Dependencies | TR-013, SC-003 |
| M-7 Feature 001 FR-045 supersession | Feature 001 Contract Supersession, FR-053 | TR-022 |
| M-8 Public and protected Coach routes | FR-071; US3 | TR-019 |
| M-9 Unavailable activation | FR-013, FR-075; US2 | TR-015 |
| M-10 Workspace entry coverage | FR-073; US3 | TR-018, TR-027 |
| M-11 Pre-release operational mechanism | PR2-10 | — (pre-release gate) |
| M-12 Key Entities without mechanisms | Key Entities; FR-085 | TR-011 |
| DA-1 PR2-10 references | PR2-10 | — (pre-release gate) |
| DA-2 Activation basis in FR-085 and FR-104 | FR-085, FR-104 | TR-011 |
| DA-3 Ordered, first-match workspace entry | FR-073 | TR-018, TR-027 |
| Final capability matrix decision (Dashboard-only views) | FR-079, FR-102 | TR-027, SC-010 |
| D-TECH.11 Browser-controlled navigation limits (2026-12-11) | FR-045, FR-108; US1, US4; Edge Cases; Feature 001 Contract Supersession (Sign Out note) | TR-015, TR-016 |
