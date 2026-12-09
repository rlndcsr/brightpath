---

description: "Task list for 001-account-foundation — Increment 1 frontend phase (T001–T039), Increment 2 functional authentication (T040–T132), and Increment 3 personal profile (T133–T161)"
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
  - 2026-12-09: A18 still outstanding. Verification deferred to before public release (D-CLOSE.2; closure.md PR-1). Not passed.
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
  - 2026-12-09: D4, the hands-on keyboard pass and forced colours still outstanding. Verification deferred to before public release (D-CLOSE.2; closure.md PR-3, PR-7). Not passed.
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

(These notes apply to Increment 1. Increment 2 changes `backend/` under the approval gates below.)

---

# Increment 2 Tasks — Functional Authentication

**Input**: [spec.md](spec.md) (Increment 2 section), [plan.md](plan.md) (Increment 2), [research.md](research.md)
R11–R30, [data-model.md](data-model.md) (Increment 2), [contracts/auth-api.md](contracts/auth-api.md),
[contracts/ui-routes.md](contracts/ui-routes.md) (Increment 2), and [quickstart.md](quickstart.md) sections F–L.

**Tests**: mandatory (Constitution IV and V; spec TR-010–TR-020). In each story, the PHPUnit test tasks come
**before** their implementation tasks. They are written first and run to confirm they fail for the right reason
(TR-014). Browser and HTTP checks cover what PHPUnit cannot: CSRF 419, real cookie flags, and CORS (R22, R28).
Before every backend test run, perform the isolation checks of TR-013 (`php artisan about --only=cache` shows NOT
CACHED, no `DB_*` shell variables, no `.env.testing`), then run `composer test`. If isolation cannot be confirmed,
do not run the tests.

**Gates**: tasks marked 🔒 require the named approval before they start (plan, "Approval Gates"). **No Increment
2 task may start until T040 (PC-1) is complete.** As of 2026-12-07, PC-1 is confirmed and every gate is approved (see
T040 and T041). The 🔒 markers remain to show which safeguards each gated task must honour.

**Story labels**: US4 = register, US5 = sign in and Remember Me, US6 = dashboard and session, US7 = sign out,
US8 = account-aware navigation. Increment 1 identifiers T001–T039 are unchanged. Open items T020 and T034 remain
pending.

## Phase 7: Increment 2 setup and approval gates

- [X] T040 🔒 PC-1: obtain the developer's confirmation that the development database password and the Laravel `APP_KEY` have been rotated. Record only the confirmation and its date in this file, never values. Stop all Increment 2 work until it is confirmed (spec PC-1)
  - Recorded 2026-12-07: **confirmed by the project owner** in the Increment 2 implementation authorization. No secret value was inspected or displayed.
- [X] T041 Record the developer's decisions on PC-2, PC-3, and OD-1–OD-5 in the plan.md "Approval Gates" table. If any open decision is answered differently from the recommendation, update spec.md, plan.md, research.md, data-model.md, contracts, and these tasks before continuing
  - Recorded 2026-12-07: all gates resolved, and ENV approved. The following differences from the recommendations were propagated to the artifacts:
    - the OD-3 wording (FR-053)
    - the OD-5 path `frontend/scripts/verify-auth.mjs`
    - the OD-4 exact-file licence condition
    - the owner safeguards on email collation (R31, FR-081, T122) and timing evaluation (R32, T123)
- [X] T042 Baseline before changes:
  - in `backend/`: the TR-013 isolation checks, `composer test`, `vendor/bin/pint --test`, `composer validate`, `composer check-platform-reqs`, and `composer audit`
  - in `frontend/`: `npm run lint`, `npx tsc --noEmit`, and `npm run build`

  Record the results and the frontend route list (TR-017)
- [X] T043 🔒 PC-2: in `backend/`, run `php artisan install:api --without-migration-prompt`. This adds `laravel/sanctum` ^4.x to `backend/composer.json` and `backend/composer.lock`, creates `backend/routes/api.php`, and publishes the `personal_access_tokens` migration. Do **not** migrate. Then run `composer audit` and `composer validate` (research R11)
  - Result 2026-12-07: Sanctum v4.5.0 installed. `install:api` also upgraded unrelated packages, so the lockfile was restored and only `laravel/sanctum` was added (`composer update laravel/sanctum`); plan.md D-3. `composer audit`: no advisories.
- [X] T044 Inspect the files generated by T043. Delete the default `GET /user` route from `backend/routes/api.php` (FR-062, FR-063). In the installed source under `backend/vendor/laravel/sanctum` and `backend/vendor/laravel/framework`, verify the [Verify] items in R11, R20, R21, and R23:
  - Result 2026-12-07: `/api/user` removed. Findings recorded in research.md, "Increment 2 implementation findings" (`ignoreRoutes()` does not exist in v4.5; plan.md D-1).
  - `Sanctum::ignoreRoutes()` and the `CsrfCookieController` class name
  - that the guard queries the token table and `supportsTokens`
  - the `Authenticate` guest-redirect behaviour
  - the `SessionGuard::validate` timebox and rehash behaviour

  Record the findings in `specs/001-account-foundation/research.md`
- [X] T045 [P] Publish and configure the backend config, in `backend/config/hashing.php`, `backend/config/cors.php`, and `backend/config/sanctum.php`:
  - `php artisan config:publish hashing` and `php artisan config:publish cors`, then set the `hashing.php` driver to the literal `'argon2id'` with `argon.threads` 1 (R12)
  - `cors.php`: the allowlist from `FRONTEND_URL`, methods `GET`/`POST`, the four headers, `supports_credentials` true, no `*` (R22, FR-069)
  - `php artisan vendor:publish --tag=sanctum-config`, then set `sanctum.php` `stateful` from `SANCTUM_STATEFUL_DOMAINS`, `guard ['web']`, `expiration` null (R11)
- [X] T046 [P] Create `backend/config/brightpath.php` with `dev_registration` from `BRIGHTPATH_DEV_REGISTRATION`, defaulting to false (R17, FR-052). In `backend/config/auth.php`, set `guards.web.remember` to `43200` (R19, FR-058)
- [X] T047 [P] Update `backend/.env.example` with the R30 keys and empty secrets. Add `ARGON_MEMORY=1024` and `ARGON_TIME=1` test values to `backend/phpunit.xml`, beside `BCRYPT_ROUNDS` (R12, R30)
- [X] T048 [P] Add `!.env.example` immediately after the `.env*` rule in `frontend/.gitignore`. Create `frontend/.env.example` with `NEXT_PUBLIC_API_URL=http://localhost:8000` and a "public value — never put secrets here" comment. Confirm with `git check-ignore -v frontend/.env.example frontend/.env.local` that only `.env.local` is ignored (R30, FR-078)
- [X] T049 🔒 Env (approved 2026-12-07; Claude performs it). In `backend/.env`, add or update only the auth keys: `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `BRIGHTPATH_DEV_REGISTRATION=true` (local only), `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE`, `ARGON_*`, and `APP_URL` if needed. Do not modify the existing `DB_*`, `APP_KEY`, or other settings. Create `frontend/.env.local`. Edit by key without printing the file. Verify by key **name only**, never displaying values. Confirm DB connectivity with `php artisan migrate:status`, without exposing credentials (R30)
- [X] T050 [P] 🔒 OD-4: obtain the common-password list:
  - pin the SecLists commit, and verify the licence applicable to the **exact file**: the repository `LICENSE` plus any file-specific notice or provenance. If it cannot be established, stop and do not commit (OD-4)
  - filter to 12–128 characters, lowercase, and de-duplicate
  - write `backend/resources/security/common-passwords.txt` and `backend/resources/security/common-passwords.README.md` (source URL, commit, licence, filter command, entry count, review date, owner)

  Confirm that `password1234` is present, for the F5 check (R13)
- [X] T051 Benchmark Argon2id hashing and verification with the approved 64 MiB, t=2, p=1 (`php -r` loop, as in R12). Record the timing in `specs/001-account-foundation/research.md` R12. Do **not** weaken the parameters to fit the timebox. If they prove unsuitable, report and request approval (owner safeguard, FR-055)

**Checkpoint**: approvals recorded, Sanctum installed (not migrated), configuration published, and blocklist present.

## Phase 8: Increment 2 foundational (blocking all of US4–US8)

### Tests first

- [X] T052 [P] Write `backend/tests/Feature/Auth/PasswordHashingTest.php`:
  - `config('hashing.driver') === 'argon2id'`
  - `Hash::info(Hash::make(...))['algoName'] === 'argon2id'`
  - two 128-character passwords that differ only after byte 72 do not cross-verify

  The configuration from T045 already exists at this point, so this test guards against regression rather than
  being observed failing first. Record that (TR-010, FR-050)
- [X] T053 [P] Write `backend/tests/Unit/AccountStatusEnumTest.php`: the allowed values are exactly `active` and `suspended`, and only `active` is "active". An unknown value (for example `"deleted"`) is not active, and nothing throws (data-model.md `User.status`, OD-2, FR-043)
- [X] T054 [P] Write `backend/tests/Feature/Auth/RouteInventoryTest.php`. It asserts that the routes under `api/` and `sanctum/` are exactly:
  - `GET sanctum/csrf-cookie`
  - `POST api/v1/auth/register`
  - `POST api/v1/auth/login`
  - `GET api/v1/auth/me`
  - `POST api/v1/auth/logout`

  It also asserts that no `api/user` route exists, so no placeholder or transactional endpoint is reachable (TR-012, FR-062, FR-079, SC-013)
- [X] T055 [P] Write `backend/tests/Feature/Auth/ApiResponseSafetyTest.php`:
  - a test-local route under `api/v1/auth/__test-boom`, registered inside the test, that throws a `RuntimeException`, with `app.debug=true`. Expect 500 with exactly the generic message, and no `exception`, `trace`, `file`, or SQL keys
  - `Cache-Control` contains `no-store` and `private` on every auth endpoint response
  - an unauthenticated JSON `GET /api/v1/auth/me` returns 401 JSON, not a redirect and not a 500

  (TR-012, FR-065, FR-066)

### Backend implementation

- [X] T056 Create `backend/database/migrations/<timestamp>_update_users_table_for_accounts.php` (R14):
  - drop data-model.md `User.name`
  - add data-model.md `User.status`
  - add data-model.md `User.remember_expires_at` (OD-1)

  `down()` restores a nullable `name` and drops the new columns. Add a comment that dropped values are not recoverable
- [X] T057 Create `backend/database/migrations/<timestamp>_create_user_profiles_table.php` with data-model.md `UserProfile.id`, `UserProfile.user_id` (unique FK, cascade on delete), `UserProfile.first_name`, `UserProfile.last_name`, `UserProfile.created_at`, and `UserProfile.updated_at` (R14, FR-040, FR-042)
- [X] T122 Create `backend/database/migrations/<timestamp>_set_binary_collation_on_users_email.php`. Only on the `mysql` driver, run `ALTER TABLE users MODIFY email VARCHAR(255) NOT NULL COLLATE utf8mb4_bin`. `down()` restores `utf8mb4_unicode_ci`. Other drivers are a no-op. The unique index is kept. This implements data-model.md `User.email` uniqueness by exact normalized value (R31, FR-081). Run it in T067
- [X] T058 [P] Create `backend/app/Enums/AccountStatus.php`, a string-backed enum implementing data-model.md `User.status` (`Active`, `Suspended`) (R15, OD-2, FR-043)
- [X] T059 Update `backend/app/Models/User.php` (R15, FR-044):
  - `#[Fillable(['email', 'password'])]`. data-model.md `User.email` keeps its `VARCHAR(255)` unique column (binary collation from T122). An `email` attribute mutator trims and lowercases on every write. The normalization is also applied in T081 and T089.
  - `status` stays a plain string. `isActive()` uses `AccountStatus::tryFrom`, so unknown values fail closed.
  - `#[Hidden]` per data-model.md `User.password`, `User.remember_token`, and `User.remember_expires_at`
  - casts for data-model.md `User.email_verified_at`, `User.remember_expires_at`, and `User.password` (hashed). There is no enum cast on `User.status`.
  - a `profile(): HasOne` relationship and `isActive()`

  data-model.md `User.id`, `User.created_at`, and `User.updated_at` stay framework-managed and non-fillable
