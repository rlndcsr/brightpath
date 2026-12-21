# Feature Specification: Email Verification

**Feature Branch**: `003-email-verification`

**Created**: 2026-12-22

**Status**: Accepted by the project owner (2026-12-22); amended by the owner-approved SC-1 Option A (2026-12-22)

**Input**: User description: "BrightPath — Feature 003: Email Verification. Secure email verification that lets eligible
users satisfy the existing email-verification requirement for Coach activation. Approved product decisions D-EMAIL.1
to D-EMAIL.10; the complete verification journey, including registration-triggered delivery, verification of existing
unverified accounts, secure, expiring and account-bound links, resend controls, delivery failure and retry, accurate
verified and unverified states, and integration with Coach onboarding and explicit activation, without weakening
existing authentication, authorization, account restrictions or Coach activation safeguards."

## Overview

Feature 003 lets an account holder prove that they control the email address on their BrightPath account. It
establishes:

- a BrightPath-branded verification email, containing a secure, expiring, single-account verification link, requested
  automatically after successful registration and on demand for any existing unverified account (D-EMAIL.16);
- a verification journey in which **opening a link never verifies by itself**: the signed-in owner of the account
  explicitly confirms, so link previews and security scanners cannot complete verification, and a link can never
  verify or sign in a different account (D-EMAIL.11);
- backend-enforced delivery limits (one request per 60 seconds and five per hour per account, registration included)
  that concurrent or failed requests cannot bypass, and an honest, recoverable path when email delivery fails;
- accurate verified and unverified states wherever BrightPath shows them, refreshed from the backend after
  verification;
- integration with Feature 002: a verified email address satisfies **only** the email-verification part of Coach
  eligibility. It never activates a Coach, grants a capability, or bypasses any other prerequisite;
- the **standard activation pathway** (OD-1 Option B, AC-1): BrightPath's normal Coach activation behaviour, in which
  an active account whose email is verified through the normal workflow explicitly activates its Coach profile when
  every standard eligibility rule holds. A temporary release safeguard enables it only in the local environment, with
  an explicit, default-off setting. Production Coach activation remains unavailable until the release prerequisites
  are resolved.

Verification adds **no blanket restriction**. Unverified users keep every capability they have today (D-EMAIL.3).

### Approved product decisions

| ID | Decision | Applied in |
|---|---|---|
| D-EMAIL.1 | Secure email verification links, not OTP codes | FR-001 to FR-008 |
| D-EMAIL.2 | Verification email requested automatically after successful registration | FR-009 to FR-011 |
| D-EMAIL.3 | Unverified users keep login, Learner workspace, personal profile and Coach onboarding draft capabilities; no blanket authentication restriction | FR-030, FR-031 |
| D-EMAIL.4 | Existing unverified accounts can request verification without registering again | FR-012 to FR-014 |
| D-EMAIL.5 | Links expire after 60 minutes | FR-003 |
| D-EMAIL.6 | Backend-enforced 60-second resend cooldown and abuse-prevention rate limits | FR-015 to FR-019, FR-044 |
| D-EMAIL.7 | Successful verification updates the authoritative status and gives clear feedback | FR-020 to FR-023 |
| D-EMAIL.8 | Reuse existing Coach activation eligibility; verification alone never activates, grants or bypasses | FR-032 to FR-037 |
| D-EMAIL.9 | Delivery failure never invalidates a registered account; accurate feedback and a recoverable retry path | FR-024 to FR-026 |
| D-EMAIL.10 | Local email testing first; production delivery configuration and operational readiness are release prerequisites | FR-027 to FR-029; PR3-1, PR3-2 |
| D-EMAIL.11 | Verification needs an authenticated session of the intended account and an explicit confirmation; opening a link neither changes verification status nor authenticates | FR-006, FR-007, FR-020, FR-041 |
| D-EMAIL.12 | One request per 60 seconds and at most five per hour per account; registration delivery included; concurrent requests and failed deliveries cannot bypass the limits; invalid confirmations limited | FR-015 to FR-017, FR-025, FR-044 |
| D-EMAIL.13 | Successfully issuing a new link invalidates earlier links; a failed resend does not invalidate an existing usable link | FR-005, FR-025, FR-045 |
| D-EMAIL.14 | Verification satisfies only the email-related eligibility requirement; an eligible, normally verified account can activate locally under existing safeguards; the fictional-account mechanism is preserved; no production activation | FR-032 to FR-037, FR-046, FR-048 to FR-052 |
| D-EMAIL.15 | Mailpit is the approved standalone local SMTP capture tool, loopback-only, with captured links treated as sensitive | FR-027, FR-047, SPR-004 |
| OD-1 Option B | A separate, explicitly enabled, default-off local development pathway lets an active, normally verified account activate its Coach profile; distinct activation basis and audit route; fictional-account pathway unchanged; production activation unavailable (clarified by AC-1: standard behaviour behind a temporary local safeguard) | FR-046, FR-048 to FR-052, SPR-011, SPR-012; Feature 002 supersession |
| D-EMAIL.16 | Custom BrightPath-branded verification email (approved sender name, subject and copy) for registration and resend, in HTML and plain text, without trackers | FR-028, FR-053 to FR-058 |
| AC-1 | Normal verified-account activation is standard BrightPath behaviour. The spec separates standard eligibility rules, temporary environment and release safeguards, and the fictional-account testing exception. One shared eligibility, activation, onboarding and workspace implementation, reusable for future production activation; activation-basis distinction preserved | FR-046, FR-049, FR-050, FR-061 |

### Relationship to Features 001 and 002

- Feature 001 created the account with an email-verification time that is empty at registration (F001 FR-042,
  FR-051), shows "Not verified", with a note that verification isn't available yet, on the dashboard (F001 FR-072),
  and allows only `active` accounts to sign in (F001 OD-2). Registration remains restricted to local development.
- Feature 002 requires a verified email address for **production** Coach activation (F002 FR-008) and makes production
  Coach eligibility fail closed until **all** mandatory prerequisites exist: email verification, age eligibility, legal
  prerequisites and production eligibility enforcement (F002 FR-104, UD-1 to UD-4). The restricted development
  activation exception (F002 FR-009, FR-010) does not depend on email verification and never marks email verified.
- Feature 003 delivers the email-verification prerequisite (F002 UD-2, PR2-1). Because UD-1, UD-3 and UD-4 remain open,
  **production Coach activation stays unavailable after Feature 003**.
- **Implemented Feature 002 behaviour** (read-only inspection, 2026-12-22): local activation is admitted only through
  the development exception: local environment, development activation enabled, active account, and an email address
  that is both on the configured allowlist and on a reserved fictional domain. The production path is never satisfied,
  whatever the verification status. Each profile and its activation record carry an immutable activation basis, and
  continuing eligibility is evaluated by the path matching that basis. Feature 003 keeps that pathway unchanged, now
  called the **fictional-account development pathway** (a testing exception), and adds the **standard activation
  pathway** alongside it (OD-1 Option B, AC-1, section H), reusing the same eligibility, activation and workspace
  functionality (FR-061). The affected Feature 002 requirements are listed under "Feature 001 and 002
  Supersession".

## Clarifications

### Session 2026-12-22

Owner-approved decisions recorded after the initial specification review:

- Q: How is verification confirmed, and what does opening a link do? → A: D-EMAIL.11. An authenticated session of the
  intended account plus an explicit confirmation are required. Opening a link changes no verification status and
  authenticates no one. Signed-out, different-browser, wrong-account and scanner handling are preserved.
- Q: What delivery limits apply? → A: D-EMAIL.12. One request per 60 seconds and at most five per hour per account,
  registration delivery included. Concurrent requests cannot bypass them, failed deliveries give no unlimited retry,
  and invalid confirmation attempts stay limited.
- Q: What happens to earlier links when a new one is issued? → A: D-EMAIL.13. The newest successfully issued link
  wins. A failed resend does not invalidate an existing usable link. Planning must address delivery failure, concurrent
  issuance, atomic verification, duplicate confirmation and the limits of external email delivery.
