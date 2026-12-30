# Quickstart: Email Verification (Feature 003)

Validation and run guide. Contracts: [verification-api.md](contracts/verification-api.md),
[ui-routes.md](contracts/ui-routes.md), [verification-email.md](contracts/verification-email.md). Design:
[data-model.md](data-model.md), [research.md](research.md).

**Environment separation (FR-059, FR-060)**

| Environment | Database | Mail | Who |
|---|---|---|---|
| Development (:3000/:8000) | `brightpath_dev` | Development Mailpit (127.0.0.1:1025 / :8025) | Owner only, manual |
| Default PHPUnit suite | SQLite in memory | `array` mailer, fakes | Agents and owner |
| MySQL suite | `brightpath_test` | `array` mailer | Owner executes (AG-3); agents prepare commands and read sanitized results |
| Browser tests (:3001/:8001) | `brightpath_browser_test` | Browser-test Mailpit (127.0.0.1:1026 / :8026, dedicated storage under `storage/app/browser-test/mailpit/`) | Agents under AG-4, after its guards pass |

Agents never start the development backend against `brightpath_dev`, never read or change the owner's account, never
connect to, read or clear the development Mailpit (1025/8025), and never edit `backend/.env`. PD-A to PD-G were
approved on 2026-12-22.

## A. Mailpit setup (owner, once)

1. Download the Windows amd64 archive of the latest stable Mailpit release from the official project
   (`github.com/axllent/mailpit/releases`) and its published checksums file. Verify:
   `Get-FileHash .\mailpit-windows-amd64.zip -Algorithm SHA256` matches the checksums entry.
2. Extract `mailpit.exe` to a folder outside the repository (for example `%LOCALAPPDATA%\Programs\Mailpit`). Record the
   version (`mailpit.exe version`) for `verification.md`.
3. If Windows Application Control blocks it, stop and report the blocker; the owner decides the next step. Do not
   bypass the policy.
4. Start the development instance (loopback only; Mailpit binds all interfaces by default):

   ```powershell
   & "$env:LOCALAPPDATA\Programs\Mailpit\mailpit.exe" --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025 --max 200
   ```

   Optional persistence across restarts: add `--database "$env:LOCALAPPDATA\Mailpit\dev.db"` (outside the repository).
   Stop with Ctrl+C. Inbox: <http://127.0.0.1:8025>. Delete old messages from the inbox when done; captured links are
   sensitive and must not be copied into notes, issues or chats.
5. Check the bindings: `Get-NetTCPConnection -LocalPort 1025,8025 -State Listen` shows only `127.0.0.1`.

## B. Local Laravel configuration (owner edits `backend/.env`)

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_TIMEOUT=10
MAIL_FROM_ADDRESS="no-reply@brightpath.test"
BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION=false   # set to true only for the Coach journey (section E)
```

Then `php artisan config:clear` (configuration must not be cached). With `MAIL_MAILER=log` (or any transport other
than `smtp`) the application refuses to send verification emails and reports "couldn't confirm that the email was
sent" by design (research R10).

## C. Automated checks

From `backend/` (isolation preconditions of CLAUDE.md §7 first: config not cached, no `DB_*` in the shell, no
`.env.testing`):

```powershell
php artisan test --filter=EmailVerification      # targeted (Increment 1); --filter=Coach for Increment 3
php artisan test                                 # complete default suite, once, at Increment 4
vendor/bin/pint --test
```

MySQL suite (AG-3, the owner executes from a trusted terminal): `php vendor/bin/phpunit -c phpunit.mysql.xml` with the
password supplied only through the process environment; share only the summary line and failing test names. Run at
the end of Increment 1 (V7, V10, V19, V21, V22) and Increment 3 (activation races); the Increment 4 regression reuses
those results unless later changes touch the same code.

Increment gates (TC-6): Increment 2 runs the focused browser journeys V3 to V5, V11 and V16 to V18 on the isolated
environment; Increment 3 runs the Coach journeys V13 to V15 (tasks.md T049, T052); Increment 4 runs every harness once.

From `frontend/`: `npm run lint`, `npx tsc --noEmit`, `npm run build`.

Browser harnesses (AG-4, only after its guards are implemented and pass). **Since 2026-12-30** `-Start` without `-MailpitPath` runs the
test mail catcher on the same two ports instead of Mailpit, which Windows blocks on the owner's workstation (Feature 004
research R14; current commands in Feature 004 quickstart §D). The commands below are the original ones:

```powershell
backend/scripts/browser-test-backend.ps1 -Reset      # guarded: database identity, grants, uncached config
backend/scripts/browser-test-backend.ps1 -Build
# Starts the test Mailpit itself (127.0.0.1:1026/8026, dedicated guarded storage), checks loopback-only listeners,
# refuses if 1025/8025 are configured, records all PIDs. Omit -StandardActivation for verify-coach.mjs.
backend/scripts/browser-test-backend.ps1 -Start -MailpitPath "<path>\mailpit.exe" -StandardActivation
node frontend/scripts/verify-email.mjs   --browser <edge path> --base http://127.0.0.1:3001 --api http://127.0.0.1:8001 --mailpit http://127.0.0.1:8026
node frontend/scripts/verify-auth.mjs    --browser <edge path> --base http://127.0.0.1:3001 --api http://127.0.0.1:8001
node frontend/scripts/verify-profile.mjs --browser <edge path> --base http://127.0.0.1:3001 --api http://127.0.0.1:8001
backend/scripts/browser-test-backend.ps1 -Stop       # re-verifies each PID's executable and command line first
```

`verify-email.mjs` refuses any `--mailpit` other than `http://127.0.0.1:8026`, reads captured messages in memory,
prints `[link redacted]` instead of links, takes no screenshots of the inbox or of a URL that still carries the
fragment, and deletes only the messages it read. Never point Playwright MCP at a link containing a token (research
R18).