- [X] T060 [P] Create `backend/app/Models/UserProfile.php` (`#[Fillable(['first_name', 'last_name'])]`, `belongsTo(User)`) and `backend/database/factories/UserProfileFactory.php` with fictional names, per data-model.md `UserProfile.first_name` and `UserProfile.last_name` (R15)
- [X] T061 Update `backend/database/factories/UserFactory.php`:
  - remove `name`
  - default to an unverified email, per data-model.md `User.email_verified_at`
  - add `withProfile()` and `suspended()` states

  Update `backend/database/seeders/DatabaseSeeder.php` to a fictional "Test User" with a profile. Do not run the seeder (R14)
- [X] T062 [P] Create `backend/app/Http/Middleware/PreventResponseCaching.php` (`Cache-Control: no-store, private`, `Pragma: no-cache`) and `backend/app/Http/Middleware/EnsureGuest.php` (409 `{"message":"You're already signed in."}` when `Auth::guard('web')->check()`) (R23, FR-064, FR-066)
  - Superseded 2026-12-08 by T124: 409 only for an active account; a non-active account's authentication is ended and the request continues as a guest (plan.md D-10).
- [X] T063 Update `backend/bootstrap/app.php` (R11, R23, FR-065):
  - `api` routing from T043
  - `$middleware->statefulApi()`
  - the aliases `auth.no-store`, `guest.api`, `account.active`, and `remember.current`
  - guest redirect `null` for `api/*`
  - in `withExceptions`, render every non-HTTP exception on `api/*` as the generic 500 JSON, regardless of `app.debug`, while still reporting it
- [X] T064 Update `backend/app/Providers/AppServiceProvider.php` (R21, FR-067):
  - the rate limiters `csrf`, `login`, `register`, `auth-me`, and `logout`
  - `Sanctum::ignoreRoutes()` in `register()`, then re-register `GET /sanctum/csrf-cookie` with `web` and `throttle:csrf`, returning 204
- [X] T065 [P] Create `backend/app/Http/Resources/UserResource.php` exposing exactly data-model.md `AccountRepresentation.id`, `AccountRepresentation.email`, `AccountRepresentation.email_verified_at` (ISO-8601 or null), `AccountRepresentation.status`, `AccountRepresentation.profile.first_name`, and `AccountRepresentation.profile.last_name` (FR-063)
- [X] T066 In `backend/routes/api.php`, define the empty group `Route::prefix('v1/auth')->middleware(['auth.no-store', 'remember.current'])` (`remember.current` is created in T091; until then, the alias is registered but the group has no routes). The endpoints are added in US4–US7 (contracts/auth-api.md)
- [X] T067 🔒 PC-3:
  1. Immediately before migrating, run the read-only exact row counts of `users`, `sessions`, and `password_reset_tokens`. If `users` > 0, **stop and ask** (R14).
  2. In `backend/`, run `php artisan migrate`. Never `migrate:fresh` or any other destructive command.
  3. Confirm with `php artisan migrate:status`, `php artisan db:table users`, and `php artisan db:table user_profiles` (quickstart L1).
- [X] T068 Run the isolation checks and `composer test`. T052, T053, and T055 pass. T054 is expected to fail until US7. Run `vendor/bin/pint --test` (TR-013, TR-017)

### Frontend foundation

- [X] T069 [P] Create `frontend/src/lib/api.ts` (R25, FR-074, FR-077, FR-078):
  - base URL from `process.env.NEXT_PUBLIC_API_URL`
  - `credentials: 'include'`, `cache: 'no-store'`, the JSON and `X-Requested-With` headers, and `X-XSRF-TOKEN` from the cookie on POST
  - a 15 s `AbortController` timeout
  - `ensureCsrf()`
  - typed `ApiError` and `NetworkError`
  - exactly one CSRF-refresh retry on 419, and no other retries
  - no logging and no Web Storage
- [X] T070 Create `frontend/src/components/auth/AuthProvider.tsx` with `useAuth()`:
  - state per data-model.md `AuthState.status`, `AuthState.user`, and `AuthState.reason`, with the transitions in data-model.md "AuthState transitions"
  - `register`, `login`, `logout`, `refresh`, and `retry`
  - re-checks on `pageshow` (persisted) and on visibility regained, throttled to 30 s

  (R26, FR-070, FR-080). Depends on T069
- [X] T071 Create `frontend/src/components/auth/guards.tsx` (R26, FR-071):
  - `RequireAuth`: a skeleton with `aria-busy` and no personal data, an error panel with Try again, and `router.replace('/login')`
  - `RedirectIfAuthenticated`: `router.replace('/dashboard')`

  Depends on T070
- [X] T072 Wrap `{children}` in `<AuthProvider>` in `frontend/src/app/layout.tsx`, and wrap the `(auth)` content in `<RedirectIfAuthenticated>` in `frontend/src/app/(auth)/layout.tsx`. The layout markup and design are otherwise unchanged (FR-071, FR-073)
- [X] T073 [P] Extend `frontend/src/components/auth/useAuthForm.ts`:
  - async submit with a `submitting` state and a ref-based duplicate-submission guard
  - `setServerErrors()`, which maps the 422 keys per data-model.md "Frontend form changes"
  - form-level notice setting

  Keep the Increment 1 safeguards: nameless inputs and the hydration-gated submit (FR-073, FR-039)
- [X] T074 [P] Update `frontend/src/components/auth/validation.ts` per data-model.md `SignUpValues.email` (max 255), `SignUpValues.password` (12–128 code points), `SignUpValues.confirmPassword` (unchanged), `SignInValues.email` (max 255), and `SignInValues.password` (≤ 1,024 code points). Update the header comment: UX-only, with the backend authoritative (FR-016, FR-073)
- [X] T075 Frontend checkpoint: `npm run lint` and `npx tsc --noEmit` pass in `frontend/`

**Checkpoint**: schema migrated, security middleware and limiters in place, the API client and auth context ready.

## Phase 9: User Story 4 — Create a working account (P1) 🎯 Increment 2 MVP

**Goal**: development-only registration creates an account and profile atomically, signs the user in, and opens
`/dashboard`. **Independent Test**: quickstart F1–F10.

### Tests first (US4)

- [X] T076 [P] [US4] Write `backend/tests/Unit/NotCommonPasswordTest.php`:
  - a listed entry is rejected in any letter case
  - an unlisted 12-character passphrase passes
  - the file is loaded once

  (R13, FR-049)
- [X] T077 [P] [US4] Write `backend/tests/Feature/Auth/RegistrationTest.php`. Run it in the local environment with the flag on, using `Origin: http://localhost:3000`:
  - 201 with the exact `AccountRepresentation`
  - one `users` row and one `user_profiles` row
  - an Argon2id hash that is not equal to the password
  - `email_verified_at` null and `status` active
  - authenticated afterwards, with the session ID changed
  - email normalization (`  Maria.Santos+Demo@Example.COM `)
  - duplicate email in a different case → 422 with the exact OD-3 message ("This email address cannot be used to create an account. If you already have an account, please sign in.") and no new row
  - a concurrent duplicate (the row inserted after validation, simulated by inserting it in a `User::creating` listener) caught as the same 422, not a 500, with no SQL in the body
  - required and invalid fields
  - Unicode names (`María José`, `Dela Cruz`, `O'Neil-Reyes`, `Sto. Tomas`)
  - control and bidirectional-override characters rejected
  - extra fields (`status`, `email_verified_at`, `id`, `remember_token`) ignored
  - rollback: a `UserProfile::creating` listener that throws → 500 and 0 `users` rows
  - `password_confirmation` and `acceptTerms` not persisted anywhere

  (TR-010, FR-040–FR-048, FR-051)
- [X] T078 [P] [US4] Write `backend/tests/Feature/Auth/PasswordPolicyTest.php`:
  - lengths 11 (rejected), 12 and 128 (accepted), and 129 (rejected), counted in code points, including a multibyte 128-character password
  - a confirmation mismatch
  - a blocklisted password
  - a passphrase with spaces and `ñ` accepted
  - whitespace preservation: register `"  correct horse battery  "`; Sign In with the trimmed form fails, and the exact form succeeds

  (TR-010, FR-049)
- [X] T079 [P] [US4] Write `backend/tests/Feature/Auth/RegistrationAvailabilityTest.php`:
  - the flag is off by default → 403
  - `production` and `testing` environments with the flag on → 403
  - `local` with the flag on → 201
  - no rows are created on 403
  - the 6th registration in a minute from one IP → 429 with `Retry-After`
  - an authenticated user → 409

  (TR-010, FR-052, FR-064, FR-067)

### Implementation (US4)

- [X] T080 [US4] Create `backend/app/Rules/NotCommonPassword.php`: lowercase with `mb_strtolower`, then look the candidate up in a set loaded once from `resource_path('security/common-passwords.txt')`. The message is "This password is too common. Choose a less common password." (R13). Depends on T050
- [X] T081 [US4] Create `backend/app/Http/Requests/Auth/RegisterRequest.php` (R16, R17):
  - `authorize()`: environment `local` and the `brightpath.dev_registration` flag. On denial, return a 403 message.
  - `prepareForValidation()`: trim and lowercase data-model.md `RegisterInput.email`, and trim `RegisterInput.first_name` and `RegisterInput.last_name`. The password is never touched.
  - rules per data-model.md `RegisterInput.first_name`, `RegisterInput.last_name`, `RegisterInput.email`, `RegisterInput.password`, and `RegisterInput.password_confirmation` (FR-047, FR-048, FR-049)
  - custom messages per contracts/auth-api.md
- [X] T082 [US4] Create `backend/app/Http/Controllers/Api/V1/Auth/RegisterController.php` (R23, FR-041, FR-051):
  - `DB::transaction` creates the `User` (email, password) and `$user->profile()->create(...)`
  - catches a unique-constraint race as a 422 email error
  - `Auth::login($user)`, then `session()->regenerate()`
  - returns 201 `{message, data: UserResource}`

  Register `POST register` in `backend/routes/api.php` with `throttle:register` and `guest.api`
- [X] T083 [US4] Run the isolation checks, then `composer test`. T076–T079 pass. Run `vendor/bin/pint --test`
- [X] T084 [US4] Integrate `frontend/src/components/auth/SignUpForm.tsx` with `auth.register()`:
  - send only data-model.md `RegisterInput.first_name`, `RegisterInput.last_name`, `RegisterInput.email`, `RegisterInput.password`, and `RegisterInput.password_confirmation`; never data-model.md `SignUpValues.acceptTerms`
  - busy label "Creating account…" and duplicate-submission prevention
  - outcomes per the contracts/ui-routes.md "Form outcomes" table, including the ambiguous network outcome (a session check, never a resend)
  - success → `router.replace('/dashboard')`
  - remove the Increment 1 form notice copy, keep the Google notice, and update the `<noscript>` text

  The visual design is unchanged (FR-046, FR-053, FR-073, FR-074)
