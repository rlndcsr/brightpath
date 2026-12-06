# Implementation Plan: Account Foundation — Frontend Phase (Sign Up and Sign In)

**Branch**: `001-account-foundation` | **Date**: 2026-12-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/001-account-foundation/spec.md`

## Summary

Replace the "coming soon" placeholders at `/signup` and `/login` with polished, responsive, accessible Sign Up and
Sign In pages. The pages use a focused standalone layout, a form column beside a sky-gradient brand panel, and the
existing BrightPath visual language.

Forms validate on the client for user experience only. Valid submissions and Continue with Google show honest
"not yet available" notices. Nothing is sent, stored, or logged.

A Next.js route group separates the standalone auth layout from the site layout without changing any URL. Three
small placeholder pages (`/forgot-password`, `/terms`, `/privacy`) reuse `ComingSoon`. Site navigation labels
change from "Log In" to "Sign In".

No dependencies, backend changes, or new tooling are introduced.

## Technical Context

**Language/Version**: TypeScript 5 (strict), React 19.3, Next.js 16.4.6 (App Router)

**Primary Dependencies**: existing only: `next`, `react`, `react-dom`, Tailwind CSS 4.3.3 (via
`@tailwindcss/turbopack`). Nothing is added.

**Storage**: N/A. State is transient in-memory component state. Device storage is never written (FR-025).

**Testing**: `npm run lint`, `npx tsc --noEmit`, and `npm run build`, plus the manual script in
[quickstart.md](quickstart.md). Screenshots come from Impeccable `shot` or headless Edge or Chrome. There is no
frontend test framework, because that is a deferred decision (TR-008).

**Target Platform**: current evergreen browsers (Chrome, Edge, Firefox, Safari), mobile and desktop

**Project Type**: web application (frontend-only change in `frontend/`). `backend/` is untouched.

**Performance Goals**: the new pages are statically prerendered. Client JavaScript is limited to two small form
components. No images beyond the existing logo SVG.

**Constraints**: no new dependencies. No network, storage, or URL use for form data. Existing URLs preserved.
WCAG 2.2 AA targeted (not claimed). "Coach" wording in new content.

**Scale/Scope**:
- 5 routes (2 replaced, 3 new placeholders).
- 12 new source files.
- About 5 modified files.
- 7 page folders moved into route groups.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-checked after Phase 1 design.*

| Principle | Check | Result |
|---|---|---|
| I. SDD | The spec is clarified (Session 2026-12-07). The plan stays within spec scope. Tasks and the mandatory `/speckit-analyze` follow before implementation. | Pass |
| II. Architecture | Frontend-only, with the approved stack. No business logic, authorization, or database access in the frontend. The validation module is explicitly UX-only (FR-016). Laravel stays the future authority. | Pass |
| III. Simplicity | No dependencies. React state and platform form features only. One shared hook and one field component, each with two real consumers. Route groups are the framework-native way to split layouts. | Pass |
| IV. Security and privacy | No data is transmitted, stored, or logged. Submission is blocked before hydration (R2). Correct `autocomplete` values, and password fields are hidden by default. The demo checkbox records nothing. No secrets. No security-sensitive logic exists in this phase, so the positive and negative auth tests belong to the backend stages. | Pass |
| V. Testing | The spec states its testing requirements (TR-001–TR-009). Tasks will include the lint, type-check, build, manual-script, responsive, accessibility, privacy, and regression tasks. Automated frontend tests are deferred by the constitution and declared in TR-008. | Pass |
| VI. UI/UX | Follows the approved landing visual direction. Responsive layout. Notices serve as the success-like state and validation as the error state. Accessibility is targeted. No new imagery (owl and clouds are existing brand assets). Taste Skill is not used; Impeccable is used for critique and audit without `init`. | Pass |
| VII. Git | Work happens on the `001-account-foundation` branch from synced `dev`. File moves use plain filesystem moves; no staging. No commits, pushes, or merges without approval. | Pass |
| Deferred decisions | No auth package, OAuth provider integration, test framework, or schema is selected. One colour token (`--color-error: #b3243b`) is added for accessible error text, explicitly approved by the developer on 2026-12-07. | Pass |

**Post-design re-check (after Phase 1)**: all gates still pass. No Complexity Tracking entries are needed.

## Frontend Architecture

```text
app/layout.tsx              root: <html>, <body>, fonts, metadata template   (header/footer removed)
├── (site)/layout.tsx       SiteHeader + <main id="main"> + SiteFooter       (moved, not rewritten)
│   └── existing pages + forgot-password, terms, privacy
└── (auth)/layout.tsx       standalone frame: skip link, top bar, <main>, BrandPanel
    ├── signup/page.tsx     server: metadata + heading copy + <SignUpForm/>
    └── login/page.tsx      server: metadata + heading copy + <SignInForm/>
```

