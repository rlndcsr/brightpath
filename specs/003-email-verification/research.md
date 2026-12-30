# Research: Email Verification (Feature 003)

**Date**: 2026-12-22 | **Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

Each entry records a decision, its rationale and the alternatives considered. "Inspected" facts come from read-only
inspection of the repository at `af5d817`.

**Approval status (2026-12-22)**: the owner approved PD-A to PD-G with refinements, technical corrections TC-1 to TC-6,
and the specification amendment SC-1 Option A. They are incorporated below: TC-1 in R13, TC-2 and TC-5 in R5 and R6,
TC-3 in R18, TC-4 in R19, TC-6 in R16 and the plan's increments, SC-1 Option A in R6. No decision remains open.

## Baseline (inspected)

| Area | Finding |
|---|---|
| Versions | Laravel `^13.17`, Sanctum `^4.0`, PHP `^8.3`, PHPUnit `^12.5.12`, Pint `^1.27`; Next.js 16 (App Router) |
| Account | `users.email_verified_at` (nullable timestamp) exists, is cast to datetime, is not mass assignable and is serialized by `UserResource` as an ISO string. `User` does **not** implement `MustVerifyEmail`, so no framework verification mail is sent today |
| Registration | `RegisterController` creates the account and profile in one transaction, signs in, regenerates the session and answers 201 with `UserResource`. `throttle:register` (5/min per IP) and `guest.api` |
| API chain | Every route: `auth.no-store` (Cache-Control `no-store, private`), `remember.current`, `auth:sanctum`, `account.active`, then a named per-user throttle. Errors render as `{message}` (422 adds `errors`); 429 carries `Retry-After` |
| Exceptions | `QueryException` is logged redacted (no SQL, bindings or message). Non-HTTP API errors render a generic 500 |
| Mail | `config/mail.php` default mailer `env('MAIL_MAILER','log')`; `.env.example` sets `MAIL_MAILER=log`; smtp `timeout` is `null`. Tests use `MAIL_MAILER=array` |
| Queue / cache | `QUEUE_CONNECTION=database`, `CACHE_STORE=database` (tests: `sync`, `array`) |
| Coach eligibility | `App\Coach\CoachEligibility`: production path always false; development path = local + `brightpath.dev_coach_activation` + active + allowlisted reserved-domain email. Per-profile evaluation by `activation_basis` (enum `development`/`production`, unknown fails closed via `FailClosedEnum`). `ActivateCoach` records `activationBasisFor()` on the profile and the `activated` status event |
| Schema | `coach_profiles.activation_basis` `string(16)` not null, `coach_status_events.activation_basis` `string(16)` nullable, no CHECK constraints; immutability enforced by the model's updating hook |
| Coach status API | `GET /api/v1/coach` returns `activation: {available}` (from eligibility) and never eligibility reasons or the basis |
| Frontend | API client `src/lib/api.ts` (credentials include, XSRF header, one 419 retry, `ApiError` with `retryAfter`); in-memory `AuthProvider` with `refresh()`; no `next`/return parameter on `/login`; registration goes to `/home` with no notice; dashboard note at `DashboardView.tsx:52-63`; `/home` notice slot `HomeView.tsx:45-52`; Review step text `CoachOnboarding.tsx:93, 670-703` uses `coach.activation.available`; no analytics, error reporting or security headers; brand tokens in `globals.css` (navy `#1b2550`, ink `#44526e`, canvas `#f8f9fc`, sky-pale `#d6effb`, mint `#27be91`, error `#b3243b`); fonts Newsreader (serif wordmark) and Hanken Grotesk |
| Testing | SQLite in-memory default suite; `phpunit.mysql.xml` (`tests/MySql`, `brightpath_test`, owner-run password route, AG-1); isolated browser backend `backend/scripts/browser-test-backend.ps1` (`brightpath_browser_test`, :8001/:3001, AG-2) and dependency-free harnesses `frontend/scripts/verify-*.mjs`. `verify-auth.mjs` and `verify-profile.mjs` default to the development servers (:3000/:8000) |

## R1 — Laravel's built-in email verification is not used as-is

**Decision**: Keep `User` without `MustVerifyEmail`. Implement a small custom verification flow (one table, two
actions, two endpoints, one Mailable), reusing Laravel's mailer, Blade views, transactions, rate limiter and
`Str`/`random_bytes`.

**Rationale**: The built-in flow fails accepted requirements:
- its link is a signed **GET** route that verifies on open (violates FR-006, SPR-008, D-EMAIL.11);
- it targets the backend, not the confirmation page, and embeds the user id and an email hash in the URL (FR-008);
- signed URLs cannot be superseded by a newer link (FR-005, D-EMAIL.13);
- `Registered` + `SendEmailVerificationNotification` sends the default notification copy (D-EMAIL.16) and reports no
  delivery outcome to the registration response (FR-011, FR-024);
