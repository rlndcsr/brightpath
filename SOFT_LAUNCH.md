# BrightPath — Soft Launch Strategy

Target: a **controlled soft launch in February 2027**. This is the central reference for launch direction, priorities,
schedule and readiness.

## 1. Status and authority

| Item | Value |
|---|---|
| Status | Draft for owner review |
| Created | 2026-12-26 |
| Approver | Project owner; launch go/no-go with the relevant stakeholders |
| Next review | Explicit owner approval of this draft, then Feature 004 product planning |

This document sets direction. It authorizes no implementation and approves no business rule. It ranks below the
[constitution](.specify/memory/constitution.md) and approved specifications, plans and tasks in [specs/](specs/). If it
conflicts with them, they win and the conflict goes to the owner.

Each section uses these labels:

- **Established**: decided by the owner or an approved artifact.
- **Complete (development)**: accepted for development, not for production.
- **Outstanding**: required and still open.
- **Proposed**: planning direction, subject to feature planning and owner approval.
- **Provisional**: schedule or figure not yet backed by estimates.
- **Decision needed**: owner approval required (collected in §10).

## 2. Launch objective

**Established:** February 2027 is the project-level target for a controlled soft launch. It is a target, not a
guaranteed commitment.

**Purpose:** introduce BrightPath to real early users, start a community of Coaches and Learners, validate the core
marketplace journey through real sessions, collect feedback, and build a reliable base for later releases. It is not a
fully automated or feature-complete commercial launch.

**The date never overrides** security, privacy, data integrity, legal obligations or mandatory release gates. If the
scope cannot be delivered safely in time, say so early and recommend reducing scope or moving the date.

**Proposed launch model:**

- Responsive web first, Philippines-first, with online sessions as the primary format.
- A controlled group of Coaches and Learners, with direct feedback and close monitoring, expanding gradually.
- Illustrative size: 10–20 Coaches and 30–100 Learners. These are neither forecasts nor commitments.

## 3. Current baseline

Verified on 2026-12-26: `dev` at `5b57dea`, clean and level with `origin/dev`. `main` (`af2d600`) is 31 commits behind
`dev` and contains none of the features below.

| Work | Status | Record |
|---|---|---|
| Feature 001: Account Foundation | Implementation complete; full acceptance pending on deferred checks (PR-1 to PR-12) | [closure](specs/001-account-foundation/closure.md) |
| Feature 002: Coach Onboarding | Complete (development), accepted 2026-12-21 | [closure](specs/002-coach-onboarding/closure.md) |
| Feature 003: Email Verification | Complete (development), accepted 2026-12-22 | [closure](specs/003-email-verification/closure.md) |
| Design system and UI refinement | Integrated into `dev` | [DESIGN.md](DESIGN.md) |
| Marketplace prototype | Visually accepted by the owner. **Not a completed feature** | `frontend/src/prototype/marketplace/` |

**No feature is production-ready.** Registration and Coach activation currently work only in the local environment, by
design.

**Prototype.** It covers Coach discovery and profiles, service creation, management and previews, session requests, and
Learner and Coach booking management with simulated approval and decline. It uses fictional data and temporary state,
and is available only on the development server with its gate enabled. It is the visual and interaction reference for
formal implementation: reuse suitable components and layouts. Its fields, limits, prices and statuses are illustrative,
not approved rules.

## 4. Core marketplace journey

**Primary success criterion:** a real Learner finds a real Coach, requests a session and completes it through
BrightPath's core workflow.

| # | Step | Today | Delivered by (proposed) |
|---|---|---|---|
| 1 | User registers and verifies their account | Development only | Production readiness |
| 2 | Eligible user creates a Coach profile | Development only | Production readiness, eligibility decisions |
| 3 | Coach creates and publishes a service | Prototype | 004 |
| 4 | Learner discovers the Coach and services | Prototype | 005 |
| 5 | Learner selects a session schedule | Prototype | 006 |
| 6 | Learner submits a booking request | Prototype | 007 |
| 7 | Coach accepts or declines | Prototype | 007 |
| 8 | Accepted booking goes through payment or settlement | Not started | 008 |
| 9 | Session is confirmed | Not started | 007 and 008 |
| 10 | Coach and Learner hold the session | Not started | Decision needed |
| 11 | Session is marked completed | Not started | 007 |

