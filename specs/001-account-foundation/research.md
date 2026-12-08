# Research: Account Foundation — Frontend Phase

**Feature**: `001-account-foundation` | **Date**: 2026-12-07 | **Plan**: [plan.md](plan.md)

Each section records one decision. Sources are the installed Next.js 16 docs
(`frontend/node_modules/next/dist/docs/`) and the existing frontend code.

## R1. Standalone auth layout via route groups

- **Decision**:
  - Keep the single root layout `src/app/layout.tsx`, which holds `<html>`, `<body>`, the fonts, and the metadata
    template.
  - Move `SiteHeader`, `<main id="main">`, and `SiteFooter` out of it into a new `src/app/(site)/layout.tsx`.
  - Move every existing page into `src/app/(site)/`.
  - Put `/login` and `/signup` in `src/app/(auth)/`, with their own `layout.tsx`.
- **Rationale**:
  - The docs (`03-file-conventions/route-groups.md`) say route groups opt segments into a shared layout without
    changing URLs.
  - Keeping one root layout avoids the documented caveat that navigating between *multiple root layouts* causes
    a full page load. Header-to-`/login` navigation and `/login`↔`/signup` switches stay client-side.
  - Group names never appear in URLs, so every public address is preserved.
- **Alternatives considered**:
  - Two root layouts, one per group: duplicates `<html>`, the fonts, and the metadata, and forces full page
    loads. Rejected.
  - Hiding the header and footer conditionally with `usePathname()`: couples site chrome to auth routes, and the
    server-rendered HTML would still ship the header. Rejected.
  - Keeping the site header on the auth pages: rejected by the developer (Q2).
- **Typing**: group layouts take `{ children: React.ReactNode }`, the documented plain form. The root layout keeps
  `LayoutProps<"/">`. Existing `PageProps<"/tutors">` and `PageProps<"/tutors/[id]">` are unaffected, because
  generated route types ignore group folders. `npx tsc --noEmit` and `npm run build` confirm this.

## R2. Form handling without new dependencies

- **Decision**:
  - Each form is a small client component with React state.
  - The `<form>` uses `noValidate`, so browser bubbles don't compete with our accessible messages, plus an
    `onSubmit` handler that calls `preventDefault()`.
  - Native submission is blocked by independent safeguards (FR-039). The protection never relies on the disabled
    button alone:
    1. Submit buttons are rendered `disabled` until the component has hydrated. A disabled default button blocks
       both clicks and implicit (Enter-key) submission.
    2. Inputs carry **no `name` attribute**, so even an unexpected native submission would include no field
       values. Password managers and autofill rely on `autocomplete`, `type`, and `id`, which are kept.
    3. The form has `method="post"`, so nothing can ever be serialised into the URL.
    4. Once hydrated, `onSubmit` always calls `preventDefault()`.
    5. Every non-submit button (the visibility toggles and Google) is `type="button"`.
  - A `<noscript>` line explains that the form needs JavaScript.
  - The hydration flag uses `useSyncExternalStore`, with a server snapshot of `false` and a client snapshot of
    `true`. This avoids a set-state-in-effect.
- **Rationale**: these are platform and React primitives only. No form library is needed for six fields.
  `next/form` (`<Form>`) is designed for GET navigation with search params, which would put values in the URL.
  Rejected.
- **Alternatives considered**:
  - React 19 function `action`: React resets the form after the action completes, which conflicts with "entered
    values remain" (US1-9). Rejected.
  - `method="post"` alone: a no-JS submission would still POST values to the app's own server, which conflicts
    with FR-025. Rejected.

## R3. Validation module and timing

- **Decision**:
  - Validation rules live in pure functions in `src/components/auth/validation.ts`:
    `validateSignUp(values)` and `validateSignIn(values)`, each returning `Partial<Record<Field, string>>`.
  - A small hook, `useAuthForm`, owns the values, the touched set, the submitted flag, and the notice. It also
    computes visible errors and implements "validate on blur after interaction, all on submit, live once shown"
    (FR-013).
  - On submit it focuses the first invalid field, in DOM order, through a ref map (FR-015).
- **Rationale**:
  - Both forms share identical mechanics, so one hook avoids duplicating them (DRY with two real consumers, not
    speculative).
  - Pure validators are trivially unit-testable once a frontend test framework is approved.
  - FR-016: the module header comment states that the checks are UX-only and not authoritative.
- **Rules** (see [data-model.md](data-model.md)):
  - Names and email: trimmed, required.
  - Names: at most 100 characters each. Email: at most 254 characters.
  - Email pattern: `^[^\s@]+@[^\s@]+\.[^\s@]+$` on the trimmed value.
  - Passwords: presence only. Confirm Password must equal Password.
  - No password length or strength rule, and no hint implying one (FR-012).
  - `maxLength` attributes also cap the names (100) and email (254).

## R4. Accessible field pattern

- **Decision**:
  - One `AuthField` component renders a visible `<label>`, an input, an optional hint, and an error.
  - The input gets `aria-invalid` when it has an error, and `aria-describedby` points at the hint and error ids.
  - Errors use a text prefix and an icon, never colour alone.
  - Inline errors are not live regions. They are read when the field gains focus, and submit moves focus to the
    first invalid field. This avoids announcement noise on every blur.
  - `autoComplete` values: `given-name`, `family-name`, `email`, `new-password` (Sign Up),
    `current-password` (Sign In) (FR-026).
  - The email field gets `type="email"`, `autoCapitalize="none"`, and `spellCheck={false}`.
- **Password visibility (FR-017/018)**:
  - When `type="password"`, `AuthField` renders a `type="button"` toggle inside the input.
  - Its accessible name switches between "Show password" and "Hide password". Confirm Password uses "Show
    password confirmation".
  - The changing name conveys the state. `aria-pressed` is deliberately not combined with a changing label,
    because that pairing is a known screen-reader anti-pattern.
  - Visibility is per-field state, so the fields are independent.
  - A `pageshow` listener resets visibility when the page is restored from the back/forward cache. Client-side
    history navigation remounts the page, so visibility resets anyway.

## R5. Placeholder notices

- **Decision**:
  - Each page has two always-present `role="status"` regions: one directly below the Google button, one directly
    below the submit button.
  - A single `notice` state (`{ source: "google" | "form", message }`) fills exactly one region at a time.
    Repeated activation replaces the text (cleared, then set on the next frame), so it is re-announced without
    stacking.
  - A notice appears only after a successful client-side validation pass, or on a Google button press (FR-015,
    FR-019, FR-020).
- **Rationale**: a live region must already exist in the DOM for reliable announcement. Placing the notice next
  to the control that triggered it keeps it visible on mobile without moving focus.

## R6. Continue with Google button (FR-023)

- **Decision**:
  - A `type="button"` pill with a white background, a neutral 1px border, the official four-colour "G" mark as
    inline SVG, and the label "Continue with Google". This follows Google's sign-in branding guidance on logo
    integrity, colours, and wording.
  - The button stays enabled so every user can discover the notice.
  - Clicking it never opens a window and never loads anything from Google (no script, no image request).
- **Developer decision (2026-12-07)**: the button keeps BrightPath's typography (Hanken Grotesk) for the
  demonstration, although Google's guidance prefers Roboto Medium. Google branding requirements are revisited
  when real Google authentication is implemented.

## R7. Visual design adapted from the reference

