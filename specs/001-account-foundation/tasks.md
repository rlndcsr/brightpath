---

description: "Task list for 001-account-foundation — frontend phase (Sign Up and Sign In pages)"
---

# Tasks: Account Foundation — Frontend Phase (Sign Up and Sign In)

**Input**: Design documents from `specs/001-account-foundation/`: [plan.md](plan.md), [spec.md](spec.md),
[research.md](research.md), [data-model.md](data-model.md), [contracts/ui-routes.md](contracts/ui-routes.md),
[quickstart.md](quickstart.md)

**Tests**: Constitution Principle V overrides the template's optional-testing default. This phase has no
frontend test framework (a deferred decision, TR-008), so its mandatory testing takes the form of explicit
verification tasks: lint, type check, build, the manual script, responsive, accessibility, privacy, and
regression checks. Each verification task names the TR and SC it satisfies. A task that cannot actually be
performed stays unchecked and is reported as "Manual verification required".

**Organization**: tasks are grouped by user story. All paths are relative to the repository root.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: can run in parallel (different files, no dependency on an incomplete task)
- **[Story]**: US1 = Sign Up, US2 = Sign In, US3 = navigation and site integration

---

## Phase 1: Setup (baseline and tool inspection)

**Purpose**: capture the pre-change state for regression checks (TR-006), and confirm Impeccable's side effects
before using it.

- [X] T001 Run `npm run lint`, `npx tsc --noEmit`, and `npm run build` in `frontend/` on the unchanged code, and record the results and the build's route list as the baseline (TR-001, TR-002, TR-006)
- [X] T002 Start the dev server from `frontend/`. Capture baseline screenshots of `/`, `/tutors`, `/how-it-works`, `/login`, and `/signup` at 375×812 and 1440×900 into the session scratchpad, not the repository (TR-006, quickstart C7)
- [X] T003 [P] Read `.claude/skills/impeccable/SKILL.md` and the `reference/critique.md`, `reference/audit.md`, and `reference/polish.md` playbooks. Determine whether `impeccable context`, `shot`, `critique`, or `audit` write files (`PRODUCT.md`, `DESIGN.md`, `.impeccable/`, surface briefs). Record which commands are safe to run without initialization (plan risk 7)

---

## Phase 2: Foundational (route groups and shared auth building blocks)

**Purpose**: the route-group migration and the components both forms depend on.

**⚠️ CRITICAL**: no user-story work can begin until this phase is complete.

