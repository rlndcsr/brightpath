# Quickstart and Manual Verification Script

**Feature**: `001-account-foundation` (frontend phase). This file is the manual verification script required by
TR-003. Record each check as **Pass**, **Fail**, or **Manual verification required**.

## Run

From `frontend/`:

| Step | Command | Expected |
|---|---|---|
| Lint | `npm run lint` | No errors (TR-001) |
| Type check | `npx tsc --noEmit` | No errors (TR-001) |
| Build | `npm run build` | Succeeds. `/login`, `/signup`, `/forgot-password`, `/terms`, `/privacy` and all existing routes are listed (TR-002) |
| Serve | `npm run dev`, then open http://localhost:3000 | Pages load |

`npm run dev` may re-add its block to `frontend/AGENTS.md`. Report that rather than reverting it.

**Before implementation starts**, capture screenshots of `/`, `/tutors`, and `/how-it-works` at 375 and 1440
pixels wide. They are the regression baseline for TR-006.

## A. Sign Up (`/signup`): US1, FR-001–FR-005, FR-009–FR-021

| # | Action | Expected |
|---|---|---|
| A1 | Load the page | Logo, heading, lead, Google button, "or", the five labelled fields, the Terms/Privacy checkbox with its demo hint, Create Account, the Sign In prompt, and Back to home are all present. No site header or footer. No role, date-of-birth, or phone field. |
| A2 | Press Create Account on an empty form | All five fields and the checkbox show specific errors. Focus is on First Name. No notice appears. |
| A3 | Type "   " (spaces) in First Name, then Tab away | "Enter your first name." |
| A4 | Enter `María José`, `Dela Cruz`, `O'Neil`, `Sto. Tomas`, `Ñino` as names | All accepted |
| A5 | Paste a 101-character name | Capped at 100 characters. The layout stays intact. |
| A6 | Email `maria@`, then `maria.example.com`, then `maria@example.`, then Tab away | Format error each time |
| A7 | Email `  maria@example.com  ` | Accepted (trimmed) |
| A8 | Email of 254 characters, then try a 255th | 254 accepted. The 255th character cannot be typed. |
| A9 | Password `a`, Confirm `a` | No length or strength error. No password-rule hint is shown anywhere. |
| A10 | Password `abc`, Confirm `abd`, then Tab away | "Passwords don't match." |
| A11 | With the A10 error showing, change Password to `abd` | The mismatch error clears without resubmitting |
| A12 | Toggle visibility on Password | The text is readable. The toggle's name changes to "Hide password". The value is unchanged. Confirm Password stays hidden. |
| A13 | Toggle Confirm Password | It toggles independently |
| A14 | Fill everything validly and press Create Account | The account-creation notice appears below the button and is announced. Values remain. No redirect and no success wording. |
| A15 | Press Create Account three more times | One notice, no duplicates |
| A16 | Press Continue with Google | The Google notice appears below the Google button. No popup or redirect. The form notice is cleared. |
| A17 | Activate the Terms of Service and Privacy Notice links | `/terms` and `/privacy` open with the standard header and footer and "not yet published" text |
| A18 | Fill the form with browser autofill or a password manager | Autofilled values validate the same as typed ones |

## B. Sign In (`/login`): US2, FR-006–FR-008, FR-012, FR-019–FR-022

| # | Action | Expected |
|---|---|---|
| B1 | Load the page | Logo, heading, lead, Google button, "or", Email, Password with toggle, Remember me, Forgot password?, Sign In, the Sign Up prompt, and Back to home are present. No header or footer. |
| B2 | Press Sign In on an empty form | Both fields show errors. Focus is on Email. |
| B3 | Email `maria@`, then Tab away | Format error |
| B4 | Valid email, Password `x`, press Sign In | The sign-in notice appears. No length rule. Values remain. |
| B5 | Tick Remember me and submit again | The same notice appears. Nothing is stored (see E). |
| B6 | Press Continue with Google | The Google notice appears. No popup or redirect. |
| B7 | Press Forgot password? | `/forgot-password` opens, saying password reset isn't available, with Back to Sign In and Back to Home |

## C. Navigation and regression: US3, FR-031, TR-006

