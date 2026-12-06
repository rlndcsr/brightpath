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