- [X] T004 Create `frontend/src/app/(site)/layout.tsx` rendering `<SiteHeader />`, `<main id="main" className="flex-1">{children}</main>`, and `<SiteFooter />`, typed `{ children: React.ReactNode }` (research R1)
- [X] T005 Remove `SiteHeader`, `<main>`, and `SiteFooter` (and their imports) from `frontend/src/app/layout.tsx`, keeping `<html>`, `<body>`, the fonts, the metadata, and `LayoutProps<"/">` (R1)
- [X] T006 Move `frontend/src/app/page.tsx`, `tutors/`, `how-it-works/`, `resources/`, and `become-a-tutor/` into `frontend/src/app/(site)/` with plain filesystem moves (no `git mv`). File contents stay unchanged (FR-031, plan "Route Group Implementation")
- [X] T007 Move `frontend/src/app/login/` and `frontend/src/app/signup/` into `frontend/src/app/(auth)/`. Their contents are replaced in US1 and US2
- [X] T008 [P] Add the single token `--color-error: #b3243b` to the `@theme` block in `frontend/src/app/globals.css`. Make no other palette changes (plan risk 1)
- [X] T009 [P] Add an optional `actions?: React.ReactNode` prop to `frontend/src/components/ComingSoon.tsx`. The default renders today's buttons, so existing pages are unchanged (R9)
- [X] T010 [P] Create `frontend/src/components/auth/BrandPanel.tsx` (Server Component). Include: the rounded `sky grain` panel, two `Cloud`s, the two hero arch shapes, the large owl from `/images/brightpath-logo.svg` (`alt=""`, decorative), and the "Learn without limits" callout card in a notched top-right corner using the R8 copy. Hide decorative parts from assistive technology (FR-027, FR-028, FR-030, R7)
- [X] T011 Create `frontend/src/app/(auth)/layout.tsx`. Include: a `.skip-link` to `#main`, and a top bar with the `Logo` linking to `/` (`aria-label="BrightPath home"`) and a "Back to home" link. Include `<main id="main">` for the page, and `BrandPanel` in an `<aside>` shown at ≥1024px only. Below 1024px, add a decorative sky band at the top. Use one root layout only. Motion is limited to the existing `.rise` entrance, which is gated by `prefers-reduced-motion` (FR-027, FR-033, FR-037, R1, R7). Depends on T010
- [X] T012 [P] Create `frontend/src/components/auth/validation.ts`: pure `validateSignUp` / `validateSignIn` functions and messages implementing the rules for data-model.md `SignUpValues.firstName`, `SignUpValues.lastName`, `SignUpValues.email`, `SignUpValues.password`, `SignUpValues.confirmPassword`, `SignUpValues.acceptTerms`, `SignInValues.email`, `SignInValues.password`, and `SignInValues.remember` (no rule). Add a header comment saying the checks are UX-only and not authoritative (FR-009–FR-012, FR-016, R3)
- [X] T013 Create `frontend/src/components/auth/useAuthForm.ts` (client hook) implementing the data-model.md "Form UI state" and its transitions:
  - values, touched, submitted, and derived visible errors
  - focus on the first invalid field via a ref map
  - a single `notice` with re-announcement on repeat
  - a hydration flag via `useSyncExternalStore`
  - no storage, network, or logging

  (FR-013, FR-015, FR-019–FR-021, FR-025, R2, R3, R5). Depends on T012
- [X] T014 [P] Create `frontend/src/components/auth/AuthField.tsx` (client):
  - a visible label, an input with **no `name` attribute**, an optional hint, and an error with icon and text
  - `aria-invalid` and `aria-describedby`
  - `autoComplete` and `maxLength` props
  - an error colour `text-error`
  - an input border with at least 3:1 contrast, a visible hover state, and a navy focus ring
  - for password fields, a `type="button"` visibility toggle whose name switches between "Show …" and "Hide …", with independent state and a reset on `pageshow` (persisted)

  (FR-014, FR-017, FR-018, FR-026, FR-035, FR-036, FR-039, R4)
- [X] T015 [P] Create `frontend/src/components/auth/GoogleButton.tsx`: a `type="button"` pill with the four-colour Google "G" as inline SVG, the label "Continue with Google", BrightPath typography, visible hover, pressed, and focus states, an `onPress` callback, and no external requests (FR-020, FR-023, FR-034, R6)
- [X] T016 Verify the migration: run `npx tsc --noEmit` and `npm run build`. Confirm the route list matches the T001 baseline (same existing URLs, no conflicting paths), and that `/`, `/tutors`, and `/how-it-works` still render with the header and footer (FR-031, TR-006 interim)

**Checkpoint**: route groups are in place, existing URLs are intact, and the shared auth components exist.

---

## Phase 3: User Story 1 — Prepare an account registration (Priority: P1) 🎯 MVP

**Goal**: a polished `/signup` page with accessible client-side validation and an honest "not yet available"
outcome.

**Independent Test**: quickstart section A (A1–A18) on `/signup` alone.