| # | Action | Expected |
|---|---|---|
| C1 | Desktop header: Sign In, then Sign Up | They open `/login` and `/signup`. The labels read "Sign In" and "Sign Up". |
| C2 | Mobile menu (375px): Sign In, then Sign Up | The correct pages open and the menu is gone |
| C3 | Footer links | "Sign In" opens `/login` and "Sign Up" opens `/signup` |
| C4 | Switch prompts on both auth pages | They cross-link correctly |
| C5 | Logo and Back to home on the auth pages | They open `/` |
| C6 | Browser back and forward across `/`, `/login`, `/signup`, `/forgot-password` | No errors. Password fields are hidden on return. |
| C7 | Visit every existing URL (`/`, `/tutors`, `/tutors/<id>`, `/how-it-works`, `/resources`, `/become-a-tutor`) | All resolve. Screenshots match the baseline apart from "Log In" now reading "Sign In". |

## D. Responsive and accessibility: TR-004, TR-005, FR-032–FR-038

| # | Check | Expected |
|---|---|---|
| D1 | Widths 320, 375, 768, 1024, 1280, 1440 on all five new pages | No horizontal scroll, clipping, or overlap. The panel appears only at 1024px and above. On narrower widths the form comes first. |
| D2 | 200% zoom at 1280px | Content reflows and stays usable |
| D3 | Keyboard only: Tab through each auth page | Focus order is skip link, logo, back link, Google, the fields (each toggle right after its field), the checkbox and its links, submit, then the switch link. Focus is visible on every element. Enter submits. Space toggles the checkboxes and visibility toggles. |
| D4 | Screen reader (NVDA or Narrator) | Labels are read. Errors are read when a field gains focus. Notices are announced. Toggle names change. The decorative owl and clouds are not read. |
| D5 | Contrast (DevTools or an equivalent checker) | Text is at least 4.5:1, including placeholders and errors. Field borders, the focus ring, checkboxes, and icons are at least 3:1. |
| D6 | OS "reduce motion" on | No entrance animation |
| D7 | Document titles | Each new page has the title listed in [contracts/ui-routes.md](contracts/ui-routes.md) |
| D8 | Target size | Every control is at least 24×24 px. Inputs and buttons are about 44–48 px tall. |

## E. Privacy: TR-007, FR-025, SC-002

| # | Check | Expected |
|---|---|---|
| E1 | DevTools Network tab (Preserve log) during A2–A16 and B2–B6 | Zero requests caused by form interaction or the Google button |
| E2 | DevTools Application tab: Local Storage, Session Storage, Cookies, IndexedDB | No form values or flags written |
| E3 | Address bar after every submit | The URL is unchanged, with no query string |
| E4 | Console | No form values logged |
| E5 | JavaScript disabled, then load `/signup` and `/login` | The page is readable. Submit is disabled and the `<noscript>` note is visible. Pressing Enter in a field does not submit. No request is made (FR-039). |
| E6 | Inspect the rendered HTML of both forms | No `<input>` has a `name` attribute. Each form has `method="post"`. Every non-submit button is `type="button"`. (FR-039) |

---

# Increment 2 — Functional Authentication: Run and Verification Guide

Record each check as **Pass**, **Fail**, **Not run** (with the reason), or **Manual verification required**. Sections
A–E above are the Increment 1 script; their historical result (70/70) is not evidence for Increment 2. Contracts:
[auth-api.md](contracts/auth-api.md), [ui-routes.md](contracts/ui-routes.md). Data rules:
[data-model.md](data-model.md).

## Prerequisites (blocking)

1. **PC-1**: the developer has rotated the development database password and the Laravel `APP_KEY`, and has
   confirmed it. Secret values are never displayed.
2. **PC-2 and PC-3**: the developer has approved installing Sanctum and running the new migrations.
3. OD-1 to OD-5 are approved, or the approved alternatives are recorded in `plan.md`.
4. Local configuration has been updated by the developer without displaying values (see `.env.example` in each
   application):
   - backend `.env`: `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `BRIGHTPATH_DEV_REGISTRATION=true` (only while
     demonstrating), `SESSION_*`, `ARGON_*`
   - frontend `.env.local`: `NEXT_PUBLIC_API_URL`
5. Always use `http://localhost:3000` and `http://localhost:8000`, never `127.0.0.1`.