- [X] T085 [US4] Verify quickstart F1–F10 in a browser against the running servers (fictional data). Record Pass, Fail, or Manual verification required (TR-015, SC-010)
  - Result 2026-12-08 (browser harness): F1, F2, F3, F4, F6, F7, F8 **Pass**. F5 is covered by PHPUnit (`PasswordPolicyTest`), not repeated in the browser. F9 **Not run**: it needs `BRIGHTPATH_DEV_REGISTRATION=false` and a restart, a local `.env` change outside the approved values; covered by `RegistrationAvailabilityTest` (403). F10 **Not run** in the browser (stop the backend during Sign Up): Manual verification required. Open until F9/F10 are done or waived.
  - Final review 2026-12-08 (owner-authorized):
    - **F9 Pass.** Only the `BRIGHTPATH_DEV_REGISTRATION` line was set to `false`, then the backend restarted. Sign Up showed "Account creation isn't available in this environment.", the browser and API got 403, and nothing was created. The flag was then restored; `backend/.env` is byte-identical to before (same SHA-256).
    - **F10 Pass.** The backend was really stopped. The "Couldn't confirm…" message appeared, with exactly one register attempt (connection refused), no resubmission, and nothing created.
    - SC-010 (manual timing) is still pending.

**Checkpoint**: a new account can be created and lands on `/dashboard`. The dashboard content itself comes in US6;
until then, a minimal route guard target is acceptable for testing US4 alone.

## Phase 10: User Story 5 — Sign in and Remember Me (P1)

**Goal**: generic, rate-limited Sign In with restricted-account refusal and a server-bounded 30-day Remember Me.
**Independent Test**: quickstart G1–G7, H1–H4.

### Tests first (US5)

- [X] T086 [P] [US5] Write `backend/tests/Feature/Auth/LoginTest.php`:
  - valid credentials → 200 with the representation, and the session ID regenerated
  - mixed-case or padded email accepted
  - wrong password and unknown email → identical 401 status and body
  - a suspended account with the correct password → 403 and not authenticated
  - a password over 1,024 characters → 422
  - a policy-violating (short) existing password still signs in, using a factory-created account
  - an authenticated user → 409
  - the response never contains a password, hash, token, or session ID

  (TR-011, FR-054–FR-057, FR-065)
- [X] T087 [P] [US5] Write `backend/tests/Feature/Auth/LoginRateLimitTest.php`:
  - 5 failures for one email and IP, then the 6th → 429 with `Retry-After`, even with the correct password
  - a different email from the same IP is unaffected by the failure limit
  - the 31st attempt in a minute from one IP → 429
  - success clears the failure counter
  - after `travel(61)->seconds()` attempts succeed again (no permanent lockout)

  (TR-011, FR-067, SC-014)
- [X] T088 [P] [US5] Write `backend/tests/Feature/Auth/RememberMeTest.php` (OD-1). Assert that:
  - no `remember_web_*` cookie is set without `remember`
  - with `remember`, the cookie is set, HTTP-only, and expires in ≤ 30 days
  - data-model.md `User.remember_expires_at` ≈ now + 30 days
  - a second remembered login does **not** extend `remember_expires_at`
  - a request with only the recaller cookie authenticates before expiry
  - after `travel(31)->days()`, the same request → 401, with `remember_token` cycled and `remember_expires_at` null
  - a session created from the recaller is also refused after expiry
  - a suspended account presenting a valid recaller → 403, with the token cycled
  - an ordinary password-Sign-In session (no Remember Me, `remember_expires_at` null) stays authenticated, so the
    remember-expiry check never affects it
  - boundaries: valid at 29 days 23 hours, refused at 30 days + 1 minute
  - an expired recaller sent to `POST /login` does **not** yield 409, and a normal Sign In proceeds
  - after expiry, a new remembered Sign In issues a new token, and the old expired cookie stays invalid
  - a recaller with a null `remember_expires_at` is refused

  (TR-011, FR-058, FR-060)

### Implementation (US5)

- [X] T089 [US5] Create `backend/app/Http/Requests/Auth/LoginRequest.php` per data-model.md `LoginInput.email` (trimmed and lowercased in `prepareForValidation`), `LoginInput.password` (never trimmed, max 1,024), and `LoginInput.remember` (boolean) (R16, FR-054)
- [X] T090 [US5] Create `backend/app/Http/Controllers/Api/V1/Auth/LoginController.php` (R19, R20, R21):
  1. Check the failure limiter on `sha1(email)|ip` (429 with `Retry-After`).
  2. `Auth::guard('web')->validate()`. On failure: hit the limiter and return 401 with the generic message.
  3. Take the last-attempted user. If it is not active → 403.
  4. Remember preparation per data-model.md `User.remember_token` and `User.remember_expires_at`: issue a new token and expiry only if absent or expired.
  5. `Auth::login($user, $remember)`, then `regenerate()`, then `clear` the limiter.
  6. Return 200.

  Register `POST login` with `throttle:login` and `guest.api` in `backend/routes/api.php` (FR-055, FR-056, FR-057)
- [X] T091 [US5] Create `backend/app/Auth/RememberAwareUserProvider.php` (extends `EloquentUserProvider`). `retrieveByToken()` returns the parent result only when data-model.md `User.remember_expires_at` is non-null and in the future. Register it with `Auth::provider('remember-aware', ...)` in `AppServiceProvider`, and select it in `config/auth.php` `providers.users.driver` (R19 revision). Also create `backend/app/Http/Middleware/EnsureRememberedLoginIsCurrent.php` (alias `remember.current`), applied **first in the `v1/auth` group** (after `auth.no-store`), acting only when the request has a session. It acts **only on remember-derived sessions**. When `viaRemember()` is true, it copies data-model.md `User.remember_expires_at` into the session as `auth.remembered_until`. When the session holds `auth.remembered_until`, and that value or the current `User.remember_expires_at` is null or past, it:
  - cycles the token and clears the expiry
  - logs out, invalidates the session, and regenerates the CSRF token
  - lets the request continue as a guest: protected routes then answer 401 through `auth:sanctum`, and guest
    routes (login, register) proceed normally instead of returning 409

  Sessions from a password Sign In, which have no `auth.remembered_until`, are never affected (R19, FR-058)
- [X] T092 [US5] Run the isolation checks, then `composer test`. T086–T088 pass, except the `/me`-dependent assertions in T088, which pass after T098. Run `vendor/bin/pint --test`
- [X] T093 [US5] Integrate `frontend/src/components/auth/SignInForm.tsx` with `auth.login()`:
  - send data-model.md `LoginInput.email`, `LoginInput.password`, and `LoginInput.remember` (from data-model.md `SignInValues.remember`)
  - busy label "Signing in…"
  - outcomes for 401, 403, 429, 409, and network per contracts/ui-routes.md
  - show the `AuthState.reason` message (restricted or expired) when present
  - success → `router.replace('/dashboard')`
  - Forgot Password and Google remain placeholders

  (FR-073, FR-076)
- [X] T094 [US5] Verify quickstart G1–G7 and H1–H4 against the running servers, including real cookie flags, CSRF 419 and recovery (FR-068), and the credentialed-CORS allowlist and refusal (FR-069) (TR-015)
  - Result 2026-12-08 (browser harness + HTTP): G1, G2, G3 (incl. recovery after the window), G4, G6, G7, H1, H2, H3 (deleted and stale token), H4 (wording corrected, plan.md D-9), H6 **Pass**. G5 **Not run**: needs an approved targeted update of a fictional row; covered by `RememberMeTest`. Open until G5 is done or waived.
  - Final review 2026-12-08 (owner-authorized): **G5 Pass.** Fictional account `outstanding.mxeq1forfebb.g5@example.com` signed in with Remember Me, and the session cookie was deleted. A single-row update moved `remember_expires_at` 1 minute into the past. Reload went to `/login` with no account data painted; the remember cookie got 401, and the app revoked the credential (bound cleared, token rotated). That revoked state is the normal signed-out state, so the old bound was not written back.

**Checkpoint**: Sign In and Remember Me work and are bounded server-side.

## Phase 11: User Story 6 — Protected dashboard and session (P1)

**Goal**: `/dashboard` shows only the signed-in account's data after backend confirmation, with status enforced on
every request. **Independent Test**: quickstart I1–I9.

### Tests first (US6)

- [X] T095 [P] [US6] Write `backend/tests/Feature/Auth/CurrentUserTest.php`:
  - authenticated → 200 with exactly the `AccountRepresentation` keys (assert the key set)
  - guest → 401 JSON
  - two users: each session returns only its own account
  - no `password`, `remember_token`, `remember_expires_at`, or timestamps in the body
  - `Cache-Control: no-store, private`
  - the 121st request in a minute by one user → 429

  (TR-012, FR-063, FR-066, FR-067, US6-9)
- [X] T096 [P] [US6] Write `backend/tests/Feature/Auth/AccountStatusTest.php`:
  - a signed-in user later set to `suspended` → `/me` 403, the session is then unauthenticated, and `remember_token` is cycled
  - an unknown stored status (for example `"deleted"`) on a signed-in user → 403 (fail closed), with no 500
  - Sign In with the correct password and an unknown status → 403
  - an unverified active user → 200, only the dashboard data, and no other authenticated route exists (cross-reference T054)

  (TR-012, FR-060, FR-079)

### Implementation (US6)

- [X] T097 [US6] Create `backend/app/Http/Middleware/EnsureAccountIsActive.php` (alias `account.active`). For a non-active data-model.md `User.status`, it:
  - cycles the remember token
  - logs out the `web` guard
  - invalidates the session and regenerates the token
  - returns 403 with "This account can't be used right now."

  (R20, FR-060)
- [X] T098 [US6] Create `backend/app/Http/Controllers/Api/V1/Auth/CurrentUserController.php`, returning `{data: UserResource}` with `profile` eager-loaded. Register `GET me` with `auth:sanctum`, `account.active`, and `throttle:auth-me` (`remember.current` already runs first from the group) in `backend/routes/api.php` (contracts/auth-api.md §4)
- [X] T099 [US6] Run the isolation checks, then `composer test`. T088 and T095–T096 pass. Run `vendor/bin/pint --test`
- [X] T100 [P] [US6] Create `frontend/src/app/(dashboard)/layout.tsx`:
  - a skip link
  - a compact top bar: `Logo` → `/`, the first name once authenticated, and a Sign Out slot
  - `<main id="main">`
  - wrapping in `<RequireAuth>`

  It uses the existing tokens and `sky` band (R27, FR-071)
- [X] T101 [P] [US6] Create `frontend/src/app/(dashboard)/dashboard/page.tsx` (`metadata.title = "Dashboard"`, `robots: { index: false }`) and `frontend/src/components/dashboard/DashboardView.tsx`:
  - welcome `h1`
  - a card showing data-model.md `AccountRepresentation.profile.first_name` and `AccountRepresentation.profile.last_name`, `AccountRepresentation.email`, `AccountRepresentation.status` (as "Active"), and `AccountRepresentation.email_verified_at` (as "Not verified" with the note)
  - the development-preview note
  - no fabricated data

  (R27, FR-072, SC-016)