**Established constraint:** identity verification is required before paid bookings (owner decision). The specifications
record the related prerequisite that a verification provider is selected before any verification workflow or paid
booking (Feature 002 PR2-7, UD-5). Both apply unless the owner formally revises them.

Payment, settlement, session delivery and operational workflows still need product decisions. This journey does not
authorize inventing them.

**Identity verification, decision needed:** the workflow, provider, evidence handling and enforcement rules are all
undecided. Start evaluating the options and their dependencies in early January. The approved result belongs in a
feature specification, not here.

## 5. Launch priorities

**Proposed.** Priorities do not supersede approved requirements.

**P0: essential for launch**

- Production-ready registration, authentication and email verification; password recovery.
- Coach onboarding and profile management.
- Service creation, editing and publication; Coach discovery and public profiles.
- Basic availability and scheduling; session requests and booking management.
- An approved payment and confirmation workflow.
- Essential transactional email.
- Minimum administration and moderation; required Coach verification and marketplace safety controls.
- Privacy, terms, security and production infrastructure.

**P1: if capacity permits**

- Basic Learner–Coach messaging, ratings and reviews, saved Coaches.
- Coach earnings overview, in-app notifications, Google sign-in.

**P2: after launch**

- Advanced scheduling and calendar sync, real-time chat and attachments, built-in video.
- Automated payouts, advanced analytics, subscriptions and discounts.
- Native mobile apps, personalized recommendations, other nonessential enhancements.

**Deferral rule:** if the core journey needs a deferred capability, approve a safe alternative first. For example,
without messaging, the parties to a confirmed session still need a secure way to coordinate it.

## 6. Workstreams and roadmap

**Proposed.** Two coordinated workstreams track the P0 work. They are tracking categories: they do not authorize
simultaneous implementation by one developer, and each item still needs its own approval. Numbers, boundaries and order
are provisional; scope details belong in the feature's specification.

### 6.1 Marketplace development

| Feature | Intended scope |
|---|---|
| 004 Coach Service Management | Persistent services, private drafts, validation, pricing and session details, publication eligibility, lifecycle and ownership, real previews |
| 005 Coach Discovery | Real Coach profiles and published services, search and filters, public visibility and eligibility rules; replacement of the public sample Coaches (§9.6) |
| 006 Coach Availability | Basic schedules, available session times, constraints and validation |
| 007 Booking Management | Requests, approval and decline, lifecycle, conflict prevention, cancellation and completion, authorization and integrity |
| 008 Payments | One approved initial workflow, confirmation, transaction integrity, booking and payment coordination, financial controls |
| Unnumbered | Essential administration, moderation and the restriction mechanism (PR2-10); booking and payment notifications |
| Later | Messaging, ratings and reviews, other enhancements |

### 6.2 Launch readiness

| Work | Kind | Position in the plan |
|---|---|---|
| Regression environment recovery (IR-01) | Technical | Investigate in Week 1; blocks Feature 004 acceptance |
| Password recovery | P0 engineering (placeholder page today) | **Effort not in the timeline**; slot needed |
| Legal, privacy, age and consent requirements | Policy, then P0 engineering | Policy from early January; **engineering effort not in the timeline** |
| Coach identity verification | Policy, then P0 engineering | Evaluate from early January; **engineering effort not in the timeline**; required before paid bookings |
| Production email | Provider decision, then configuration | Decide by mid-January; verify by Week 7 |
| Hosting and deployment | Decision, then configuration | Decide by mid-January; verify by Week 7 |
| Remaining production readiness requirements (§9) | Mixed | Continuous; integrated verification in Week 7 |

Every reassessment of the schedule must count the P0 engineering marked "not in the timeline". Until it has estimates
and slots, the timeline understates the work.

## 7. Target timeline

**Provisional.** These weekly milestones are planning targets, not fixed completion commitments. **The schedule is
aggressive, has no substantial independent contingency, and has not been validated by detailed engineering estimates.**