- **Server vs client**:
  - The layouts, pages, and `BrandPanel` are Server Components.
  - Only `SignUpForm`, `SignInForm`, `AuthField`, and `useAuthForm` are client code (`"use client"`).
- **One root layout**, so navigation between site and auth pages stays client-side (R1).
- **Form flow** (R2–R5):
  1. Submit calls `preventDefault`.
  2. Then `validate(values)`.
  3. If there are errors: show them and focus the first invalid field.
  4. Otherwise: show the "not yet available" notice in a `role="status"` region.
- **Privacy guards** (FR-025, FR-039): no `fetch` or storage APIs, no logging. Inputs have no `name`. The form
  uses `method="post"`. Submit is disabled until hydrated, with a `<noscript>` note. Hydrated submits always call
  `preventDefault`.

## Route Group Implementation

The move is mechanical. It uses plain moves (`Move-Item`, not `git mv`, which would stage files):

1. Create `src/app/(site)/layout.tsx`. It renders `<SiteHeader />`, `<main id="main" className="flex-1">`, and
   `<SiteFooter />`. This is exactly the markup removed from the root layout, typed `{ children: React.ReactNode }`.
2. Remove `SiteHeader`, `<main>`, and `SiteFooter` from `src/app/layout.tsx`. `<html>`, `<body>`, the fonts, the
   metadata, and `LayoutProps<"/">` stay.
3. Move `page.tsx`, `tutors/`, `how-it-works/`, `resources/`, and `become-a-tutor/` into `src/app/(site)/`.
   - All imports use the `@/` alias, so no import paths change.
   - Typed `PageProps<...>` routes are URL-based, so they are unaffected.
4. Move `login/` and `signup/` into `src/app/(auth)/` and replace their contents.
5. Add `forgot-password/`, `terms/`, and `privacy/` under `src/app/(site)/`.
6. Verify with `npx tsc --noEmit` and `npm run build`. The route list must show identical existing URLs and no
   conflicting paths.

## Project Structure

### Documentation (this feature)

```text
specs/001-account-foundation/
├── spec.md
├── plan.md                 # this file
├── research.md             # decisions R1–R10
├── data-model.md           # transient form state and validation rules
├── quickstart.md           # manual verification script (TR-003)
├── contracts/ui-routes.md  # routes, links, notices
├── checklists/requirements.md
└── tasks.md                # next: /speckit-tasks
```

### Source Code (`frontend/src`)

```text
app/
├── layout.tsx                          MODIFY  remove header/main/footer (root shell only)
├── globals.css                         MODIFY  add --color-error token (prototype; flagged)
├── (site)/
│   ├── layout.tsx                      NEW     SiteHeader + main + SiteFooter
│   ├── page.tsx                        MOVE    (home, unchanged)
│   ├── tutors/page.tsx, tutors/[id]/page.tsx   MOVE (unchanged)
│   ├── how-it-works/page.tsx           MOVE    (unchanged)
│   ├── resources/page.tsx              MOVE    (unchanged)
│   ├── become-a-tutor/page.tsx         MOVE    (unchanged)
│   ├── forgot-password/page.tsx        NEW     ComingSoon placeholder
│   ├── terms/page.tsx                  NEW     ComingSoon placeholder
│   └── privacy/page.tsx                NEW     ComingSoon placeholder
└── (auth)/
    ├── layout.tsx                      NEW     standalone frame + BrandPanel
    ├── signup/page.tsx                 MOVE+REPLACE  Sign Up page
    └── login/page.tsx                  MOVE+REPLACE  Sign In page
components/
├── SiteHeader.tsx                      MODIFY  "Log In" → "Sign In" (desktop + mobile)
├── SiteFooter.tsx                      MODIFY  "Log In" → "Sign In"
├── ComingSoon.tsx                      MODIFY  optional `actions` prop (default unchanged)
└── auth/
    ├── BrandPanel.tsx                  NEW     sky panel, clouds, arches, owl, notched callout
    ├── AuthField.tsx                   NEW     label/input/hint/error + password toggle
    ├── GoogleButton.tsx                NEW     branded placeholder button
    ├── SignUpForm.tsx                  NEW     client form
    ├── SignInForm.tsx                  NEW     client form
    ├── useAuthForm.ts                  NEW     values/touched/errors/notice/focus logic
    └── validation.ts                   NEW     pure UX-only validators + messages
```

Unchanged: `Logo`, `Sky` (`Cloud`, `Eyebrow`, `PageHeader`), `HeroPortraits`, `TutorCard`, `TutorBrowser`,
`RequestSession`, `data/`, `public/`, and every config file.

**Structure Decision**: this is a web-application monorepo. The change is confined to `frontend/src` and follows
the existing `src/app` + `src/components` convention. Auth-specific components are grouped in
`src/components/auth/`.

