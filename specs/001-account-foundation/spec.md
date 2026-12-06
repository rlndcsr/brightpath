# Feature Specification: User Authentication and Account Foundation — Frontend Phase (Sign Up and Sign In Pages)

**Feature Branch**: `001-account-foundation`

**Created**: 2026-12-07

**Status**: Draft

**Input**: User description: "User Authentication and Account Foundation — frontend phase: polished, responsive Sign Up and Sign In pages for BrightPath (single-account, dual-role model; no role choice at registration). Frontend-only; backend authentication, Google sign-in, sessions, email verification, password reset, and coach/tutor onboarding are out of scope for this phase and remain unavailable placeholders."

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
deliver user authentication and the account foundation in stages. **This specification covers only the first
stage: the frontend Sign Up and Sign In pages.** Later stages of this same feature, which are out of scope here
and will be specified separately, cover backend authentication, frontend–backend integration, and the related
account behaviour.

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