| Week | Dates | Marketplace focus | Launch readiness focus (proposed) |
|---|---|---|---|
| 1 | Dec 28, 2026 – Jan 3, 2027 | Service Management: planning and implementation start | Investigate IR-01 |
| 2 | Jan 4–10 | Complete services; begin discovery | Weekly dependency reviews start; policy, identity and payment decisions |
| 3 | Jan 11–17 | Discovery and basic availability | Hosting and email decisions |
| 4 | Jan 18–24 | Booking Management | Follow up on decisions and dependencies |
| 5 | Jan 25–31 | Booking integrity and approved payment workflow | Follow up on decisions and dependencies |
| 6 | Feb 1–7 | Core feature completion, payments, essential administration and notifications | **Feb 7: proposed feature freeze** |
| 7 | Feb 8–14 | Integrated verification | Production readiness. **Feb 14: target for core features complete and production-ready** |
| 8 | Feb 15–21 | Defect resolution | Controlled pilot and acceptance testing |
| 9 | **Feb 22–28** | Critical fixes only | Final readiness assessment and **target soft launch window** |

- **Feature freeze (proposed, February 7):** afterwards, work only on essential outstanding requirements, defects,
  verification and release readiness. No nonessential enhancements, including P1 items not already complete.
- **Reassess weekly**, and at every feature closure, using actual progress, remaining effort (including the unscheduled
  P0 work in §6.2), dependencies, risks and availability.
- **If scope exceeds capacity**, recommend scope reductions or schedule changes to the owner. Never compromise mandatory
  requirements to hold a date.
- A pilot with real people processes real personal data. The gates in §12 that protect them must be met **before the
  pilot starts**, not only before launch.

## 8. Delivery principles

**Process.** Major features keep the full workflow in [CLAUDE.md](CLAUDE.md) §4: product planning, specify, clarify, plan,
tasks, analyze, implement in increments, verify and close. No mandatory stage, acceptance criterion or constitutional
rule is skipped for speed.

**Pragmatism.**

- Prefer complete, usable journeys over isolated features, and the simplest implementation that meets approved
  requirements.
- Reuse the prototype, design system, architecture, authorization patterns and valid verification evidence.
- Avoid speculative features, needless abstractions and dependencies, and redesign of accepted interfaces.
- Group related product decisions. Skip repeat reviews of unchanged ones and approval cycles for low-risk details.
- Keep documentation, testing and agent use proportionate to risk.
- Prefer controlled manual operations over early automation, provided they are secure, private, auditable and
  financially sound.

**No compromise** on authentication, authorization, privacy, financial transactions, booking concurrency, scheduling
conflicts or data integrity.

**Possible simplifications** (options, not approved rules): basic availability instead of calendar sync, one payment
workflow, external meeting links, essential moderation tools, controlled onboarding with manual Coach verification.

## 9. Production readiness

**Outstanding.** This is a continuous workstream, not a final-week activity.

### 9.1 Existing release registers

The closure records are authoritative for item wording and status. Development completion satisfies none of these for
production.

| Register | Open items |
|---|---|
| [Feature 001](specs/001-account-foundation/closure.md) PR-1 to PR-12 | Autofill and password manager; screen reader and forced colours; first-time usability; CEO/PM acceptance; KI-1 intermittent redirect; dashboard findings; sign-out after expiry |
| Feature 001 public production-readiness blockers | Legal prerequisites and age eligibility; password reset; Google sign-in placeholder; password screening; HTTPS and hosting; proxy rate limits; sample Coach data on public pages |
| [Feature 002](specs/002-coach-onboarding/closure.md) PR2-1 to PR2-10 | Email verification in production; age and minors policy; legal consent; production eligibility; retention and data subject rights; photo storage; verification provider; repeat accessibility checks on the release candidate; KI-1; restriction mechanism |
| Feature 002 UD-1, UD-3 to UD-5, UD-7, UD-8 | The unresolved decisions behind the items above. UD-2 is resolved for development only |
| [Feature 003](specs/003-email-verification/closure.md) PR3-1 to PR3-9, PR-P1 | Email provider and deliverability; proxy rate limits; duplicate-email disclosure; accessibility; HTTPS; no local mail capture or local activation in production; real email clients; scheduled pruning |

PR2-1 is satisfied for development only. PR2-8 was done in development and must be repeated on the release candidate.
Release also requires repeating `composer audit` and the frontend dependency review.

### 9.2 External dependencies and long-lead items

