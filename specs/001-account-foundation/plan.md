# Implementation Plan: Account Foundation — Increment 1, Frontend Phase (Sign Up and Sign In)

> This document contains two plans. The Increment 1 plan below is historical and implemented (commit `8740d8b`).
> The **Increment 2** plan (functional authentication) starts at the heading "Implementation Plan — Increment 2".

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

---

# Implementation Plan — Increment 2: Functional Authentication

**Branch**: `001-account-foundation` (same feature, no new branch) | **Date**: 2026-12-07 | **Spec**: [spec.md](spec.md)
section "Increment 2 — Functional Authentication" | **Research**: [research.md](research.md) R11–R30

## Summary (Increment 2)

The backend gains:

- Laravel Sanctum in first-party SPA (session cookie) mode
- an account (`users`) and personal profile (`user_profiles`) model
- Argon2id hashing with a reviewed common-password blocklist
- development-only registration
- Sign In with a server-bounded 30-day Remember Me
- account-status enforcement on every authenticated request
- the approved rate limits
- an explicit CORS allowlist
- five versioned JSON endpoints

The frontend gains:

- a native-Fetch API client
- a React Context `AuthProvider` with four states
- client guards (UX only)
- a `(dashboard)` route group with `/dashboard`
- real submission in the existing forms, which keep their approved design
- an auth-aware site header

Every security property is enforced in Laravel and covered by PHPUnit feature tests. Browser-level CSRF, cookie,
and CORS behaviour is verified against the running servers.

## Technical Context (Increment 2)

**Language/Version**:

- Backend: PHP 8.3.30, Laravel 13.44.1
- Frontend: TypeScript 5 (strict), React 19.3.0, Next.js 16.4.6
- Node 24.14.0
- MySQL 8.4.3 (development)

**Primary Dependencies**:

- **New (PC-2)**: `laravel/sanctum` ^4.5 (MIT; supports `illuminate ^13`, PHP ^8.2)
- **Data asset (OD-4)**: a SecLists-derived common-password file, which is not a code dependency
- **Frontend**: no new packages

**Storage**: MySQL `brightpath_dev`:

- `users`: altered
- `user_profiles`: new
- `personal_access_tokens`: new, empty
- `sessions`: existing, used

Tests use SQLite `:memory:`.

**Testing**:

- PHPUnit feature and unit tests, run with `composer test`
- Laravel Pint
- `composer validate`, `audit`, and `check-platform-reqs`
- ESLint, `tsc`, and the Next.js build
- the CDP browser harness (OD-5), quickstart F–L, and manual accessibility and usability checks

No new framework is introduced.

**Target Platform**: local development (`localhost:3000` and `localhost:8000`). Production hosting and HTTPS are
deferred, but the configuration is documented.

**Project Type**: web application (both `frontend/` and `backend/`)

**Performance Goals**:

- Argon2id verification ≤ 150 ms, inside the 200 ms login timebox
- `/me` is a single indexed query plus the profile (eager-loaded)

**Constraints**:

- no tokens in the browser
- no CSRF exemptions
- no wildcard CORS
- no private data in server-rendered HTML
- no automatic retry of uncertain requests
- Increment 1 visual design preserved

**Scale/Scope**:

- 5 endpoints, 3 migrations
- about 20 backend files (models, an enum, a rule, 2 Form Requests, 4 controllers, 4 middleware, a resource,
  config, and routes) and about 15 test classes
- about 8 new frontend files and about 7 modified

## Constitution Check (Increment 2)

*GATE: re-checked after design. Result: **Pass with two recorded justifications** (Complexity Tracking).*

