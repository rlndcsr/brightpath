# Specification Quality Checklist: Coach Onboarding and Management

**Purpose**: Validate specification completeness and quality before proceeding to planning
**Created**: 2026-12-10
**Feature**: [spec.md](../spec.md)

## Content Quality

- [x] No implementation details (languages, frameworks, APIs)
- [x] Focused on user value and business needs
- [x] Written for non-technical stakeholders
- [x] All mandatory sections completed

## Requirement Completeness

- [x] No [NEEDS CLARIFICATION] markers remain
- [x] Requirements are testable and unambiguous. *Resolved 2026-12-10 by the approved OD-1 to OD-4 decisions (see
  Notes, iteration 3). Previously unresolved, pending OD-1 to OD-4.*
- [x] Success criteria are measurable
- [x] Success criteria are technology-agnostic (no implementation details)
- [x] All acceptance scenarios are defined
- [x] Edge cases are identified
- [x] Scope is clearly bounded
- [x] Dependencies and assumptions identified

## Feature Readiness

- [x] All functional requirements have clear acceptance criteria
- [x] User scenarios cover primary flows
- [x] Feature meets measurable outcomes defined in Success Criteria
- [x] No implementation details leak into specification

## Notes

- **Iteration 1 (2026-12-10)** found and corrected these issues:
  - SC-003 named a database technology. It was reworded to refer to TR-013.
  - FR-026 did not prevent an existing Coach from starting a new draft. It was tightened.
  - OD-2's lifting rule was ambiguous. It was reworded.
  - Increment 1 did not cite TR-013 (test isolation). Added.
  - One Feature 001 requirement range lacked its Feature 001 attribution. Corrected.
- **Iteration 2 (2026-12-10)**: re-validated.
  - All items pass except "Requirements are testable and unambiguous", which stays unresolved until OD-1 to OD-4 are
    decided.
  - No `[NEEDS CLARIFICATION]` markers are used. As in Feature 001, the material choices are recorded as Open Decisions
    with recommended defaults, explicitly marked **not approved**.
- **Mechanical checks**: no duplicate or missing IDs (FR-001 to FR-101, SPR-001 to SPR-011, TR-001 to TR-026,
  SC-001 to SC-013), and no template placeholders. Every Feature 002 ID cited is defined. OD-1 to OD-4 and UD-1 to
  UD-9 are all defined.
- **Approved constraints named on purpose.** The specification cites technology and mechanisms only where an approved
  decision requires them, and cites them by decision ID:
  - browser storage not authoritative (D-COACH.3);
  - file storage abstraction and image references (D-COACH.6);
  - lint, type check, build, SQLite/MySQL test isolation (D-COACH.8);
  - backend authority (Constitution II).

  These are approved requirements, not design choices made in the specification. No endpoints, schemas, storage paths
  or packages are defined.
- **Viewport widths.** The 320–1440 px widths in TR-020 and SC-009 reuse Feature 001's established verification
  widths (F001 TR-027). They are not a new performance threshold.
- **EX-002.1** is recorded in the specification's governance section. `/speckit-plan` must reference it in Complexity
  Tracking.
- **Next step (iteration 2, superseded)**: `/speckit-clarify`, to resolve OD-1 to OD-4. UD-6 (language catalog) should
  be approved before Increment 1 language validation is finalized. Items marked incomplete require spec updates before
  `/speckit-clarify` or `/speckit-plan`.
- **Iteration 3 (2026-12-10, after `/speckit-clarify`)**: the developer approved OD-1, OD-2, OD-3, OD-4a, OD-4b,
  OD-4c, the UD-6 language catalog and inferences I-1 to I-6. They are recorded under the spec's Clarifications.
  - **Result: 16/16 items pass**, up from 15/16.
  - The testability item now passes because:
    - the capability matrix (FR-079) has no "Conditional" cells;
    - the workspace entry (FR-073) is ordered and covers eligibility loss and account restriction;
    - the restriction mechanism is fixed as a backend foundation with fixture-only test states (FR-106, FR-107);
    - eligibility loss and restoration are explicit (FR-102 to FR-104);
    - the minor choices are explicit (FR-020, FR-077, FR-108).
  - **Added IDs**: FR-102 to FR-108, SPR-012, TR-027, TR-028, SC-014, and US9 (eligibility changes). No ID was removed
    or renumbered.
  - **Mechanical checks**: no duplicate, missing or dangling IDs (FR-001 to FR-108, SPR-001 to SPR-012, TR-001 to
    TR-028, SC-001 to SC-014), and no `[NEEDS CLARIFICATION]` markers. The "Open Decisions" section records that none
    remain. UD-6 is marked resolved.
  - **Consistency review**:
    - FR-073 matches FR-079;
    - FR-052 and FR-057 agree with the matrix;
    - FR-080 agrees with FR-102, which keeps participation-reducing actions available without eligibility;
    - FR-085 excludes eligibility changes from transition records, consistent with US9 scenario 5;
    - FR-104 makes the production block an explicit rule.
  - **Kept for planning, not functional ambiguity**: the URL normalization algorithm, language codes, the character
    counting method, rate-limit values, and the technical representation of statuses and restrictions (UD-9).
- **Next step (iteration 3, superseded)**: final developer review of the specification, then `/speckit-plan` after
  explicit approval.