## Backend checks (from `backend/`)

| Step | Command | Expected |
|---|---|---|
| Isolation 1 | `php artisan about --only=cache` | Config **NOT CACHED** |
| Isolation 2 | `Get-ChildItem Env:DB_*` | Nothing listed |
| Isolation 3 | `Test-Path .env.testing` | `False` |
| Tests | `composer test` | All pass (TR-010 to TR-014) |
| Format | `vendor/bin/pint --test` | No changes needed |
| Manifest | `composer validate` | Valid |
| Platform | `composer check-platform-reqs` | All satisfied |
| Audit | `composer audit` | No advisories, or each one evaluated and reported |
| Migrations | `php artisan migrate:status` | The 3 new migrations show as Ran (only after the approved `migrate`) |
| Routes | `php artisan route:list --path=api` and `--path=sanctum` | Exactly the 5 approved routes (SC-013) |
| Hash cost | Benchmark task output | Argon2id verify ≤ 150 ms with the configured `ARGON_*` values |

## Frontend checks (from `frontend/`)

| Step | Command | Expected |
|---|---|---|
| Lint | `npm run lint` | No errors |
| Types | `npx tsc --noEmit` | No errors |
| Build | `npm run build` | Succeeds. `/dashboard` is listed, and every Increment 1 route is still listed. |

## Run (two terminals)

1. `backend/`: `php artisan serve` (`http://localhost:8000`; it binds to `127.0.0.1` by default)
2. `frontend/`: `npm run dev -- -H localhost`, or `npm run build` then `npm run start -- -H localhost` for
   verification (`http://localhost:3000`). `-H localhost` keeps the server off the local network.
3. Automated browser and HTTP checks (OD-5), from `frontend/`, with both servers running:
   `node scripts/verify-auth.mjs --browser "<path to Chrome, Chromium, or Edge>"`. Optional:
   `--screenshots <dir>`, `--base <url>`, `--api <url>`. It creates new fictional `@example.com` accounts on every
   run (it never deletes rows), takes about four minutes because it respects the rate limits, and exits nonzero
   if any check fails.

Use fictional accounts only, for example `demo+<timestamp>@example.com`, with names such as "Maria Demo". Rows
created in `brightpath_dev` are fictional. Remove them only with developer approval, using targeted deletes.

## F. Registration (US4, FR-046 to FR-053)

| # | Action | Expected |
|---|---|---|
| F1 | Valid Sign Up with fictional data | Busy label, then `/dashboard` showing the entered names, the lowercased email, "Active", and "Not verified" |
| F2 | Email `  Demo.User+Test@Example.COM ` | Stored and shown as `demo.user+test@example.com` |
| F3 | Register the same email again in a fresh browser | Email field shows the duplicate message (OD-3). No new row. |
| F4 | Password of 11 characters, then 12, 128, and 129 (paste) | 11 and 129 get field errors. 12 and 128 are accepted. A pasted 129-character value is not truncated. |
| F5 | Password `password1234` (expected on the blocklist) | "too common" error |
| F6 | Passphrase with spaces and `ñ` | Accepted. Sign In later works only with the identical spaces. |
| F7 | Names `María José` / `Dela Cruz`, and a spaces-only name | Accepted. The spaces-only name is rejected. |
| F8 | Double-click Create Account | DevTools Network shows exactly one `register` POST |
| F9 | Backend `.env` `BRIGHTPATH_DEV_REGISTRATION=false`, then restart `artisan serve` | Sign Up shows "Account creation isn't available in this environment." Nothing is created. |
| F10 | Stop the backend, then submit Sign Up | "Couldn't confirm…" message. No automatic resubmission (Network shows one attempt). |

## G. Sign In and Remember Me (US5, FR-054 to FR-058)

| # | Action | Expected |
|---|---|---|
| G1 | Correct credentials, email in mixed case | `/dashboard` |
| G2 | Wrong password. Then an unknown email. | The same message both times, both 401 |
| G3 | Six wrong attempts within a minute for one email | The 6th gets 429 with a wait message, and the `Retry-After` header is present. Works again after the window. |
| G4 | Sign in with Remember Me. Delete only the session cookie (DevTools), then reload `/dashboard`. | Still signed in (restored from the remember cookie). A new session cookie is issued. |
| G5 | As G4, but first set the account's `remember_expires_at` into the past (developer-approved targeted update on a fictional row) | Reload goes to `/login`. The remember cookie no longer works. |
| G6 | Without Remember Me, delete the session cookie, then reload | `/login` |
| G7 | Cookie flags (DevTools → Application → Cookies) | Session and `remember_web_*` cookies are HttpOnly, SameSite=Lax. `XSRF-TOKEN` is not HttpOnly. |