| Principle | Check | Result |
|---|---|---|
| I. SDD | The spec was extended under the same feature. The decisions D-AUTH.1–7 are traced. Open decisions are explicit (OD-1–OD-5) and gate their tasks. `/speckit-analyze` follows `/speckit-tasks`. | Pass |
| II. Architecture | Laravel is authoritative for authentication, authorization, status, and validation. The frontend uses only documented contracts. There is no direct database access. Schema changes go only through migrations. One Laravel app: auth controllers under `Api/V1/Auth`, with no service or repository layers. The API is reusable by future mobile clients (token table present, issuance deferred). | Pass |
| III. Simplicity | One justified dependency (Sanctum, approved in D-AUTH.1). No Breeze or Fortify. Single-action controllers, Form Requests, and a Resource. The custom code is limited to 4 small middleware, 1 validation rule, and the remember-expiry logic. Frontend: native Fetch and Context, no libraries. | Pass, with justification (CT-1) |
| IV. Security and privacy | Covered: Argon2id with no fallback, CSRF, credentialed-CORS allowlist, HTTP-only cookies, session regeneration and invalidation, rate limits, generic errors, no-store headers, protected attributes, status enforcement, a minimal personal data set (names and email only), fictional data only, and PC-1 credential rotation before implementation. Positive and negative tests are planned for every security behaviour. RA 10173: data minimization is applied, and legal compliance is not claimed. Policies on minors and consent (D3.5, Terms, and Privacy) are unresolved. Registration is therefore restricted to local development with fictional data, and production registration stays blocked until those policies are clarified (Principle IV). | Pass, gated on PC-1 |
| V. Testing | TR-010–TR-020 are stated in the spec. Tasks include test-first PHPUnit tasks, isolation checks, browser verification, and the regression re-run. The 419 and CORS limits of PHPUnit are documented, with real-HTTP coverage instead. | Pass |
| VI. UI/UX | The approved auth design is preserved. The dashboard reuses brand tokens and card language. Loading, error, empty, and success states are defined. WCAG 2.2 AA is targeted, not claimed. No fabricated data. | Pass |
| VII. Git | Same feature branch. No staging, committing, pushing, or merging without approval. No history rewriting. | Pass |
| Deferred decisions | Resolved by D-AUTH approval: the authentication package (Sanctum), the database schemas (users and profiles), and the detailed API response conventions (D-AUTH.5). Still deferred: frontend test framework, hosting, CI/CD, and design tokens (no new tokens). | Pass |

## Backend Architecture

```text
Request ─▶ HandleCors (allowlist) ─▶ [api] EnsureFrontendRequestsAreStateful (statefulApi)
          └▶ EncryptCookies · StartSession · ValidateCsrfToken (POST)
       ─▶ group middleware: auth.no-store (Cache-Control: no-store, private) → remember.current
       ─▶ route middleware: throttle:<name> → guest.api   |   auth:sanctum → account.active → throttle:<name>
       ─▶ Form Request (authorize + normalize + validate) ─▶ single-action controller ─▶ UserResource
```

| Route | Middleware (in order) | Handler |
|---|---|---|
| `GET /sanctum/csrf-cookie` | `web`, `throttle:csrf` | Sanctum `CsrfCookieController@show` (re-registered, R21) |
| `POST /api/v1/auth/register` | `auth.no-store`, `remember.current`, `throttle:register`, `guest.api` | `RegisterController` + `RegisterRequest` |
| `POST /api/v1/auth/login` | `auth.no-store`, `remember.current`, `throttle:login`, `guest.api` | `LoginController` + `LoginRequest` |
| `GET /api/v1/auth/me` | `auth.no-store`, `remember.current`, `auth:sanctum`, `account.active`, `throttle:auth-me` | `CurrentUserController` |
| `POST /api/v1/auth/logout` | `auth.no-store`, `remember.current`, `auth:sanctum`, `throttle:logout` (no `account.active` since D-10) | `LogoutController` |

Since D-10 (2026-12-08), `guest.api` answers 409 only for an active account; for a non-active account it ends the
session and remembered sign-in, and the request continues as a guest.

The remembered sign-in restoration path is `RememberAwareUserProvider::retrieveByToken`. It refuses expired or
missing `remember_expires_at` (R19 revision), so expired cookies restore nothing on any route. `remember.current`
runs first in the group, so a session created from a remembered sign-in ends at the same expiry before any guest or
auth check.

Key flows (details in research):

- **Register (R16, R17, R23)**:
  1. `authorize()` checks the local environment and the flag. Otherwise 403.
  2. The request is normalized and validated.
  3. `DB::transaction`: `User::create(['email', 'password'])`, then `$user->profile()->create([...])`.
  4. `Auth::login($user)`, then `session()->regenerate()`.
  5. Return 201 with `UserResource`.
- **Login (R19, R20, R21)**:
  1. Check the failure limiter. Over the limit → 429.
  2. `Auth::validate()`. Failing → `hit` → 401.
  3. Not active → 403.
  4. Remember-expiry preparation.
  5. `Auth::login($user, $remember)`, then `regenerate`, then `clear` the limiter key.
  6. Return 200.
- **Logout (R18, R19)**:
  1. Clear `remember_expires_at`.
  2. `Auth::guard('web')->logout()`, which cycles the remember token.
  3. `invalidate()`, then `regenerateToken()`.
  4. Return 200.
- **Exceptions (R23)**: `api/*` → generic JSON 500 for non-HTTP exceptions, regardless of debug mode.

