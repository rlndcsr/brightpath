# UI Contract: Routes and User-Facing Behaviour

This phase exposes no API. Its external interface is the set of public routes and the behaviour visible on them.
Later stages replace the placeholder notices with real calls to the Laravel REST API, whose contract will be
specified separately.

## Routes

| URL | Group / layout | Title | Status |
|---|---|---|---|
| `/signup` | `(auth)`: standalone | "Sign Up · BrightPath" | Replaces the "coming soon" placeholder |
| `/login` | `(auth)`: standalone | "Sign In · BrightPath" | Replaces the "coming soon" placeholder |
| `/forgot-password` | `(site)`: header and footer | "Forgot Password · BrightPath" | New placeholder |
| `/terms` | `(site)` | "Terms of Service · BrightPath" | New placeholder |
| `/privacy` | `(site)` | "Privacy Notice · BrightPath" | New placeholder |
| `/`, `/tutors`, `/tutors/[id]`, `/how-it-works`, `/resources`, `/become-a-tutor` | `(site)` | Unchanged | Moved into a route group only; URLs unchanged |

## Navigation links

| From | Link | To |
|---|---|---|
| Site header (desktop and mobile menu), footer | "Sign In" (was "Log In") | `/login` |
| Site header (desktop and mobile menu), footer | "Sign Up" | `/signup` |
| Auth pages | Logo, "Back to home" | `/` |
| `/signup` | "Already have an account? Sign in" | `/login` |
| `/login` | "New to BrightPath? Create an account" | `/signup` |
| `/login` | "Forgot password?" | `/forgot-password` |
| `/signup` checkbox label | "Terms of Service", "Privacy Notice" | `/terms`, `/privacy` |
| `/forgot-password` | "Back to Sign In", "Back to Home" | `/login`, `/` |
| `/terms`, `/privacy` | "Back to Sign Up", "Back to Home" | `/signup`, `/` |

## Placeholder notices (`role="status"`)

| Trigger | Message |
|---|---|
| Valid Sign Up submit | "Account creation isn't available yet. BrightPath accounts aren't connected in this preview, so nothing you entered was sent or saved." |
| Valid Sign In submit | "Sign-in isn't available yet. BrightPath accounts aren't connected in this preview, so nothing you entered was sent or saved." |
| Continue with Google (either page) | "Google sign-in isn't available yet. Nothing was sent to Google." |

Field error messages are listed in [data-model.md](../data-model.md).

## Guarantees (testable)

- No network request, storage write, URL change, or console output results from form interaction (FR-025).
- No success, signed-in, or redirect state exists (FR-021).
- Every control is reachable by keyboard, and every input has a visible label and an identified purpose
  (FR-026, FR-034).

(The first two guarantees describe Increment 1 and are superseded in Increment 2 below. The third remains.)

---

## Increment 2 — Functional authentication routes and behaviour

The API calls behind these routes are specified in [auth-api.md](auth-api.md).

### Routes

| URL | Group / layout | Title | Access (client guard; the backend is authoritative) |
|---|---|---|---|
| `/dashboard` | `(dashboard)` (**new**): compact top bar, no site header or footer | "Dashboard · BrightPath" (`noindex`) | Authenticated only. Guests → `/login`. Error → Try again panel. |
| `/login`, `/signup` | `(auth)` (unchanged design) | unchanged | Guests. Authenticated → `/dashboard`. |
| All `(site)` pages | `(site)` | unchanged | Everyone |

### Redirects (all with `router.replace`, fixed internal paths, and no `?next=` parameter)

| From | Condition | To |
|---|---|---|
| `/dashboard` | `unauthenticated` (including expired or restricted) | `/login` |
| `/login`, `/signup` | `authenticated` | `/dashboard` |
| Sign Up form | 201 | `/dashboard` |
| Sign In form | 200 | `/dashboard` |
| Sign Out (dashboard or header) | 200 or 401 | `/login` |

### Navigation (header, desktop and mobile menu)

| Auth state | Shown |
|---|---|
| `authenticated` | "Dashboard" (`/dashboard`, `.btn-primary`) and "Sign Out" (button, `.btn-secondary`) |
| `loading`, `unauthenticated`, `error` | "Sign In" and "Sign Up" (Increment 1, unchanged) |

The footer is unchanged: its Sign In and Sign Up links lead to pages that redirect authenticated users.

### Form outcomes (replacing the Increment 1 "not yet available" form notices)

