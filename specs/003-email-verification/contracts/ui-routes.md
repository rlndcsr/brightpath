# UI Contract: Email Verification (Feature 003)

Extends Feature 001 and Feature 002 `contracts/ui-routes.md`. Visual direction, navigation, header and Sign Out are
unchanged. Paths are under `frontend/src/`. Requirement ids refer to [spec.md](../spec.md).

## 1. `/verify-email` (new, `app/(site)/verify-email/page.tsx`)

Server page with `metadata` `robots: noindex`, `referrer: "no-referrer"`; renders the client `VerifyEmailView`.

| State | Trigger | Content and actions |
|---|---|---|
| Loading | Auth state loading, or reading the fragment | Skeleton with `aria-busy` |
| Missing link | No `#token=` fragment (including after a reload or full navigation) | "To verify, open the link in your most recent email again." Signed in and unverified: send action |
| Sign-in required | Unauthenticated, token present | "Sign in to verify your email address." The existing `SignInForm` rendered inline on this page (`onSignedIn` keeps the user here); the token stays in page state |
| Confirm | Authenticated, unverified, token present | Heading "Verify your email address", the signed-in email shown, primary button "Verify my email" |
| Confirming | After click | Button disabled with "Verifying…", `aria-busy` |
| Verified | 200 `verified` | Success message; links "Go to Home", "Continue Coach onboarding" when a draft exists |
| Already verified | Signed in and verified, or 200 `already_verified` | "Your email address is already verified." |
| Expired | 422 `expired` | Message plus the send action (limits apply) |
| Unable to verify (SC-1 Option A) | 422 `invalid` (any cause, including another account's link) | Heading "Unable to verify your email"; message "This verification link may be invalid, expired, or associated with a different account." and "Make sure you're signed in to the account that requested the verification email, or request a new link." Actions: "Switch account" calls `auth.logout()` (no navigation) and shows the inline sign-in with the token kept; "Request a new verification email" (shared prompt, signed-in account only, limits apply, hidden once verified). The cause is never shown |
| Session expired | 401 on confirm | `auth.refresh()`; inline sign-in appears with the token kept; the user confirms again |
| Account not active | 403 from `account.active` | Existing restricted handling; token cleared |
| Rate limited | 429 | Message with the wait time; token kept |
| Error | Network or 5xx | "Something went wrong." Retry button (user-initiated); token kept |

Rules (TC-1):
- Read `window.location.hash` once on mount; accept only `#token=` + 43 base64url characters; immediately
  `history.replaceState(null, '', '/verify-email')`.
- Keep the token only in `VerifyEmailView` state for the life of this page instance. Clear it after `verified`,
  `already_verified`, a non-active account, or "Cancel" (which goes to `/home`). Any navigation away, reload or tab
  close discards it; the page then shows the "Missing link" state.
- Never put it in a query string, storage, cookies, logs, error reports or analytics; only the button sends it.
- The page always offers "Switch account" while a token is held and the user is signed in (not only after an error).
- After `verified` or `already_verified`, call `auth.refresh()`; the Coach status refreshes when the dashboard shell
  mounts (links "Go to Home", "Continue Coach onboarding").
- Focus moves to the outcome heading; outcomes are announced through `role="status"` (`role="alert"` for errors).

## 2. `SignInForm` (small change)

- New optional prop `onSignedIn?: () => void`. When provided (only by `/verify-email`), a successful sign-in, or the
  409 already-signed-in path, calls it instead of `router.replace('/home')`. Without the prop, behaviour is unchanged.
- `/login` itself is unchanged: no `next` parameter, no fragment handling.

## 3. Registration (`SignUpForm`)

After 201, a one-time in-memory notice on `/home` from `meta.verification_email` (TC-4):

| `delivery` | Notice |
|---|---|
| `sent` | "We've sent a verification link to {own email}. It expires in 60 minutes." |
| `unconfirmed` | "Your account is ready. We couldn't confirm that your verification email was sent. If it doesn't arrive, you can request another in {n} seconds." |
| `rate_limited` | "Your account is ready. You can request a verification email in {n} seconds." |
| `unavailable` or missing `meta` | "Your account is ready. You can request a verification email from your dashboard." |

Each notice includes the send action (cooldown shown). Never claims receipt (FR-026), never suggests registration
failed.

## 4. `EmailVerificationPrompt` (new shared component)

Used by the dashboard, `/home`, the Coach Review step and `/verify-email`. States: idle (button "Send verification
email"), sending (`aria-busy`), sent (200; message, countdown), cooldown (button disabled, "Try again in {n}s", the
countdown never runs below the server's `retry_after`), hourly limit, unconfirmed (503; PD-A wording, countdown),
already verified (409; switches to the verified state after `auth.refresh()`). Announces changes in a `role="status"`
region. Never auto-retries.

## 5. Surfaces

| Surface | File | Change |
|---|---|---|
| Dashboard Account information | `components/dashboard/DashboardView.tsx:52-63` | "Verified" or "Not verified"; removes "Email verification isn't available yet in this preview."; prompt when unverified (FR-038) |
| `/home` | `components/dashboard/HomeView.tsx:45-52` slot | Non-blocking info notice with the prompt, unverified users only (FR-039) |
| My Profile | `components/profile/ProfileView.tsx:176` | Unchanged (already Verified/Not verified) |
| Coach Review step | `components/coach/CoachOnboarding.tsx:670-703` | "Email address: Verified / Not verified" line; prompt when unverified; the activation note stays driven by `coach.activation.available`, never promising availability (FR-036). After verification, refresh the Coach status so `available` updates |

## 6. Responsive and accessibility

Layouts usable at 320, 375, 768, 1024 and 1440 px and at 200% zoom; keyboard operable with visible focus; status
regions announce outcomes; colours from the existing tokens; no layout shift from countdowns (tabular numerals).