- [X] T017 [US1] Create `frontend/src/components/auth/SignUpForm.tsx` (client), using `useAuthForm`, `AuthField`, and `GoogleButton`:
  - the Google button and its notice region, then an "or" divider
  - a white form card with First Name and Last Name (side by side at ≥ 640px), Email, Password, and Confirm Password, with `maxLength` per data-model.md `SignUpValues.firstName`, `SignUpValues.lastName`, and `SignUpValues.email`
  - the combined Terms/Privacy checkbox (data-model.md `SignUpValues.acceptTerms`), whose label links to `/terms` and `/privacy`, plus the demo-only hint (R8)
  - a full-width `.btn .btn-primary` "Create Account" submit, then the form notice region
  - `<form noValidate method="post">`, submit `disabled` until hydrated, and a `<noscript>` note
  - an accessible form name (`aria-labelledby` the page `h1`). The checkbox and its hint are grouped. Inline links have visible hover and focus states.

  (FR-002–FR-005, FR-033, FR-009–FR-022, FR-025, FR-026, FR-034, FR-039, contracts/ui-routes.md notices)
- [X] T018 [US1] Replace `frontend/src/app/(auth)/signup/page.tsx` (Server Component) with: `metadata.title = "Sign Up"`, a centred serif `h1` "Create your *account*", the R8 lead (Coach terminology), `<SignUpForm />`, and "Already have an account? Sign in" linking to `/login` (FR-001, FR-005, FR-029, FR-038)
- [X] T019 [P] [US1] Create `frontend/src/app/(site)/terms/page.tsx` and `frontend/src/app/(site)/privacy/page.tsx` using `ComingSoon`. Titles are "Terms of Service" and "Privacy Notice". The text says the document isn't published yet. Actions are "Back to Sign Up" (`/signup`) and "Back to Home" (`/`). No legal text (FR-024, FR-038, R9)
- [ ] T020 [US1] Verify US1 against quickstart section A (A1–A18) in a browser, where tooling allows. Record any check that needs a person as "Manual verification required" (TR-003, SC-001)
  - Status 2026-12-07: A1–A17 passed in headless Chrome against the production build. Open: A18 (browser autofill / password manager) is manual verification required.

**Checkpoint**: Sign Up works on its own.

---

## Phase 4: User Story 2 — Prepare a sign-in (Priority: P2)

**Goal**: a `/login` page matching Sign Up, with Remember Me, Forgot Password, and honest notices.

**Independent Test**: quickstart section B (B1–B7) on `/login` alone.

- [X] T021 [US2] Create `frontend/src/components/auth/SignInForm.tsx` (client), using the same structure and safeguards as T017:
  - Email and Password fields (data-model.md `SignInValues.email` and `SignInValues.password`, with `current-password` autocomplete)
  - a Remember me checkbox with no effect (data-model.md `SignInValues.remember`), and a "Forgot password?" link to `/forgot-password`
  - a "Sign In" submit, the Google button, and notice regions

  (FR-007, FR-008, FR-012, FR-019–FR-022, FR-025, FR-026, FR-034, FR-039)
- [X] T022 [US2] Replace `frontend/src/app/(auth)/login/page.tsx` with: `metadata.title = "Sign In"`, `h1` "Welcome *back*", the R8 lead, `<SignInForm />`, and "New to BrightPath? Create an account" linking to `/signup` (FR-006, FR-008, FR-038)
- [X] T023 [P] [US2] Create `frontend/src/app/(site)/forgot-password/page.tsx` using `ComingSoon`. Title is "Forgot Password". The text says password reset isn't available yet. Actions are "Back to Sign In" (`/login`) and "Back to Home" (`/`) (FR-024, FR-038)
- [X] T024 [US2] Verify US2 against quickstart section B (B1–B7) (TR-003, SC-001)

**Checkpoint**: Sign Up and Sign In both work on their own.

---

## Phase 5: User Story 3 — Navigation between the landing page and the auth pages (Priority: P3)

**Goal**: site entry points labelled "Sign In" and "Sign Up" lead to the new pages, and everything else is
unchanged.

**Independent Test**: quickstart section C (C1–C7).