| Trigger | Outcome / message (in the existing form `role="status"` region or field errors) |
|---|---|
| Valid Sign Up → 201 | Navigate to `/dashboard` |
| Sign Up 422 | Field errors from the server, shown on the matching fields. Focus moves to the first. |
| Sign Up 403 | "Account creation isn't available in this environment." |
| Sign In 401 | "The email or password is incorrect." |
| Sign In 403 | "This account can't be used to sign in right now." |
| Any 429 | "Too many attempts. Try again in about {n} seconds." |
| 409 | Re-check the session. Navigate to `/dashboard` only if it confirms `authenticated`. Otherwise show "We couldn't reach BrightPath. Check your connection and try again." (`error`), or "Your session has ended. Please sign in again." (Sign In) / "Your session has ended. Please try again." (Sign Up) |
| Network error or 5xx, Sign In | "We couldn't reach BrightPath. Check your connection and try again." |
| Network error, Sign Up (outcome unknown) | "We couldn't confirm whether your account was created. Checking…". Then a session check: if signed in → `/dashboard`; if not → "Try signing in before creating the account again." |
| 419 twice (after one automatic refresh) | "Your session expired. Please try again." |
| Continue with Google | Unchanged: "Google sign-in isn't available yet. Nothing was sent to Google." |

The submit button shows a busy label ("Creating account…" / "Signing in…"), carries `aria-disabled`, and ignores
repeat activation while a request is pending.

### Sign In page message from state

If the user arrives at `/login` with `reason=restricted` or `reason=expired`, held in memory and not in the URL,
the form region shows one of:

- "This account can't be used right now."
- "Your session has ended. Please sign in again."

### Dashboard states

| State | Rendering |
|---|---|
| `loading` | Neutral skeleton (`aria-busy="true"`). No personal data. |
| `error` | "We couldn't check your account right now." and a Try again button |
| `authenticated` | `h1` "Welcome, *{first name}*". A card with Name, Email, Account status ("Active"), and Email verification ("Not verified: email verification isn't available yet in this preview."). Sign Out is in the account avatar menu (see "Signed-in workspace shell"). Development-preview note. |

### Increment 2 guarantees (testable)

- Requests go only to the configured backend origin. No form value, credential, or token appears in a URL, Web
  Storage, IndexedDB, or the console (FR-077).
- No personal data is in server-rendered HTML. It is fetched client-side after confirmation (FR-071).
- The Terms/Privacy checkbox state is never sent (FR-046).

## Increment 3 — Personal profile route and behaviour

| Route | Access | Content |
|---|---|---|
| `/dashboard/profile` | Signed-in, active accounts (same guard as `/dashboard`) | My Profile: initials avatar, Personal information, Account information (read-only), Edit profile |

- **Dashboard navigation**: "Dashboard" (`/dashboard`) and "My Profile" (`/dashboard/profile`); the current one
  has `aria-current="page"`. See "Signed-in workspace shell" below for placement.
- **Page layout**: profile summary card (initials avatar, name, privacy note, short bio or "No short bio yet",
  the single Edit profile action), then Personal information (≈62%) and Account information (≈38%) side by side
  from 1024px, stacked below. The bio is shown in the summary card and edited in the form's full-width field.

## Signed-in workspace shell (UI refinement, 2026-12-08)

Shared by every route in the `(dashboard)` group (`DashboardShell`). Presentation only; no new routes or requests.

| Area | Content |
|---|---|
| Top bar | Full width, 64px, white, bottom border. BrightPath logo (links to `/`) at the left edge. Search field (md and up) and Messages, Notifications icon controls (placeholders). Account avatar menu at the right edge. |
| Account avatar menu | Initials button (`aria-expanded`, disclosure). Panel: the signed-in name and email (from the confirmed session), **My Profile** (`/dashboard/profile`), **Sign Out** (the shared Sign Out control: same busy label, failure message shown inside the panel, `/login` on 200 or 401). Closes on Escape (focus returns to the avatar), outside click, focus leaving, or navigation. |
| Sidebar (md and up) | 72px, white, right border. Dashboard and My Profile links with tooltips; the current route has a pale sky background and a navy edge marker. |
| Navigation below md | A row under the top bar with the Dashboard and My Profile links (icon and label). The placeholder items are not shown at this size. |
| Content frame | Max 1440px; side padding 16px (mobile), 24px (sm), 32px (lg). Solid `canvas` background; no sky or atmospheric effects. |

**Placeholders (not available; no route, no request, no fake data):** Search (disabled field with a "Coming soon"
badge), Messages, Notifications, and in the sidebar Discover Coaches, Bookings, Coach workspace and Settings.
Each is a focusable `aria-disabled` control named "<Feature> (coming soon)" with a "<Feature> · Coming soon" tooltip,
and does nothing when activated.
- **States**: loading skeleton (no personal data) · error "We couldn't load your profile." + Try again · view ·
  edit (Save changes / Cancel) · saving ("Saving…", repeat activation ignored) · success "Your profile was saved."
  (`role="status"`) · field errors under each field, focus on the first invalid field.