- Q: What does verification mean for Coach activation? → A: D-EMAIL.14. It satisfies only the email-related eligibility
  requirement. An eligible account verified through the normal workflow can activate locally under existing safeguards.
  The fictional-account mechanism is preserved, no eligibility rule is weakened, no verification is fabricated and
  production activation stays disabled.
- Q: How are verification emails tested locally? → A: D-EMAIL.15. Mailpit, as a standalone local SMTP capture tool, with
  loopback-only access to its SMTP service and inbox, captured links treated as sensitive, no links in application
  logs, no added Composer or npm dependencies, and development email configuration kept separate from production.
  Locally captured emails are never proof of external mailbox ownership.
- Q: Can a normally verified account that is not a designated fictional account activate its Coach profile locally
  (OD-1)? → A: Option B. Yes, through a separate local development pathway enabled by its own development setting
  (disabled by default), for active accounts with a backend-authoritative verified email, with every other account,
  onboarding, profile, participation and restriction rule enforced, a distinct activation basis and audit route, the
  fictional-account pathway unchanged, and production activation unavailable whatever either setting says. Feature
  002 FR-009, FR-011 and FR-104 and related requirements are superseded for Feature 003 as recorded below.
- Q: What does the verification email look like? → A: D-EMAIL.16. A custom BrightPath-branded email for registration and
  resend, with sender display name "BrightPath", subject "Verify your email address | BrightPath", the approved copy,
  a personalized greeting with a generic fallback, a prominent button with an accessible fallback link, HTML and
  plain-text versions, and no trackers or external images.
- Q: How will the owner test this with their own account? → A: Manually, through the application UI, in
  `brightpath_dev`, using Mailpit to capture the email. Automated tests use only fictional accounts and the isolated
  test databases, and never touch `brightpath_dev` or the owner's account (FR-059, FR-060; "Owner Manual Verification").
- Q: Is verified-account activation a development-only exception? → A: AC-1. No. It is BrightPath's standard Coach
  activation behaviour. The specification separates three concerns:
  - standard Coach eligibility: a verified email, an active account, valid onboarding, and all applicable eligibility
    and restriction rules;
  - temporary environment and release safeguards: enabled locally by an explicit, default-off setting, and refused in
    production and other non-local environments until the release prerequisites are resolved;
  - the fictional-account testing exception: unchanged, with its own setting, allowlist and reserved-domain rules.
  One shared eligibility, activation, onboarding and workspace implementation serves all of them, reusable for future
  production activation. The activation-basis distinction (local standard, fictional testing, future production) is
  kept, and locally captured verification is never promoted to production evidence. Accepted with the specification on
  2026-12-22, together with the Principle IV interpretation and the removal of the reserved-domain requirement from
  standard eligibility.
- Q: Should a link that belongs to a different account get its own outcome, distinct from an invalid link (SC-1)? →
  A: Option A, an approved specification amendment of 2026-12-22. No. Invalid links and links issued for another
  account return the same externally observable outcome: the same error status, code, response structure and message.
  The response never discloses whether a token is valid for another account, nor any other account's identity, email
  address or verification status. The user sees "Unable to verify your email", with the recovery actions "Switch
  account" and "Request a new verification email". Both actions act only within the signed-in user's own account and
  under the existing limits. Explicit authenticated confirmation, account binding, and the expiry, supersession,
  replay, rate-limit, ownership and already-verified protections are unchanged. Amends FR-021, FR-040, SPR-003, US1-5,
  US4-3, US4-4, the related edge case, TR-001, TR-003 and the decision traceability.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Verify my email address from the link (Priority: P1) 🎯 MVP

A signed-in user opens the verification link from their email, sees which action the page will perform, and confirms.
Their account becomes verified and every BrightPath screen that shows the status reflects it.

**Why this priority**: This is the core value of the feature and the step that changes authoritative account state.
It carries the main security risk: verifying the wrong account, or verifying without the owner's intent.

**Independent Test**: With a fictional account and a locally captured verification email, open the link while signed
in as that account, confirm, and check that the account is verified in the backend and on the dashboard. Repeat with
an automated request that only opens the link, and confirm nothing changed.

**Acceptance Scenarios**:

1. **Given** a signed-in unverified account and a valid, unexpired link issued for it, **When** the user opens the link,
   **Then** they see a confirmation page with a clear "Verify my email" action, and the account is still unverified.
2. **Given** that confirmation page, **When** the user confirms, **Then** the account's email-verification time is
   recorded, the user sees a clear success message, and the dashboard, `/home` and Coach screens show the verified
   status without signing out or in again.
3. **Given** a valid link, **When** it is only opened (by a link preview, a mail security scanner, a prefetch or a
   person who does not confirm), **Then** the account remains unverified and no session is created.
4. **Given** a valid link opened in a browser with no BrightPath session, **When** the page loads, **Then** the user is
   asked to sign in, is not signed in by the link, and after signing in as the account the link was issued for returns
   to the confirmation page to confirm.
5. **Given** a valid link for account A opened while signed in as account B, **When** the page loads or a confirmation
   is attempted, **Then** neither account is verified, the user sees the same generic "Unable to verify your email"
   outcome as for an invalid link, with the recovery actions "Switch account" and "Request a new verification email",
   and nothing about account A is revealed: not its identity, email address or verification status, nor whether the
   link is valid for it (SC-1).
6. **Given** a verified account, **When** the user later opens the same link or confirms again, **Then** they are told
   their email address is already verified, and the original verification time is unchanged.
7. **Given** two confirmations of the same valid link submitted at the same time, **When** both are processed, **Then**
   exactly one verification time is recorded and both responses report the account as verified.

---

### User Story 2 - Receive a verification email when I register (Priority: P1) 🎯 MVP

When someone creates an account, BrightPath requests a branded verification email for them automatically.
Registration succeeds even if that email cannot be sent, and the user is told honestly what happened.

**Why this priority**: It is the main way new accounts start verification, and it must never put registration at
risk (D-EMAIL.2, D-EMAIL.9).

**Independent Test**: Register a fictional account locally and confirm exactly one verification email is captured, with
the approved sender name, subject and content, the user lands signed in as today, and the notice states that an email
was sent to their address. Simulate a delivery failure and confirm the account exists, the user is signed in, and the
notice offers a retry.

**Acceptance Scenarios**:

1. **Given** a successful registration, **When** the account is created, **Then** one verification email is requested
   for the new account's address, and the user continues to the existing post-registration destination, signed in.
2. **Given** the email was accepted for delivery, **When** the user reaches their destination, **Then** they see a
   notice that a verification link was sent to their own email address and how long it remains valid. The notice never
   claims the email was received.
3. **Given** the email could not be handed off for delivery, **When** registration completes, **Then** the account
   still exists, the user is still signed in, and they see an accurate notice that the email could not be sent and
   when they can try again.
4. **Given** a registration that fails for any existing Feature 001 reason (validation, duplicate address, rate limit),
   **When** it is rejected, **Then** no verification email is requested.
5. **Given** a successful registration, **When** the verification email is requested (whether or not hand-off
   succeeds), **Then** that request starts the 60-second cooldown and counts as one of the account's five hourly
   requests.
6. **Given** a captured registration verification email, **When** it is inspected, **Then** it has sender display name
   "BrightPath", subject "Verify your email address | BrightPath", the approved copy greeting the user by first name,
   a "Verify email address" button and a fallback link, the 60-minute expiry, the security message, and both HTML and
   plain-text versions.

---

### User Story 3 - Request or resend a verification email (Priority: P2)

A signed-in unverified user, including one who registered before Feature 003 existed, asks BrightPath to send a
verification email. Repeated requests are limited, and the user always knows when they can try again.

**Why this priority**: Existing accounts have no other route to verification (D-EMAIL.4), and resend is the recovery
path for lost, expired and failed emails. The limits protect users' inboxes and the service from abuse.

**Independent Test**: With an existing unverified fictional account, request an email from the dashboard and confirm
one is captured. Request again within 60 seconds and confirm the backend refuses with the remaining wait. Exceed the
hourly limit and confirm refusal with an accurate message. Send simultaneous requests and confirm only one is accepted.

**Acceptance Scenarios**:

1. **Given** a signed-in unverified account with no recent request, **When** the user asks for a verification email,
   **Then** one is requested for the account's address, using the same branded email as registration, and the user
   sees confirmation that it was sent.
2. **Given** a request less than 60 seconds after the previous one for the same account, **When** it is submitted
   (through the interface or directly), **Then** it is refused by the backend, no email is requested, and the user sees
   how many seconds remain. The interface disables the action until the cooldown ends.
3. **Given** the account has already made five requests in the past hour (registration included), **When** another
   request is submitted, **Then** it is refused, no email is requested, and the user sees when they can try again.
4. **Given** a verified account, **When** a request is submitted, **Then** no email is requested and the user is told
   the email address is already verified.
5. **Given** a new link was successfully issued, **When** an earlier link for the same account is used, **Then** it is
   treated as no longer valid, and the user is directed to the most recent email or to request a new one.
6. **Given** an unauthenticated visitor or a non-active account, **When** a request is submitted, **Then** it is denied
   with the existing authentication or account-status response, and no email is requested.
7. **Given** several requests for the same account submitted at the same moment, **When** they are processed, **Then**
   at most one is accepted and at most one email is requested; the others are refused under the cooldown.
8. **Given** an account holding a valid, unexpired link, **When** a resend is attempted and the new email cannot be
   handed off for delivery, **Then** the existing link remains usable, the user is told the new email could not be
   sent, and the failed attempt counts toward the cooldown and hourly limit.

---

### User Story 4 - Understand and recover from a link that does not work (Priority: P2)

A user opens a link that has expired, has been replaced, has been altered or does not belong to them, and sees a clear,
safe explanation with a way forward.

**Why this priority**: Failure states are common (late clicks, multiple emails) and are where enumeration and
wrong-account risks sit.

**Independent Test**: Open an expired link, a superseded link, a tampered link and a malformed link while signed in as
the owning account, and confirm each shows an accurate message, verifies nothing and offers a new email when allowed.

**Acceptance Scenarios**:

1. **Given** a link more than 60 minutes old, **When** it is confirmed, **Then** verification is refused, the user is
   told the link has expired, and, if the account is still unverified, is offered a new email (subject to the limits).
2. **Given** a link exactly at the 60-minute boundary, **When** it is confirmed at or after the expiry moment, **Then**
   it is treated as expired. Before that moment, it is valid.
3. **Given** a tampered, truncated, malformed, superseded or already-used link, or a link issued for a different
   account, **When** it is confirmed, **Then** nothing is verified and the user sees the generic "Unable to verify your
   email" outcome with the options to switch account or request a new verification email.
4. **Given** any invalid link or a link issued for a different account, **When** the response is shown, **Then** the
   two cases are indistinguishable (same status, code, structure and message), and it does not reveal whether another
   account exists, which account a link belongs to, or any account's email address or verification status.
5. **Given** repeated confirmation attempts with invalid links, **When** the abuse-prevention limit is reached,
   **Then** further attempts are refused with a rate-limit message for a limited period.

---

### User Story 5 - See accurate verification status and what it means for Coach activation (Priority: P2)

Users see their real verification status where it matters, with an action to verify when they are not verified. In
Coach onboarding, verification is shown as one requirement among several, and never as activation.

**Why this priority**: Accurate status is a requirement of D-EMAIL.7 and Principle VI, and Feature 002's activation
explanation must stay honest once email verification exists.

**Independent Test**: With an unverified fictional account, check the dashboard, `/home` and the Coach onboarding Review
step. Verify the account and check that each screen updates, that no Coach profile was created, and that participation
status is unchanged.

**Acceptance Scenarios**:

1. **Given** an unverified account, **When** the user views the dashboard Account information, **Then** it shows "Not
   verified" with an action to send a verification email. The Feature 001 note that verification isn't available is
   gone.
2. **Given** a verified account, **When** the user views the dashboard, **Then** it shows the email address as verified
   and no send action.
3. **Given** an unverified account, **When** the user is on `/home`, **Then** they see a non-blocking notice inviting
   them to verify, which never prevents access to any existing capability.
4. **Given** an unverified user at the Coach onboarding Review step, **When** activation is unavailable, **Then** the
   explanation shows that a verified email address is required for Coach activation, with a path to verify, and does
   not promise that verification alone will make activation available.
5. **Given** a user who has just verified and is not admitted by any local activation pathway, **When** they return to
   the Coach onboarding Review step, **Then** the email requirement is shown as met, and activation remains unavailable.
6. **Given** a Coach in any participation status or restriction, **When** their email is verified, **Then** their
   participation status, restriction and effective capabilities are unchanged.
7. **Given** any account with a saved Coach onboarding draft, **When** its email is verified, **Then** no Coach profile is
   created, the draft is unchanged, and activation happens only if the user later chooses Activate.

---

### User Story 6 - Activate my Coach profile locally after verifying my email (Priority: P2)

In the local development environment, with the local standard-activation setting explicitly enabled, a user with an
active account verifies their email through the normal workflow, resumes their saved Coach onboarding draft, and
explicitly activates their Coach profile. The fictional-account pathway keeps working exactly as before, and nothing
here makes production activation possible.

**Why this priority**: It lets the owner test and demonstrate the complete verification-to-Coach journey with a
normally verified account (OD-1 Option B). It carries eligibility and data-integrity risk, so every safeguard is
tested positively and negatively.

**Independent Test**: In an isolated local test environment, with the local standard-activation setting enabled,
verify a fictional non-designated account through the link journey, activate from Review, and confirm one Active Coach
profile with the local standard-activation basis and a matching activation record. Repeat with the setting disabled,
with an unverified account, with a non-active account and in a non-local environment, and confirm each is denied with
the draft preserved.

**Acceptance Scenarios**:

1. **Given** the local environment, the local standard-activation setting enabled, an active account verified through
   the normal workflow, and a valid saved draft, **When** the user explicitly activates from Review, **Then** exactly
   one Coach profile is created in Active status, its activation basis and activation record identify the standard
   activation pathway, the draft is consumed, and the user reaches the Coach Dashboard.
2. **Given** the same conditions but the local standard-activation setting disabled (the default), and the account not
   admitted by the fictional-account pathway, **When** the user reaches Review or sends an activation request directly, **Then**
   no enabled Activate action is offered, the backend denies activation, and the draft is preserved.
3. **Given** the local standard-activation setting enabled and an active but unverified account, **When** activation is
   attempted, **Then** it is denied, the explanation shows that email verification is required with a path to verify,
   and the draft is preserved.
4. **Given** an account that is not active, **When** activation is attempted through any pathway, **Then** it is denied
   through the existing account-status rule, and nothing is created.
5. **Given** a non-local environment (including production) with both development settings enabled, **When** any
   account, verified or not, designated or not, attempts activation, **Then** activation is denied, and no production
   activation basis is ever recorded.
6. **Given** the local standard-activation setting enabled and an eligible, verified account, **When** the user
   verifies their email, **Then** no Coach profile is created until they explicitly choose Activate.
7. **Given** a valid saved draft, including its photo, **When** activation is denied for any reason, **Then** the draft
   and draft photo are unchanged and can still be saved, edited, resumed and discarded.
8. **Given** a designated fictional account under the approved local conditions with the fictional-account setting
   enabled, **When** it activates, verified or not, **Then** activation succeeds through the fictional-account pathway,
   records the fictional-account development basis, and behaves exactly as in Feature 002.
9. **Given** a Coach activated through the standard activation pathway, **When** they use the Coach workspace while the
   pathway's conditions still hold, **Then** the Coach Dashboard, profile editing, photo upload, replacement and
   removal, and the permitted lifecycle actions (pause, resume, deactivate, reactivate) behave exactly as Feature 002
   specifies for an eligible Coach.
10. **Given** such a Coach, **When** the local standard-activation setting is later disabled or the environment is not
    local, **Then** their persisted participation status is unchanged, their eligibility-dependent capabilities are withheld
    as for any Coach without eligibility (F002 FR-102), and re-enabling restores capabilities without resuming or
    reactivating them automatically (F002 FR-103).