- the default `throttle:6,1` is not the approved per-account cooldown and hourly limit (FR-015, FR-016, FR-044).

**Alternatives**: built-in flow with overrides (most of it would be replaced; signed URL semantics remain wrong);
a third-party package (new dependency, not justified).

## R2 — Verification secret

**Decision**: 32 bytes from `random_bytes`, encoded base64url without padding (43 characters). Only
`hash('sha256', $token)` (64 hex characters) is stored, in `email_verifications.token_hash` (unique). The raw token
exists only in the email body and transiently in memory.

**Rationale**: 256-bit entropy makes an unkeyed SHA-256 non-recoverable and collision-free in practice; a keyed hash
would add APP_KEY-rotation coupling without benefit. Lookup by hash is O(1) and constant-shape.

**Alternatives**: storing the raw token (rejected, FR-004, SPR-004); bcrypt/argon (slow, needs a separate lookup id);
Laravel signed URLs (R1).

## R3 — Link format and URL handling

**Decision**: `{frontend_url}/verify-email#token=<token>`, where `frontend_url` is the first entry of `FRONTEND_URL`
(already used by CORS), exposed as `config('brightpath.frontend_url')`. The token travels in the **URL fragment**.

**Rationale**: browsers never send fragments to servers, so the token is absent from server and proxy access logs,
from the `Referer` header and from any request a link scanner makes. A scanner fetching the URL receives a static page
that changes nothing (FR-006). The page reads the fragment once, removes it from the visible URL with
`history.replaceState`, and keeps the token in component memory only (SPR-004). No email address or account id
appears in the link (FR-008).

**Alternatives**: query string (`?token=`) — reaches server logs and referrers; backend URL redirecting to the
frontend — exposes the token to the backend access log and makes GET semantics tempting.

## R4 — Storage: one table for links and request records

**Decision**: A new table `email_verifications` holds one row per counted request. The row is both the delivery
request record (cooldown and hourly limit) and, once sent, the link. Superseding is **derived**: a link is current
only if it is the account's most recent row with status `sent`. See [data-model.md](data-model.md).

**Rationale**: one row per attempt gives durable, concurrency-safe counting (R8) and supersession without updating
older rows, so a failed newer attempt never touches an older valid link (FR-045). It also yields the consumed record
used as verification evidence (R14).

**Alternatives**: cache-only counters (not durable, races on the database cache store); a token column on `users`
(cannot keep an older link valid while a newer send is in flight; loses history needed for counting).

## R5 — Issuance: deterministic ordering, three phases, no lock across SMTP (PD-A, TC-2, TC-5)

**Ordering rule**: links are ordered by **reservation order**, the row `id` (auto-increment, assigned inside the
reservation transaction under the account lock). The current link of an account is its `sent` row with the
**highest `id`**. Finalization order and `sent_at` never decide currency, so an older reservation that finalizes late
can never supersede a newer link.

**Decision**: `IssueEmailVerification` runs three phases. Lock order everywhere: the `users` row, then
`email_verifications` rows.

1. **Reserve** (transaction T1):
   - `SELECT … FROM users WHERE id = ? FOR UPDATE`;
   - re-check `status` (not active → 403) and `email_verified_at` (set → 409 / `already_verified`);
   - apply the cooldown and hourly limit over the account's rows (R8);
   - generate the token; `INSERT` a `pending` row (`token_hash`, `email_hash` of the current email, `requested_at = now`,
     `expires_at = requested_at + 60 min`);
   - commit. The raw token stays in memory for phase 2 only.
2. **Hand off** (no transaction, no lock): refuse unsafe transports (R10), then send synchronously with a 10-second
   SMTP timeout. The result is `accepted` (the SMTP server accepted the message) or `unconfirmed` (any exception,
   timeout or refusal; delivery may or may not have happened).
3. **Finalize** (transaction T2):
   - `SELECT … FROM users WHERE id = ? FOR UPDATE`, then `SELECT … FROM email_verifications WHERE id = ? FOR UPDATE`;
   - if the row is missing or its status is not `pending` → no-op (duplicate or late finalization);
   - the row becomes `status = sent`, `sent_at = now` only if **all** of these hold under the locks (TC-2, TC-5):
     1. the hand-off result is `accepted`;
     2. `now ≤ requested_at + 120 s` (finalize deadline);
     3. no row of the account with a higher `id` has status `sent`;
     4. the account is still `active`;
     5. `email_hash` equals the hash of the account's current email;
     6. `users.email_verified_at` is still null;
   - otherwise → `status = failed`, `token_hash = null` (covers transport failure, ambiguity, a late finalization, a
     newer link already issued, deactivation, an email change and completed verification during delivery);
   - commit. Finalization **never writes `users`**: it cannot change verification status, timestamp or evidence, before
     or after a successful confirmation, and it never touches other rows (an earlier consumed row stays evidence).
   - response: `sent` → 200; refused because the account verified during delivery → 409 `already_verified`; because
     it was deactivated → the existing 403; every other refusal or failure → 503 `unconfirmed` (contracts §1).