- [X] T102 [US6] Run Impeccable `critique` and `audit` on `/dashboard` (desktop 1440, mobile 375). Use only the commands found free of persistent side effects in T003, and do not run `init`. Apply the justified refinements within scope (FR-072, TR-018, Constitution VI)
  - Result 2026-12-08 (read-only; research.md "Final review findings"):
    - Assessment A: an isolated design review of the source and 1440/375 renders.
    - Assessment B: `impeccable detect --json`, 0 findings, pattern rules only.
    - Not run: snapshot persistence (`.impeccable/`), `context`, the live overlay and URL scans.
    - One clear defect was fixed: long-name overflow (plan.md D-13). The other findings await owner decision.
- [ ] T103 [US6] Verify quickstart I1–I9 (TR-015, TR-018, SC-011, SC-015)
  - Result 2026-12-08: I1, I2, I3, I4, I5 (backend outage simulated by request interception), I8 **Pass**. I9 keyboard **Pass**; screen reader: Manual verification required. I6 **Not run** in two browsers (covered by `CurrentUserTest`). I7 **Not run**: needs an approved targeted `suspended` update; covered by `AccountStatusTest`. Open until I6/I7/I9-SR are done or waived.
  - Final review 2026-12-08 (owner-authorized):
    - **I6 Pass**, in two different browsers (Chrome 158 and Edge 158). Each dashboard showed only its own account, before and after reload. The sessions were distinct, and the two browsers signed out independently.
    - **I7 Pass.** A single-row update set fictional account `…i7@example.com` to `suspended`. Reload went to `/login` with "This account can't be used right now." and no account data painted, and the remembered sign-in was revoked. The status was then restored to `active`, and the old remember cookie still got 401.
    - New I10, I11 and J6 **Pass**.
    - Still open: the I9 screen-reader pass only (manual).
  - 2026-12-09: I9 screen reader still outstanding. Verification deferred to before public release (D-CLOSE.2; closure.md PR-4). Not passed.

**Checkpoint**: registration (US4) and Sign In (US5) land on a real, protected dashboard.

## Phase 12: User Story 7 — Sign out securely (P2)

**Goal**: Sign Out ends the server session, revokes Remember Me, and leaves nothing visible via Back. **Independent
Test**: quickstart J1–J4.

### Tests first (US7)

- [X] T104 [P] [US7] Write `backend/tests/Feature/Auth/LogoutTest.php`:
  - authenticated → 200 with the message
  - afterwards `/me` → 401
  - the CSRF token changed (session `_token` differs)
  - `remember_token` changed and data-model.md `User.remember_expires_at` null
  - a `remember_web_*` cookie is expired in the response
  - guest → 401
  - the 11th logout in a minute by one user → 429

  (TR-012, FR-061, FR-067)
- [X] T105 [P] [US7] Write `backend/tests/Feature/Auth/SessionStoreTest.php`, with `config(['session.driver' => 'database'])`:
  - sign in → the session row exists
  - logout → the old session ID's row is gone
  - replaying the old session cookie → 401
  - the login regeneration removed the pre-login session row

  (TR-012, FR-059, FR-061)

### Implementation (US7)

- [X] T106 [US7] Create `backend/app/Http/Controllers/Api/V1/Auth/LogoutController.php`:
  1. Clear `remember_expires_at`.
  2. `Auth::guard('web')->logout()`.
  3. `session()->invalidate()`, then `session()->regenerateToken()`.
  4. Return 200.

  Register `POST logout` with `auth:sanctum`, `account.active`, and `throttle:logout` (`remember.current` runs first from the group) in `backend/routes/api.php` (R18)
  - Superseded 2026-12-08 by T125: `account.active` was removed from `POST logout` (plan.md D-10).
- [X] T107 [US7] Run the isolation checks, then `composer test`. All tests, including T054 `RouteInventoryTest`, now pass. Run `vendor/bin/pint --test`
- [X] T108 [US7] Create `frontend/src/components/dashboard/SignOutButton.tsx`:
  - calls `auth.logout()`, with the busy label "Signing out…"
  - 200 or 401 → state `unauthenticated` → `router.replace('/login')`
  - network or 5xx → an inline error, state kept, retry allowed

  Use it in `frontend/src/app/(dashboard)/layout.tsx` (FR-061, FR-074, FR-080)
- [X] T109 [US7] Verify quickstart J1–J4, including Back after Sign Out and replaying an old cookie (TR-015, SC-011)
  - Result 2026-12-08: J1, J2 (with a real back/forward-cache restore; defect found and fixed, plan.md D-6), J3 (old session and old remember cookie → 401), J4 (outage simulated by request interception) **Pass**.

## Phase 13: User Story 8 — Account-aware navigation (P3)

**Goal**: the header reflects the signed-in state without a redesign. **Independent Test**: US8 scenarios 1–3.

- [X] T110 [US8] Update `frontend/src/components/SiteHeader.tsx`. When data-model.md `AuthState.status` is `authenticated`, replace the Sign In and Sign Up pair (desktop pill pair and mobile menu) with "Dashboard" (`/dashboard`, `.btn-primary`) and `SignOutButton` (`.btn-secondary`). Every other state shows the Increment 1 links. There are no other changes (FR-075)
- [X] T111 [US8] Verify US8 scenarios 1–3 and quickstart J5 at 375 and 1440. Compare the header with the Increment 1 baseline in the signed-out state, which must be identical (TR-016, SC-015)

## Phase 14: Increment 2 verification, security review, and reporting

- [X] T112 🔒 OD-5 (approved): adapt the Increment 1 CDP harness into `frontend/scripts/verify-auth.mjs`. Requirements:
  - no dependencies
  - configurable base URL, API URL, and browser path (arguments or environment); no machine paths
  - a temporary profile created under the OS temp directory and deleted on exit
  - nonzero exit on any failed required check
  - never prints passwords or cookie values
  - unique fictional accounts per run
  - no database cleanup

  Its checks:
  - replace the Increment 1 "no network" and "not available" assertions with Increment 2 expectations
  - add F1–F4, F8, G1–G4, G7, H3, I1–I5, J1–J3, and K1–K4
  - fictional per-run accounts

  It must pass `npm run lint`, and is not added to `package.json` (R29)
- [X] T113 Run the harness against `npm run build` + `npm run start` and `php artisan serve` (local). Record the Increment 2 result as a **new** baseline, separately from the historical 70/70 (TR-015, TR-016)
  - Result 2026-12-08: **110/110** (run `mxe5k4s6a98f`), recorded as the new Increment 2 baseline in the verification record below.
- [X] T114 Verify quickstart K1–K4 (privacy and regression). K5 (password manager) is Manual verification required unless performed by the developer (TR-015, TR-016, TR-019, SC-012)
  - Result 2026-12-08: K1, K2, K3 (Increment 1 checks re-run with updated expectations), K4 **Pass**. K5: Manual verification required.
- [X] T115 🔒 Verify quickstart L1–L3 (MySQL-specific, non-destructive). Targeted updates of fictional rows, such as G5 and I7, need explicit approval (TR-020)
- [X] T116 Responsive and accessibility pass for `/dashboard`, `/signup`, and `/login`:
  - screenshots at 320, 375, 768, 1024, 1280, and 1440, plus 200% zoom, with an overflow check
  - automated focus order
  - contrast of the new dashboard text
  - announcements of busy and error states (`role="status"`, `aria-busy`)

  The screen-reader pass is Manual verification required (TR-018, SC-015)
- [X] T117 Full backend validation in `backend/`:
  - the isolation checks, then `composer test` (all pass)
  - `vendor/bin/pint --test`
  - `composer validate`, `composer check-platform-reqs`, and `composer audit`

  Report each result (TR-013, TR-017, SC-009)
- [X] T118 Full frontend validation in `frontend/`: `npm run lint`, `npx tsc --noEmit`, `npm run build`, and the production dependency audit `npm audit --omit=dev`. The build lists `/dashboard` and every Increment 1 route (TR-017)
  - Result 2026-12-08: lint, `tsc`, build, and `npm audit --omit=dev` (0 vulnerabilities) **Pass**.
- [X] T123 Timing evaluation (R32, FR-055): against the running local backend with a fictional account, measure about 20 wrong-password and about 20 unknown-email Sign In requests, staying under the rate limits by spacing requests or using distinct IP-independent keys only where the limiter allows, and never by disabling limits. Report the medians and spread. Do not claim enumeration is eliminated. If verification exceeds the timebox, report it and propose a change for approval, without weakening hashing
  - Result 2026-12-08: 20 + 20 requests, all 401. Medians: wrong password 828 ms, unknown email 833 ms (difference −4.8 ms); spread dominated by `artisan serve`. Enumeration is **not** claimed to be eliminated. Details in research.md "R32 timing evaluation". No change proposed.
- [X] T119 Security review of the complete diff (Constitution IV). Search for:
  - secrets, `dd(`, `dump(`, `Log::` with request data, and `console.` in `frontend/src`
  - `localStorage`, `sessionStorage`, `validateCsrfTokens(except` (FR-068), `'*'` in `config/cors.php` (FR-069), `HasApiTokens`, and extra routes
  - any new table, column, or field beyond data-model.md, such as roles, learner or Coach profiles, date of birth, or mobile number (FR-045)

  Confirm `$fillable` and `$hidden`. Confirm no `.env` file is tracked (`git ls-files | Select-String '\.env'` shows only the `.env.example` files). Any critical finding blocks acceptance (SC-009)
- [X] T120 Update the documentation:
  - record [Verify] outcomes and any deviations in `specs/001-account-foundation/research.md` and `plan.md`
  - record the SC-009–SC-016 status in an "Increment 2 verification record" in this file
  - carry forward the pending manual items: T020/A18, T034/D4, forced colours, SC-006, SC-008, K5, SC-010 (manual timing, unless performed), and the CEO/PM review

  (Definition of Done 8–9)
- [X] T121 Final review: *(Closed 2026-12-09 with the project owner's explicit approval (D-CLOSE.4), based on the
  consolidated Feature 001 closure review and the existing Increment 2 verification evidence; see closure.md.)*
  - `git diff --check`; check untracked files separately
  - review the complete diff against Increment 2 scope (no out-of-scope endpoints, tables, or UI)
  - report any `frontend/AGENTS.md` change rather than reverting it
  - confirm nothing is staged
  - produce the structured completion report (CLAUDE.md §9), with Passed / Failed / Not run / Manual verification required and the final `git status`

  Do not commit without approval

## Increment 2 verification record (2026-12-08)

Environment: Windows 11, PHP 8.3.30, Laravel 13.44.1, Sanctum 4.5.0, MySQL 8.4.3 (`brightpath_dev`), Node 24.14.0,
Next.js 16.4.6, Chrome (headless). Servers: `php artisan serve` (127.0.0.1:8000) and `npm run start -- -H localhost`
on a fresh production build.

### Automated results

| Check | Result |
|---|---|
| Backend tests (isolation checks first; `php artisan test`) | **Passed**: 90 tests, 755 assertions |
| `vendor/bin/pint --test` | **Passed** |
| `composer validate`, `check-platform-reqs`, `audit` | **Passed**, no advisories |
| `php artisan migrate:status` | **Passed**: 7 migrations ran (the 4 Increment 2 migrations in batch 2) |
| Routes (`route:list --path=api`, `--path=sanctum`) | **Passed**: exactly the 5 approved routes |
| Frontend `npm run lint`, `npx tsc --noEmit`, `npm run build`, `npm audit --omit=dev` | **Passed**; the build lists `/dashboard` and every Increment 1 route; 0 vulnerabilities |
| Browser and HTTP harness `frontend/scripts/verify-auth.mjs` | **Passed: 110/110** (run `mxe5k4s6a98f`). This is the **new Increment 2 baseline**. The historical Increment 1 result (70/70) is kept separately and is not evidence for Increment 2. |