## H. CSRF, CORS, and HTTP-level checks (TR-015; not provable in PHPUnit)

| # | Action | Expected |
|---|---|---|
| H1 | `GET http://localhost:8000/sanctum/csrf-cookie` with `Origin: http://localhost:3000` | 204, `Set-Cookie: XSRF-TOKEN` and a session cookie, `Access-Control-Allow-Origin: http://localhost:3000`, `Access-Control-Allow-Credentials: true` |
| H2 | `POST /api/v1/auth/login` with cookies but no `X-XSRF-TOKEN` | 419 |
| H3 | In the browser, delete `XSRF-TOKEN`, then submit Sign In | One automatic CSRF refresh and resubmission. Sign In succeeds. Network shows csrf-cookie, then login. |
| H4 | Preflight `OPTIONS /api/v1/auth/login` with `Origin: http://evil.localhost:5555` | The foreign origin is never granted: `Access-Control-Allow-Origin` is neither that origin nor `*`. With a single allowed origin, Laravel's CORS handler always answers with the configured origin (`http://localhost:3000`), which a browser at the foreign origin rejects. |
| H5 | Any 500 path (forced in the automated test only) | Generic message. No trace, even with `APP_DEBUG=true`. |
| H6 | Response headers of `/api/v1/auth/me` | `Cache-Control` contains `no-store` and `private` |

## I. Dashboard, guards, and session restore (US6, FR-070 to FR-072, FR-080)

| # | Action | Expected |
|---|---|---|
| I1 | Signed in, reload `/dashboard` | Skeleton, then the same account data |
| I2 | Fresh browser profile, open `/dashboard` | Goes to `/login`. No personal data is ever painted (CPU 6× slowdown + screenshot during load). |
| I3 | Signed in, open `/login` and `/signup` | Goes to `/dashboard` |
| I4 | Signed in, open `/`, `/tutors` | Accessible. Header shows Dashboard and Sign Out (US8). |
| I5 | Stop the backend, then reload `/dashboard` | Error panel with Try again. No redirect to `/login`. Restart the backend, press Try again → data appears. |
| I6 | Two browsers with two fictional accounts | Each dashboard shows only its own account |
| I7 | Set a fictional account to `suspended` (approved targeted update), then reload its dashboard | Goes to `/login` with "This account can't be used right now." |
| I8 | Responsive: 320, 375, 768, 1024, 1280, 1440 and 200% zoom | No overflow, clipping, or overlap |
| I9 | Keyboard: skip link, Sign Out reachable, visible focus. Screen reader announces loading and error. | Pass, or Manual verification required |
| I10 | Sign in with Remember Me, delete the session cookie, set the account to `suspended` (approved targeted update), then Sign In as a different active account while the session check is unavailable | Login 200, never 409. The other account's dashboard. The suspended account's remembered sign-in is revoked. |
| I11 | Dashboard with a long single-word first name (for example 24 letters) at 320 and 375 px | The heading wraps. No horizontal scrolling. |

## J. Sign Out (US7, FR-061)

| # | Action | Expected |
|---|---|---|
| J1 | Sign Out from the dashboard | Busy label, then `/login`. Session and remember cookies cleared. A new `XSRF-TOKEN` is issued. |
| J2 | Press Back | No account data shown. Redirected to `/login`. |
| J3 | Before J1, copy the session cookie value. After J1, send it to `/api/v1/auth/me`. | 401 |
| J4 | Stop the backend, then press Sign Out | Error shown. Still on the dashboard with data. Retry works after restart. |
| J5 | Sign Out from the site header | Same as J1 |
| J6 | Signed in with Remember Me, set the account to `suspended` (approved targeted update), then press Sign Out before any reload | Logout 200, `/login`. Remember cookie cleared and revoked; the old cookies → 401. |