Review these **weekly, starting in early January** (Week 2). Leads are proposed, not confirmed assignments.

| Item | Needed for | Proposed lead |
|---|---|---|
| Payment provider choice, onboarding, business and financial documents | Feature 008 | Owner, stakeholders |
| Age, minors, consent and participation policy | Any real user | Owner, stakeholders |
| Privacy policy, terms of service, Coach agreement | Any real user | Owner, stakeholders |
| Coach identity and qualification verification method | Paid bookings | Owner, stakeholders |
| Hosting, production database, photo storage | Deployment | Owner |
| Domain, HTTPS, production email provider and sender authentication | Deployment, account email | Owner |

### 9.3 Engineering and operations

- Secrets management and production security configuration.
- Backups with a tested restore; monitoring and error reporting; scheduled jobs.
- Deployment and rollback procedures, and the stable release from `dev` to `main`.
- Administrative access, moderation, user support and incident response.
- Production acceptance tests.

### 9.4 Stakeholder activities

These can run in parallel with engineering. **Every responsibility below is proposed; none is a confirmed assignment.**
Record a name and date in "Confirmed" only after that person agrees.

| Activity | Proposed responsibility | Confirmed |
|---|---|---|
| Payment provider onboarding | Owner with CEO/PM | No |
| Business and financial documentation | CEO/PM | No |
| Legal preparation: terms, privacy, age and consent | CEO/PM, with qualified legal review | No |
| Coach recruitment and preparation of learning offerings | CEO/PM and stakeholders | No |
| Learner recruitment | CEO/PM and stakeholders | No |
| Operational policies, launch communications and feedback collection | CEO/PM and stakeholders | No |

### 9.5 Outstanding integration limitations

The prototype was conditionally accepted into `dev` with these items. That acceptance is not production approval.

| ID | Status | Limitation | Resolve |
|---|---|---|---|
| IR-01 | Open; accepted for development integration only | Integrated regression harnesses are blocked: Windows Smart App Control stops the approved Mailpit executable. Do not disable or bypass Windows security controls | **Immediate technical dependency:** investigate in Week 1 and resolve before Feature 004 acceptance, or that of any other marketplace feature |
| IR-02 | Open | With the prototype gate off in normal development, behaviour was verified by code review, not in a browser | Complete the browser verification |
| IR-03 | Open; Low severity, accepted for development integration only | Disabled prototype routes show not-found content but may keep prototype browser titles and return HTTP 200 | During formal marketplace implementation, or before public release |

### 9.6 Fictional marketplace data on public pages

**Outstanding launch requirement.** The landing page and the public `/coaches` pages show sample Coaches from
`frontend/src/data/tutors.ts`. They are labelled as samples but sit outside the prototype gate, so a production build
includes them.

- Feature 005 planning must address replacing them with authorized real data or honest empty states.
- No fictional Coach profile, rating, qualification, price or availability may be presented as a real offering.
- Resolve this before the pilot.

## 10. Decisions needed from the owner

| Decision | Needed by |
|---|---|
| Approve this strategy, its P0 scope and the February 7 feature freeze | Before Feature 004 planning |
| Service rules: pricing, session formats, publication eligibility | Feature 004 specification |
| Whether guests or only signed-in users can see Coaches, and what is public | Feature 005 specification |
| Estimates and slots for password recovery, legal and age engineering, and identity verification (§6.2) | First weekly reassessment |
| Age and minors policy; legal agreements and consent; data retention and deletion | Early January (proposed) |
| Coach identity verification: workflow, provider, evidence handling and enforcement | Evaluation from early January; before paid bookings are built (proposed) |
| Payment or settlement model, provider, fees, refunds and Coach payout method | Early January (proposed); before the Feature 008 specification |
| Cancellation, completion, no-show and dispute rules | Feature 007 specification |
| Session delivery and how confirmed parties coordinate | Feature 007 specification |
| Hosting, storage, domain and email provider | Mid-January (proposed) |
| Participation model, supported formats, geographic scope and access restrictions | Before pilot recruitment |
| How to unblock the regression environment (IR-01) | Week 1 (proposed) |
| Confirmed responsibilities for §9.4 | First weekly review |

## 11. Risks and mitigation

