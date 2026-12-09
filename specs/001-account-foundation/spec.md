# Feature Specification: User Authentication and Account Foundation

**Feature Branch**: `001-account-foundation`

**Created**: 2026-12-07 | **Extended**: 2026-12-07 (Increment 2), 2026-12-08 (Increment 3)

**Status (closure, 2026-12-09)**: planned implementation **complete**; development integration approved subject to
final documentation review; full feature acceptance **pending**; **not** production-ready. See
[closure.md](closure.md) (decisions D-CLOSE.1 to D-CLOSE.8 and the pre-release verification checklist).

**History**: Increment 1 implemented (commit `8740d8b`). Increment 2 implemented and committed (`2ec27f8`; T121
final review closed by owner approval, D-CLOSE.4). Increment 3 P0 implemented and verified (D-PROFILE.1 Option B); owner personal acceptance 22/22 and development-checkpoint approval 2026-12-08. Increment 4 (application Home and Coach discovery foundation, D-HOME.1 to D-HOME.3) specified and implemented 2026-12-09; owner personal acceptance 18/18 on 2026-12-09. Not full feature acceptance or public-release readiness.

**Input (Increment 1)**: User description: "User Authentication and Account Foundation — frontend phase: polished, responsive Sign Up and Sign In pages for BrightPath (single-account, dual-role model; no role choice at registration). Frontend-only; backend authentication, Google sign-in, sessions, email verification, password reset, and coach/tutor onboarding are out of scope for this phase and remain unavailable placeholders."

**Input (Increment 2)**: Project-owner brief "Feature 001, Increment 2: Functional Authentication", with approved decisions
D-AUTH.1 to D-AUTH.7: functional registration, Sign In, Sign Out, session management, frontend–backend integration,
and an authenticated Learner dashboard, using Laravel, Sanctum, MySQL, and the existing Next.js application.

## Increments

| Increment | Scope | Status | Where specified |
|---|---|---|---|
| 1 — Frontend phase | Sign Up and Sign In pages, client-side validation, placeholder notices, navigation | Implemented and committed (`8740d8b`); browser verification 70/70 (historical baseline); manual items pending | Sections "Clarifications" to "Out of Scope" below (unchanged, historical) |
| 2 — Functional authentication | Real registration, Sign In, Sign Out, sessions, Remember Me, `/dashboard`, account-aware navigation, versioned REST API | Implemented and committed (`2ec27f8`); PHPUnit 99/99, harness 110/110; manual items pending | Section "Increment 2 — Functional Authentication" |
| 3 — Personal profile management | Progressive shared personal profile: view and edit own profile at `/dashboard/profile`, `GET`/`PATCH /api/v1/profile` | P0 implemented; PHPUnit 125/125, harness 110/110, profile journey 21/21; owner acceptance 22/22; **development checkpoint approved** (2026-12-08). Open: screen-reader pass, Increment 2 manual items, CEO/PM review (SC-016). P1 photo and location deferred (approved) | Section "Increment 3 — Personal Profile Management" |
| 4 — Application Home and Coach discovery foundation | `/home` (default signed-in destination), `/discover` (honest empty state), expandable sidebar, account menu holds Dashboard and My Profile. Frontend only | Implemented 2026-12-09; decisions approved by the owner; owner personal acceptance 18/18; shared-form M9 defect fixed; final production regression 115/115, profile journey 21/21 (tasks.md, "Increment 4 owner acceptance, M9 correction and final regression") | Section "Increment 4 — Application Home and Coach Discovery Foundation" at the end of this document |