The cooldown (60 s) makes two concurrently pending reservations for one account impossible unless a hand-off stalls
for more than 60 s; the ordering rule and the finalize deadline make even that case safe.

**Rationale**: the per-account row lock serializes reservations, finalizations and confirmations (FR-044) without
holding a lock during network I/O. Synchronous sending is required to report an outcome (FR-011, FR-024, FR-026);
queues would hide it and are not introduced.

**Alternatives**: one transaction around the send (holds a row lock up to the SMTP timeout; rejected); ordering by
`sent_at` (a stalled older reservation could supersede a newer link; rejected); queued mail (no outcome; rejected).

### Failure windows (cannot be made atomic: SMTP and MySQL are separate systems)

| Case | Outcome | Why it is safe |
|---|---|---|
| Two simultaneous sends | T1s serialize on the account lock; the second sees the first row within 60 s → 429 `cooldown`; one row, one email | FR-044 |
| SMTP rejects, connection refused, unsafe transport | Finalize → `failed`, hash cleared; 503 `unconfirmed` | No usable unsent link (FR-025); the older `sent` link stays current (FR-045) |
| SMTP timeout after possible acceptance (ambiguous) | Same as above (PD-A). Feedback: "We couldn't confirm that the email was sent", never "it was not sent" | Never a usable link that was not confirmed sent. If the message was in fact delivered, its link answers the generic `invalid` and the user resends after the cooldown |
| SMTP accepted, finalize fails (database error or process killed) | Row stays `pending`; 503 `unconfirmed` (when the process survives) | `pending` is never a link; the delivered copy's link is unusable (same recovery) |
| Abandoned `pending` row | Never valid; counted only inside its 60 s and 3600 s windows; any later finalize is past the deadline → `failed`; pruned after 7 days (R17) | The account can always retry once the windows pass; never locked out permanently |
| Older reservation finalizes after a newer link was sent | Finalize sees a higher `id` `sent` → older row `failed` | The newer link stays current |
| Older reservation finalizes after a newer attempt failed | Older row → `sent` (within the deadline) and becomes current | It was really accepted; failed newer attempts never invalidate (FR-045) |
| Duplicate finalization | Second finalize sees status ≠ `pending` → no-op | Idempotent |
| Confirmation while a newer resend is still `pending` | The older `sent` link is still the highest `sent` row → verifies | A pending attempt never invalidates (FR-045). The newer email, if accepted later, answers "already verified" |
| Confirmation between SMTP acceptance and finalize of the same row | Row still `pending` → generic `invalid` (counted like every `invalid`) | A window of milliseconds. Once finalized, the same link works on the next attempt |
| Account deactivated during delivery (TC-5) | Finalize sees status ≠ `active` → row `failed` | No usable link for a non-active account; confirmation is refused anyway (403) |
| Email identity changed during delivery (TC-5; no change path exists in Feature 003) | Finalize sees `email_hash` ≠ current → row `failed` | A link for a former address never becomes usable (FR-002) |
| Link A sent; request B reserved and pending; account verifies with A; B finalizes (TC-5) | Finalize sees `email_verified_at` set → B `failed`; A stays consumed; timestamp unchanged | B never becomes a usable link; A's evidence and the verified status are untouched |
| Out-of-order successful SMTP outcomes | Whichever finalizes second: a lower `id` sees a higher `sent` → `failed`; a higher `id` becomes current | Deterministic by reservation `id` |
| Email arrives after being superseded | Generic `invalid` with resend guidance | FR-005 |
| Mailbox delivery | Never observed; `sent` means accepted by the SMTP server | FR-026 |

**Unavoidable limitation (documented, PD-A)**: SMTP and MySQL cannot commit atomically. In the ambiguous cases a
delivered email can carry a link the system treats as unusable. Recovery is always a new request after the cooldown;
the attempt counts toward the limits, so recovery never becomes an unlimited retry loop.

## R6 — Confirmation (TC-2) and the generic invalid response (SC-1 Option A)

**Decision**: `ConfirmEmailVerification`, one transaction T3:
1. `SELECT … FROM users WHERE id = <session user> FOR UPDATE`; not active → 403 (existing).
2. `email_verified_at` set → `already_verified` (idempotent, no write, token not inspected, so it reveals nothing about
   the token or any other account).
3. Look up the row by `token_hash` with `WHERE user_id = <session user>` (`FOR UPDATE`). A token of another account is
   therefore never loaded: it is handled exactly like an unknown token → generic `invalid`. No other account's row is
   read or locked, so there is no extra query, lock or branch that could reveal its validity.