- **Save outcomes**: 422 → field errors and "Check the highlighted fields." · network → "We couldn't confirm whether
  your changes were saved. Your entries are still here; check your connection and save again." · 401/403 → session
  re-check, then `/login` per Increment 2 · 419 (after one retry) → "Your session expired. Please try again." · 429 →
  "Too many attempts. Try again in about N seconds." · 5xx → "Something went wrong, and your changes weren't saved.
  Please try again."
- **Cancel** discards edits without a request and returns to view mode; focus returns to Edit profile.
- Empty optional values display "Not provided". Mobile numbers display as `+63 917 123 4567`.
- Account creation date displays as "Member since", a long `en-PH` date in `Asia/Manila`.
- No profile data in URLs, Web Storage, IndexedDB or logs.

## Increment 4 — Application Home and Coach discovery foundation (2026-12-09)

Supersedes the `/dashboard` destination in the Increment 2 redirect table and the sidebar, link-row and account
menu rows of "Signed-in workspace shell" above. Everything else is unchanged.

### Routes

| URL | Group / layout | Title | Access |
|---|---|---|---|
| `/home` (**new**) | `(dashboard)` / `DashboardShell` | "Home · BrightPath" (`noindex`) | Authenticated only; guests → `/login` |
| `/discover` (**new**) | `(dashboard)` / `DashboardShell` | "Discover Coaches · BrightPath" (`noindex`) | Authenticated only; guests → `/login` |
| `/dashboard`, `/dashboard/profile` | unchanged | unchanged | unchanged (reached from the account menu) |

### Redirects (fixed internal paths, `router.replace`, no redirect parameter)

| From | Condition | To |
|---|---|---|
| `/home`, `/discover`, `/dashboard`, `/dashboard/profile` | `unauthenticated` | `/login` |
| `/login`, `/signup` | `authenticated` | `/home` |
| Sign In form | 200, or 409 with a confirmed session | `/home` |
| Sign Up form | 201, or 409 / network error with a confirmed session | `/home` |
| Sign Out (account menu or site header) | 200 or 401 | `/login` (unchanged) |

### Navigation

| Area | Content |
|---|---|
| Sidebar (md and up) | Expanded 232px (icon + label) or collapsed 72px (icon only, tooltip, accessible name). Links: Home (`/home`), Discover Coaches (`/discover`); current has `aria-current="page"`. Coming soon (inert, `aria-disabled`): My Bookings, Messages, Saved Coaches, Become a Coach. Foot: "Collapse sidebar" / "Expand sidebar" button with `aria-expanded`. Starts expanded; not persisted. |
| Below md | Link row: Home, Discover Coaches. |
| Account menu | Name, email, Dashboard (`/dashboard`), My Profile (`/dashboard/profile`), Account Settings (inert, "Coming soon"), Sign Out. Dismissal, focus and Sign Out behaviour unchanged. |
| Public site header (signed in) | "My BrightPath" (`/home`) and Sign Out (was "Dashboard" → `/dashboard`). |

### Page content

- `/home`: "Welcome, {first name}!" + "Your next learning journey starts here."; navy banner "Unlock your potential
  with BrightPath." with a "Discover Coaches" link to `/discover`; "Explore what you can learn" (six illustrative,
  non-interactive areas); "How BrightPath works" (three steps, with a note that discovery and booking are still
  being built); "Share your knowledge. Become a Coach." card with a Coming soon badge.
- `/discover`: "Discover Coaches" + "Find the right Coach for your learning goals."; disabled search field, Filters
  button and category chips labelled Coming soon; empty state "Coach discovery is coming soon." No listings, ratings,
  prices, counts or availability; no requests other than the shell's session check.

## Public Coach route rename (2026-12-09, owner-approved)

Supersedes the public URLs in the Increment 1 route table above. Frontend only; no API change.

| URL | Group | Title | Notes |
|---|---|---|---|
| `/coaches` (was `/tutors`) | `(site)` | "Find a Coach · BrightPath" | `?category=` filter unchanged |
| `/coaches/[id]` (was `/tutors/[id]`) | `(site)` | "{Name}, {Subject} coach · BrightPath" | Same sample IDs |
| `/become-a-coach` (was `/become-a-tutor`) | `(site)` | "Become a Coach · BrightPath" | Coming soon page |

### Redirects (`next.config.ts` `redirects()`, temporary 307, query strings pass through)

| From | To |
|---|---|
| `/tutors` | `/coaches` |
| `/tutors/:id` | `/coaches/:id` |
| `/become-a-tutor` | `/become-a-coach` |

Public header and footer: "Find a Coach" → `/coaches`, "Become a Coach" → `/become-a-coach`.