11. **Given** such a Coach under an administrative restriction (Suspended), **When** they use the Coach workspace,
    **Then** the restriction governs exactly as in Feature 002, whatever the pathway's conditions.
12. **Given** two activation requests from the same eligible verified account at the same time, **When** they are
    processed, **Then** at most one Coach profile exists, with one activation record.
13. **Given** a draft with invalid or missing required information, **When** a verified, eligible account activates,
    **Then** activation is denied with the specific missing requirement, and nothing is created.

---

### Edge Cases

- **Link opened in a different browser or device**: no session there, so the user is asked to sign in (US1-4). The
  link never signs anyone in.
- **Signed in as a different account**: the generic "Unable to verify your email" outcome (US1-5), indistinguishable
  from an invalid link, with "Switch account". No verification of either account, no disclosure.
- **Session expires on the confirmation page**: confirming returns the user to sign in, then back to the confirmation
  page; nothing is verified before the owner confirms.
- **Account becomes non-active (for example suspended) after the link was issued**: confirmation is refused through the
  existing account-status rule; the account stays unverified.
- **Email address no longer matches**: a link is bound to the account and the address it was issued for. If the
  address differs at confirmation time, the link is invalid. (Email address change is out of scope; this protects
  future features.)
- **Multiple emails arrive out of order**: only the most recently successfully issued link works; older links show the
  generic invalid message with a resend option.
- **Cooldown crossing**: a request at 59 seconds is refused; at 60 seconds it is accepted.
- **Simultaneous requests** (double click, two tabs, scripted calls): at most one is accepted per cooldown window.
- **Hourly limit reached while a valid link is outstanding**: the outstanding link still works until it expires.
- **Delivery failure after hand-off** (for example a later bounce): BrightPath cannot know; the issued link has
  superseded earlier ones, and the user resends once the limits allow. No message claims receipt.
- **Delivery hand-off fails on resend**: the user sees an accurate failure message; any earlier usable link stays
  valid; the attempt counts toward the cooldown and hourly limit, so failures cannot be retried without limit.
- **Repeated hand-off failures**: after five attempts in an hour the user is told when they can try again; their
  account and existing capabilities are unaffected.
- **Already verified when the registration email arrives** (verified through a later link): the earlier link shows
  "already verified".
- **Browser back button after success**: returning to the confirmation page shows "already verified" and does not
  resubmit.
- **Concurrent confirmation and resend**: the account ends verified; any link issued concurrently becomes unusable or
  reports "already verified".
- **Unverified account with an existing Coach onboarding draft**: the draft keeps working exactly as in Feature 002.
- **No first name available**: the email greeting uses a generic fallback ("Hi there,").
- **Email client without HTML or with images blocked**: the plain-text version, or the HTML version without images,
  still carries the full message, the link and the expiry.
- **A designated fictional account that is also verified, with both settings enabled**: the fictional-account pathway
  takes precedence, so it activates exactly as in Feature 002 and records the fictional-account basis.
- **Both development settings disabled after activations through each pathway**: each Coach loses eligibility according
  to its own activation basis; persisted statuses never change.
- **A real (non-fictional) email address in the local development database**: local capture keeps every verification
  email on the local machine, whatever the recipient address; nothing is delivered externally.
- **Very small screens and zoom**: the confirmation, success, failure and notice states remain usable at 320 px width
  and at 200% zoom.

## Requirements *(mandatory)*

### Functional Requirements

#### A. Verification links (D-EMAIL.1, D-EMAIL.5, D-EMAIL.11, D-EMAIL.13)

- **FR-001**: The system MUST verify email ownership through a verification link sent to the account's email address.
  It MUST NOT use one-time codes.
- **FR-002**: Each link MUST be bound to one account and to the email address it was sent to. It MUST NOT be usable to
  verify any other account or address.
- **FR-003**: Each link MUST expire 60 minutes after it is issued. Expiry MUST be enforced by the backend.
- **FR-004**: Links MUST be unguessable and tamper-evident. Any altered, truncated or fabricated link MUST be rejected.
- **FR-005**: Successfully issuing a new link for an account (the email accepted for delivery) MUST make every earlier
  link for that account unusable. An issuance that fails MUST NOT invalidate earlier links (FR-045).
- **FR-006**: Opening a link MUST NOT change any state. Verification MUST happen only through an explicit confirmation
  by the signed-in account holder, as a protected state-changing action.
- **FR-007**: A link MUST NOT sign anyone in, create a session, or extend an existing one.
- **FR-008**: Links MUST NOT contain the email address or other personal information in readable form.

#### B. Registration-triggered delivery (D-EMAIL.2)

- **FR-009**: After a successful registration, the system MUST automatically request one verification email for the
  new account. Rejected registrations MUST NOT request one.
- **FR-010**: The registration outcome, the created account and the signed-in session MUST NOT depend on whether the
  verification email is delivered or handed off successfully (D-EMAIL.9).
- **FR-011**: The user MUST be told, after registration, whether the verification email was sent or could not be sent,
  and when they can request another.

#### C. Requests for existing accounts (D-EMAIL.4)

- **FR-012**: A signed-in user with an active, unverified account MUST be able to request a verification email at any
  time, subject to FR-015 to FR-019 and FR-044, without registering again.
- **FR-013**: Requests MUST be available only to authenticated users with an `active` account, and only for their own
  account. No request may name another account or another address.
- **FR-014**: A request for an already verified account MUST NOT send an email. The response MUST state that the
  address is already verified.

#### D. Delivery limits and abuse prevention (D-EMAIL.6, D-EMAIL.12)

- **FR-015**: The backend MUST refuse a verification-email request made less than 60 seconds after the previous
  counted request for the same account. The registration-triggered request counts.
- **FR-016**: The backend MUST allow at most five counted verification-email requests per account in any rolling
  60-minute period. The registration-triggered request counts.
- **FR-017**: The backend MUST limit verification confirmation attempts, so that repeated invalid attempts from one
  account or client are refused for a limited period. Limits MUST be applied whether requests come from the interface
  or directly.
- **FR-018**: Refusals under FR-015 to FR-017 MUST tell the user how long to wait, MUST NOT request an email, and MUST
  NOT reveal information about other accounts.
- **FR-019**: The interface MUST reflect the cooldown (for example, disabling the send action with the remaining time),
  but the backend remains the authority.
- **FR-044** *(added 2026-12-22, D-EMAIL.12)*: Concurrent requests for the same account MUST NOT bypass FR-015 or
  FR-016: of requests arriving together, at most one may be accepted per cooldown window, and the hourly count MUST
  never exceed five.

#### E. Confirmation outcomes (D-EMAIL.7, D-EMAIL.11)

- **FR-020**: Confirming a valid, unexpired, current link while signed in as its account, with that account active and
  unverified, MUST record the email-verification time in the authoritative account record.