Harness stability. The development runs exposed two problems, both resolved:

- **J2: a real defect.** A back/forward-cache restore showed account data after Sign Out. Fixed in `AuthProvider`
  (plan.md D-6).
- **G6: a test-isolation race.** A late response restored a deleted cookie. Fixed in the harness.

With the final code, runs 11, 12, and 15 passed 110/110. Run 13 failed one check (A16): its page-target count
included background workers. The check now counts only pages.

### Success criteria

| SC | Status | Evidence |
|---|---|---|
| SC-009 | **Passed** | 90/90 PHPUnit (TR-010 to TR-012). No open critical security defect: J2 was found, fixed, and re-verified. |
| SC-010 | **Manual verification required** | Manual timing by a first-time user |
| SC-011 | **Passed** | I1 (reload restores), G6, J1–J3 (Back with a real bfcache restore, old session and remember cookies → 401) |
| SC-012 | **Passed** | K1 (marker found 0 times in URLs, Web Storage, IndexedDB, cookies, and console); K2 (log: 0 passwords, hashes, cookies, or markers); `/me` returns only the documented fields |
| SC-013 | **Passed** | Exactly 5 endpoints (route list, `RouteInventoryTest`, harness); contract tests |
| SC-014 | **Passed** | PHPUnit covers every limiter (login IP and per-email failures, register, `/me`, logout, CSRF cookie) and recovery after the window; harness G3 and G3b against the real server |
| SC-015 | **Passed (automated)**; screen reader **Manual verification required** | Keyboard order and visible focus; no overflow at 320–1440 and 200% zoom; computed text contrast ≥ 4.77:1; Increment 1 regression checks re-run and passing |
| SC-016 | **Manual verification required** | CEO/PM demonstration |

### Other recorded outcomes

- **L2**: `josé.demo+…@example.com` was **accepted as a distinct account** (201). `email:rfc` accepts the UTF-8 local
  part. It is never treated as a duplicate of `jose.demo+…`. A different-case duplicate gets 422 with the OD-3
  message.
- **T123 timing**: see research.md, "R32 timing evaluation". No enumeration-elimination claim is made.
- **Data footprint**: verification created 51 fictional users in `brightpath_dev`, all `@example.com` and all
  `active`, each with a profile, plus expired guest session rows. Nothing was deleted or edited.
- **Not run** (each covered by PHPUnit; browser confirmation is pending or needs approval):
  - F9: a local `.env` flag change and restart
  - F10: stopping the backend during Sign Up
  - G5 and I7: targeted fictional-row updates that need approval
  - I6: two browsers
  - T102: Impeccable critique and audit

### Carried-forward manual items (never auto-closed)

T020/A18, T034/D4, forced colours, SC-006, SC-008, K5 (password manager), SC-010, the screen-reader pass (I9, T116),
the CEO/PM review (SC-016), and the Not run items above.

## Final verification review (2026-12-08)

A targeted review and remediation, directed by the owner after personal acceptance testing. It is not a new
feature. The results above are kept as the historical record: 90 tests / 755 assertions, and harness 110/110 run
`mxe5k4s6a98f`.

### Project-owner personal acceptance (as reported by the owner, 2026-12-08)

**21 of 21 checks passed.**

| Area | Result | Checks |
|---|---|---|
| Registration | 6/6 | Homepage loads; Sign Up keeps the approved design; passwords under 12 characters rejected; mismatched passwords rejected; valid registration creates an account; automatic redirect to the dashboard |
| Learner dashboard | 5/5 | Presentable design; actual first and last name; actual email; accurate account and verification status; refresh keeps the user signed in |
| Sign In and Sign Out | 6/6 | Sign Out goes to Sign In; Back reveals no private data; guest `/dashboard` goes to Sign In; incorrect credentials show an appropriate error; correct credentials restore access; header shows the signed-in state |
| Design and usability | 4/4 | Clear loading states; understandable validation messages; responsive mobile layout; no unexpected browser errors |

These are the owner's personal acceptance results. They do **not** complete the screen-reader, password-manager,
forced-colours, first-time-user timing (SC-010) or CEO/PM (SC-016) checks, and do not close T121.

### Review tasks

- [X] T124 Suspended account on guest-only endpoints (FR-060, FR-064; plan.md D-10)
  - Regression tests were written first and failed against the unchanged code (409).
  - `EnsureGuest` now ends a non-active account's session and remembered sign-in, then continues as a guest.
  - Tests: `AccountStatusTest`, 4 new.
- [X] T125 Sign Out needs only an authenticated session (FR-061; D-10)
  - `account.active` was removed from `POST /logout`; restricted accounts get 200 with full revocation.
  - The frontend clears state only on 200 or 401 (D-7 revised).
  - Tests: `AccountStatusTest` (1 changed) and `RouteInventoryTest` (1 new).
- [X] T126 Sign In and Sign Up 409 handling navigates only after a confirmed session (D-11)
- [X] T127 Remember Me review (research.md "Final review findings")
  - `RememberMeTest`, 3 new: old cookie after Sign Out; reactivation after suspension; Sign Out on another device.
  - All three passed before any change. No defect.
- [X] T128 Test log isolation (D-12)
  - `phpunit.xml` `LOG_CHANNEL='null'`.
  - `ApiResponseSafetyTest` (1 new) checks that no password prefix reaches log events and that the development log is untouched.
  - The existing development log (14 entries) holds no password, hash or cookie name.
- [X] T129 Blocklist re-verification. The source was re-downloaded at the pinned commit; its hash, size and licence matched, and re-filtering reproduced the file byte for byte. README updated.
- [X] T130 Impeccable critique and audit, read-only (T102). Clear defect fixed: long-name overflow (D-13). Other findings await owner decision.
- [X] T131 Outstanding browser scenarios with dedicated fictional accounts `outstanding.<run>.<tag>@example.com`, single-row updates, all restored
  - F9, F10, G5, I6, I7 **Pass**. New I10, I11 and J6 **Pass** (quickstart).
  - Chrome 158; Edge 158 for I6.
- [X] T132 Final verification re-run (below)

### Final results (2026-12-08)

| Check | Result |
|---|---|
| DB isolation checks (Config/Routes NOT CACHED, no `DB_*` or `LOG_*` variables, no `.env.testing`) | **Passed** |
| `php artisan test` | **Passed: 99 tests, 797 assertions**. The development log size was unchanged by the run. |
| `vendor/bin/pint --test`; `composer validate`, `check-platform-reqs`, `audit`; `migrate:status` (7 ran) | **Passed** |
| Frontend `npm run lint`, `npx tsc --noEmit`, `npm run build`, `npm audit --omit=dev` | **Passed** (0 vulnerabilities) |
| Browser harness `verify-auth.mjs` | **Passed: 110/110**, run 16 `mxepnzge65f5` (after the auth fixes) and run 17 `mxeq94846121` (final build) |
| Outstanding scenarios (scratch script, not committed) | **Passed: 8/8** main (`mxeq1forfebb`), **1/1** F9 (`mxeq3hhre4cb`), **3/3** long name after the fix (`mxeq86gb7806`). Before the fix, 1/3 (`mxeq5v29c080`). |
| `git diff --check`; untracked whitespace; nothing staged; env files ignored; secrets scan | **Passed** |

Data footprint: 6 more fictional accounts (`outstanding.*@example.com`) plus 2 harness runs (about 8 accounts
each). All are active, with no live remembered sign-in. Nothing was deleted. `backend/.env` was changed only
temporarily for F9 and restored byte-identical.

### Still open (never auto-closed)

*2026-12-09: kept as history. These items are now tracked in closure.md, "Pre-release verification checklist"; T121
is closed (D-CLOSE.4).*

- T103: the screen-reader pass (I9).
- T020/A18, T034/D4, K5 (password manager), forced colours, SC-006, SC-008, SC-010 (first-time-user timing).
- SC-016: the CEO/PM demonstration and review.
- T121: final review, awaiting the owner's review of this report.

## Increment 2 Dependencies & Execution Order

- **T040 (PC-1) blocks everything.** T041 next. T042 (baseline) runs before any change.
- **Setup**: T043 → T044 → T045/T046/T047 [P]. T048 [P] is independent. T049 is needed before running the servers.
  T050 is needed before T080. T051 runs after T045 and T047.
- **Foundational**: tests T052–T055 [P] first. Then T056 → T057 → T122 → T067 (migrate). T058 → T059 → T060/T061. T062
  → T063 → T064. T065 and T066. T068 runs after the backend items.
  - The frontend chain T069 → T070 → T071 → T072 can run in parallel with the backend chain. T073 and T074 are
    [P]. T075 is last.
- **US4**: T076–T079 [P], then T080 → T081 → T082 → T083. Then T084 (needs T072–T074), then T085 (needs T067, T049,
  and the US6 dashboard for full verification; otherwise it verifies the redirect target only).
- **US5**: tests T086–T088 [P], then T089 → T090 → T091 → T092. Then T093 and T094. T088 is fully green after T098.
- **US6**: T095–T096 [P], then T097 → T098 → T099. T100 and T101 [P], then T102 and T103.
- **US7**: T104–T105 [P], then T106 → T107. Then T108 (needs T100), then T109.
- **US8**: T110 needs T108, then T111.
- **Phase 14**: T112 → T113. T114–T116 and T123 (timing, needs T090 and a running backend) run after all stories.
  T117 and T118, then T119 → T120 → T121.

### Story dependencies

US4 and US5 depend only on the foundational phase. US6's dashboard is the landing target for both, so the
recommended order is US4 → US6 → US5 → US7 → US8, letting the demo show register → dashboard first. US7 needs US5
or US4 for a session. US8 needs US7's `SignOutButton`.

## Increment 2 Parallel Examples

```text
Foundational tests:  T052 PasswordHashingTest | T053 AccountStatusEnumTest | T054 RouteInventoryTest | T055 ApiResponseSafetyTest
Frontend foundation (alongside backend migrations): T069 api.ts → T070 AuthProvider → T071 guards ; T073 useAuthForm | T074 validation
US4 tests:           T076 NotCommonPasswordTest | T077 RegistrationTest | T078 PasswordPolicyTest | T079 RegistrationAvailabilityTest
US5 tests:           T086 LoginTest | T087 LoginRateLimitTest | T088 RememberMeTest
US6 UI:              T100 (dashboard)/layout | T101 dashboard page + DashboardView
US7 tests:           T104 LogoutTest | T105 SessionStoreTest
```

## Increment 2 Implementation Strategy

1. **Gates**: T040–T041. Nothing starts without PC-1.
2. **Foundation**: install, configure, migrate, security middleware, and the API client and context.
3. **Demo MVP**: US4 (register) + US6 (dashboard). Verify F and I.
4. **Complete the session lifecycle**: US5 (Sign In and Remember Me), then US7 (Sign Out). Verify G, H, and J.
5. **Polish**: US8 header. Then Phase 14 verification, the security review, and the report.

## Increment 2 Notes

- Increment 2 is approved to change `backend/` and `frontend/` only within these tasks. Package installation,
  migrations, local `.env` edits, third-party data acquisition, and committing the harness are each gated (🔒).
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, or `db:seed`
  against `brightpath_dev` without explicit approval.
- Never display secret values. Check `.env` keys by name only.
- Leave any verification task unchecked if any part of it was not performed, and report it as "Manual verification
  required".