- **Decision**:
  - **Composition (≥ 1024px)**: a two-column grid on `paper`.
    - Left: a top bar with the logo, which links home, and a "Back to home" link.
    - Then a centred serif `h1` with an italic `<em>`, matching the site's headline voice ("Create your
      *account*", "Welcome *back*"), and a supporting line in `ink`.
    - Then the Google button, an "or" divider, and a white form card (`rounded-[28px]`, `ring-1 ring-navy/8`,
      the same card language as the landing page's category cards).
    - Then the switch-page prompt.
  - Right: the brand panel.
    - A sticky, rounded `sky grain` panel inset from the viewport edges, with two `Cloud`s and the two
      soft-blue arch shapes from the hero.
    - The owl mascot (`/images/brightpath-logo.svg`) rendered large, standing on the arches. It is decorative,
      with `alt=""`.
    - A "Learn without limits" callout card sitting in a concave cut-out at the top-right corner. Two
      radial-gradient corner pieces form the notch, echoing the reference.
  - **Below 1024px**: a single column. The panel is omitted. A short decorative sky-gradient band sits behind the
    top bar and heading and fades into `paper`, carrying the brand into mobile without delaying the form.
  - **Inputs**: they reuse the existing search-field language (48px tall, pill radius, white, navy focus ring
    `shadow-[0_0_0_3px_rgb(27_37_80/0.12)]` plus the global `:focus-visible` outline). The border is raised to at
    least 3:1 contrast. The existing `navy/15` border is too faint for FR-035.
  - **Buttons**: the existing `.btn` / `.btn-primary` classes at full width. The submit button is navy, replacing
    the reference's blue gradient.
  - **Error colour**: a single new prototype token, `--color-error` (about `#b3243b`, about 6.5:1 on white). It
    sits in the same family as the existing `rose`, which at about 3.1:1 is too light for text. Exact design
    tokens remain a deferred decision. This token follows the existing prototype-token approach and is flagged
    for review.
  - **Motion**: at most the existing `.rise` entrance on the form column. It is already gated by
    `prefers-reduced-motion`. Nothing else animates.
- **Anti-generic measures**:
  - Brand serif headline voice and the owl mascot.
  - The sky and grain world shared with the hero.
  - The notched callout from the reference.
  - Pill controls consistent with the site.
  - No gradients on buttons, no stock photography, no invented statistics.

## R8. Copy (FR-029: "Coach" in new content)

| Location | Copy |
|---|---|
| Sign Up `h1` / lead | "Create your *account*" / "One BrightPath account lets you find a Coach today, and become a Coach later if you choose." |
| Sign In `h1` / lead | "Welcome *back*" / "Sign in to pick up where you left off on BrightPath." |
| Panel card | "Learn without limits" / "Find Coaches for academics, languages, coding and more, online or near you in the Philippines." |
| Terms hint | "Demo only: the Terms of Service and Privacy Notice aren't published yet, and nothing is recorded." |

Final wording is refined during implementation (Impeccable critique). Any change must keep the constraints:
- No statistics or unverifiable claims.
- "Coach" for the teaching role.
- No success language.

## R9. Placeholder pages and `ComingSoon`

- **Decision**:
  - Add one optional `actions?: React.ReactNode` prop to `ComingSoon`. It defaults to today's buttons, so every
    existing page renders identically.
  - `/forgot-password` uses "Back to Sign In" and "Back to Home".
  - `/terms` and `/privacy` use "Back to Sign Up" and "Back to Home". This avoids the default "Find a Tutor"
    action in new content (FR-029).
  - The three pages live in `(site)`, so they keep the standard header and footer (FR-024).
- **Alternative considered**: a new placeholder component. This would duplicate `ComingSoon`. Rejected.

## R10. Verification tooling (no new dependencies)

- **Decision**:
  - Run `npm run lint`, `npx tsc --noEmit`, and `npm run build`.
  - Run the manual script in [quickstart.md](quickstart.md).
  - Take rendered screenshots at the TR-004 widths, using Impeccable's bundled `impeccable shot` or, as a
    fallback, headless Edge or Chrome (`--headless --screenshot --window-size=W,H`). Both are already installed.
  - Take before and after screenshots of the landing page for the regression check (TR-006).
- **Limits**:
  - Screenshots prove layout only.
  - Keyboard-only walk-throughs, screen-reader announcements, and DevTools storage and network inspection
    (TR-005, TR-007) need a person at the browser. They are reported as "Manual verification required" unless
    an interactive browser tool becomes available in-session.
- **Impeccable**: approved for critique, audit, and polish without `init`. Before running any Impeccable command,
  check whether it writes files (for example surface briefs or `.impeccable/`). If it would, don't run it and ask
  the developer.

---

# Increment 2 Research — Functional Authentication

**Date**: 2026-12-07. Each decision is labelled:

- **[Confirmed]**: verified in this repository, the installed framework source, or the local runtime.
- **[Proposed]**: a design choice, pending implementation.
- **[Verify]**: must be re-checked against the installed package at implementation time.

## Installed-version evidence (preflight, 2026-12-07)

| Item | Finding | Label |
|---|---|---|
| PHP | 8.3.30 ZTS x64. Extensions: `sodium`, `pdo_mysql`, `pdo_sqlite`, `mbstring`, `intl`, `openssl` | Confirmed |
| Laravel | 13.44.1 (`laravel/framework ^13.17`). The skeleton is unmodified. | Confirmed |
| Composer / Node / npm | 2.11.3 / 24.14.0 / 11.9.0 | Confirmed |
| Next.js / React | 16.4.6 / 19.3.0. `cacheComponents` is not enabled. | Confirmed |
| MySQL | 8.4.3. Database `brightpath_dev`, connected through `brightpath_user`, not root. `users` collation `utf8mb4_unicode_ci`. | Confirmed |
| Migrations | The 3 default migrations have run (batch 1). | Confirmed |
| Data | `users` = 0 rows, `sessions` = 0, `password_reset_tokens` = 0 (exact `COUNT(*)`, read-only) | Confirmed |
| `users.name` dependents | `App\Models\User` `#[Fillable]`, `UserFactory`, `DatabaseSeeder`. There are no controllers, views, or tests. | Confirmed |
| Config cache | Config "NOT CACHED", Routes "NOT CACHED". Views are cached, which does not affect tests. | Confirmed |
| Test isolation | `phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `SESSION_DRIVER=array`, `CACHE_STORE=array`. No `.env.testing`. No `DB_*` shell variables. | Confirmed |
| Ignore rules | `backend/.env` is ignored. `frontend/.gitignore` line 34 `.env*` also ignores `frontend/.env.example`, and the root `!.env.example` does not override a deeper rule. | Confirmed |
| Sanctum | Not installed. Latest `laravel/sanctum` v4.5.0, MIT, requires `php ^8.2`, `illuminate/* ^12.0\|^13.0`. Laravel 13's `install:api` requires `laravel/sanctum:^4.0`. | Confirmed (Packagist metadata) |

## R11. Sanctum installation and SPA mode (D-AUTH.1)

- **Decision [Proposed]**:
  - Install with `php artisan install:api --without-migration-prompt`. It requires `laravel/sanctum:^4.0`
    (resolving to 4.5.x), publishes Sanctum's `personal_access_tokens` migration, creates `routes/api.php`, and
    registers it in `bootstrap/app.php`. The migration is run separately, only with approval (PC-3).
  - **Remove** the default `GET /api/user` route that `install:api` generates: it returns the full user model,
    which violates FR-062 and FR-063.
  - Enable `$middleware->statefulApi()` in `bootstrap/app.php`. This turns on
    `EnsureFrontendRequestsAreStateful` for API requests from stateful domains [Confirmed: the
    `Middleware::statefulApi()` hook exists in the installed framework].
  - Publish `config/sanctum.php`, with `stateful` read from `SANCTUM_STATEFUL_DOMAINS` (local `localhost:3000`),
    `guard => ['web']`, and `expiration => null` (no tokens are issued).
  - Protect routes with `auth:sanctum`.
- **Token storage**: keep the standard `personal_access_tokens` migration. Sanctum's guard queries that table
  whenever a request carries a bearer token, so a missing table would turn a stray `Authorization` header into a
  500 [Verify]. The `HasApiTokens` trait is **not** added and no token endpoint exists. Without the trait, a bearer
  token can never authenticate a `User` (Sanctum's `supportsTokens` check) [Verify]. Mobile token issuance is
  deferred to its own spec.
- **Alternatives considered**:
  - Plain session `web` routes without Sanctum: rejected by D-AUTH.1, and offers no future mobile token path.
  - Passport: OAuth2 complexity is unnecessary.
  - Fortify or Breeze: these add packages, scaffolding, and placeholder flows (password reset, verification)
    that are explicitly out of scope.

## R12. Password hashing: Argon2id without fallback (D-AUTH.3, FR-050)

- **Evidence [Confirmed]**:
  - `password_algos()` includes `argon2id`, using libsodium.
  - PHP's defaults are m=65536, t=4, p=1.
  - Laravel's `config/hashing.php` defaults to `driver => env('HASH_DRIVER', 'bcrypt')`.
  - Bcrypt verified `str_repeat('a',72).'X'` against a hash of `str_repeat('a',72).'Y'`, which proves its 72-byte
    truncation.
  - Benchmark on this machine (Argon2id, p=1, average of 5):

    | Memory and time cost | Time |
    |---|---|
    | 64 MiB, t=4 | ~200 ms |
    | 64 MiB, t=3 | ~173 ms |
    | 46 MiB, t=2 | ~82 ms |
    | 19 MiB, t=2 | ~32 ms |

  - `SessionGuard::attempt` and `validate` run inside a `Timebox` of `auth.timebox_duration`, which defaults to
    200,000 µs.
- **Decision [Proposed]**:
  - Publish `config/hashing.php` with the driver **hard-set** to `argon2id` (not an env default that could fall
    back to bcrypt). `argon.threads = 1` is required: the libsodium Argon2 implementation supports only one
    thread.
  - Use `ARGON_MEMORY=65536` (64 MiB) and `ARGON_TIME=2`. This exceeds the OWASP minimum (19 MiB, t=2) and is
    expected to verify in about 110–130 ms, well inside the 200 ms timebox, so wrong-password and unknown-email
    responses stay time-equalized (FR-055). The implementation task re-benchmarks and records the final values,
    keeping verification ≤ 150 ms.
  - Keep `verify => true`, so a non-Argon2id hash fails loudly, and `rehash_on_login => true`.
  - Tests set `ARGON_MEMORY=1024` and `ARGON_TIME=1` in `phpunit.xml` (the analogue of the existing
    `BCRYPT_ROUNDS=4`) for speed. A dedicated test asserts `Hash::info($hash)['algoName'] === 'argon2id'`, and that
    two 128-character passwords differing only after byte 72 do **not** verify against each other.
- **Alternatives**:
  - Bcrypt: it silently truncates at 72 bytes, and a 128-character Unicode password can be up to 512 bytes, so it
    conflicts with D-AUTH.3. Rejected.
  - Bcrypt with a pre-hash: custom security code. Rejected.
  - Laravel's Argon defaults (t=4, about 200 ms): these consume the whole timebox. Rejected.

## R13. Common-password blocklist (D-AUTH.3, OD-4)

- **Decision [Proposed, needs approval]**:
  - **Source**: a password list from the SecLists project (`danielmiessler/SecLists`,
    `Passwords/Common-Credentials/`), pinned to one commit. The repository is MIT-licensed. One downstream project
    records its derived password list being relicensed from CC BY-SA to MIT. The implementation task MUST read
    `LICENSE` at the pinned commit and record it, because an older OWASP wiki page cites CC BY-SA 3.0.
  - **Filtering**: only entries of 12–128 characters can ever matter, because shorter passwords already fail the
    length rule. The file is filtered to that range, lowercased, and de-duplicated. This keeps it small.
  - **Storage**: `backend/resources/security/common-passwords.txt`, plus `common-passwords.README.md` (source URL,
    commit hash, licence, filter command, entry count, review date, and maintenance owner).
  - **Approval conditions (OD-4)**:
    - the licence applicable to the **exact file** is verified, not only the repository licence
    - attribution and notices are preserved
    - reasonable size
    - filtering must not drop relevant entries: lowercase, and the filter keeps exactly 12–128 code points, with
      internal spaces preserved
    - no runtime download
    - no password logging
    - if licensing cannot be established, **stop** and do not commit the file
  - **Rule**: a custom `App\Rules\NotCommonPassword` validation rule. It lowercases the candidate with
    `mb_strtolower` and checks it against a set loaded once per request, keyed by line, with no regex. It runs only
    at registration.
  - **Maintenance**: review at each release, and replace with broader compromised-password screening before public
    release (spec assumption).
- **Alternatives**:
  - Laravel `Password::uncompromised()`: this calls the HIBP API, an external service with network and privacy
    implications. It belongs to the pre-release screening work, not this increment. Rejected.
  - An in-database list: unnecessary. Rejected.
  - Bundling the list into the frontend: it would leak list size and cost to every page. Rejected.
- **Not adopted**: extra context checks (password equals email, repeated characters). They are reasonable, but they
  are not in D-AUTH.3. They can be added later by decision.

## R14. Migrations and existing data (D-AUTH.2)

- **Decision [Proposed]**: three new migrations. The applied default migration is never edited.
  1. `xxxx_update_users_table_for_accounts`:
     - drop `name`
     - add `status` `VARCHAR(32) NOT NULL DEFAULT 'active'`, after `password`
     - add `remember_expires_at` `TIMESTAMP NULL`, after `remember_token` (only if OD-1 is approved)
     - `down()` re-adds `name` as nullable and drops the new columns; dropped values cannot be restored, and this is
       documented in the migration
  2. `xxxx_create_user_profiles_table`: `id`, `user_id` (`foreignId` → `users.id`, **unique**,
     `cascadeOnDelete`), `first_name` `VARCHAR(100)`, `last_name` `VARCHAR(100)`, and timestamps.
  3. Sanctum's published `create_personal_access_tokens_table`.
- **Existing data**: 0 users as of 2026-12-07 [Confirmed], so no backfill is needed. Immediately before
  `php artisan migrate` (PC-3), the implementer re-runs the read-only row count. If any user rows exist, **stop and
  ask**: splitting `name` into first and last names is lossy and needs an owner decision.
- **Dependents updated in the same change**: `User` model fillable, `UserFactory` (no `name`; a
  `UserProfile` created through a `has` relationship state), `DatabaseSeeder` (fictional `Test User` with a
  profile).
- **Email column**: the existing `VARCHAR(255)` with a unique index already meets FR-048. No change is needed.
- **Alternatives**:
  - Editing the applied create-users migration with `migrate:fresh`: destructive and violates D-AUTH.2. Rejected.
  - Keeping `name` as a derived field: duplicates profile data. Rejected.

## R15. Models, relationships, protected attributes, status

- **Decision [Proposed]**:
  - `User`:
    - `#[Fillable(['email', 'password'])]` only (FR-044).
    - `#[Hidden(['password', 'remember_token', 'remember_expires_at'])]`.
    - Casts: `email_verified_at` datetime, `remember_expires_at` datetime, `password` hashed. `status` is **not**
      enum-cast: an enum cast would throw on an unknown stored value, turning bad data into a 500.
    - Relationships: `hasOne(UserProfile::class)` as `profile`.
    - Helper: `isActive()`, defined as `AccountStatus::tryFrom($this->status) === AccountStatus::Active`, so unknown
      values **fail closed** (OD-2).
    - `status` is never filled. It relies on the database default, and tests set it with `forceFill` or factory
      states.
  - `UserProfile`: `#[Fillable(['first_name', 'last_name'])]`, `belongsTo(User::class)`. `user_id` is set only
    through `$user->profile()->create(...)`.
  - `App\Enums\AccountStatus` (string-backed): `Active = 'active'` and `Suspended = 'suspended'` (OD-2). The enum
    is the single source of allowed values. No database enum type is used, so the `VARCHAR(32)` stays flexible.
- **Alternatives**:
  - `$guarded = []`: unsafe.
  - A status lookup table: premature.

## R16. Validation and normalization (FR-046 to FR-049, FR-054)

- **Framework facts [Confirmed]**:
  - Global `TrimStrings` trims all inputs except `password`, `password_confirmation`, and `current_password`, using
    Unicode-aware whitespace.
  - Global `ConvertEmptyStringsToNull` follows it.
  - Laravel `min`/`max` on strings use `mb_strlen` (code points).
- **Decision [Proposed]**:
  - `RegisterRequest` and `LoginRequest` Form Requests.
    - `prepareForValidation()` explicitly trims and lowercases `email` (`Str::lower`), and trims names. This makes
      it explicit and tested, and does not rely solely on global middleware.
    - Passwords are never touched.
  - Register rules:
    - `first_name` and `last_name`: `required|string|max:100`, plus a `not_regex` rejecting `\p{Cc}` and the
      bidirectional controls U+202A–U+202E and U+2066–U+2069.
    - `email`: `required|string|max:255|email:rfc|unique:users,email`.
    - `password`: `required|string|min:12|max:128|confirmed`, plus `new NotCommonPassword`.
    - Only `validated()` data is used, so extra fields are ignored (FR-044).
  - Login rules:
    - `email`: `required|string|email:rfc|max:255`.
    - `password`: `required|string|max:1024`.
    - `remember`: `sometimes|boolean`.
  - Error message wording is set in the Form Requests to match the existing frontend copy style, for example
    "Use at least 12 characters." and "Choose a less common password."
- **Frontend mirror (UX only)**:
  - Password length uses code-point counting (`Array.from(value).length`), not UTF-16 `length`.
  - Password inputs get **no** `maxLength`: a cap could silently truncate a pasted password. Over-long input
    produces a message instead.
  - `EMAIL_MAX` becomes 255. Names keep `maxLength={100}`, which counts UTF-16 units and is therefore at most as
    permissive as the server.
- **Unicode normalization**: none, per D-AUTH.3 ("never modified"). The limitation is documented in the spec edge
  cases.

## R17. Development-only registration (FR-052)

- **Decision [Proposed]**:
  - `config/brightpath.php` → `'dev_registration' => (bool) env('BRIGHTPATH_DEV_REGISTRATION', false)`.
  - The check `app()->environment('local') && config('brightpath.dev_registration') === true` runs in
    `RegisterRequest::authorize()`. A false result produces the 403 body `{"message": "Registration is not
    available."}`.
  - Tests cover all four combinations of environment (`local`, other) and flag (on, off), by overriding the
    application environment and config inside each test.
- **Why not frontend-only or env-name-only**: D-AUTH.7 requires both conditions to be enforced in Laravel.

## R18. Session configuration (FR-059)

- **Decision [Proposed]**:
  - `SESSION_DRIVER=database` (unchanged) and `SESSION_LIFETIME=120` (unchanged).
  - `SESSION_EXPIRE_ON_CLOSE=false`.
  - `SESSION_SAME_SITE=lax` (framework default, now stated explicitly in `.env.example`).
  - `SESSION_HTTP_ONLY=true` (default).
  - `SESSION_SECURE_COOKIE`: `false` for local http, `true` required in production (documented in
    `.env.example` and quickstart).
  - `SESSION_DOMAIN`: null locally, giving a host-only `localhost` cookie. Cookies ignore ports, so
    `localhost:3000` and `localhost:8000` share it. Production uses a shared parent domain, decided at deployment
    (hosting is deferred).
  - Session regeneration uses `$request->session()->regenerate()` after register and login.
  - Sign Out runs `Auth::guard('web')->logout()`, then `session()->invalidate()`, then `session()->regenerateToken()`.
- **Note**: `XSRF-TOKEN` is deliberately not HTTP-only, so the SPA can echo it. "HTTP-only authentication
  cookies" (D-AUTH.7) applies to the session and `remember_web_*` cookies.

## R19. Remember Me and server-side 30-day limit (FR-058, OD-1)

- **Framework facts [Confirmed in installed `SessionGuard`]**:
  - The recaller cookie holds `id|remember_token|hmac(password_hash)`, encrypted with `APP_KEY`.
  - The default cookie lifetime is `576000` minutes (400 days). It is overridable per guard with
    `auth.guards.web.remember` (minutes), read in `AuthManager`.
  - `ensureRememberTokenIsSet` **reuses** an existing token, so one token is shared by all remembered devices.
  - `logout()` cycles the token, which revokes remembered sign-in on all devices.
  - The token row has no timestamp, so nothing server-side bounds its age.
  - Changing the password invalidates the cookie, through the HMAC of the password hash.
- **Decision [Proposed; OD-1 approval required]**:
  1. Set `auth.guards.web.remember = 43200` (30 days) for the cookie lifetime.
  2. Add `users.remember_expires_at` (nullable).
  3. On Sign In with `remember=true`, before `Auth::login($user, true)`:
     - if `remember_expires_at` is null or past, clear `remember_token`, so the guard issues a fresh one, and set
       `remember_expires_at = now()->addDays(30)`
     - otherwise keep the existing token **and** expiry, so another device never extends the window
  4. Middleware `EnsureRememberedLoginIsCurrent`, on authenticated routes. It acts **only on remember-derived
     sessions**: sessions established by a password Sign In are never affected by it, even though their
     `remember_expires_at` may be null.
     - When `Auth::guard('web')->viaRemember()` is true on this request, it copies the user's
       `remember_expires_at` into the session as `auth.remembered_until`. A null value counts as already expired.
     - On every request where the session holds `auth.remembered_until`, if that value or the user's current
       `remember_expires_at` is null or past, it:
       - cycles the token (`remember_token = null`), clears `remember_expires_at`
       - logs out, invalidates the session
       - returns 401

     This bounds both the recaller cookie and any session it created at 30 days from issuance. A test asserts that
     an ordinary (non-remembered) session is unaffected.
  5. Sign Out (Laravel `logout()`) cycles the token, and also clears `remember_expires_at`.
- **Revision after approval (2026-12-07, OD-1 approved; supersedes step 4's placement)**: re-reading
  `SessionGuard::user()` showed that recaller restoration runs on **any** route that resolves the user, including
  guest-only Sign In. If expiry were checked only in middleware on protected routes, an expired cookie could still
  restore a session and make `/login` answer 409. The design is therefore split as follows:
  - **(a)** `App\Auth\RememberAwareUserProvider extends EloquentUserProvider` (registered with `Auth::provider`,
    selected in `config/auth.php`) overrides `retrieveByToken()`. It returns `null` unless the parent matches **and**
    `remember_expires_at` is non-null and in the future.
    - Expired or missing-expiry credentials therefore never restore authentication anywhere.
    - This is the framework's supported extension point, not custom cookie parsing.
  - **(b)** The middleware `EnsureRememberedLoginIsCurrent` runs **first in the whole `v1/auth` group** (only when
    the request has a session). When `viaRemember()` is true, it stores `auth.remembered_until`. When that marker
    exists and has passed, it logs out, invalidates the session, and regenerates the token. The request then
    continues as a guest: protected routes answer 401, guest routes proceed normally. Ordinary sessions carry no
    marker and are never touched.
  - **(c)** Suspension is not checked in the provider. A suspended account's recaller may restore a session, but
    `account.active` on protected routes then answers 403, cycles the token, and ends the session. This keeps the
    "restricted" message, and suspension overrides Remember Me.
  - **(d)** A new remembered Sign In after expiry clears the old token first, so the guard issues a fresh one, and
    the old cookie can never become valid again.
- **Complexity note (reported)**: about 40 lines of custom middleware and controller logic around a framework
  mechanism. Tests:
  - expired-expiry refusal, using time travel
  - no extension from a second device
  - Sign Out revocation
  - a restricted account with a valid cookie
- **Alternatives**: cookie expiry only (does not meet D-AUTH.7), a custom token encoding (custom security code),
  a per-device remember table (a new table that D-AUTH.2 does not allow), and dropping Remember Me (not approved).
  All rejected.

## R20. Account status enforcement on existing sessions (FR-056, FR-060)

- **Decision [Proposed]**:
  - **Sign In**: `Auth::guard('web')->validate($credentials)` runs inside the timebox.
    - On failure: record a failure hit and return 401.
    - On success: take `getLastAttempted()`. If the user is not active, return 403 `{"message": "This account
      can't be used to sign in right now."}` with no session. Otherwise run the remember logic (R19), then
      `Auth::login($user, $remember)` and `session()->regenerate()`.
    - `validate()` does not rehash on login. That is acceptable: hashes are new and parameters are fixed
      [Verify, and note it].
  - **Middleware `EnsureAccountIsActive`** (alias `account.active`), after `auth:sanctum` on every authenticated
    route. If the user is not active, it:
    - cycles the remember token
    - logs out the `web` guard
    - invalidates the session and regenerates the token
    - returns 403 `{"message": "This account can't be used right now."}`

    Both ordinary and recaller-restored sessions pass through it.
- **Alternatives**:
  - `Auth::attemptWhen` with a status callback: cannot distinguish 401 from 403. Rejected.
  - Checking status only at login: violates D-AUTH.7. Rejected.

## R21. Rate limiting (FR-067)

- **Decision [Proposed]**: named limiters in `AppServiceProvider::boot()`:

  | Limiter | Rule |
  |---|---|
  | `csrf` | `Limit::perMinute(60)->by($request->ip())` |
  | `login` | `Limit::perMinute(30)->by($request->ip())` (attempts) |
  | `register` | `Limit::perMinute(5)->by($request->ip())` |
  | `auth-me` | `Limit::perMinute(120)->by('user:'.$request->user()->id)` |
  | `logout` | `Limit::perMinute(10)->by('user:'.$request->user()->id)` |

  - Each limiter is applied as route middleware `throttle:<name>`, placed after `auth:sanctum` where it is keyed by
    user.
  - **Failure limit (5 per minute per email and address)**: in the login controller, key
    `'login-fail:'.sha1(normalizedEmail).'|'.ip`.
    - Before validating credentials, check `RateLimiter::tooManyAttempts($key, 5)`. If over the limit, return 429
      with `Retry-After` set to `availableIn`.
    - On a credential failure, call `RateLimiter::hit($key, 60)`.
    - On success, call `clear($key)`.
    - The email is hashed in the key, so it never appears in cache keys or logs.
  - The framework `ThrottleRequests` already returns 429 with `Retry-After` and `X-RateLimit-*` headers, rendered as
    JSON for `api/*` [Confirmed: `shouldRenderJsonWhen` in `bootstrap/app.php`].
  - All limits are rolling one-minute windows. No permanent lockout exists.
- **CSRF route throttling**: Sanctum registers `/sanctum/csrf-cookie` itself. Plan: call `Sanctum::ignoreRoutes()`
  in `AppServiceProvider::register()`, then re-register `GET /sanctum/csrf-cookie` →
  `Laravel\Sanctum\Http\Controllers\CsrfCookieController@show` with `web` + `throttle:csrf`, keeping the 204
  [Verify `ignoreRoutes` and the controller name in v4.5].
- **Test environment**: the cache is `array` in tests, so limiters are isolated per test.

## R22. CORS, CSRF, cookies, and hostnames (FR-068, FR-069)

- **Framework facts [Confirmed]**:
  - The framework default CORS config is `allowed_origins ['*']` with `supports_credentials false`. A
    credentialed SPA therefore fails, and a wildcard is not allowed (D-AUTH.7).
  - `HandleCors` is in the global middleware stack.
  - Laravel's `ValidateCsrfToken` **skips verification while running unit tests**, so 419 cannot be exercised in
    PHPUnit.
- **Decision [Proposed]**:
  - Publish `config/cors.php` with:
    - `paths ['api/*', 'sanctum/csrf-cookie']`
    - `allowed_origins` from `FRONTEND_URL`, comma-separated, local `http://localhost:3000`
    - `allowed_methods ['GET', 'POST']`
    - `allowed_headers ['Accept', 'Content-Type', 'X-Requested-With', 'X-XSRF-TOKEN']`
    - `supports_credentials true`
    - `max_age 0`
  - CSRF uses the Sanctum flow:
    1. `GET /sanctum/csrf-cookie` sets `XSRF-TOKEN`.
    2. The client sends it back as `X-XSRF-TOKEN` on POST.
    3. There are no `validateCsrfTokens(except: ...)` entries.
  - The frontend and backend both use the hostname `localhost` (`APP_URL=http://localhost:8000`,
    `NEXT_PUBLIC_API_URL=http://localhost:8000`, browsing at `http://localhost:3000`). Mixing in `127.0.0.1` breaks
    cookie sharing and Sanctum's stateful detection.
  - Development services bind to localhost only: `php artisan serve` defaults to `127.0.0.1`. `next dev` and
    `next start` use `-H localhost` if the default exposes the LAN, which is checked at implementation [Verify].
- **Verification**: CSRF (419) and CORS behaviour are verified at HTTP and browser level, against the running
  servers (quickstart section H, and the browser script).

## R23. API conventions (FR-062 to FR-066)

- **Decision [Proposed]**:
  - **Routes**: in `routes/api.php`, the group `Route::prefix('v1/auth')->middleware('auth.no-store')`.
  - **Controllers**: single-action, in `app/Http/Controllers/Api/V1/Auth/`: `RegisterController`,
    `LoginController`, `CurrentUserController`, `LogoutController`. There is no service or repository layer;
    the registration transaction is a `DB::transaction` closure in the controller.
  - **Resource**: `App\Http\Resources\UserResource` returns exactly `id`, `email`, `email_verified_at`
    (ISO-8601 or null), `status`, and `profile: {first_name, last_name}`. Responses are wrapped as
    `{"message": ..., "data": {...}}` for register and login, and `{"data": {...}}` for me, with
    `JsonResource::$wrap = 'data'` as the default.
  - **409 guest-only**: custom middleware `EnsureGuest` (alias `guest.api`) returns
    `{"message": "You're already signed in."}` with 409 when `Auth::guard('web')->check()`. Laravel's `guest`
    middleware redirects with 302 instead, which is unsuitable for a JSON API. *Superseded 2026-12-08: 409 only
    for an active account; see "Final review findings" and plan.md D-10.*
  - **Generic 500**: in `bootstrap/app.php` `withExceptions`, render any non-HTTP exception on `api/*` as
    `{"message": "Something went wrong. Please try again."}` with status 500, **regardless of `APP_DEBUG`**. The
    exception is still reported to the log with no request payload, since passwords are never in exception
    context. HTTP, validation, auth, and throttle exceptions keep their framework rendering.
  - **401 for guests**: ensured by always sending `Accept: application/json` from the client. In addition, guest
    redirects are configured with `redirectGuestsTo(fn () => null)` for `api/*`, so a missing `login` route can
    never cause a 500 [Verify against `Authenticate::redirectTo` in 13.x].
  - **Cache headers**: middleware `PreventResponseCaching` (alias `auth.no-store`) sets
    `Cache-Control: no-store, private` and `Pragma: no-cache` on every `/api/v1/auth/*` response.
    `SetCacheHeaders` is not used, because it skips non-GET responses [Confirmed].
- **Status precedence** (documented in the contract), first match wins:
  419 CSRF → 429 throttle → 401 not authenticated (protected routes) → 409 already authenticated (guest routes) →
  403 (registration disabled, account restricted) → 422 validation → 401 bad credentials → success.
  *Since 2026-12-08: the 409 applies to active accounts only, and logout no longer answers 403
  (contracts/auth-api.md).*

## R24. Duplicate-email disclosure (FR-053, OD-3)

- **Analysis**: D-AUTH.4 requires immediate sign-in after registration, and email delivery is out of scope. So the
  enumeration-resistant pattern (always "check your inbox") cannot be implemented without faking success.
- **Decision [Approved, OD-3, local development]**: a 422 field error, worded exactly "This email address cannot be
  used to create an account. If you already have an account, please sign in." A concurrent duplicate (a
  `UniqueConstraintViolationException` inside the transaction) is mapped to the same 422.
  - *The originally proposed wording, "…can't be used… If it's yours, sign in instead.", was superseded by the
    owner's text.* It is mitigated by the 5-per-minute registration limit and the local-only
  restriction, and recorded as a public-release prerequisite (revisit with email verification).

## R25. Frontend API client (D-AUTH.6, FR-074, FR-077, FR-078)

- **Decision [Proposed]**: `frontend/src/lib/api.ts`, using native Fetch and no new dependency.
  - `API_URL = process.env.NEXT_PUBLIC_API_URL`. The value is inlined at build time [Confirmed: installed Next.js
    docs, environment-variables guide], so changing it requires a rebuild. A missing value fails loudly in
    development.
  - Every request sets:
    - `credentials: 'include'`, `cache: 'no-store'`
    - `Accept: application/json`, `X-Requested-With: XMLHttpRequest`
    - JSON body and `Content-Type` for POST
    - `X-XSRF-TOKEN` from `decodeURIComponent(XSRF-TOKEN cookie)` on POST
    - an `AbortController` timeout (15 s)
  - `ensureCsrf()`: `GET /sanctum/csrf-cookie` before login and register when there is no `XSRF-TOKEN` cookie.
  - **Results** use a typed union:
    - `ApiError {status, message, errors?, retryAfter?}` for HTTP errors
    - `NetworkError` for failures and timeouts, where the outcome is **unknown**
  - **Retry policy**: on 419 only, refresh the CSRF cookie once and resend once. A 419 is raised by CSRF middleware
    before the controller runs, so the outcome is certain. Never retry on a network error, timeout, 5xx, or 429.
  - Nothing is ever logged and nothing is written to Web Storage. Request bodies are built from explicit field
    lists, never by spreading form state. In particular, `acceptTerms` is never sent (FR-046).
- **Rejected**: Axios (a dependency, D-AUTH.6), SWR or TanStack Query (a dependency), and a Next.js Route Handler
  proxy (an extra hop that changes the cookie domain model and is not required).

## R26. Authentication state, guards, and bfcache (FR-070, FR-071, FR-080)

- **Decision [Proposed]**:
  - **`AuthProvider`**: `frontend/src/components/auth/AuthProvider.tsx`, a client component in the root layout.
    - It holds `{status: 'loading' | 'authenticated' | 'unauthenticated' | 'error', user, reason?}`.
    - On mount it runs `GET /api/v1/auth/me`:
      - 200 → authenticated
      - 401 → unauthenticated
      - 403 → unauthenticated, with reason `restricted`
      - 429, 5xx, or network failure → error
    - It exposes `register`, `login`, `logout`, `refresh`, and `retry`, through a `useAuth()` hook.
    - It re-checks on `pageshow` with `persisted` (bfcache) and on `visibilitychange` back to visible, throttled to
      once per 30 s.
  - **Guards** (client components, user-experience only):
    - `RequireAuth`, in `(dashboard)/layout.tsx`:
      - loading → a neutral skeleton with no personal data
      - unauthenticated → `router.replace('/login')`
      - error → an error panel with Try again
      - authenticated → children
    - `RedirectIfAuthenticated`, in `(auth)/layout.tsx`: authenticated → `router.replace('/dashboard')`. Otherwise
      the existing pages render.
  - `router.replace` is used, so Back never returns to a guarded redirect step. Redirects are fixed internal paths;
    no `?next=` parameter is introduced, which avoids open-redirect risk [Confirmed: the docs warn about untrusted
    URLs in `router.replace`].
  - **After Sign Out**: state is set to unauthenticated before `router.replace('/login')`, so a bfcache-restored
    dashboard re-renders with no user data and its `pageshow` check redirects.
  - **Server rendering**: the `/dashboard` HTML is a static shell containing no personal data. Private data is
    fetched client-side with `cache: 'no-store'`, so no private information enters any static or shared output.
- **Rejected**:
  - A Next.js `proxy.ts` cookie check: the session cookie is HTTP-only and opaque, so it could only test presence.
    It adds little and is not required.
  - Redux or Zustand: not approved.

## R27. Dashboard design (FR-072)

- **Decision [Proposed]**:
  - A new route group, `src/app/(dashboard)/`, with its own `layout.tsx`. It contains:
    - a compact top bar: `Logo` linking to `/`, the user's first name, and a Sign Out button using the existing
      `.btn` styles
    - a `<main id="main">` with a skip link
  - `dashboard/page.tsx`: a server component holding metadata only (`title: "Dashboard"`,
    `robots: { index: false }`), rendering `<DashboardView/>` (client).
  - **Content**: the `h1` "Welcome, *{first name}*" in the Newsreader italic-accent voice. Below it is one white
    card in the landing-page card language, with a description list:
    - Name
    - Email
    - Account status ("Active")
    - Email ("Not verified": "Email verification isn't available yet in this preview.")

    A quiet preview note follows: "BrightPath is in development. Bookings, messages, and payments aren't available
    yet."
  - It uses the `sky` band treatment from the auth layout for brand continuity. There are no statistics and no
    placeholder widgets.
  - **States**: loading skeleton, error and retry panel, and signed-in content. `aria-busy` is set during loading.
    Sign Out shows a busy label, "Signing out…".
  - Impeccable `critique` and `audit` may be run without `init` (as in Increment 1). Taste Skill is not invoked.
- **Rejected**: reusing the full site header on the dashboard (it carries "Sign In / Sign Up" and Tutor wording),
  and fabricated widgets (FR-072).

## R28. Backend test strategy and isolation (TR-010 to TR-014, TR-020)

- **Decision [Proposed]**:
  - PHPUnit feature tests in `backend/tests/Feature/Auth/`:
    - `RegistrationTest`, `RegistrationAvailabilityTest`, `PasswordPolicyTest`
    - `LoginTest`, `LoginRateLimitTest`, `RememberMeTest`
    - `CurrentUserTest`, `AccountStatusTest`
    - `LogoutTest`, `SessionStoreTest`
    - `ApiResponseSafetyTest`, `RouteInventoryTest`, `PasswordHashingTest`
  - Unit tests in `tests/Unit/`: `NotCommonPasswordTest`, `AccountStatusEnumTest`.
  - Every feature test uses `RefreshDatabase` on SQLite `:memory:` (`phpunit.xml`), and sends
    `Origin: http://localhost:3000` and `Accept: application/json`, so Sanctum treats requests as stateful.
  - `SessionStoreTest` switches `session.driver` to `database` (the in-memory `sessions` table) to prove:
    - the old session row is gone after regenerate and invalidate
    - an old session ID cookie is not authenticated
  - Before each run, check isolation: `php artisan about --only=cache` shows Config NOT CACHED, no `DB_*`
    variables are set, and no `.env.testing` exists. Then run `composer test`, which clears config.
  - **Atomicity**: the rollback test registers a `UserProfile::creating` listener that throws, then asserts a 500
    response and zero `users` rows.
  - **Not provable in PHPUnit**: 419 (CSRF bypassed in unit tests), real cookie flags in a browser, and CORS
    preflight from a different origin. These are covered by quickstart section H and the browser script.
  - **MySQL-specific items** (TR-020):
    - `utf8mb4_unicode_ci` is case- and **accent**-insensitive, so `josé@…` and `jose@…` collide in MySQL but not
      SQLite. Validation and the constraint agree (both query MySQL), so the user gets a 422, not a 500. This is
      accepted and documented.
    - Foreign-key cascade on InnoDB.
    - `VARCHAR(100)` character semantics under utf8mb4.
    - Strict-mode rejection of over-long values (validation prevents this).
    - These are verified non-destructively against `brightpath_dev`, with fictional accounts, during quickstart
      section G. A dedicated MySQL test database remains optional and needs approval.

## R29. Browser verification harness (TR-015, TR-016, OD-5)

- **Evidence [Confirmed]**: the Increment 1 harness (`verify.mjs`, about 37 KB) sits in an earlier session's
  temporary scratchpad, outside the repository, and may be deleted at any time.
  - It uses no dependencies: it drives headless Chrome over CDP with Node's built-in `WebSocket`.
  - It takes the base URL, Chrome path, and profile directory as arguments.
  - It has no hardcoded machine paths or secrets.
- **Decision [Proposed; OD-5]**:
  - Version-control an adapted copy at **`frontend/scripts/verify-auth.mjs`** (path set by the owner at approval),
    not added to `package.json` scripts, so no tooling change is made.
  - Approval conditions:
    - temporary Chrome profiles are deleted on exit
    - a nonzero exit code when any required check fails
    - no credential logging
    - unique fictional accounts per run
    - no destructive database cleanup
  - Changes in the adapted copy:
    - Increment 1 checks that asserted "no network requests" and "not yet available" notices are replaced by
      Increment 2 expectations.
    - New checks are added for:
      - the real flows
      - cookie flags (`Network.getCookies`: `HttpOnly` on the session and `remember_web_*` cookies, `SameSite=Lax`)
      - no credentials in URL or Web Storage, using a marker password
      - CSRF tampering by deleting `XSRF-TOKEN` and asserting recovery
      - an offline backend (stop `artisan serve`, then assert the Try again panel)
      - Back after Sign Out
      - a refused CORS preflight from a second origin, using a `fetch` from `about:blank`
  - Fictional accounts are generated per run (`demo+<timestamp>@example.com`).
  - The script must pass `npm run lint`. It never runs against production.
- **Alternative**: keep the harness in the scratchpad. This risks loss, and its results could not be reproduced.

## R30. Environment configuration and ignore rules (FR-078)

- **Decision [Proposed]**:
  - **`frontend/.gitignore`**: append `!.env.example` after line 34. This is a narrow negation, and every other
    `.env*` file stays ignored.
  - **`frontend/.env.example`** (new, committed): `NEXT_PUBLIC_API_URL=http://localhost:8000`, with a comment that
    the value is public and must never hold secrets.
  - **`backend/.env.example`** (update, empty secrets): add `FRONTEND_URL=http://localhost:3000`,
    `SANCTUM_STATEFUL_DOMAINS=localhost:3000`, `BRIGHTPATH_DEV_REGISTRATION=false`, `SESSION_SAME_SITE=lax`,
    `SESSION_SECURE_COOKIE=false` (with a production note), `ARGON_MEMORY=65536`, `ARGON_TIME=2`, and
    `ARGON_THREADS=1`.
  - **Local `.env` files**: `backend/.env` and `frontend/.env.local` are updated by the developer, or by Claude
    only with explicit approval, without displaying values.
  - **`APP_URL`**: already `http://localhost:8000` in `.env.example`.
- **PC-1 (credential rotation)**: rotating `APP_KEY` invalidates existing encrypted cookies and sessions. There are
  0 sessions now, so this has no impact. It must happen **before** Increment 2 data exists.
  - **Confirmed by the project owner, 2026-12-07.**

## R31. Email column collation (FR-081; owner safeguard at approval)

- **Evidence [Confirmed]**: `users.email` uses `utf8mb4_unicode_ci`, which is case- **and accent-insensitive**
  (and PAD SPACE). The approved identity policy is: trim, lowercase, preserve dots and `+suffix`, then uniqueness on
  the normalized value. Under the current collation, MySQL would also equate `josé@…` with `jose@…`. That is an
  extra equivalence that the policy does not define, and SQLite tests would not reproduce it.
- **Decision**:
  - A new migration changes **only** `users.email` to `utf8mb4_bin` on MySQL. It uses an explicit
    `ALTER TABLE … MODIFY email VARCHAR(255) NOT NULL COLLATE utf8mb4_bin`, guarded to the `mysql` driver. The
    unique index is kept. The database and the other columns are unchanged.
  - With binary comparison, uniqueness is exactly "equal normalized value", which matches the policy.
  - Normalization is applied centrally by a `User::email` attribute mutator (trim + `Str::lower`), as well as in
    the Form Requests, so no write path can store a non-normalized email.
  - `unique:users,email` validation queries the same column, so validation and the constraint agree, and the
    database stays authoritative.
- **Why `utf8mb4_bin` rather than `utf8mb4_0900_bin`**: both exist in MySQL 8.4. `utf8mb4_bin` is PAD SPACE, but
  emails are always trimmed, so that difference never matters. It is the conventional, widely supported binary
  collation.
- **Not changed**: Unicode normalization forms (NFC/NFD) are not applied to email, consistent with "lowercase only".
  `email:rfc` validation decides whether non-ASCII addresses are accepted at all. The accepted behaviour is
  recorded in quickstart L2.
- **Not a material identity-policy change**: binary comparison implements the approved policy exactly, without
  adding or removing any normalization step.

## R32. Timing evaluation (FR-055; owner safeguard)

- **Framework fact [Confirmed]**: `SessionGuard::validate()` runs inside `Timebox::call(..., 200000 µs)` and calls
  `returnEarly()` only on success.
  - An unknown email skips hashing.
  - A wrong password runs Argon2id verification.

  Both are padded to about 200 ms if they finish sooner. The padding cannot hide a verification that takes longer
  than 200 ms.
- **Plan**: implementation measures about 20 sequential wrong-password and unknown-email Sign In requests against
  the running local server (fictional account), and reports the medians and spread. If verification exceeds the
  timebox, the result is reported. Hashing is **not** weakened to fit (owner safeguard); raising
  `auth.timebox_duration` is the change that would be proposed instead, for approval.

## Increment 2 implementation findings (2026-12-07/08)

Outcomes of the [Verify] items and the measurements taken during `/speckit-implement`. Deviations from the plan are
listed in plan.md, "Implementation Notes and Deviations".

### [Verify] outcomes against the installed source (Sanctum v4.5.0, Laravel 13.44.1)

| Item | Finding |
|---|---|
| R11 `statefulApi()` | **Confirmed.** It adds `EnsureFrontendRequestsAreStateful`, which runs cookie encryption, `StartSession`, `ValidateCsrfToken`, and Sanctum's `AuthenticateSession` for requests from `SANCTUM_STATEFUL_DOMAINS`. |
| R11 bearer tokens | **Confirmed.** `User` has no `HasApiTokens`, so Sanctum's guard never authenticates a bearer token. The `personal_access_tokens` table exists (migrated), so a stray `Authorization` header gets 401, not 500 (`CurrentUserTest`). |
| R12 benchmark | **Measured** (T051) with 64 MiB, t=2, p=1, n=15 after warm-up: hashing median **84.6 ms** (82.5–94.2), verification median **86.6 ms** (81.8–93.5). This is within the ≤ 150 ms target and the 200 ms timebox. The approved parameters were kept. |
| R20 `SessionGuard::validate` | **Confirmed.** It runs inside the 200,000 µs `Timebox` and calls `returnEarly()` only on success. It does not rehash; `rehash_on_login` applies to `attempt()`. Acceptable, because the parameters are fixed and every hash is new. |
| R21 `Sanctum::ignoreRoutes()` | **Not present in v4.5.** Sanctum registers its routes only when `config('sanctum.routes')` is not `false`. The controller is `Laravel\Sanctum\Http\Controllers\CsrfCookieController@show`. Implemented as plan.md D-1. |
| R21 middleware order | **Finding.** Laravel's middleware priority list moves `Authenticate` and `ThrottleRequests` ahead of group middleware that is not in the list. Implemented as plan.md D-2 and asserted by `RouteInventoryTest`. |
| R22 CSRF in tests | **Corrected.** `ValidateCsrfToken` skips only when the environment is `testing`. With `APP_ENV=local` in the test, 419 is provable in PHPUnit (`CsrfProtectionTest`), in addition to the browser checks. |
| R22 bind addresses | **Confirmed.** `php artisan serve` binds `127.0.0.1`; `next start -H localhost` reports only `localhost`. The quickstart now uses `-H localhost`. |
| R22 CORS refusal | **Finding.** With exactly one allowed origin, Laravel's CORS handler returns that configured origin for every request, so a foreign-origin preflight receives `Access-Control-Allow-Origin: http://localhost:3000`, which the browser rejects. It never echoes the foreign origin or `*`. The contract and quickstart H4 wording were corrected. |
| R22 `Retry-After` | **Finding.** It is not a CORS-safelisted response header; it is now listed in `exposed_headers`. |
| R23 guest redirect | **Confirmed.** With `redirectGuestsTo(fn () => null)` and JSON requests, an unauthenticated API call gets a 401 JSON response and never needs a `login` route. |
| R26 bfcache | **Defect found and fixed.** The plan assumed the signed-out document would be the one restored. The harness showed that Back can restore a *different* document still holding the account (it had navigated away while signed in). `AuthProvider` now clears the account on `pagehide` with `persisted`, committed synchronously, so the cached page never contains account data (plan.md D-6). Verified with Chrome reporting a real back/forward-cache restore. |
| R29 harness | **Implemented** at `frontend/scripts/verify-auth.mjs` (110 checks). The CORS refusal is checked by an HTTP preflight from Node rather than from `about:blank`. The backend outage is simulated per request by DevTools request interception instead of stopping `artisan serve`. |
| R31 / L2 | **Confirmed** through the API: `josé.demo+…` is never treated as a duplicate of `jose.demo+…`, and a different-case duplicate is rejected with the OD-3 message (422). The accepted outcome for `josé` is recorded in the tasks.md verification record. |

### R32 timing evaluation (T123, 2026-12-08)

20 wrong-password requests (an existing fictional account) and 20 unknown-email requests, alternated in pairs every
13.5 s to stay under the rate limits, against `php artisan serve` with the approved Argon2id parameters. Times are
client-side wall-clock, end to end:

| Case | Status | Median | p10 | p90 | Min | Max |
|---|---|---|---|---|---|---|
| Wrong password | 401 (all) | 828 ms | 703 | 1,135 | 645 | 1,515 |
| Unknown email | 401 (all) | 833 ms | 687 | 1,113 | 656 | 1,266 |

- The median difference is −4.8 ms: no measurable separation at this resolution. That is consistent with
  verification (about 87 ms) finishing well inside the 200 ms timebox, so both paths are padded to the same floor.
- The spread (about 400 ms between p10 and p90) is dominated by the single-threaded development server and dwarfs
  the hash cost. This measurement **cannot prove** that timing enumeration is eliminated, and no such claim is
  made. A production-like server would need a repeat measurement before public release.
- No change to hashing or to `auth.timebox_duration` is proposed.

### Test-harness notes

- In-process PHPUnit requests share container state that a real server would not. `tests/Concerns/InteractsWithAuthApi.php`
  resets the session store, auth guards and default guard, and queued cookies between requests, and carries cookies
  in a jar.
- The browser harness waits for backend traffic to settle before deleting cookies. A late response legitimately
  re-sends the cookie of a still-valid session, which otherwise undid the deletion (an intermittent G6 failure,
  reproduced in isolation and resolved).

## Final review findings (2026-12-08)

Owner-directed final verification review after the owner's personal acceptance testing. Changes are listed in
plan.md D-10 to D-13.

### Suspended accounts

| Question | Finding before the fix | After |
|---|---|---|
| Redirect loop between Sign In and the dashboard? | **No loop.** Page loads call `/me` first, which answers 403 and revokes everything. At most one bounce: Sign In's 409 handler always navigated to `/dashboard`, which then sent the user back to `/login` (or showed its error panel if the check failed). | 409 handler navigates only on a confirmed session (D-11) |
| Unable to end its own session? | **No.** `account.active` ended the session and revoked Remember Me, but answered 403; the frontend inferred success from that 403. | Logout needs only a session and answers 200 (D-10) |
| Remembered sign-in restored for a suspended account? | **Yes, on guest-only endpoints.** `RememberAwareUserProvider` checks only the token and the 30-day bound, and `EnsureGuest` checked only `Auth::check()`, so a valid remember cookie (or live session) of a suspended account answered 409 on every Sign In and Sign Up until a protected endpoint was reached. Confirmed by 4 failing regression tests before the fix. | Ended and revoked on guest-only endpoints; the request continues as a guest (D-10) |
| Incorrect frontend state? | **No.** `AuthState` comes only from `/me` (403 → `unauthenticated`, `reason=restricted`). | Unchanged |
| Repeated guest-only conflicts? | **Yes** (row 3), for direct API calls, or when `/me` was unavailable. | Resolved |

The status check stays out of `RememberAwareUserProvider` on purpose: `/me` must still answer 403 "can't be used
right now" (FR-060) for a suspended remembered sign-in, not 401.

### Remember Me review (all verified by PHPUnit; 3 new tests)

- An ordinary session is never affected: only recaller-restored sessions carry the `auth.remembered_until` marker.
- The 30-day bound is enforced in `retrieveByToken()` and on marked sessions. Expired credentials are revoked when
  presented, on any route.
- Reauthentication never revives an old credential: an expired, revoked or missing bound always gets a new random
  token (`prepareRememberedLogin`). New tests cover a new remembered sign-in after Sign Out and reactivation after
  suspension.
- Suspension overrides Remember Me on every endpoint (D-10 closed the guest-only gap).
- Sign Out revokes the credential. The accepted account-level limitation (one token per account) is pinned by a new
  test: Sign Out on one device ends remembered sign-in on another.

### Frontend authentication state (D-7 review)

- **Confirmed** state comes only from a backend answer (`/me`, login, register). **Last-known** state is kept on
  screen only when a background re-check fails for network, 429 or 5xx reasons. It authorizes nothing, because
  every request is decided by the backend. **Confirmed unauthenticated or restricted** state comes from 401/403.
- Previously cleared data cannot come back: Sign Out, 401/403, a failed first check and `pagehide` into the
  back/forward cache all set `user` to null, and nothing is persisted. J2 (real back/forward-cache restore) passes.
- Logout: only 200 or 401 clears state. A 401 means the request's cookies authenticated nothing, so no usable
  session or remember credential remains in this browser. Anything else keeps the state and says Sign Out didn't
  complete.

### Test logging (D-12)

`LOG_CHANNEL=null` is converted to PHP `null` by `env()`. Laravel substitutes the null channel only while
`APP_ENV` is `testing`, so tests that switch to `local` fell through to the emergency logger, which writes
`storage/logs/laravel.log`. The quoted value `'null'` keeps the channel name. Log events still fire, so tests can
inspect what would have been logged. Note: PHP here has `zend.exception_ignore_args` off, so logged traces can hold
shortened string arguments. The new test confirms no password prefix reaches any log event in the 500 path.

### Blocklist re-verification

The source file was downloaded again from the pinned SecLists commit `ceb2223e…`. Its SHA-256 (`424A3E03…`) and
size match the README. `LICENSE` at that commit is MIT, "Copyright (c) 2018 Daniel Miessler", reproduced in the
README. Re-running the documented filter reproduced `common-passwords.txt` byte for byte (SHA-256 `463363D6…`,
46,146 entries). Every entry is unique, lowercase and 12–128 code points long. Candidates are lowercased only for
the lookup; the stored hash is of the unmodified password (PasswordPolicyTest covers surrounding whitespace).
Length rules run first (`bail`), so the blocklist only ever narrows the approved policy. No runtime network access.

### Impeccable (T102), read-only

`critique` Assessment A (isolated sub-agent, rubric-based) and Assessment B (`impeccable detect --json` on the 7
dashboard and header source files) were run. Not run, because they write project or user files: `context`,
`critique-storage`/`audit-storage write` (`.impeccable/`), and the live-server overlay. URL scans were not run,
because the dashboard needs a signed-in session.

- Detector: 0 findings. This is weak evidence: on `.tsx` source only its pattern rules run.
- Design review: Nielsen 26/36 (H7 n/a); cognitive load low (0 of 8 failures); on-brand, with a generic layout
  that suits FR-072.
- Findings:
  - **P2, clear defect, fixed (D-13):** a long single-word name overflowed the page.
  - P2: the loading and error states have no heading, and the error copy names no cause.
  - P3: the skeleton's spacing differs from the loaded view (a small layout shift).
  - P3: a raw status fallback, unreachable while only active accounts can load the dashboard.
  - P3, design judgement: the page ends on a repeated "not available yet" note.
  - The P2 and the three P3 items are left for owner decision; they change copy or visuals, or are judgement calls.

---

# Increment 3 Research — Personal Profile Management (2026-12-08)

No NEEDS CLARIFICATION items. Decisions taken during planning:

- **R40 Mobile number format.** Decision: accept `09XXXXXXXXX`, `639XXXXXXXXX`, `+639XXXXXXXXX` with optional
  separators; store E.164 `+639XXXXXXXXX`. Rationale: covers how Philippine mobile numbers are written, one
  canonical stored form, no library. Alternatives: `libphonenumber` (new dependency, rejected); free text (no
  normalization, rejected); landlines (out of scope, "mobile" only).
- **R41 Protected fields.** Decision: reject non-permitted keys with 422. Rationale: the brief asks to reject
  attempts; silent ignore hides client bugs. Alternative: `$request->validated()` only (safe but silent).
- **R42 `/auth/me` unchanged.** Decision: separate `ProfileResource`. Rationale: the Increment 2 exact contract and
  its tests stay stable; private optional fields are only loaded where needed.
- **R43 Stale-response protection.** Decision: a write-version counter in `AuthProvider` and a request-sequence guard
  in the profile page. Rationale: no library; prevents an earlier `/me` or profile `GET` from overwriting a save.
- **R44 P1 deferral.** Decision: defer photo and location. Rationale: no licensed PSGC dataset in the repository;
  a private photo pipeline with tests does not fit the time budget next to P0 verification (brief section 5).
- **R45 Partial update.** Decision: `PATCH` with `sometimes` rules; the UI sends all seven fields. Rationale:
  standard PATCH semantics, safe for future clients; idempotent, so a manual resubmit after a network failure is safe.