## Frontend Architecture

```text
app/layout.tsx  ── <AuthProvider> wraps {children}        (client provider in the server root layout)
├── (site)/layout.tsx         SiteHeader (auth-aware: Dashboard/Sign Out when authenticated)
├── (auth)/layout.tsx         + <RedirectIfAuthenticated>  (authenticated → /dashboard)
│   ├── signup  SignUpForm → auth.register()  → /dashboard
│   └── login   SignInForm → auth.login()     → /dashboard
└── (dashboard)/layout.tsx    <RequireAuth> (loading skeleton | error+retry | redirect | children) + top bar
    └── dashboard/page.tsx    metadata (noindex) + <DashboardView/>
lib/api.ts                    fetch wrapper: base URL, credentials, CSRF, timeout, typed errors, 419-once retry
```

- **Server vs client**: `AuthProvider`, the guards, `DashboardView`, the forms, and `SiteHeader` are client
  components. Layouts and pages remain Server Components, except where a guard wraps their children.
- **No private data in prerendered output**: `/dashboard` is a static shell, and data arrives only through
  `GET /me` in the browser.
- **Forms**: `useAuthForm` gains:
  - an async submit handler
  - a `submitting` flag, with a duplicate-submission guard through a ref
  - `setServerErrors(map)`, which merges 422 errors into the visible errors
  - `setNotice()` for form-level outcomes

  Increment 1 safeguards remain: nameless inputs, `method="post"`, and disabled until hydrated.
- **Validation (UX)**: `validation.ts` is updated per data-model.md, "Frontend form changes".

## Project Structure (Increment 2)

### Documentation

```text
specs/001-account-foundation/
├── spec.md                 # + Increment 2 section
├── plan.md                 # + this section
├── research.md             # + R11–R30
├── data-model.md           # + persisted entities, inputs, AuthState
├── quickstart.md           # + sections F–L
├── contracts/auth-api.md   # NEW API contract
├── contracts/ui-routes.md  # + Increment 2 routes/behaviour
├── checklists/requirements.md  # + Increment 2 validation
└── tasks.md                # + Increment 2 tasks (T040+)
```

### Backend (`backend/`)

```text
composer.json / composer.lock               MODIFY  + laravel/sanctum (PC-2)
bootstrap/app.php                           MODIFY  api routes, statefulApi(), middleware aliases, generic 500, guest redirect
config/hashing.php                          NEW     published; driver hard-set argon2id
config/cors.php                             NEW     published; allowlist, credentials
config/sanctum.php                          NEW     published; stateful domains, guard web
config/brightpath.php                       NEW     dev_registration flag
config/auth.php                             MODIFY  guards.web.remember = 43200
config/session.php                          (unchanged; values via .env)
.env.example                                MODIFY  new keys, empty secrets
phpunit.xml                                 MODIFY  ARGON_MEMORY/ARGON_TIME test values
routes/api.php                              NEW     (install:api) → only /v1/auth routes; default /user route removed
app/Enums/AccountStatus.php                 NEW
app/Auth/RememberAwareUserProvider.php      NEW     retrieveByToken refuses expired remember credentials (R19 rev.)
database/migrations/*_set_binary_collation_on_users_email.php  NEW  MySQL-only, users.email → utf8mb4_bin (R31)
app/Models/User.php                         MODIFY  fillable/hidden/casts, profile(), isActive()
app/Models/UserProfile.php                  NEW
app/Rules/NotCommonPassword.php             NEW
app/Http/Requests/Auth/RegisterRequest.php  NEW
app/Http/Requests/Auth/LoginRequest.php     NEW
app/Http/Controllers/Api/V1/Auth/{Register,Login,CurrentUser,Logout}Controller.php   NEW
app/Http/Resources/UserResource.php         NEW
app/Http/Middleware/{EnsureGuest,EnsureAccountIsActive,EnsureRememberedLoginIsCurrent,PreventResponseCaching}.php  NEW
app/Providers/AppServiceProvider.php        MODIFY  rate limiters; Sanctum::ignoreRoutes + csrf route
database/migrations/*_update_users_table_for_accounts.php   NEW
database/migrations/*_create_user_profiles_table.php        NEW
database/migrations/*_create_personal_access_tokens_table.php  NEW (published by Sanctum)
database/factories/UserFactory.php          MODIFY  no name; withProfile/suspended states
database/factories/UserProfileFactory.php   NEW
database/seeders/DatabaseSeeder.php         MODIFY  fictional user + profile (not run without approval)
resources/security/common-passwords.txt     NEW     (OD-4) + common-passwords.README.md
tests/Feature/Auth/*.php                    NEW     (see research R28)
tests/Unit/{NotCommonPasswordTest,AccountStatusEnumTest}.php  NEW
```