- **Iteration 4 (2026-12-10, final specification corrections)**: an independent review raised CR-1, BL-1 to BL-3 and
  M-1 to M-12. The developer approved every correction and the derived additions DA-1 to DA-3. They are recorded under
  the spec's Clarifications ("final specification corrections") and in Decision Traceability.
  - **Result: 16/16 items pass**, re-evaluated individually against the corrected specification, not carried over.
  - **Why the items still pass after the corrections**:
    - *Testable and unambiguous*: restriction confidentiality now has explicit allowed and excluded lists (FR-090);
      concurrency has eight explicit cases (FR-109); every skill has one rule set (FR-018); the capability matrix
      covers non-Coach states and marks eligibility-dependent and participation-reducing actions (FR-079); the
      browser-controlled navigation limit is explicit (FR-108).
    - *All acceptance scenarios defined*: new scenarios cover skill boundaries, stale drafts, concurrent activation and
      discard, unavailable activation, every workspace entry state, stale and restricted saves, conflicting photo
      operations, concurrent transitions, and restriction confidentiality.
    - *Measurable success criteria*: SC-015 and SC-016 count zero failures. SC-003 separates production-equivalent
      results from results on a different database engine.
    - *Technology-agnostic success criteria and no implementation leakage*: SC-003 no longer depends on a vague
      reference. Key Entities no longer prescribe versions, immutability mechanisms or storage arrangements.
      Concurrency mechanisms are explicitly left to planning (FR-109).
    - *Dependencies identified*: approval of the isolated MySQL test database (TR-013) and of the isolated
      browser-test backend (TR-018) are listed as planning dependencies.
  - **Approved constraints named on purpose** (in addition to those listed above): production-equivalent MySQL
    verification and the rule that SQLite results are not MySQL concurrency evidence (M-6, TR-013); CSRF and no-store
    protections already approved in Feature 001 (SPR-007, TR-030); the statement that a database transaction alone does
    not make file operations atomic (BL-1, FR-109). None selects a mechanism.
  - **Added IDs**: FR-109, TR-029 to TR-031, SC-015 and SC-016. No ID was removed or renumbered. US8 scenarios were
    renumbered within the story (a new scenario 4); no other document cites US8 scenario numbers.
  - **Mechanical checks**: no duplicate, missing or dangling IDs (FR-001 to FR-109, SPR-001 to SPR-012, TR-001 to
    TR-031, SC-001 to SC-016); no `[NEEDS CLARIFICATION]` markers or template placeholders; no stale wording ("never
    gain", "version for conflict", "immutable", "OD-dependent").
  - **Reported for developer confirmation, not silently decided**: in FR-079, completeness, checklist and private
    verification-status views follow the full Dashboard's availability (Active or Paused with eligibility). This is
    derived from FR-102 and the approved OD-1 allowed list, which exclude the Dashboard for the other states; it adds
    no capability. **Confirmed by the developer on 2026-12-10** as the final capability matrix decision, recorded
    under the spec's Clarifications ("Final acceptance") and in Decision Traceability.
  - **Kept for planning**: concurrency and consistency mechanisms (FR-109), the activation basis representation
    (FR-085), photo response protections (TR-029), rate-limit values (SPR-008), the setup of the isolated MySQL test
    database and browser-test backend, and the items listed in iteration 3.
- **Next step (iteration 4, superseded)**: developer review of the corrected specification, then `/speckit-plan` only
  after explicit approval.
- **Iteration 5 (2026-12-11, D-TECH.11 clarification during final technical plan verification)**: the developer
  approved Option A, which documents the limits of browser-controlled navigation. It is recorded under the spec's
  Clarifications ("Session 2026-12-11") and in Decision Traceability.
  - **Changed**: FR-108 now defines application-controlled navigation (with its surfaces, including Sign Out) and
    browser-controlled navigation (Back, Forward, reload, tab or window closure, address bar entry), states that
    best-effort protection guarantees neither a dialog nor a native warning, and adds security precedence for
    mandatory authentication and authorization redirects. Also updated for consistency: FR-045, US1 scenario 11, US4
    scenario 2, the "Browser-controlled navigation" and "Session expiry" edge cases, TR-015, TR-016, the Sign Out note
    under Feature 001 Contract Supersession, the M-3 clarification (marked as refined), the status line and the
    requirements ID note.
  - **Not weakened**: the three-choice dialog for application-controlled navigation, explicit Save and Cancel, the
    native warning request on reload and closure where supported, and the guarantee that saved backend information
    stays intact are all kept. The only change of obligation is explicit: browser Back and Forward between application
    pages MAY proceed without a dialog or warning. Before this clarification no requirement named them (a wording gap,
    not a removed guarantee).
  - **Result: 16/16 items pass**, re-evaluated individually against the clarified specification.
    - *Testable and unambiguous*: each kind of navigation now has a stated behaviour, and TR-015 records the browser
      outcomes rather than asserting browser-dependent ones.
    - *No implementation details*: the clarification names no framework or mechanism. "Browser history MUST NOT be
      manipulated solely to guarantee interception" is an approved behavioural constraint (D-TECH.11), named on
      purpose.
    - *Edge cases and scenarios*: covered by the updated edge cases and US1 and US4 scenarios.
  - **Mechanical checks**: FR-001 to FR-109, SPR-001 to SPR-012, TR-001 to TR-031 and SC-001 to SC-016 are each defined
    once, with no gaps and no dangling references. No ID was added, removed or renumbered. 9 user stories with 100
    acceptance scenarios and 27 edge cases, all unchanged in number. No `[NEEDS CLARIFICATION]` markers.
- **Next step**: final developer acceptance of the technical plan, then `/speckit-tasks` and the mandatory
  `/speckit-analyze`, each only after explicit approval.