## K. Privacy and regression (TR-015, TR-016, SC-012)

| # | Action | Expected |
|---|---|---|
| K1 | Use a marker password. Search URLs, `localStorage`, `sessionStorage`, IndexedDB, and console output after all flows. | Marker found 0 times |
| K2 | `backend/storage/logs/laravel.log` after the flows | No passwords, hashes, or session IDs |
| K3 | Re-run the applicable Increment 1 checks (A1–A13, A16, A17, B1–B3, B6, B7, C1–C7, D1–D8, E5, E6) with updated expectations | Pass. Remaining differences are only the intended Increment 2 changes. |
| K4 | Rendered HTML of `/signup` and `/login` | Inputs still have no `name`. `method="post"`. Submit disabled before hydration. |
| K5 | Password manager save and fill on a real Sign In | Manual verification required |

## L. MySQL-specific behaviour (TR-020; non-destructive, fictional rows)

| # | Check | Expected |
|---|---|---|
| L1 | `php artisan db:table users` and `db:table user_profiles` | `status` VARCHAR(32) default `active`. `name` absent. Unique FK on `user_profiles.user_id` with cascade. |
| L2 | `db:table users` shows `email` collation `utf8mb4_bin` (R31). Register `jose.demo@example.com`, then `josé.demo@example.com`. Then try a direct duplicate in another letter case. | The `josé` address is either accepted as a **distinct** account or rejected only as an invalid format by `email:rfc`. It is never treated as a duplicate of `jose`. Record which one happened. The different-case duplicate is rejected with the OD-3 message (422, never 500). |
| L3 | A 100-character multibyte name (for example 100 × `ñ`) | Stored intact |

---

# Increment 3 — Personal Profile: Verification Guide

Prerequisites, servers and backend/frontend checks are the same as Increment 2 (above). Additionally:

- Isolation checks before PHPUnit (Config NOT CACHED, no `DB_*` variables, no `.env.testing`), then
  `php artisan test --filter=Profile` and the full suite.
- `php artisan migrate:status` shows `2026_12_08_100000_add_personal_fields_to_user_profiles_table` as Ran;
  `php artisan db:table user_profiles` shows the five nullable columns.
- Use a dedicated fictional account (`profile.<run>@example.com`).

## M. Personal profile journey (US9, US10; TR-024)

| # | Step | Expected |
|---|---|---|
| M1 | Sign In | `/dashboard` |
| M2 | Choose My Profile in the dashboard navigation | `/dashboard/profile`; loading state, then My Profile |
| M3 | View | Names, "Not provided" for empty optional fields; email, "Not verified", "Active", creation date |
| M4 | Edit profile; change first name and fill every optional field (Unicode names, `0917-123-4567`) | Fields pre-filled; Save changes and Cancel visible |
| M5 | Save changes | "Saving…", then "Your profile was saved."; mobile shown as `+63 917 123 4567` |
| M6 | Check persistence | `GET /api/v1/profile` (or the database row) returns the new values |
| M7 | Go to Dashboard | Greeting and header use the new first name, without reload |
| M8 | Refresh `/dashboard/profile` | Saved values remain |
| M9 | Edit: blank first name, mobile `12345`, bio of 501 characters; save | Field errors; focus on first name; entries kept; nothing saved |
| M10 | Edit something, then Cancel | Saved values shown; no `PATCH` sent |
| M11 | Repeat M2–M5 at 375 × 812 and 320 px | No horizontal overflow; all actions reachable |
| M12 | Sign Out, then open `/dashboard/profile` | `/login`; `GET /api/v1/profile` with the old cookies → 401 |
| M13 | Clear all optional fields and save | Shown as "Not provided"; stored `NULL` |

## Addendum: public Coach routes (2026-12-09)

Where the checks above name `/tutors`, `/tutors/<id>` or `/become-a-tutor` (C7, I4), use `/coaches`,
`/coaches/<id>` and `/become-a-coach`. Additional check:

| # | Check | Expected |
|---|---|---|
| C7b | Open `/tutors`, `/tutors/<id>`, `/tutors?category=languages` and `/become-a-tutor` | Each redirects (307) to the matching Coach URL, keeping the ID and query string; public pages show no Tutor/Tutors provider wording |