4. `status ≠ sent`, or `consumed_at` set, or a row of the account with a higher `id` is `sent` (superseded), or
   `email_hash` ≠ hash of the current email → generic `invalid`.
5. `now ≥ expires_at` → `expired` (only ever about the caller's own current link).
6. `users.email_verified_at = now` (`forceFill`), row `consumed_at = now`, `token_hash = null`; commit; 200 `verified`.

Concurrent or repeated confirmations serialize on the account lock; the second sees step 2 (FR-022). Lock order
matches R5.

**Generic response (SC-1 Option A, approved specification amendment of 2026-12-22)**: malformed, unknown,
other-account, pending, failed, superseded, consumed and address-mismatched tokens all answer the same 422 body
`{"message":"This verification link may be invalid, expired, or associated with a different account. Make sure you're
signed in to the account that requested the verification email, or request a new link.","code":"invalid"}`, and all
count once toward the failed-attempt limiter. The page shows the heading "Unable to verify your email" and the recovery
actions "Switch account" and "Request a new verification email" (R13).

**Rationale**: the account lock gives exactly one timestamp; scoping the lookup to the session user removes the
token-validity oracle structurally rather than by message wording. Expiry uses `≥`: at exactly `expires_at` the link
is expired (US4-2). A distinct `expired` outcome stays useful and discloses nothing beyond the caller's own account.

**Alternative rejected**: a distinct wrong-account outcome (the originally accepted wording); replaced by the owner's
amendment because it confirms that a token is valid for some other account.

## R7 — Endpoints

**Decision**: two new routes under the existing `v1/auth` group conventions, both authenticated and active:
`POST /api/v1/auth/email-verification` (send) and `POST /api/v1/auth/email-verification/confirm`. A send accepted by
the SMTP server answers **200** (PD-B: the work completed synchronously; 200 still means "accepted for delivery", not
"delivered"). An unconfirmed hand-off answers 503 with `delivery: "unconfirmed"`. Registration's 201 gains an additive
`meta.verification_email` (R19). No other endpoint changes; `GET /auth/me` already carries `email_verified_at`. See
[contracts/verification-api.md](contracts/verification-api.md).

**Rationale**: POST for both (state-changing, CSRF-protected); authentication required for both (D-EMAIL.11, avoids
enumeration surfaces, FR-013).

## R8 — Limits

**Decision**:
- **Delivery limits** (authoritative, database-backed, inside the reservation lock): per account, counting every row
  regardless of status (registration and failed attempts included, FR-025):
  - cooldown: refuse if the latest `requested_at` > now − 60 s; `retry_after = 60 − elapsed` (ceil, ≥ 1);
  - hourly: refuse if ≥ 5 rows have `requested_at` > now − 3600 s; `retry_after = oldest-in-window + 3600 − now`.
  - Cooldown is checked first. 429 with `Retry-After`, `reason` (`cooldown` or `hourly_limit`) and `retry_after`.
- **Outer route throttle** `throttle:email-verification-send`: 10/min per user (cheap shield before the lock).
- **Confirmation limits**: `throttle:email-verification-confirm` 30/min per user; plus an application limiter that
  counts **failed** outcomes (every generic `invalid`, including other-account and `pending` tokens, and `expired`)
  per user: 10 per 15 minutes, then 429 until the window frees. `verified` and `already_verified` do not count. All
  generic `invalid` cases count identically, so the limiter cannot distinguish them either.

**Rationale**: every key is the signed-in account's own id, so no unrelated account can consume another account's
allowance (no cross-account denial of service). Database rows give a durable, lock-serialized count that the cache
cannot guarantee (FR-044). Registration and sign-in limits are untouched (SPR-007).

**Alternatives**: IP-keyed limits (shared NATs and cross-account exhaustion); cache `RateLimiter` for delivery
(non-atomic on the database cache store under concurrency).

## R9 — Branded email

**Decision**: a Mailable `App\Mail\VerifyEmailAddress` with an `Envelope` (`from: new Address(config('mail.from.address'),
'BrightPath')`, subject `Verify your email address | BrightPath`) and two Blade views:
`resources/views/mail/verify-email.blade.php` (HTML) and `resources/views/mail/verify-email-text.blade.php` (plain
text). The same Mailable serves registration and resend. Copy is exactly FR-054; greeting `Hi {first_name},` or
`Hi there,` when the profile has no usable first name.

HTML rules: a single-column 600 px max table layout with inline styles (no CSS inliner dependency); text wordmark
"BrightPath" in a serif stack (`Georgia, 'Times New Roman', serif`, standing in for Newsreader without web-font
loading); body in a system sans stack; colours from the approved tokens (navy `#1b2550` button and headings, ink
`#44526e` body, canvas `#f8f9fc` background, white card); a bulletproof button (table cell with a text link,
"Verify email address"); the full link printed as plain copyable text under "If the button doesn't work, copy and
paste this link into your browser:"; no images at all (so no remote images, no logo invention, no tracking pixels);
`lang="en"`, `role="presentation"` on layout tables, sufficient contrast. No other personal data.

**Alternatives**: Laravel markdown mail components (default header, footer and app-name copyright not approved);
`VerifyEmail` notification (default copy); embedding the owl SVG (poor client support) or a CID PNG (new asset
pipeline; not required by D-EMAIL.16).

## R10 — Mailer safety

**Decision**: the issuer sends only through an **allowlisted transport**: `smtp` in every environment, and `array`
only when `APP_ENV=testing`. Anything else (`log`, `failover`/`roundrobin` that contain `log`, `sendmail`, unknown) is
refused before hand-off and finalized as `failed` (`unconfirmed`), logging only `Verification email not sent: mailer
not permitted`. A future production provider is added to the allowlist under PR3-1.
`.env.example` changes its local defaults to SMTP on loopback (Mailpit, R12). `config/mail.php` smtp `timeout` becomes
`env('MAIL_TIMEOUT', 10)`. Exceptions from the send are caught; only the exception class and the account id are
logged (no message, no recipient, no link).

**Rationale**: the log mailer would write the link into `storage/logs` (SPR-004, owner instruction). A transport
exception message can contain SMTP dialogue; the class name is enough for diagnosis.

## R11 — Synchronous delivery, no queue

**Decision**: send in-request. Registration therefore waits for at most the SMTP timeout (local Mailpit answers in
milliseconds). **Alternatives**: queue (no outcome for FR-011/FR-024; adds a worker requirement).

## R12 — Mailpit (D-EMAIL.15)

**Decision**: the owner installs the official Windows amd64 release of Mailpit (`axllent/mailpit` on GitHub
Releases), verifies the archive against the published checksum, and keeps `mailpit.exe` outside the repository.
Two instances, both bound to loopback only:

| Instance | SMTP | Web inbox / API | Storage | Used by |
|---|---|---|---|---|
| Development | `127.0.0.1:1025` | `127.0.0.1:8025` | owner's choice: temporary (default) or a local file outside the repository, with a message cap (`--max`) | owner manual testing with `brightpath_dev` |
| Browser test | `127.0.0.1:1026` | `127.0.0.1:8026` | dedicated directory `backend/storage/app/browser-test/mailpit/`, removed only by the guarded `-Stop` (Mailpit's default is a temp file, not memory, and may survive a forced stop) | `brightpath_browser_test` harness only |

Started with explicit `--smtp` and `--listen` loopback addresses (Mailpit's defaults bind all interfaces). Laravel
local mail: `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, no credentials, `MAIL_FROM_ADDRESS` a
fictional address (for example `no-reply@brightpath.test`). PHPUnit keeps `MAIL_MAILER=array` (no network).

**Isolation (PD-F)**: the two instances never share storage (the development instance optionally uses a database file
the owner chooses; the browser-test instance stores messages only in the dedicated directory
`backend/storage/app/browser-test/mailpit/`, deleted by the guarded `-Stop`). Automated code
is configured only with `127.0.0.1:1026` and `http://127.0.0.1:8026`; the harness and `browser-test-backend.ps1` refuse
to run if the configured ports are 1025 or 8025, and never read, clear or connect to the development instance.

**Risks**: Windows Application Control blocked the bundled Chromium (CLAUDE.md §7). If it blocks `mailpit.exe`, work
stops and the blocker is reported to the owner; no bypass. The verified version and checksum are recorded at
installation in `verification.md`, not assumed here.

**Production guard**: PR3-7 (no Mailpit in any production environment); production mail is PR3-1.

## R13 — Frontend verification experience

**Decision (TC-1: the token never leaves the verification page)**:
- **Route** `src/app/(site)/verify-email/page.tsx` (public site layout, works signed in or out; `metadata.robots`
  noindex; `metadata.referrer = 'no-referrer'`), rendering a client `VerifyEmailView`.
- **Acquisition**: on mount, an effect reads `window.location.hash` once (no `useSearchParams`, so no Suspense
  requirement), accepts only `#token=<43 base64url characters>`, and immediately calls
  `history.replaceState(null, '', '/verify-email')` so the token leaves the visible URL and the current history
  entry. The token then lives only in `VerifyEmailView` component state (a `useRef`/`useState`), owned by that page
  instance.
- **Sign-in stays on the page**: when unauthenticated, the page renders the existing `SignInForm` inline (new optional
  prop `onSignedIn`; without it the form keeps navigating to `/home` exactly as today). After sign-in, `AuthProvider`
  (root layout) becomes authenticated and the page shows the confirmation button. No navigation to `/login`, no
  `next` parameter, so no open-redirect surface and no token loss (FR-041 is met by never leaving the page).
- **Unable to verify (SC-1 Option A)**: one generic state for every `invalid` response, heading "Unable to verify your
  email", the approved message, and two recovery actions. "Switch account" calls `auth.logout()` (which does not
  navigate); the inline sign-in reappears with the token still in state, so the user can confirm as the requesting
  account. "Request a new verification email" uses the shared prompt for the signed-in account only, under its
  delivery limits, and only while that account is unverified. The page never says which of the generic causes applied.
- **Session expiry during confirmation**: a 401 from confirm triggers `auth.refresh()`; the state becomes
  unauthenticated, the inline sign-in appears, the token is kept, and the user confirms again after signing in.
- **Lifetime and cleanup**: the token is cleared from state after `verified` or `already_verified`, and when the user
  selects "Cancel" (which navigates to `/home`). Leaving the page (any navigation, tab close) discards it with the
  component.
- **Reload and full navigation**: lose the token by design (it was removed from the URL and is never persisted). The
  page then shows "To verify, open the link in your most recent email again" with the send action when signed in.
- **Never**: localStorage, sessionStorage, IndexedDB, cookies, query strings, console output, error reports.
- **Browser acceptance**: the harness covers signed-out continuation, wrong-account switching, expiry-triggered
  re-sign-in, reload loss and the absence of the token from the URL bar, history and storage (V4, V5, V16 to V18 in
  quickstart).
- **Status surfaces**: a shared `EmailVerificationPrompt` (send button, sending, sent, cooldown countdown from
  `retry_after`, hourly limit, failure, already verified) used by the dashboard Account information (replacing the
  "isn't available yet" note) and a non-blocking notice in the `/home` slot. The Coach Review step shows an
  "Email address: Verified / Not verified" line with the prompt when unverified; the Activate button still follows
  `coach.activation.available`.
- **Registration**: `SignUpForm` stores `meta.verification_email` in a root-level in-memory
  `RegistrationNoticeProvider` (mounted inside `AuthProvider` in the root layout), and `/home` takes it once. The
  notice is bound to the new account's id, cleared on reading, on any account change or sign-out, after 60 seconds
  unread and on reload. The Coach notice state (`CoachStatusProvider`, mounted only in the dashboard shell) is neither
  reachable from the sign-up page nor used. No Web Storage, cookies or query parameters.
- **After confirmation**: `auth.refresh()` and the Coach status refresh, so every surface reflects the backend
  (FR-023).
- **Never**: storing the token in local/session storage or IndexedDB, logging it, or putting it in a query string.

**Alternatives**: carrying the token through `/login` (query parameters are forbidden by TC-1, a fragment hand-off is
fragile, and the `(auth)` layout redirects signed-in users); a root-level token provider (survives only client-side
navigations, adds shared state for one page); `sessionStorage` (forbidden by SPR-004); a server component reading the
token (fragments never reach the server).

## R14 — Standard Coach activation (AC-1, FR-046 to FR-052, FR-061)

**Decision**: extend `App\Coach\CoachEligibility` in place; no new activation code path.
- `meetsStandardRules(User)`: `isActive()` **and** `EmailVerificationEvidence::holds($user)`.
- `App\EmailVerification\EmailVerificationEvidence::holds(User)` (PD-D, the **single** evidence check): true only if
  `email_verified_at !== null` **and** a consumed `email_verifications` row exists for the user whose `email_hash`
  equals the hash of the current email. This makes the standard rule unsatisfiable by an ad hoc
  `UPDATE users SET email_verified_at` (SPR-011, SPR-006). It is application-level integrity: someone with unrestricted
  database write access could forge both, which is outside what application code can prevent. A Mailpit-captured
  verification satisfies it only locally and is never production evidence (FR-047, FR-050).
- `localStandardPathSatisfied(User)`: `app()->environment() === 'local'` **and**
  `config('brightpath.local_standard_coach_activation') === true` **and** `meetsStandardRules($user)`.
- `productionPathSatisfied(User)`: still returns `false` (FR-032). Its documented future form is
  `meetsStandardRules($user) && <production prerequisites>`, enabled only by a future approved specification.
- `activationBasisFor()`: production → `Development` (fictional, unchanged) → `LocalStandard`, else null.
- `isEligible($user, $profile)`: adds `ActivationBasis::LocalStandard => localStandardPathSatisfied($user)`.
- `ActivationBasis` gains `LocalStandard = 'local_standard'` (14 characters, fits `string(16)`; **no migration**).
- Config `brightpath.local_standard_coach_activation` from `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION`, default
  `false`; forced `false` in `phpunit.xml` and `phpunit.mysql.xml` (PD-E).
- **Test context (PD-E)**: positive tests enable the path per test, exactly like the existing fictional-path tests:
  the existing helper sets the application environment to `local` and the test sets
  `config(['brightpath.local_standard_coach_activation' => true])`. Nothing reads a "testing" flag, so there is no
  test-environment bypass: with the environment `testing` or `production` the path stays closed even when the setting
  is true, and tests assert that.

Draft validity, ownership, concurrency, restriction and account status stay where they are (`ActivateCoach`,
`CoachAccess`, `LockedCoach`), so they apply unchanged to every pathway. Resume, reactivation and dynamic capability
loss already go through `isEligible($user, $profile)`, so a `local_standard` profile loses capabilities when the
setting is off or the environment is not local, and regains them without status changes (F002 FR-102, FR-103).

**Rationale**: single implementation (FR-061), immutable basis (existing model hook), per-basis evaluation
(FR-049), production unchanged (FR-032).

**Alternatives**: a separate activation action or endpoint (duplicate; rejected by AC-1); trusting
`email_verified_at` alone (manual database edits would satisfy it; weaker against SPR-011).

## R15 — Feature 002 tests and harness impact

- Unit tests enumerating `ActivationBasis` cases or asserting "non-designated accounts are denied" keep passing with
  the new setting forced off; new cases are added rather than old ones weakened.
- `CoachEligibilityTest::test_a_verified_email_does_not_change_the_development_decision` stays valid (fictional path).
- `backend/scripts/browser-test-backend.ps1` gains mail settings for the browser-test Mailpit and an opt-in
  `-StandardActivation` switch (default off), so `verify-coach.mjs` runs exactly as before.

## R16 — Test environments and authorizations

> **Amended 2026-12-30 (owner-approved)**: in browser tests, a test mail catcher replaces Mailpit as the default mail service, with the same
> ports and guards. Mailpit is optional. See Feature 004 research R14. The text below is the original decision.

- Default suite (SQLite in-memory, `MAIL_MAILER=array`, `Mail::fake()` and a throwing transport for failures): all
  functional, privacy and content tests.
- MySQL suite (`tests/MySql`, `brightpath_test`), following the existing `MySqlTestCase` and `MySqlIsolationGuard`:
  concurrent reservations, out-of-order and duplicate finalization, concurrent and duplicate confirmations,
  confirmation racing a pending resend, a pending request finalizing after verification with another link (TC-5),
  finalization after deactivation, unique `token_hash` (Increment 1); concurrent `local_standard` activations
  (Increment 3). The email-identity case of TC-5 is covered in the default suite by changing the stored email in the
  test (Feature 003 has no email change path).
  **AG-3 (approved)**: the owner personally executes the MySQL commands; agents prepare commands and read sanitized
  results only. Existing identity, credential (process environment only) and storage safeguards apply unchanged.
- Browser tests (`brightpath_browser_test`, :8001/:3001, browser-test Mailpit :1026/:8026): a new dependency-free
  harness `frontend/scripts/verify-email.mjs` reads the captured email through the test Mailpit HTTP API on loopback,
  extracts the link in memory, never prints it, and drives the journeys. **AG-4 (approved)**: guarded resets and
  fictional seeding of `brightpath_browser_test`, operation of the isolated backend and frontend, operation and
  cleanup of the test Mailpit, and the approved harnesses. AG-4 takes effect only after these guards exist and pass;
  each run refuses to proceed on any mismatch:
  - database: the existing preflight seeder (database name, account, grants, refusal of a cached configuration);
  - storage: the existing browser-test storage paths;
  - mail: `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1026`, Mailpit API `http://127.0.0.1:8026`; listeners on 1026 and 8026
    bound to `127.0.0.1` only (checked with `Get-NetTCPConnection`); ports 1025/8025 never configured; guarded
    `-StopMailpit`/`-StartMailpit` interrupt and restore only the recorded test instance (delivery-failure journeys);
  - logs: process-only `LOG_CHANNEL=stderr`, so the test backend logs only to the launcher-owned
    `storage/app/browser-test/backend.err.log`, which the harness run scans count-only for tokens and links;
  - processes: `browser-test-backend.ps1` starts the test Mailpit itself (new `-MailpitPath` parameter, dedicated guarded
    storage), records its PID with the other PIDs, and on `-Stop` re-verifies each PID's executable and command line
    before stopping it.
  AG-3 and AG-4 cover Feature 003 only and never `brightpath_dev`, the owner's account, the owner's Mailpit, unrelated
  databases or processes.
- `verify-auth.mjs` and `verify-profile.mjs` create accounts; to satisfy FR-059 they are run against the isolated
  :3001/:8001 instance with `--base`/`--api`, never against `brightpath_dev`.
- Playwright MCP remains blocked on the owner's workstation (CLAUDE.md §7); Edge-driven harnesses are the browser
  evidence.
- **Increment gates (TC-6, approved)**: focused verification at each increment boundary (plan "Implementation
  increments"): Increment 1 targeted PHPUnit, owner-run MySQL races, focused security review; Increment 2 lint, types,
  build and focused browser journeys on the isolated environment (AG-4, after its guards pass), so frontend browser
  checks are not deferred to Increment 4; Increment 3 targeted Coach tests, owner-run MySQL activation races, Coach
  regression; Increment 4 the complete regression suites once, final browser pass, security reconciliation, owner
  acceptance and closure. Earlier focused checks are not repeated as full suites.

## R17 — Retention

**Decision (PD-C, approved)**: `EmailVerification` uses Laravel's `MassPrunable` with the condition
`consumed_at IS NULL AND requested_at < now − 7 days`. This covers expired, superseded, failed and abandoned
`pending` rows. Pruning runs with `php artisan model:prune` (manual in development; production scheduling is release
prerequisite PR-P1 in the plan).

Safety:
- Rate limits read only the last 3600 s; the prune threshold is 7 days, so pruning never removes a counted row.
- Consumed rows (current verification evidence, R14) never match the condition.
- Links expire after 60 minutes, so a prunable row can never be a valid link; a late finalize of a pruned row finds
  nothing and is a no-op (R5).
- A single `DELETE … WHERE` takes row locks only on matching rows, which no active operation uses; reservations insert
  new rows and confirmations lock the `users` row first, so there is no lock-order conflict.
- Account deletion removes every row by cascade (privacy). The raw token is never stored; `token_hash` is cleared on
  consumption and failure.

## R18 — Sensitive verification material (TC-3)

The fragment keeps the token out of normal HTTP requests, server and proxy access logs and `Referer` headers. It does
**not** remove every exposure: the token is in the email, in the browser's address bar until stripped, in the confirm
request body, and visible to anything running in the page. Controls per channel:

| Channel | Control |
|---|---|
| Confirm request body | No request-body logging exists or is added. The token field is listed in the exception handler's `dontFlash`. Validation never echoes it (422 without `errors`). Exception reports carry no request input |
| Backend logs | Only fixed messages with the account id and an exception class; never token, link, recipient, name or SMTP dialogue. Tests assert this with a capturing log channel |
| SMTP exceptions and transport debugging | Exception messages and `getDebug()` output are never logged or returned. No mail debug logging is enabled. Unsafe transports, including `log`, are refused (R10) |
| Frontend | The token lives only in component state; never in storage, cookies, query strings, `console`, or `ApiError` (which holds the response only). No error-reporting or analytics script exists or is added |
| Browser instrumentation and extensions | Out of application control; documented. Owner testing uses a normal browser profile; harnesses use an isolated temporary profile |
| Referrer | Fragments are never sent as referrers; `/verify-email` also sets `referrer: no-referrer`. The page links only to BrightPath routes |
| Mailpit inboxes and API | Loopback only. The harness reads message bodies in memory, extracts the link, and never writes raw API responses to disk or output. Owner: captured emails are sensitive; delete them after testing; never paste links into chats, issues or notes |
| Automated browser transcripts and screenshots | Harness output prints `[link redacted]`; screenshots are not taken of the inbox or before the fragment is stripped. Playwright MCP is never navigated to a link with a token, because its URL and snapshots enter the transcript |
| Test failure output and evidence | Tests compare hashes or booleans and use custom assertion messages, so failures never print tokens. `verification.md` records results, never links, tokens or personal data |

The `/login` page is not involved in verification (R13).

## R19 — Registration isolation (TC-4)

**Decision**: `RegisterController` keeps its transaction (account and profile), `Auth::login` and session
regeneration exactly as today. Only **after** these succeed does it call `IssueEmailVerification`, inside a
`try { … } catch (Throwable)` that never rethrows. Outcomes map to `meta.verification_email.delivery`:

| Delivery | When | Counted toward limits |
|---|---|---|
| `sent` | SMTP accepted | Yes |
| `unconfirmed` | Transport failure, timeout, unsafe transport, or finalize failure (PD-A wording) | Yes |
| `rate_limited` | A limit refused the reservation (not expected for a new account; defensive) | Already counted rows only |
| `unavailable` | The reservation itself failed (for example a database error); nothing was reserved | No row exists, so nothing to count. The user can request from the dashboard, subject to the limits |

The response stays 201 with the same `message` and `data` (backward compatible; `meta` is additive). A delivery
problem never rolls back the account, never ends the session, and is never presented as a registration failure. The
duplicate-email disclosure (F001 OD-3) and `throttle:register` are unchanged. Retrying is only possible through the
send endpoint, which enforces the limits, so delivery failure never enables unlimited attempts.

**Regression coverage**: account and profile persisted and session established for each delivery outcome (including
a throwing transport and a throwing reservation); the response shape for each outcome; no email on rejected
registrations; the registration row counts toward the cooldown and hourly limit.