## Reusable Components

| Component | Reuses | Purpose |
|---|---|---|
| `(auth)/layout.tsx` | `Logo`, `.skip-link`, `Arrow`-style icon | Shared frame for both pages. It persists across `/login`↔`/signup` navigation. |
| `BrandPanel` | `.sky`, `.grain`, `Cloud`, hero arch shapes, `brightpath-logo.svg` | The approved panel with the "Learn without limits" callout in a notched corner (R7) |
| `AuthField` | Search-input styling, global `:focus-visible` | An accessible text, email, or password field with a toggle (R4) |
| `GoogleButton` | `.btn` sizing | Branded, non-functional "Continue with Google" (R6) |
| `useAuthForm` + `validation.ts` | none | Validation timing, focus management, and a single notice, shared by both forms (R3, R5) |
| `ComingSoon` (extended) | `PageHeader`, `.btn` | The three placeholder pages (R9) |

There is deliberately no generic form library, design-system layer, context provider, or state store.

## Design Direction (summary of R7)

- **Reference applied**: brand on top, centred welcoming heading and lead, social sign-in, an "or" divider, the
  form in a white card, and a switch-page link. A large rounded visual panel on the right, with a callout card in
  a notched top-right corner.
- **Adapted to BrightPath**:
  - The Newsreader serif headline with an italic accent and Hanken Grotesk body text.
  - Navy pill buttons and pill inputs.
  - The sky and grain gradient with clouds and arches from the hero.
  - The owl mascot instead of photography.
  - Navy primary action instead of a blue gradient.
  - "Coach" copy.
  - No statistics.
- **Responsive**:
  - ≥ 1024px: two columns, with a sticky panel.
  - < 1024px: a single column, a sky band at the top, the form first, and no panel.
  - Form width is capped at about 440px.
- **Impeccable**:
  - `critique` and `audit` on the built pages, then targeted refinements.
  - Every command is checked first so it creates no `PRODUCT.md`, `DESIGN.md`, `.impeccable/`, or other
    persistent files.
  - Taste Skill is not invoked.

## Testing Strategy

| Requirement | How | Who |
|---|---|---|
| TR-001/002 | `npm run lint`, `npx tsc --noEmit`, `npm run build` | Claude (automated run) |
| TR-003 | Execute [quickstart.md](quickstart.md) sections A–C | Claude, where a browser tool allows. Otherwise the developer. |
| TR-004 | Screenshots at 320, 375, 768, 1024, 1280, 1440 px and 200% zoom (Impeccable `shot` or headless Edge or Chrome) | Claude (layout). The developer confirms the zoom check. |
| TR-005 | Keyboard walk-through, screen-reader check, contrast measurements, reduced motion (quickstart D) | Contrast: computed by Claude. Keyboard and screen reader: the developer (Manual verification required). |
| TR-006 | Before and after screenshots of the existing pages, plus a route list comparison from the build output | Claude |
| TR-007 | DevTools Network, Application, and URL checks (quickstart E). A code review confirms no fetch, storage, or logging calls. | Code review: Claude. DevTools: the developer. |
| TR-008 | No automated frontend tests. Validators are pure functions, ready for future tests. | n/a |
| TR-009 | Report anything not executed as "Manual verification required" | Claude |

## Risks, Assumptions, and Open Items

1. **Error colour token** (approved 2026-12-07): `--color-error: #b3243b` only. Its contrast must be verified
   against each actual background it is used on (white card, `paper`).
2. **Google branding** (approved 2026-12-07): BrightPath typography is kept for the demonstration. Google's
   requirements are revisited at real integration (R6).
3. **Large-looking diff**: moving the pages into `(site)` appears as delete+add until staged, after which Git
   detects the renames. Page contents are unchanged.
4. **Pre-hydration submission** (approved 2026-12-07, FR-034 and FR-039 clarified): submission is disabled until
   the page is interactive, with independent safeguards: a disabled default button, inputs without `name`,
   `method="post"`, and `preventDefault` (R2).
5. **Mixed terminology**: the site header and other pages still say "Tutor", while the new pages say "Coach". This
   was accepted pending the separate terminology migration. The standalone auth layout keeps the two from
   appearing side by side.
6. **Verification limits**: keyboard, screen-reader, and DevTools privacy checks need a person at a real browser
   unless an interactive browser tool is available during implementation. They will be reported as "Manual
   verification required".
7. **Impeccable persistence**: if a critique or audit command would write files, it will not be run without
   asking.
8. **Copy**: the wording in R8 and `contracts/ui-routes.md` is a draft for CEO/PM review and may be refined in
   implementation, within FR-029's constraints.

## Complexity Tracking

No constitution violations. Nothing to justify.