Increment 1 requirements remain in force unless the Increment 2 section lists them as superseded (see "Superseded
Increment 1 requirements"). Historical verification records for Increment 1 are preserved in `tasks.md`.

## Clarifications

### Session 2026-12-07

- Q: Where do the Forgot Password, Terms of Service, and Privacy Notice links lead? → A: Dedicated placeholder
  pages at `/forgot-password`, `/terms`, and `/privacy`, using the site's existing "coming soon" page pattern. Each
  states that the function or document is not yet available or published.
- Q: Should the authentication pages use the site's main navigation header and footer? → A: No. They use a
  focused, standalone layout (brand logo and back-to-home navigation, without the main site header and footer), as
  in the reference.
- Q: Which role terminology do the new pages use? → A: "Coach". It is the officially approved product terminology
  and is used in all newly implemented content. Existing "Tutor" wording elsewhere is unchanged by this feature. A
  site-wide terminology migration will be handled separately.
- Q: Which page addresses and labels are used? → A: The existing `/login` (Sign In) and `/signup` (Sign Up)
  addresses are kept. "Sign In" and "Sign Up" are used consistently in navigation and on the authentication pages.
- Q: How is the Terms/Privacy checkbox treated? → A: One combined checkbox, for demonstration purposes only. It
  does not represent actual legal acceptance or consent recording.
- Q: Is there a password length or strength rule? → A: No. The provisional 8-character minimum is removed. This
  phase validates only that password fields are filled in and that the confirmation matches. The final password
  policy will be set during backend authentication planning.
- Q: May submit actions be disabled before the page is interactive? → A: Yes. Submission is disabled until the
  page is interactive, and native submission is prevented by more than one safeguard (FR-034, FR-039).
- Q: Is a dedicated error colour approved? → A: Yes, one `--color-error` token (`#b3243b`), with its contrast
  verified against the actual backgrounds it is used on.
- Q: Which typeface does the Google button use? → A: BrightPath's existing typography for this demonstration. The
  button is clearly unavailable, and Google's branding requirements are revisited when real Google
  authentication is implemented.
- Q: What does the visual panel contain? → A: A sky-gradient brand panel with the BrightPath owl, clouds, and a
  "Learn without limits" callout card. No new imagery is introduced unless its usage rights are confirmed.

### Session 2026-12-07 (post-implementation review)

- Q: Is the visual design of the implemented Sign Up and Sign In pages approved? → A: Yes, by the developer,
  after reviewing the rendered pages. This is the developer's approval within the approved direction above. It
  does not replace the CEO/PM review in SC-008, which remains pending.
- Q: How do text inputs show focus? → A: One border only. Default: a 1px neutral navy border. Focused: a 2px navy
  border, drawn as a 1px border plus a 1px inset shadow so nothing shifts. Error: a red border that also thickens
  on focus. The site-wide outline is hidden on these inputs only, and the global focus rule is unchanged. In
  forced-colours (high contrast) mode the system focus outline still shows.
- Q: Do the password fields have placeholders? → A: Yes. Sign In: "Enter your password". Sign Up: "Create a
  password" and "Confirm your password". They use the same styling as the email placeholder and supplement the
  visible labels rather than replacing them. No password rule is implied.

## Overview

BrightPath is a Philippines-first tutoring and learning marketplace. This feature, `001-account-foundation`, will
deliver user authentication and the account foundation in stages. **The sections from here to "Out of Scope"
specify the first stage (Increment 1): the frontend Sign Up and Sign In pages.** Increment 2 (backend
authentication, frontend–backend integration, and the related account behaviour) is specified in the final section
of this document.

BrightPath follows a **single-account, dual-role model**: every person registers once as a user, without
choosing a role. Eligible registered users can later become Coaches through a separate onboarding process.

In this stage the pages are complete and interactive on the client side, but **no account is created and no one
is signed in**. Any operation that depends on the backend or a third-party provider is clearly presented as not
yet available, never as a working feature.

The pages are adapted from a reference composition provided by the developer, which is the primary layout
reference: a focused authentication page with the brand mark, a welcoming heading and description, social
sign-in, an "or" divider, a form card, and a switch-page link, paired with a large visual panel carrying a short
message card. The pages use BrightPath's existing brand identity and approved landing-page visual direction
rather than the reference's branding, imagery, or copy. The result must feel deliberately designed for
BrightPath, not like a generic template.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Prepare an account registration (Priority: P1)

A prospective learner arrives from the BrightPath landing page wanting to create an account. They see a welcoming
Sign Up page that clearly belongs to BrightPath. They enter their first name, last name, email address, and a
password, confirm the password, and tick the Terms of Service and Privacy Notice checkbox. While doing so they
get clear, accessible guidance whenever an entry is missing or invalid. When they submit a complete, valid form,
they are told plainly that account creation is not yet available. They are never told that an account was
created.

**Why this priority**: Registration is the entry point to every other BrightPath capability. It is also the
centrepiece of the upcoming CEO/PM review, where it shows the intended registration experience and the
single-account model.

**Independent Test**: Open the Sign Up page directly and exercise every field, toggle, validation rule, and
submission path. This needs no other part of the feature and demonstrates the complete registration experience.

**Acceptance Scenarios**:

1. **Given** a visitor on the Sign Up page, **When** the page loads, **Then** they see the BrightPath logo, a
   welcoming heading and supporting description, fields for First Name, Last Name, Email Address, Password, and
   Confirm Password, the combined Terms of Service and Privacy Notice checkbox, a Create Account action, a
   Continue with Google action, a link to the Sign In page, and a way back to the landing page. The main site
   header and footer are not shown.
2. **Given** a visitor on the Sign Up page, **When** they look for a role choice (learner or Coach), **Then** none
   is offered, and no date-of-birth, age-eligibility, mobile-verification, or identity-document input exists.
3. **Given** an empty Sign Up form, **When** the visitor activates Create Account, **Then** each required field
   shows its own error message, the unchecked Terms/Privacy checkbox shows an error, focus moves to the first
   invalid field, and no "not yet available" notice appears.
4. **Given** an email entry without a valid format (for example `maria@` or `maria.example.com`), **When** the
   visitor leaves the field or submits, **Then** an error explains that a valid email address is needed.
5. **Given** a password and a different confirmation, **When** the visitor leaves the confirmation field or
   submits, **Then** an error states that the passwords do not match.
6. **Given** any non-empty password (for example, a single character), **When** it is entered with a matching
   confirmation, **Then** no length or strength error is shown.
7. **Given** a visitor typing in a password field, **When** they activate its visibility toggle, **Then** the
   characters become readable, the toggle's accessible name and state change to reflect "hide", the entered value
   is unchanged, and the other password field's visibility is unaffected.
8. **Given** a field showing an error, **When** the visitor corrects the entry, **Then** that field's error
   clears without another submission.
9. **Given** a complete and valid form, **When** the visitor activates Create Account, **Then** a clearly visible
   notice, also announced to assistive technology, states that account creation is not yet available in this
   version and that nothing was sent or saved. No success message, redirect, or account confirmation occurs, and
   the entered values remain in the form.
10. **Given** a visitor on the Sign Up page, **When** they activate Continue with Google, **Then** a clearly
    visible and announced notice states that Google sign-in is not yet available. No external window,
    redirect, or third-party request occurs.
11. **Given** a visitor on the Sign Up page, **When** they activate the Terms of Service or Privacy Notice link,
    **Then** the corresponding placeholder page opens and states that the document is not yet published.

---

### User Story 2 - Prepare a sign-in (Priority: P2)

A returning visitor opens the Sign In page from the landing page. They enter their email address and password,
optionally reveal the password to check it, optionally tick Remember Me, and submit. Validation guides them if
something is missing or malformed. A valid submission tells them plainly that sign-in is not yet available.

**Why this priority**: Sign In completes the authentication pair and is needed for a coherent demonstration. It
reuses the patterns established by User Story 1, so it follows it in priority.

**Independent Test**: Open the Sign In page directly and exercise every field, toggle, link, and submission path.

**Acceptance Scenarios**:

1. **Given** a visitor on the Sign In page, **When** the page loads, **Then** they see the BrightPath logo, a
   welcoming heading and supporting description, Email Address and Password fields, a password visibility
   toggle, a Remember Me option, a Forgot Password link, a Sign In action, a Continue with Google action, a link
   to the Sign Up page, and a way back to the landing page. The main site header and footer are not shown.
2. **Given** an empty Sign In form, **When** the visitor activates Sign In, **Then** both fields show required
   errors and focus moves to the first invalid field.
3. **Given** a malformed email address, **When** the visitor leaves the field or submits, **Then** an email
   format error appears.
4. **Given** any non-empty password, **When** the visitor submits with a valid email, **Then** no password length
   or strength rule is applied.
5. **Given** a valid form, with or without Remember Me ticked, **When** the visitor activates Sign In, **Then** a
   clearly visible and announced notice states that sign-in is not yet available and that nothing was sent or
   saved. No success message or redirect occurs.
6. **Given** a visitor on the Sign In page, **When** they activate Continue with Google, **Then** the same kind of
   "Google sign-in is not yet available" notice appears, and no external window, redirect, or request occurs.
7. **Given** a visitor on the Sign In page, **When** they activate Forgot Password, **Then** the Forgot Password
   placeholder page opens and states that password reset is not yet available. No password-reset behaviour is
   simulated.

---

### User Story 3 - Move between the landing page and the authentication pages (Priority: P3)

A visitor can reach Sign Up and Sign In from the site's existing entry points, switch between the two
authentication pages, and return to the landing page at any time.

**Why this priority**: Navigation makes the two pages part of the product rather than isolated screens. It
depends on at least one of the pages existing.

**Independent Test**: From the landing page, follow every Sign Up and Sign In entry point in the desktop header,
the mobile menu, and the footer. Switch between the two pages, open each placeholder page, and return home. Then
confirm the landing page and other existing pages are otherwise unchanged.

**Acceptance Scenarios**:

1. **Given** the landing page at desktop width, **When** the visitor activates the header's "Sign In" or
   "Sign Up" entry point, **Then** the corresponding authentication page opens.
2. **Given** the landing page at mobile width with the menu open, **When** the visitor activates "Sign In" or
   "Sign Up", **Then** the corresponding authentication page opens.
3. **Given** the site footer, **When** the visitor activates its "Sign In" or "Sign Up" link, **Then** the
   corresponding authentication page opens.
4. **Given** the Sign Up page, **When** the visitor activates "Sign in" in the switch-page prompt, **Then** the
   Sign In page opens, and the reverse holds on the Sign In page.
5. **Given** either authentication page, **When** the visitor activates the back-to-home navigation or the
   BrightPath logo, **Then** the landing page opens.
6. **Given** a placeholder page (Forgot Password, Terms of Service, or Privacy Notice), **When** it loads,
   **Then** it shows the site's standard header and footer, states that the function or document is not yet
   available or published, and offers a way back to the relevant authentication page and to the landing page.
7. **Given** the landing page and the other existing pages after this feature, **When** they are compared with
   their prior state, **Then** their addresses, content, layout, and behaviour are unchanged, apart from the
   entry-point wording permitted by FR-031.

---

### Edge Cases

- **Whitespace-only entries**: names or emails containing only spaces are treated as empty. Leading and trailing
  spaces around an email address are ignored for format checking. Passwords are not trimmed, but a password made
  up only of spaces is still treated as filled in.
- **Names with diverse characters**: names containing spaces, hyphens, apostrophes, periods, or accented letters
  (for example "María José", "Dela Cruz", "O'Neil", "Sto. Tomas", "Ñino") are accepted. No character-set
  restriction is applied to names.
- **Very long entries**: entries at the name and email limits (FR-010) are accepted, entries beyond them cannot
  be typed, and long passwords are accepted. The layout does not break for any entry length.
- **Confirmation changed after a mismatch**: if the visitor edits the Password field after a mismatch error,
  matching is re-evaluated, and the error clears or remains accordingly.
- **Repeated submissions**: activating a submit or Google action repeatedly shows a single current notice, with
  no stacked duplicates and no other effect.
- **Paste and autofill**: values pasted or filled in by the browser or a password manager are validated exactly
  like typed values.
- **Password visibility on navigation**: password fields start hidden whenever a page is opened, including on
  return through browser history.
- **Browser back and forward**: moving between the landing page, the authentication pages, and the placeholder
  pages with browser history works without errors.
- **Zoom and text resize**: at 200% zoom and at a 320 CSS-pixel viewport width, all content remains readable and
  operable without two-dimensional scrolling.
- **Reduced motion**: when the visitor's system requests reduced motion, the pages show no non-essential motion.
- **Visiting with scripting unavailable, or before the page is interactive**: the pages remain readable and the
  navigation links work. The submit actions are disabled, a short note explains that the form needs JavaScript,
  and neither pressing Enter nor any other action submits the form or transmits entered values (FR-039).

## Requirements *(mandatory)*

### Functional Requirements

**Sign Up page**

- **FR-001**: The Sign Up page, at the existing `/signup` address, MUST present the BrightPath logo (linking to
  the landing page), a welcoming heading, and a supporting description.
- **FR-002**: The Sign Up page MUST collect First Name, Last Name, Email Address, Password, and Confirm Password,
  each with a persistent visible label and an appropriate example placeholder or hint. Placeholders MUST NOT
  replace labels and MUST NOT resemble real personal data (for example, use `you@example.com`).
- **FR-003**: The Sign Up page MUST NOT ask the user to choose a role (learner or Coach), and MUST NOT collect
  date of birth, age-eligibility confirmation, mobile number or verification, government ID, or any other
  registration data not listed in FR-002 and FR-004.
- **FR-004**: The Sign Up page MUST include one required checkbox for Terms of Service acceptance and Privacy
  Notice acknowledgment. Both document names MUST be identifiable in the label text and link to their placeholder
  pages (FR-024). This checkbox exists for demonstration only. It MUST NOT be presented or treated as actual legal
  acceptance or consent, and its state MUST NOT be recorded anywhere.
- **FR-005**: The Sign Up page MUST provide a Create Account action, a Continue with Google action, a prompt
  linking to the Sign In page, and navigation back to the landing page.

**Sign In page**

- **FR-006**: The Sign In page, at the existing `/login` address, MUST present the BrightPath logo (linking to the
  landing page), a welcoming heading, and a supporting description.
- **FR-007**: The Sign In page MUST collect Email Address and Password, each with a persistent visible label.
- **FR-008**: The Sign In page MUST provide a Remember Me checkbox, a Forgot Password link, a Sign In action, a
  Continue with Google action, a prompt linking to the Sign Up page, and navigation back to the landing page.

**Validation (client-side, user-experience only)**

- **FR-009**: Required-field validation MUST apply to every field and to the Terms/Privacy checkbox on Sign Up,
  and to Email Address and Password on Sign In. Name and email entries consisting only of whitespace MUST be
  treated as empty.
- **FR-010**: Provisional input limits for names and email, to be aligned with the authoritative backend rules in
  a later stage:
  - First Name and Last Name: at most 100 characters each.
  - Email Address: at most 254 characters, and of the form `local-part@domain` where the domain contains at least
    one dot and no spaces.
- **FR-011**: The Sign Up Confirm Password value MUST exactly match the Password value. Matching MUST be
  re-evaluated when either field changes after an error has been shown.
- **FR-012**: Password fields MUST be validated only for presence (and, for Confirm Password, matching). No
  minimum or maximum length, composition, or strength rule may be applied, displayed, or implied on either page.
  The password policy is deferred to backend authentication planning.
- **FR-013**: A field MUST be validated when the user leaves it after interacting with it, and every field MUST be
  validated on submission. Errors MUST NOT appear for a field the user has not yet interacted with, until
  submission. Once shown, an error MUST update as the user edits that field.
- **FR-014**: Each error message MUST be specific (state what is wrong and how to fix it), be shown next to its
  field, be programmatically associated with that field, and mark the field as invalid to assistive technology.
  Errors MUST NOT be conveyed by colour alone.
- **FR-015**: On a submission with invalid entries, focus MUST move to the first invalid field, and no
  not-available notice may be shown.
- **FR-016**: Client-side validation MUST be described, in code comments and in the plan, as a user-experience
  aid only. It MUST NOT be treated as authoritative. Authoritative validation is a backend responsibility in a
  later stage.

**Password visibility**

- **FR-017**: Each password field (Password and Confirm Password on Sign Up, Password on Sign In) MUST have its
  own visibility toggle. The toggle MUST be operable by keyboard and pointer, have an accessible name that
  reflects its current action ("Show password" / "Hide password", or equivalent wording identifying which
  field), and expose its state to assistive technology.
- **FR-018**: Toggling visibility MUST NOT change the entered value, the field's validation state, or the other
  password field's visibility. Password fields MUST be hidden by default each time a page is opened.

**Unavailable operations (placeholders)**

- **FR-019**: When a Sign Up or Sign In form passes client-side validation and is submitted, the page MUST show a
  clearly visible notice, announced to assistive technology, stating that the operation is not yet available
  because accounts are not yet connected, and that no information was sent or saved.
- **FR-020**: Activating Continue with Google on either page MUST show a clearly visible, announced notice that
  Google sign-in is not yet available. It MUST NOT open a window, redirect, or contact any external service. The
  action MUST remain focusable and operable so that every user can discover the notice.
- **FR-021**: The pages MUST NOT show any success message, account confirmation, signed-in state, welcome-back
  state, or redirect that implies an account was created or a user was signed in.
- **FR-022**: The Remember Me checkbox MUST be operable but MUST have no effect beyond its own checked state in
  this phase, and MUST NOT cause any information to be remembered.
- **FR-023**: The Continue with Google action MUST follow Google's published sign-in button branding guidance for
  logo use and wording, to the extent applicable to a not-yet-functional button, while using BrightPath's
  existing typography. Nothing about it may imply that Google authentication is operational. Full branding
  compliance is revisited when Google authentication is implemented.
- **FR-024**: Forgot Password MUST link to a placeholder page at `/forgot-password`, and the Terms of Service and
  Privacy Notice references MUST link to placeholder pages at `/terms` and `/privacy`. These pages MUST follow the
  site's existing "coming soon" page pattern (standard site header and footer), state clearly that the function
  or document is not yet available or published, and offer navigation back to the relevant authentication page
  and to the landing page. No legal text and no password-reset flow may be invented.

**Privacy and data handling**

- **FR-025**: Entered names, email addresses, passwords, and checkbox states MUST NOT be transmitted to any server
  or third party, written to any persistent or session storage on the device, placed in the page address, or
  written to logs or diagnostic output.
- **FR-039**: Entered values MUST NOT be transmittable through native form submission at any time, including
  before the page becomes interactive and when scripting is unavailable. This MUST NOT rely solely on disabling
  the submit action: multiple independent safeguards are required, so that values are neither included in nor
  serialised by any native submission.
- **FR-026**: Each field MUST identify its input purpose (given name, family name, email, new password, current
  password) so that browsers, password managers, and assistive technology can assist correctly.

**Layout, branding, and copy**

- **FR-027**: The Sign Up and Sign In pages MUST use a focused, standalone layout without the main site navigation
  header and footer, showing the BrightPath logo and a back-to-home navigation instead. Both pages MUST share
  this layout, adapted from the developer's reference composition. On large screens, the authentication content
  appears alongside a sky-gradient brand panel featuring the BrightPath owl, clouds, and a "Learn without limits"
  callout card. On smaller screens, the form content comes first and the panel is reduced or omitted so that it
  does not delay access to the form.
- **FR-028**: The pages MUST use BrightPath's existing logo, typography, colour palette, button styles, focus
  styles, and visual language, consistent with the approved landing page. They MUST NOT adopt the reference's
  brand, product name, imagery, statistics, or copy, and MUST avoid generic template styling.
- **FR-029**: Copy MUST be welcoming, plain, and accurate. It MUST NOT include unverified claims or statistics
  (such as counts of Coaches, courses, or users). All newly written content that refers to the teaching role MUST
  use the term "Coach". Existing "Tutor" wording outside the new content MUST NOT be changed by this feature.
- **FR-030**: No new imagery may be introduced unless its usage rights are confirmed. Brand visuals MUST NOT
  depict or be presented as a real BrightPath user. Decorative visuals MUST be hidden from assistive technology.

**Site integration**

- **FR-031**: Every existing sign-in and sign-up entry point in the shared site navigation (desktop header,
  mobile menu, and footer) MUST lead to the Sign In (`/login`) and Sign Up (`/signup`) pages and MUST be labelled
  "Sign In" and "Sign Up". All existing public addresses MUST be preserved, and no other change to the landing
  page or to unrelated pages is permitted.

**Responsive design and accessibility**

- **FR-032**: All new pages MUST be fully usable at viewport widths from 320 CSS pixels to at least 1920 CSS pixels,
  including mobile, tablet, laptop, and desktop sizes, without horizontal scrolling, clipped content, or
  overlapping elements.
- **FR-033**: All new pages MUST use semantic structure: one main heading per page, landmark regions, a means to
  skip to the main content where navigation precedes it, a properly labelled form, and grouped related controls.
- **FR-034**: All interactive elements MUST be reachable and operable by keyboard in a logical order that matches
  the visual order, MUST have a clearly visible focus indicator, and MUST provide visible hover and pressed
  states. Where a disabled state is used, it MUST be visually distinct and MUST NOT be the only way an error is
  communicated. Once a page is interactive, submit actions MUST remain enabled so that users can discover
  validation errors. Before the page becomes interactive, or when scripting is unavailable, submit actions MUST be
  disabled and native form submission (including keyboard submission) MUST be prevented (see FR-039).
- **FR-035**: Text MUST meet a contrast ratio of at least 4.5:1 (3:1 for large text), and essential non-text
  elements (field borders, focus indicators, checkboxes, icons) at least 3:1, in all states, including error and
  placeholder text.
- **FR-036**: Interactive targets MUST be at least 24×24 CSS pixels, and primary actions and form controls MUST
  follow the site's existing comfortable touch size.
- **FR-037**: Motion MUST be minimal, MUST NOT interfere with form use, and MUST be suppressed when the user
  requests reduced motion.
- **FR-038**: Each new page MUST have a distinct, descriptive document title.

### Testing Requirements *(mandatory — Constitution Principle V)*

- **TR-001**: Static analysis (lint) and type checking of the frontend application MUST pass with no errors.
- **TR-002**: A production build of the frontend application MUST complete successfully. A successful build is
  not treated as proof of functional correctness.
- **TR-003**: A written manual verification script MUST be produced and executed, covering:
  - every acceptance scenario in User Stories 1–3
  - every edge case listed above
  - each validation rule in FR-009 to FR-015, with success, failure, and boundary values (for example, 100- and
    101-character names, a 254- and 255-character email, a single-character password, and a whitespace-only name)
  - confirmation that no success state or data persistence occurs (FR-019 to FR-022, FR-025)
- **TR-004**: Responsive verification MUST be performed at, at minimum, 320, 375, 768, 1024, 1280, and 1440 CSS
  pixel widths, and at 200% zoom.
- **TR-005**: Accessibility verification MUST include:
  - a keyboard-only walk-through of all new pages
  - focus-visibility checks
  - checks that error messages and notices are announced and associated with their fields
  - contrast checks for all states
  - a reduced-motion check

  An automated accessibility scan MAY supplement, but not replace, these checks. Results MUST NOT be reported as
  verified WCAG conformance.
- **TR-006**: Regression verification MUST confirm that the landing page and the other existing pages keep their
  addresses and are unchanged apart from FR-031, at desktop and mobile widths, including the mobile menu.
- **TR-007**: Verification MUST confirm FR-025 and FR-039 by inspecting the device's storage and the network
  activity during form use and submission, including with scripting disabled. No form data and no outgoing request
  may result from form interaction.
- **TR-008**: Automated frontend tests are not part of this phase, because the frontend testing framework is a
  deferred decision under the constitution, and no testing framework or other dependency may be added. Any
  automated tests added in later stages MUST cover these scenarios. Backend automated tests are not applicable to
  this phase, because no backend behaviour changes. The later backend authentication stages MUST include positive
  and negative automated tests (Constitution Principle IV).
- **TR-009**: Browser-based visual inspection MUST be performed. Where it cannot be performed in the AI-assisted
  environment, it MUST be reported as "Manual verification required", with the remaining checks listed.

### Key Entities *(transient — nothing is persisted in this phase)*

- **Registration entry**: the values a visitor enters on Sign Up: first name, last name, email address, password,
  password confirmation, and the Terms/Privacy checkbox state. It exists only while the page is open and is
  discarded on leaving or reloading the page.
- **Sign-in entry**: the values a visitor enters on Sign In: email address, password, and the Remember Me choice.
  It exists only while the page is open.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 100% of the validation scenarios in the manual verification script (TR-003) produce the specified
  message or outcome. Zero scenarios produce a success message, an account confirmation, or a redirect implying
  sign-in.
- **SC-002**: During verification, zero form values (including passwords) appear in device storage, the page
  address, or outgoing network requests (TR-007).
- **SC-003**: All new pages can be completed using a keyboard alone, with a visible focus indicator on 100% of
  interactive elements and a logical focus order.
- **SC-004**: At each tested width (320–1440 CSS pixels) and at 200% zoom, there is no horizontal scrolling, no
  clipped or overlapping content, and every control remains operable.
- **SC-005**: 100% of tested text and essential non-text elements meet the contrast thresholds in FR-035 in all
  states.
- **SC-006**: A first-time user can fill in the Sign Up form correctly and reach the not-available notice in under
  2 minutes, and the Sign In form in under 30 seconds.
- **SC-007**: 100% of site sign-in and sign-up entry points (desktop header, mobile menu, footer) are labelled
  "Sign In" or "Sign Up" and open the correct page. All pre-existing public addresses still resolve, and the
  regression check finds no unintended differences.
- **SC-008**: In the CEO/PM review, the pages are judged visually consistent with the approved landing page and
  suitable as the basis for the production authentication experience, with no reviewer mistaking a placeholder
  action for working functionality.

## Assumptions

- The approved landing page and existing site components define the visual direction, as described in the
  project guidance. No separate design-system document exists yet, and this feature does not create one.
- The combined Terms/Privacy checkbox is a demonstration of the intended interaction only. Whether the Privacy
  Notice requires a separate consent mechanism under RA 10173, and how acceptance is recorded, are legal and
  business matters for a later stage. This UI does not establish legal compliance.
- The provisional name and email limits in FR-010 follow common practice and will be replaced by the
  authoritative backend rules when backend authentication is specified. The password policy is entirely deferred
  to that stage.
- Remember Me, Forgot Password, Continue with Google, and form submission are visual and interaction placeholders
  only. Their real behaviour (session duration, password reset, OAuth provider integration) belongs to later
  stages, and the authentication packages and providers remain deferred decisions.
- Offering Google as a future sign-in option reflects the developer's brief. The integration mechanism itself
  remains a deferred decision.
- English is the interface language for this phase, consistent with the existing site.
- The placeholder pages are linked only from the authentication pages. They are not added to the site navigation.

## Dependencies

- The existing BrightPath frontend: logo, brand typography and colours, sky background treatment, shared button
  and focus styles, site navigation, the "coming soon" page pattern, and the landing page.
- Later stages of `001-account-foundation` (backend authentication, API contract, and integration) will replace
  the placeholders and authoritative-validation gaps described here.

## Out of Scope

- Backend authentication, API endpoints, database schema or migrations, and session management.
- Real Google sign-in or any OAuth integration.
- Email verification, password reset, and account recovery flows.
- Password policy (length, composition, strength).
- Coach onboarding, roles, permissions, and eligibility or verification requirements (age, parental consent,
  identity, mobile verification).
- Authoring Terms of Service or Privacy Notice content, or recording legal acceptance or consent.
- Site-wide migration from "Tutor" to "Coach" terminology.
- Changes to unrelated pages, or a redesign of the landing page.
- Introducing a frontend automated testing framework or any new dependency.

(The first item, together with password policy, sessions and the Remember Me placeholder, moves into scope in
Increment 2 below. The remaining items stay out of scope.)

---

# Increment 2 — Functional Authentication

**Scope**: real registration (local development only), Sign In, Remember Me, Sign Out, session management,
frontend–backend integration, account-aware navigation, and an authenticated Learner dashboard at `/dashboard`.
This increment extends, and does not replace, the Increment 1 pages and their approved visual design.

## Increment 2 Clarifications

### Session 2026-12-07 (approved project-owner decisions)

The project owner approved seven decisions. They are the authoritative requirements for this increment, and each
requirement below cites the decision it implements.

- **D-AUTH.1 Authentication mechanism**: Laravel Sanctum, first-party cookie-based SPA authentication. Laravel is
  the authoritative authentication and authorization boundary. Future mobile clients may use Sanctum API tokens,
  but no token issuance is implemented now. No bearer tokens for web sign-in, and no authentication data in browser
  storage. CSRF protection, secure sessions, and rate limiting are required. No additional authentication packages
  without justification and approval.
- **D-AUTH.2 Account and profile**: one shared account per registered person (existing `users` table) plus one
  minimal personal profile (new `user_profiles` table: first and last name). Atomic creation, enforced constraints,
  protected attributes, the existing database sessions and password-reset token storage are reused, new migrations
  only. No role, learner, or Coach profile tables, and no unresolved personal-information fields.
- **D-AUTH.3 Password and validation policy**: passwords of 12–128 characters, no composition rules, Unicode and
  spaces allowed, never modified, confirmation required, Argon2id preferred without silent fallback, and a reviewed
  local common-password blocklist. Name and email rules as listed in FR-047 and FR-048.
- **D-AUTH.4 Behaviour**: registration signs the new user in and goes to `/dashboard`. Sign In verifies
  credentials and account status. Remember Me uses the framework mechanism. Sign Out fully ends the session.
  Unverified accounts get only basic account access. Registration is restricted to local development.
- **D-AUTH.5 API**: five essential endpoints under the versioned REST API, with an explicit account representation
  and conventional status codes.
- **D-AUTH.6 Frontend**: React Context and hooks, a central Fetch client, four authentication states, a new
  `(dashboard)` route group, client-side guards backed by mandatory backend protection, and the existing designs
  preserved.
- **D-AUTH.7 Testing and security**: existing approved tools only, the session settings, the rate limits, local
  origins, development-only registration, and isolated test databases.

The minimum password length is **12 characters** (the owner's correction of an earlier 15-character draft).

## Increment 2 User Scenarios & Testing *(mandatory)*

### User Story 4 - Create a working account (Priority: P1) 🎯 Increment 2 MVP

A prospective learner fills in the existing Sign Up page and submits it. Their account and personal profile are
created, they are signed in straight away, and they land on their dashboard, which greets them by name. Their email
address is shown as not yet verified.

**Why this priority**: without a real account, no other Increment 2 behaviour can be demonstrated. It is the
centrepiece of the CEO/PM demonstration.

**Independent Test**: with development registration enabled, register a fictional account from `/signup` and
confirm that the dashboard shows that account's details. Then confirm in the backend that exactly one account and
one profile exist for it.

**Acceptance Scenarios**:

1. **Given** registration is enabled in local development, **When** a visitor submits valid details, **Then** an
   account and a profile are created together, the visitor is signed in with a new session, and `/dashboard` opens
   showing their first and last name, email address, "Active" status, and "Not verified" email status.
2. **Given** a submitted email with surrounding spaces and capital letters (for example `  Maria.Santos+demo@Example.com `),
   **When** registration succeeds, **Then** the stored and displayed email is `maria.santos+demo@example.com`,
   with its dot and plus suffix kept.
3. **Given** an email already registered in any letter case, **When** someone registers with it, **Then** no
   account is created and the email field shows the duplicate-address message (FR-053). No other account
   information is revealed.
4. **Given** a password of 11 characters, **When** submitted, **Then** an error states that the password needs at
   least 12 characters. A password of exactly 12 or exactly 128 characters is accepted, and one of 129 is rejected.
5. **Given** a password made of words and spaces, or containing non-Latin characters (for example
   `mga bituin sa langit ñ`), **When** registered, **Then** it is accepted, and Sign In works only with exactly
   the same characters, including its spaces.
6. **Given** a password found on the common-password blocklist, **When** submitted, **Then** an error asks for a
   less common password, without implying any composition rule.
7. **Given** a password and a different confirmation, **When** submitted, **Then** the confirmation field shows a
   mismatch error and nothing is created.
8. **Given** names such as `María José`, `Dela Cruz`, `O'Neil-Reyes`, or `Sto. Tomas`, **When** submitted, **Then**
   they are accepted and stored without their surrounding spaces. A name of only spaces is rejected as empty.
9. **Given** the submitted data includes extra fields such as an account status, verification time, or identifier,
   **When** registration succeeds, **Then** those values are ignored: status is "active" and the email is unverified.
10. **Given** registration is disabled, or the backend is not running in local development, **When** anyone submits
    a registration, **Then** it is refused as unavailable, nothing is created, and the page shows that account
    creation is not available in this environment.
11. **Given** the profile cannot be saved for any reason, **When** registration runs, **Then** no account is left
    behind.
12. **Given** a visitor double-clicks Create Account or presses Enter repeatedly, **When** the first request is in
    progress, **Then** only one registration request is sent and the button shows a busy state.

---

### User Story 5 - Sign in to an existing account (Priority: P1)

A returning learner signs in with their email and password, optionally ticking Remember Me, and lands on their
dashboard. Mistakes produce a clear but generic message, and repeated failures are slowed down.

**Why this priority**: Sign In is the everyday entry point, and the demonstration needs it as well as registration.

**Independent Test**: with a fictional existing account, sign in from `/login` with and without Remember Me, then
try a wrong password, an unknown email, and a restricted account.

**Acceptance Scenarios**:

1. **Given** an active account, **When** the correct email (in any letter case, with surrounding spaces) and
   password are submitted, **Then** the user is signed in with a new session and `/dashboard` opens.
2. **Given** a wrong password, or an email with no account, **When** submitted, **Then** the same generic message
   ("The email or password is incorrect.") appears in both cases, and nothing reveals which one was wrong.
3. **Given** a restricted (non-active) account, **When** its correct credentials are submitted, **Then** no session
   is established and a message states that the account can't be used to sign in right now.
4. **Given** five failed attempts within one minute for the same email from the same network address, **When** a
   sixth attempt is made, **Then** it is refused with a "too many attempts" message stating when to try again, and
   the limit clears by itself afterwards. No account is permanently locked.
5. **Given** Remember Me was ticked at Sign In, **When** the browser is closed and reopened (session ended) within
   30 days, **Then** the user is still signed in. **Given** more than 30 days have passed since the remembered
   sign-in was issued, **Then** they must sign in again, even if the browser kept the cookie.
6. **Given** Remember Me was not ticked, **When** the session has been idle for more than 120 minutes, **Then** the
   user must sign in again.
7. **Given** a password longer than 128 characters that was never valid for registration, **When** submitted at
   Sign In, **Then** the generic failure appears (no policy rule is applied at Sign In), up to the bounded input
   size.

---

### User Story 6 - See my account on a protected dashboard (Priority: P1)

A signed-in learner opens `/dashboard` and sees a personal welcome and their own account information. Refreshing the
page keeps them signed in. People who are not signed in are sent to Sign In, and private information never appears
before the backend confirms who is signed in.

**Why this priority**: the dashboard is the visible proof that authentication works and the landing point for both
registration and Sign In.

**Independent Test**: sign in, refresh `/dashboard`, open it in a fresh browser without a session, and simulate the
backend being unavailable.

**Acceptance Scenarios**:

1. **Given** a signed-in user, **When** `/dashboard` loads, **Then** a loading state shows first (with no personal
   data), followed by a welcome using their first name, their full name, email address, account status, and email
   verification status, a Sign Out action, and a short note that BrightPath is a development preview.
2. **Given** a signed-in user, **When** they refresh `/dashboard`, **Then** the backend restores their session and
   the same information appears.
3. **Given** a visitor who is not signed in, **When** they open `/dashboard`, **Then** they are taken to `/login`
   without any personal data being shown.
4. **Given** a signed-in user, **When** they open `/login` or `/signup`, **Then** they are taken to `/dashboard`.
   Public pages such as `/` and `/tutors` stay accessible to them.
5. **Given** the backend cannot be reached or returns an unexpected error while checking the session, **When**
   `/dashboard` loads, **Then** an error message with a Try again action appears. The user is not treated as signed
   out and is not redirected to `/login`.
6. **Given** the session has expired, **When** the user next loads or returns to `/dashboard`, **Then** they are
   taken to `/login`.
7. **Given** an account becomes restricted while its owner is signed in, **When** their next request reaches the
   backend, **Then** the session is ended, access is refused, and they see that the account can't be used right now.
8. **Given** an unverified account, **When** signed in, **Then** only the dashboard and the user's own account
   information are available. No marketplace actions (booking, messaging, payment) exist in this increment.
9. **Given** two different signed-in users in two browsers, **When** each loads the dashboard, **Then** each sees
   only their own account information.

---

### User Story 7 - Sign out securely (Priority: P2)

A signed-in learner chooses Sign Out. Their session ends on the server, any remembered sign-in stops working, and
they return to the Sign In page. Going Back in the browser does not show their account information again.

**Why this priority**: a complete and trustworthy session lifecycle; it depends on Sign In (US5).

**Independent Test**: sign in with Remember Me, sign out, then use the Back button, refresh, and replay the old
session cookie.

**Acceptance Scenarios**:

1. **Given** a signed-in user, **When** they activate Sign Out, **Then** the Sign Out action shows a busy state, the
   server ends the session, the remembered sign-in is revoked and its cookie cleared, a new CSRF token is issued,
   and `/login` opens.
2. **Given** a user has just signed out, **When** they press Back to return to `/dashboard`, **Then** no account
   information is shown and they are taken to `/login`.
3. **Given** a copy of the session cookie from before Sign Out, **When** it is sent again, **Then** it is not
   accepted as signed in.
4. **Given** Sign Out cannot reach the server, **When** it fails, **Then** the user stays on the dashboard, sees an
   error, and can try again. Their state is not cleared locally as if Sign Out had succeeded.
5. **Given** the session had already expired, **When** the user activates Sign Out, **Then** they are taken to
   `/login`.

---

### User Story 8 - Account-aware site navigation (Priority: P3)

While browsing public pages, a signed-in user sees a way to their dashboard and to sign out instead of the Sign In
and Sign Up entry points. The site's design is otherwise unchanged.

**Why this priority**: polish that makes the signed-in state visible across the site; it depends on US5 and US6.

**Independent Test**: compare the header on `/` while signed out, while the session check is loading, and while
signed in, at desktop and mobile widths.

**Acceptance Scenarios**:

1. **Given** a signed-in user on a public page, **When** the header renders at desktop width or in the mobile menu,
   **Then** "Dashboard" and "Sign Out" replace "Sign In" and "Sign Up", in the existing button styles.
2. **Given** a signed-out visitor, or a session check that is still loading or has failed, **When** the header
   renders, **Then** it shows "Sign In" and "Sign Up" as in Increment 1, with no personal data.
3. **Given** a signed-in user, **When** they use the header's Sign Out, **Then** the same behaviour as US7 applies.

---

### Increment 2 Edge Cases

- **Expired CSRF token or session during a form**: a submission rejected only because the security token expired
  (419) is retried once after the token is refreshed, because such a request was rejected before any processing. If
  it fails again, the user sees a message asking them to try again. No other failed submission is retried
  automatically.
- **Ambiguous registration outcome**: if the connection drops after Create Account is sent, the page does not resend
  it. It explains that the result is unknown, checks whether the user is now signed in, and goes to the dashboard if
  so. Otherwise it asks the user to try signing in before registering again.
- **Backend unavailable**: Sign In, Sign Up and Sign Out show a "couldn't reach BrightPath" message. The dashboard
  shows an error with Try again. None of these is treated as signed out.
- **Rate limited**: the message states roughly how long to wait, based on the server's retry information.
- **Two tabs**: signing out in one tab means the other tab's next backend request finds the user signed out, and
  that tab then goes to `/login`.
- **Remember Me on several devices**: Remember Me uses one remembered-sign-in credential per account, shared by the
  devices that ticked it. Signing out on any device revokes remembered sign-in on all of them (framework
  behaviour). All of them stop being remembered no later than 30 days after the credential was issued (OD-1).
- **Restricted account with Remember Me**: the remembered sign-in is refused and revoked on its next use.
- **Unicode look-alikes and normalization**: passwords are stored exactly as typed, without Unicode normalization
  (D-AUTH.3: never modified). A password typed in a differently composed form (for example a precomposed versus a
  combining accent) on another device may therefore not match. This is accepted and documented.
- **Character counting**: password and name lengths count Unicode characters (code points), consistently in the
  browser and the backend. A user-perceived character made of several code points (some emoji, combining marks)
  counts as more than one.
- **Paste and password managers**: pasted and autofilled values are submitted exactly as entered. Password fields
  have no input length cap that could silently cut a pasted password; over-long values produce a validation message
  instead.
- **Email with internal spaces or without a domain dot**: rejected as invalid format.
- **Very fast navigation before the session check finishes**: protected content stays hidden until the check
  finishes; guest pages may show their (non-private) forms meanwhile and redirect once the check finds a session.

## Increment 2 Requirements *(mandatory)*

### Functional Requirements

**Accounts and personal profiles (D-AUTH.2)**

- **FR-040**: Every registered person MUST have exactly one account and exactly one personal profile linked to it.
  The link MUST be enforced by the data store (unique reference, referential integrity).
- **FR-041**: Account and profile creation MUST be atomic. If either fails, neither may remain.
- **FR-042**: The account MUST hold only: an identifier, a unique normalized email address (at most 255
  characters), an email-verification time (empty at registration), a secure password hash, an account status (up to
  32 characters, default "active"), the remembered-sign-in credential, and creation and update times. Subject to
  OD-1, it also holds the remembered-sign-in expiry time. The profile MUST hold only: an identifier, the account
  reference, first name (at most 100 characters), last name (at most 100 characters), and creation and update times.
  The account's existing single "name" attribute MUST be removed. No existing account records depend on it
  (verified 2026-12-07; re-verified before migration).
- **FR-043**: Account status MUST be independent of email verification, eligibility, and Coach status. The allowed
  values are `active` and `suspended` (OD-2). Only `active` permits signing in and authenticated access. An active
  account is not thereby email-verified, eligible for transactions, or a Coach. Any unknown or unsupported stored
  status MUST fail closed, and be treated as not active.
- **FR-044**: The account status, email-verification time, identifiers, remembered-sign-in credential, password
  hash, and timestamps MUST NOT be settable through any user-submitted data. Only the fields listed in FR-046 and
  FR-054 are accepted from users.
- **FR-081**: Email uniqueness MUST compare the normalized value exactly. Two addresses that differ after
  normalization (for example only by an accent) are distinct accounts. The data store MUST NOT apply its own case-
  or accent-insensitive equivalence to the email column. This is implemented with a binary collation on that column
  only (research R31).
- **FR-045**: No learner profile, Coach profile, role, or permission records may be introduced, and no date of
  birth, mobile number, location, profile photo, or other unresolved personal information may be collected.

**Registration (D-AUTH.3, D-AUTH.4)**

- **FR-046**: Registration MUST accept exactly: first name, last name, email, password, and password confirmation.
  The Terms/Privacy checkbox stays a demonstration that is required on the page but never submitted or recorded
  (FR-004 unchanged).
- **FR-047**: First and last names MUST be required, trimmed of surrounding whitespace, and 1–100 characters after
  trimming. They MUST accept Unicode letters and marks, internal spaces, hyphens, apostrophes, periods, and other
  punctuation used in Philippine and international names. They MUST reject control characters (including line
  breaks and tabs) and bidirectional text-override characters.
- **FR-048**: Email MUST be trimmed and converted to lowercase before validation, uniqueness checking, and storage,
  and MUST keep dots and plus suffixes. It MUST be a valid address format of at most 255 characters, and unique among
  accounts, enforced both by validation and by the data store.
- **FR-049**: The registration password MUST be 12–128 characters, counted as Unicode characters. No composition
  rule may be required. Spaces and any Unicode characters MUST be allowed. Passwords MUST NOT be trimmed,
  truncated, case-changed, or otherwise modified. The confirmation MUST match exactly and MUST NOT be stored.
  Passwords appearing on the reviewed common-password blocklist (OD-4) MUST be rejected, with a case-insensitive
  match.
- **FR-050**: Passwords MUST be stored only as Argon2id hashes. If Argon2id is unavailable or misconfigured, the
  system MUST fail visibly rather than fall back to an algorithm that cannot represent a complete 128-character
  password.
- **FR-051**: A successful registration MUST create the account and profile with the email unverified, sign the new
  user in with a newly generated session identifier (without Remember Me), and lead the frontend to `/dashboard`.
  *(Destination superseded by FR-097, Increment 4: `/home`. The rest of FR-051 still applies.)*
- **FR-052**: Registration MUST be available only when the backend runs in the local development environment
  **and** an explicit development-registration setting is enabled. The setting MUST default to disabled, and enabling
  it in any other environment MUST NOT enable registration. Otherwise, registration MUST be refused as unavailable
  (403) with nothing created. The backend MUST enforce this. Frontend visibility is not a control.
- **FR-053**: When an email is already registered, registration MUST fail with the email-field validation error
  "This email address cannot be used to create an account. If you already have an account, please sign in." (OD-3).
  No other account details may be disclosed. The data store's uniqueness MUST stay authoritative: a concurrent
  duplicate MUST produce the same 422 error, never a database error. The remaining enumeration exposure is accepted
  for local development only, and MUST be revisited before public registration.

**Sign In and Remember Me (D-AUTH.3, D-AUTH.4, D-AUTH.7)**

- **FR-054**: Sign In MUST accept email (normalized as in FR-048), password (required, at most 1,024 characters,
  never trimmed or modified, with no registration policy rule applied), and an optional true/false Remember Me
  value.
- **FR-055**: A wrong password and an unknown email MUST produce the same generic failure (401) and the same
  message. The framework's timing equalization MUST remain in effect. The measured timing of both cases MUST be
  evaluated and reported. Hashing strength MUST NOT be weakened merely to fit the timing padding. Elimination of
  timing-based enumeration is not claimed.
- **FR-056**: Correct credentials for a non-active account MUST NOT establish a session, and MUST return a distinct
  "account unavailable" refusal (403). This is shown only after a correct password, so it reveals nothing to someone
  without the password.
- **FR-057**: A successful Sign In MUST establish an authenticated session with a newly generated session
  identifier, and lead the frontend to `/dashboard`. *(Destination superseded by FR-097, Increment 4: `/home`. The
  rest of FR-057 still applies.)*
- **FR-058**: Remember Me MUST use the framework's persistent sign-in mechanism. A remembered sign-in MUST stop
  working no later than 30 days after it was issued, as enforced by the server and not only by the cookie's expiry
  (OD-1, `users.remember_expires_at`, backend-only). In addition:
  - Ordinary (non-remembered) sessions MUST NOT be affected by this check.
  - A remembered sign-in MUST NOT extend its own expiry.
  - Issuing a new credential MUST NOT make an older, invalid credential valid again.
  - Sessions created from a remembered sign-in MUST end at the same expiry.
  - Remembered sign-in MUST be revoked by Sign Out and refused for non-active accounts, and suspension overrides it.

**Sessions and Sign Out (D-AUTH.4, D-AUTH.7)**

- **FR-059**: Sessions MUST be stored server-side, expire after 120 minutes of inactivity, and use HTTP-only
  session cookies with SameSite=Lax, which are Secure under HTTPS. Production MUST use HTTPS.
- **FR-060**: Account status MUST be re-checked on every authenticated request, for both ordinary and remembered
  sign-ins. A non-active account MUST have its session ended and its remembered sign-in revoked, and be refused
  (403). Two exceptions keep a restricted account able to leave (final review, 2026-12-08): Sign Out completes
  normally (FR-061), and on a guest-only endpoint the non-active account's authentication is ended and the request
  proceeds as a guest instead of answering 409.
- **FR-061**: Sign Out MUST end authentication, invalidate the session, regenerate the CSRF token, revoke the
  remembered-sign-in credential, clear the remembered-sign-in cookie, and return success. It requires an
  authenticated session but not an active account, so a restricted account can always sign itself out. The
  frontend MUST clear its authentication state only after confirmed success, or after the server reports the user
  is not signed in (401), and then go to `/login`.

**API (D-AUTH.5)**

- **FR-062**: The backend MUST expose exactly these authentication endpoints and no placeholders for deferred
  features: CSRF initialization, register, login, current account, and logout. Paths, methods, and contracts are in
  `contracts/auth-api.md`.
- **FR-063**: The account representation MUST contain only: id, email, email-verification time, status, and the
  profile's first name and last name.
- **FR-064**: Responses MUST follow the status conventions in D-AUTH.5:
  - 201 registered, 200 signed in, current account, or signed out, 204 CSRF initialized
  - 422 validation, 401 bad credentials or not signed in, 403 forbidden or registration disabled
  - 409 already signed in with an active account on a guest-only operation, 419 CSRF mismatch, 429 rate limited,
    500 safe generic error

  Error bodies use the framework's conventional message and field-errors shape.
- **FR-065**: No response may contain a bearer token, session identifier, password, password hash, SQL, stack
  trace, or other internal detail. Unexpected failures MUST return a generic 500 message even when diagnostic mode
  is enabled in development.
- **FR-066**: Responses carrying account data, and every authentication response, MUST be marked private and not
  storable by shared or browser caches.
- **FR-067**: The rate limits approved in D-AUTH.7 MUST apply. Exceeding one MUST return 429 with retry timing.
  Permanent automatic lockouts are not allowed. The limits are:

  | Operation | Limit | Scope |
  |---|---|---|
  | Sign In failures | 5 per minute | Normalized email and network address |
  | Sign In attempts | 30 per minute | Network address |
  | Registration | 5 per minute | Network address |
  | CSRF initialization | 60 per minute | Network address |
  | Current account | 120 per minute | Signed-in account |
  | Sign Out | 10 per minute | Signed-in account |

- **FR-068**: Every state-changing request MUST be CSRF-protected. CSRF protection MUST NOT be disabled or bypassed
  for any authentication route.
- **FR-069**: Credentialed cross-origin requests MUST be accepted only from an explicit allowlist of frontend
  origins, with no wildcard. In local development the allowlist is `http://localhost:3000`.

**Frontend integration (D-AUTH.6)**

- **FR-070**: The frontend MUST distinguish four authentication states: loading, authenticated, unauthenticated,
  and check-failed. A network failure, timeout, rate limit, or server error during the check MUST yield
  "check-failed", never "unauthenticated".
- **FR-071**: Route behaviour MUST be:
  - Guests opening `/dashboard` go to `/login`.
  - Authenticated users opening `/login` or `/signup` go to `/dashboard`. *(Superseded by FR-097, Increment 4: they
    go to `/home`. Every other item of FR-071 still applies; FR-096 extends the guest redirect to `/home` and
    `/discover`.)*
  - Public pages stay accessible to everyone.
  - A refresh restores authentication from the backend.
  - Protected information is never rendered before the backend confirms the session.
  - Expired sessions lead to Sign In.
  - Restricted accounts are refused with an explanation.
  - A failed check shows an error with Try again.

  These guards are user-experience controls. The backend protects every private resource.
- **FR-072**: The dashboard, at `/dashboard` in a new `(dashboard)` route group, MUST show:
  - a personalized welcome using the first name
  - the authenticated first and last name
  - the email address
  - the account status
  - the email verification status ("Not verified", with a note that verification isn't available yet)
  - a functional Sign Out
  - a short development-preview note

  It MUST NOT show fabricated bookings, earnings, notifications, statistics, or other invented data.
- **FR-073**: The existing Sign Up and Sign In forms MUST keep their approved design, placeholders, single-border
  focus styling, password visibility controls, responsive behaviour, and accessibility features. Their client-side
  validation MUST mirror FR-047 to FR-049 and FR-054 as a user-experience aid only. Server validation errors MUST
  appear on the matching fields. Submission MUST show a busy state and prevent duplicate requests, and success MUST
  navigate to `/dashboard`.
- **FR-074**: The frontend MUST NOT automatically retry a state-changing request whose outcome is uncertain. The
  only automatic retry allowed is one resubmission after refreshing the CSRF token following a 419, because a 419 is
  rejected before any processing.
- **FR-075**: The site header (desktop and mobile menu) MUST show "Dashboard" and "Sign Out" in place of "Sign In"
  and "Sign Up" when authenticated, and the Increment 1 entry points otherwise, including while loading and after a
  failed check. There is no other redesign.
- **FR-076**: Continue with Google and Forgot Password MUST remain clearly unavailable placeholders (FR-020, FR-023,
  FR-024 unchanged).
- **FR-077**: Credentials and authentication data MUST NOT appear in URLs, logs, the browser console,
  localStorage, sessionStorage, or IndexedDB. Session and remembered-sign-in cookies MUST be HTTP-only. Only the
  CSRF token cookie, which is designed to be script-readable, is read by the frontend.
- **FR-078**: The backend address MUST be configurable through a public frontend setting (local default
  `http://localhost:8000`). A safe example configuration file MUST be committed. Real local configuration files
  MUST remain ignored by version control, and no backend secret may be placed in public frontend configuration.
- **FR-079**: Unverified accounts MUST receive only the dashboard and their own account information. No
  transactional marketplace capability exists in this increment. Any future transactional capability MUST require
  a verified email address and authorization rules specified in its own feature.
- **FR-080**: Returning to `/dashboard` through browser history after Sign Out, or after the session ends, MUST NOT
  reveal protected information. The page MUST re-check the session when it is restored.

### Superseded Increment 1 requirements

| Increment 1 item | Status in Increment 2 | Replaced by |
|---|---|---|
| FR-010 provisional limits (email at most 254 characters) | Superseded: the email limit is 255 characters. The name limit (100) is unchanged. | FR-047, FR-048 |
| FR-012 password presence only; no length or strength rule | Superseded for Sign Up (12–128 characters plus blocklist). Sign In still applies no policy rule. | FR-049, FR-054 |
| FR-016 client validation is UX-only | Retained. The backend is now the authority. | FR-073 |
| FR-019 "not yet available" notices on valid submit | Superseded by real submission. The Google notice (FR-020) is retained. | FR-051, FR-057, FR-073 |
| FR-021 no success state, signed-in state, or redirect | Superseded: success leads to `/dashboard` (later changed to `/home` by FR-097, Increment 4; `/dashboard` stays reachable through the account menu, FR-098) | FR-051, FR-057, FR-071, FR-097 |
| FR-022 Remember Me has no effect | Superseded: functional Remember Me | FR-058 |
| FR-025 values never transmitted | Partly superseded: values are sent only to the BrightPath backend on submit. They are still never stored on the device, placed in URLs, logged, or sent to third parties. The Terms/Privacy checkbox state is still never sent or recorded. | FR-046, FR-077 |
| FR-039 no native submission | Retained (inputs stay nameless, and submission is by script only) | FR-073 |
| Edge case: password of only spaces treated as filled in | Refined: at Sign Up it must also meet FR-049 | FR-049 |
| TR-007 and SC-002: no outgoing request from form interaction | Superseded by TR-015 and SC-012 (requests go only to the backend, never carrying data in URLs or storage) | TR-015, SC-012 |
| TR-008: backend tests not applicable | Superseded: backend automated tests are mandatory | TR-010 to TR-014 |
| Assumption: password policy deferred | Resolved by D-AUTH.3 | FR-049 |
| Out of Scope: backend authentication, schema, sessions, password policy | Now in scope for Increment 2 | FR-040 to FR-069 |

Notice copy, the `/login` and `/signup` addresses, the Coach terminology rule (FR-029), the visual design
(FR-027, FR-028), and all accessibility requirements (FR-032 to FR-038) remain in force.

### Testing Requirements *(mandatory — Constitution Principles IV and V)*

- **TR-010**: Automated backend feature tests MUST cover registration:
  - successful account and profile persistence
  - atomic creation and rollback when profile creation fails
  - Argon2id hashing (the stored hash is Argon2id and is not the password)
  - automatic sign-in and session regeneration
  - unverified email status
  - email normalization, and duplicate email both by validation and at the data-store level
  - required fields and invalid input
  - password boundaries at 11, 12, 128, and 129 characters
  - confirmation mismatch
  - common-password rejection
  - Unicode names and passwords
  - password whitespace preservation (leading, trailing, and internal spaces must matter at Sign In)
  - attempts to assign protected attributes
  - registration disabled by default, disabled outside local even when the setting is on, and enabled only when
    both conditions hold
  - registration rate limiting
  - the guest-only 409
- **TR-011**: Automated backend feature tests MUST cover Sign In:
  - valid credentials
  - invalid password and unknown account, with identical status and message
  - restricted account refusal (no session)
  - email normalization
  - session regeneration
  - Remember Me: cookie issued only when requested, expiry no later than 30 days, refusal of an expired remembered
    sign-in, revocation on Sign Out, and refusal for restricted accounts
  - the failure limit (5 per minute per email and address) and the attempt limit (30 per minute per address), with
    429 and retry information
  - the bounded password input size
- **TR-012**: Automated backend feature tests MUST cover sessions and authorization:
  - current-account retrieval
  - guest rejection (401)
  - own-account isolation between two users
  - restricted account handling for an existing session and a remembered sign-in
  - Sign Out ends the session, regenerates the CSRF token, and revokes the remembered credential
  - an invalidated session is not accepted afterwards
  - the exact account representation fields, and the absence of sensitive attributes in every response
  - private and non-storable cache headers
  - the current-account and Sign Out rate limits
  - a generic 500 with no internal detail
  - a route inventory test proving that only the approved authentication endpoints exist, so that no transactional
    or placeholder endpoint is reachable by unverified accounts
- **TR-013**: Automated tests MUST run on an isolated in-memory database. Before each run, confirm that:
  - configuration is not cached
  - no `DB_*` shell variables are set
  - no `.env.testing` file points at a real database

  Tests MUST NOT read, reset, or modify the development database. Fictional data only.
- **TR-014**: For security-sensitive behaviour (TR-010 to TR-012), tests SHOULD be written first and observed
  failing before implementation (Constitution Principle V).
- **TR-015**: Browser integration verification against the real frontend and backend servers MUST cover:
  - real Sign Up, Sign In, and Sign Out
  - invalid and duplicate registration
  - incorrect credentials
  - dashboard refresh and session restoration
  - guest and authenticated redirects
  - Back after Sign Out
  - session expiry
  - backend unavailable and Try again
  - CSRF failure and recovery
  - credentialed CORS (the allowed origin works, and another origin is refused)
  - duplicate-submission prevention
  - desktop and mobile layouts
  - no protected information before confirmation
  - no credentials in URLs, console, localStorage, or sessionStorage
  - HTTP-only flags on session and remembered-sign-in cookies

  CSRF and cookie behaviour MUST be shown at the browser or real-HTTP level, because the framework's automated
  tests bypass CSRF verification.
- **TR-016**: The applicable Increment 1 browser checks (visual design, accessibility, privacy, and regression of
  public pages) MUST be re-run with expectations updated for real network requests and session cookies. The
  historical 70/70 result is preserved as the Increment 1 baseline. It MUST NOT be presented as evidence for
  Increment 2.
- **TR-017**: Frontend lint, type check, and production build MUST pass. Backend formatting check, manifest
  validation, and dependency audit MUST pass, or their findings MUST be evaluated and reported.
- **TR-018**: The dashboard and the updated forms MUST receive responsive (320–1440 px, 200% zoom) and accessibility
  verification (keyboard, focus, announcements of errors and busy states, and contrast).
- **TR-019**: Manual items MUST stay pending until actually performed. These include:
  - Increment 1: A18 (autofill and password manager), D4 (screen reader and hands-on keyboard), forced-colours
    focus, SC-006, SC-008
  - Increment 2: the password-manager save and fill on real sign-in, and the CEO/PM demonstration review
- **TR-020**: MySQL-specific behaviour that in-memory tests cannot establish MUST be identified, and verified either
  by non-destructive checks against the development database (fictional accounts) or by tests against an isolated
  MySQL test database created only with developer approval. That behaviour includes:
  - foreign-key enforcement and cascade
  - unique-email enforcement under the database collation
  - character limits under utf8mb4
  - strict-mode errors

### Key Entities

- **Account** (existing `users`): the single sign-in identity of a person, with identifier, normalized email,
  verification time, password hash, status, remembered-sign-in credential (and expiry, OD-1), and timestamps.
- **Personal profile** (new `user_profiles`): exactly one per account. First and last name, and timestamps.
- **Session** (existing `sessions`): the server-side session record linking a browser to an account.
- **Password reset token** (existing `password_reset_tokens`): retained unchanged for future use. It is not used in
  this increment.
- **Personal access token** (Sanctum's standard table): created by the standard installation so that future mobile
  clients can be supported. No tokens are issued in this increment.

## Increment 2 Success Criteria *(mandatory)*

- **SC-009**: 100% of the automated scenarios required by TR-010 to TR-012 pass, with zero open critical security
  defects.
- **SC-010**: A first-time user creates an account and sees their personalized dashboard in under 2 minutes. A
  returning user signs in and sees their dashboard in under 30 seconds (manual timing).
- **SC-011**: Within a valid session, 100% of dashboard refreshes restore the signed-in view. After Sign Out, 0
  attempts (Back, refresh, replaying the old session cookie) reveal account information.
- **SC-012**: During verification, credentials and authentication data appear 0 times in page addresses, browser
  storage, the console, application logs, or response bodies.
- **SC-013**: Exactly the five approved authentication endpoints exist. 100% of contract checks return the
  specified status and response shape.
- **SC-014**: Every approved rate limit refuses the first request over its threshold within its window with retry
  timing, and allows requests again after the window. No account is ever permanently locked.
- **SC-015**: The dashboard and the updated forms are fully usable by keyboard at 320–1440 px and at 200% zoom. The
  re-run Increment 1 checks show no unintended visual or accessibility regression.
- **SC-016**: In the CEO/PM demonstration, only fictional accounts are used, every displayed value comes from the
  signed-in account, and no reviewer mistakes a placeholder (Google, Forgot Password, Terms) for working
  functionality.

## Increment 2 Assumptions

- Registration is a local-development capability for the demonstration. Production registration, and its legal
  prerequisites (Terms of Service, Privacy Notice, consent records, age eligibility D3.5), remain unresolved and out
  of scope.
- The common-password blocklist is a development safeguard. Broader compromised-password screening is required
  before public release and is not part of this increment.
- One remembered-sign-in credential per account (framework behaviour) is acceptable. Its consequences are listed in
  Edge Cases.
- Real browser and HTTP verification run against the local development database with fictional accounts. They
  create real rows there. Removing those rows needs developer approval and uses targeted, non-destructive deletes
  only, never a reset.
- The frontend and backend use the hostname `localhost` consistently in development (not `127.0.0.1`), so that
  cookies are shared correctly.

## Resolved Decisions (project-owner approval, 2026-12-07)

| ID | Decision | Conditions recorded |
|---|---|---|
| OD-1 | **Approved**: nullable, backend-only `users.remember_expires_at` | The FR-058 conditions. The shared-token cross-device sign-out limitation is accepted. No device or persistent-token table. Automated tests for ordinary sessions, remembered sessions, expiry boundaries, revocation, and suspension. |
| OD-2 | **Approved**: `active` and `suspended` | Unknown statuses fail closed. No admin suspension UI, deletion, or deactivation workflows. The broader lifecycle is deferred. |
| OD-3 | **Approved for local development**: the neutral field error in FR-053 | DB uniqueness stays authoritative, concurrent duplicates are handled safely, and no SQL is exposed. The enumeration limitation is documented and revisited before public registration. |
| OD-4 | **Approved conditionally**: an established blocklist, pinned | The licence of the exact file is verified (not only the repository licence). Attribution and notices are preserved. Reasonable size. No runtime downloads. Passwords are never logged. If licensing cannot be established, stop. |
| OD-5 | **Approved**: the adapted harness at `frontend/scripts/verify-auth.mjs` | No machine paths. Configurable browser and app locations. Fictional unique accounts. No credential logging. Temporary profiles cleaned up. Nonzero exit on failure. No destructive DB cleanup. No new framework or dependency. |
| ENV | **Approved**: narrowly scoped auth config edits to `backend/.env`, `frontend/.env.local`, the example files, the auth config, and the `frontend/.gitignore` exception | Database credentials and `APP_KEY` are unchanged and never displayed. Registration is off by default in committed config and enabled only locally. No external exposure of development services. |

The original proposals are retained below for history.

### Original proposals (as submitted for approval)

- **OD-1 Remembered sign-in server-side expiry**: Laravel's remembered sign-in stores only a token. Nothing on the
  server limits its age, so the 30-day maximum (D-AUTH.7) cannot be enforced by cookie expiry alone.
  - **Recommended**: add one nullable timestamp attribute to the account, `remember_expires_at`. It is set when a
    remembered-sign-in credential is issued and never extended by later remembered sign-ins. It is checked on every
    remembered-sign-in use. This adds one attribute beyond the D-AUTH.2 account list.
  - **Alternatives**: cookie expiry only (does not meet D-AUTH.7); a custom token format (custom security code,
    rejected); dropping Remember Me (not approved).
- **OD-2 Restricted status vocabulary**: D-AUTH.2 defines only the default "active".
  - **Recommended**: the allowed values are `active` and `suspended`, and only `active` permits access. No user
    interface or endpoint changes status in this increment. Tests set it directly.
- **OD-3 Duplicate-email disclosure**: because registration signs the user in immediately and no email delivery
  exists, a non-disclosing "check your inbox" response is impossible.
  - **Recommended**: a 422 email-field error with neutral wording ("This email address can't be used to create an
    account. If it's yours, sign in instead."). This is mitigated by the registration rate limit (5 per minute per
    address) and the local-only restriction, and MUST be revisited, together with email verification, before
    public registration.
- **OD-4 Common-password blocklist source**:
  - **Recommended**: a password list from the MIT-licensed SecLists project ("Common-Credentials"), pinned to a
    specific commit. It is filtered to 12–128-character entries, lowercased, and de-duplicated, and committed with
    a provenance note covering the source URL, commit, licence, filter, and review date.
  - Acquisition of this third-party data file needs approval.
- **OD-5 Browser verification script**: the Increment 1 70/70 harness exists only in a temporary scratchpad.
  - **Recommended**: version-control an adapted copy (no dependencies, configuration by arguments only, fictional
    data, no machine-specific paths). It is not wired into package scripts.

## Implementation Preconditions

- **PC-1** (**CONFIRMED** by the project owner, 2026-12-07): the development MySQL password and the Laravel
  `APP_KEY` have been rotated. Secret values are never inspected, displayed, or logged. Connectivity is verified
  without exposing credentials.
- **PC-2** (**APPROVED**, 2026-12-07): install the compatible `laravel/sanctum`, after verifying compatibility and
  reviewing the Composer and lockfile changes. Remove the generated `/api/user` route. Keep only the five approved
  endpoints. No unrelated packages. No mobile token issuance.
- **PC-3** (**APPROVED WITH SAFEGUARDS**, 2026-12-07): create and run the approved migrations on `brightpath_dev`.
  Beforehand:
  - confirm the database and connection
  - recheck the user, session, and reset-token counts
  - confirm the `users.name` assumptions
  - review the operations

  Stop on unexpected data or schema. Never rewrite applied migrations. No `migrate:fresh`, `db:wipe`, unauthorized
  rollback, or a separate MySQL test database.

## Increment 2 Out of Scope

- Email verification delivery, password recovery or reset, and Google Sign-In (placeholders remain).
- Personal profile editing, Coach onboarding or Coach profiles, learner profile tables, roles, and permissions.
- Marketplace bookings, messaging, payments, and notifications.
- Production registration and legal agreement acceptance records.
- Date of birth and age eligibility (D3.5 unresolved). Terms of Service and Privacy Notice content.
- Mobile API token issuance (only the standard token storage is installed).
- Site-wide Tutor-to-Coach terminology migration.
- New testing frameworks, state-management or HTTP libraries, or authentication packages other than Sanctum.

## Decision Traceability

| Decision | Requirements | Tests and verification |
|---|---|---|
| D-AUTH.1 Sanctum SPA auth | FR-062, FR-065, FR-068, FR-069, FR-077 | TR-012, TR-015 |
| D-AUTH.2 Account and profile | FR-040 to FR-045, FR-081 | TR-010, TR-020 |
| D-AUTH.3 Password and validation | FR-046 to FR-050, FR-053, FR-054 | TR-010, TR-011 |
| D-AUTH.4 Behaviour | FR-051, FR-052, FR-055 to FR-061, FR-079 | TR-010 to TR-012, TR-015 |
| D-AUTH.5 API | FR-062 to FR-067 | TR-012, SC-013 |
| D-AUTH.6 Frontend | FR-070 to FR-078, FR-080 | TR-015, TR-016, TR-018 |
| D-AUTH.7 Testing and security | FR-059, FR-060, FR-067 to FR-069, FR-052 | TR-010 to TR-020 |

---

# Increment 3 — Personal Profile Management

**Input**: Project-owner brief "Feature 001, Increment 3: Personal Profile Management" (2026-12-08). Approved
decision **D-PROFILE.1 Option B: Progressive Personal Profile**, with its 20 business rules (BR-1 to BR-20, below).

Increment 1 and 2 requirements stay in force. Increment 3 adds a private, progressively completed personal profile
to the existing one-to-one `users` ↔ `user_profiles` relationship. It changes the Increment 2 dashboard only to add
navigation to the profile and to correct the "editing your profile isn't available" note.

## Increment 3 Approved Business Rules (D-PROFILE.1 Option B)

BR-1 every registered account has one shared personal profile · BR-2 the profile is shared across Learner and Coach
capabilities · BR-3 first and last names stay required · BR-4 other personal information is optional · BR-5 optional
information can be completed progressively · BR-6 missing optional information never restricts ordinary account
access · BR-7 users view and edit only their own permitted information · BR-8 users can clear optional information ·
BR-9 names support legitimate Unicode characters, spaces and punctuation · BR-10 display names never replace account
identity or authorization · BR-11 profiles are private by default · BR-12 a mobile number is not verified merely
because it is provided · BR-13 sensitive personal information is never publicly exposed · BR-14 account and
verification statuses stay system-managed · BR-15 email and password changes need separate workflows · BR-16
professional Coach information stays separate · BR-17 unresolved age and eligibility information is not collected ·
BR-18 Laravel is authoritative for validation, ownership and persistence · BR-19 profile changes persist and appear in
applicable interfaces · BR-20 profile functionality needs automated and manual verification.

## Increment 3 Clarifications

### Session 2026-12-08 (resolved during specification; no open questions)

- Q: Which P1 items are in this increment? → A: **Neither.** Profile photo and location are **deferred** under the
  brief's own fallback rules: no licensed Philippine location dataset exists in the repository, and a secure private
  photo pipeline (private storage, ownership-checked streaming, blob rendering, tests) does not fit the 60-minute
  target alongside P0 verification. No nonfunctional photo or location control is shown.
- Q: Does `GET /api/v1/auth/me` change? → A: **No.** Its exact representation (contracts/auth-api.md, FR-063) stays
  as is. The profile endpoints return the fuller private profile. The dashboard greeting keeps using the first name,
  which the frontend synchronizes after a successful update.
- Q: How are protected or unknown fields in `PATCH` handled? → A: **Rejected with 422** on that field ("This field
  can't be changed here."), never silently ignored, and nothing is saved.
- Q: `PATCH` semantics? → A: Partial update. Only the keys sent are changed; a sent `null` or empty string clears an
  optional field. First and last name, when sent, must be non-empty.
- Q: Which mobile formats are accepted? → A: Philippine mobile numbers `09XXXXXXXXX`, `639XXXXXXXXX` or
  `+639XXXXXXXXX`, with optional spaces, hyphens, dots or parentheses. Stored normalized as `+639XXXXXXXXX`. Not
  unique, not an identifier, not verified.

## Increment 3 User Scenarios & Testing *(mandatory)*

### User Story 9 - View my personal profile (Priority: P1) 🎯 Increment 3 MVP

A signed-in user opens My Profile from the dashboard and sees their personal information and their read-only account
information.

**Independent Test**: sign in, open `/dashboard/profile`, compare the values with the database row.

**Acceptance Scenarios**:

1. **Given** a signed-in user, **When** they choose My Profile in the dashboard navigation, **Then**
   `/dashboard/profile` shows a loading state with no personal data, then the My Profile heading, an initials avatar,
   a Personal information section (first, middle and last name, suffix, display name, short bio, mobile number) and
   an Account information section (email, email verification status, account status, account creation date).
2. **Given** optional fields are empty, **When** the page renders, **Then** each shows "Not provided" and no access is
   restricted (BR-6).
3. **Given** a visitor who is not signed in, **When** they open `/dashboard/profile`, **Then** they go to `/login`
   without personal data being shown; the API answers 401.
4. **Given** a suspended account, **When** it requests the profile, **Then** the API answers 403, the session ends,
   and the user sees that the account can't be used.
5. **Given** the profile cannot be loaded (network or server failure), **When** the page loads, **Then** an error
   message with a Try again action appears; the user is not signed out.

### User Story 10 - Edit and clear my personal information (Priority: P1)

A signed-in user edits their permitted personal information, saves it, and sees it everywhere it applies, including
after a refresh.

**Independent Test**: edit every field, save, refresh, check the database and the dashboard greeting; clear the
optional fields; try invalid values; cancel an edit.

**Acceptance Scenarios**:

1. **Given** the view mode, **When** the user chooses Edit profile, **Then** the permitted fields become editable,
   pre-filled with the saved values, with Save changes and Cancel actions. Email and statuses stay read-only.
2. **Given** valid changes, **When** the user saves, **Then** the button shows a busy state, repeat activation is
   ignored, and on success the page shows the backend's response, a success message, and the view mode. The
   dashboard greeting and header name reflect a changed first name without a reload.
3. **Given** saved changes, **When** the user refreshes, **Then** the saved values appear.
4. **Given** a blank first or last name, an over-long value, unsupported control characters, or an invalid mobile
   number, **When** the user saves, **Then** field-level messages appear, focus moves to the first invalid field,
   entered values are kept, and nothing is saved.
5. **Given** optional values, **When** the user empties them and saves, **Then** they are stored as `null` and shown
   as "Not provided".
6. **Given** unsaved edits, **When** the user chooses Cancel, **Then** the edits are discarded, nothing is sent, and
   the saved values are shown.
7. **Given** a network failure while saving, **When** it occurs, **Then** the entered values are kept, the user is told
   the outcome could not be confirmed, and nothing is retried automatically; saving again is safe (`PATCH` is
   idempotent).
8. **Given** an expired session (401) or a restricted account (403) while saving, **When** the save fails, **Then** the
   session state is re-checked and the user is sent to `/login` as in Increment 2; 419 is retried once, then reported;
   429 shows the retry time.
9. **Given** names such as "María José", "Ñoño", "O'Brien-Dela Cruz", "Nguyễn" or "李", **When** saved, **Then** they
   are accepted and stored unchanged (after trimming).

### Increment 3 Edge Cases

- A request body containing `email`, `password`, `status`, `email_verified_at`, `user_id`, `id`, `created_at` or any
  other non-permitted key → 422 on that key; nothing changes, including the permitted keys in the same request.
- A `user_id` in the query string or body never selects another profile; the owner is always the session user.
- A session check (`/auth/me`) that started before a save and finishes after it must not restore the old names.
- A profile response that started before a save and finishes after it must not overwrite the saved values.
- A bio with line breaks is accepted; CRLF is normalized to LF; the 500 limit counts Unicode code points.
- Whitespace-only optional values are stored as `null`.

## Increment 3 Requirements *(mandatory)*

### Functional Requirements

**P0 — essential**

- **FR-082**: The system MUST expose `GET /api/v1/profile` returning only the session user's own private profile:
  `profile` (`first_name`, `middle_name`, `last_name`, `suffix`, `display_name`, `bio`, `mobile_number`) and read-only
  `account` (`email`, `email_verified_at`, `status`, `created_at`). No ID parameter exists (BR-7, BR-11).
- **FR-083**: The system MUST expose `PATCH /api/v1/profile` updating only the permitted profile fields of the session
  user, returning the same representation with `message` (BR-7, BR-18, BR-19).
- **FR-084**: Both endpoints MUST use the existing Sanctum session authentication, `remember.current`,
  `account.active`, no-store caching, CSRF protection (PATCH), and per-user rate limits (read 120/min, update
  20/min). Bearer tokens never authenticate.
- **FR-085**: `first_name` and `last_name` MUST stay required (when sent: non-empty after trimming), ≤ 100 code
  points, and use the Increment 2 name pattern (any Unicode except control and bidirectional-override characters)
  (BR-3, BR-9).
- **FR-086**: Optional fields MUST be nullable and clearable: `middle_name` ≤ 100, `suffix` ≤ 20, `display_name` ≤ 100
  (name pattern); `bio` ≤ 500 (line breaks and tabs allowed, other control and bidi-override characters rejected);
  `mobile_number` per FR-087. Trimmed; empty or whitespace-only → `null` (BR-4, BR-5, BR-8).
- **FR-087**: `mobile_number` MUST accept Philippine mobile numbers (see "Increment 3 Clarifications"), be normalized to
  `+639XXXXXXXXX`, never be unique, never authenticate, and never be marked verified (BR-12).
- **FR-088**: Any non-permitted key in a `PATCH` body MUST be rejected with 422 and nothing saved; `email`, `password`,
  `status`, `email_verified_at` and timestamps stay system-managed (BR-14, BR-15).
- **FR-089**: Responses MUST never include password hashes, remember tokens, session identifiers, Remember Me
  bounds, internal IDs of other users, or profile timestamps (BR-13).
- **FR-090**: The frontend MUST provide `/dashboard/profile` inside the existing dashboard shell, with dashboard
  navigation (Dashboard, My Profile), the view/edit interaction of US9–US10, an initials avatar, and loading, error
  with retry, submitting, success and field-error states, responsive at 320–1440 px.
- **FR-091**: After a successful update the frontend MUST show the backend's response and synchronize the shared
  auth state (first and last name), ignoring any older in-flight session or profile response.
- **FR-092**: The frontend MUST keep entered values after recoverable failures, prevent duplicate submissions, never
  auto-retry a save (except the single CSRF refresh on 419), and never store profile data in Web Storage or IndexedDB.
- **FR-093**: The display name MUST NOT be used for identity or authorization decisions (BR-10). The dashboard keeps
  greeting by first name.

**P1 — deferred in this increment (documented, not implemented)**

- **FR-094 (deferred)**: Profile photo upload, replacement and removal with private storage and an ownership-checked
  retrieval endpoint. The initials avatar is the only avatar in this increment.
- **FR-095 (deferred)**: Optional private province and city/municipality. Needs a licensed structured dataset first.

### Testing Requirements *(mandatory — Constitution Principle V)*

- **TR-021**: PHPUnit feature tests (in-memory SQLite, isolation verified first) MUST cover: own-profile retrieval;
  guest 401; suspended 403 with session ended; successful update with database persistence; required-field
  validation; optional-field validation and clearing to `null`; Unicode names; mobile normalization and invalid
  numbers; protected and unknown field rejection with no partial save; ownership (a `user_id` cannot select or
  change another profile); CSRF 419 on `PATCH`; private response fields and `no-store`; rate limits.
- **TR-022**: The route inventory and middleware-order tests MUST be extended to the two profile routes; the full
  existing suite MUST still pass (authentication regression).
- **TR-023**: Frontend `npm run lint`, `npx tsc --noEmit`, `npm run build` MUST pass; the existing harness
  `verify-auth.mjs` MUST be re-run as the authentication regression check.
- **TR-024**: A focused real-browser verification MUST cover the 12-step journey in quickstart section M (Sign In →
  My Profile → view → edit → save → persistence → dashboard update → refresh → invalid input → Cancel → mobile width
  → Sign Out and denied access). Steps that cannot be automated are reported as Manual verification required.

## Increment 3 Success Criteria *(mandatory)*

- **SC-017**: A signed-in user can view and update their profile, and the change survives a refresh (quickstart M).
- **SC-018**: 100% of TR-021 scenarios pass; no Increment 2 test regresses.
- **SC-019**: No profile response or browser storage location contains credentials or another user's data.
- **SC-020**: `/dashboard/profile` has no horizontal overflow at 320, 375 and 1440 px; keyboard operation and visible
  focus work; screen-reader confirmation is Manual verification required.

## Increment 3 Assumptions

- The existing one-to-one profile row exists for every account (all 66 development accounts have one, verified
  2026-12-08). A missing row is answered with 404 rather than created implicitly.
- The schema change is additive: five nullable columns on `user_profiles`, run on `brightpath_dev` as authorized.

## Increment 3 Out of Scope

Coach onboarding or professional profiles; email verification or change; password change or recovery; Google
Sign-In; account deletion or deactivation; date of birth or age; government identification; learning preferences;
bookings, payments, messaging, notifications; public profile discovery; production deployment; profile photo and
location (deferred, FR-094, FR-095).

## Increment 3 Acceptance Status (2026-12-08)

- Owner personal acceptance: **22/22 passed**, no defects (details in tasks.md, Increment 3 verification record).
- Workspace shell refinement (tasks.md, "Minor UI refinements" item 3): owner personal acceptance **16/16 passed**
  (as reported by the owner, 2026-12-09).
- Owner approval: **development checkpoint readiness** for Increment 3, including the final checkpoint verification
  (harness `navSample` correction, stale-response checks STALE-1 and STALE-2).
- Not claimed: full Feature 001 acceptance or public-release readiness.
- Still open: SC-020 screen-reader confirmation for `/dashboard/profile`; Increment 2 manual items (T103, T121,
  T020/A18, T034/D4, K5, forced colours, SC-006, SC-008, SC-010); CEO/PM demonstration and review (SC-016); the
  research.md T102 P2/P3 dashboard findings; US7 scenario 5 has no dedicated quickstart check.
- Deferred with owner approval: FR-094 profile photo, FR-095 location.
- *2026-12-09*: the "Still open" items above are now tracked in [closure.md](closure.md), "Pre-release verification
  checklist" (D-CLOSE.2, D-CLOSE.3, D-CLOSE.5); T121 is closed (D-CLOSE.4).

## Increment 3 Decision Traceability

| Decision | Requirements | Tests and verification |
|---|---|---|
| D-PROFILE.1 Option B (BR-1 to BR-20) | FR-082 to FR-093; FR-094, FR-095 deferred | TR-021 to TR-024, SC-017 to SC-020 |

---

# Increment 4 — Application Home and Coach Discovery Foundation

**Input**: Project-owner brief "Increment 4: Application Home and Coach Discovery Foundation" (2026-12-09), with
approved decisions D-HOME.1 (dedicated Home page as the default signed-in destination), D-HOME.2 (expandable and
collapsible sidebar) and D-HOME.3 (Discover Coaches page with an honest empty state). Upskwela is cited as
structural inspiration only; BrightPath branding is retained. Frontend only.

## Increment 4 User Scenarios & Testing *(mandatory)*

### User Story 11 - Land on my application Home (Priority: P1)

A signed-in user arrives at `/home` after Sign In or Sign Up and sees a personal welcome, a short introduction to
BrightPath, illustrative learning areas, how BrightPath will work, and a Become a Coach card marked Coming soon.

1. **Given** valid credentials, **When** the user signs in, **Then** they land on `/home` with "Welcome, {first name}!".
2. **Given** a valid Sign Up, **When** the account is created, **Then** they land on `/home`.
3. **Given** a signed-in user, **When** they open `/login` or `/signup`, **Then** they are sent to `/home`.
4. **Given** a guest, **When** they open `/home` or `/discover`, **Then** they are sent to `/login`.
5. **Given** a signed-in user on `/home`, **When** they activate "Discover Coaches", **Then** `/discover` opens.

### User Story 12 - Navigate the workspace (Priority: P1)

1. **Given** a desktop width, **When** the user activates Collapse/Expand, **Then** the sidebar switches between
   labelled (≈232px) and icon-only (72px) and the content area widens or narrows with no horizontal overflow.
2. **Given** the account menu, **When** it is opened, **Then** it shows the user's name and email, Dashboard,
   My Profile, Account Settings (Coming soon, inert) and Sign Out.
3. **Given** `/discover`, **Then** search, filters and category chips are visibly unavailable and the page shows
   "Coach discovery is coming soon." with no Coach listings, ratings, prices, counts or availability.

## Increment 4 Requirements *(mandatory)*

- **FR-096**: `/home` and `/discover` MUST be protected routes in the existing `(dashboard)` group, reusing
  `DashboardShell`, `AuthProvider` and `RequireAuth`; no new authentication logic.
- **FR-097**: The default signed-in destination MUST be `/home` for: successful Sign In, successful Sign Up, the
  Sign Up network-recovery and 409 reconciliation paths, signed-in visits to `/login` and `/signup`, and the public
  site header's signed-in link. Redirects remain fixed internal paths (no `?next=` or other redirect parameter).
  This supersedes the `/dashboard` destination in the Increment 2 redirect table.
- **FR-098**: `/dashboard` and `/dashboard/profile` MUST remain directly accessible to signed-in users; Sign Out
  MUST still go to `/login`.

*Increment 2 clauses superseded by FR-097 (recorded 2026-12-09, D-CLOSE.6)*: the `/dashboard` destination in FR-051
(successful registration) and FR-057 (successful Sign In), and the FR-071 item sending authenticated users from
`/login` and `/signup` to `/dashboard`. All other clauses of FR-051, FR-057 and FR-071 still apply. `/dashboard`
remains reachable through the account menu (FR-098, FR-100).
- **FR-099**: The desktop sidebar (md and up) MUST offer Home and Discover Coaches as links and My Bookings,
  Messages, Saved Coaches and Become a Coach as inert "coming soon" items; a Collapse/Expand control at its foot
  (`aria-expanded`, accessible name) toggles labelled and icon-only modes using in-memory React state (not
  persisted). Collapsed items keep accessible names and tooltips. Below md, a link row offers Home and Discover
  Coaches. Dashboard and My Profile leave the sidebar.
- **FR-100**: The account menu MUST add Dashboard (`/dashboard`) and Account Settings (inert, Coming soon) beside
  My Profile and Sign Out, preserving its existing dismissal, focus, keyboard and Sign Out behaviour.
- **FR-101**: `/home` MUST show the signed-in user's actual first name, a navy welcome banner with a working
  "Discover Coaches" link, six illustrative learning areas (Academics, Technology, Languages, Creative Skills,
  Career & Business, Gaming & Hobbies), three "How BrightPath works" steps that state discovery and booking are
  still being built, and a Become a Coach card marked Coming soon. Learning areas are illustrative content, not a
  taxonomy, and are not interactive.
- **FR-102**: `/discover` MUST show disabled search, filters and category controls labelled Coming soon, and an
  honest empty state. It MUST NOT show fictional Coaches, ratings, reviews, availability, prices, counts or
  statistics, and MUST NOT request any marketplace endpoint.
- **FR-103**: No backend, database, API contract, session or authorization change.

### Testing Requirements *(mandatory — Constitution Principle V)*

- **TR-025**: Frontend lint, type check and production build MUST pass (build lists `/home` and `/discover`).
- **TR-026**: The authentication regression harness (`frontend/scripts/verify-auth.mjs`) MUST be updated only where
  the approved destination changed (`/dashboard` → `/home` after Sign In / Sign Up / signed-in auth pages; the public
  header link), with no weakened assertions, and re-run against the real backend when available. Guest access to
  `/home` and `/discover` MUST be asserted to redirect to `/login`.
- **TR-027**: A headless-browser shell check (fictional stubbed API data; not proof of backend integration) MUST
  cover sidebar expand/collapse, active route, account-menu items, Home first name, Discover CTA, empty state, no
  marketplace requests, keyboard order and visible focus, and no horizontal overflow at 320, 375, 768, 1024 and
  1440px.
- No backend tests: no backend code changes (FR-103).

## Increment 4 Success Criteria *(mandatory)*

- **SC-021**: Every Sign In and Sign Up success ends on `/home` with the user's first name; guests never see `/home`
  or `/discover` content.
- **SC-022**: `/discover` contains no fabricated marketplace data and causes no requests beyond the session check.

## Increment 4 Out of Scope

Coach onboarding or profiles, real search or filtering, service listings, bookings, payments, messaging,
notifications, saved Coaches, Account Settings, sidebar persistence, a mobile drawer, new entities or endpoints,
any Laravel or MySQL change.

## Increment 4 Decision Traceability

| Decision | Requirements | Tests and verification |
|---|---|---|
| D-HOME.1 | FR-096, FR-097, FR-098, FR-101 | TR-025, TR-026, TR-027, SC-021 |
| D-HOME.2 | FR-099, FR-100 | TR-027 |
| D-HOME.3 | FR-102 | TR-027, SC-022 |

## Increment 4 Acceptance (2026-12-09)

- **Owner personal acceptance: 18/18 passed** (as reported by the owner): Authentication and Home 5/5; Sidebar and
  navigation 5/5; Discover Coaches 3/3; Account and responsiveness 5/5. Sign Out against the actual backend and mobile
  responsiveness were verified personally.
- **Shared-form correction (M9, owner-approved):** in Sign In, Sign Up and My Profile, the first click on the submit
  button could be lost because the blurred field's error moved the button. A field left for its form's submit button
  now shows its message once the button is activated or left. FR-013 is unchanged in substance.
- Verification is recorded in tasks.md, "Increment 4 owner acceptance, M9 correction and final regression".
  Outstanding items are tracked in [closure.md](closure.md), "Pre-release verification checklist".

## Public Coach Terminology and Route Change (2026-12-09, owner-approved)

A frontend-only change to the public site, approved by the owner outside the increment structure. BrightPath is a
learning and coaching marketplace, so public pages call marketplace providers Coaches. Where earlier sections name the
old public URLs (for example `/tutors` in Increment 2, User Story 8, scenario 4), read them as the new URLs below.

- **Routes**: `/tutors` → `/coaches`, `/tutors/[id]` → `/coaches/[id]`, `/become-a-tutor` → `/become-a-coach`.
- **Compatibility**: the old URLs answer with a temporary (307) redirect to the new URL, keeping the profile ID and
  any query string (for example `/tutors?category=languages` → `/coaches?category=languages`). Temporary while the
  prototype's URLs may still change; making them permanent (308) is a separate decision.
- **Terminology**: user-facing provider references on public pages, navigation, metadata, cards, search labels,
  result counts and empty states say Coach/Coaches. Sample bios that describe tutoring as a service are unchanged.
- **Unchanged**: designs, sample data, prototype disclaimers, the authenticated `/discover` route, and internal
  names (components, variables, `data/tutors.ts`, image paths).
- **Verification**: harness checks C7 (new URLs 200), C7b (old URLs → 307 with ID and query kept), C7c (no
  Tutor/Tutors text and no old-route links on public pages), C7d (header and footer Coach links), I4 (`/coaches`
  accessible when signed in).
- **Result**: all passed in the final production-build regression, `verify-auth.mjs` 115/115 (tasks.md, "Increment 4
  owner acceptance, M9 correction and final regression").