- [X] T025 [P] [US3] In `frontend/src/components/SiteHeader.tsx`, change the visible label "Log In" to "Sign In" in the desktop pill pair and the mobile menu. Keep `/login` and `/signup` hrefs and everything else unchanged (FR-031)
- [X] T026 [P] [US3] In `frontend/src/components/SiteFooter.tsx`, change "Log In" to "Sign In". Nothing else changes (FR-031)
- [X] T027 [US3] Verify quickstart section C (C1–C7): header, mobile menu, footer, switch prompts, logo and back links, browser history, and every pre-existing URL (TR-003, TR-006, SC-007)

**Checkpoint**: all user stories are integrated.

---

## Phase 6: Design refinement, verification, and reporting (cross-cutting)

**Purpose**: Impeccable critique and refinement, then every mandatory verification and the final report.

- [X] T028 Run Impeccable `critique` on `/signup` and `/login`, but only the commands T003 found to be free of persistent files. Inspect the rendered pages at desktop (1440) and mobile (375). Record findings against the reference composition and the BrightPath identity (spec FR-027/FR-028, SC-008)
- [X] T029 Run Impeccable `audit` (accessibility and responsive) on `/signup` and `/login`, within the same constraint as T028 (TR-005)
- [X] T030 Apply the justified refinements from T028/T029 in `frontend/src/components/auth/*` and `frontend/src/app/(auth)/*`, within the approved scope (no redesign of other pages, no new assets). Re-inspect the rendered result
- [X] T031 [P] TR-001: run `npm run lint` and `npx tsc --noEmit` in `frontend/`. Both must pass with no errors
- [X] T032 TR-002: run `npm run build` in `frontend/`. It must succeed and list `/login`, `/signup`, `/forgot-password`, `/terms`, `/privacy`, and every baseline route (SC-007)
- [X] T033 TR-004 / SC-004: capture screenshots of all five new pages at 320, 375, 768, 1024, 1280, and 1440 px. Check for horizontal overflow (including `scrollWidth` vs `clientWidth` where tooling allows). The 200% zoom check is a manual item unless tooling can emulate it (quickstart D1–D2)
- [ ] T034 TR-005 / SC-003 / SC-005:
  - compute contrast for every colour pair used: text, placeholder, `--color-error` on white and on `paper`, input borders, the focus ring, checkboxes, and notice text
  - confirm `prefers-reduced-motion` gating, document titles, target sizes, and landmark and heading structure (quickstart D5–D8)
  - keyboard and screen-reader walk-throughs (D3–D4) are manual unless tooling allows
  - Status 2026-12-07: contrast computed, and D3 (tab order, visible focus), D6, D7, and D8 passed by automation. Open: D4 screen reader (NVDA or Narrator) and a hands-on keyboard pass are manual verification required.
- [X] T035 TR-007 / FR-025 / FR-039 / SC-002:
  - code review: search the new code for `fetch`, `XMLHttpRequest`, `localStorage`, `sessionStorage`, `document.cookie`, `indexedDB`, `console.`, and `name=` on inputs
  - inspect the server-rendered HTML of `/signup` and `/login`: no input `name`, `method="post"`, submit `disabled`, non-submit buttons `type="button"`, `<noscript>` present (quickstart E6)
  - DevTools network and storage checks and the JavaScript-disabled check (E1–E5) are manual unless tooling allows
- [X] T036 TR-006 / SC-007: capture after-change screenshots of `/`, `/tutors`, and `/how-it-works` at 375 and 1440. Compare them with the T002 baseline. The only expected difference is "Log In" becoming "Sign In"
- [X] T037 TR-008: confirm `frontend/package.json` and `frontend/package-lock.json` are unchanged, and that `backend/` has no changes (`git status`, `git diff --stat`)
- [X] T038 Record SC status: SC-001–SC-005 and SC-007 from the tasks above. SC-006 (first-time user timing) and SC-008 (CEO/PM review) are reported as pending manual or stakeholder verification
- [X] T039 TR-009 and final review: run `git diff --check`, and check the untracked files separately. Review the complete diff against the approved scope. Confirm `frontend/AGENTS.md` changes (if `next dev` re-added its block) are reported, not reverted. Produce the final completion report (Passed / Failed / Not run / Manual verification required), including `git status`