## D. Validation scenarios (expected outcomes)

| # | Scenario | Expected |
|---|---|---|
| V1 | Register a fictional account (browser-test) | 201; one captured email with the approved envelope and copy (contract); `/home` notice "We've sent…" |
| V2 | Stop the browser-test Mailpit, register | 201, signed in; notice "Your account is ready. We couldn't confirm…" with countdown; the row is `failed` |
| V3 | Open the link while signed in | Confirm page; URL shows `/verify-email` without the fragment; account still unverified until "Verify my email"; then Verified; dashboard and Review step show Verified |
| V4 | Open the link signed out | Inline sign-in on the same page; after sign-in, the confirm button; verification succeeds; no navigation to `/login`, token never in a query string |
| V5 | Open account A's link signed in as B | "Unable to verify your email", response identical to an unknown token (status, code, body); neither verified; nothing about A shown; "Switch account" → inline sign-in as A → verified |
| V6 | Resend twice within 60 s; six times in an hour | 429 `cooldown` with seconds; 429 `hourly_limit` on the sixth |
| V7 | Two sends at once (MySQL test) | One 200, one 429; one row |
| V8 | Older link after a newer successful send; older link after a newer failed send | `invalid`; still valid |
| V9 | Link at 59:59 and at 60:00 (clock-controlled test) | Valid; `expired` |
| V10 | Double-click confirm; concurrent confirms (MySQL) | One `email_verified_at`; both report verified |
| V11 | Fetch the link URL without JavaScript (scanner) | Static page; no API call; nothing changes |
| V12 | Search logs after V1 to V10 | No token, link or recipient address |
| V13 | Local standard activation (setting on, verified fictional non-designated account) | Activate succeeds; basis `local_standard`; `activated` event with `local_standard` |
| V14 | Setting off; unverified; non-local environment with both settings on | Activation denied; draft kept |
| V15 | `verify-coach.mjs` with the setting off | Passes unchanged (fictional pathway regression) |
| V16 | Reload the confirm page after the fragment was stripped | "Open the link in your most recent email again"; nothing verified |
| V17 | Sign the session out in another tab, then confirm | 401 → inline sign-in with the token kept → confirm succeeds |
| V18 | After V3 to V5, inspect localStorage, sessionStorage, cookies, history entries and the address bar | No token anywhere |
| V19 | Out-of-order finalization and confirm-while-pending (MySQL) | A late older finalize never supersedes a newer `sent` link; a pending newer request leaves the older link valid; finalize never changes `email_verified_at` |
| V20 | Registration with a throwing transport and with a failing reservation (feature tests) | 201, account and session kept; `meta.verification_email.delivery` `unconfirmed` / `unavailable` |
| V21 | TC-5: link A sent; request B reserved and held in delivery; verify with A; let B finalize (MySQL) | B ends `failed` with no token hash; A stays consumed; `email_verified_at` unchanged; the send answers 409 `already_verified` |
| V22 | TC-5: deactivate the account, or change its stored email (test-only), while B is in delivery; finalize past the 120 s deadline; finalize twice | B never becomes `sent`; duplicate finalize is a no-op; ambiguous transport outcome gives 503 `unconfirmed` and no usable link |

## E. Owner manual acceptance (owner only, `brightpath_dev`)

Not run by agents (FR-060). Uses the development Mailpit and the owner's existing account and Coach draft.

0. Migration readiness: confirm the environment is `local` and the database is `brightpath_dev`; run
   `php artisan migrate:status`; if any migration is pending, apply it yourself only after deciding to (owner action),
   then re-run `migrate:status` and confirm nothing required is pending before continuing.
1. Start the backend (`php artisan serve`) and frontend (`npm run dev`) as usual.
2. Start the development Mailpit (section A.4).
3. Confirm `backend/.env` matches section B; run `php artisan config:clear`.
4. Set `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION=true`, then `php artisan config:clear` and restart the backend.
5. Sign in to the personal account. The dashboard shows "Not verified".
6. Select "Send verification email". Expect "We've sent…" and a 60-second countdown.
7. Open <http://127.0.0.1:8025>: one email from "BrightPath", subject "Verify your email address | BrightPath", the
   approved copy with the first name, button and fallback link, the 60-minute expiry. Nothing reaches the external
   mailbox.
8. Select "Verify email address" (same browser). The confirm page appears with the fragment removed from the address
   bar; select "Verify my email". Expect success. (Opened in another browser, the page asks you to sign in on the same
   page first.)
9. The dashboard and the Coach Review step show "Verified" without signing out.
10. Open Coach onboarding: the saved draft is intact (including any photo).
11. On Review, select Activate and confirm. Expect the Coach Dashboard.
12. Use the profile editor, photo management, and pause/resume/deactivate/reactivate as permitted.
13. Afterwards: set the setting back to `false` if desired (the Coach keeps its status; eligibility-dependent features
    are withheld while it is off), stop Mailpit, and delete the captured message.

This proves the local journey only. It is not proof of ownership of an external mailbox and not production
verification evidence (FR-047, FR-050). Record the outcome in `verification.md` without copying links or personal data.