### Frontend (`frontend/`)

```text
.gitignore                                  MODIFY  + !.env.example
.env.example                                NEW     NEXT_PUBLIC_API_URL=http://localhost:8000
src/lib/api.ts                              NEW     Fetch client
src/components/auth/AuthProvider.tsx        NEW     context + useAuth()
src/components/auth/guards.tsx              NEW     RequireAuth, RedirectIfAuthenticated
src/components/auth/useAuthForm.ts          MODIFY  async submit, submitting, server errors
src/components/auth/validation.ts           MODIFY  Increment 2 rules
src/components/auth/SignUpForm.tsx          MODIFY  real register, outcomes
src/components/auth/SignInForm.tsx          MODIFY  real login, remember, outcomes
src/components/SiteHeader.tsx               MODIFY  auth-aware entry points
src/app/layout.tsx                          MODIFY  wrap children in AuthProvider
src/app/(auth)/layout.tsx                   MODIFY  wrap in RedirectIfAuthenticated
src/app/(dashboard)/layout.tsx              NEW     RequireAuth + top bar + main
src/app/(dashboard)/dashboard/page.tsx      NEW     metadata + DashboardView
src/components/dashboard/DashboardView.tsx  NEW
src/components/dashboard/SignOutButton.tsx  NEW     shared by dashboard + header
scripts/verify-auth.mjs                     NEW     (OD-5 approved path) adapted CDP harness, not wired to npm scripts
```

**Structure Decision**: both applications change, each within its own conventions. Backend auth code is grouped by
the `Auth` domain and the `Api/V1` version. Frontend auth code is grouped in `components/auth/`, and dashboard UI
in `components/dashboard/`.

## Testing Strategy (Increment 2)

| Requirement | How | Who |
|---|---|---|
| TR-010–TR-012 | PHPUnit feature tests, written first and observed failing, then passing (R28) | Claude, automated |
| TR-013 | Isolation checks before every run; `composer test` | Claude |
| TR-014 | Task ordering: test tasks precede implementation tasks in each story | Claude |
| TR-015 | Quickstart F–J, H, K1 via the browser harness (OD-5) and HTTP requests against the running servers | Claude where tooling allows; otherwise the developer |
| TR-016 | Re-run of the adapted Increment 1 checks (K3, K4) | Claude |
| TR-017 | Pint, Composer checks, lint, `tsc`, build | Claude |
| TR-018 | Screenshots at the TR-004 widths and 200% zoom, automated keyboard order, contrast | Claude. Screen reader: developer (manual). |
| TR-019 | Pending manual items carried forward, never auto-closed | Report |
| TR-020 | Quickstart L (non-destructive, fictional) | Claude, with approval for targeted fictional-row updates |

## Approval Gates — status 2026-12-07: **all resolved by the project owner**

| Gate | Resolution |
|---|---|
| PC-1 | **Confirmed**: DB password and `APP_KEY` rotated. Values never inspected or displayed. Connectivity verified without exposing credentials. |
| PC-2 | **Approved**: Sanctum. Verify compatibility, review the Composer and lockfile changes, remove `/api/user`, five endpoints only, no token issuance. |
| PC-3 | **Approved with safeguards**: confirm the connection, recheck counts, confirm `name` assumptions, review operations, stop on surprises. No destructive commands and no separate test DB. |
| OD-1 | **Approved**: `remember_expires_at` (backend-only), with the FR-058 conditions |
| OD-2 | **Approved**: `active` and `suspended`. Unknown statuses fail closed. |
| OD-3 | **Approved (local development)**: the exact message in FR-053. Concurrent duplicates → 422. |
| OD-4 | **Approved conditionally**: verify the exact file's licence, or stop |
| OD-5 | **Approved**: `frontend/scripts/verify-auth.mjs` |
| ENV | **Approved**: narrowly scoped auth config edits. DB credentials and `APP_KEY` unchanged. |
| Argon2id | **Approved starting point**: 64 MiB, t=2, p=1. Benchmark, and never weaken to fit the timebox (R32). |
| Collation | **Owner safeguard**: column-scoped binary collation for `users.email` (R31, FR-081) |

Original gate definitions (historical):