- **FR-021**: The confirmation journey MUST give a distinct, accurate outcome for: verified successfully; already
  verified; expired (only for the signed-in account's own current link); unable to verify; sign-in required; account
  not active; rate-limited; and an unexpected error. "Unable to verify" covers tampered, malformed, unknown, superseded,
  already-used and address-mismatched links **and** links issued for a different account, with one identical status,
  error code, response structure and message, and no avoidable processing difference that would reveal whether a token
  is valid for another account (SC-1). Its content is: heading "Unable to verify your email"; message "This
  verification link may be invalid, expired, or associated with a different account." and "Make sure you're signed in
  to the account that requested the verification email, or request a new link."
- **FR-022**: Confirmation MUST be atomic and idempotent: repeated or concurrent confirmations MUST record one
  verification time and MUST NOT change an existing one.
- **FR-023**: After successful verification, the frontend MUST refresh the account and Coach status from the backend, so
  every visible status is accurate without signing out.

#### F. Delivery failure and environments (D-EMAIL.9, D-EMAIL.10, D-EMAIL.13, D-EMAIL.15)

- **FR-024**: When the system cannot hand off a verification email for delivery, the user MUST see an accurate message
  that it could not be sent, with when they can retry. The interface MUST NOT claim an email was sent or received when
  it was not.
- **FR-025**: A failed hand-off MUST NOT leave a usable link that the user was never sent. It MUST count toward the
  cooldown and the hourly limit (FR-015, FR-016), so failures never provide unlimited retries.
- **FR-026**: "Sent" messages MUST mean only that the email was accepted for delivery, never that it was received.
- **FR-027**: In local development, verification emails MUST be captured by the approved local capture tool, Mailpit
  (D-EMAIL.15), and MUST NOT reach any external inbox, whatever the recipient address. Automated tests use only
  fictional addresses (FR-059).
- **FR-028**: The verification email MUST follow D-EMAIL.16 (FR-053 to FR-058).
- **FR-029**: Production email delivery configuration, sender identity and operational readiness are release
  prerequisites (PR3-1, PR3-2). Feature 003 MUST NOT configure production email credentials.
- **FR-045** *(added 2026-12-22, D-EMAIL.13)*: When a resend fails to be handed off, any earlier link that was still
  usable MUST remain usable until it expires or a later link is successfully issued.
- **FR-047** *(added 2026-12-22, D-EMAIL.15)*: Local email capture MUST:
  - accept mail and serve its inbox only on the local loopback interface, never publicly;
  - be a standalone tool, adding no application package dependency;
  - use development email configuration kept separate from any production configuration;
  - be treated as holding sensitive verification links (SPR-004).
  A verification completed through locally captured email MUST NOT be presented or relied on as proof that anyone
  controls an external mailbox, or as trusted production verification evidence.

#### G. Unverified accounts and existing capabilities (D-EMAIL.3)

- **FR-030**: Unverified accounts MUST keep every capability they have today: sign in, sign out, the Learner workspace,
  `/home`, the dashboard, personal profile viewing and editing, and Coach onboarding draft creation, saving, editing and
  discarding.
- **FR-031**: Feature 003 MUST NOT add any authentication-wide or route-wide verification restriction. Verification is
  required only where an approved rule requires it (F002 FR-008; the standard activation pathway, FR-046).

#### H. Coach activation integration (D-EMAIL.8, D-EMAIL.14, OD-1 Option B)

- **FR-032**: Production Coach eligibility MUST require a verified email address as one of its conditions. It MUST
  continue to fail closed while any other mandatory prerequisite (F002 FR-104, UD-1, UD-3, UD-4) is unmet, so production
  activation, resume and reactivation remain unavailable after Feature 003, whatever any development setting says.
- **FR-033**: Verifying an email address MUST NOT by itself create, activate, resume, reactivate or otherwise change a
  Coach profile, participation status, onboarding draft or restriction, and MUST NOT grant any Coach or marketplace
  capability. Activation happens only through the user's explicit Activate action.
- **FR-034**: The **fictional-account development pathway** (F002 FR-009 (a) to (e), FR-010) MUST be unchanged: same
  conditions, same setting, same designation rules, and no dependence on email verification. Email verification MUST
  NOT designate an account or enable that pathway, and that pathway MUST NOT mark any email verified.
- **FR-035**: Coach eligibility MUST continue to be evaluated by the backend at request time, so a change in
  verification status or in either development setting is reflected in the next request without other action.
- **FR-036**: Where Feature 002 explains that activation is unavailable, the explanation MUST show the email
  verification requirement as met or not met, offer a path to verify when not met, and reflect the backend-reported
  activation availability. It MUST NOT promise that verification alone will make activation available, and MUST NOT
  suggest production availability.
- **FR-037**: No screen may present email verification as identity verification, credential verification, Coach
  approval or a trust badge (F002 FR-093, FR-096).
- **FR-046** *(added 2026-12-22, D-EMAIL.14, OD-1 Option B; clarified by AC-1)*: The **standard activation pathway**
  is BrightPath's intended, normal Coach activation behaviour, not a development-only business exception. It MUST
  permit initial activation only when **all** of these hold:
  - **Standard Coach eligibility rules** (the business rules, reusable for future production activation):
    - (c) the requester is authenticated, with an `active` account;
    - (d) the account's email is verified according to the backend-authoritative verification time, set only through
      the Feature 003 confirmation journey (FR-020);
    - (e) the draft's required information is valid (F002 FR-038);
    - (f) every other existing activation safeguard holds: ownership, draft revision and concurrency rules, no
      existing Coach profile, and no restriction or account-status rule that denies the action (F002 FR-038 to FR-042,
      FR-079).
  - **Temporary environment and release safeguard** (not a business rule):
    - (a) the application runs in the local environment;
    - (b) the local standard-activation setting is explicitly enabled (FR-048).
  It requires no designation and no reserved fictional domain. Outside the local environment the safeguard refuses
  standard activation until the applicable production-release prerequisites are resolved and a future approved
  specification enables production activation (FR-032, PR2-2 to PR2-4, PR3-8).
- **FR-048** *(added 2026-12-22, OD-1 Option B)*: The local standard-activation setting MUST be a development
  configuration setting separate from the fictional-account setting, disabled by default, and effective only in the
  local environment. Enabling it MUST NOT mark any email verified, designate any account, enable the fictional-account
  pathway, or affect production eligibility. No user-facing action may change it.
- **FR-049** *(added 2026-12-22, OD-1 Option B)*: Coach eligibility (F002 FR-011) MUST hold for an account only if:
  - production eligibility is satisfied (never in Feature 003, FR-032); or
  - the fictional-account pathway conditions F002 FR-009 (a) to (d) all hold; or
  - the standard activation pathway conditions FR-046 (a) to (d) all hold (local standard activation).
  For initial activation, the pathways are tried in that order, and the first that admits the account determines the
  recorded basis. For an existing Coach profile, continuing eligibility (activation-dependent capabilities, resume,
  reactivation) MUST be evaluated by the pathway matching the profile's activation basis only. An unknown basis fails
  closed. Loss and restoration of eligibility follow F002 FR-102 and FR-103 unchanged.
- **FR-050** *(added 2026-12-22, OD-1 Option B)*: The activation basis (F002 FR-085, FR-104) MUST distinguish three
  values: future production activation, fictional-account development (testing exception) and local standard
  activation (a locally verified account). Profiles activated through either local pathway MUST carry their basis
  permanently, MUST NOT acquire production eligibility automatically, and no Feature 003 workflow may convert them into
  production-eligible profiles. In particular, a locally captured email verification MUST NOT be promoted into trusted
  production verification evidence (FR-047). The private activation record MUST name the pathway used. The basis is
  never returned to users (F002 behaviour preserved).
- **FR-051** *(added 2026-12-22, OD-1 Option B)*: Both local pathways MUST be unavailable outside the local
  environment even when their settings are enabled, MUST preserve ordinary authentication, ownership and account
  restrictions, and MUST NOT grant public discovery, booking, payment or any other marketplace or transactional
  capability.
- **FR-052** *(added 2026-12-22, OD-1 Option B)*: A Coach activated through the standard activation pathway MUST have
  exactly the Feature 002 capabilities and lifecycle rules of any Coach in the same participation status, restriction
  and eligibility state (F002 FR-073, FR-079 to FR-092, FR-102 to FR-107).
- **FR-061** *(added 2026-12-22, AC-1)*: All pathways MUST share the one existing Coach eligibility evaluation,
  activation action, activation request, onboarding interface and Coach workspace. Feature 003 MUST NOT introduce a
  separate or duplicate activation journey. The standard Coach eligibility rules (FR-046 (c) to (f)) MUST be defined
  once, so that future production activation can reuse them by satisfying the release prerequisites, without
  re-specifying or duplicating them. The fictional-account testing exception keeps its own separate setting, allowlist
  and reserved-domain restrictions (FR-034).

#### I. Frontend experience (Principle VI)

- **FR-038**: The dashboard Account information MUST show the real status ("Verified" or "Not verified") and, when not
  verified, a send action with its sending, sent, cooldown, rate-limited and failure states. The Feature 001 "isn't
  available yet" note MUST be removed.
- **FR-039**: `/home` MUST show unverified users a non-blocking verification notice with a send action. It MUST NOT be
  shown to verified users and MUST NOT block any content.
- **FR-040**: The verification link destination MUST provide loading, confirmation, success and every FR-021 outcome,
  each with a clear next step (for example, go to the dashboard, sign in, request a new email). The "Unable to verify"
  outcome MUST offer "Switch account" (sign out and sign in to another account on the same page) and "Request a new
  verification email" (for the signed-in account only, subject to its delivery limits and only while it is unverified).
- **FR-041**: After signing in from the verification page, the user MUST return to that verification page to confirm.
  The return destination MUST be limited to BrightPath's own verification page.
- **FR-042**: All new and changed states MUST be responsive from 320 px upward, keyboard operable, and announce status
  changes to assistive technologies, targeting WCAG 2.2 Level AA, within the approved visual direction.
- **FR-043**: Copy MUST be plain and accurate, consistent with Features 001 and 002, and MUST NOT include unverified
  claims.

#### J. Branded verification email (D-EMAIL.16)

- **FR-053**: The same custom BrightPath verification email MUST be used for registration-triggered and resend
  requests. Its sender display name MUST be "BrightPath" and its subject "Verify your email address | BrightPath".
- **FR-054**: The email MUST contain the approved copy, in this order:

  > Hi [First Name],
  >
  > Welcome to BrightPath! We're excited to be part of your learning and coaching journey.
  >
  > Please verify your email address to confirm your account and unlock features that require email verification.
  >
  > [Verify email address]
  >
  > This verification link expires in 60 minutes.
  >
  > If you didn't create a BrightPath account or request this email, you can safely ignore this message.
  >
  > See you on BrightPath,
  >
  > The BrightPath Team

  "[First Name]" is the account's existing first name. When none is available, the greeting MUST use a generic
  fallback ("Hi there,"). No other personal information may appear.
- **FR-055**: The email MUST include a prominent "Verify email address" button and an accessible fallback link (the
  same link as plain, copyable text), both opening the confirmation experience (FR-006). Following them MUST NOT verify
  the account by itself.
- **FR-056**: The email MUST be provided in both HTML and plain-text versions carrying the same content, link, expiry
  and security message. The HTML version MUST be responsive, readable without images, and use sufficient contrast and
  a text-labelled button.
- **FR-057**: The email MUST follow BrightPath's existing visual identity and approved branding, with a clean,
  professional layout. It MUST NOT introduce a new logo, tagline or brand identity, MUST NOT include marketing trackers,
  tracking pixels or remotely loaded images, and MUST NOT depend on an external template service.
- **FR-058**: The sender address and environment-specific email settings MUST be configurable per environment, with
  no secrets in committed files.

#### K. Environment separation and owner manual testing (OD-1 Option B)

- **FR-059**: Automated tests (backend, MySQL integration and browser harnesses) MUST use only fictional accounts and
  isolated data in `brightpath_test` or `brightpath_browser_test` (or in-memory test databases). They MUST NEVER use the
  owner's personal account, and MUST NEVER reset, seed, migrate, modify or otherwise operate against `brightpath_dev`.
- **FR-060**: The owner's personal-account journey in `brightpath_dev` is an owner-performed manual verification through
  the application UI ("Owner Manual Verification"). Agents MUST NOT operate the owner's account, read or change it in
  the database, or enable the local standard-activation setting in the owner's local configuration on the owner's behalf
  without explicit authorization.

### Security and Privacy Requirements *(mandatory — Constitution Principle IV)*

- **SPR-001**: Verification status MUST be backend-authoritative. No user-submitted value may set or clear the
  email-verification time; existing system-managed field protections (F001 FR-044, FR-063) remain.
- **SPR-002**: Verification requests and confirmations MUST enforce authentication, `active` account status and
  ownership on the backend, and MUST be protected by the existing CSRF, session and CORS protections.
- **SPR-003**: No response may reveal whether an email address or other account exists, which account a link belongs
  to, whether a link is valid for another account, or another account's address or verification status. Invalid,
  expired and mismatched outcomes MUST disclose only what the signed-in user already knows about their own account.
- **SPR-004**: Verification links and their secret material MUST NOT appear in application logs, error reports,
  analytics, unrelated API responses, frontend storage (localStorage, sessionStorage, IndexedDB) or the browser console,
  and MUST NOT be sent to third parties, including through referrer information. Links held by the local capture tool
  are sensitive: its inbox MUST be reachable only from the local machine (FR-047), and captured links MUST NOT be copied
  into logs, reports or shared records.
- **SPR-005**: Email addresses MUST be handled as personal information (RA 10173): used only for verification and the
  existing account purposes, never exposed beyond the account holder, and never logged in full with verification
  events.
- **SPR-006**: There MUST be no general development verification bypass: no configuration, flag, route or command that
  marks an email verified without the link journey, other than test fixtures inside isolated automated tests.
- **SPR-007**: Existing rate limits (sign-in, registration) and account-status protections MUST remain unchanged.
- **SPR-008**: The confirmation action MUST be resistant to cross-site request forgery and to completion by automated
  link fetchers (FR-006).
- **SPR-009**: Feature 003 MUST NOT change the Feature 001 duplicate-email registration disclosure (F001 OD-3). Its
  required revisit before public registration remains a release prerequisite (PR3-4).
- **SPR-010**: Feature 003 MUST NOT weaken any Coach eligibility rule, fabricate a verification status, or make
  production Coach activation reachable (D-EMAIL.14).
- **SPR-011** *(OD-1 Option B)*: The standard activation pathway MUST NOT be satisfiable by manually editing verification
  data in a database, by any configuration other than its own setting, or by any route other than FR-046. It MUST NOT
  act as a general eligibility bypass, and the activation basis and records it writes MUST NOT be editable by users.
- **SPR-012** *(OD-1 Option B)*: Personal data in `brightpath_dev` (including the owner's own account) MUST NOT be copied
  into automated tests, fixtures, harnesses, logs, specifications or agent transcripts (FR-059, FR-060).

### Testing Requirements *(mandatory — Constitution Principle V)*

Test-first development applies to link validation, confirmation, ownership, delivery limits, Coach eligibility and
both local activation pathways. Backend tests use PHPUnit in isolated test databases only, with fictional
accounts only (FR-059).

- **TR-001**: Link validity: valid; expired just before, at and after 60 minutes; tampered; truncated; malformed;
  superseded by a newer successfully issued link; address mismatch; already used; issued for another account. Positive
  and negative cases. A link issued for another account (valid, expired or used) and an unknown token MUST produce
  identical responses (status, code, structure and message) (SC-1).
- **TR-002**: Confirmation: success records one verification time; idempotent repeat; concurrent confirmations record
  one time (a MySQL integration test where the behavior depends on MySQL); already verified leaves the time unchanged.
- **TR-003**: Authorization and status: unauthenticated, mismatched account, non-active account and verified account
  for both request and confirmation; CSRF protection on the state-changing actions. A mismatched-account confirmation
  verifies neither account and returns the generic "Unable to verify" response (SC-1).
- **TR-004**: Scanner safety: opening (reading) a link, with or without a session, changes no state and creates no
  session.
- **TR-005**: Delivery limits: cooldown refused at 59 seconds and accepted at 60; the sixth counted request in a rolling
  hour refused; the registration request counts toward both limits; failed hand-offs count toward both limits;
  concurrent requests yield at most one accepted request (a MySQL integration test where the behavior depends on MySQL);
  confirmation-attempt limiting; refusals request no email.
- **TR-006**: Registration: one email requested on success; none on each Feature 001 rejection; account and session
  intact when hand-off fails.
- **TR-007**: Privacy: no verification link or secret in logs, unrelated responses or error output during the test
  journeys; enumeration-neutral responses for invalid and mismatched cases; no bypass exists (SPR-006).
- **TR-008**: Coach integration: verification alone changes no Coach profile, participation status, draft, restriction
  or capability in every Feature 002 state; production eligibility still fails closed with a verified address and
  with both development settings enabled; the fictional-account pathway behaves identically for verified and
  unverified designated accounts, as in F002 TR-008.
- **TR-009**: Unverified capabilities: every FR-030 capability still works for an unverified account.
- **TR-010**: Regression: the existing Feature 001 and Feature 002 backend suites, MySQL suite and browser harnesses
  pass. Assertions for superseded Feature 001 and 002 entries (below) may be updated only as recorded there, without
  weakening.
- **TR-011**: Browser verification of each US1 to US6 journey and every FR-021 outcome at mobile, tablet and desktop
  widths, including keyboard operation, focus management and announced status changes, using fictional accounts and
  locally captured emails in the isolated browser-test environment. Checks that cannot run are reported as not run.
- **TR-012**: Frontend lint, type check and production build pass. No frontend testing framework is introduced (a
  deferred decision).
- **TR-013**: Newest link wins: a successful resend invalidates the earlier link; a failed resend leaves a still-valid
  earlier link usable and leaves no usable unsent link.
- **TR-014**: Local capture: the capture tool's mail and inbox services are confirmed reachable only on the loopback
  interface, and a verification journey leaves no link in application logs.
- **TR-015** *(OD-1 Option B)*: Standard activation pathway (local), positive and negative:
  - permitted: local, setting enabled, active, verified through the confirmation journey, valid draft;
  - denied: setting disabled (the default); unverified account; non-active account; unauthenticated request;
    non-local environments, including production, with both settings enabled; invalid or missing draft information;
    an existing Coach profile;
  - duplicate-safe under concurrent activation (MySQL where the behavior depends on MySQL);
  - no automatic activation on verification; drafts and draft photos preserved on every denial;
  - continuing eligibility: Dashboard, profile editing, photo management and lifecycle actions permitted while
    conditions hold; withheld (status unchanged) when the setting is disabled or the environment is not local;
    restored without automatic resume or reactivation; restriction precedence unchanged;
  - per-basis evaluation: a verified-pathway profile is not kept eligible by the fictional-account setting, and a
    fictional-pathway profile is not kept eligible by the local standard-activation setting.
- **TR-016** *(OD-1 Option B)*: Activation basis and audit: the recorded basis and activation record name the correct
  pathway in each permitted case (including fictional-account precedence when both pathways admit an account); the
  basis is immutable and never returned to users; no production basis is ever recorded.
- **TR-017** *(D-EMAIL.16)*: Email content: registration and resend emails have the approved sender display name,
  subject and copy, the first-name greeting and its fallback, the button and fallback link to the confirmation
  experience, the expiry and security message, both HTML and plain-text versions, and no tracking pixels, remotely
  loaded images or other personal information.

### Key Entities

- **Account** *(existing, Feature 001)*: holds the email address and the email-verification time (empty until
  verified). Feature 003 sets the time only through FR-020. Account status still governs all access.
- **Email Verification Link** *(new concept)*: a secret, expiring reference issued for one account and one email
  address, valid for 60 minutes and only while it is the most recent successfully issued link for that account. It
  verifies nothing by being opened. Its technical representation is a planning decision.
- **Verification Request Record** *(new concept)*: what the backend needs to enforce the cooldown and the hourly limit
  per account: the times of counted requests, including registration-triggered and failed ones. Its technical
  representation is a planning decision.
- **Verification Email** *(new concept)*: the branded message of D-EMAIL.16, in HTML and plain text, carrying one
  verification link.
- **Coach Eligibility** *(existing, Feature 002, derived)*: production (requires email verification among other
  prerequisites; never satisfied in Feature 003), fictional-account development pathway (unchanged testing
  exception), or standard activation pathway (new, FR-046: standard eligibility rules behind a temporary local
  safeguard). Evaluated at request time; per profile, by its activation basis.
- **Activation Basis and Activation Record** *(existing, Feature 002)*: now distinguish production, fictional-account
  development and local standard activation (FR-050).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: In testing, 100% of confirmations of valid, current links by the signed-in owning active account result in
  a verified account, and 0% of confirmations in every invalid, expired, superseded, mismatched, signed-out or
  non-active case do.
- **SC-002**: 0 accounts become verified, and 0 sessions are created, by opening a link without an explicit confirmation.
- **SC-003**: A user who has the email open can complete verification, including sign-in when needed, in under
  2 minutes.
- **SC-004**: 100% of requests inside the 60-second cooldown or beyond five per hour, including concurrent and failed
  requests, are refused by the backend and send no email, and each refusal tells the user how long to wait.
- **SC-005**: 100% of simulated delivery failures leave the account registered and signed in, with an accurate message
  and a retry path that the limits allow.
- **SC-006**: 0 occurrences of verification links or secrets in application logs, error output or unrelated responses
  across the tested journeys.
- **SC-007**: After verification, 100% of the screens that show status (dashboard, `/home`, Coach Review step) show the
  verified state on the next view, without signing out.
- **SC-008**: 0 Coach activations, status changes, restriction changes or capability grants are caused by email
  verification alone across all tested Feature 002 states, and 0 production activations are possible.
- **SC-009**: 100% of existing Feature 001 and Feature 002 tests and harness journeys pass, apart from documented
  updates for superseded entries.
- **SC-010**: Every new state is usable at 320 px, 768 px and 1280 px widths and fully keyboard operable in browser
  verification.
- **SC-011**: In 100% of tested failed-resend cases, a still-valid earlier link remains usable, and 0 unsent links are
  usable.
- **SC-012** *(OD-1 Option B)*: 100% of tested permitted standard activations create exactly one Active profile
  with the local standard-activation basis and a matching activation record, and 0 activations succeed in any tested denied
  condition of TR-015.
- **SC-013** *(OD-1 Option B)*: 100% of existing fictional-account activation tests pass unchanged in behavior.
- **SC-014** *(D-EMAIL.16)*: 100% of captured verification emails (registration and resend) carry the approved sender
  display name, subject and copy in both formats, and 0 contain tracking pixels or remotely loaded images.
- **SC-015**: 0 automated test runs connect to `brightpath_dev` or use the owner's personal account.

## Owner Manual Verification (`brightpath_dev`)

This is an owner-performed manual acceptance scenario, separate from the automated verification above. It is not run
by agents, and it is not a substitute for any automated test (FR-059, FR-060).

**Preconditions** (all set by the owner): the local environment; Mailpit running on the loopback interface and
configured as the local mail destination; the local standard-activation setting enabled in the owner's local
configuration; the owner's existing active personal account in `brightpath_dev` with a saved Coach onboarding draft.

**Journey and expected results**:

1. Sign in to the existing account. → The Learner workspace works as today; the dashboard shows "Not verified" with a
   send action.
2. Request email verification. → The interface confirms the email was sent; the cooldown is shown.
3. Open the local Mailpit inbox. → One branded verification email (D-EMAIL.16) is captured there and nothing is
   delivered to the owner's external mailbox.
4. Open the verification link. → The confirmation page appears; the account is still unverified.
5. Confirm while signed in as the same account. → Success is shown; the dashboard and Coach Review step show the email
   as verified; no Coach profile has been created.
6. Resume the saved Coach onboarding draft. → The draft is intact, including any photo.
7. Activate from Review once all requirements are met. → One Active Coach profile is created through the
   standard activation pathway, and the owner reaches the Coach Dashboard.
8. Use the Coach Dashboard, profile editor, photo management and permitted lifecycle actions. → Each behaves as Feature
   002 specifies for an eligible Coach.

**Limits**: this verification is local. It does not establish external mailbox ownership or production verification
evidence, and the resulting profile can never become production-eligible (FR-047, FR-050).

## Assumptions

- Exact confirmation-attempt limit values are decided in planning, within FR-017.
- Only authenticated users can request verification emails, so request endpoints need no unauthenticated
  enumeration-neutral design. Registration remains restricted to local development, as in Feature 001.
- Email address change does not exist; FR-002's address binding protects future features.
- "Successfully issued" means the email was accepted for delivery by the sending service. BrightPath cannot observe
  later delivery or receipt.
- The verification email is in English, matching the current product copy.
- The owner's use of their own account in `brightpath_dev` is the owner's own data, used by the owner for manual
  testing; it is not production personal data copied into development (Principle IV), and it never enters automated
  testing (SPR-012).

## Dependencies

- Feature 001 account, session, sign-in, registration, dashboard and `/home` behavior.
- Feature 002 eligibility evaluation, activation, activation basis and records, lifecycle and restriction rules, and the
  Review step (as superseded below).
- Mailpit as the approved standalone local capture tool (D-EMAIL.15); installation and configuration belong to planning
  and implementation.
- The isolated test databases (`brightpath_test`, `brightpath_browser_test`) for MySQL and browser verification.

## Out of Scope

- Password recovery and reset; Google or other social sign-in; email address change; mobile number verification;
  identity and credential verification.
- Coach discovery, services, bookings and payments.
- Production email infrastructure deployment, sender domain configuration and production credentials.
- Changes to age eligibility, legal prerequisites, production eligibility enforcement (F002 UD-1, UD-3, UD-4) or the
  fictional-account development pathway.
- Any conversion of development-activated profiles to production eligibility.
- Public registration and the F001 OD-3 duplicate-email disclosure revisit.
- Unverified-account restrictions beyond existing approved rules; unrelated UI redesigns; unnecessary architectural
  changes.

## Unresolved Decisions and Production Prerequisites

| ID | Item | Effect in Feature 003 |
|---|---|---|
| PD-2 | Exact confirmation-attempt limits, and technical representation of links, request records, the new activation basis value and the local standard-activation setting | Planning decision within FR-015 to FR-017, FR-044 and FR-046 to FR-050 |

Resolved: PD-1 (local capture) by D-EMAIL.15; OD-1 (local activation of normally verified accounts) by Option B,
approved 2026-12-22.

### Planning obligations (D-EMAIL.13)

The technical plan MUST address: delivery failure and how a failed hand-off is detected; concurrent issuance and
concurrent requests (FR-044); atomic verification and duplicate confirmation (FR-022); and the limits of external email
delivery (acceptance is not receipt; later bounces are invisible).

### Pre-release Checklist (Feature 003)

These items block public release; they are not required for development integration. They are in addition to the
Feature 001 and Feature 002 checklists, none of which is removed.

| # | Item | Source | Status |
|---|---|---|---|
| PR3-1 | Production email delivery provider, sender identity and credentials configured through approved, secret-safe configuration, separate from the local capture configuration | D-EMAIL.10, D-EMAIL.15, D-EMAIL.16 | Open |
| PR3-2 | Operational readiness: deliverability (sender authentication), bounce and failure monitoring, and support handling | D-EMAIL.10 | Open |
| PR3-3 | Rate-limit keying verified behind the chosen hosting proxies | F001 closure | Open |
| PR3-4 | F001 OD-3 duplicate-email disclosure revisited, now that email verification exists, before public registration | F001 OD-3, SPR-009 | Open |
| PR3-5 | Manual screen-reader and forced-colours verification of the verification journeys | TR-011 | Open |
| PR3-6 | HTTPS for verification links and Secure cookies in production | F001 closure | Open |
| PR3-7 | Confirmation that local capture is not used, and cannot receive mail, in any production environment | D-EMAIL.15 | Open |
| PR3-8 | Both local activation pathways confirmed unavailable in production, with both settings absent or disabled there (extends F002 PR2-4) | OD-1 Option B, FR-051 | Open |
| PR3-9 | Rendering of the branded email checked in the main email clients the owner selects, in HTML and plain text | D-EMAIL.16 | Open |

Feature 002's PR2-1 ("email verification implemented and required for production activation") is satisfied for
development once Feature 003 is accepted. Production activation remains blocked by PR2-2, PR2-3 and PR2-4.

## Feature 001 and 002 Supersession

Feature 001 and 002 files are not modified. These entries are superseded **for Feature 003** (approved: D-EMAIL.14,
OD-1 Option B, 2026-12-22). Everything else in Features 001 and 002 is unchanged.

| Source | Superseded entry | Feature 003 replacement |
|---|---|---|
| F001 FR-072 (dashboard) | Email status "Not verified" with a note that verification isn't available yet | Real status with a send action (FR-038) |
| F001 FR-079 | "Unverified accounts MUST receive only the dashboard and their own account information" | Unverified accounts keep all current capabilities (FR-030, FR-031); verification is required only where an approved rule requires it |
| F001 FR-051 | Registration creates the account unverified and signs the user in | Unchanged, plus an automatic verification email request (FR-009 to FR-011) |
| F002 FR-008, UD-2 | "Email verification is not implemented"; activation by any route other than FR-009 denied | Email verification implemented; production eligibility still fails closed (FR-032); local activation also permitted by the standard activation pathway (FR-046) |
| F002 FR-009 | The development exception is the only local activation route | Retained unchanged as the fictional-account pathway (FR-034); the standard activation pathway is added (FR-046, FR-048) |
| F002 FR-010 | Applies to the development exception | Unchanged for the fictional-account pathway; its environment, capability and restriction rules also apply to the standard activation pathway (FR-051) |
| F002 FR-011 | Eligibility: production, or FR-009 (a) to (d) | Production, fictional-account pathway, or standard activation pathway, evaluated per profile by activation basis (FR-049); standard eligibility rules defined once and reusable for future production activation (FR-061) |
| F002 FR-013, FR-036 of this spec | Generic "not yet available" explanation | Also shows the email requirement status and the backend-reported availability (FR-036) |
| F002 FR-085, FR-104; DA-2 | Activation basis and record identify the development exception | Distinguish fictional-account and local standard-activation bases; neither becomes production-eligible; no conversion (FR-050) |
| F002 FR-102, FR-103 | Eligibility loss and restoration | Unchanged; also apply to verified-pathway Coaches (US6-10) |
| F002 TR-008, TR-011, SC-004 | Development activation tests assume one development route | Retained for the fictional-account pathway; TR-015 and TR-016 add the standard activation pathway. "Denied for non-designated accounts" now holds only when the standard activation pathway does not admit the account |
| F002 PR2-4 | Development exception confirmed unavailable in production | Extended to both pathways (PR3-8) |

## Decision Traceability

| Decision | Requirements | Tests and criteria |
|---|---|---|
| D-EMAIL.1 | FR-001 to FR-008 | TR-001, TR-004, SC-001, SC-002 |
| D-EMAIL.2 | FR-009 to FR-011 | TR-006 |
| D-EMAIL.3 | FR-030, FR-031 | TR-009 |
| D-EMAIL.4 | FR-012 to FR-014 | TR-003 |
| D-EMAIL.5 | FR-003 | TR-001 |
| D-EMAIL.6 | FR-015 to FR-019, FR-044 | TR-005, SC-004 |
| D-EMAIL.7 | FR-020 to FR-023, FR-038 to FR-040 | TR-002, TR-011, SC-007 |
| D-EMAIL.8 | FR-032 to FR-037 | TR-008, SC-008 |
| D-EMAIL.9 | FR-010, FR-024 to FR-026 | TR-006, SC-005 |
| D-EMAIL.10 | FR-027 to FR-029 | PR3-1, PR3-2 |
| D-EMAIL.11 | FR-006, FR-007, FR-020, FR-041 | TR-003, TR-004, SC-001, SC-002 |
| D-EMAIL.12 | FR-015 to FR-017, FR-025, FR-044 | TR-005, SC-004 |
| D-EMAIL.13 | FR-005, FR-025, FR-045; Planning obligations | TR-001, TR-013, SC-011 |
| D-EMAIL.14 | FR-032 to FR-037, FR-046, FR-048 to FR-052, SPR-010 | TR-008, TR-015, SC-008, SC-012 |
| D-EMAIL.15 | FR-027, FR-047, SPR-004; PR3-7 | TR-014 |
| OD-1 Option B | FR-046, FR-048 to FR-052, FR-059, FR-060, SPR-011, SPR-012; Owner Manual Verification; PR3-8 | TR-015, TR-016, SC-012, SC-013, SC-015 |
| AC-1 | FR-046 (standard rules and temporary safeguard), FR-049, FR-050, FR-061 | TR-015, TR-016, SC-012, SC-013 |
| D-EMAIL.16 | FR-028, FR-053 to FR-058; PR3-9 | TR-017, SC-014 |
| SC-1 Option A (amendment, 2026-12-22) | FR-021, FR-040, SPR-003; US1-5, US4-3, US4-4 | TR-001, TR-003, TR-011, SC-001 |