| Risk | Mitigation |
|---|---|
| External approvals (payment provider, legal, business documents) take longer than development | Review weekly from early January; agree a fallback settlement approach with the owner |
| Aggressive, unestimated schedule; solo developer with other commitments; no substantial contingency | Reassess weekly; hold P1; freeze features on February 7; recommend scope or date changes before cutting verification |
| Services, discovery and availability share Weeks 2 and 3 | Work in sequence; keep 005 to basic search and filters; re-plan if 004 closes late |
| Unscheduled P0 engineering overloads Weeks 6 and 7 | Estimate and slot it at the first weekly reassessment (§6.2) |
| Booking and payment integrity work is compressed (January 18 – February 7) | Settle rules before specification; protect concurrency and financial testing; move the date if needed |
| Age, consent or identity policy stays undecided | Treat as launch-blocking; escalate at the weekly review by mid-January |
| Regression environment stays blocked (IR-01) | Investigate in Week 1; Feature 004 cannot be accepted until it is resolved |
| One pilot week leaves little time to fix findings | Invite users gradually; launch only if §12 is met; use the February 22–28 window or move the date |
| Fictional Coaches on public pages reach real users | Replace them before the pilot (§9.6, Feature 005) |

## 12. Launch readiness and go/no-go

Proceed only when the approved launch scope works and every mandatory gate is met. "Pilot" marks gates that must also be
met before real users join the pilot, for the functions the pilot uses.

| Gate | Pilot | Status |
|---|---|---|
| Core marketplace journey complete and verified end to end | Yes | Not met |
| Real persisted Coach, service and booking records; no fictional data or simulated actions presented as real | Yes | Not met |
| Authorization and ownership enforced and tested | Yes | Not met |
| Scheduling and booking integrity, including concurrency | Yes | Not met |
| Approved and verified payment or settlement workflow | Yes | Not met |
| Production email delivery and account recovery | Yes | Not met |
| Legal, privacy, age and consent measures in place | Yes | Not met |
| Coach verification, moderation and restriction controls | Yes | Not met |
| Production deployment, monitoring, backups, recovery and rollback ready | Yes | Not met |
| No unresolved release-blocking security or data integrity defect | Yes | Not assessed |
| Feature 001 to 003 registers and IR-01 to IR-03 closed, or dispositioned by the owner where permitted | Before launch | Not met |
| Acceptance testing passed in appropriate environments | Before launch | Not met |
| Explicit owner approval to launch | Before launch | Not given |

Unimplemented features must be labelled honestly, restricted or left out.

**Decision:** the owner and relevant stakeholders decide after the pilot, on evidence. The outcomes are *go*, *go with
reduced scope* or *move the date*. Mandatory security, privacy and legal obligations cannot be waived.

## 13. Progress tracking and updates

| Milestone | Target (provisional) | Status |
|---|---|---|
| Strategy approved | Before Feature 004 planning | Awaiting owner approval |
| IR-01 investigated | Week 1 | Not started |
| Feature 004 closed | Week 2 | Not started |
| Unscheduled P0 work estimated and slotted | Week 2 | Not started |
| Features 005 and 006 closed | Week 3 | Not started |
| Feature 007 closed | Week 5 | Not started |
| Feature 008, administration and notifications | Week 6 | Not started |
| Feature freeze (proposed) | Feb 7 | Not started |
| Production readiness | Feb 14 | Not started |
| Pilot complete | Feb 21 | Not started |
| Go/no-go decision | Week 9, before launch | Not started |

**Update this document** at feature closures, approved scope or priority changes, significant blockers, changes to
external dependencies, revised estimates (including material results of the weekly reassessment), production readiness milestones and the final readiness assessment. Skip
routine implementation details.

**At each feature closure**, update §3, §4, §12 and this section, reassess §7, and link the new closure record from §9.1
instead of copying its contents.

**Never silently change** the target date, approved scope or acceptance requirements. Propose the change to the owner,
then record it here.

| Date | Change | Approved by |
|---|---|---|
| 2026-12-26 | Initial draft | Pending owner approval |
| 2026-12-26 | Refined: two workstreams, weekly milestones, proposed feature freeze, stakeholder table, public sample data, identity verification, IR-01 priority | Pending owner approval |