| Gate | What | Blocks |
|---|---|---|
| PC-1 | Developer confirms the DB password and `APP_KEY` rotation | All Increment 2 implementation |
| PC-2 | Install `laravel/sanctum` (`install:api --without-migration-prompt`) | Backend setup |
| PC-3 | Run `php artisan migrate` on `brightpath_dev`, after re-verifying 0 user rows | Browser verification |
| OD-1 | `users.remember_expires_at` column | Remember-expiry tasks (otherwise: plan revision) |
| OD-2 | `active`/`suspended` vocabulary | Status enum and tests |
| OD-3 | Duplicate-email wording and approach | Registration duplicate test and copy |
| OD-4 | Download and commit the SecLists-derived blocklist | Blocklist rule tasks |
| OD-5 | Commit the adapted browser harness under `frontend/scripts/` | Harness task (otherwise run from the scratchpad) |
| Env | Developer edits `backend/.env` and `frontend/.env.local` (or approves Claude doing so without displaying values) | Running the servers |

## Risks, Assumptions, and Open Items (Increment 2)

1. **Credential rotation (PC-1)**: confirmed by the project owner on 2026-12-07. Previously this blocked
   implementation.
2. **Remember Me server-side expiry (OD-1)** needs one extra account attribute and a little custom logic. Without
   approval, D-AUTH.7's 30-day requirement cannot be met by framework defaults.
3. **Shared remember token**: signing out on one device revokes remembered sign-in on all devices. This is
   documented and accepted as framework behaviour.
4. **Argon2id cost**: Laravel's defaults (about 200 ms) would erode timing equalization. Lowered to t=2 and
   re-benchmarked during implementation.
5. **Sanctum route override** (`ignoreRoutes` and the controller class name) and the guest-redirect behaviour must
   be verified against the installed v4.5 and Laravel 13 source ([Verify] items in R11, R21, R23).
6. **Hostname consistency**: `localhost` versus `127.0.0.1` mismatches break cookies. This is documented in the
   quickstart.
7. **Development data**: browser verification writes fictional rows to `brightpath_dev`. Cleanup only with
   approval.
8. **Password managers with nameless inputs**: Increment 1 keeps inputs without a `name` attribute (FR-039).
   Saving credentials may be less reliable in some managers. This is verified manually (K5). If it proves
   problematic, adding `name` attributes is a separate decision, because FR-039 is still in force.
9. **Pending Increment 1 manual items** (A18, D4, forced colours, SC-006, SC-008) remain pending.
10. **Public release prerequisites, not in scope**: compromised-password screening, email verification, revisiting
    duplicate-email disclosure (OD-3), production HTTPS and domain configuration, Terms and Privacy, and D3.5.

## Complexity Tracking (Increment 2)

| Item | Why needed | Simpler alternative rejected because |
|---|---|---|
| CT-1: custom remember-expiry logic (a user-provider override and one middleware) and `users.remember_expires_at` (OD-1, approved) | D-AUTH.7 requires a 30-day maximum that is not enforced by cookie expiry alone. Laravel's remember token has no server-side age. | Cookie expiry only cannot bound a replayed cookie. A custom token format is riskier custom security code. A per-device table adds a table that D-AUTH.2 does not allow. |
| CT-2: four small custom middleware (409 guest, active-account, remember-current, no-store) | The framework `guest` middleware redirects with 302; status must be re-checked per request; `SetCacheHeaders` skips POST | Built-ins do not provide the D-AUTH.5 status codes or the D-AUTH.7 enforcement |

## Implementation Notes and Deviations (Increment 2, 2026-12-07/08)

Recorded during `/speckit-implement`. D-1 to D-9 change no approved requirement; each is reported for owner review.
D-10 to D-13 come from the owner-directed final verification review of 2026-12-08; D-10 refines FR-060, FR-061 and
FR-064 (spec.md updated accordingly). The evidence is in research.md, "Increment 2 implementation findings" and
"Final review findings".