- Do not stage, commit, push, or merge without explicit developer approval.

---

# Increment 3 Tasks — Personal Profile Management

**Input**: spec.md "Increment 3" (US9, US10; FR-082 to FR-095; TR-021 to TR-024), plan.md "Implementation Plan —
Increment 3", data-model.md "Increment 3 Data Model", contracts/profile-api.md, contracts/ui-routes.md "Increment 3",
quickstart.md section M, research.md R40 to R45.

**Tests**: mandatory (Constitution Principle V, TR-021 to TR-024). PHPUnit tasks precede the code they cover.
**Story labels**: US9 = view own profile, US10 = edit and clear own profile. **P1** (photo FR-094, location FR-095)
is **deferred**; no tasks are generated for it.

## Phase 15: Increment 3 setup

- [X] T133 Preflight: record branch, HEAD, working tree, remote sync, `.specify/feature.json`, `SPECIFY_*` variables, the actual `user_profiles` schema and row counts, and the open Increment 2 items (T103, T121, the research.md T102 P2/P3 findings, US7 scenario 5 has no dedicated quickstart check)
- [X] T134 Run the database isolation checks (Config NOT CACHED, no `DB_*` variables, no `.env.testing`) and the unchanged backend suite in `backend/` as the Increment 3 baseline

## Phase 16: Increment 3 foundational

- [X] T135 [P] Create `backend/database/migrations/2026_12_08_100000_add_personal_fields_to_user_profiles_table.php` adding data-model.md `UserProfile.middle_name`, `UserProfile.suffix`, `UserProfile.display_name`, `UserProfile.bio` and `UserProfile.mobile_number` as nullable columns (no index, not unique); `down()` drops exactly these columns
- [X] T136 [P] Add the five fields to the fillable list in `backend/app/Models/UserProfile.php` (data-model.md "Increment 3", mass assignment)
- [X] T137 [P] Add `PATCH` to `allowed_methods` in `backend/config/cors.php` (plan.md "Backend Design (Increment 3)")
- [X] T138 🔒 (authorized by the brief) Verify the `brightpath_dev` connection and row counts, review the T135 operations with `php artisan migrate --pretend`, run `php artisan migrate` (additive only), then confirm `migrate:status`, `db:table user_profiles`, and unchanged user and profile counts

## Phase 17: User Story 9 — View my personal profile (P1) 🎯 Increment 3 MVP

**Independent test**: sign in, open `/dashboard/profile`, compare with the database row (quickstart M1–M3).

### Tests first (US9)

- [X] T139 [P] [US9] Write `backend/tests/Feature/Profile/ProfileTest.php` retrieval tests: exact contracts/profile-api.md shape for the session user; guest 401; suspended 403 with the session ended; `?user_id=` of another user still returns the own profile; `no-store, private`; no `password`, `remember_token`, `remember_expires_at`, `updated_at` or IDs in the body; bearer token 401; the 121st read in a minute → 429
- [X] T140 [P] [US9] Extend `backend/tests/Feature/Auth/RouteInventoryTest.php`: the inventory includes `GET|PATCH api/v1/profile`; the middleware-order test covers both profile routes; both profile routes require `account.active`

### Implementation (US9)

- [X] T141 [US9] Create `backend/app/Http/Resources/ProfileResource.php` per data-model.md `ProfileRepresentation`
- [X] T142 [US9] Create `backend/app/Http/Controllers/Api/V1/ProfileController.php` (`show`; 404 when no profile row), add the `v1/profile` route group to `backend/routes/api.php`, and add the `profile-read` (120/min) and `profile-update` (20/min) per-user limiters to `backend/app/Providers/AppServiceProvider.php`
- [X] T143 [P] [US9] Extend `frontend/src/lib/api.ts`: `PATCH` with JSON body, `X-XSRF-TOKEN` and the single 419 retry; `Profile` types per data-model.md `ProfileRepresentation`; `profileApi.get` and `profileApi.update`
- [X] T144 [P] [US9] Add the Dashboard / My Profile navigation row with `aria-current` to `frontend/src/components/dashboard/DashboardShell.tsx` (contracts/ui-routes.md "Increment 3")
- [X] T145 [US9] Create `frontend/src/components/profile/ProfileView.tsx` (loading, error with Try again, view mode with initials avatar, Personal information, Account information; GET sequence guard; 401/403 → `auth.refresh()`) and `frontend/src/app/(dashboard)/dashboard/profile/page.tsx` (`title: "My Profile"`, noindex)
- [X] T146 [P] [US9] Update `frontend/src/components/dashboard/DashboardView.tsx`: the preview note no longer says profile editing is unavailable; add a link to My Profile

## Phase 18: User Story 10 — Edit and clear my personal information (P1)

**Independent test**: edit, save, refresh, clear, invalid input, Cancel (quickstart M4–M10, M13).

### Tests first (US10)

- [X] T147 [P] [US10] Add update tests to `backend/tests/Feature/Profile/ProfileTest.php`: success with database persistence; partial update keeps other fields; first/last name required when sent; length limits and unsupported characters for data-model.md `UserProfile.middle_name`, `UserProfile.suffix`, `UserProfile.display_name`, `UserProfile.bio`; clearing with `null`, `""` and whitespace → `NULL`; Unicode names stored unchanged; data-model.md `UserProfile.mobile_number` normalization (`0917 123 4567`, `639…`, `+639…`) and rejection (`12345`, landline, letters); bio CRLF → LF and the 500 code-point boundary; `email`, `password`, `status`, `email_verified_at`, `user_id`, `id`, `created_at` and an unknown key → 422 with nothing saved; another user's profile never changes; the 21st update in a minute → 429
- [X] T148 [P] [US10] Write `backend/tests/Feature/Profile/ProfileCsrfTest.php` (environment `local`, like `CsrfProtectionTest`): `PATCH` without a token → 419 with no-store and nothing saved; with the token from the CSRF cookie → 200

### Implementation (US10)