### Verification record (frontend increment, 2026-12-07)

**Developer review**: the developer approved the visual design of the rendered pages (spec Clarifications,
post-implementation session). The developer then requested two refinements, both applied in
`frontend/src/components/auth/`:

- Text inputs show a single focus border instead of the global outline plus the input's own border.
- The password fields have placeholders.

A pre-commit fix also made the panel's owl image load eagerly, because it is the page's largest content element
(LCP) from 1024px.

**Automated checks, final run** (production build, headless Chrome):

- `npm run lint`, `npx tsc --noEmit`, and `npm run build` pass.
- **The browser verification script passes 70/70**:
  - quickstart A1–A17, B1–B7, C1–C7
  - D1 at seven widths, including 640px as 1280px at 200% zoom
  - D3 (tab order, visible focus), D6, D7, D8
  - E1–E6, FR-033 structure
  - input focus and error states (single border, no layout shift)
  - password placeholders
- Landing pages match the T002 baseline apart from "Log In" becoming "Sign In".

**Hydration warning**: not reproducible. A clean browser against `next dev` shows no hydration error and no dev
overlay issue. The earlier report came from the screenshot tool forcing eager image loading.

One dev-only console advisory remains. Next.js flags `/images/brightpath-logo.svg` as a lazy LCP image. Its
check identifies images by file path, so the shared, lazy header `Logo`, which uses the same file, triggers it
even though the owl itself now loads eagerly. Changing `Logo` is outside this feature's scope.

**Still pending (not verified)**:

- A18: browser autofill and password managers (T020).
- D4: a screen reader (NVDA or Narrator), plus a hands-on keyboard pass (T034).
- Forced-colours (high contrast) focus check.
- SC-006: first-time user timing.
- SC-008: CEO/PM review.

---

## Dependencies & Execution Order

### Phase dependencies

- **Setup (T001–T003)**: no dependencies. T001 and T002 must run before any source change.
- **Foundational (T004–T016)**: after Setup.
  - T004 → T005 → T006/T007 (layout move before page moves).
  - T010 → T011.
  - T012 → T013.
  - T016 runs last.
- **US1 (T017–T020)**: after Foundational.
- **US2 (T021–T024)**: after Foundational. It mirrors US1's patterns (T021 follows T017), but has no functional dependency on US1.
- **US3 (T025–T027)**: after Foundational. T027 needs US1 and US2 pages to exist for full verification.
- **Phase 6 (T028–T039)**: after all stories. T028/T029 → T030 → T031–T037 → T038 → T039.

### Story dependencies

- US1 and US2 are independent; both depend only on Phase 2.
- US3's code changes (T025, T026) are independent. Its verification (T027) uses both pages.

## Parallel Examples

```text
Phase 2, after T004–T007:
  T008 globals.css token  |  T009 ComingSoon actions  |  T010 BrandPanel  |  T012 validation.ts  |  T014 AuthField  |  T015 GoogleButton

US1:  T019 terms/privacy pages run in parallel with T017/T018
US2:  T023 forgot-password page runs in parallel with T021/T022
US3:  T025 SiteHeader  |  T026 SiteFooter
```

## Implementation Strategy

1. **MVP**: Setup, then Foundational, then US1 (`/signup`). Validate with quickstart A.
2. **Increment**: US2 (`/login`), validated with quickstart B.
3. **Integrate**: US3 (navigation labels), validated with quickstart C and the regression check.
4. **Refine and verify**: Impeccable critique, audit, and refinement, then TR-001–TR-009 and the final report.

## Notes

- Do not commit, push, merge, stage, or install anything without explicit developer approval.
- Keep `backend/` untouched.
- Leave a verification task unchecked if any part of it was not actually performed. Report it as "Manual
  verification required".