| # | Planned | Implemented | Reason |
|---|---|---|---|
| D-1 | `Sanctum::ignoreRoutes()` plus a re-registered CSRF route in `AppServiceProvider` (R21) | `config/sanctum.php` `'routes' => false`, and `GET /sanctum/csrf-cookie` → `CsrfCookieController@show` with `throttle:csrf` in `routes/web.php` | Sanctum v4.5 has no `ignoreRoutes()`; the `routes` config key is its supported switch |
| D-2 | Route middleware listed as `auth.no-store`, `remember.current`, `auth:sanctum`, … | `PreventResponseCaching` is prepended to the `api` group; `EnsureRememberedLoginIsCurrent` is added to the middleware priority list before `AuthenticatesRequests` | Laravel sorts priority middleware (auth, throttle) ahead of plain group middleware, which would have run authentication before the remember-expiry check and skipped `no-store` on early 401/429 responses. `RouteInventoryTest` asserts the resulting order. |
| D-3 | `install:api` lockfile changes reviewed | The lockfile was restored and only `laravel/sanctum` v4.5.0 was added (`composer update laravel/sanctum`) | `install:api` also upgraded unrelated packages (framework, Guzzle, Carbon, polyfills); PC-2 allows no unrelated changes |
| D-4 | CORS config per R22 | Adds `exposed_headers ['Retry-After']` | Without it the browser hides `Retry-After`, so the wait time in 429 messages could not be read |
| D-5 | CSRF 419 provable only in the browser (R22) | Also proven in PHPUnit (`CsrfProtectionTest`) by running those tests with `APP_ENV=local` | Laravel skips CSRF only while the environment is `testing` |
| D-6 | — | `AuthProvider` drops the account from memory on `pagehide` when the page enters the back/forward cache | The browser harness found that Back after Sign Out restored a cached dashboard that still showed the name and email (quickstart J2). Now verified fixed with the cache in use. |
| D-7 | — | A failed background re-check (network, 429, 5xx) keeps a confirmed session on screen (last-known state; the backend still decides every request). **Revised 2026-12-08 (D-10):** only logout 200 or 401 is treated as signed out; 403 is no longer accepted. | FR-080: an unknown outcome is never shown as signed out. FR-061 allows clearing state only after success or 401. |
| D-10 | Logout behind `auth:sanctum` + `account.active`; guest-only endpoints answer 409 for any authenticated session | **Final review, owner-directed (2026-12-08).** (a) `POST /logout` needs only an authenticated session: a restricted account gets 200, and its session and remembered sign-in are revoked. (b) `EnsureGuest` answers 409 only for an **active** account; a non-active account's session or remembered sign-in is ended (`EnsureAccountIsActive::endAuthentication`) and the request continues as a guest. (c) The frontend clears state only on logout 200 or 401. | A suspended account with a live session or valid remember cookie got 409 on Sign In and Sign Up until it reached `/me`, and its Sign Out was answered 403 although the session had ended. A restricted account must never be prevented from ending its own authentication. Regression tests: `AccountStatusTest` (4 new, 1 changed), `RouteInventoryTest` (1 new); browser S2/S3. |
| D-11 | 409 on Sign In or Sign Up → navigate to `/dashboard` | Navigate only when the session re-check confirms `authenticated`; otherwise show "We couldn't reach BrightPath…" (`error`) or "Your session has ended…" (`unauthenticated`) | The unconditional redirect could bounce through `/dashboard` (or show its error panel) when the account was not actually signed in |
| D-12 | PHPUnit writes to the default log | `phpunit.xml` sets `LOG_CHANNEL` to the quoted channel name `'null'`; log events still fire. `ApiResponseSafetyTest` asserts no password fragment reaches any log event and that `storage/logs/laravel.log` is untouched. | Tests that switch `APP_ENV` to `local` (CSRF, registration) fell through to Laravel's emergency logger and wrote to the development log. An unquoted `null` becomes PHP null in `env()`, which causes that fallback. |
| D-13 | Dashboard heading and Name row | `wrap-anywhere` on the welcome heading and the Name value | Impeccable critique finding, confirmed by render: a 24-character single-word first name scrolled the page horizontally at 320 and 375 px (WCAG 1.4.10). Normal names render unchanged. |
| D-8 | — | Sign Up password hint "At least 12 characters. Spaces are allowed, so a short phrase works well." | States the new rule before the user hits it (FR-047) |
| D-9 | H4 expected "no `Access-Control-Allow-Origin`" for a foreign origin | With one allowed origin, Laravel's CORS handler always returns that configured origin. The foreign origin is never granted, so the browser still blocks it. | Framework behaviour; the contract and quickstart wording were corrected, and the security property is unchanged |

Known behaviours, accepted or carried forward:

- ~~A suspended user whose remember cookie is still valid gets 409 on `/login` and `/register`.~~ Resolved by D-10
  (2026-12-08).
- Signing out revokes remembered sign-in on every device (shared token; risk 3 above).
- `php artisan serve` handles one request at a time, so each API call takes about 0.5–1 s locally. This is a
  development-server property, not an application one.

---

# Implementation Plan — Increment 3: Personal Profile Management

**Spec**: spec.md "Increment 3 — Personal Profile Management" (US9, US10; FR-082 to FR-095; TR-021 to TR-024;
SC-017 to SC-020). **Decision**: D-PROFILE.1 Option B (BR-1 to BR-20). **Date**: 2026-12-08.