- [X] T149 [US10] Create `backend/app/Http/Requests/Profile/UpdateProfileRequest.php` per data-model.md `ProfileUpdateInput` and the `UserProfile` field rules (`UserProfile.first_name`, `UserProfile.last_name`, `UserProfile.middle_name`, `UserProfile.suffix`, `UserProfile.display_name`, `UserProfile.bio`, `UserProfile.mobile_number`), with the non-permitted-key `after` hook and contracts/profile-api.md messages
- [X] T150 [US10] Add `update` to `backend/app/Http/Controllers/Api/V1/ProfileController.php` (validated data only, session user's profile only, 200 `{message, data}`)
- [X] T151 [US10] Run the isolation checks, `php artisan test` (all T139, T140, T147, T148 and every Increment 2 test pass) and `vendor/bin/pint --test` in `backend/`
- [X] T152 [P] [US10] Add `applyProfile` and the write-version guard on `refresh()` to `frontend/src/components/auth/AuthProvider.tsx` (research.md R43)
- [X] T153 [P] [US10] Allow `type="tel"` in `frontend/src/components/auth/AuthField.tsx`, export `FieldError`, widen the field ref type in `frontend/src/components/auth/useAuthForm.ts` to `HTMLElement`, and create `frontend/src/components/profile/validation.ts` mirroring data-model.md `UserProfile` limits (UX aid only)
- [X] T154 [US10] Create `frontend/src/components/profile/ProfileForm.tsx` (fields, bio textarea with count, Save changes / Cancel, outcomes per contracts/ui-routes.md "Increment 3") and wire edit mode, success message and focus return into `ProfileView.tsx`

## Phase 19: Increment 3 verification and reporting

- [X] T155 Full backend validation in `backend/`: isolation checks, `php artisan test`, `vendor/bin/pint --test`, `composer validate`, `composer check-platform-reqs`, `composer audit`, `php artisan migrate:status`, `php artisan route:list --path=api`
- [X] T156 Frontend validation in `frontend/`: `npm run lint`, `npx tsc --noEmit`, `npm run build` (lists `/dashboard/profile`)
- [X] T157 Re-run `frontend/scripts/verify-auth.mjs` against a production build and `php artisan serve` as the authentication regression (TR-023)
- [X] T158 Verify quickstart M1–M13 in a real browser with a dedicated fictional account (scratchpad CDP script, not committed) (TR-024, SC-017)
- [X] T159 Responsive and accessibility pass for `/dashboard/profile` at 320, 375 and 1440 px: no overflow, keyboard order, visible focus, labels and error associations; screen reader is Manual verification required (SC-020)
- [X] T160 Security review of the Increment 3 diff: response fields, owner derivation, protected keys, CSRF, no-store, Web Storage, secrets, `git diff --check` (SC-019)
- [X] T161 Record the Increment 3 verification results in this file and report; do not stage or commit

### Deferred P1 (no tasks until approved for a later increment)

- FR-094 profile photo (private storage, ownership-checked retrieval, upload validation). Initials avatar only.
- FR-095 province and city/municipality (needs a licensed structured dataset).

## Increment 3 verification record (2026-12-08)

Environment as in Increment 2 (PHP 8.3, Laravel 13, MySQL 8.4 `brightpath_dev`, Node 24, Next.js 16, Chrome headless).
Servers: `php artisan serve` (127.0.0.1:8000) and `npm run start -- -H localhost` on a fresh production build.

| Check | Result |
|---|---|
| Preflight (T133) | Branch `001-account-foundation`, HEAD `2ec27f8`, clean tree, 1 commit ahead of `origin` (Increment 2 not pushed), `feature.json` correct, no `SPECIFY_*` |
| Baseline (T134) | **Passed**: 99 tests, 797 assertions (isolation checks first) |
| Test-first (T139, T140, T147, T148) | New and extended tests failed before implementation (404 / route missing) |
| Migration (T138) | `--pretend` reviewed (5 × `ADD COLUMN … NULL`), run as batch 3; 11 columns; 66 users / 66 profiles unchanged |
| `php artisan test` (T151, T155) | **Passed: 125 tests, 1,147 assertions** (26 new). `RegistrationTest` schema inventory updated to the 5 approved columns and now also asserts they stay `NULL` after registration |
| `vendor/bin/pint --test`, `composer validate`, `check-platform-reqs`, `audit` | **Passed**, no advisories |
| `route:list --path=api` | **Passed**: exactly 6 routes (the 4 auth routes + `GET`/`PATCH api/v1/profile`) |
| Frontend `npm run lint`, `npx tsc --noEmit`, `npm run build` (T156) | **Passed**; the build lists `/dashboard/profile` |
| Harness `verify-auth.mjs` (T157) | Run `mxesa56oeb11`: **108/110** (I2 and G6, guest redirect `/dashboard` → `/login`; details lost to output truncation). Re-run `mxesi1u68c31` on identical code: **Passed 110/110**. Cause of the first-run failures not established |
| Profile journey, quickstart M1–M13 (T158; scratch CDP script, not committed) | Run `mxeso01n7c16`: 20/21, the failure was a script selector (header logo text). Re-run `mxespof91ca0` after fixing the selector: **Passed 21/21**. Includes double-activation (1 PATCH), network failure (entries kept, no auto-retry, manual retry 200), Web Storage/IndexedDB empty, Sign Out → API 401 |
| Responsive and accessibility (T159) | **Passed (automated)**: no overflow at 320/375/1440 in view and edit mode; keyboard order and visible focus; one label per field; computed contrast ≥ 4.77:1 incl. dashboard nav. Screen reader: **Manual verification required** |
| Security review (T160) | **Passed**: owner from session only; protected/unknown keys 422; CSRF 419 (PHPUnit, local env); no-store; no credentials or IDs in responses; no Web Storage, logging or secrets in the diff; `git diff --check` clean |
| MySQL persistence | Journey account row confirmed directly (final state after M13: optional fields `NULL`) |

Not automated at the time of this record: the stale-response guard (R43). Verified in the browser at the final
checkpoint below (STALE-1, STALE-2). The UI's handling of a server-side 422 is covered by PHPUnit (rules) and the
shared Increment 2 form code, not by a browser check (the client checks mirror the server, so the UI never reaches it).

Data footprint: 10 more fictional `@example.com` accounts (two harness runs, two journey runs). Nothing deleted.

Deviations: `RegisterRequest::NAME_PATTERN` made public for reuse; `AuthProvider.logout` also increments the write
version (prevents a late session check from restoring a signed-out state); `RegistrationTest` column inventory updated.

### Final checkpoint verification (2026-12-08, owner-directed)

Historical results above are kept unchanged, including the first harness run's **108/110** (`mxesa56oeb11`).
No owner personal-acceptance results for Increment 3 were supplied at this checkpoint.

| Check | Result |
|---|---|
| I2/G6 focused repeats, original `navSample` (scratch script, full diagnostics, cold server first) | Run `mxet6nj5918f`: I2 **7/8**, G6 **5/6**. Run `mxet9er5ffbb`: I2 **14/15**, G6 **10/10**. Every failure: loop exited via its `until` condition in 0.8–1.8 s (timeout 20–25 s), `/me` → 401, the `/login` page loaded and prefetched its links, `pathAtExit` = `/login`, nothing painted, no page errors |
| Root cause | **Harness race, not an application defect.** `navSample` (Increment 2 harness) took its sample, then checked `until`; when the redirect completed between the two evaluations the last sample still read `/dashboard`. The first run's I2/G6 failures match this signature; their own details were not captured, so that attribution is inferred |
| Correction | `frontend/scripts/verify-auth.mjs` `navSample`: when `until` holds, record one more sample of the settled state. A real missing redirect still times out and fails; the "no data painted" assertion still covers every sample |
| I2/G6 repeats with the fix | Run `mxetiluu9efe`: **26/26** (I2 15/15, G6 10/10, no page errors) |
| Full harness with the fix | Run `mxetau606241`: **Passed 110/110** |
| STALE-1 (DevTools response interception; a `/me` response carrying the old name held, profile saved, then released) | **Passed**: held name "Stale"; PATCH 200; header and dashboard greeting stay "Renewed" after release |
| STALE-2 (an authenticated `/me` response held, Sign Out completed, then released) | **Passed**: held 200 with account; stays on `/login` for 3 s after release; no data shown; API `/me` → 401 |
| `npm audit --omit=dev` | **Passed**: 0 vulnerabilities |
| `npm run lint` after the harness change | **Passed** |
| Change set | 21 modified + 11 untracked paths, all Increment 3 scope plus the harness correction; no env files, logs, scratch scripts or credentials; `git diff --check` clean; branch `001-account-foundation`, HEAD `2ec27f8` |
| Database (read-only) | Migration batch 3 additive only; the 66 pre-Increment-3 accounts and profiles intact (names present, `updated_at` unchanged, new columns `NULL`); 79 users / 79 profiles; nothing deleted |

Backend and application code were not changed at this checkpoint, so PHPUnit (125/125) and the build were not re-run.
### Project-owner personal acceptance (as reported by the owner, 2026-12-08)

**22 of 22 checks passed. No defects identified.**

| Area | Result |
|---|---|
| Profile navigation and design | 5/5 |
| Editing and persistence | 8/8 |
| Validation and interaction | 5/5 |
| Responsiveness and authentication | 4/4 |

The owner also reviewed and accepted the final checkpoint verification report, including the `navSample` harness
correction and the stale-response verification (STALE-1, STALE-2), and **approved Increment 3 as a development
checkpoint**. This is not full Feature 001 acceptance and not public-release readiness: the items below remain open.

### Minor UI refinements after the checkpoint (simplified workflow, owner-directed, 2026-12-08)

Presentation only. No backend, API, validation or authentication changes.

1. **My Profile layout**: the page widened from 720px to the dashboard's 960px frame. Personal information
   (≈62%) and Account information (≈38%) sit side by side, top-aligned, from 1024px and stack below it. Field
   pairs First/Last, Middle/Suffix, Display name/Mobile, and Short bio full width, in both view and edit mode.
   Field focus order follows the new visual order. Verified at 320, 375, 768, 1024, 1280, 1440 and 1920px
   (headless browser with stubbed fictional API data): no horizontal overflow, Save, Cancel, validation and
   focus return all passed. Lint, type check and build passed.
   **Owner personal acceptance (as reported by the owner): 7/7 checks passed.** The two-column layout and the
   960px content width were approved.
   *Superseded in part by item 3:* the 960px width approval was replaced by the shell's 1440px content frame.
2. **Workspace background**: the sky band was removed from the signed-in shell. The workspace uses a solid
   `--color-canvas` (#f8f9fc) page background with a white top bar and white cards. The public site and the
   auth pages are unchanged.
   **Owner personal acceptance (as reported by the owner): 5/5 checks passed.**
3. **Workspace shell and profile summary** (contracts/ui-routes.md "Signed-in workspace shell"): full-width 64px
   top bar (logo, search placeholder, Messages and Notifications placeholders, initials avatar menu with name,
   email, My Profile and Sign Out), a 72px icon sidebar from md (link row below md), and a 1440px content frame
   with 16/24/32px padding. Profile summary card above the two columns; the single Edit profile action moved
   there, and the bio row moved from Personal information into the card. Placeholders are `aria-disabled`,
   labelled "coming soon", and make no requests.
   Verification (headless Chrome, production build, fictional stubbed API data): shell checks **36/36** at 320,
   375, 768, 1024, 1280 and 1440px (no horizontal overflow; 64px top bar; logo and avatar at the frame edges;
   one active route; dropdown inside the viewport with a long name and email; Escape, outside click, Tab-out
   and navigation close it; visible focus; Sign Out failure (500) keeps the session and shows the message in the
   panel; Sign Out success goes to /login; placeholders inert with no extra requests; Edit profile focuses First
   name; public / and /login unchanged). Profile regression at seven widths: validation, Cancel focus, Save and
   no overflow passed. Lint, type check and build passed. Owner visual review pending.
   Not done: screen-reader pass; placeholders are not shown below md.
   **Owner personal acceptance (as reported by the owner, 2026-12-09): 16/16 checks passed.** This completes the
   owner visual review noted above; the screen-reader pass remains open.

### Still open (never auto-closed)

*2026-12-09: kept as history. These items are now tracked in closure.md, "Pre-release verification checklist"; T121
is closed (D-CLOSE.4).*

- Increment 3: screen-reader pass for `/dashboard/profile` (Manual verification required). Owner personal acceptance of
  quickstart M: completed 22/22 (above).
- Carried forward from Increment 2: T103 (I9 screen reader), T121 (final review), T020/A18, T034/D4, K5, forced
  colours, SC-006, SC-008, SC-010, SC-016; research.md T102 P2/P3 dashboard findings (owner decision); US7 scenario 5
  has no dedicated quickstart check.
- P1 deferred: FR-094 profile photo, FR-095 location.

## Increment 3 Dependencies & Execution Order

- T133 → T134 → T135/T136/T137 [P] → T138.
- US9: T139/T140 [P] → T141 → T142; T143/T144/T146 [P] → T145.
- US10: T147/T148 [P] → T149 → T150 → T151; T152/T153 [P] → T154 (needs T145).
- Phase 19 after both stories: T155 and T156 → T157 → T158 → T159 → T160 → T161.

## Increment 3 Parallel Examples

```text
Foundational:  T135 migration | T136 model fillable | T137 CORS
US9 tests:     T139 ProfileTest (read) | T140 RouteInventoryTest
US9 frontend:  T143 api.ts | T144 DashboardShell | T146 DashboardView
US10 tests:    T147 ProfileTest (update) | T148 ProfileCsrfTest
US10 frontend: T152 AuthProvider | T153 AuthField/useAuthForm/validation
```

## Increment 3 Implementation Strategy

MVP = US9 (view) on top of the migration; then US10 (edit). Verify backend first (T151), then the browser journey.
If time runs short, stop after T151 with the frontend unstarted rather than shipping an unverified form.

---

# Increment 4 Tasks — Application Home and Coach Discovery Foundation

**Input**: spec.md "Increment 4" (FR-096 to FR-103, TR-025 to TR-027), plan.md "Increment 4",
contracts/ui-routes.md "Increment 4". Frontend only; no backend tasks (FR-103).

## Phase 20: Routes and signed-in destination (US11, D-HOME.1)

- [X] T162 [US11] Add `SIGNED_IN_HOME = "/home"` to `frontend/src/components/auth/guards.tsx` and use it in `RedirectIfAuthenticated`
- [X] T163 [P] [US11] Use `SIGNED_IN_HOME` for every success and reconciliation redirect in `frontend/src/components/auth/SignInForm.tsx` and `frontend/src/components/auth/SignUpForm.tsx`
- [X] T164 [P] [US11] Public header signed-in link → `/home` ("My BrightPath") in `frontend/src/components/SiteHeader.tsx` (desktop and mobile menu)
- [X] T165 [US11] Create `frontend/src/app/(dashboard)/home/page.tsx` and `frontend/src/app/(dashboard)/discover/page.tsx` (metadata, `noindex`)

## Phase 21: Shell navigation (US12, D-HOME.2)

- [X] T166 [US12] Expandable/collapsible sidebar, new nav items and placeholders, mobile link row in `frontend/src/components/dashboard/DashboardShell.tsx`; new icons in `frontend/src/components/dashboard/icons.tsx`
- [X] T167 [US12] Add Dashboard and Account Settings (inert, Coming soon) to `frontend/src/components/dashboard/AccountMenu.tsx`

## Phase 22: Pages (US11, US12, D-HOME.1, D-HOME.3)

- [X] T168 [US11] Create `frontend/src/components/dashboard/HomeView.tsx` (welcome, banner + Discover CTA, six learning areas, three steps, Become a Coach card)
- [X] T169 [US12] Create `frontend/src/components/dashboard/DiscoverView.tsx` (heading, disabled controls, honest empty state; no requests)

## Phase 23: Verification (TR-025 to TR-027)

- [X] T170 Update `frontend/scripts/verify-auth.mjs` only where the destination changed (Sign In/Up and I3 → `/home`; header link → `/home`; route inventory adds `/home`, `/discover`; guest redirect for both); no weakened assertions (TR-026)
- [X] T171 `npm run lint`, `npx tsc --noEmit`, `npm run build` in `frontend/` (TR-025)
- [X] T172 Headless shell check at 320/375/768/1024/1440 px with stubbed fictional API data, including keyboard order and visible focus (scratchpad, not committed) (TR-027)
- [X] T173 Re-run `verify-auth.mjs` against a production build and the real backend, or record it as pending (TR-026)
- [X] T174 `git diff --check`; record Increment 4 results here; do not stage or commit

## Increment 4 Dependencies

T162 → T163/T164 [P]; T165 → T168/T169; T166 → T167; T170 after T163; T171 after all code; T172, T173 after T171; T174 last.

## Increment 4 verification record (2026-12-09)

Branch `001-account-foundation`, starting HEAD `286ff50`, clean tree. Focused `/speckit-analyze`: 0 critical, 0 high;
C1 (keyboard/focus not explicit in TR-027/T172) corrected before implementation.

| Check | Result |
|---|---|
| `npm run lint` | **Passed** |
| `npx tsc --noEmit` | **Passed** |
| `npm run build` | **Passed** (lists `/home`, `/discover`) |
| T172 headless shell check (scratchpad CDP script, stubbed **fictional** API data, user's running `next dev` server) | **Passed 28/28**: Home first name, CTA → `/discover` (click and keyboard), 6 non-interactive areas, 3 steps, Coming soon card; sidebar 232 ↔ 72px, `aria-expanded`, accessible names and focus tooltips when collapsed, main widens 160px, placeholders inert with no requests; account menu items, Escape + focus return, Dashboard and My Profile navigation; Discover controls disabled, honest empty state, no fabricated data, only `GET /auth/me` requested; mobile row; no horizontal overflow on `/home`, `/discover`, `/dashboard`, `/dashboard/profile` at 320/375/768/1024/1440 (and collapsed); keyboard order and visible focus; Sign Out → `/login`; guests → `/login`. Proves UI behaviour only, not backend integration. |
| T173 `verify-auth.mjs` vs real backend (`php artisan serve`, MySQL) and the user's `next dev` server (port 3000 was in use; production server not run) | **84/87, run incomplete.** Passed against the real backend: I2b (guest `/home`, `/discover` → `/login`), C7 (`/home`, `/discover` 200), F1 (Sign Up → `/home` "Welcome, María José!" → dashboard data), I3 (`/login`, `/signup` → `/home`), I4 (header "My BrightPath" + Sign Out), G1 (Sign In → `/home` → dashboard data). Failed: I1b/H6b (two `/me` requests, the first aborted: React Strict Mode double effects under `next dev`; production builds passed previously, needs a production-build re-run). HARNESS ERROR at J1: the harness clicks a visible header "Sign Out" on `/dashboard`, which moved into the avatar menu in `286ff50` (pre-existing, not caused by this increment); every check after J1 did not run. |
| `git diff --check` | **Passed** (untracked new files checked separately: no trailing whitespace) |

*Status at the time (superseded by the final regression below):* T173 full real-backend run against a production build
pending (needed port 3000 free and a harness fix for the pre-existing J1 Sign Out step).

### Increment 4 final regression (2026-12-09, owner-authorized)

The owner approved the Increment 4 implementation decisions and authorized the harness corrections, the production-build
regression, and stopping the owner's `next dev` server (pid 22360) to free port 3000. Environment: `next build` +
`next start -H 127.0.0.1 -p 3000`; `php artisan serve` on 127.0.0.1:8000 with the MySQL development database; both
reached as `localhost`. Fictional `example.com` accounts only; no rows deleted, no reset, no schema change.

**Harness corrections** (`frontend/scripts/verify-auth.mjs`; only steps made outdated by the approved shell and
Increment 4; no authentication, privacy, session, CSRF, rate-limit or cookie-replay assertion weakened):
`accountMenu()` helper (opens the avatar menu, then clicks Dashboard / My Profile / Sign Out) used by J1, J4 and the
rate-limit section's sign-outs; T116/I8 checks the avatar and the opened menu's Sign Out inside the viewport (was a
visible header Sign Out); T116/I9 keyboard order now skip → logo → account menu, then Enter → Dashboard → My Profile →
Account Settings → Sign Out with visible focus and Escape focus return; new N1 (menu contents; Dashboard and My Profile
load real data, `GET /api/v1/profile` 200); I2b adds `/dashboard/profile`; the documented-paths check adds
`/api/v1/profile` (contracts/profile-api.md); `Escape` added to the key helper. J2 and J5 still use the public site
header's visible Sign Out (unchanged).

| Check | Result |
|---|---|
| `verify-auth.mjs`, production build, real backend (run `mxexwnlxc28e`) | **Passed 112/112** |
| I1b / H6b in production | **Passed**: exactly one `/me` per dashboard load; `Cache-Control: no-store, private`. The 84/87 run's two `/me` requests (first aborted) did not occur with the same code in production, consistent with React Strict Mode double effects under `next dev`. |
| Profile journey (quickstart M; scratchpad `profile-journey.mjs` from Increment 3, corrected for the approved layout: name and bio in the summary card, First/Last rows, account-menu navigation, `Workspace` nav label, Sign In → `/home`; tab-order loop stops at the cycle start because placeholders share names) | First run 11/21 (stale assertions); after corrections **20/21**. M12 failed once in the first run (stayed on `/dashboard/profile`, no data shown, API 401; no diagnostics captured) and passed in the next three runs. |
| **M9 (pre-existing defect, open)** | **Failed.** With First name focused and cleared, mouse-down on Save blurs the field, its error appears and Save moves 27px (top 760 → 787) before mouse-up; the click lands on the form, no `submit` fires, so the other errors and first-invalid focus never appear until a second click. Cause: shared `useAuthForm` blur-touched behaviour (also used by Sign In and Sign Up). Not caused by Increment 4; proposed fix (skip blur-touched when focus moves to the submit button) awaits owner approval. |
| Contrast incl. nav (profile journey) | **Failed, then fixed:** Increment 4 sidebar placeholder labels measured 3.56:1. Corrected `text-navy/55` → `/70` (sidebar placeholders) and `/60` → `/70` (Account Settings); re-run min 5.65:1 at 1440, 6.58:1 at 375. |
| After the contrast fix: lint, `tsc --noEmit`, `npm run build` | **Passed** |
| After the contrast fix: `verify-auth.mjs` (run `mxeyf8p491e7`) | **Passed 112/112** |
| After the contrast fix: profile journey | **20/21** (M9 only) |
| After the contrast fix: stubbed shell check (production build) | **Passed 28/28** |

**Not covered by a browser check:** the frontend 409 reconciliation path (Sign In/Up when already signed in elsewhere →
`/home`); the backend 409 behaviour is covered by PHPUnit (`LoginTest`, `RegistrationAvailabilityTest`,
`AccountStatusTest`), not re-run because no backend code changed.

*Status at the time (superseded below):* M9 open; owner personal acceptance not yet supplied.

### Increment 4 owner acceptance, M9 correction and final regression (2026-12-09)

**Owner personal acceptance (as reported by the owner): 18/18 passed.** Authentication and Home 5/5; Sidebar and
navigation 5/5; Discover Coaches 3/3; Account and responsiveness 5/5. Sign Out against the actual backend and mobile
responsiveness were verified personally by the owner. Recorded as reported; not re-performed by Claude.

**M9 root cause.** Shared `useAuthForm` (Sign In, Sign Up, My Profile): pressing Save blurred the edited field, the
blur marked it touched, its error rendered above Save and pushed the button down (27px on My Profile, 14px on Sign In
and Sign Up) before release, so the click ended on the form and no `submit` fired. Mouse and touch were affected; it
reproduced at scroll 0 (scrolled pages hid it through scroll anchoring).

**M9 fix (owner-approved, narrow).** `frontend/src/components/auth/useAuthForm.ts`: when a field loses focus to this
form's own submit button (`relatedTarget`, or the `:active` submit button for browsers that don't focus on click), the
field's message is deferred until that button is clicked, loses focus, or loses the pointer (`click`, `blur`,
`pointerleave`, `pointercancel` listeners on that button only, removed after the first). No timeouts, no synthetic
clicks, no global listeners; validation rules, contracts, visuals and security unchanged. `AuthField` and the profile
`BioField` `onBlur` prop types now pass the focus event. FR-013 still holds: the field is validated, and its message
waits only until the submit (which validates every field) or until focus or the pointer leaves the button.

| Check | Result |
|---|---|
| Focused form checks, before the fix (scratchpad `forms-focused.mjs`, production build, real backend; Sign In, Sign Up, My Profile × mouse, touch, keyboard) | **23/25**: My Profile mouse (shift 27px, 0 submits) and touch failed; Sign In / Sign Up shifted 14px (Sign Up touch lost in a 900px-tall run) |
| Focused form checks, after the fix (run `mxezusx595d2`) | **Passed 25/25**: one activation submits, all errors, focus on first invalid field, no request for invalid data, shift 1–2px (`.btn:active` 1px press); ordinary blur validation; Tab / Shift+Tab; Enter and Space; focusing Save then leaving it (Tab, Shift+Tab, drag-off) still shows the message; valid submits; `aria-describedby`/`aria-invalid` and focus ring intact |
| Profile journey, now `frontend/scripts/verify-profile.mjs` (run `mxezu1m2e3b9`) | **Passed 21/21**. M9 is now the lost-click regression: one press/release at scroll 0 → 1 submit, shift 1px, all errors, focus First name, no PATCH. Not run against the pre-fix build; the pre-fix failure was shown by the focused checks above with the same press method |
| M12 (scratchpad `m12-409.mjs`, 8 repeats per run, two runs) | **16/16 repeats passed** (Sign Out → `/login`; guest `/dashboard/profile` → `/login`, no data; API 401). Not reproduced; see below |
| 409 reconciliation, real backend | **Passed**: Sign In and Sign Up submitted while another tab signed in → 409 → `/me` 200 → `/home` "Welcome, {first name}!"; no new account on Sign Up |
| 409 reconciliation, mocked `/me` (CDP request interception) | **Passed 5/5**: confirmed 200 → `/home`; 401 and network failure → stays on `/login` / `/signup` with the session-ended or connection notice, no Home, no account data. (First run of the mocked `/login` cases failed on a harness assertion that matched the Sign In page's own "Welcome back" heading; corrected) |
| `verify-auth.mjs`, production build, real backend (run `mxezyskpe828`; includes the owner's C7b–C7d Coach-route checks) | **Passed 115/115** |
| `npm run lint`, `npx tsc --noEmit`, `npm run build` | **Passed** |
| `git diff --check` | **Passed** (untracked files checked separately) |

**M12 observation (unresolved, intermittent).** One failure in the first profile-journey run (stayed on
`/dashboard/profile`, no data shown, API 401, no diagnostics captured). Not reproduced in 19 later attempts (3 journey
runs before diagnostics, 16 instrumented repeats); the 21/21 journey run passed it too. Consistent with the guard's
error state when the session check fails at the network level (no redirect, no data), but unconfirmed. No data was
exposed in any run.

**Environment note.** The owner's `next dev` restarted on port 3000 (`::`) during the run; Claude's production server
listened on `127.0.0.1:3000`. Final runs used Chrome's `--host-resolver-rules=MAP localhost 127.0.0.1` in scratch copies
of the harnesses (the only difference) so they reached the production build; the backend still saw origin
`http://localhost:3000`. Fictional `example.com` accounts only; no rows deleted, no reset.

**Still open (at the time):** screen-reader pass for `/home`, `/discover` and `/dashboard/profile`; the M12 observation;
Feature 001 items listed under "Still open (never auto-closed)" above (including T103, T121, T020/A18, T034/D4, K5,
forced colours, SC-006/008/010/016); deferred FR-094/FR-095; CEO/PM review.

## Feature 001 closure (2026-12-09)

The project owner approved closure decisions D-CLOSE.1 to D-CLOSE.8. The consolidated closure record, final requirement
and task totals, known issues (KI-1 to KI-3) and the single pre-release verification checklist are in
[closure.md](closure.md). T121 is closed by owner approval (D-CLOSE.4). T020, T034 and T103 stay open: their remaining
manual verification is deferred to before public release (D-CLOSE.2), not passed.