## Summary (Increment 3)

Extend `user_profiles` with five nullable columns through one additive migration. Add a single `ProfileController`
(`show`, `update`), an `UpdateProfileRequest`, and a `ProfileResource`. Add a protected `/dashboard/profile` page with
a view/edit interaction that reuses the dashboard shell, `AuthField`, `useAuthForm`, the Fetch client, and
`AuthProvider`. Profile photo and location (P1) are **deferred** (spec clarification, FR-094, FR-095).

## Technical Context (Increment 3)

Unchanged from Increment 2 (Laravel 13, PHP 8.3, Sanctum 4.5 SPA sessions, MySQL 8.4 `brightpath_dev`, PHPUnit on
in-memory SQLite, Pint; Next.js 16, React, TypeScript strict, Tailwind). **No new dependencies.** No NEEDS
CLARIFICATION items remain (spec "Increment 3 Clarifications").

## Constitution Check (Increment 3)

*GATE: checked before design and re-checked after. Result: **Pass**, no new Complexity Tracking entries.*

| Principle | Check | Result |
|---|---|---|
| I. SDD | Same feature, spec extended with approved D-PROFILE.1; P0/P1 separated; P1 deferral recorded; `/speckit-analyze` before implement. | Pass |
| II. Architecture | Laravel authoritative for validation, ownership (session user only) and persistence; schema change by additive migration; frontend has no business logic; versioned REST contract reusable by mobile. | Pass |
| III. Simplicity | One controller, one Form Request, one Resource; no service or repository layer; no packages; frontend reuses existing primitives. | Pass |
| IV. Security and privacy | Owner derived from session; non-permitted keys rejected; CSRF, no-store, per-user limits, `account.active`; private by default; no credentials in responses; mobile unverified and not an identifier; no age, ID or address data; fictional data only; no Web Storage. | Pass |
| V. Testing | TR-021 to TR-024 stated; test tasks precede implementation; isolation checks before PHPUnit; harness regression and focused browser journey. | Pass |
| VI. UI/UX | Existing navy/sky language, dashboard shell, card and field styles; all states defined; WCAG 2.2 AA targeted, not claimed; no dashboard redesign. | Pass |
| VII. Git | Same branch; no staging, commits, pushes or merges. | Pass |
| Deferred decisions | None selected. File storage for photos is not introduced (P1 deferred). | Pass |

## Backend Design (Increment 3)

- **Migration** `2026_12_08_100000_add_personal_fields_to_user_profiles_table.php`: `middle_name VARCHAR(100) NULL`,
  `suffix VARCHAR(20) NULL`, `display_name VARCHAR(100) NULL`, `bio TEXT NULL` (≤ 500 code points enforced by
  validation), `mobile_number VARCHAR(20) NULL` (no index, not unique). `down()` drops exactly these columns.
  Existing rows keep their data; new columns are `NULL`.
- **Routes** (`routes/api.php`): `Route::prefix('v1/profile')->middleware(['auth.no-store', 'remember.current',
  'auth:sanctum', 'account.active'])` with `GET ''` → `show` (`throttle:profile-read`, 120/min per user) and
  `PATCH ''` → `update` (`throttle:profile-update`, 20/min per user). CSRF comes from the `api` group (statefulApi).
- **CORS**: add `PATCH` to `config/cors.php` `allowed_methods` (preflight for the browser client). No other change.
- **`UpdateProfileRequest`**: `prepareForValidation` trims strings (`Str::trim`), turns empty optional values into
  `null`, normalizes CRLF to LF in `bio`, and normalizes `mobile_number` (strip spaces, `-`, `.`, `(`, `)`; `09…` or
  `639…` or `+639…` → `+639XXXXXXXXX`). Rules use `sometimes` (partial update). An `after` hook rejects every
  non-permitted top-level key with "This field can't be changed here." Messages follow the Increment 2 wording style.
- **`ProfileController`**: `show` returns `ProfileResource`; `update` fills `$request->validated()` on the session
  user's profile and saves it, then returns 200 `{ message: "Profile updated.", data }`. A missing profile → 404.
- **`ProfileResource`**: `{ profile: {first_name, middle_name, last_name, suffix, display_name, bio, mobile_number},
  account: {email, email_verified_at, status, created_at} }`. Nothing else.
- **`UserProfile`** fillable gains the five fields. `GET /api/v1/auth/me` and `UserResource` stay unchanged.

## Frontend Design (Increment 3)

- `lib/api.ts`: allow `PATCH` (JSON body + `X-XSRF-TOKEN`, one 419 refresh-and-retry as for POST); add `Profile`
  types and `profileApi.get` / `profileApi.update`.
- `AuthProvider`: add `applyProfile({first_name, last_name})` and a write-version counter; `refresh()` ignores a
  success result if an authoritative write happened after it started (FR-091).
- `DashboardShell`: add a compact Dashboard / My Profile navigation row (`aria-current="page"`), responsive.
- `components/profile/ProfileView.tsx`: loads the profile (request sequence guard), shows view mode (avatar with
  initials, Personal information, Account information, Edit profile) or the edit form; status region for success.
- `components/profile/ProfileForm.tsx`: `useAuthForm` with profile values and client checks mirroring the backend
  (UX aid only); `AuthField` (adds `tel` type) and a textarea for bio with a live character count; outcome handling
  as in spec US10 scenarios 4, 7 and 8.
- `app/(dashboard)/dashboard/profile/page.tsx`: metadata `title: "My Profile"`, `robots: noindex`.
- `DashboardView`: the preview note no longer says profile editing is unavailable; adds a link to My Profile.

## Testing Strategy (Increment 3)

- `tests/Feature/Profile/ProfileTest.php` (TR-021) and an extended `RouteInventoryTest` (TR-022), written before the
  controller; CSRF in a `local`-environment test like `CsrfProtectionTest`.
- Full suite, Pint, `composer validate/audit`, `migrate:status` after the authorized migration.
- Frontend lint, type check, build; harness `verify-auth.mjs` regression; a scratchpad CDP script for the
  quickstart M journey (not committed: no new test framework).

## Risks (Increment 3)

1. A slow `/auth/me` restoring old names after a save → write-version guard (tested in the browser journey).
2. CORS preflight for `PATCH` → `allowed_methods` change, verified in the real browser.
3. Harness text checks on the dashboard note → re-run the harness; update only a literal string check if one exists.

---

# Implementation Plan — Increment 4: Application Home and Coach Discovery Foundation

**Spec**: spec.md "Increment 4" (D-HOME.1 to D-HOME.3, FR-096 to FR-103). **Date**: 2026-12-09.

## Constitution Check (Increment 4)

- Approved stack only (Next.js, React, TypeScript, Tailwind); no new dependencies, state library or component
  framework. Sidebar state is local `useState` in `DashboardShell`. ✅
- Backend authoritative and unchanged; client guards remain a UX layer (FR-071). ✅
- Honest UI: placeholders are inert and labelled; no fabricated marketplace data (FR-102). ✅
- Testing: lint, type check, build, harness update limited to the changed destination, headless shell check (TR-025
  to TR-027). No frontend test framework is introduced (deferred decision). ✅
- Git: same feature branch, no staging or commits without authorization. ✅

## Frontend Design (Increment 4)

- `app/(dashboard)/home/page.tsx` and `app/(dashboard)/discover/page.tsx`: metadata titles "Home" and
  "Discover Coaches", `robots: noindex`; render `HomeView` / `DiscoverView` from `components/dashboard/`.
- Destination: a single `SIGNED_IN_HOME = "/home"` constant in `components/auth/guards.tsx`, used by
  `RedirectIfAuthenticated`, `SignInForm`, `SignUpForm` and the public `SiteHeader` signed-in link
  (label "My BrightPath", since "Dashboard" no longer names the destination).
- `DashboardShell`: sidebar becomes labelled (232px) or icon-only (72px), toggled by a foot control; nav items
  Home and Discover Coaches; placeholders My Bookings, Messages, Saved Coaches, Become a Coach. `md` and up only;
  below md a link row (Home, Discover Coaches). Active route by exact `pathname` match.
- `AccountMenu`: Dashboard, My Profile, Account Settings (inert, `aria-disabled`, Coming soon), Sign Out.
- `icons.tsx`: add home, saved, chevron and category outline icons (inline SVG paths).

## Testing Strategy (Increment 4)

- `verify-auth.mjs`: Sign In / Sign Up / I3 expectations move to `/home` (then the existing dashboard data checks
  run on `/dashboard`, unchanged); public header link selector moves to `/home`; route inventory adds `/home` and
  `/discover`; guest redirect check for both new routes.
- Scratchpad CDP shell script with stubbed fictional API responses (not committed) for TR-027.

## Risks (Increment 4)

1. Expanded sidebar (232px) narrows content at 768–1023px → profile two-column layout already stacks below 1024px.
2. Harness depends on a running backend → if unavailable, record the real-backend run as pending (not passed).
